<?php
/**
 * The texts of a form document and their translations.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the texts, puts those of a language in their place, and keeps track of the original each
 * translation was made from. Schema offers the same methods to the rest of the plugin.
 */
class Schema_Texts {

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
		$texts += Form_Parts::texts( (array) Cleaner::at( $doc, 'settings', array() ) );
		foreach ( (array) Cleaner::at( $doc, 'fields', array() ) as $field ) {
			$type = Fields::get( $field['type'] );
			foreach ( $type ? $type->texts( $field ) : self::common_texts( $field ) as $suffix => $text ) {
				$texts[ 'field.' . $field['key'] . '.' . $suffix ] = $text;
			}
		}
		foreach ( (array) Cleaner::at( $doc, 'notifications', array() ) as $item ) {
			$texts[ 'notification.' . $item['id'] . '.subject' ] = $item['subject'];
			$texts[ 'notification.' . $item['id'] . '.message' ] = $item['message'];
			$texts += Mail_Design::texts( $item );
			// An e-mail made of blocks does not show its text.
			if ( Mail_Design::has_blocks( $item ) ) {
				unset( $texts[ 'notification.' . $item['id'] . '.message' ] );
			}
		}
		foreach ( (array) Cleaner::at( $doc, 'confirmations', array() ) as $item ) {
			// A message shows also before a page opens by itself.
			if ( 'message' === $item['type'] || ! empty( $item['delay'] ) ) {
				$texts[ 'confirmation.' . $item['id'] . '.message' ] = $item['message'];
				foreach ( After\Screen::texts( $item ) as $key => $text ) {
					$texts[ 'confirmation.' . $item['id'] . '.' . $key ] = $text;
				}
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
		foreach ( array( 'label', 'help', 'placeholder', 'content', 'tooltip' ) as $key ) {
			if ( isset( $field[ $key ] ) && is_string( $field[ $key ] ) ) {
				$texts[ $key ] = $field[ $key ];
			}
		}
		foreach ( (array) Cleaner::at( $field, 'options', array() ) as $option ) {
			$texts[ 'option.' . $option['value'] ] = $option['label'];
			if ( ! empty( $option['description'] ) ) {
				$texts[ 'option_description.' . $option['value'] ] = $option['description'];
			}
		}
		foreach ( array( 'part_labels', 'part_placeholders' ) as $key ) {
			foreach ( (array) Cleaner::at( $field, $key, array() ) as $part => $text ) {
				$texts[ $key . '.' . $part ] = $text;
			}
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
		$texts = self::texts( $doc ) + Standard_Texts::paths( $doc );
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
		$doc['settings'] = Form_Parts::localize( $doc['settings'], $paths );
		foreach ( $doc['notifications'] as $i => $item ) {
			$doc['notifications'][ $i ] = Mail_Design::localize( $item, $paths );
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
		foreach ( $doc['confirmations'] as $i => $item ) {
			$doc['confirmations'][ $i ] = After\Screen::localize( $item, $paths );
		}
		foreach ( $doc['fields'] as $i => $field ) {
			$doc['fields'][ $i ] = self::field( $field, 'field.' . $field['key'] . '.', $paths );
		}
		return $doc;
	}

	/**
	 * A field with its translated texts. Those of the fields in a group begin with "fields.{key}.".
	 *
	 * @param array  $field  Field.
	 * @param string $prefix Start of its paths.
	 * @param array  $paths  Path => text.
	 */
	private static function field( array $field, $prefix, array $paths ): array {
		foreach ( Repeater\Rows::fields( $field ) as $i => $inner ) {
			$field['fields'][ $i ] = self::field( $inner, $prefix . 'fields.' . $inner['key'] . '.', $paths );
		}
		foreach ( $paths as $path => $text ) {
			if ( 0 !== strpos( $path, $prefix ) ) {
				continue;
			}
			$suffix = substr( $path, strlen( $prefix ) );
			// Option values may contain dots, so only the first one separates.
			$pair = explode( '.', $suffix, 2 );
			if ( 1 === count( $pair ) ) {
				$field[ $suffix ] = $text;
			} elseif ( 'fields' === $pair[0] && isset( $field['fields'] ) ) {
				continue;
			} elseif ( 'option' === $pair[0] || 'option_description' === $pair[0] ) {
				foreach ( $field['options'] as $j => $option ) {
					if ( (string) $option['value'] === $pair[1] ) {
						$field['options'][ $j ][ 'option' === $pair[0] ? 'label' : 'description' ] = $text;
					}
				}
			} elseif ( 'matrix_rows' === $pair[0] ) {
				foreach ( $field['matrix_rows'] as $j => $row ) {
					if ( (string) $row['value'] === $pair[1] ) {
						$field['matrix_rows'][ $j ]['label'] = $text;
					}
				}
			} else {
				$field[ 'error' === $pair[0] ? 'errors' : $pair[0] ][ $pair[1] ] = $text;
			}
		}
		return $field;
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
	 * The mark kept of the original a translation was made from.
	 *
	 * @param string $text Original.
	 * @return string
	 */
	public static function source_hash( $text ): string {
		return substr( md5( (string) $text ), 0, 12 );
	}

	/**
	 * The originals that may have a translation; empty for a standard text of the plugin.
	 *
	 * @param array $doc Clean document.
	 * @return array Path => text.
	 */
	private static function originals( array $doc ) {
		// What is not shown now keeps its translations, for when it is shown again.
		$texts = self::texts( $doc ) + Standard_Texts::paths( $doc ) + array_filter( Form_Parts::originals( $doc['settings'] ), 'strlen' );
		foreach ( $doc['confirmations'] as $item ) {
			foreach ( array_filter( After\Screen::texts( $item ), 'strlen' ) as $key => $text ) {
				$texts[ 'confirmation.' . $item['id'] . '.' . $key ] = $text;
			}
			if ( '' !== $item['message'] ) {
				$texts[ 'confirmation.' . $item['id'] . '.message' ] = $item['message'];
			}
		}
		foreach ( $doc['notifications'] as $item ) {
			$texts += Mail_Design::texts( array( 'format' => 'blocks' ) + $item );
			if ( '' !== $item['message'] ) {
				$texts[ 'notification.' . $item['id'] . '.message' ] = $item['message'];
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
	public static function sources( array $sources, array $doc ) {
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
	public static function translations( array $translations, array $doc ) {
		$texts = self::originals( $doc );
		// The texts of a type that is switched off are unknown: keep all of its field.
		$unknown = array();
		foreach ( Repeater\Rows::placed( $doc['fields'] ) as $prefix => $field ) {
			if ( ! Fields::get( $field['type'] ) ) {
				$unknown[] = $prefix;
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
		if ( preg_match( '/^(notification\.[^.]+\.(?:message|blocks\.[^.]+\.html)|confirmation\.[^.]+\.message|settings\.limit\.message|settings\.[a-z0-9_]+\.(?:[a-z0-9_]+_)?(?:message|html)|field\.[a-z0-9_]+\.(?:fields\.[a-z0-9_]+\.)?(content|help))$/D', $path ) ) {
			return Cleaner::rich( $text );
		}
		// A translation of a plain setting may hold several lines; labels and the like do not.
		return preg_match( '/^(title$|settings\.|notification\.|confirmation\.[^.]+\.button_|field\.[a-z0-9_]+\.(?:fields\.[a-z0-9_]+\.)?(label$|placeholder$|tooltip$|row_title$|add_text$|option\.|option_description\.|part_labels\.|part_placeholders\.|error\.))/D', $path ) ? Cleaner::line( $text ) : Cleaner::text( $text );
	}
}
