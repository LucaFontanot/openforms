<?php
/**
 * Which font writes which language.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

defined( 'ABSPATH' ) || exit;

/**
 * The library asks for every stretch of text in another script. Loaded only with the library.
 *
 * @internal
 */
class Pdf_Language implements \LiberondaFormsLib\Mpdf\Language\LanguageToFontInterface {

	const FONTS = array(
		'ar' => 'notoarabic', 'fa' => 'notoarabic', 'ur' => 'notoarabic', 'ps' => 'notoarabic', 'sd' => 'notoarabic', 'ug' => 'notoarabic', 'ckb' => 'notoarabic', 'arab' => 'notoarabic', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'he' => 'notohebrew', 'yi' => 'notohebrew', 'hebr' => 'notohebrew', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'th' => 'notothai', 'thai' => 'notothai', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'hi' => 'notodeva', 'mr' => 'notodeva', 'ne' => 'notodeva', 'sa' => 'notodeva', 'deva' => 'notodeva', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'bn' => 'notobeng', 'as' => 'notobeng', 'beng' => 'notobeng', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'ta' => 'nototamil', 'taml' => 'nototamil', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'ka' => 'notogeor', 'geor' => 'notogeor', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		'hy' => 'notoarmn', 'armn' => 'notoarmn', // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	);

	/** Fonts for Chinese characters, the one of the document's language first. */
	private $han = array();

	/**
	 * Notes the language of the document.
	 *
	 * @param string $lang      Locale.
	 * @param array  $available Names of the fonts that are there.
	 */
	public function __construct( $lang, array $available ) {
		$own       = Pdf_Fonts::large( $lang );
		$own       = '' === $own ? array() : array( 'cjk' . str_replace( '_', '', $own ) );
		$this->han = array_values( array_intersect( array_unique( array_merge( $own, array( 'cjkzhhans', 'cjkzhhant', 'cjkja', 'cjkko' ) ) ), $available ) );
	}

	/**
	 * Asked by the library.
	 *
	 * @param string $llcc     Language tag, such as "und-Arab".
	 * @param bool   $adobeCJK Not used.
	 * @return array { whether the core fonts will do, font }.
	 */
	public function getLanguageOptions( $llcc, $adobeCJK ) { // phpcs:ignore WordPress.NamingConventions -- the interface of the library.
		$parts = explode( '-', strtolower( (string) $llcc ) );
		foreach ( array_reverse( $parts ) as $part ) {
			if ( isset( self::FONTS[ $part ] ) ) {
				return array( false, self::FONTS[ $part ] );
			}
		}
		$first = $parts[0];
		if ( in_array( 'ko', $parts, true ) || in_array( 'hang', $parts, true ) ) {
			return array( false, in_array( 'cjkko', $this->han, true ) ? 'cjkko' : '' );
		}
		if ( 'ja' === $first || array_intersect( $parts, array( 'hira', 'kana' ) ) ) {
			return array( false, in_array( 'cjkja', $this->han, true ) ? 'cjkja' : ( $this->han ? $this->han[0] : '' ) );
		}
		if ( 'zh' === $first || array_intersect( $parts, array( 'hans', 'hant', 'hani', 'bopo' ) ) ) {
			return array( false, $this->han ? $this->han[0] : '' );
		}
		return array( false, '' );
	}
}
