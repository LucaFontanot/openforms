<?php
/**
 * Nothing new is read out of a sensitive answer.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * A rule that looks at a sensitive answer tells what is in it: a field that is shown, filled in
 * or offered because of it says so to whoever reads the other answers. Such rules are made by a
 * person; the ones that are there stay.
 *
 * @internal
 */
class Abilities_Flow {

	/**
	 * @param array   $base  What the change starts from.
	 * @param array   $after What would be saved.
	 * @param array[] $docs  Every document that says what is sensitive.
	 * @return \WP_Error|null
	 */
	public static function refuse( array $base, array $after, array $docs ) {
		$tainted = self::tainted( array_merge( $docs, array( $base, $after ) ) );
		$new     = array_diff( self::rules( $after, $tainted ), self::rules( $base, $tainted ) );
		// A new field that is itself hidden from the assistant tells it nothing.
		$own = array_diff( Abilities_Guard::sensitive_keys( array( $after ) ), array_column( $base['fields'], 'key' ) );
		$new = array_filter(
			$new,
			static function ( $rule ) use ( $own ) {
				return ! in_array( strtok( $rule, ' ' ), $own, true );
			}
		);
		if ( ! $new ) {
			return self::preset( $base, $after, $tainted );
		}
		return Abilities_Guard::no( 'field.' . strtok( reset( $new ), ' ' ), __( 'a rule that depends on a sensitive answer, directly or through other fields, would give that answer away', 'liberonda-forms' ) );
	}

	/**
	 * Where the showing of a field tells a sensitive answer, a value set in advance turns that into
	 * something that is read in the answers.
	 */
	private static function preset( array $base, array $after, array $tainted ) {
		$old = array_column( $base['fields'], null, 'id' );
		foreach ( $after['fields'] as $field ) {
			if ( ! array_intersect_key( array_flip( Abilities_Kept::reads( $after, $field['key'] ) ), $tainted ) ) {
				continue;
			}
			$had = isset( $old[ $field['id'] ] ) ? Abilities_Guard::preset( $old[ $field['id'] ] ) : array( '', array() );
			$now = Abilities_Guard::preset( $field );
			if ( array( '', array() ) !== $now && Abilities_Guard::differs( $had, $now ) ) {
				return Abilities_Guard::no( "field.{$field['key']}", __( 'it is shown or filled by a sensitive answer: an assistant sets no value in advance on it', 'liberonda-forms' ) );
			}
		}
		return null;
	}

	/** Sensitive keys, and the keys of the fields that depend on them, however far. */
	private static function tainted( array $docs ) {
		$tainted = array_flip( Abilities_Guard::sensitive_keys( $docs ) );
		do {
			$count = count( $tainted );
			foreach ( $docs as $doc ) {
				foreach ( isset( $doc['fields'] ) ? $doc['fields'] : array() as $field ) {
					if ( ! isset( $tainted[ $field['key'] ] ) && array_intersect_key( array_flip( Abilities_Kept::reads( $doc, $field['key'] ) ), $tainted ) ) {
						$tainted[ $field['key'] ] = true;
					}
				}
			}
		} while ( count( $tainted ) > $count );
		return $tainted;
	}

	/** Every rule of a document that reads a tainted key, as "owner rule". */
	private static function rules( array $doc, array $tainted ) {
		$out   = array();
		$reads = static function ( array $groups, array $texts = array() ) use ( $tainted ) {
			return (bool) array_intersect_key( array_flip( array_merge( Abilities_Kept::ruled( $groups ), Abilities_Kept::named( $texts ) ) ), $tainted );
		};
		foreach ( isset( $doc['fields'] ) ? $doc['fields'] : array() as $field ) {
			// The page and section around a field rule it as its own rules do.
			foreach ( array_merge( array( $field ), Abilities_Kept::around( $doc, $field['key'] ) ) as $owner ) {
				foreach ( $owner['logic'] as $rule ) {
					if ( $reads( array( $rule['when'] ), array( is_string( $rule['value'] ) ? $rule['value'] : '' ) ) ) {
						$out[] = "{$field['key']} " . wp_json_encode( $rule );
					}
				}
			}
			foreach ( $field['options'] as $option ) {
				if ( $reads( array( $option['when'] ) ) ) {
					$out[] = "{$field['key']} " . wp_json_encode( array( $option['value'], $option['when'] ) );
				}
			}
			$other = array( is_string( $field['default'] ) ? $field['default'] : '' );
			$from  = isset( $field['country_field'] ) ? $field['country_field'] : '';
			if ( $reads( array(), $other ) || isset( $tainted[ $from ] ) ) {
				$out[] = "{$field['key']} " . wp_json_encode( array( $other, $from ) );
			}
			// The result of a formula tells what it was made of.
			if ( 'calculation' === $field['type'] && array_intersect_key( array_flip( Calculations::reads( $field ) ), $tainted ) ) {
				$out[] = "{$field['key']} " . wp_json_encode( $field['formula'] );
			}
		}
		foreach ( isset( $doc['confirmations'] ) ? $doc['confirmations'] : array() as $item ) {
			if ( $reads( array( $item['when'] ) ) ) {
				$out[] = "confirmation:{$item['id']} " . wp_json_encode( $item['when'] );
			}
		}
		return $out;
	}
}
