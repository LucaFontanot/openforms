<?php
/**
 * Files of the media library that a form uses.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * A form gives its files to visitors and by e-mail. So whoever puts one in a form must be allowed
 * to read it: numbers are easy to guess, and media can belong to a private post or come from a
 * visitor. Files that are in the stored form already are not asked about again.
 *
 * @internal
 */
class Media_Check {

	/** Settings that hold the number of a file, in every part of a form. */
	const KEYS = array( 'image', 'logo', 'background_image', 'picture' );

	/** Parts of a document that can hold files. */
	const PARTS = array( 'fields', 'settings', 'notifications', 'confirmations', 'design' );

	/**
	 * Why somebody may not save a form with these files.
	 *
	 * @param array      $doc Clean document as it would be.
	 * @param array|null $old Document as it is.
	 * @return \WP_Error|null
	 */
	public static function refused( array $doc, $old = null ) {
		$not = self::closed( $doc, $old );
		if ( ! $not ) {
			return null;
		}
		return Rest::error(
			'liberonda_forms_media',
			/* translators: %s: numbers of files, for example #12, #15. */
			sprintf( __( 'You may not use these files of the media library, or they are no longer there: %s. Choose others.', 'liberonda-forms' ), '#' . implode( ', #', $not ) ),
			403,
			array( 'media' => $not )
		);
	}

	/**
	 * The document without the files this person may not use.
	 *
	 * @param array      $doc  Clean document.
	 * @param array|null $old  Document as it is stored.
	 * @param array      $left Gets the numbers that were taken out.
	 * @return array
	 */
	public static function without( array $doc, $old = null, array &$left = array() ): array {
		$left = self::closed( $doc, $old );
		return ! $left ? $doc : self::each(
			$doc,
			static function ( $id ) use ( $left ) {
				return in_array( $id, $left, true ) ? 0 : $id;
			}
		);
	}

	/**
	 * The document without any file: the numbers of one site mean other files on another.
	 *
	 * @param array $doc  Clean document.
	 * @param array $left Gets the names of the places that had files.
	 * @return array
	 */
	public static function portable( array $doc, array &$left = array() ): array {
		$left = array();
		foreach ( $doc['notifications'] as $item ) {
			$name = '' !== $item['name'] ? $item['name'] : $item['subject'];
			if ( $item['attach']['files'] ) {
				/* translators: %s: name of an e-mail. */
				$left[] = sprintf( __( 'attachments of the e-mail "%s"', 'liberonda-forms' ), $name );
			}
			$item['attach']['files'] = array();
			if ( self::ids( array( 'notifications' => array( $item ) ) ) ) {
				/* translators: %s: name of an e-mail. */
				$left[] = sprintf( __( 'pictures of the e-mail "%s"', 'liberonda-forms' ), $name );
			}
		}
		$show = isset( $doc['settings']['display'] ) ? $doc['settings']['display'] : array();
		if ( self::ids( array( 'settings' => array( 'display' => $show ) ) ) ) {
			$left[] = __( 'pictures of the way the form shows', 'liberonda-forms' );
		}
		if ( self::ids( array( 'settings' => array_diff_key( $doc['settings'], array( 'display' => 1 ) ) ) ) ) {
			$left[] = __( 'logo of the e-mails', 'liberonda-forms' );
		}
		foreach ( $doc['fields'] as $field ) {
			if ( self::ids( array( 'fields' => array( $field ) ) ) ) {
				/* translators: %s: key of a field. */
				$left[] = sprintf( __( 'pictures of the field "%s"', 'liberonda-forms' ), $field['key'] );
			}
		}
		if ( self::ids( array( 'design' => $doc['design'] ) ) ) {
			$left[] = __( 'background picture', 'liberonda-forms' );
		}
		return ! $left ? $doc : self::each( $doc, '__return_zero' );
	}

	/** Numbers of all files of a document. */
	public static function ids( array $doc ): array {
		$ids = array();
		self::each(
			$doc,
			static function ( $id ) use ( &$ids ) {
				$ids[ $id ] = $id;
				return $id;
			}
		);
		return array_values( $ids );
	}

	/** New files of a document that this person may not read. */
	private static function closed( array $doc, $old ): array {
		$new = array_diff( self::ids( $doc ), is_array( $old ) ? self::ids( $old ) : array() );
		if ( ! $new ) {
			return array();
		}
		$sent = current_user_can( 'liberonda_forms_read_entries' ) ? array() : self::from_entries( $new );
		return array_values(
			array_filter(
				$new,
				static function ( $id ) use ( $sent ) {
					// The file could be any other content: only media have a file to give away.
					return in_array( $id, $sent, true ) || 'attachment' !== get_post_type( $id ) || ! current_user_can( 'read_post', $id );
				}
			)
		);
	}

	/** Those of these files that visitors sent. */
	private static function from_entries( array $ids ): array {
		global $wpdb;
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$found = $wpdb->get_col( $wpdb->prepare( "SELECT media_id FROM %i WHERE media_id IN ( $marks )", array_merge( array( Install::table( 'files' ) ), array_values( $ids ) ) ) ); // phpcs:ignore WordPress.DB
		return array_map( 'intval', $found );
	}

	/** The document with every number of a file replaced by what a function makes of it. */
	private static function each( array $doc, callable $change ): array {
		foreach ( self::PARTS as $part ) {
			if ( isset( $doc[ $part ] ) && is_array( $doc[ $part ] ) && 'fields' !== $part ) {
				$doc[ $part ] = self::walk( $doc[ $part ], self::KEYS, $change );
			}
		}
		foreach ( isset( $doc['fields'] ) ? (array) $doc['fields'] : array() as $i => $field ) {
			$type = Fields::get( isset( $field['type'] ) ? $field['type'] : '' );
			// Types of other plugins name their settings as they like.
			$keys                = array_column( wp_list_filter( $type ? $type->settings() : array(), array( 'type' => 'image' ) ), 'key' );
			$doc['fields'][ $i ] = self::walk( $field, array_merge( self::KEYS, $keys ), $change );
		}
		return $doc;
	}

	private static function walk( array $data, array $keys, callable $change ): array {
		foreach ( $data as $key => $value ) {
			if ( 'attach' === $key && is_array( $value ) && ! empty( $value['files'] ) ) {
				$data[ $key ]['files'] = array_values( array_filter( array_map( $change, array_map( 'intval', (array) $value['files'] ) ) ) );
			} elseif ( 'ref' === $key && isset( $data['kind'] ) && 'media' === $data['kind'] && (int) $value > 0 ) {
				$id           = $change( (int) $value );
				$data[ $key ] = $id ? (string) $id : '';
			} elseif ( is_array( $value ) ) {
				$data[ $key ] = self::walk( $value, $keys, $change );
			} elseif ( in_array( $key, $keys, true ) && is_numeric( $value ) && (int) $value > 0 ) {
				$data[ $key ] = $change( (int) $value );
			}
		}
		return $data;
	}
}
