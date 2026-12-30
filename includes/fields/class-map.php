<?php
/**
 * A map.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

use OpenForms\Fields;
use OpenForms\Icons;

defined( 'ABSPATH' ) || exit;

/**
 * OpenStreetMap or Google Maps, drawn only when the visitor asks for it.
 */
class Map extends Display {

	/** Type key. */
	public function type(): string {
		return 'map';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Map', 'openforms' );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array(
				'key'     => 'map_source',
				'type'    => 'select',
				'label'   => __( 'Map', 'openforms' ),
				'choices' => array(
					'osm'    => 'OpenStreetMap',
					'google' => 'Google Maps',
				),
				'default' => 'osm',
				'group'   => 'content',
			),
			array( 'key' => 'map_address', 'type' => 'text', 'label' => __( 'Address', 'openforms' ), 'help' => __( 'Shown on the page. Google Maps also looks for it.', 'openforms' ), 'default' => '', 'translate' => true, 'group' => 'content' ),
			array( 'key' => 'map_point', 'type' => 'text', 'label' => __( 'Latitude and longitude', 'openforms' ), 'help' => __( 'Two numbers, like 41.8902, 12.4922. OpenStreetMap needs them.', 'openforms' ), 'default' => '', 'group' => 'content' ),
			array( 'key' => 'zoom', 'type' => 'number', 'label' => __( 'Zoom', 'openforms' ), 'help' => __( 'From 3, a continent, to 19, a building.', 'openforms' ), 'default' => 15, 'min' => 3, 'max' => 19, 'group' => 'look' ),
			array( 'key' => 'map_height', 'type' => 'number', 'label' => __( 'Height in pixels', 'openforms' ), 'default' => 300, 'min' => 120, 'max' => 900, 'group' => 'look' ),
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field               = parent::sanitize_config( $field );
		$field['zoom']       = is_int( $field['zoom'] ) ? max( 3, min( 19, $field['zoom'] ) ) : $field['zoom'];
		$field['map_height'] = is_int( $field['map_height'] ) ? max( 120, min( 900, $field['map_height'] ) ) : $field['map_height'];

		return $field;
	}

	/** Latitude and longitude, or null. */
	private static function point( $text ) {
		if ( ! preg_match( '/^\s*(-?\d{1,2}(?:\.\d{1,10})?)\s*[,; ]\s*(-?\d{1,3}(?:\.\d{1,10})?)\s*$/D', $text, $m ) || abs( (float) $m[1] ) > 85 || abs( (float) $m[2] ) > 180 ) {
			return null;
		}

		return array( (float) $m[1], (float) $m[2] );
	}

	/**
	 * A place nobody can find is said in the panel.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		$out   = parent::problems( $field );
		$point = self::point( $field['map_point'] );
		if ( ! $point && ( 'osm' === $field['map_source'] || '' !== $field['map_point'] ) ) {
			/* translators: %s: field label. */
			$out['map_point'] = sprintf( __( 'The map "%s" needs a latitude and a longitude, like 41.8902, 12.4922.', 'openforms' ), Fields::called( $field ) );
		} elseif ( ! $point && '' === $field['map_address'] ) {
			/* translators: %s: field label. */
			$out['map_address'] = sprintf( __( 'The map "%s" needs an address.', 'openforms' ), Fields::called( $field ) );
		}

		return $out;
	}

	/** What draws the map, and the page that shows it without a script. */
	private function addresses( array $field, $lang ): array {
		$point = self::point( $field['map_point'] );
		$zoom  = (int) $this->number_setting( $field, 'zoom', 15 );
		if ( 'google' === $field['map_source'] ) {
			$place = $point ? implode( ',', array_map( array( self::class, 'degrees' ), $point ) ) : $field['map_address'];
			return '' === $place ? array() : array(
				'https://www.google.com/maps?output=embed&z=' . $zoom . '&hl=' . rawurlencode( substr( $lang, 0, 2 ) ) . '&q=' . rawurlencode( $place ),
				'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $place ),
				'Google Maps',
			);
		}
		if ( ! $point ) {
			return array();
		}
		list( $lat, $lon ) = $point;
		// As much of the world as fits in 600 by 300 points at this zoom.
		$wide = 360 / pow( 2, $zoom ) * 600 / 256 / 2;
		$high = $wide / 2 * cos( deg2rad( $lat ) );
		$box  = implode( ',', array_map( array( self::class, 'degrees' ), array( $lon - $wide, $lat - $high, $lon + $wide, $lat + $high ) ) );
		$at   = self::degrees( $lat ) . ',' . self::degrees( $lon );
		return array(
			'https://www.openstreetmap.org/export/embed.html?bbox=' . rawurlencode( $box ) . '&layer=mapnik&marker=' . rawurlencode( $at ),
			'https://www.openstreetmap.org/?mlat=' . self::degrees( $lat ) . '&mlon=' . self::degrees( $lon ) . '#map=' . $zoom . '/' . self::degrees( $lat ) . '/' . self::degrees( $lon ),
			'OpenStreetMap',
		);
	}

	/** A point in every language. */
	private static function degrees( $number ): string {
		return \OpenForms\Formula::decimal( (float) $number, 6, true );
	}

	/**
	 * The place, and a button that draws it.
	 *
	 * @param array $field Field.
	 * @param mixed $value Unused.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$found = $this->addresses( $field, $ctx['lang'] );
		if ( ! $found ) {
			return '';
		}
		$title = '' !== $field['label'] ? $field['label'] : $this->name();

		return '<div class="opf-facade opf-map opf-box" style="--opf-map:' . (int) $this->number_setting( $field, 'map_height', 300 ) . 'px"><a class="opf-facade-go" href="' . esc_url( $found[1] ) . '" target="_blank" rel="noopener" data-opf-embed="map" data-opf-src="' . esc_url( $found[0] ) . '" data-opf-title="' . esc_attr( $title ) . '">'
			. '<span class="opf-map-pin">' . Icons::svg( 'map-pin' ) . '</span>' . ( '' === $field['map_address'] ? '' : '<span class="opf-map-address">' . esc_html( $field['map_address'] ) . '</span>' )
			. '<span class="opf-map-show">' . esc_html__( 'Show the map', 'openforms' ) . '</span>'
			/* translators: %s: name of a site, such as OpenStreetMap. */
			. '<span class="opf-facade-note">' . esc_html( sprintf( __( 'It is loaded from %s', 'openforms' ), $found[2] ) ) . '</span></a></div>';
	}

	/**
	 * Its script.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return array( 'embed' );
	}
}
