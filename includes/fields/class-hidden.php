<?php
/**
 * A value the visitor does not see.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

use OpenForms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * From the default, the address of the page or its title; a parameter of the address is written by the script. The visitor can
 * change it, so it is cleaned and trusted like any other answer.
 */
class Hidden extends Input {

	/** Longest value. */
	const MAX = 500;

	/** Type key. */
	public function type(): string {
		return 'hidden';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Hidden value', 'openforms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'data';
	}

	/** Icon name. */
	public function icon(): string {
		return 'hidden';
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array(
				'key'     => 'source',
				'type'    => 'select',
				'label'   => __( 'Value taken from', 'openforms' ),
				'choices' => array(
					'default'    => __( 'The initial value', 'openforms' ),
					'param'      => __( 'A parameter of the address (needs JavaScript)', 'openforms' ),
					'page_title' => __( 'The title of the page', 'openforms' ),
					'page_url'   => __( 'The address of the page', 'openforms' ),
				),
				'default' => 'default',
			),
			array( 'key' => 'param', 'type' => 'text', 'label' => __( 'Name of the parameter', 'openforms' ), 'default' => '' ),
		);
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array(
			'source' => 'default',
			'param'  => '',
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$source          = isset( $field['source'] ) ? $field['source'] : '';
		$field['source'] = in_array( $source, array( 'default', 'param', 'page_title', 'page_url' ), true ) ? $source : 'default';
		$field['param']  = Schema::parameter( isset( $field['param'] ) ? $field['param'] : '' );
		// The script reads it in the browser: pages are cached, so PHP never does.
		$field['prefill'] = 'param' === $field['source'] && empty( $field['sensitive'] ) ? $field['param'] : '';

		return $field;
	}

	/**
	 * One line, not too long.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		// Kept as sent, "<" and "%20" included: whoever prints it escapes.
		$text = self::clean( $raw );

		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX, 'UTF-8' ) : substr( $text, 0, self::MAX );
	}

	/**
	 * The value the page starts with.
	 *
	 * @param array $field Field.
	 */
	private function initial( array $field ): string {
		$source = isset( $field['source'] ) ? $field['source'] : 'default';
		$value  = isset( $field['default'] ) && is_string( $field['default'] ) ? $field['default'] : '';

		if ( 'page_title' === $source ) {
			$value = wp_specialchars_decode( wp_strip_all_tags( get_the_title( get_queried_object_id() ) ), ENT_QUOTES );
		} elseif ( 'page_url' === $source ) {
			$id    = get_queried_object_id();
			$value = $id && is_singular() ? (string) get_permalink( $id ) : home_url( '/' );
		}

		return $this->parse( $value, $field );
	}

	/**
	 * A hidden input.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value sent before, if any.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$source = isset( $field['source'] ) ? $field['source'] : 'default';
		// The renderer passes the initial value as it is in the document; other sources replace it.
		if ( ! is_string( $value ) || '' === $value || ( 'page_' === substr( $source, 0, 5 ) && isset( $field['default'] ) && $value === $field['default'] ) ) {
			$value = $this->initial( $field );
		}

		return '<input type="hidden" name="' . esc_attr( $ctx['name'] ) . '" id="' . esc_attr( $ctx['id'] ) . '" form="' . esc_attr( $ctx['form'] )
			. '" value="' . self::val( $value ) . '">';
	}
}
