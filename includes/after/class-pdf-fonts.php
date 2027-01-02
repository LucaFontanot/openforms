<?php
/**
 * Fonts of the PDF documents.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

defined( 'ABSPATH' ) || exit;

/**
 * Most scripts come with the plugin. Chinese, Japanese and Korean fonts are large, so the owner
 * fetches the one that is needed with a button: one file, from one address, with a known content.
 *
 * @internal
 */
class Pdf_Fonts {

	/** Name => files by style. */
	const OWN = array(
		'notosans'    => array( 'R' => 'NotoSans-400', 'B' => 'NotoSans-700', 'I' => 'NotoSans-400i', 'BI' => 'NotoSans-700i' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'notoserif'   => array( 'R' => 'NotoSerif-400', 'B' => 'NotoSerif-700', 'I' => 'NotoSerif-400i' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'notodisplay' => array( 'R' => 'NotoSerifDisplay-400', 'B' => 'NotoSerifDisplay-600', 'I' => 'NotoSerifDisplay-400i' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'notoarabic'  => array( 'R' => 'NotoNaskhArabic-400', 'B' => 'NotoNaskhArabic-700' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'notohebrew'  => array( 'R' => 'NotoSansHebrew-400', 'B' => 'NotoSansHebrew-700' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'notothai'    => array( 'R' => 'NotoSansThai-400', 'B' => 'NotoSansThai-700' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'notodeva'    => array( 'R' => 'NotoSansDevanagari-400', 'B' => 'NotoSansDevanagari-700' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'notobeng'    => array( 'R' => 'NotoSansBengali-400', 'B' => 'NotoSansBengali-700' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'nototamil'   => array( 'R' => 'NotoSansTamil-400', 'B' => 'NotoSansTamil-700' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'notogeor'    => array( 'R' => 'NotoSansGeorgian-400', 'B' => 'NotoSansGeorgian-700' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'notoarmn'    => array( 'R' => 'NotoSansArmenian-400', 'B' => 'NotoSansArmenian-700' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	);

	/** Fonts whose letters join, stack or carry marks. */
	const SHAPED = array( 'notoarabic', 'notohebrew', 'notothai', 'notodeva', 'notobeng', 'nototamil' );

	/** Fetched on request: address and SHA-256 of the file. */
	const MORE = array(
		'zh_hans' => array( 'https://fonts.gstatic.com/s/notosanssc/v41/k3kCo84MPvpLmixcA63oeAL7Iqp5IZJF9bmaG9_Fra5HaA.ttf', '7715239256386a62e2f2814c5cee44a3c46627130b21d43a95042e3325882bbc' ),
		'zh_hant' => array( 'https://fonts.gstatic.com/s/notosanstc/v40/-nFuOG829Oofr2wohFbTp9ifNAn722rq0MXz76CyzAlEsg.ttf', '7575d1f15a3fd0f50c276cdad3a3018bd2e27a761e020d3fed0928828406c599' ),
		'ja'      => array( 'https://fonts.gstatic.com/s/notosansjp/v57/-F6jfjtqLzI2JPCgQBnw7HFyzSD-AsregP8VFBEj35TS1g.ttf', '22f2ec576f939d4fd8120a0ce1ed4fee6b6a2bc2983f44b8ea47400ab8c8034d' ),
		'ko'      => array( 'https://fonts.gstatic.com/s/notosanskr/v40/PbyxFmXiEBPT4ITbgNA5Cgms3VYcOA-vvnIzzuoySLng9A.ttf', '726b7e8af04976615f4a12869dddf85062466274089556b457397e55ee686971' ),
	);

	/** Folder of the fonts that were fetched. */
	private static function dir() {
		return Vault::dir( 'fonts' );
	}

	/** Which of the large fonts are there: name => bool. */
	public static function more() {
		$out = array();
		$dir = get_option( Vault::OPTION ) || defined( 'LIBERONDA_FORMS_PRIVATE_DIR' ) ? self::dir() : '';
		foreach ( array_keys( self::MORE ) as $name ) {
			$out[ $name ] = '' !== $dir && is_file( $dir . '/' . $name . '.ttf' );
		}
		return $out;
	}

	/** Which large font a locale needs, or ''. */
	public static function large( $lang ) {
		if ( preg_match( '/^zh_(TW|HK|MO|Hant)/i', $lang ) ) {
			return 'zh_hant';
		}
		$names  = array(
			'zh' => 'zh_hans',
			'ja' => 'ja',
			'ko' => 'ko',
		);
		$tongue = strtolower( substr( $lang, 0, 2 ) );
		return isset( $names[ $tongue ] ) ? $names[ $tongue ] : '';
	}

	/** Folders and fonts, as the engine wants them: { dirs, fonts }. */
	public static function config() {
		$fonts = array();
		foreach ( self::OWN as $name => $files ) {
			foreach ( $files as $style => $file ) {
				$fonts[ $name ][ $style ] = $file . '.ttf';
			}
			// Only scripts whose letters change shape need it, and the library cannot read these
			// tables of the large Latin fonts.
			if ( in_array( $name, self::SHAPED, true ) ) {
				$fonts[ $name ]['useOTL'] = 0xFF;
			}
			if ( 'notoarabic' === $name ) {
				$fonts[ $name ]['useKashida'] = 75;
			}
		}
		$dirs = array( LIBERONDA_FORMS_PATH . 'includes/lib/fonts' );
		foreach ( array_filter( self::more() ) as $name => $there ) {
			$fonts[ 'cjk' . str_replace( '_', '', $name ) ] = array( 'R' => $name . '.ttf' );
			$dirs[1]                                        = self::dir();
		}
		return array(
			'dirs'  => $dirs,
			'fonts' => $fonts,
		);
	}

	/**
	 * Fetches a large font.
	 *
	 * @return true|\WP_Error
	 */
	public static function fetch( $name ) {
		$fail = static function ( $message, $status = 502 ) {
			return new \WP_Error( 'liberonda_forms_font', $message, array( 'status' => $status ) );
		};
		if ( ! is_string( $name ) || ! isset( self::MORE[ $name ] ) ) {
			return $fail( __( 'There is no such font.', 'liberonda-forms' ), 400 );
		}
		$dir = self::dir();
		if ( '' === $dir ) {
			return $fail( __( 'The folder for private files cannot be written.', 'liberonda-forms' ), 500 );
		}
		list( $url, $sum ) = self::MORE[ $name ];
		$temp   = $dir . '/' . bin2hex( random_bytes( 8 ) ) . '.tmp';
		$answer = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 60,
				'redirection'         => 0,
				'stream'              => true,
				'filename'            => $temp,
				'limit_response_size' => 20 * MB_IN_BYTES,
				// Nothing about this site.
				'user-agent'          => 'Liberonda Forms',
			)
		);
		if ( is_wp_error( $answer ) || 200 !== wp_remote_retrieve_response_code( $answer ) || ! is_file( $temp ) || ! hash_equals( $sum, (string) hash_file( 'sha256', $temp ) ) ) {
			wp_delete_file( $temp );
			return $fail( __( 'The font could not be fetched, or it was not the expected file. Try again later.', 'liberonda-forms' ) );
		}
		return rename( $temp, $dir . '/' . $name . '.ttf' ) ? true : $fail( __( 'The folder for private files cannot be written.', 'liberonda-forms' ), 500 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}
