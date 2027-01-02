<?php
/**
 * [liberonda_forms] and [liberonda_forms_part], for pages built without blocks.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The same renderer as the blocks.
 */
class Shortcodes {

	/** Add hooks. */
	public static function init() {
		add_shortcode( 'liberonda_forms', array( __CLASS__, 'form' ) );
		add_shortcode( 'liberonda_forms_part', array( __CLASS__, 'part' ) );
	}

	/**
	 * [liberonda_forms id="1" class=""], or [liberonda_forms id="1" display="popup" button="Write to us"]
	 * for a button that opens the form.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function form( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'      => 0,
				'class'   => '',
				'display' => '',
				'button'  => '',
			),
			$atts,
			'liberonda_forms'
		);
		if ( '' !== (string) $atts['display'] || '' !== (string) $atts['button'] ) {
			return Display::button( absint( $atts['id'] ), sanitize_key( $atts['display'] ), sanitize_text_field( $atts['button'] ), (string) $atts['class'] );
		}
		return Renderer::form( absint( $atts['id'] ), array( 'class' => $atts['class'] ) );
	}

	/**
	 * [liberonda_forms_part form="1" part="field" key="email"].
	 *
	 * @param array|string $atts    Attributes.
	 * @param string|null  $content Content of a condition.
	 * @return string
	 */
	public static function part( $atts, $content = null ) {
		$atts = shortcode_atts(
			array(
				'form'  => 0,
				'part'  => 'field',
				'key'   => '',
				'label' => 'yes',
				'when'  => '',
				'class' => '',
			),
			$atts,
			'liberonda_forms_part'
		);
		return Renderer::part(
			absint( $atts['form'] ),
			sanitize_key( $atts['part'] ),
			array(
				'field'      => sanitize_key( $atts['key'] ),
				'show_label' => ! in_array( $atts['label'], array( 'no', '0', 'false' ), true ),
				// "key=value" shows the content only for that answer.
				'when'       => self::when( (string) $atts['when'] ),
				'class'      => $atts['class'],
				'content'    => null === $content ? '' : do_shortcode( $content ),
			)
		);
	}

	private static function when( $text ) {
		$pair = explode( '=', $text, 2 );
		if ( 2 !== count( $pair ) ) {
			return null;
		}
		return array(
			'match' => 'all',
			'rules' => array(
				array(
					'field' => sanitize_key( $pair[0] ),
					'op'    => 'is',
					'value' => $pair[1],
				),
			),
		);
	}
}
