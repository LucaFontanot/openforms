<?php
/**
 * The settings an integration declares, and values cleaned by them.
 *
 * @package OpenForms
 */

namespace OpenForms;

use OpenForms\Api\Integration;

defined( 'ABSPATH' ) || exit;

/**
 * The settings an integration declares, and values cleaned by them.
 *
 * @internal
 */
class Integration_Settings {

	public static function schema( Integration $integration, $which ) {
		$out = array();
		foreach ( (array) Integrations::ask( $integration, $which, array() ) as $item ) {
			if ( ! is_array( $item ) || empty( $item['key'] ) ) {
				continue;
			}
			$item += array(
				'type'  => 'text',
				'label' => $item['key'],
			);
			// A secret of a form would travel with every export of the form.
			if ( 'settings' !== $which || 'secret' !== $item['type'] ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/** Values cleaned by a schema; keys that are not in it are dropped, missing ones get their default. */
	public static function values( array $schema, array $raw ) {
		$out = array();
		foreach ( $schema as $item ) {
			$key     = $item['key'];
			$default = isset( $item['default'] ) ? $item['default'] : ( 'toggle' === $item['type'] ? false : '' );
			$value   = array_key_exists( $key, $raw ) ? $raw[ $key ] : $default;
			if ( 'toggle' === $item['type'] ) {
				$value = rest_sanitize_boolean( $value );
			} elseif ( 'number' === $item['type'] ) {
				$value = is_numeric( $value ) ? $value + 0 : $default;
			} elseif ( 'textarea' === $item['type'] ) {
				$value = Schema::text( $value );
			} else {
				$value = Schema::line( $value );
				if ( 'select' === $item['type'] && ! empty( $item['choices'] ) && ! array_key_exists( $value, $item['choices'] ) ) {
					$value = $default;
				}
			}
			$out[ $key ] = $value;
		}
		return $out;
	}
}
