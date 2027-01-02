<?php
/**
 * The icon library: Lucide, as inline SVG.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * No icon font and no file for visitors to download: a page holds the shapes it shows.
 */
class Icons {

	/** Add hooks. */
	public static function init() {
		add_action(
			'rest_api_init',
			static function () {
				Rest::route( '/admin/icons', 'GET', array( self::class, 'rest' ), 'liberonda_forms_manage_forms' );
			}
		);
	}

	/** Name => shapes. */
	private static function shapes() {
		static $shapes = null;
		if ( null === $shapes ) {
			$shapes = require LIBERONDA_FORMS_PATH . 'includes/data/icons/shapes.php';
		}
		return $shapes;
	}

	/**
	 * Whether the library has an icon.
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	public static function has( $name ): bool {
		return is_string( $name ) && '' !== $name && isset( self::shapes()[ $name ] );
	}

	/**
	 * An icon as safe HTML, hidden from screen readers: the text beside it says what it means.
	 *
	 * @param string $name       Name.
	 * @param array  $attributes More attributes of the svg element; "class" is added to lbf-icon.
	 * @return string Empty for a name the library does not have.
	 */
	public static function svg( $name, array $attributes = array() ): string {
		if ( ! self::has( $name ) ) {
			return '';
		}
		$class = 'lbf-icon' . ( empty( $attributes['class'] ) ? '' : ' ' . $attributes['class'] );
		$class .= preg_match( '/(^|-)(left|right)(-|$)|^(send|reply|forward|log-in|log-out)/', $name ) && ! preg_match( '/left-right|right-left/', $name ) ? ' lbf-icon-flip' : '';
		unset( $attributes['class'] );
		$html = '';
		foreach ( $attributes + array(
			'viewBox'         => '0 0 24 24',
			'width'           => '20',
			'height'          => '20',
			'fill'            => 'none',
			'stroke'          => 'currentColor',
			'stroke-width'    => '2',
			'stroke-linecap'  => 'round',
			'stroke-linejoin' => 'round',
			'aria-hidden'     => 'true',
			'focusable'       => 'false',
		) as $key => $value ) {
			if ( preg_match( '/^(?!on)[a-z][a-zA-Z-]*$/D', (string) $key ) && is_scalar( $value ) ) {
				$html .= ' ' . $key . '="' . esc_attr( (string) $value ) . '"';
			}
		}
		return '<svg xmlns="http://www.w3.org/2000/svg" class="' . esc_attr( $class ) . '"' . $html . '>' . self::shapes()[ $name ] . '</svg>';
	}

	private static function groups() {
		return array(
			'people'     => __( 'People', 'liberonda-forms' ),
			'contact'    => __( 'Contact', 'liberonda-forms' ),
			'places'     => __( 'Places', 'liberonda-forms' ),
			'time'       => __( 'Time', 'liberonda-forms' ),
			'documents'  => __( 'Documents', 'liberonda-forms' ),
			'money'      => __( 'Money and shopping', 'liberonda-forms' ),
			'work'       => __( 'Work and study', 'liberonda-forms' ),
			'delivery'   => __( 'Delivery', 'liberonda-forms' ),
			'travel'     => __( 'Travel', 'liberonda-forms' ),
			'food'       => __( 'Food', 'liberonda-forms' ),
			'health'     => __( 'Health', 'liberonda-forms' ),
			'nature'     => __( 'Nature and animals', 'liberonda-forms' ),
			'leisure'    => __( 'Leisure', 'liberonda-forms' ),
			'home'       => __( 'Home', 'liberonda-forms' ),
			'technology' => __( 'Technology', 'liberonda-forms' ),
			'safety'     => __( 'Safety', 'liberonda-forms' ),
			'signs'      => __( 'Signs and actions', 'liberonda-forms' ),
			'arrows'     => __( 'Arrows', 'liberonda-forms' ),
		);
	}

	/**
	 * What the interface knows at once: the library itself is asked for when a picker opens.
	 *
	 * @return array
	 */
	public static function panel_data(): array {
		return array( 'route' => '/liberonda-forms/v1/admin/icons' );
	}

	/**
	 * The library for the picker.
	 *
	 * @return array groups (id, label, icons: name => search words) and shapes (name => inside of
	 *               an svg element of 24 by 24, drawn with strokes).
	 */
	public static function library(): array {
		$words  = require LIBERONDA_FORMS_PATH . 'includes/data/icons/groups.php';
		$groups = array();
		foreach ( self::groups() as $id => $label ) {
			$groups[] = array(
				'id'    => $id,
				'label' => $label,
				'icons' => $words[ $id ],
			);
		}
		return array(
			'groups' => $groups,
			'shapes' => self::shapes(),
		);
	}

	/** Answers the picker. */
	public static function rest() {
		$response = new \WP_REST_Response( self::library() );
		$response->header( 'Cache-Control', 'private, max-age=86400' );
		return $response;
	}
}
