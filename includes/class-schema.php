<?php
/**
 * The form document: cleaning and translations.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Schema.
 */
class Schema {

	const FIELD_KEYS = array( 'id', 'key', 'type', 'label', 'help', 'placeholder', 'default', 'required', 'width', 'label_position', 'class', 'sensitive', 'errors', 'logic', 'options', 'prefill' );

	const WIDTHS = array( 'full', 'half', 'third', 'two-thirds', 'quarter' );

	const ACTIONS = array( 'show', 'hide', 'require', 'disable', 'set' );

	const MAX_DEPTH = 5;

	// Stands for conditions nested too deeply. No key starts with "_", so it is never true.
	const TOO_DEEP = '_too_deep';

	/**
	 * The only way into the system for a document: fills defaults, drops unknown keys,
	 * makes keys and ids valid and unique. Never fails.
	 *
	 * @param array $doc Document from anywhere.
	 * @return array
	 */
	public static function sanitize( array $doc ): array {
		$language  = Cleaner::locale( Cleaner::at( $doc, 'language' ) );
		$language  = '' !== $language ? $language : get_locale();
		$languages = array_merge( array( $language ), array_map( array( Cleaner::class, 'locale' ), array_values( (array) Cleaner::at( $doc, 'languages', array() ) ) ) );

		$clean = array(
			'schema'        => 1,
			'title'         => self::line( Cleaner::at( $doc, 'title' ) ),
			'language'      => $language,
			'languages'     => array_values( array_unique( array_filter( $languages ) ) ),
			'fields'        => self::fields( Cleaner::at( $doc, 'fields', array() ) ),
			'settings'      => Cleaner::settings( (array) Cleaner::at( $doc, 'settings', array() ) ),
			'notifications' => Cleaner::notifications( Cleaner::at( $doc, 'notifications', array() ) ),
			'confirmations' => Cleaner::confirmations( Cleaner::at( $doc, 'confirmations', array() ) ),
			'design'        => self::design( Cleaner::at( $doc, 'design', array() ) ),
			'translations'  => array(),
			'integrations'  => class_exists( Integrations::class ) ? Integrations::sanitize_config( Cleaner::at( $doc, 'integrations', array() ) ) : array(),
		);

		$clean['translations']        = self::translations( (array) Cleaner::at( $doc, 'translations', array() ), $clean );
		$clean['translation_sources'] = self::sources( (array) Cleaner::at( $doc, 'translation_sources', array() ), $clean );
		return $clean;
	}

	/**
	 * Every translatable, non-empty text of a document.
	 *
	 * @param array $doc Document.
	 * @return array Path => text.
	 */
	public static function texts( array $doc ): array {
		$texts = array( 'title' => Cleaner::at( $doc, 'title' ) );
		foreach ( array( 'submit', 'next', 'back' ) as $key ) {
			$texts[ 'settings.' . $key ] = isset( $doc['settings'][ $key ] ) ? $doc['settings'][ $key ] : '';
		}
		$texts['settings.limit.message'] = isset( $doc['settings']['limit']['message'] ) ? $doc['settings']['limit']['message'] : '';
		foreach ( (array) Cleaner::at( $doc, 'fields', array() ) as $field ) {
			$type = Fields::get( $field['type'] );
			foreach ( $type ? $type->texts( $field ) : self::common_texts( $field ) as $suffix => $text ) {
				$texts[ 'field.' . $field['key'] . '.' . $suffix ] = $text;
			}
		}
		foreach ( (array) Cleaner::at( $doc, 'notifications', array() ) as $item ) {
			$texts[ 'notification.' . $item['id'] . '.subject' ] = $item['subject'];
			$texts[ 'notification.' . $item['id'] . '.message' ] = $item['message'];
		}
		foreach ( (array) Cleaner::at( $doc, 'confirmations', array() ) as $item ) {
			if ( 'message' === $item['type'] ) {
				$texts[ 'confirmation.' . $item['id'] . '.message' ] = $item['message'];
			}
		}
		return array_filter( $texts, 'strlen' );
	}

	/**
	 * The texts that every field has, whatever its type.
	 *
	 * @param array $field Field.
	 * @return array Suffix => text.
	 */
	public static function common_texts( array $field ) {
		$texts = array();
		foreach ( array( 'label', 'help', 'placeholder', 'content' ) as $key ) {
			if ( isset( $field[ $key ] ) && is_string( $field[ $key ] ) ) {
				$texts[ $key ] = $field[ $key ];
			}
		}
		foreach ( (array) Cleaner::at( $field, 'options', array() ) as $option ) {
			$texts[ 'option.' . $option['value'] ] = $option['label'];
		}
		foreach ( (array) Cleaner::at( $field, 'errors', array() ) as $code => $text ) {
			$texts[ 'error.' . $code ] = $text;
		}
		return array_filter( $texts, 'strlen' );
	}

	/**
	 * The document with the texts of a language; the main language where one is missing.
	 *
	 * @param array  $doc  Document.
	 * @param string $lang Locale.
	 * @return array
	 */
	public static function localize( array $doc, $lang ): array {
		if ( Cleaner::at( $doc, 'language' ) === $lang || empty( $doc['translations'][ $lang ] ) ) {
			return $doc;
		}
		$texts = self::texts( $doc );
		$paths = array_intersect_key( array_filter( (array) $doc['translations'][ $lang ], 'strlen' ), $texts );
		// A translation of a sentence that has changed since would say something else.
		foreach ( array_keys( $paths ) as $path ) {
			if ( isset( $doc['translation_sources'][ $lang ][ $path ] ) && self::source_hash( $texts[ $path ] ) !== $doc['translation_sources'][ $lang ][ $path ] ) {
				unset( $paths[ $path ] );
			}
		}

		if ( isset( $paths['title'] ) ) {
			$doc['title'] = $paths['title'];
		}
		foreach ( array( 'submit', 'next', 'back' ) as $key ) {
			if ( isset( $paths[ 'settings.' . $key ] ) ) {
				$doc['settings'][ $key ] = $paths[ 'settings.' . $key ];
			}
		}
		if ( isset( $paths['settings.limit.message'] ) ) {
			$doc['settings']['limit']['message'] = $paths['settings.limit.message'];
		}
		foreach ( array( 'notification', 'confirmation' ) as $kind ) {
			foreach ( $doc[ $kind . 's' ] as $i => $item ) {
				foreach ( array( 'subject', 'message' ) as $key ) {
					$path = $kind . '.' . $item['id'] . '.' . $key;
					if ( isset( $paths[ $path ] ) ) {
						$doc[ $kind . 's' ][ $i ][ $key ] = $paths[ $path ];
					}
				}
			}
		}
		foreach ( $doc['fields'] as $i => $field ) {
			$prefix = 'field.' . $field['key'] . '.';
			foreach ( $paths as $path => $text ) {
				if ( 0 !== strpos( $path, $prefix ) ) {
					continue;
				}
				$suffix = substr( $path, strlen( $prefix ) );
				// Option values may contain dots, so only the first one separates.
				$pair = explode( '.', $suffix, 2 );
				if ( 1 === count( $pair ) ) {
					$field[ $suffix ] = $text;
				} elseif ( 'option' === $pair[0] ) {
					foreach ( $field['options'] as $j => $option ) {
						if ( (string) $option['value'] === $pair[1] ) {
							$field['options'][ $j ]['label'] = $text;
						}
					}
				} else {
					$field[ 'error' === $pair[0] ? 'errors' : $pair[0] ][ $pair[1] ] = $text;
				}
			}
			$doc['fields'][ $i ] = $field;
		}
		return $doc;
	}

	/**
	 * Paths that have no translation in a language.
	 *
	 * @param array  $doc  Document.
	 * @param string $lang Locale.
	 * @return string[]
	 */
	public static function missing( array $doc, $lang ): array {
		if ( Cleaner::at( $doc, 'language' ) === $lang ) {
			return array();
		}
		$done = isset( $doc['translations'][ $lang ] ) ? array_filter( (array) $doc['translations'][ $lang ], 'strlen' ) : array();
		return array_keys( array_diff_key( self::texts( $doc ), $done ) );
	}

	/**
	 * One line of plain text, kept as written: whoever prints it escapes.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function line( $value ) {
		return Cleaner::line( $value );
	}

	/**
	 * Plain text of several lines, kept as written.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function text( $value ) {
		return Cleaner::text( $value );
	}

	/**
	 * For the texts that are HTML by contract: the HTML allowed in posts.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function rich( $value ) {
		return Cleaner::rich( $value );
	}

	/**
	 * Cleans a value of unknown shape, keeping booleans and numbers. Strings are plain text.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function deep( $value ) {
		return Cleaner::deep( $value );
	}

	/**
	 * A condition group, or null when there is none. Levels past MAX_DEPTH are never true.
	 *
	 * @param mixed $group Value.
	 * @return array|null
	 */
	public static function group( $group ) {
		return Cleaner::group( $group );
	}

	/**
	 * Cleans design choices, with the rules of Design when it is there.
	 *
	 * @param mixed $design Design.
	 * @return array
	 */
	public static function design( $design ) {
		$design = (array) $design;
		if ( is_callable( array( __NAMESPACE__ . '\\Design', 'sanitize' ) ) ) {
			return Design::sanitize( $design );
		}
		return array_filter( array_map( array( __CLASS__, 'line' ), array_filter( $design, 'is_scalar' ) ), 'strlen' );
	}

	/**
	 * Whether a key is well formed.
	 *
	 * @param mixed $key Key.
	 * @return bool
	 */
	private static function is_key( $key ) {
		return is_string( $key ) && preg_match( '/^[a-z][a-z0-9_]{0,39}$/D', $key );
	}

	/**
	 * Cleans the fields.
	 *
	 * @param mixed $fields Fields.
	 * @return array[]
	 */
	private static function fields( $fields ) {
		$fields = array_values( array_filter( (array) $fields, 'is_array' ) );
		// Written keys are reserved first: a new field never takes the key of another.
		$reserved = array();
		foreach ( $fields as $field ) {
			if ( self::is_key( Cleaner::at( $field, 'key' ) ) ) {
				$reserved[ $field['key'] ] = true;
			}
		}
		$ids   = array();
		$keys  = array();
		$clean = array();
		foreach ( $fields as $field ) {
			$type = Cleaner::at( $field, 'type' );
			$type = is_string( $type ) && preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $type ) ? $type : 'text';
			$key  = Cleaner::at( $field, 'key' );
			if ( ! self::is_key( $key ) || isset( $keys[ $key ] ) ) {
				$key = self::key( $field, $type, $keys + $reserved );
			}
			$keys[ $key ] = true;
			$clean[]      = self::field( $field, Cleaner::id( Cleaner::at( $field, 'id' ), 'f', $ids ), $key, $type );
		}
		return $clean;
	}

	/**
	 * A free key made from the given key or the label.
	 *
	 * @param array  $field Field.
	 * @param string $type  Type.
	 * @param array  $taken Keys in use.
	 * @return string
	 */
	private static function key( array $field, $type, array $taken ) {
		$base = '';
		foreach ( array( Cleaner::at( $field, 'key' ), Cleaner::at( $field, 'label' ), $type ) as $source ) {
			$base = trim( (string) preg_replace( '/[^a-z0-9]+/', '_', strtolower( remove_accents( self::line( $source ) ) ) ), '_' );
			$base = rtrim( substr( (string) preg_replace( '/^[0-9_]+/', '', $base ), 0, 36 ), '_' );
			if ( '' !== $base ) {
				break;
			}
		}
		$base = '' !== $base ? $base : 'field';
		$key  = $base;
		for ( $n = 2; isset( $taken[ $key ] ); $n++ ) {
			$key = $base . '_' . $n;
		}
		return $key;
	}

	/**
	 * The name of a parameter of the address, or nothing.
	 *
	 * @param mixed $name Name.
	 * @return string
	 */
	public static function parameter( $name ) {
		return is_string( $name ) && preg_match( '/^[A-Za-z0-9_\-]{1,60}$/D', $name ) ? $name : '';
	}

	/**
	 * Cleans one field.
	 *
	 * @param array  $field Field.
	 * @param string $id    Id.
	 * @param string $key   Key.
	 * @param string $type  Type.
	 * @return array
	 */
	private static function field( array $field, $id, $key, $type ) {
		$default = Cleaner::at( $field, 'default' );
		$errors  = array();
		foreach ( (array) Cleaner::at( $field, 'errors', array() ) as $code => $text ) {
			$code = (string) preg_replace( '/[^a-z0-9_:-]/', '', strtolower( (string) $code ) );
			if ( '' !== $code && '' !== self::line( $text ) ) {
				$errors[ $code ] = self::line( $text );
			}
		}
		$logic = array();
		foreach ( (array) Cleaner::at( $field, 'logic', array() ) as $item ) {
			if ( ! is_array( $item ) || ! in_array( Cleaner::at( $item, 'action' ), self::ACTIONS, true ) ) {
				continue;
			}
			$value   = Cleaner::at( $item, 'value' );
			$logic[] = array(
				'action' => $item['action'],
				'when'   => self::group( Cleaner::at( $item, 'when', null ) ),
				'value'  => is_array( $value ) ? self::deep( $value ) : self::text( $value ),
			);
		}
		$options = array();
		foreach ( (array) Cleaner::at( $field, 'options', array() ) as $option ) {
			if ( ! is_array( $option ) ) {
				continue;
			}
			$label = self::line( Cleaner::at( $option, 'label' ) );
			$value = self::line( Cleaner::at( $option, 'value' ) );
			$value = '' !== $value ? $value : $label;
			// Two options with one value are kept: check() reports them, dropping one would lose it.
			if ( '' === $value ) {
				continue;
			}
			$options[] = array(
				'value' => $value,
				'label' => '' !== $label ? $label : $value,
				'when'  => self::group( Cleaner::at( $option, 'when', null ) ),
			);
		}
		$clean = array(
			'id'             => $id,
			'key'            => $key,
			'type'           => $type,
			'label'          => self::line( Cleaner::at( $field, 'label' ) ),
			'help'           => self::rich( Cleaner::at( $field, 'help' ) ),
			'placeholder'    => self::line( Cleaner::at( $field, 'placeholder' ) ),
			'default'        => is_array( $default ) ? self::deep( $default ) : self::text( $default ),
			'required'       => rest_sanitize_boolean( Cleaner::at( $field, 'required', false ) ),
			'width'          => Cleaner::choice( Cleaner::at( $field, 'width' ), self::WIDTHS ),
			'label_position' => Cleaner::choice( Cleaner::at( $field, 'label_position' ), array( '', 'top', 'side', 'inside' ) ),
			'class'          => implode( ' ', array_filter( array_map( 'sanitize_html_class', explode( ' ', self::line( Cleaner::at( $field, 'class' ) ) ) ) ) ),
			'sensitive'      => rest_sanitize_boolean( Cleaner::at( $field, 'sensitive', false ) ),
			'errors'         => $errors,
			'logic'          => $logic,
			'options'        => $options,
			'prefill'        => self::parameter( Cleaner::at( $field, 'prefill' ) ),
		);
		$extra = array_diff_key( $field, $clean );
		$known = Fields::get( $type );
		if ( ! $known ) {
			// An add-on that is switched off must not cost the owner its settings.
			return $clean + self::deep( $extra );
		}
		// A consent ticked in advance is none, whether by a start value, the address or a rule.
		if ( 'consent' === $known->group() ) {
			$clean['default'] = '';
			$clean['prefill'] = '';
			$clean['logic']   = array_values(
				array_filter(
					$clean['logic'],
					static function ( $rule ) {
						return 'set' !== $rule['action'];
					}
				)
			);
		}
		// Never for a consent, a password, a composed value or what is marked as sensitive.
		if ( $clean['sensitive'] || ! $known->prefillable() ) {
			$clean['prefill'] = '';
		}
		// The type may give a common key another default, used only when the document has none.
		$defaults = $known->defaults();
		foreach ( array_intersect_key( array_diff_key( $defaults, $field ), $clean ) as $name => $value ) {
			$clean[ $name ] = $value;
		}
		return array_intersect_key( $known->sanitize_config( $clean + $extra + $defaults ), $clean + $defaults );
	}

	/**
	 * The mark kept of the original a translation was made from.
	 *
	 * @param string $text Original.
	 * @return string
	 */
	public static function source_hash( $text ): string {
		return substr( md5( (string) $text ), 0, 12 );
	}

	/**
	 * The originals that may have a translation.
	 *
	 * @param array $doc Clean document.
	 * @return array Path => text.
	 */
	private static function originals( array $doc ) {
		$texts = self::texts( $doc );
		// A message that is not shown now keeps its translations, for when it is shown again.
		foreach ( $doc['confirmations'] as $item ) {
			if ( '' !== $item['message'] ) {
				$texts[ 'confirmation.' . $item['id'] . '.message' ] = $item['message'];
			}
		}
		return $texts;
	}

	/**
	 * One mark for every translation: the one recorded, or that of the present original.
	 *
	 * @param array $sources Locale => path => mark, as given.
	 * @param array $doc     Clean document with its translations.
	 * @return array
	 */
	private static function sources( array $sources, array $doc ) {
		$texts = self::originals( $doc );
		$clean = array();
		foreach ( $doc['translations'] as $locale => $map ) {
			foreach ( array_keys( $map ) as $path ) {
				$mark = isset( $sources[ $locale ][ $path ] ) ? $sources[ $locale ][ $path ] : '';
				if ( is_string( $mark ) && preg_match( '/^[0-9a-f]{12}$/D', $mark ) ) {
					$clean[ $locale ][ $path ] = $mark;
				} elseif ( isset( $texts[ $path ] ) ) {
					$clean[ $locale ][ $path ] = self::source_hash( $texts[ $path ] );
				}
			}
		}
		return $clean;
	}

	/**
	 * The marks of a copy that replaces another. A new or rewritten translation belongs to the
	 * present original. An untouched one keeps its mark, whatever an editor that read the form
	 * earlier sends back, unless it is sent as made from the present original.
	 *
	 * @param array $doc   Clean document to be stored.
	 * @param array $old   Clean document that is stored.
	 * @param array $given The marks that were sent, before cleaning added the missing ones.
	 * @return array The document to store.
	 */
	public static function restamp( array $doc, array $old, array $given ): array {
		$texts = self::originals( $doc );
		foreach ( $doc['translations'] as $locale => $map ) {
			foreach ( $map as $path => $text ) {
				if ( ! isset( $texts[ $path ] ) ) {
					continue;
				}
				$now    = self::source_hash( $texts[ $path ] );
				$same   = isset( $old['translations'][ $locale ][ $path ], $old['translation_sources'][ $locale ][ $path ] ) && $old['translations'][ $locale ][ $path ] === $text;
				$marked = isset( $given[ $locale ][ $path ] ) ? $given[ $locale ][ $path ] : '';

				$doc['translation_sources'][ $locale ][ $path ] = $same && $marked !== $now ? $old['translation_sources'][ $locale ][ $path ] : $now;
			}
		}
		return $doc;
	}

	/**
	 * Keeps the translations whose path still exists.
	 *
	 * @param array $translations Locale => path => text.
	 * @param array $doc          Clean document.
	 * @return array
	 */
	private static function translations( array $translations, array $doc ) {
		$texts = self::originals( $doc );
		// The texts of a type that is switched off are unknown: keep all of its field.
		$unknown = array();
		foreach ( $doc['fields'] as $field ) {
			if ( ! Fields::get( $field['type'] ) ) {
				$unknown[] = 'field.' . $field['key'] . '.';
			}
		}
		$clean = array();
		foreach ( $translations as $locale => $map ) {
			if ( '' === Cleaner::locale( $locale ) || ! is_array( $map ) ) {
				continue;
			}
			foreach ( $map as $path => $text ) {
				$keep = isset( $texts[ $path ] );
				foreach ( $unknown as $prefix ) {
					$keep = $keep || 0 === strpos( $path, $prefix );
				}
				$text = self::translation( $path, $text );
				if ( $keep && '' !== $text ) {
					$clean[ $locale ][ $path ] = $text;
				}
			}
		}
		return $clean;
	}

	/**
	 * Cleans a translated text as its original is cleaned.
	 *
	 * @param string $path Path.
	 * @param mixed  $text Text.
	 * @return string
	 */
	private static function translation( $path, $text ) {
		if ( preg_match( '/^(notification\.[^.]+\.message|confirmation\.[^.]+\.message|settings\.limit\.message|field\.[a-z0-9_]+\.(content|help))$/D', $path ) ) {
			return self::rich( $text );
		}
		// A translation of a plain setting may hold several lines; labels and the like do not.
		return preg_match( '/^(title$|settings\.|notification\.|field\.[a-z0-9_]+\.(label$|placeholder$|option\.|error\.))/D', $path ) ? self::line( $text ) : self::text( $text );
	}
}
