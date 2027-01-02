<?php
/**
 * What the parts of "After sending" mean for the rest of the form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Which fields they read, which rights they need, and what cannot travel to another site.
 *
 * @internal
 */
class Parts {

	private static function on( array $doc ) {
		$out = array();
		foreach ( array_keys( After::PARTS ) as $name ) {
			if ( ! empty( $doc['settings'][ $name ]['enabled'] ) ) {
				$out[ $name ] = $doc['settings'][ $name ];
			}
		}
		return $out;
	}

	/** Fields the parts take values from: name of the part => keys. */
	public static function keys( array $doc ) {
		$out = array();
		foreach ( self::on( $doc ) as $name => $part ) {
			$keys = array();
			foreach ( $part as $key => $value ) {
				if ( is_string( $value ) && '_field' === substr( $key, -6 ) ) {
					$keys[] = $value;
				}
			}
			foreach ( array( 'map', 'terms', 'meta', 'blocks' ) as $list ) {
				foreach ( isset( $part[ $list ] ) ? $part[ $list ] : array() as $row ) {
					$keys[] = $row['field'];
					$keys   = array_merge( $keys, isset( $row['keys'] ) ? $row['keys'] : array() );
				}
			}
			$keys         = array_merge( $keys, isset( $part['fields'] ) ? $part['fields'] : array(), isset( $part['edit_fields'] ) ? $part['edit_fields'] : array() );
			$out[ $name ] = array_values( array_unique( array_filter( $keys ) ) );
		}
		foreach ( isset( $doc['confirmations'] ) ? (array) $doc['confirmations'] : array() as $item ) {
			if ( ! empty( $item['pass'] ) ) {
				$out['pass'] = array_merge( isset( $out['pass'] ) ? $out['pass'] : array(), $item['pass'] );
			}
		}
		return $out;
	}

	/** Texts with placeholders: name of the part => list. */
	public static function words( array $doc ) {
		$out = array();
		foreach ( self::on( $doc ) as $name => $part ) {
			array_walk_recursive(
				$part,
				static function ( $value ) use ( &$out, $name ) {
					if ( is_string( $value ) && false !== strpos( $value, '{' ) ) {
						$out[ $name ][] = $value;
					}
				}
			);
		}
		return $out;
	}

	/** Conditions of the parts and of their files. */
	public static function groups( array $doc ) {
		$out = array();
		foreach ( self::on( $doc ) as $part ) {
			$out[] = $part['when'];
			foreach ( isset( $part['files'] ) ? $part['files'] : array() as $file ) {
				$out[] = $file['when'];
			}
		}
		return array_values( array_filter( $out ) );
	}

	/** Whether a part writes to the first e-mail field because none was chosen. */
	public static function takes_first( array $doc ) {
		foreach ( self::on( $doc ) as $part ) {
			if ( isset( $part['email_field'] ) && '' === $part['email_field'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Why somebody may not save a form: making accounts needs the right to make them, and so on.
	 *
	 * @param array      $doc Clean document as it would be.
	 * @param array|null $old Document as it is.
	 * @return \WP_Error|null
	 */
	public static function refused( array $doc, $old = null ) {
		$needs = array(
			'account' => array( 'create_users', __( 'You may not change how this form makes accounts: that needs the right to create users.', 'liberonda-forms' ) ),
			'post'    => array( 'edit_others_posts', __( 'You may not change how this form writes posts: that needs the right to edit posts of others.', 'liberonda-forms' ) ),
			'front'   => array( 'liberonda_forms_read_entries', __( 'You may not change which entries pages show: that needs the right to read entries.', 'liberonda-forms' ) ),
		);
		foreach ( $needs as $name => $need ) {
			$was = isset( $old['settings'][ $name ] ) ? $old['settings'][ $name ] : call_user_func( array( After::PARTS[ $name ], 'clean' ), array() );
			if ( isset( $doc['settings'][ $name ] ) && $doc['settings'][ $name ] != $was && ! current_user_can( $need[0] ) ) { // phpcs:ignore Universal.Operators.StrictComparisons -- the order of the keys does not matter.
				return Rest::error( 'liberonda_forms_right', $need[1], 403 );
			}
		}
		return null;
	}

	/**
	 * The document for a file: numbers of this site mean something else elsewhere, and accounts,
	 * posts and public answers are turned on by a person who looked.
	 *
	 * @param array $doc  Document.
	 * @param array $left Gets the names of what was left out.
	 * @return array
	 */
	public static function portable( array $doc, array &$left ) {
		foreach ( array_keys( self::on( $doc ) ) as $name ) {
			if ( in_array( $name, array( 'account', 'post', 'front' ), true ) ) {
				$left[]                              = $name;
				$doc['settings'][ $name ]['enabled'] = false;
			}
		}
		if ( ! empty( $doc['settings']['post']['author'] ) ) {
			$doc['settings']['post']['author'] = 0;
		}
		foreach ( isset( $doc['settings']['download']['files'] ) ? $doc['settings']['download']['files'] : array() as $i => $file ) {
			if ( 'link' !== $file['kind'] && '' !== $file['ref'] && '0' !== $file['ref'] ) {
				$left[] = 'download';
				$doc['settings']['download']['files'][ $i ]['ref'] = '';
			}
		}
		if ( ! empty( $doc['settings']['pdf']['logo'] ) ) {
			$left[]                         = 'pdf';
			$doc['settings']['pdf']['logo'] = 0;
		}
		foreach ( isset( $doc['settings']['pdf']['blocks'] ) ? $doc['settings']['pdf']['blocks'] : array() as $i => $block ) {
			if ( $block['image'] ) {
				$left[] = 'pdf';
				$doc['settings']['pdf']['blocks'][ $i ]['image'] = 0;
			}
		}
		$left = array_values( array_unique( $left ) );
		return $doc;
	}

	/** The parts as the panel names them. */
	public static function names() {
		return array(
			'download' => __( 'Give files', 'liberonda-forms' ),
			'pdf'      => __( 'PDF', 'liberonda-forms' ),
			'calendar' => __( 'Calendar', 'liberonda-forms' ),
			'account'  => __( 'Account', 'liberonda-forms' ),
			'post'     => __( 'Post', 'liberonda-forms' ),
			'approval' => __( 'Approval', 'liberonda-forms' ),
			'front'    => __( 'Entries on pages', 'liberonda-forms' ),
		);
	}
}
