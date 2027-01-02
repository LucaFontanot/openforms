<?php
/**
 * Files of a message, for the services that store them.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

use Liberonda\Forms\Upload_Store;
use Liberonda\Forms\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * Files of a message, for the services that store them.
 *
 * @internal
 */
class Files {

	/** Larger files would not fit in the memory of many servers. */
	const MOST = 104857600;

	/**
	 * The files an entry has.
	 *
	 * @param array $entry Entry, without the answers a service may not see.
	 * @param array $doc   Document.
	 * @return array[] { name, path, type, size }.
	 */
	public static function of( array $entry, array $doc ) {
		$out = array();
		if ( class_exists( Uploads::class ) && class_exists( Upload_Store::class ) ) {
			foreach ( $doc['fields'] as $field ) {
				if ( ! Uploads::holds_files( $field ) || empty( $entry['data'][ $field['key'] ] ) ) {
					continue;
				}
				$ids = array_map( 'strval', array_keys( Uploads::read( $entry['data'][ $field['key'] ] ) ) );
				foreach ( Upload_Store::many( $ids ) as $row ) {
					$path = 'part' === $row['status'] ? '' : Upload_Store::path( $row );
					if ( $path && is_readable( $path ) ) {
						$out[] = array(
							'name' => (string) $row['name'],
							'path' => $path,
							'type' => (string) $row['mime'],
							'size' => (int) $row['size'],
						);
					}
				}
			}
		}
		/**
		 * Files of a message that go to a storage service.
		 *
		 * @param array[] $files { name, path, type, size }.
		 * @param array   $entry Entry.
		 * @param array   $doc   Form document.
		 */
		return array_values( (array) apply_filters( 'liberonda_forms_service_files', $out, $entry, $doc ) );
	}

	/** A name every storage accepts. */
	public static function name( $name ) {
		$name = preg_replace( '~[\x00-\x1F\x7F\\\\/:*?"<>|#%]+~u', '-', (string) $name );
		return trim( (string) $name, " .\t" );
	}

	/** A folder as a list of names; nothing leads upwards. */
	public static function folders( $path ) {
		return array_values( array_filter( array_map( array( __CLASS__, 'name' ), explode( '/', (string) $path ) ), 'strlen' ) );
	}
}
