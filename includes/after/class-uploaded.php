<?php
/**
 * Files a visitor sent with an entry.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Upload_Store;
use Liberonda\Forms\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * The one place that asks for them, so that posts and documents do not need to know how a field
 * keeps its files.
 *
 * @internal
 */
class Uploaded {

	/** Files of a field: list of { path, name }, only those that are there and can be read. */
	public static function files( array $entry, $key ) {
		/**
		 * Files of one field of an entry, for the featured image of a post and the signature in a PDF.
		 *
		 * @param array  $files List of { path, name }.
		 * @param array  $entry Entry.
		 * @param string $key   Key of the field.
		 */
		$files = \Liberonda\Forms\Submission::filtered( 'liberonda_forms_field_files', self::kept( $entry, $key ), $entry, $key );
		$out   = array();
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			if ( isset( $file['path'], $file['name'] ) && is_string( $file['path'] ) && false === strpos( $file['path'], '://' ) && is_file( $file['path'] ) && is_readable( $file['path'] ) ) {
				$out[] = array(
					'path' => $file['path'],
					'name' => (string) $file['name'],
				);
			}
		}
		return $out;
	}

	/** Files sent with a field of ours. Only those that belong to this entry. */
	private static function kept( array $entry, $key ) {
		$out = array();
		if ( empty( $entry['id'] ) || empty( $entry['data'][ $key ] ) ) {
			return $out;
		}
		foreach ( Upload_Store::many( array_map( 'strval', array_keys( Uploads::read( $entry['data'][ $key ] ) ) ) ) as $row ) {
			if ( 'kept' === $row['status'] && (int) $entry['id'] === $row['entry_id'] ) {
				$out[] = array(
					'path' => Upload_Store::path( $row ),
					'name' => $row['name'],
				);
			}
		}
		return $out;
	}

	/** Longest side of a picture in a document, in points: enough for print at the sizes of ours. */
	const SIDE = 1600;

	/** Largest file that is opened, in bytes. */
	const BYTES = 31457280;

	/** Memory left alone for the document itself, in bytes. */
	const RESERVE = 50331648;

	/** A picture of a field as bytes: a file, or one drawn on the page and kept as data. */
	public static function picture( array $entry, $key ) {
		foreach ( self::files( $entry, $key ) as $file ) {
			$bytes = self::small( $file['path'] );
			if ( '' !== $bytes ) {
				return $bytes;
			}
		}
		$value = isset( $entry['data'][ $key ] ) ? $entry['data'][ $key ] : '';
		if ( is_string( $value ) && preg_match( '~^data:image/(?:png|jpeg);base64,([A-Za-z0-9+/=]+)$~D', $value, $m ) ) {
			$bytes = (string) base64_decode( $m[1], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			$size  = '' === $bytes ? false : @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- false when it is none.
			return self::plain( $size ) && self::fits( $size, 0 ) ? $bytes : '';
		}
		if ( ! empty( $entry['sample'] ) && is_string( $value ) && preg_match( '~/signature\.png$~D', $value ) ) {
			return self::drawn();
		}
		return '';
	}

	/**
	 * The bytes of a picture, made smaller when it has more points than a document needs. Its size
	 * is read before anything is opened: running out of memory cannot be caught.
	 *
	 * @param string $path File.
	 * @return string Empty when it is no picture or there is no room for it.
	 */
	public static function small( $path ) {
		$bytes = is_file( $path ) ? (int) filesize( $path ) : 0;
		$size  = $bytes && $bytes <= self::BYTES ? @getimagesize( $path ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors -- false when it is none.
		if ( ! self::plain( $size ) || ! self::fits( $size, $bytes ) ) {
			return '';
		}
		$most = max( $size[0], $size[1] );
		if ( $most <= self::SIDE && $bytes <= 4 * MB_IN_BYTES ) {
			return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$open  = array(
			IMAGETYPE_JPEG => 'imagecreatefromjpeg',
			IMAGETYPE_PNG  => 'imagecreatefrompng',
			IMAGETYPE_GIF  => 'imagecreatefromgif',
			IMAGETYPE_WEBP => 'imagecreatefromwebp',
		);
		$image = function_exists( $open[ $size[2] ] ) ? @call_user_func( $open[ $size[2] ], $path ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a broken picture is left out.
		if ( ! $image ) {
			return '';
		}
		$share = min( 1, self::SIDE / $most );
		$wide  = max( 1, (int) round( $size[0] * $share ) );
		$high  = max( 1, (int) round( $size[1] * $share ) );
		$sheet = imagecreatetruecolor( $wide, $high );
		imagealphablending( $sheet, false );
		imagesavealpha( $sheet, true );
		imagecopyresampled( $sheet, $image, 0, 0, 0, 0, $wide, $high, $size[0], $size[1] );
		unset( $image );
		ob_start();
		if ( IMAGETYPE_JPEG === $size[2] ) {
			imagejpeg( $sheet, null, 85 );
		} else {
			// A logo keeps the parts that are not painted.
			imagepng( $sheet, null, 6 );
		}
		return (string) ob_get_clean();
	}

	/** Whether what getimagesize() said is a picture of a kind a document can hold. */
	private static function plain( $size ) {
		return $size && $size[0] > 0 && $size[1] > 0 && in_array( $size[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP ), true );
	}

	/** Whether a picture can be opened with the memory that is left. */
	private static function fits( array $size, $bytes ) {
		wp_raise_memory_limit( 'admin' );
		$limit = (int) wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		// Points opened by the image library, twice for WebP; then the smaller copy and its way into the document.
		$each  = IMAGETYPE_WEBP === $size[2] ? 9 : 5;
		$copy  = min( $size[0] * $size[1], self::SIDE * self::SIDE );
		return $limit <= 0 || memory_get_usage( true ) + self::RESERVE + $bytes + $size[0] * $size[1] * $each + $copy * 9 < $limit;
	}

	/** A made-up signature, for a document nobody has signed yet. */
	private static function drawn() {
		return '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="100" viewBox="0 0 300 100"><path d="M18 76C30 60 42 24 52 18C60 14 54 60 52 72C62 48 74 20 84 20C92 20 80 58 84 68C88 76 98 56 104 52C96 50 92 66 100 68C108 70 112 54 112 52C110 62 112 70 118 66C124 62 126 52 130 52C134 52 128 68 134 68C142 68 148 52 150 52C146 60 146 70 154 66C162 62 164 52 172 52C164 50 160 66 168 68C176 70 180 54 180 52C178 62 182 70 190 64C204 54 216 34 226 32C234 32 214 62 222 66C236 70 256 52 282 46M40 86C100 78 190 78 262 72" fill="none" stroke="#1e3a8a" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}
}
