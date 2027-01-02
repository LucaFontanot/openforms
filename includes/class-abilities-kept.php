<?php
/**
 * The fields an assistant keeps as they are: published consents, and fields that decide.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Part of Abilities_Guard.
 *
 * @internal
 */
class Abilities_Kept {

	/** A consent that was published stays as asked: words, rules and what surrounds it. */
	public static function consents( array $base, array $after, array $versions ) {
		$keys = self::consent_keys( $versions );
		// "class" can hide it: only these two change nothing for who reads it.
		$free = array( 'width', 'placeholder' );
		foreach ( $keys as $key ) {
			if ( Abilities_Guard::differs( self::asked( $base, $key, $free ), self::asked( $after, $key, $free ) ) ) {
				return Abilities_Guard::no( "field.$key", __( 'it is a published consent: its words in every language, whether it is required, its class and rules and the page and section around it stay', 'liberonda-forms' ) );
			}
		}
		if ( ! $keys || $base['language'] === $after['language'] ) {
			return null;
		}
		foreach ( array_unique( array_merge( $base['languages'], $after['languages'] ) ) as $locale ) {
			$old = array_column( Schema::localize( $base, $locale )['fields'], null, 'key' );
			$new = array_column( Schema::localize( $after, $locale )['fields'], null, 'key' );
			foreach ( $keys as $key ) {
				if ( isset( $old[ $key ] ) && array( $old[ $key ]['label'], $old[ $key ]['help'] ) !== array( $new[ $key ]['label'], $new[ $key ]['help'] ) ) {
					return Abilities_Guard::no( 'language', __( 'visitors would read another text of a published consent', 'liberonda-forms' ) );
				}
			}
		}
		return null;
	}

	/** A consent that is made or moved is not made invisible. */
	public static function visible_consents( array $base, array $after ) {
		$had = array_column( $base['fields'], null, 'key' );
		foreach ( $after['fields'] as $field ) {
			$type = Fields::get( $field['type'] );
			if ( ! $type || 'consent' !== $type->group() ) {
				continue;
			}
			foreach ( array_merge( array( $field ), self::around( $after, $field['key'] ) ) as $one ) {
				if ( $one['class'] !== ( isset( $had[ $one['key'] ] ) ? $had[ $one['key'] ]['class'] : '' ) ) {
					return Abilities_Guard::no( "field.{$one['key']}.class", __( 'a class can hide a consent from the person who is asked', 'liberonda-forms' ) );
				}
			}
		}
		return null;
	}

	/** Keys of published consents. A type that is not there may be one. */
	public static function consent_keys( array $versions ) {
		$keys = array();
		foreach ( $versions as $doc ) {
			foreach ( Repeater\Rows::flat( $doc['fields'] ) as $field ) {
				$type = Fields::get( $field['type'] );
				if ( ! $type || 'consent' === $type->group() ) {
					$keys[ $field['key'] ] = true;
				}
			}
		}
		return array_map( 'strval', array_keys( $keys ) );
	}

	/**
	 * A field whose value chooses who gets an e-mail or where the visitor is sent, and whatever
	 * that value depends on, keeps everything that decides the value.
	 */
	public static function deciding( array $base, array $after, array $versions ) {
		$docs = array_merge( $versions, array( $base ) );
		$keys = array();
		foreach ( $docs as $doc ) {
			$keys += array_flip( self::decides( $doc ) );
		}
		// A consent is asked or not by the values its rules read.
		foreach ( $docs as $doc ) {
			foreach ( self::consent_keys( $versions ) as $key ) {
				$keys += array_flip( self::reads( $doc, $key ) );
			}
		}
		$error = self::first_address( $base, $after, $docs );
		if ( $error ) {
			return $error;
		}
		do {
			$count = count( $keys );
			foreach ( array_keys( $keys ) as $key ) {
				foreach ( $docs as $doc ) {
					$keys += array_flip( self::reads( $doc, (string) $key ) );
				}
			}
		} while ( count( $keys ) > $count );

		$free = array_merge( Abilities_Guard::LOOKS, array( 'label', 'help', 'errors', 'required', 'sensitive' ) );
		foreach ( array_keys( $keys ) as $key ) {
			$key = (string) $key;
			$said = self::choices_said( $base, $key );
			if ( Abilities_Guard::differs( self::asked( $base, $key, $free, false ), self::asked( $after, $key, $free, false ) ) || self::choices_said( $after, $key ) != $said ) {
				return Abilities_Guard::no( "field.$key", __( 'its value decides who gets an e-mail or where the visitor is sent: its key, type, initial value, choices and rules stay', 'liberonda-forms' ) );
			}
		}
		return null;
	}

	/** Translations of the choices of a field. */
	private static function choices_said( array $doc, $key ) {
		$out = array();
		foreach ( (array) Abilities_Guard::at( $doc, 'translations' ) as $locale => $texts ) {
			foreach ( (array) $texts as $path => $text ) {
				if ( 0 === strpos( $path, "field.$key.option." ) ) {
					$out[ "$locale $path" ] = $text;
				}
			}
		}
		return $out;
	}

	/** The copy without a chosen field goes to the first e-mail field that is filled in. */
	private static function takes_first( array $doc ) {
		$copy = $doc['settings']['copy'];
		return ( 'off' !== $copy['mode'] && '' === $copy['email_field'] ) || After\Parts::takes_first( $doc );
	}

	/** Ids of the e-mail fields, in order. */
	private static function emails( array $doc ) {
		return array_column( array_filter( $doc['fields'], array( self::class, 'is_email_field' ) ), 'id' );
	}

	private static function is_email_field( array $field ) {
		return 'email' === $field['type'];
	}

	/** While the copy takes the first address, no address is put before those that are there. */
	private static function first_address( array $base, array $after, array $docs ) {
		if ( ! array_filter( array_map( array( self::class, 'takes_first' ), $docs ) ) ) {
			return null;
		}
		$old = self::emails( $base );
		if ( array_slice( self::emails( $after ), 0, count( $old ) ) !== $old || ( ! $old && self::emails( $after ) ) ) {
			return Abilities_Guard::no( 'fields', __( 'the copy to the sender goes to the first e-mail field: none is put before the one in use', 'liberonda-forms' ) );
		}
		return null;
	}

	/**
	 * Keys a document reads to choose recipients and redirects, also those no field has: a field
	 * added with such a key would decide.
	 */
	public static function decides( array $doc ) {
		$texts  = array();
		$groups = array();
		$keys   = array();
		foreach ( (array) Abilities_Guard::at( $doc, 'notifications' ) as $item ) {
			$texts  = array_merge( $texts, $item['to'], $item['cc'], $item['bcc'], array_column( $item['routes'], 'to' ), array( $item['reply_to'] ) );
			$groups = array_merge( $groups, array_column( $item['routes'], 'when' ), array( $item['when'] ) );
			$keys[] = $item['reply_to'];
			if ( 'date' === $item['delay']['mode'] ) {
				$keys[] = $item['delay']['field'];
			}
		}
		$keys[]    = $doc['settings']['copy']['email_field'];
		if ( $doc['settings']['optin']['enabled'] ) {
			$keys[] = $doc['settings']['optin']['field'];
			// Without a choice the first address is asked.
			if ( '' === $doc['settings']['optin']['field'] ) {
				$keys = array_merge( $keys, self::emails( $doc ) );
			}
		}
		// Files, accounts, posts and public tables.
		$keys   = array_merge( $keys, ...array_values( After\Parts::keys( $doc ) ) );
		$texts  = array_merge( $texts, ...array_values( After\Parts::words( $doc ) ) );
		$groups = array_merge( $groups, After\Parts::groups( $doc ) );
		if ( After\Parts::takes_first( $doc ) ) {
			$keys = array_merge( $keys, array_column( array_filter( $doc['fields'], array( self::class, 'is_email_field' ) ), 'key' ) );
		}
		$redirects = false;
		foreach ( (array) Abilities_Guard::at( $doc, 'confirmations' ) as $item ) {
			if ( 'message' !== $item['type'] ) {
				$redirects = true;
				$texts[]   = $item['url'];
			}
		}
		if ( $redirects ) {
			$groups = array_merge( $groups, array_column( $doc['confirmations'], 'when' ) );
		}
		if ( self::takes_first( $doc ) ) {
			$keys = array_merge( $keys, array_column( array_filter( $doc['fields'], array( self::class, 'is_email_field' ) ), 'key' ) );
		}
		foreach ( (array) Abilities_Guard::at( $doc, 'integrations' ) as $item ) {
			foreach ( isset( $item['settings'] ) ? (array) $item['settings'] : array() as $value ) {
				if ( is_string( $value ) ) {
					$texts[] = $value;
					// Also a key no field has yet: the field that gets it would be read.
					if ( preg_match( '/^[a-z][a-z0-9_]{0,39}$/', $value ) ) {
						$keys[] = $value;
					}
				}
			}
			foreach ( isset( $item['feeds'] ) ? (array) $item['feeds'] : array() as $feed ) {
				$keys[]   = $feed['consent'];
				$groups[] = $feed['when'];
				$texts    = array_merge( $texts, array_filter( $feed['values'], 'is_string' ), array_column( $feed['custom'], 'value' ) );
			}
		}
		return array_values( array_unique( array_filter( array_merge( $keys, self::named( $texts ), self::ruled( $groups ) ), 'strlen' ) ) );
	}

	/** Keys the value or the showing of one field depends on. */
	public static function reads( array $doc, $key ) {
		$fields = array_column( $doc['fields'], null, 'key' );
		if ( ! isset( $fields[ $key ] ) ) {
			return array();
		}
		$texts  = array();
		$groups = array();
		foreach ( array_merge( array( $fields[ $key ] ), self::around( $doc, $key ) ) as $field ) {
			$groups = array_merge( $groups, array_column( $field['logic'], 'when' ), array_column( $field['options'], 'when' ) );
			foreach ( $field['logic'] as $rule ) {
				$texts[] = is_string( $rule['value'] ) ? $rule['value'] : '';
			}
			$texts[] = is_string( $field['default'] ) ? $field['default'] : '';
		}
		$keys = array_merge( self::named( $texts ), self::ruled( $groups ) );
		if ( ! empty( $fields[ $key ]['country_field'] ) ) {
			$keys[] = $fields[ $key ]['country_field'];
		}
		if ( 'calculation' === $fields[ $key ]['type'] ) {
			$keys = array_merge( $keys, Calculations::reads( $fields[ $key ] ) );
		}
		if ( 'repeater' === $fields[ $key ]['type'] && is_string( $fields[ $key ]['fields'] ) ) {
			// Its rows are what is written in them, and as many as another field may say.
			$keys = array_merge( $keys, explode( ' ', $fields[ $key ]['fields'] ), array( $fields[ $key ]['rows_from'] ) );
			$keys = array_values( array_filter( $keys, 'strlen' ) );
		}
		return $keys;
	}

	/** Keys named by {field:key} tags. */
	public static function named( array $texts ) {
		preg_match_all( '/\{field:([a-z0-9_]+)/', implode( ' ', $texts ), $found );
		return $found[1];
	}

	/** Keys that conditions look at. */
	public static function ruled( array $groups ) {
		$keys = array();
		foreach ( array_filter( $groups ) as $group ) {
			foreach ( $group['rules'] as $rule ) {
				$keys = array_merge( $keys, isset( $rule['rules'] ) ? self::ruled( array( $rule ) ) : array( $rule['field'] ) );
			}
		}
		return $keys;
	}

	/** The page, the section and the group a field stands in. */
	public static function around( array $doc, $key ) {
		$fields = array_values( $doc['fields'] );
		$index  = array_search( $key, array_column( $fields, 'key' ), true );
		if ( false === $index ) {
			return array();
		}
		$parents = Logic::parents( $fields );
		$by_key  = array_column( $fields, null, 'key' );
		$around  = $parents[ $index ];
		foreach ( $fields as $one ) {
			// Here a group names the fields in it: Repeater\Rows::level().
			if ( 'repeater' === $one['type'] && is_string( $one['fields'] ) && in_array( $key, explode( ' ', $one['fields'] ), true ) ) {
				$around[] = $one['key'];
			}
		}
		return array_values( array_intersect_key( $by_key, array_flip( $around ) ) );
	}

	/**
	 * A field as it is asked: itself without $free, the rules around it, and for a consent its
	 * translations.
	 */
	private static function asked( array $doc, $key, array $free, $words = true ) {
		$fields = array_column( $doc['fields'], null, 'key' );
		if ( ! isset( $fields[ $key ] ) ) {
			return null;
		}
		$field = array_diff_key( $fields[ $key ], array_flip( $free ) );
		if ( ! $words ) {
			// What a choice says is what the person chooses by: it stays with its value.
			$field['options'] = $fields[ $key ]['options'];
		}
		$around = array();
		foreach ( self::around( $doc, $key ) as $parent ) {
			// A page or section without rules or class changes nothing about whether it is asked.
			if ( $parent['logic'] || ( $words && '' !== $parent['class'] ) ) {
				$around[] = array( $parent['key'], $parent['logic'], $words ? $parent['class'] : '' );
			}
		}
		$said = array();
		foreach ( $words ? (array) Abilities_Guard::at( $doc, 'translations' ) : array() as $locale => $texts ) {
			foreach ( (array) $texts as $path => $text ) {
				if ( 0 === strpos( $path, "field.$key." ) ) {
					$said[ "$locale $path" ] = $text;
				}
			}
		}
		ksort( $said );
		return array( $field, $around, $said );
	}
}
