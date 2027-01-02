<?php
/**
 * A ready look in light or in dark.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The looks that paint everything are either light or dark. When the owner asks for the other one
 * the shapes stay and the colours are made again from the main colour. The document keeps the
 * choice only, so that going back gives the look as it was.
 *
 * The palette is the one of harmony() in src/admin/ui/colour.js, made there from the brand colour.
 */
class Design_Scheme {

	const WHITE = array( 255, 255, 255 );
	const BLACK = array( 0, 0, 0 );

	/** Colours of a border and of what lies on it: remade only where the look has them. */
	const LINES = array( 'form_border', 'choice_border', 'section_line' );

	/**
	 * The choices of a look, painted for a scheme.
	 *
	 * @param array  $base   Choices of the look.
	 * @param string $scheme light, dark or auto.
	 * @param string $accent Main colour chosen by the owner, if any.
	 * @return array The same choices when the look is that way already.
	 */
	public static function paint( array $base, string $scheme, string $accent = '' ): array {
		if ( ! in_array( $scheme, array( 'light', 'dark' ), true ) || ! isset( $base['text'] ) || self::of( $base ) === $scheme ) {
			return $base;
		}
		$types = Design_Tokens::types();
		$lines = array_intersect_key( $base, array_flip( self::LINES ) );
		$keep  = array_filter(
			$base,
			static function ( $key ) use ( $types ) {
				return 'preset' === $key || ! in_array( $types[ $key ], array( 'color', 'image' ), true );
			},
			ARRAY_FILTER_USE_KEY
		);
		if ( isset( $keep['scheme'] ) ) {
			$keep['scheme'] = $scheme;
		}
		$from  = self::read( $accent );
		$new   = self::palette( $from ? $from : ( self::read( $base['accent'] ) ? self::read( $base['accent'] ) : self::BLACK ), 'dark' === $scheme );
		if ( isset( $base['field_variant'] ) && 'underlined' === $base['field_variant'] ) {
			unset( $new['field_background'] );
		}
		// A button of its own colour stays, where it is seen.
		if ( ! $from && isset( $base['button_background'], $base['button_text'] ) && Design::contrast( $base['button_background'], $new['background'] ) >= 4.5 ) {
			$new = array_merge( $new, array_intersect_key( $base, array_flip( array( 'button_background', 'button_text', 'button_hover_background' ) ) ) );
		}
		return array_merge( $keep, $new, array_fill_keys( array_keys( $lines ), $new['border'] ) );
	}

	/**
	 * Whether a look is light or dark: its text says it, also over a gradient or a picture.
	 *
	 * @param array $base Choices of a look.
	 * @return string
	 */
	public static function of( array $base ): string {
		return Design::contrast( $base['text'], 'black' ) > Design::contrast( $base['text'], 'white' ) ? 'dark' : 'light';
	}

	/** Surfaces, texts, lines and button of the hue of one colour. */
	private static function palette( array $accent, bool $dark ) {
		$tone  = static function ( $most, $value ) use ( $accent ) {
			return self::tone( $accent, $most, $value );
		};
		$page  = $dark ? $tone( 0.35, 0.11 ) : $tone( 0.02, 0.995 );
		$box   = $dark ? $tone( 0.3, 0.16 ) : self::WHITE;
		$text  = $dark ? $tone( 0.04, 0.95 ) : $tone( 0.45, 0.16 );
		$quiet = self::reads( self::mix( $text, $page, 0.45 ), $page, 5.2 );
		// Black becomes white in the dark, not grey.
		$main = $dark && max( $accent ) < 64 ? $text : self::reads( $accent, $page, $dark ? 4.5 : 4.6 );
		$over  = Design::contrast( self::hex( $main ), 'white' ) >= 4.5 ? self::WHITE : $tone( 0.6, 0.08 );
		$under = self::mix( $main, self::WHITE === $over ? self::BLACK : self::WHITE, 0.14 );
		return array_map(
			array( self::class, 'hex' ),
			array(
				'accent'                    => $main,
				'text'                      => $text,
				'background'                => $page,
				'help_color'                => $quiet,
				'field_background'          => $box,
				'field_text'                => $text,
				'placeholder_color'         => self::reads( $quiet, $box, 4.6 ),
				'border'                    => self::reads( $dark ? $tone( 0.2, 0.45 ) : $tone( 0.12, 0.66 ), $box, 3.1 ),
				'button_background'         => $main,
				'button_text'               => $over,
				'button_hover_background'   => $under,
				'choice_checked_background' => self::mix( $page, $main, $dark ? 0.24 : 0.1 ),
				'choice_checked_text'       => $text,
				'error'                     => self::reads( array( 217, 45, 32 ), $page, 4.8 ),
			)
		);
	}

	/** Three numbers of a colour written as #rgb, #rrggbb or rgb(). */
	private static function read( $color ) {
		if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/iD', $color, $m ) ) {
			$hex = 3 === strlen( $m[1] ) ? preg_replace( '/(.)/', '$1$1', $m[1] ) : $m[1];
			return array_map( 'hexdec', str_split( $hex, 2 ) );
		}
		return preg_match( '/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/i', $color, $m ) ? array( min( 255, (int) $m[1] ), min( 255, (int) $m[2] ), min( 255, (int) $m[3] ) ) : null;
	}

	private static function hex( array $rgb ) {
		return sprintf( '#%02x%02x%02x', ...array_map( 'intval', array_map( 'round', $rgb ) ) );
	}

	private static function mix( array $a, array $b, $part ) {
		return array_map(
			static function ( $x, $y ) use ( $part ) {
				return $x + ( $y - $x ) * $part;
			},
			$a,
			$b
		);
	}

	/** The hue of a colour, with at most so much of it, as bright as asked. */
	private static function tone( array $rgb, $most, $value ) {
		$max  = max( $rgb );
		$full = $max > 0 ? ( $max - min( $rgb ) ) / $max : 0;
		$part = $full > 0 ? min( $full, $most ) / $full : 0;
		return array_map(
			static function ( $x ) use ( $max, $part, $value ) {
				return 255 * $value * ( 1 - ( $max > 0 ? 1 - $x / $max : 0 ) * $part );
			},
			$rgb
		);
	}

	/** The same colour moved toward black or white until it can be read on what is behind it. */
	private static function reads( array $rgb, array $behind, $wanted ) {
		$back   = self::hex( $behind );
		$toward = Design::contrast( $back, 'black' ) > Design::contrast( $back, 'white' ) ? self::BLACK : self::WHITE;
		for ( $part = 0; $part <= 1; $part += 0.04 ) {
			$next = self::mix( $rgb, $toward, $part );
			if ( Design::contrast( self::hex( $next ), $back ) >= $wanted ) {
				return $next;
			}
		}
		return $toward;
	}
}
