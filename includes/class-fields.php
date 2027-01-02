<?php
/**
 * Registry of field types.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Fields\Field;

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
	 * Adds a type. A name that is taken is refused.
	 *
	 * @param Field $field Type.
	 */
	public static function register( Field $field ) {
		self::load();
		$type = $field->type();
		if ( isset( self::$types[ $type ] ) ) {
			/* translators: %s: name of a field type. */
			_doing_it_wrong( 'Liberonda\\Forms\\Fields::register', esc_html( sprintf( __( 'A field type named "%s" is already registered.', 'liberonda-forms' ), $type ) ), '1.0.0' );
			return;
		}
		self::$types[ $type ] = $field;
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
	 * A field as its owner knows it: the words of its label, else its kind and its key.
	 *
	 * @param array $field Field.
	 */
	public static function called( array $field ): string {
		// The label of a consent holds its links as [words](target).
		$label = (string) preg_replace( '/\[([^\[\]]*)\]\([^)]*\)/', '$1', isset( $field['label'] ) ? (string) $field['label'] : '' );
		$label = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $label ) ) );
		if ( '' !== $label ) {
			return strlen( $label ) > 80 ? rtrim( Letters::cut( $label, 80 ) ) . '…' : $label;
		}
		$type = self::get( isset( $field['type'] ) ? $field['type'] : '' );
		return $type ? $type->name() . ' (' . $field['key'] . ')' : (string) $field['key'];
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
		Hooks::action( 'liberonda_forms_register_fields' );
	}
}
