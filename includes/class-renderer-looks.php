<?php
/**
 * Icons, tooltips and the look of single fields; style sheets that belong to one form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Part of Renderer.
 */
trait Renderer_Looks {

	/** The style attribute for what Design gives. */
	private static function style( array $look ) {
		return '' === $look['style'] ? '' : ' style="' . esc_attr( $look['style'] ) . '"';
	}

	/**
	 * What a field wears.
	 *
	 * @param array  $field   Field.
	 * @param string $control Its control.
	 * @param string $id      Id of the control.
	 * @param bool   $float   Whether its label moves.
	 * @param array  $design  Design of the form, with that of its preset.
	 * @return array class (with a space before), style, icon, tooltip, control.
	 */
	private static function dressed( array $field, $control, $id, $float, array $design ) {
		$own   = Design::field( $field['style'] );
		$class = '' === $own['class'] ? '' : ' ' . $own['class'];
		$icon  = Icons::svg( $field['icon'] );
		if ( '' !== $icon && 'label' !== $field['icon_position'] ) {
			$inside = self::icon_inside( $control, $icon, 'end' === $field['icon_position'] ? 'end' : 'start' );
			if ( null !== $inside ) {
				$control = $inside;
				$class  .= ' lbf-has-icon-' . $field['icon_position'];
				$icon    = '';
			}
		}
		if ( $float ) {
			// The browser says that a box is empty only when it has an example text, even a blank one.
			$control = preg_replace( '/<(input|textarea)\b(?![^<>]*\splaceholder=)/', '<$1 placeholder=" "', $control );
		}
		// Boxes, pills or cards chosen in the design, for a field that chose none of its own.
		$looks = array_merge( $design, $field['style'] );
		if ( isset( $looks['choice_variant'] ) && 'plain' !== $looks['choice_variant'] ) {
			// Cards find their own columns, unless the owner chose how many.
			$auto    = 'cards' === $looks['choice_variant'] && false === strpos( $control, 'lbf-cols-' ) ? ' lbf-auto' : '';
			$control = preg_replace( '/class="lbf-choices(?![^"]*lbf-as-)([^"]*)"/', 'class="lbf-choices$1 lbf-as-' . $looks['choice_variant'] . $auto . '"', $control );
		}
		$tip = '';
		if ( '' !== $field['tooltip'] ) {
			$class .= ' lbf-has-tip';
			wp_enqueue_script( 'liberonda_forms_tooltip' );
			$name = trim( (string) preg_replace( '/\[([^\[\]]+)\]\([^()\s]+\)/', '$1', $field['label'] ) );
			/* translators: %s: label of a field. */
			$name = '' === $name ? __( 'More information', 'liberonda-forms' ) : sprintf( __( 'About: %s', 'liberonda-forms' ), $name );
			$tip  = '<span class="lbf-tip" data-lbf-tip><button type="button" class="lbf-tip-button" aria-label="' . esc_attr( $name ) . '" aria-describedby="' . esc_attr( $id ) . '-tip">?</button>'
				. '<span class="lbf-tip-text" role="tooltip" id="' . esc_attr( $id ) . '-tip">' . self::text( $field['tooltip'] ) . '</span></span>';
		}
		return array(
			'class'   => $class,
			'style'   => self::style( $own ),
			'icon'    => $icon,
			'tooltip' => $tip,
			'control' => $control,
		);
	}

	/** The first box of a control with an icon in it, or null when it has none to put it in. */
	private static function icon_inside( $control, $icon, $side ) {
		$box  = '~<input\b(?![^<>]*\stype="(?:hidden|checkbox|radio|range|file|color|submit|button)")[^<>]*>|<select\b(?![^<>]*\smultiple)[^<>]*>.*?</select>|<textarea\b[^<>]*>.*?</textarea>~s';
		$done = preg_replace_callback(
			$box,
			static function ( $m ) use ( $icon, $side ) {
				$tall = 0 === strpos( $m[0], '<textarea' ) ? ' lbf-ico-top' : '';
				return '<span class="lbf-ico lbf-ico-' . $side . $tall . '"><span class="lbf-ico-mark">' . $icon . '</span>' . $m[0] . '</span>';
			},
			(string) $control,
			1,
			$count
		);
		return $count && null !== $done ? $done : null;
	}

	/**
	 * Queues the styles, the letters and the owner's CSS of a form. Where no page prints queued
	 * styles (the preview of a block, a fragment fetched later) they come with the form.
	 *
	 * @param int   $id     Form.
	 * @param array $doc    Document in the language of the page.
	 * @param array $design Merged design.
	 * @return string
	 */
	public static function sheets( $id, array $doc, array $design ) {
		$designs = array( Design::expand( $design ) );
		foreach ( Repeater\Rows::flat( $doc['fields'] ) as $field ) {
			if ( ! empty( $field['style'] ) ) {
				$designs[] = (array) $field['style'];
			}
		}
		$css    = Custom_Css::for_form(
			array(
				'id'  => $id,
				'doc' => $doc,
			)
		);
		$inline = wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || did_action( 'wp_print_footer_scripts' );
		$parts  = array_merge( Style_Parts::of( $doc, $designs[0] ), Design::needs_sheet( $design, $doc ) ? array( 'design' ) : array() );
		Style_Parts::enqueue( $parts );
		$html = Style_Parts::links( $parts, $inline );
		foreach ( Fonts::sheets( ...$designs ) as $slug => $url ) {
			if ( $inline ) {
				$html .= '<link rel="stylesheet" href="' . esc_url( $url ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Nothing prints the queue here.
			} else {
				wp_enqueue_style( 'liberonda_forms_font_' . $slug, $url, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the address carries it.
			}
		}
		if ( '' === $css ) {
			return $html;
		}
		if ( $inline ) {
			return $html . '<style>' . $css . '</style>';
		}
		$handle = 'liberonda_forms_css_' . $id;
		if ( ! wp_style_is( $handle, 'registered' ) ) {
			wp_register_style( $handle, false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- No file.
			wp_add_inline_style( $handle, $css );
		}
		wp_enqueue_style( $handle );
		return $html;
	}
}
