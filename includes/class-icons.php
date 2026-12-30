<?php
/**
 * The icon library: Lucide, as inline SVG.
 *
 * @package OpenForms
 */

namespace OpenForms;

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
				Rest::route( '/admin/icons', 'GET', array( self::class, 'rest' ), 'opf_manage_forms' );
			}
		);
	}

	/** Name => shapes. */
	private static function shapes() {
		static $shapes = null;
		if ( null === $shapes ) {
			$shapes = require OPENFORMS_PATH . 'includes/data/icons/shapes.php';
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
	 * @param array  $attributes More attributes of the svg element; "class" is added to opf-icon.
	 * @return string Empty for a name the library does not have.
	 */
	public static function svg( $name, array $attributes = array() ): string {
		if ( ! self::has( $name ) ) {
			return '';
		}
		$class = 'opf-icon' . ( empty( $attributes['class'] ) ? '' : ' ' . $attributes['class'] );
		$class .= preg_match( '/(^|-)(left|right)(-|$)|^(send|reply|forward|log-in|log-out)/', $name ) && ! preg_match( '/left-right|right-left/', $name ) ? ' opf-icon-flip' : '';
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
			'people'     => __( 'People', 'openforms' ),
			'contact'    => __( 'Contact', 'openforms' ),
			'places'     => __( 'Places', 'openforms' ),
			'time'       => __( 'Time', 'openforms' ),
			'documents'  => __( 'Documents', 'openforms' ),
			'money'      => __( 'Money and shopping', 'openforms' ),
			'work'       => __( 'Work and study', 'openforms' ),
			'delivery'   => __( 'Delivery', 'openforms' ),
			'travel'     => __( 'Travel', 'openforms' ),
			'food'       => __( 'Food', 'openforms' ),
			'health'     => __( 'Health', 'openforms' ),
			'nature'     => __( 'Nature and animals', 'openforms' ),
			'leisure'    => __( 'Leisure', 'openforms' ),
			'home'       => __( 'Home', 'openforms' ),
			'technology' => __( 'Technology', 'openforms' ),
			'safety'     => __( 'Safety', 'openforms' ),
			'signs'      => __( 'Signs and actions', 'openforms' ),
			'arrows'     => __( 'Arrows', 'openforms' ),
		);
	}

	/**
	 * What the interface knows at once: the library itself is asked for when a picker opens.
	 *
	 * @return array
	 */
	public static function panel_data(): array {
		return array( 'route' => '/openforms/v1/admin/icons' );
	}

	/**
	 * The library for the picker.
	 *
	 * @return array groups (id, label, icons: name => search words) and shapes (name => inside of
	 *               an svg element of 24 by 24, drawn with strokes).
	 */
	public static function library(): array {
		$words  = require OPENFORMS_PATH . 'includes/data/icons/groups.php';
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
