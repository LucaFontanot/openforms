<?php
/**
 * The looks an owner can choose, for the site, a form, a block or one field.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans design choices and turns them into classes and CSS variables.
 *
 * How a design reaches the page, for whoever draws it elsewhere (the panel, the editor):
 * - "preset" gives the class lbf-p-{id}, and lbf-full unless it follows the theme. The choices of a preset lie under those of the owner.
 * - "scheme" gives lbf-scheme-{light|dark}; a preset that is the other way is painted again (Design_Scheme).
 * - a preset without a frame of its own gives lbf-flat or lbf-bare: its answers stand in line with the page.
 * - any other key gives the class lbf-d-{key} and the variable --lbf-{key} with its value;
 *   a key of type "choice" gives the class lbf-d-{key}-{value} too;
 *   "button_width" full is written 100%; "background_image" (an attachment id) becomes url("…").
 * - On one field ("style") the same goes on .lbf-field, for the keys of scope "both".
 * POST liberonda-forms/v1/admin/design answers with exactly this for any design.
 */
class Design {

	/** Choosing one of these leaves the painting to the theme, as it always did. */
	const OPEN_PRESETS = array( 'theme', 'clean', 'soft', 'contrast' );

	/** Looks on plain paper, without a frame. */
	const FLAT = array( 'minimal', 'underline', 'filled' );

	/** A key of the owner => keys of a preset that would cover or contradict it. */
	const COVERS = array(
		'background'        => array( 'background_gradient', 'background_image', 'overlay' ),
		'button_background' => array( 'button_gradient', 'button_border', 'button_hover_background', 'button_hover_border' ),
		'accent'            => array( 'button_gradient', 'button_hover_background', 'button_hover_border' ),
		'gap'               => array( 'row_gap', 'column_gap' ),
		'field_padding'     => array( 'field_padding_x', 'field_padding_y' ),
	);

	/** Add hooks. */
	public static function init() {
		add_action(
			'rest_api_init',
			static function () {
				Rest::route( '/admin/design', 'POST', array( self::class, 'rest' ), 'liberonda_forms_manage_forms' );
			}
		);
	}

	/**
	 * What the panel builds its controls from: see Design_Tokens::all().
	 *
	 * @return array[]
	 */
	public static function tokens(): array {
		return Design_Tokens::all();
	}

	/**
	 * The ready looks: id, label, description, category, design, fonts.
	 *
	 * @return array[]
	 */
	public static function presets(): array {
		return Design_Presets::all();
	}

	/**
	 * Classes, style and font files of a design that is not saved, for the panel.
	 *
	 * @param \WP_REST_Request $request design, or style for one field.
	 * @return array
	 */
	public static function rest( $request ) {
		$style  = $request->get_param( 'style' );
		$design = self::sanitize( (array) ( null !== $style ? $style : $request->get_param( 'design' ) ) );
		return ( null !== $style ? self::field( $design ) : self::attributes( self::merge( (array) Settings::get( 'design' ), $design ) ) )
			+ array( 'fonts' => class_exists( Fonts::class ) ? Fonts::sheets( self::expand( $design ) ) : array() );
	}

	/**
	 * Keeps the known keys with safe values.
	 *
	 * @param array $design Design from anywhere.
	 * @return array
	 */
	public static function sanitize( array $design ): array {
		$types = Design_Tokens::types();
		$clean = array();
		foreach ( $design as $key => $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			if ( 'preset' === $key ) {
				$value = Design_Presets::exists( $value ) ? $value : null;
			} else {
				$value = isset( $types[ $key ] ) ? self::value( $key, $types[ $key ], $value ) : null;
			}
			if ( null !== $value ) {
				$clean[ $key ] = $value;
			}
		}
		return $clean;
	}

	/** A safe value of a key, or null. Nothing kept here can end a declaration or an attribute. */
	private static function value( $key, $type, $value ) {
		$row = Design_Tokens::rows()[ $key ];
		$var = '/^var\(--[A-Za-z0-9_-]+\)$/D';
		switch ( $type ) {
			case 'color':
				return self::is_color( $value ) ? $value : null;
			case 'length':
				$value = preg_match( '/^-?\d+(\.\d+)?$/D', $value ) && 0.0 !== (float) $value ? $value . 'px' : $value;
				$sign  = $row['min'] < 0 ? '-?' : '';
				$one   = '(' . $sign . '\d{1,4}(\.\d{1,3})?(px|em|rem|%)|0|var\(--[A-Za-z0-9_-]+\))';
				return preg_match( '/^' . $one . ( 'field_padding' === $key ? '( ' . $one . '){0,3}' : '' ) . '$/D', $value ) ? $value : null;
			case 'number':
				$ok = preg_match( '/^\d{1,4}(\.\d{1,3})?$/D', $value ) && $value >= $row['min'] && $value <= $row['max'];
				return $ok ? $value : null;
			case 'choice':
				$weight = in_array( $key, array( 'label_weight', 'button_weight', 'section_weight' ), true ) && preg_match( '/^([1-9]00|normal|bold)$/D', $value );
				return $weight || isset( $row['choices'][ $value ] ) ? $value : null;
			case 'font':
				return preg_match( $var, $value ) || preg_match( '/^[\p{L}\p{N} ,\'"_-]{1,250}$/uD', $value ) && 0 === substr_count( $value, '"' ) % 2 && 0 === substr_count( $value, "'" ) % 2 ? $value : null;
			case 'shadow':
				return self::is_shadow( $value ) ? $value : null;
			case 'image':
				return preg_match( '/^[1-9]\d{0,11}$/D', $value ) ? $value : null;
			case 'icon':
				return '' !== Schema::icon( $value ) ? $value : null;
		}
		return null;
	}

	/**
	 * Site, then form, then block: the most specific choice wins. A complete look replaces what
	 * was chosen for another one: colours made for a dark form say nothing about a light one.
	 *
	 * @param array ...$layers Designs, the most general first.
	 * @return array
	 */
	public static function merge( array ...$layers ): array {
		$merged = array();
		foreach ( $layers as $layer ) {
			$layer = self::sanitize( $layer );
			$old   = isset( $merged['preset'] ) ? $merged['preset'] : 'theme';
			if ( isset( $layer['preset'] ) && $layer['preset'] !== $old && ( self::is_complete( $old ) || self::is_complete( $layer['preset'] ) ) ) {
				$merged = array();
			}
			$merged = array_merge( $merged, $layer );
		}
		return $merged;
	}

	/**
	 * Whether a preset paints everything by itself.
	 *
	 * @param string $preset Id.
	 * @return bool
	 */
	public static function is_complete( $preset ): bool {
		return ! in_array( $preset, self::OPEN_PRESETS, true );
	}

	/**
	 * The design with the choices of its preset under it.
	 *
	 * @param array $design Clean design.
	 * @return array
	 */
	public static function expand( array $design ): array {
		$base = isset( $design['preset'] ) ? Design_Presets::design( $design['preset'] ) : array();
		if ( ! $base ) {
			return $design;
		}
		$base = Design_Scheme::paint( $base, isset( $design['scheme'] ) ? $design['scheme'] : 'auto', isset( $design['accent'] ) ? $design['accent'] : '' );
		foreach ( self::COVERS as $key => $covered ) {
			if ( isset( $design[ $key ] ) ) {
				$base = array_diff_key( $base, array_flip( $covered ) );
			}
		}
		$all = array_merge( $base, $design );
		// Another colour under the text of a button: the text follows, unless it was chosen too.
		$under = isset( $all['button_background'] ) ? $all['button_background'] : ( isset( $all['accent'] ) ? $all['accent'] : '' );
		if ( ! isset( $design['button_text'] ) && ( isset( $design['accent'] ) || isset( $design['button_background'] ) ) && self::contrast( $under, isset( $base['button_text'] ) ? $base['button_text'] : '#fff' ) < 4.5 ) {
			$all['button_text'] = self::readable( $under );
		}
		return $all;
	}

	/**
	 * Classes and inline style of a wrapper.
	 *
	 * @param array $design Design.
	 * @return array class and style.
	 */
	public static function attributes( array $design ): array {
		$design = self::sanitize( $design );
		$all    = self::expand( $design );
		$parts  = self::parts( $all );
		$preset = isset( $design['preset'] ) ? $design['preset'] : 'theme';
		array_unshift( $parts['classes'], 'lbf-p-' . $preset . ( self::is_complete( $preset ) ? ' lbf-full' : '' ) );
		$frame = self::frame( $design, $all );
		if ( '' !== $frame ) {
			$parts['classes'][] = $frame;
		}
		return array(
			'class' => implode( ' ', $parts['classes'] ),
			'style' => $parts['style'],
		);
	}

	/**
	 * The class of a complete look that has no frame to keep its content away from: lbf-bare when
	 * nothing is painted behind it, lbf-flat for the plain paper of the looks in FLAT. The first
	 * looks are left as they have always been, and so is a space the owner chose.
	 */
	private static function frame( array $design, array $all ) {
		if ( ! isset( $design['preset'] ) || ! self::is_complete( $design['preset'] ) || isset( $design['padding'] )
			|| array_diff( array_intersect_key( $all, array_flip( array( 'background_gradient', 'background_image', 'form_border', 'form_border_width', 'form_shadow' ) ) ), array( 'none', '0', '0px' ) ) ) {
			return '';
		}
		if ( isset( $all['background'] ) && preg_match( '/^(transparent|#[0-9a-f]{3}0|#[0-9a-f]{6}00)$/iD', $all['background'] ) ) {
			return 'lbf-bare';
		}
		$plain = Design_Presets::design( $design['preset'] );
		return in_array( $design['preset'], self::FLAT, true ) && ! isset( $design['form_radius'] ) && $all['background'] === $plain['background'] ? 'lbf-flat' : '';
	}

	/**
	 * Classes and inline style of one field that looks different from the form.
	 *
	 * @param array $style Design of the field.
	 * @return array class and style.
	 */
	public static function field( array $style ): array {
		$style = self::sanitize( $style );
		foreach ( Design_Tokens::rows() as $key => $row ) {
			if ( 'both' !== $row['scope'] ) {
				unset( $style[ $key ] );
			}
		}
		unset( $style['preset'] );
		$parts = self::parts( $style );
		return array(
			'class' => implode( ' ', $parts['classes'] ),
			'style' => $parts['style'],
		);
	}

	/** The classes and variables of clean choices. */
	private static function parts( array $design ) {
		$types   = Design_Tokens::types();
		$classes = array();
		$style   = '';
		foreach ( $design as $key => $value ) {
			if ( 'preset' === $key || 'button_icon' === $key ) {
				continue;
			}
			if ( 'scheme' === $key ) {
				if ( 'auto' !== $value ) {
					$classes[] = 'lbf-scheme-' . $value;
				}
				continue;
			}
			$classes[] = 'lbf-d-' . $key;
			if ( 'choice' === $types[ $key ] ) {
				// A weight is written as it is: no rule asks for one value of it.
				if ( ! preg_match( '/_(weight|case|style)$/D', $key ) ) {
					$classes[] = 'lbf-d-' . $key . '-' . $value;
				}
				if ( 'button_width' === $key ) {
					$value = 'full' === $value ? '100%' : 'auto';
				} elseif ( preg_match( '/_(variant|float|icon_position)$/D', $key ) || 'animation' === $key ) {
					continue;
				}
			} elseif ( 'image' === $types[ $key ] ) {
				$value = self::image( $value );
				if ( '' === $value ) {
					array_pop( $classes );
					continue;
				}
			} elseif ( 'font' === $types[ $key ] && class_exists( Fonts::class ) ) {
				$value = Fonts::family( $value );
			}
			// With a unit, so that the style sheet can count with it.
			$style .= '--lbf-' . $key . ':' . ( '0' === $value && 'length' === $types[ $key ] ? '0px' : $value ) . ';';
		}
		// A box background chosen without a text colour: black or white, whichever reads on it.
		if ( isset( $design['field_background'] ) && ! isset( $design['text'] ) && ! isset( $design['field_text'] ) && self::contrast( $design['field_background'], 'black' ) > 0 ) {
			$style .= '--lbf-field_color:' . self::readable( $design['field_background'] ) . ';';
		}
		// The sign inside a chosen box.
		$mark = isset( $design['choice_color'] ) ? $design['choice_color'] : ( isset( $design['accent'] ) ? $design['accent'] : '' );
		if ( self::contrast( $mark, 'black' ) > 0 ) {
			$style .= '--lbf-tick:' . ( self::contrast( $mark, 'white' ) >= 4.5 ? '#fff' : self::readable( $mark ) ) . ';';
		}
		// That sign is made for the colour of the marks. What is filled with the accent has its own.
		if ( isset( $design['choice_color'], $design['accent'] ) && self::contrast( $design['accent'], 'black' ) > 0 ) {
			$style .= '--lbf-on-accent:' . ( self::contrast( $design['accent'], 'white' ) >= 4.5 ? '#fff' : self::readable( $design['accent'] ) ) . ';';
		}
		return array(
			'classes' => $classes,
			'style'   => $style,
		);
	}

	/** An attachment as the value of background-image, or nothing. */
	private static function image( $id ) {
		$url = wp_get_attachment_image_url( (int) $id, '2048x2048' );
		$url = $url ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';
		return '' === $url ? '' : 'url("' . strtr( $url, array( '"' => '%22', '\\' => '%5C', '(' => '%28', ')' => '%29', "\n" => '' ) ) . '")';
	}

	/**
	 * How the labels of a field move, if they do.
	 *
	 * @param array $design Design of the form.
	 * @param array $style  Design of the field.
	 * @return string '', inside or border.
	 */
	public static function floating( array $design, array $style ): string {
		$all = array_merge( self::expand( $design ), array_diff_key( $style, array( 'preset' => 1 ) ) );
		// The field may choose a style without a moving label in a form that has one.
		if ( isset( $style['field_variant'] ) && ! isset( $style['label_float'] ) ) {
			unset( $all['label_float'] );
		}
		$float = isset( $all['label_float'] ) ? $all['label_float'] : ( isset( $all['field_variant'] ) && 'material' === $all['field_variant'] ? 'inside' : 'none' );
		// On the border the label hides a piece of the line: it needs to know a colour for that.
		if ( 'border' === $float && ! isset( $all['background'] ) && ! isset( $all['field_background'] ) ) {
			$float = 'inside';
		}
		return 'none' === $float ? '' : $float;
	}

	/**
	 * Whether a form needs the style sheet of the designs: many forms leave all to the theme.
	 *
	 * @param array $design Merged design.
	 * @param array $doc    Document.
	 * @return bool
	 */
	public static function needs_sheet( array $design, array $doc ): bool {
		if ( array_diff_key( $design, array( 'preset' => 1, 'scheme' => 1 ) ) || ( isset( $design['preset'] ) && self::is_complete( $design['preset'] ) ) ) {
			return true;
		}
		foreach ( Repeater\Rows::flat( $doc['fields'] ) as $field ) {
			if ( ! empty( $field['style'] ) || ! empty( $field['icon'] ) || ! empty( $field['tooltip'] ) || ( isset( $field['help_position'] ) && 'above' === $field['help_position'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Black or white, whichever is easier to read on a colour.
	 *
	 * @param string $color Colour behind the text.
	 * @return string
	 */
	public static function readable( $color ): string {
		return self::contrast( $color, 'black' ) >= self::contrast( $color, 'white' ) ? '#000' : '#fff';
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

	/** One to four shadows. */
	private static function is_shadow( $value ) {
		if ( 'none' === $value ) {
			return true;
		}
		$list = preg_split( '/,\s*(?![^()]*\))/', $value );
		foreach ( $list as $one ) {
			if ( ! preg_match( '/^(?:inset )?(?:-?\d{1,3}(?:\.\d{1,3})?(?:px|em|rem)?\s+){2,4}(\S.*)$/D', trim( $one ), $m ) || ! self::is_color( $m[1] ) ) {
				return false;
			}
		}
		return count( $list ) < 5;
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
