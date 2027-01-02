<?php
/**
 * The settings an integration declares, and values cleaned by them.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Api\Integration;
use Liberonda\Forms\Services\Vault;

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
			if ( 'channels' === $item['type'] ) {
				$value = self::channels( $value );
			} elseif ( 'toggle' === $item['type'] ) {
				$value = rest_sanitize_boolean( $value );
			} elseif ( 'number' === $item['type'] ) {
				$value = is_numeric( $value ) ? $value + 0 : $default;
			} elseif ( 'textarea' === $item['type'] || ! empty( $item['large'] ) ) {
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

	/** Named addresses: [ { id, name, url } ]. */
	private static function channels( $raw ) {
		$out   = array();
		$taken = array();
		foreach ( array_slice( is_array( $raw ) ? $raw : array(), 0, 50 ) as $item ) {
			$item = (array) $item;
			$url  = trim( Schema::line( isset( $item['url'] ) ? $item['url'] : '' ) );
			$name = Entries::cut( Schema::line( isset( $item['name'] ) ? $item['name'] : '' ), 80 );
			if ( '' === $url ) {
				continue;
			}
			$out[] = array(
				'id'   => Cleaner::id( isset( $item['id'] ) ? $item['id'] : '', 'c', $taken ),
				'name' => '' !== $name ? $name : (string) wp_parse_url( $url, PHP_URL_HOST ),
				'url'  => $url,
			);
		}
		return $out;
	}

	/** The panel never has the stored addresses: a channel without one keeps the one it had. */
	public static function kept( array $schema, array $partial, array $before ) {
		foreach ( $schema as $item ) {
			$key = $item['key'];
			if ( 'channels' !== $item['type'] || ! isset( $partial[ $key ] ) || ! is_array( $partial[ $key ] ) ) {
				continue;
			}
			$old = array_column( (array) $before[ $key ], 'url', 'id' );
			foreach ( $partial[ $key ] as $i => $channel ) {
				if ( is_array( $channel ) && empty( $channel['url'] ) && isset( $channel['id'] ) && is_string( $channel['id'] ) && isset( $old[ $channel['id'] ] ) ) {
					$partial[ $key ][ $i ]['url'] = $old[ $channel['id'] ];
				}
			}
		}
		return $partial;
	}

	/** Secrets encrypted, for the database. */
	public static function sealed( array $schema, array $values ) {
		return self::turned( $schema, $values, array( Vault::class, 'seal' ) );
	}

	/** Secrets readable, from the database. */
	public static function opened( array $schema, array $values ) {
		return self::turned( $schema, $values, array( Vault::class, 'open' ) );
	}

	private static function turned( array $schema, array $values, callable $turn ) {
		foreach ( $schema as $item ) {
			$key = $item['key'];
			if ( empty( $values[ $key ] ) ) {
				continue;
			}
			if ( 'secret' === $item['type'] ) {
				$values[ $key ] = $turn( $values[ $key ] );
			} elseif ( 'channels' === $item['type'] && is_array( $values[ $key ] ) ) {
				foreach ( $values[ $key ] as $i => $channel ) {
					if ( isset( $channel['url'] ) ) {
						$values[ $key ][ $i ]['url'] = $turn( $channel['url'] );
					}
				}
			}
		}
		return $values;
	}
}
