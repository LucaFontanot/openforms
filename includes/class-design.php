<?php
/**
 * The looks an owner can choose, for the site, a form or a block.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans design choices and turns them into classes and CSS variables.
 */
class Design {

	const PRESETS = array( 'theme', 'clean', 'soft', 'contrast' );
	const COLORS  = array( 'accent', 'text', 'background', 'field_background', 'border', 'error', 'button_background', 'button_text' );
	const LENGTHS = array( 'radius', 'border_width', 'gap', 'field_padding', 'font_size', 'button_radius' );

	/**
	 * Keeps the known keys with safe values.
	 *
	 * @param array $design Design from anywhere.
	 * @return array
	 */
	public static function sanitize( array $design ): array {
		$clean = array();
		foreach ( $design as $key => $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			if ( 'preset' === $key && in_array( $value, self::PRESETS, true ) ) {
				$clean[ $key ] = $value;
			} elseif ( 'scheme' === $key && in_array( $value, array( 'auto', 'light', 'dark' ), true ) ) {
				$clean[ $key ] = $value;
			} elseif ( 'button_width' === $key && in_array( $value, array( 'auto', 'full' ), true ) ) {
				$clean[ $key ] = $value;
			} elseif ( 'label_weight' === $key && preg_match( '/^([1-9]00|normal|bold)$/D', $value ) ) {
				$clean[ $key ] = $value;
			} elseif ( 'font' === $key && preg_match( '/^(var\(--[A-Za-z0-9_-]+\)|[\p{L}\p{N} ,\'"_-]{1,200})$/uD', $value ) ) {
				$clean[ $key ] = $value;
			} elseif ( in_array( $key, self::COLORS, true ) && self::is_color( $value ) ) {
				$clean[ $key ] = $value;
			} elseif ( in_array( $key, self::LENGTHS, true ) ) {
				$value = preg_match( '/^\d+(\.\d+)?$/D', $value ) ? $value . 'px' : $value;
				$one   = '(\d{1,4}(\.\d{1,3})?(px|em|rem|%)|0|var\(--[A-Za-z0-9_-]+\))';
				if ( preg_match( '/^' . $one . ( 'field_padding' === $key ? '( ' . $one . '){0,3}' : '' ) . '$/D', $value ) ) {
					$clean[ $key ] = $value;
				}
			}
		}
		return $clean;
	}

	/**
	 * Site, then form, then block: the most specific choice wins.
	 *
	 * @param array ...$layers Designs, the most general first.
	 * @return array
	 */
	public static function merge( array ...$layers ): array {
		$merged = array();
		foreach ( $layers as $layer ) {
			$merged = array_merge( $merged, self::sanitize( $layer ) );
		}
		return $merged;
	}

	/**
	 * Classes and inline style of a wrapper.
	 *
	 * @param array $design Design.
	 * @return array class and style.
	 */
	public static function attributes( array $design ): array {
		$design  = self::sanitize( $design );
		$classes = array( 'opf-p-' . ( isset( $design['preset'] ) ? $design['preset'] : 'theme' ) );
		$style   = '';
		foreach ( $design as $key => $value ) {
			if ( 'preset' === $key ) {
				continue;
			}
			if ( 'scheme' === $key ) {
				if ( 'auto' !== $value ) {
					$classes[] = 'opf-scheme-' . $value;
				}
				continue;
			}
			if ( 'button_width' === $key ) {
				$value = 'full' === $value ? '100%' : 'auto';
			}
			$classes[] = 'opf-d-' . $key;
			$style    .= '--opf-' . $key . ':' . $value . ';';
		}
		// A field background chosen without a text colour: black or white, whichever reads on it.
		if ( isset( $design['field_background'] ) && ! isset( $design['text'] ) && self::contrast( $design['field_background'], 'black' ) > 0 ) {
			$black  = self::contrast( $design['field_background'], 'black' ) >= self::contrast( $design['field_background'], 'white' );
			$style .= '--opf-field_color:' . ( $black ? '#000' : '#fff' ) . ';';
		}
		return array(
			'class' => implode( ' ', $classes ),
			'style' => $style,
		);
	}

	/**
	 * WCAG contrast ratio of two colors, 0 when one cannot be read (such as a variable).
	 *
	 * @param string $a Color as hex or rgb().
	 * @param string $b Color as hex or rgb().
	 * @return float
	 */
	public static function contrast( $a, $b ): float {
		$one = self::luminance( $a );
		$two = self::luminance( $b );
		if ( null === $one || null === $two ) {
			return 0.0;
		}
		return ( max( $one, $two ) + 0.05 ) / ( min( $one, $two ) + 0.05 );
	}

	private static function is_color( $value ) {
		return (bool) preg_match( '/^(#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|(rgb|hsl)a?\([0-9.,%\/ ]+\)|var\(--[A-Za-z0-9_-]+\)|[a-z]{3,30})$/iD', $value );
	}

	private static function luminance( $color ) {
		$color = strtolower( trim( (string) $color ) );
		$named = array(
			'black' => '#000000',
			'white' => '#ffffff',
		);
		$color = isset( $named[ $color ] ) ? $named[ $color ] : $color;
		if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/D', $color, $m ) ) {
			$hex = 3 === strlen( $m[1] ) ? preg_replace( '/(.)/', '$1$1', $m[1] ) : $m[1];
			$rgb = array_map( 'hexdec', str_split( $hex, 2 ) );
		} elseif ( preg_match( '/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/', $color, $m ) ) {
			$rgb = array( (int) $m[1], (int) $m[2], (int) $m[3] );
		} else {
			return null;
		}
		$sum = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = $rgb[ $i ] / 255;
			$sum += $weight * ( $c <= 0.04045 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
		}
		return $sum;
	}
}
