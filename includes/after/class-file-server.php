<?php
/**
 * Sends a file from the disk.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

defined( 'ABSPATH' ) || exit;

/**
 * In pieces, so that size does not matter, and from any point, so that a broken download goes on.
 *
 * @internal
 */
class File_Server {

	const PIECE = 1048576;

	/**
	 * Reads a Range header for one range.
	 *
	 * @param string $header Header.
	 * @param int    $size   Size of the file.
	 * @return array|null|false First and last byte; null for the whole file; false when outside it.
	 */
	public static function range( $header, $size ) {
		if ( ! preg_match( '/^bytes=(\d{0,15})-(\d{0,15})$/D', trim( (string) $header ), $m ) || ( '' === $m[1] && '' === $m[2] ) ) {
			// Several ranges, or something else: the whole file is a right answer.
			return null;
		}
		if ( '' === $m[1] ) {
			$from = max( 0, $size - (int) $m[2] );
			$to   = $size - 1;
			return (int) $m[2] > 0 && $size > 0 ? array( $from, $to ) : false;
		}
		$from = (int) $m[1];
		$to   = '' === $m[2] ? $size - 1 : min( (int) $m[2], $size - 1 );
		return $from < $size && $from <= $to ? array( $from, $to ) : false;
	}

	/** A name for the header: plain for old programs, whole for the others. */
	public static function disposition( $name, $inline ) {
		$name  = trim( (string) preg_replace( '/[\x00-\x1F\x7F"\\\\\/:*?<>|]+/', ' ', $name ) );
		$name  = '' === $name ? 'file' : $name;
		$plain = trim( (string) preg_replace( '/[^\x20-\x7E]+/', '_', remove_accents( $name ) ) );
		return ( $inline ? 'inline' : 'attachment' ) . '; filename="' . $plain . '"; filename*=UTF-8\'\'' . rawurlencode( $name );
	}

	/** Headers of an answer that belongs to one person. */
	public static function own_headers() {
		nocache_headers();
		header( 'Cache-Control: no-store, private, max-age=0' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-Content-Type-Options: nosniff' );
	}

	/**
	 * Sends a file and ends.
	 *
	 * @param string $path   Path.
	 * @param string $name   Name the person sees.
	 * @param string $mime   Type.
	 * @param bool   $inline Shown in the browser: only for a type that runs nothing.
	 */
	public static function send( $path, $name, $mime, $inline = false ) {
		$size  = (int) filesize( $path );
		$range = isset( $_SERVER['HTTP_RANGE'] ) ? self::range( sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ), $size ) : null;
		self::own_headers();
		header( 'Accept-Ranges: bytes' );
		if ( false === $range ) {
			status_header( 416 );
			header( 'Content-Range: bytes */' . $size );
			exit;
		}
		$inline = $inline && 'application/pdf' === $mime;
		header( 'Content-Type: ' . ( preg_match( '#^[a-z0-9.+-]+/[a-z0-9.+-]+$#iD', $mime ) ? $mime : 'application/octet-stream' ) );
		header( 'Content-Disposition: ' . self::disposition( $name, $inline ) );
		list( $from, $to ) = $range ? $range : array( 0, $size - 1 );
		status_header( $range ? 206 : 200 );
		if ( $range ) {
			header( "Content-Range: bytes $from-$to/$size" );
		}
		header( 'Content-Length: ' . ( $size ? $to - $from + 1 : 0 ) );
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === $_SERVER['REQUEST_METHOD'] ) {
			exit;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors -- a file of any size, piece by piece.
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 );
		}
		@ini_set( 'zlib.output_compression', 'Off' );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		$file = fopen( $path, 'rb' );
		if ( $file ) {
			fseek( $file, $from );
			$left = $to - $from + 1;
			while ( $left > 0 && ! feof( $file ) && ! connection_aborted() ) {
				$piece = fread( $file, min( self::PIECE, $left ) );
				$left -= strlen( $piece );
				echo $piece; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bytes of a file.
				flush();
			}
			fclose( $file );
		}
		// phpcs:enable
		exit;
	}
}
