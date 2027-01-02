<?php
/**
 * Field types, for other plugins.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Api;

use Liberonda\Forms\Field_Guard;
use Liberonda\Forms\Fields as Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Public, semantically versioned. PHP code is trusted: no method looks at the current user.
 */
class Fields {

	/**
	 * Adds a field type. Call it on liberonda_forms_register_fields, or earlier. Does not check the
	 * current user.
	 *
	 * @param string|Field $class Class name or object of a class that extends Api\Field.
	 * @return true|\WP_Error liberonda_forms_field_class, liberonda_forms_field_type or liberonda_forms_registered.
	 */
	public static function register( $class ) {
		if ( is_string( $class ) && class_exists( $class ) && is_subclass_of( $class, Field::class ) ) {
			$reflection = new \ReflectionClass( $class );
			$class      = $reflection->isInstantiable() ? new $class() : null;
		}
		if ( ! $class instanceof Field ) {
			return new \WP_Error( 'liberonda_forms_field_class', __( 'A field type must be a class that extends Liberonda\Forms\Api\Field.', 'liberonda-forms' ), array( 'status' => 400 ) );
		}
		$type = $class->type();
		if ( ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $type ) ) {
			return new \WP_Error( 'liberonda_forms_field_type', __( 'The name of a field type has up to 40 lowercase letters, numbers, - and _.', 'liberonda-forms' ), array( 'status' => 400 ) );
		}
		// The registry loads on first use: asking it now could fire its action before others listen.
		if ( ! did_action( 'init' ) && ! did_action( 'liberonda_forms_register_fields' ) ) {
			add_action(
				'liberonda_forms_register_fields',
				static function () use ( $class ) {
					self::register( $class );
				}
			);
			return true;
		}
		if ( Registry::get( $type ) ) {
			// Refused there, and said to the author of the add-on.
			Registry::register( new Field_Guard( $class ) );
			/* translators: %s: name of a field type. */
			return new \WP_Error( 'liberonda_forms_registered', sprintf( __( 'A field type named "%s" is already registered.', 'liberonda-forms' ), $type ), array( 'status' => 409 ) );
		}
		Registry::register( new Field_Guard( $class ) );
		return true;
	}

	/**
	 * Every field type that is registered now. Does not check the current user.
	 *
	 * @return array[] By name, each as get() gives it.
	 */
	public static function types() {
		$out = array();
		foreach ( Registry::all() as $name => $type ) {
			$out[ $name ] = self::describe( $type );
		}
		return $out;
	}

	/**
	 * One field type. Does not check the current user.
	 *
	 * @param string $type Name.
	 * @return array|\WP_Error type, name, group, icon, is_input, is_group, has_options, parts,
	 *                         settings, defaults; liberonda_forms_not_found.
	 */
	public static function get( $type ) {
		$found = is_string( $type ) ? Registry::get( $type ) : null;
		return $found ? self::describe( $found ) : new \WP_Error( 'liberonda_forms_not_found', __( 'There is no field type with this name.', 'liberonda-forms' ), array( 'status' => 404 ) );
	}

	private static function describe( $type ) {
		return array(
			'type'        => $type->type(),
			'name'        => $type->name(),
			'group'       => $type->group(),
			'icon'        => $type->icon(),
			'is_input'    => $type->is_input(),
			'is_group'    => $type->is_group(),
			'has_options' => $type->has_options(),
			'parts'       => $type->parts(),
			'settings'    => array_values( $type->settings() ),
			'defaults'    => $type->defaults(),
		);
	}
}
