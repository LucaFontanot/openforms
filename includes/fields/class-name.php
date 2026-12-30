<?php
/**
 * A person's name.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * First and last name, with optional title and middle name.
 */
class Name extends Input {

	/** Type key. */
	public function type(): string {
		return 'name';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Name', 'openforms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'text';
	}

	/** Icon name. */
	public function icon(): string {
		return 'name';
	}

	/** Several controls. */
	public function is_group(): bool {
		return true;
	}

	/** Parts of the value. */
	public function parts(): array {
		return array(
			'prefix' => __( 'Title', 'openforms' ),
			'first'  => __( 'First name', 'openforms' ),
			'middle' => __( 'Middle name', 'openforms' ),
			'last'   => __( 'Last name', 'openforms' ),
		);
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'show_prefix', 'type' => 'toggle', 'label' => __( 'Ask for a title', 'openforms' ), 'default' => false ),
			array( 'key' => 'show_middle', 'type' => 'toggle', 'label' => __( 'Ask for a middle name', 'openforms' ), 'default' => false ),
			// Many people have one name only.
			array( 'key' => 'require_both', 'type' => 'toggle', 'label' => __( 'When required, ask for both first and last name', 'openforms' ), 'default' => false ),
		);
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array(
			'show_prefix' => false,
			'show_middle'  => false,
			'require_both' => false,
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field['show_prefix'] = ! empty( $field['show_prefix'] );
		$field['show_middle']  = ! empty( $field['show_middle'] );
		$field['require_both'] = ! empty( $field['require_both'] );

		return $field;
	}

	/**
	 * The four parts.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$value = array();
		foreach ( array_keys( $this->parts() ) as $part ) {
			$value[ $part ] = self::clean( is_array( $raw ) && isset( $raw[ $part ] ) ? $raw[ $part ] : '' );
		}

		return $value;
	}

	/**
	 * Empty when every part is.
	 *
	 * @param mixed $value Value.
	 */
	public function is_empty( $value ): bool {
		return ! is_array( $value ) || '' === implode( '', array_filter( $value, 'is_string' ) );
	}

	/**
	 * A required name is at least one of first and last, both when the owner says so.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	public function validate( $value, array $field, array $ctx ): array {
		$errors = array();

		if ( ! empty( $ctx['required'] ) && ! empty( $field['require_both'] ) ) {
			$labels = array(
				'first' => __( 'Write your first name.', 'openforms' ),
				'last'  => __( 'Write your last name.', 'openforms' ),
			);
			foreach ( $labels as $part => $message ) {
				if ( empty( $value[ $part ] ) ) {
					$errors[ $part . ':required' ] = $this->error( $field, 'required', $message );
				}
			}
		} elseif ( ! empty( $ctx['required'] ) && empty( $value['first'] ) && empty( $value['last'] ) ) {
			$errors['required'] = $this->error( $field, 'required', __( 'Write your name.', 'openforms' ) );
		}
		foreach ( (array) $value as $part => $text ) {
			if ( self::length( $text ) > 100 ) {
				$errors[ $part . ':maxlength' ] = $this->error( $field, 'maxlength', __( 'Write at most 100 characters.', 'openforms' ) );
			}
		}

		return $errors;
	}

	/**
	 * One input for each part that is asked.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$auto = array(
			'prefix' => 'honorific-prefix',
			'first'  => 'given-name',
			'middle' => 'additional-name',
			'last'   => 'family-name',
		);
		$html = '<span class="opf-parts">';

		foreach ( $this->parts() as $part => $label ) {
			if ( ( 'prefix' === $part && empty( $field['show_prefix'] ) ) || ( 'middle' === $part && empty( $field['show_middle'] ) ) ) {
				continue;
			}
			$own             = $ctx;
			$own['required'] = ! empty( $ctx['required'] ) && ! empty( $field['require_both'] ) && ( 'first' === $part || 'last' === $part );
			$text            = is_array( $value ) && isset( $value[ $part ] ) ? $value[ $part ] : '';

			$html .= '<span class="opf-part opf-part-' . $part . '" data-opf-part="' . $part . '">'
				. '<label for="' . esc_attr( $ctx['id'] . '-' . $part ) . '">' . esc_html( $label ) . '</label>'
				. $this->input( 'text', array_merge( $field, array( 'placeholder' => '' ) ), $text, $own, array( 'autocomplete' => $auto[ $part ], 'maxlength' => 100 ), $part )
				. '</span>';
		}

		return $html . '</span>';
	}

	/**
	 * The parts in reading order.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return is_array( $value ) ? implode( ' ', array_filter( $value, 'strlen' ) ) : '';
	}
}
