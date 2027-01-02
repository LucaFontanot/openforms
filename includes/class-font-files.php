<?php
/**
 * Fetching the files of a family from Google Fonts.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to two hosts and writes only what is really a WOFF2 font.
 *
 * @internal
 */
class Font_Files {

	const CSS_HOST = 'https://fonts.googleapis.com/css2';

	/** The service gives WOFF2 split by alphabet to browsers that understand it. */
	const AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36';

	/**
	 * Fetches a family into a folder.
	 *
	 * @param string   $family  Name in the catalogue.
	 * @param string[] $weights Its weights.
	 * @param string   $path    Folder, with a slash at the end.
	 * @return array|\WP_Error slug, files, size.
	 */
	public static function fetch( $family, array $weights, $path ) {
		$weights = array_values( array_intersect( Fonts::WEIGHTS, $weights ) );
		$url     = self::CSS_HOST . '?family=' . rawurlencode( $family ) . ( array( '400' ) === $weights || ! $weights ? '' : ':wght@' . implode( ';', $weights ) ) . '&display=swap';
		$css     = self::get( $url, 400000, 'text/css' );
		if ( is_wp_error( $css ) ) {
			return $css;
		}
		$faces = self::faces( $css );
		if ( ! $faces ) {
			return self::failed( __( 'The answer of Google Fonts could not be read.', 'liberonda-forms' ) );
		}
		if ( ! wp_mkdir_p( $path ) || ! wp_is_writable( $path ) ) {
			return self::failed( __( 'The uploads folder cannot be written.', 'liberonda-forms' ) );
		}
		$slug    = sanitize_title( $family );
		$names   = array();
		$size    = 0;
		$sheet   = '';
		$started = time();
		foreach ( $faces as $face ) {
			if ( ! isset( $names[ $face['url'] ] ) ) {
				$body = time() - $started > 40 ? self::failed( __( 'Google Fonts is too slow now. Try again later.', 'liberonda-forms' ) ) : self::get( $face['url'], Fonts::MAX_FILE, 'font' );
				if ( ! is_wp_error( $body ) && 0 !== strpos( $body, 'wOF2' ) ) {
					$body = self::failed( __( 'One of the files is not a font.', 'liberonda-forms' ) );
				}
				$name = $slug . '-' . substr( md5( $face['url'] ), 0, 10 ) . '.woff2';
				if ( ! is_wp_error( $body ) && strlen( $body ) !== file_put_contents( $path . $name, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
					$body = self::failed( __( 'The uploads folder cannot be written.', 'liberonda-forms' ) );
				}
				if ( is_wp_error( $body ) ) {
					foreach ( array_merge( $names, array( $name ) ) as $file ) {
						wp_delete_file( $path . $file );
					}
					return $body;
				}
				$names[ $face['url'] ] = $name;
				$size                 += strlen( $body );
			}
			$sheet .= "@font-face{font-family:'" . $family . "';font-style:normal;font-weight:" . $face['weight'] . ';font-display:swap;src:url(' . $names[ $face['url'] ] . ') format("woff2")' . ( '' === $face['range'] ? '' : ';unicode-range:' . $face['range'] ) . "}\n";
		}
		if ( strlen( $sheet ) !== file_put_contents( $path . $slug . '.css', $sheet ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return self::failed( __( 'The uploads folder cannot be written.', 'liberonda-forms' ) );
		}
		return array(
			'slug'  => $slug,
			'files' => array_values( $names ),
			'size'  => $size,
		);
	}

	/** The faces of the alphabets that are kept. Nothing of the answer is copied as it is. */
	private static function faces( $css ) {
		$out = array();
		preg_match_all( '~(?:/\*\s*([a-z0-9\[\]-]+)\s*\*/\s*)?@font-face\s*\{([^}]*)\}~', $css, $blocks, PREG_SET_ORDER );
		foreach ( $blocks as $block ) {
			$ok = preg_match( '~url\((https://fonts\.gstatic\.com/[A-Za-z0-9/_.-]+\.woff2)\)~', $block[2], $url )
				&& preg_match( '~font-weight:\s*(\d{3})\s*;~', $block[2], $weight )
				&& ( '' === $block[1] || in_array( $block[1], Fonts::SUBSETS, true ) )
				&& ! preg_match( '~font-style:\s*italic~', $block[2] );
			if ( $ok && count( $out ) < 200 ) {
				$out[] = array(
					'url'    => $url[1],
					'weight' => $weight[1],
					'range'  => preg_match( '~unicode-range:\s*([Uu0-9A-Fa-f+?, -]+)~', $block[2], $range ) ? trim( $range[1] ) : '',
				);
			}
		}
		return count( array_unique( array_column( $out, 'url' ) ) ) > Fonts::MAX_FILES ? array_filter(
			$out,
			static function ( $face ) {
				return in_array( $face['weight'], array( '400', '700' ), true );
			}
		) : $out;
	}

	private static function get( $url, $limit, $kind ) {
		$answer = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 10,
				'redirection'         => 0,
				'limit_response_size' => $limit + 1,
				'user-agent'          => self::AGENT,
				'headers'             => array( 'Accept' => '*/*' ),
			)
		);
		if ( is_wp_error( $answer ) ) {
			/* translators: %s: reason. */
			return self::failed( sprintf( __( 'Google Fonts could not be reached: %s', 'liberonda-forms' ), $answer->get_error_message() ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $answer );
		$body   = (string) wp_remote_retrieve_body( $answer );
		$type   = strtolower( (string) wp_remote_retrieve_header( $answer, 'content-type' ) );
		if ( 200 !== $status ) {
			/* translators: %d: HTTP status. */
			return self::failed( sprintf( __( 'Google Fonts answered with an error (%d).', 'liberonda-forms' ), $status ) );
		}
		if ( strlen( $body ) > $limit || ! preg_match( 'font' === $kind ? '~^(font/woff2|application/(font-woff2|octet-stream))\b~' : '~^text/css\b~', $type ) ) {
			return self::failed( __( 'The answer of Google Fonts could not be read.', 'liberonda-forms' ) );
		}
		return $body;
	}

	private static function failed( $message ) {
		return Rest::error( 'liberonda_forms_font_failed', $message, 502 );
	}
}
