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
	 * Types that came after the first version. An add-on may already have used one of these names:
	 * the type of Liberonda Forms has it now, because other parts of the plugin count on its methods.
	 */
	const ADDED = array( 'alert', 'button', 'calculation', 'color', 'divider', 'file', 'heading', 'image', 'map', 'matrix', 'paragraph', 'payment', 'product', 'quantity', 'range', 'ranking', 'rating', 'repeater', 'scale', 'serial', 'signature', 'slider', 'spacer', 'toggle', 'video' );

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
	 * Adds a type, or replaces the one with the same name. Those in ADDED are replaced only by a
	 * class that extends theirs.
	 *
	 * @param Field $field Type.
	 */
	public static function register( Field $field ) {
		self::load();
		$type = $field->type();
		if ( self::taken( $type ) && ! is_a( $field, get_class( self::$types[ $type ] ) ) ) {
			self::warn( $type );
			return;
		}
		self::$types[ $type ] = $field;
	}

	/** Whether a name belongs to a type of Liberonda Forms that add-ons may have used before. */
	public static function taken( $type ): bool {
		self::load();
		return in_array( $type, self::ADDED, true ) && isset( self::$types[ $type ] );
	}

	/** Tells the author of an add-on, where notices for developers are on. */
	public static function warn( $type ) {
		/* translators: %s: name of a field type. */
		_doing_it_wrong( 'Liberonda\\Forms\\Fields::register', esc_html( sprintf( __( 'Liberonda Forms has a field type named "%s" of its own. Begin the name of yours with that of your plugin.', 'liberonda-forms' ), $type ) ), '0.2.0' );
	}

	/**
	 * Settings that a field with a name in ADDED has from the add-on that used the name before.
	 * They are kept apart, so that no save loses them.
	 *
	 * @param array $field Field as it was stored or sent.
	 * @param array $extra Those of its settings that the type of Liberonda Forms does not know.
	 * @return array Empty when there are none.
	 */
	public static function left_over( array $field, array $extra ): array {
		if ( ! self::taken( $field['type'] ) ) {
			return array();
		}
		if ( isset( $field['left_over'] ) && is_array( $field['left_over'] ) ) {
			return $field['left_over'];
		}
		unset( $extra['left_over'] );
		if ( ! $extra ) {
			return array();
		}
		// A field turned into another kind in the panel has the settings of both: nothing to keep.
		$known = array();
		foreach ( self::$types as $type ) {
			$known += $type instanceof Field_Guard ? array() : $type->defaults();
		}
		return array_diff_key( $extra, $known ) || ! array_intersect_key( $field, self::$types[ $field['type'] ]->defaults() ) ? $extra : array();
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
