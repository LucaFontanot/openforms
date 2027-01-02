<?php
/**
 * What a publication changes.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * For the answer of publish-form, so that a person can be told.
 *
 * @internal
 */
class Abilities_Changes {

	/**
	 * What differs between two documents, one setting at a time.
	 *
	 * @return array[] path, change (added, removed, changed), before and after as text.
	 */
	public static function between( array $from, array $to ) {
		$old = self::flat( $from );
		$new = self::flat( $to );
		$out = array();
		foreach ( array_keys( $old + $new ) as $path ) {
			$before = isset( $old[ $path ] ) ? $old[ $path ] : null;
			$after  = isset( $new[ $path ] ) ? $new[ $path ] : null;
			if ( $before !== $after ) {
				$out[] = array(
					'path'   => (string) $path,
					'change' => null === $before ? 'added' : ( null === $after ? 'removed' : 'changed' ),
					'before' => (string) $before,
					'after'  => (string) $after,
				);
			}
		}
		return $out;
	}

	/** Path => text. Fields are named by key, e-mails and confirmations by id. */
	private static function flat( array $doc ) {
		unset( $doc['schema'], $doc['translation_sources'], $doc['version'] );
		foreach ( isset( $doc['fields'] ) ? $doc['fields'] : array() as $i => $field ) {
			$inside = Repeater\Rows::fields( $field );
			if ( $inside ) {
				$doc['fields'][ $i ]['fields']      = array_column( $inside, null, 'key' );
				$doc['fields'][ $i ]['field_order'] = implode( ', ', array_column( $inside, 'key' ) );
			}
		}
		if ( isset( $doc['fields'] ) ) {
			$doc['field_order'] = implode( ', ', array_column( $doc['fields'], 'key' ) );
		}
		foreach ( array( 'fields' => 'key', 'notifications' => 'id', 'confirmations' => 'id' ) as $part => $name ) {
			if ( isset( $doc[ $part ] ) ) {
				$doc[ $part ] = array_column( $doc[ $part ], null, $name );
			}
		}
		$out  = array();
		$walk = static function ( $value, $path ) use ( &$walk, &$out ) {
			$value = is_object( $value ) ? (array) $value : $value;
			// A list of values is one setting.
			if ( is_array( $value ) && $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
				foreach ( $value as $key => $item ) {
					$walk( $item, '' === $path ? (string) $key : "$path.$key" );
				}
			} elseif ( '' !== $value && array() !== $value && null !== $value ) {
				$out[ $path ] = is_string( $value ) ? $value : (string) wp_json_encode( $value );
			}
		};
		$walk( $doc, '' );
		return $out;
	}
}
