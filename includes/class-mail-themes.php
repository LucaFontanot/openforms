<?php
/**
 * How e-mails look: ready designs and the colours, fonts and logo laid over them.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * A look is written at three levels: the site, the form and one e-mail. An empty value takes
 * that of the level above.
 */
class Mail_Themes {

	const COLORS = array( 'accent', 'background', 'card', 'text' );

	/** Look of an e-mail, of a form and of the site. */
	const LOOK = array(
		'theme'      => '',
		'accent'     => '',
		'background' => '',
		'card'       => '',
		'text'       => '',
		'font'       => '',
		'button'     => '',
		'width'      => 0,
		'logo'       => 0,
		'logo_width' => 0,
	);

	/** What only the site and a form have. */
	const FOOTER = array(
		'footer'  => '',
		'address' => '',
	);

	/** Networks the footer and the "Social links" block can show. Names of services are not translated. */
	const SOCIAL = array(
		'website'   => 'Website',
		'facebook'  => 'Facebook',
		'instagram' => 'Instagram',
		'linkedin'  => 'LinkedIn',
		'x'         => 'X',
		'youtube'   => 'YouTube',
		'tiktok'    => 'TikTok',
		'pinterest' => 'Pinterest',
		'whatsapp'  => 'WhatsApp',
		'telegram'  => 'Telegram',
	);

	/** Fonts that every mail program has. */
	const FONTS = array(
		'arial'     => 'Arial,Helvetica,sans-serif',
		'system'    => "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif",
		'georgia'   => "Georgia,'Times New Roman',serif",
		'palatino'  => "'Palatino Linotype',Palatino,'Book Antiqua',Georgia,serif",
		'trebuchet' => "'Trebuchet MS','Lucida Grande',Tahoma,sans-serif",
		'verdana'   => 'Verdana,Geneva,sans-serif',
		'courier'   => "'Courier New',Courier,monospace",
	);

	const BUTTONS = array(
		'square'  => '0',
		'rounded' => '6px',
		'pill'    => '999px',
	);

	/**
	 * The designs. "header" is the drawing around the content, see templates/email.php.
	 *
	 * @return array Slug => tokens.
	 */
	public static function all() {
		$row = static function ( $name, $header, $accent, $background, $card, $text, $font, $button, $radius, $heading ) {
			return compact( 'name', 'header', 'accent', 'background', 'card', 'text', 'font', 'button', 'radius', 'heading' ) + array( 'width' => 600 );
		};
		return array(
			'plain'    => $row( __( 'Plain', 'liberonda-forms' ), 'none', '#1d5fa8', '#f2f2f2', '#ffffff', '#1d1d1d', 'arial', 'rounded', 6, 22 ),
			'letter'   => $row( __( 'Letter', 'liberonda-forms' ), 'letter', '#7a2e2e', '#ffffff', '#ffffff', '#2b2622', 'georgia', 'square', 0, 26 ),
			'ribbon'   => $row( __( 'Ribbon', 'liberonda-forms' ), 'ribbon', '#0f766e', '#eef3f2', '#ffffff', '#17302d', 'system', 'rounded', 8, 24 ),
			'banner'   => $row( __( 'Banner', 'liberonda-forms' ), 'band', '#3730a3', '#ecebf7', '#ffffff', '#211f3d', 'system', 'pill', 14, 28 ),
			'lobby'    => $row( __( 'Lobby', 'liberonda-forms' ), 'centre', '#b45309', '#f3ece1', '#ffffff', '#33281b', 'palatino', 'pill', 4, 28 ),
			'ledger'   => $row( __( 'Ledger', 'liberonda-forms' ), 'ledger', '#1e3a5f', '#e9edf1', '#ffffff', '#1c2733', 'verdana', 'square', 0, 20 ),
			'night'    => $row( __( 'Night', 'liberonda-forms' ), 'ribbon', '#ffc857', '#0f1626', '#1a2338', '#e9edf6', 'system', 'pill', 12, 26 ),
			'garden'   => $row( __( 'Garden', 'liberonda-forms' ), 'band', '#2f6b3a', '#e3ecd9', '#fbfdf7', '#21331f', 'trebuchet', 'rounded', 18, 26 ),
			'studio'   => $row( __( 'Studio', 'liberonda-forms' ), 'studio', '#e11d48', '#ffffff', '#ffffff', '#101010', 'system', 'square', 0, 36 ),
			'ticket'   => $row( __( 'Ticket', 'liberonda-forms' ), 'ticket', '#c2410c', '#fbe6d4', '#ffffff', '#3a2114', 'trebuchet', 'rounded', 16, 26 ),
			'margin'   => $row( __( 'Margin', 'liberonda-forms' ), 'side', '#0369a1', '#e6eff5', '#ffffff', '#14303f', 'system', 'rounded', 2, 24 ),
			'bulletin' => $row( __( 'Bulletin', 'liberonda-forms' ), 'ink', '#a21caf', '#efe9f0', '#ffffff', '#2a1a2e', 'georgia', 'square', 2, 30 ),
		);
	}

	/** Colour as #rrggbb, or ''. */
	public static function color( $value ) {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/D', $value, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		return preg_match( '/^#[0-9a-f]{6}$/D', $value ) ? $value : '';
	}

	/**
	 * Every key with a safe value.
	 *
	 * @param mixed $raw  Look from anywhere.
	 * @param array $keys Key => default: LOOK, or LOOK with more.
	 * @return array
	 */
	public static function clean( $raw, array $keys = self::LOOK ) {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( $keys as $key => $default ) {
			$value = Cleaner::at( $raw, $key, $default );
			if ( in_array( $key, self::COLORS, true ) ) {
				$out[ $key ] = self::color( $value );
			} elseif ( 'theme' === $key ) {
				$out[ $key ] = is_string( $value ) && isset( self::all()[ $value ] ) ? $value : '';
			} elseif ( 'font' === $key ) {
				$out[ $key ] = is_string( $value ) && isset( self::FONTS[ $value ] ) ? $value : '';
			} elseif ( 'button' === $key ) {
				$out[ $key ] = is_string( $value ) && isset( self::BUTTONS[ $value ] ) ? $value : '';
			} elseif ( 'logo' === $key ) {
				// -1 is "no logo", where the level above has one.
				$out[ $key ] = -1 === (int) $value ? -1 : absint( $value );
			} elseif ( 'width' === $key || 'logo_width' === $key ) {
				$limits      = 'width' === $key ? array( 480, 720 ) : array( 40, 400 );
				$out[ $key ] = absint( $value ) ? min( $limits[1], max( $limits[0], absint( $value ) ) ) : 0;
			} elseif ( isset( self::SOCIAL[ $key ] ) ) {
				$out[ $key ] = esc_url_raw( Cleaner::line( $value ), array( 'http', 'https' ) );
			} elseif ( is_bool( $default ) ) {
				$out[ $key ] = rest_sanitize_boolean( $value );
			} else {
				$out[ $key ] = Cleaner::line( $value );
			}
		}
		return $out;
	}

	/** The brand of the site. */
	public static function site() {
		return self::clean( Settings::get( 'mail.brand' ), self::brand_keys() );
	}

	/** Keys of the brand of the site, with their defaults. */
	public static function brand_keys() {
		return self::LOOK + self::FOOTER + array_fill_keys( array_keys( self::SOCIAL ), '' );
	}

	/**
	 * What to draw.
	 *
	 * @param array $doc  Form, empty for a mail of the site.
	 * @param array $look Look of the e-mail.
	 * @param array $site Brand of the site; the stored one when null.
	 * @return array Tokens with every key of a theme, links, logo and footer.
	 */
	public static function resolve( array $doc = array(), array $look = array(), $site = null ) {
		$themes = self::all();
		$site   = null === $site ? self::site() : self::clean( $site, self::brand_keys() );
		$form   = isset( $doc['settings']['mail'] ) ? (array) $doc['settings']['mail'] : array();
		$colors = ! empty( $form['form_colors'] ) ? self::form_colors( $doc ) : array();
		$levels = array( $site, array_merge( $form, array_filter( $colors ) ), $look );
		$name   = 'plain';
		$set    = array();
		foreach ( $levels as $level ) {
			// Another design brings its own paper and letters: only the brand itself goes with it.
			if ( ! empty( $level['theme'] ) && isset( $themes[ $level['theme'] ] ) && $level['theme'] !== $name ) {
				$name = $level['theme'];
				$set  = array_intersect_key( $set, array_flip( array( 'accent', 'logo', 'logo_width' ) ) );
			}
			$set = array_merge( $set, array_filter( array_intersect_key( $level, self::LOOK ) ) );
		}
		$out             = array_merge( $themes[ $name ], $set );
		$out['theme']    = $name;
		$out['family']   = self::FONTS[ $out['font'] ];
		$out['corner']   = self::BUTTONS[ $out['button'] ];
		$out['on']       = self::on( $out['accent'] );
		$out['link']     = self::readable( $out['accent'], $out['card'] );
		$out['soft']     = self::readable( self::mix( $out['text'], $out['card'], 0.35 ), $out['card'] );
		$out['line']     = self::mix( $out['text'], $out['card'], 0.84 );
		$out['tint']     = self::mix( $out['accent'], $out['card'], 0.92 );
		$out['foot']     = self::readable( self::mix( self::on( $out['background'] ), $out['background'], 0.35 ), $out['background'] );
		$out['is_dark']  = '#ffffff' === self::on( $out['card'] );
		$out['dark']     = array(
			'background' => '#101416',
			'card'       => '#1c2225',
			'text'       => '#e9ecee',
			'soft'       => '#b3bcc1',
			'line'       => '#3a4449',
			'tint'       => '#262e32',
			'link'       => self::readable( $out['accent'], '#1c2225' ),
		);
		$out['site']     = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		$out['home']     = home_url( '/' );
		$out['image']    = self::image( isset( $set['logo'] ) ? (int) $set['logo'] : 0, isset( $set['logo_width'] ) ? (int) $set['logo_width'] : 160 );
		$out['footer']   = ! empty( $form['footer'] ) ? $form['footer'] : $site['footer'];
		$out['address']  = ! empty( $form['address'] ) ? $form['address'] : $site['address'];
		$out['networks'] = array_filter( array_intersect_key( $site, self::SOCIAL ) );
		return $out;
	}

	/** The colour of the buttons of the form. */
	private static function form_colors( array $doc ) {
		$design = array_merge( array_filter( (array) Settings::get( 'design' ), 'is_scalar' ), array_filter( isset( $doc['design'] ) ? (array) $doc['design'] : array(), 'is_scalar' ) );
		$accent = self::color( Cleaner::at( $design, 'button_background' ) );
		$accent = $accent ? $accent : self::color( Cleaner::at( $design, 'accent' ) );
		$card   = self::color( Cleaner::at( $design, 'background' ) );
		$text   = self::color( Cleaner::at( $design, 'text' ) );
		return array(
			'accent' => $accent,
			'card'   => $card,
			// Letters without a colour of their own must be readable on the paper of the form.
			'text'   => $text ? $text : ( $card ? self::on( $card ) : '' ),
		);
	}

	/**
	 * A picture of the media library at a width, drawn from a file twice as wide where there is one.
	 *
	 * @return array|null url, width, height.
	 */
	public static function image( $id, $width ) {
		$source = $id > 0 && wp_attachment_is_image( $id ) ? wp_get_attachment_image_src( $id, array( 2 * $width, 4 * $width ) ) : false;
		if ( ! $source || ! $source[1] || ! $source[2] ) {
			return null;
		}
		$wide = min( $width, (int) $source[1] );
		return array(
			'url'    => set_url_scheme( $source[0], wp_parse_url( home_url(), PHP_URL_SCHEME ) ),
			'width'  => $wide,
			'height' => max( 1, (int) round( $wide * $source[2] / $source[1] ) ),
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
		);
	}

	private static function parts( $color ) {
		return array( hexdec( substr( $color, 1, 2 ) ), hexdec( substr( $color, 3, 2 ) ), hexdec( substr( $color, 5, 2 ) ) );
	}

	/** One colour with a share of another in it. */
	public static function mix( $color, $with, $share ) {
		$one = self::parts( $color );
		$two = self::parts( $with );
		$out = '#';
		foreach ( $one as $i => $value ) {
			$out .= sprintf( '%02x', (int) round( $value + ( $two[ $i ] - $value ) * $share ) );
		}
		return $out;
	}

	private static function light( $color ) {
		$sum = 0;
		foreach ( array_combine( array( 'r', 'g', 'b' ), self::parts( $color ) ) as $name => $value ) {
			$value = $value / 255;
			$value = $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
			$sum  += $value * array( 'r' => 0.2126, 'g' => 0.7152, 'b' => 0.0722 )[ $name ];
		}
		return $sum;
	}

	/** Contrast of two colours, 1 to 21. */
	public static function contrast( $one, $two ) {
		$one = self::light( $one ) + 0.05;
		$two = self::light( $two ) + 0.05;
		return max( $one, $two ) / min( $one, $two );
	}

	/** Black or white, whichever reads better on a colour. */
	public static function on( $color ) {
		return self::contrast( '#ffffff', $color ) >= 4.5 || self::contrast( '#ffffff', $color ) >= self::contrast( '#111111', $color ) ? '#ffffff' : '#111111';
	}

	/** The colour itself when it can be read on the other, or as little changed as needed. */
	public static function readable( $color, $on ) {
		$towards = self::on( $on );
		for ( $i = 0; $i <= 20; $i++ ) {
			$try = self::mix( $color, $towards, $i / 20 );
			if ( self::contrast( $try, $on ) >= 4.5 ) {
				return $try;
			}
		}
		return $towards;
	}
}
