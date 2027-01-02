<?php
/**
 * The form document: cleaning and translations.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Schema.
 */
class Schema {

	const FIELD_KEYS = array( 'id', 'key', 'type', 'label', 'help', 'placeholder', 'default', 'required', 'width', 'label_position', 'class', 'sensitive', 'errors', 'logic', 'options', 'prefill', 'icon', 'icon_position', 'tooltip', 'help_position', 'part_labels', 'part_placeholders', 'style' );

	const WIDTHS = array( 'full', 'half', 'third', 'two-thirds', 'quarter', 'three-quarters', 'sixth', 'five-sixths' );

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

		$clean['translations']        = Schema_Texts::translations( (array) Cleaner::at( $doc, 'translations', array() ), $clean );
		$clean['translation_sources'] = Schema_Texts::sources( (array) Cleaner::at( $doc, 'translation_sources', array() ), $clean );
		return $clean;
	}

	/**
	 * Every translatable, non-empty text of a document.
	 *
	 * @param array $doc Document.
	 * @return array Path => text.
	 */
	public static function texts( array $doc ): array {
		return Schema_Texts::texts( $doc );
	}

	/**
	 * The texts that every field has, whatever its type.
	 *
	 * @param array $field Field.
	 * @return array Suffix => text.
	 */
	public static function common_texts( array $field ) {
		return Schema_Texts::common_texts( $field );
	}

	/**
	 * The document with the texts of a language; the main language where one is missing.
	 *
	 * @param array  $doc  Document.
	 * @param string $lang Locale.
	 * @return array
	 */
	public static function localize( array $doc, $lang ): array {
		return Schema_Texts::localize( $doc, $lang );
	}

	/**
	 * Paths that have no translation in a language.
	 *
	 * @param array  $doc  Document.
	 * @param string $lang Locale.
	 * @return string[]
	 */
	public static function missing( array $doc, $lang ): array {
		return Schema_Texts::missing( $doc, $lang );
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
		$fields = Repeater\Rows::lift( array_values( array_filter( (array) $fields, 'is_array' ) ) );
		// Written keys are reserved first: a new field never takes the key of another.
		$reserved = array();
		foreach ( Repeater\Rows::flat( $fields ) as $field ) {
			if ( self::is_key( Cleaner::at( $field, 'key' ) ) ) {
				$reserved[ $field['key'] ] = true;
			}
		}
		$ids  = array();
		$keys = array();
		return self::every( $fields, $ids, $keys, $reserved );
	}

	/**
	 * Cleans a list of fields. Keys and ids are unique in the whole document, those in the rows of a
	 * group included.
	 *
	 * @param array[] $fields   Fields.
	 * @param array   $ids      Ids in use.
	 * @param array   $keys     Keys in use.
	 * @param array   $reserved Keys written somewhere in the document.
	 * @param bool    $inside   Whether they are the fields of a group.
	 * @return array[]
	 */
	private static function every( array $fields, array &$ids, array &$keys, array $reserved, $inside = false ) {
		$clean = array();
		foreach ( $fields as $field ) {
			$type = Cleaner::at( $field, 'type' );
			$type = is_string( $type ) && preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $type ) ? $type : 'text';
			$key  = Cleaner::at( $field, 'key' );
			if ( ! self::is_key( $key ) || isset( $keys[ $key ] ) ) {
				$key = self::key( $field, $type, $keys + $reserved );
			}
			$keys[ $key ] = true;
			$one          = self::field( $field, Cleaner::id( Cleaner::at( $field, 'id' ), 'f', $ids ), $key, $type );
			if ( 'repeater' === $type && ! $inside ) {
				$one['fields'] = self::every( $field['fields'], $ids, $keys, $reserved, true );
			}
			$clean[] = $inside ? Repeater\Rows::inner( $one ) : $one;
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
	 * The name of an icon of the library, or nothing.
	 *
	 * @param mixed $name Name.
	 * @return string
	 */
	public static function icon( $name ) {
		return is_string( $name ) && preg_match( '/^[a-z0-9]+(-[a-z0-9]+){0,7}$/D', $name ) ? substr( $name, 0, 60 ) : '';
	}

	/**
	 * Texts of the parts of a composed field.
	 *
	 * @param mixed $texts Part => text.
	 * @return array Without the empty ones.
	 */
	private static function parts( $texts ) {
		$clean = array();
		foreach ( (array) $texts as $part => $text ) {
			if ( self::is_key( $part ) && '' !== self::line( $text ) ) {
				$clean[ $part ] = self::line( $text );
			}
		}
		return $clean;
	}

	/**
	 * What an option may carry besides its value and label. Only what is there is kept.
	 *
	 * @param array $option Option as given.
	 * @return array icon, image (id in the media library), description, amount (for calculations).
	 */
	private static function option_extras( array $option ) {
		$amount = self::line( Cleaner::at( $option, 'amount' ) );
		return array_filter(
			array(
				'icon'        => self::icon( Cleaner::at( $option, 'icon' ) ),
				'image'       => absint( is_scalar( Cleaner::at( $option, 'image', 0 ) ) ? Cleaner::at( $option, 'image', 0 ) : 0 ),
				'description' => self::line( Cleaner::at( $option, 'description' ) ),
				'amount'      => preg_match( '/^-?\d{1,12}(\.\d{1,6})?$/D', $amount ) ? $amount : '',
			),
			static function ( $value ) {
				return '' !== $value && 0 !== $value;
			}
		);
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
			) + self::option_extras( $option );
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
			'label_position' => Cleaner::choice( Cleaner::at( $field, 'label_position' ), array( '', 'top', 'side', 'inside', 'hidden' ) ),
			'class'          => implode( ' ', array_filter( array_map( 'sanitize_html_class', explode( ' ', self::line( Cleaner::at( $field, 'class' ) ) ) ) ) ),
			'sensitive'      => rest_sanitize_boolean( Cleaner::at( $field, 'sensitive', false ) ),
			'errors'         => $errors,
			'logic'          => $logic,
			'options'        => $options,
			'prefill'        => self::parameter( Cleaner::at( $field, 'prefill' ) ),
			'icon'           => self::icon( Cleaner::at( $field, 'icon' ) ),
			'icon_position'  => Cleaner::choice( Cleaner::at( $field, 'icon_position' ), array( 'start', 'end', 'label' ) ),
			'tooltip'        => self::line( Cleaner::at( $field, 'tooltip' ) ),
			'help_position'  => Cleaner::choice( Cleaner::at( $field, 'help_position' ), array( 'below', 'above' ) ),
			'part_labels'    => self::parts( Cleaner::at( $field, 'part_labels', array() ) ),
			'part_placeholders' => self::parts( Cleaner::at( $field, 'part_placeholders', array() ) ),
			// What this field looks like, when it differs from the form: the same keys as the design.
			'style'          => self::design( Cleaner::at( $field, 'style', array() ) ),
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
		// A document of the first version has every common key of then, and none of the later ones.
		$old      = isset( $field['errors'], $field['logic'], $field['prefill'] ) && ! array_key_exists( 'icon', $field );
		$defaults = $known->inherited( $field, $old ) + $known->defaults();
		foreach ( array_intersect_key( array_diff_key( $defaults, $field ), $clean ) as $name => $value ) {
			$clean[ $name ] = $value;
		}
		$left   = Fields::left_over( array( 'type' => $type ) + $field, array_diff_key( $extra, $defaults ) );
		$result = array_intersect_key( $known->sanitize_config( $clean + $extra + $defaults ), $clean + $defaults );
		return $left ? $result + array( 'left_over' => self::deep( $left ) ) : $result;
	}

	/**
	 * The mark kept of the original a translation was made from.
	 *
	 * @param string $text Original.
	 * @return string
	 */
	public static function source_hash( $text ): string {
		return Schema_Texts::source_hash( $text );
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
		return Schema_Texts::restamp( $doc, $old, $given );
	}
}
