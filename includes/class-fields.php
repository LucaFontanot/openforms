<?php
/**
 * Registry of field types.
 *
 * @package OpenForms
 */

namespace OpenForms;

use OpenForms\Fields\Field;

defined( 'ABSPATH' ) || exit;

/**
 * Field types.
 */
class Fields {

	/**
	 * Types by name, null until first used.
	 *
	 * @var Field[]|null
	 */
	private static $types = null;

	/**
	 * Adds the hooks. Add-ons have hooked in by the time of "init".
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'all' ), 5 );
	}

	/**
	 * Adds a type, or replaces the one with the same name.
	 *
	 * @param Field $field Type.
	 */
	public static function register( Field $field ) {
		self::load();
		self::$types[ $field->type() ] = $field;
	}

	/**
	 * One type.
	 *
	 * @param string $type Name.
	 * @return Field|null
	 */
	public static function get( $type ) {
		self::load();
		return isset( self::$types[ $type ] ) ? self::$types[ $type ] : null;
	}

	/**
	 * Every type.
	 *
	 * @return Field[] By name.
	 */
	public static function all() {
		self::load();
		return self::$types;
	}

	/**
	 * Registers the built-in types, one for each concrete class in includes/fields.
	 */
	private static function load() {
		if ( null !== self::$types ) {
			return;
		}
		self::$types = array();
		foreach ( (array) glob( __DIR__ . '/fields/class-*.php' ) as $file ) {
			$name  = str_replace( '-', '_', substr( basename( $file, '.php' ), 6 ) );
			$class = __NAMESPACE__ . '\\Fields\\' . implode( '_', array_map( 'ucfirst', explode( '_', $name ) ) );
			if ( class_exists( $class ) && is_subclass_of( $class, Field::class ) && ( new \ReflectionClass( $class ) )->isInstantiable() ) {
				$field                         = new $class();
				self::$types[ $field->type() ] = $field;
			}
		}

		/**
		 * Fires once, for add-ons to call Fields::register().
		 */
		do_action( 'openforms_register_fields' );
	}
}
