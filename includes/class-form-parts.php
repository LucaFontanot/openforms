<?php
/**
 * Groups of form settings that belong to a module.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * A module adds its group once, in its init(). The document then keeps it under settings.{name},
 * cleaned by the module, and the module's texts can be translated like all others.
 *
 * @internal
 */
class Form_Parts {

	/** Name => array( clean, texts ). */
	private static $parts = array();

	/**
	 * Adds a group.
	 *
	 * @param string        $name  Key under settings: lowercase letters, numbers and _.
	 * @param callable      $clean Gets the array that was sent, returns every key with a safe value.
	 *                             It must accept its own result and an empty array.
	 * @param callable|null $texts Gets the clean group, returns key => text for translations. A key
	 *                             that ends in "message" or "html" holds HTML, any other one line.
	 *                             It may leave out what is not shown now, when "enabled" is off or
	 *                             because of another choice: see originals().
	 */
	public static function add( $name, callable $clean, $texts = null ) {
		self::$parts[ $name ] = array( $clean, $texts );
	}

	/**
	 * The groups, cleaned.
	 *
	 * @param array $settings Settings from anywhere.
	 * @return array
	 */
	public static function clean( array $settings ): array {
		$out = array();
		foreach ( self::$parts as $name => $part ) {
			$out[ $name ] = (array) call_user_func( $part[0], isset( $settings[ $name ] ) && is_array( $settings[ $name ] ) ? $settings[ $name ] : array() );
		}
		return $out;
	}

	/**
	 * Translatable texts of the groups.
	 *
	 * @param array $settings Clean settings.
	 * @return array "settings.{name}.{key}" => text.
	 */
	public static function texts( array $settings ): array {
		$out = array();
		foreach ( self::$parts as $name => $part ) {
			if ( ! $part[1] || empty( $settings[ $name ] ) ) {
				continue;
			}
			foreach ( (array) call_user_func( $part[1], (array) $settings[ $name ] ) as $key => $text ) {
				$out[ 'settings.' . $name . '.' . $key ] = (string) $text;
			}
		}
		return $out;
	}

	/**
	 * The texts that may have a translation, also those of a group that is switched off: its
	 * translations must be there when it is switched on again.
	 *
	 * @param array $settings Clean settings.
	 * @return array "settings.{name}.{key}" => text.
	 */
	public static function originals( array $settings ): array {
		$out = array();
		foreach ( self::$parts as $name => $part ) {
			if ( ! $part[1] || empty( $settings[ $name ] ) ) {
				continue;
			}
			$group = (array) $settings[ $name ];
			$on    = array_key_exists( 'enabled', $group ) ? array( 'enabled' => true ) + $group : $group;
			$out  += self::texts( array( $name => $on ) );
			// A text can also be left out because of another choice, which only the module knows.
			foreach ( $group as $key => $text ) {
				if ( is_string( $text ) && '' !== $text ) {
					$out += array( 'settings.' . $name . '.' . $key => $text );
				}
			}
		}
		return $out;
	}

	/**
	 * The settings with translated texts in place.
	 *
	 * @param array $settings Clean settings.
	 * @param array $paths    Path => translated text.
	 * @return array
	 */
	public static function localize( array $settings, array $paths ): array {
		foreach ( array_keys( self::texts( $settings ) ) as $path ) {
			if ( isset( $paths[ $path ] ) ) {
				list( , $name, $key )      = explode( '.', $path, 3 );
				$settings[ $name ][ $key ] = $paths[ $path ];
			}
		}
		return $settings;
	}
}
