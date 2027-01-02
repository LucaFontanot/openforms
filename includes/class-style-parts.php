<?php
/**
 * The styles that only some forms need.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * form.css holds what every form has. The rest is one small file for each kind of control, from
 * src/public/parts, loaded by the forms that have such a control. A new field type that needs a
 * file is named in TYPES, or shares its name with the script it asks for.
 */
class Style_Parts {

	/** All of them, in the order in which a page loads them: a later one may refine an earlier one. */
	const ORDER = array( 'choices', 'combobox', 'calendar', 'boxes', 'phone', 'password', 'richtext', 'quantity', 'slider', 'rating', 'scale', 'switch', 'color', 'matrix', 'ranking', 'upload', 'signature', 'calc', 'display', 'after', 'steps', 'one', 'layer', 'repeater', 'payment', 'limits', 'drafts' );

	/** Of the form as a whole: no type of field asks for them. */
	const WHOLE = array( 'after', 'steps', 'one', 'layer', 'limits', 'drafts' );

	/** Those that draw no box of ours. */
	const OWN_LOOK = array( 'choices', 'after', 'steps', 'one', 'layer', 'limits', 'drafts' );

	/** Type of field => its file, when it has the same look whatever the owner chose. */
	const TYPES = array(
		'quantity'    => 'quantity',
		'product'     => 'quantity',
		'slider'      => 'slider',
		'range'       => 'slider',
		'rating'      => 'rating',
		'scale'       => 'scale',
		'toggle'      => 'switch',
		'color'       => 'color',
		'matrix'      => 'matrix',
		'ranking'     => 'ranking',
		'file'        => 'upload',
		'signature'   => 'signature',
		'calculation' => 'calc',
		'richtext'    => 'richtext',
		'heading'     => 'display',
		'paragraph'   => 'display',
		'alert'       => 'display',
		'image'       => 'display',
		'video'       => 'display',
		'map'         => 'display',
		'divider'     => 'display',
		'spacer'      => 'display',
		'button'      => 'display',
		'repeater'    => 'repeater',
		'payment'     => 'payment',
	);

	/**
	 * What a form needs.
	 *
	 * @param array $doc    Document.
	 * @param array $design Design of the form, with that of its preset.
	 * @return string[] Names, in order.
	 */
	public static function of( array $doc, array $design = array() ): array {
		$need = array();
		foreach ( Repeater\Rows::flat( $doc['fields'] ) as $field ) {
			$need += array_flip( self::of_field( $field, $design ) );
		}
		if ( self::has_after( $doc ) ) {
			$need['after'] = true;
		}
		if ( class_exists( Display::class ) ) {
			$need += array_flip( Display::styles( $doc ) );
		}
		foreach ( array( 'Restrictions', 'Drafts' ) as $module ) {
			if ( class_exists( __NAMESPACE__ . '\\' . $module ) ) {
				$need += array_flip( (array) call_user_func( array( __NAMESPACE__ . '\\' . $module, 'styles' ), $doc ) );
			}
		}
		// Everything drawn by us stands in the same kind of box.
		if ( array_diff_key( $need, array_flip( self::OWN_LOOK ) ) ) {
			$need['boxes'] = true;
		}
		return array_values( array_intersect( self::ORDER, array_keys( $need ) ) );
	}

	/** What one field needs. */
	private static function of_field( array $field, array $design ) {
		$type = Fields::get( $field['type'] );
		if ( ! $type ) {
			return array();
		}
		// A type of another plugin may be made from any of ours.
		if ( 0 !== strpos( get_class( $type ), __NAMESPACE__ . '\\Fields\\' ) ) {
			return array_diff( self::ORDER, self::WHOLE );
		}
		$need = array_intersect( self::ORDER, $type->scripts( $field ) );
		if ( isset( self::TYPES[ $field['type'] ] ) ) {
			$need[] = self::TYPES[ $field['type'] ];
		}
		// Two boxes side by side need nothing more; the script is the same.
		if ( 'phone' === $field['type'] && ! in_array( 'combobox', $need, true ) ) {
			$need = array();
		}
		if ( 'password' === $field['type'] && ( ! empty( $field['show_button'] ) || ! empty( $field['strength'] ) ) ) {
			$need[] = 'password';
		}
		if ( ! empty( $field['with_time'] ) ) {
			$need[] = 'calendar';
		}
		if ( 'currency' === $field['type'] || ! empty( $field['stepper'] ) || self::filled( $field, array( 'before_text', 'after_text' ) ) ) {
			$need[] = 'boxes';
		}
		if ( self::has_choices( $field, $design ) ) {
			$need[] = 'choices';
		}
		return $need;
	}

	private static function filled( array $field, array $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $field[ $key ] ) && '' !== (string) $field[ $key ] ) {
				return true;
			}
		}
		return false;
	}

	/** Whether the choices of a field are more than a plain list. */
	private static function has_choices( array $field, array $design ) {
		if ( 'time' === $field['type'] ) {
			return ! empty( $field['time_look'] );
		}
		if ( ( isset( $field['display'] ) && 'list' !== $field['display'] ) || ! empty( $field['select_all'] )
			|| ( isset( $field['layout'] ) && in_array( (string) $field['layout'], array( '4', '5', '6' ), true ) ) ) {
			return true;
		}
		$looks = array_merge( $design, isset( $field['style'] ) ? (array) $field['style'] : array() );
		if ( isset( $looks['choice_variant'] ) && 'plain' !== $looks['choice_variant'] && in_array( $field['type'], array( 'radio', 'checkboxes', 'multiselect', 'yesno', 'time' ), true ) ) {
			return true;
		}
		foreach ( ! empty( $field['options'] ) ? (array) $field['options'] : array() as $option ) {
			if ( is_array( $option ) && ( ! empty( $option['icon'] ) || ! empty( $option['image'] ) || ! empty( $option['description'] ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Whether visitors may see more than a sentence after sending. */
	private static function has_after( array $doc ) {
		foreach ( array( 'download', 'pdf', 'calendar' ) as $part ) {
			if ( ! empty( $doc['settings'][ $part ]['enabled'] ) ) {
				return true;
			}
		}
		foreach ( isset( $doc['confirmations'] ) ? $doc['confirmations'] : array() as $item ) {
			foreach ( array( 'summary', 'buttons', 'keep', 'still', 'confetti', 'delay' ) as $key ) {
				if ( ! empty( $item[ $key ] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/** Register the files. */
	public static function register() {
		foreach ( self::ORDER as $name ) {
			$url = Assets::url( $name, 'css' );
			if ( $url ) {
				wp_register_style( self::handle( $name ), $url, array( 'liberonda_forms' ), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the address carries it.
			}
		}
	}

	/** The handle of a file. "design" is the sheet of the designs, always the last. */
	private static function handle( $name ) {
		return 'design' === $name ? 'liberonda_forms_design' : 'liberonda_forms_part_' . $name;
	}

	/**
	 * Queues files, keeping the order also when a second form on the page needs others.
	 *
	 * @param string[] $names Names, "design" too.
	 */
	public static function enqueue( array $names ) {
		if ( ! Settings::get( 'css' ) ) {
			return;
		}
		Assets::style();
		$styles = wp_styles();
		$late   = false;
		foreach ( array_merge( self::ORDER, array( 'design' ) ) as $name ) {
			$handle = self::handle( $name );
			if ( in_array( $name, $names, true ) || wp_style_is( $handle, 'enqueued' ) ) {
				// What refines a file that comes after the head is printed once more, after it.
				if ( $late ) {
					$styles->done = array_values( array_diff( $styles->done, array( $handle ) ) );
				}
				$late = $late || ( did_action( 'wp_head' ) && ! doing_action( 'wp_head' ) && ! in_array( $handle, $styles->done, true ) );
				wp_dequeue_style( $handle );
				wp_enqueue_style( $handle );
			}
		}
	}

	/**
	 * Links for what the head of the page does not hold, to stand before a form: a browser waits for
	 * them before it draws what follows. The files are queued as well, for a page that throws this
	 * copy of the form away.
	 *
	 * @param string[] $names  Names, "design" too.
	 * @param bool     $always Also what the head holds: nothing prints the queue here.
	 * @return string
	 */
	public static function links( array $names, $always = false ): string {
		if ( ! Settings::get( 'css' ) || ( ! $always && ( ! did_action( 'wp_head' ) || doing_action( 'wp_head' ) ) ) ) {
			return '';
		}
		$html = '';
		$done = $always ? array() : wp_styles()->done;
		foreach ( array_merge( $always ? array() : array( 'form' ), $names ) as $name ) {
			$handle = 'form' === $name ? 'liberonda_forms' : self::handle( $name );
			if ( ! in_array( $handle, $done, true ) ) {
				$url   = Assets::url( $name, 'css' );
				$html .= '' === $url ? '' : '<link rel="stylesheet" href="' . esc_url( $url ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- See above.
			}
		}
		return $html;
	}

	/**
	 * Addresses of all the styles, for a place where any form may appear.
	 *
	 * @return string[]
	 */
	public static function urls(): array {
		$urls = array();
		foreach ( array_merge( array( 'form' ), self::ORDER, array( 'design' ) ) as $name ) {
			$urls[] = Assets::url( $name, 'css' );
		}
		return array_values( array_filter( $urls ) );
	}
}
