<?php
/**
 * A colour.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Written as #RRGGBB, picked with the picker of the browser, or one of those the owner offers.
 */
class Color extends Input {

	use Probes;

	/** Type key. */
	public function type(): string {
		return 'color';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Colour', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'choice';
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'swatches', 'type' => 'textarea', 'label' => __( 'Ready colours', 'liberonda-forms' ), 'help' => __( 'One on each line, with a name if you like: #1d4ed8 Ocean blue', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'content' ),
			array( 'key' => 'only_swatches', 'type' => 'toggle', 'label' => __( 'Only the ready colours can be chosen', 'liberonda-forms' ), 'default' => false, 'group' => 'content' ),
		);
	}

	/** Colour => name. */
	private static function swatches( array $field ): array {
		$out = array();
		foreach ( explode( "\n", (string) $field['swatches'] ) as $line ) {
			if ( preg_match( '/^\s*(#[0-9a-f]{6}|#[0-9a-f]{3})\b\s*(.*)$/iu', $line, $m ) ) {
				$out[ self::hex( $m[1] ) ] = trim( $m[2] );
			}
		}
		return array_slice( $out, 0, 60, true );
	}

	/** Six small letters or figures after the hash. */
	private static function hex( $text ): string {
		$text = strtolower( $text );
		if ( preg_match( '/^#?([0-9a-f])([0-9a-f])([0-9a-f])$/D', $text, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		return preg_match( '/^#?([0-9a-f]{6})$/D', $text, $m ) ? '#' . $m[1] : $text;
	}

	/**
	 * Settings that leave nothing to choose.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		/* translators: %s: field label. */
		return parent::problems( $field ) + ( $field['only_swatches'] && ! self::swatches( $field ) ? array( 'swatches' => sprintf( __( 'The field "%s" offers only ready colours, but there are none.', 'liberonda-forms' ), Fields::called( $field ) ) ) : array() );
	}

	/**
	 * In one way of writing.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return self::hex( substr( self::clean( $raw ), 0, 50 ) );
	}

	/**
	 * A colour, and an offered one where only those count.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		if ( ! is_string( $value ) || ! preg_match( '/^#[0-9a-f]{6}$/D', $value ) || ( $field['only_swatches'] && ! isset( self::swatches( $field )[ $value ] ) ) ) {
			return array( 'invalid' => $this->error( $field, 'invalid', $field['only_swatches'] ? __( 'Choose one of the colours.', 'liberonda-forms' ) : __( 'Write a colour like #1d4ed8.', 'liberonda-forms' ) ) );
		}
		return array();
	}

	/** What to say when there is none. */
	protected function missing(): string {
		return __( 'Choose a colour.', 'liberonda-forms' );
	}

	/** Errors with a text of the owner's. */
	public function error_codes(): array {
		return self::named( array( 'invalid' ) );
	}

	/**
	 * Words for the script.
	 *
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function client( array $field, string $lang ): array {
		return array( 'messages' => $this->said( $field, $lang, array( '!x' ) ) );
	}

	/**
	 * The control.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$value    = is_scalar( $value ) ? self::hex( (string) $value ) : '';
		$swatches = self::swatches( $field );
		$dots     = '';
		$i        = 0;
		$only     = $field['only_swatches'] && $swatches;
		foreach ( $swatches as $hex => $name ) {
			$name = '' === $name ? $hex : $name;
			$dot  = '<span class="lbf-swatch-dot" style="background:' . esc_attr( $hex ) . '"></span>';
			if ( $only ) {
				$own       = $ctx;
				$own['id'] = $i ? $ctx['id'] . '-' . $i : $ctx['id'];
				$dots     .= '<label class="lbf-swatch" title="' . esc_attr( $name ) . '"><input type="radio" ' . trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $own, array( 'aria-label' => $name ) ) )
					. ' value="' . esc_attr( $hex ) . '"' . ( $hex === $value ? ' checked' : '' ) . '>' . $dot . '</label>';
			} else {
				$dots .= '<button type="button" class="lbf-swatch" data-lbf-color="' . esc_attr( $hex ) . '" aria-label="' . esc_attr( $name ) . '" title="' . esc_attr( $name ) . '" hidden>' . $dot . '</button>';
			}
			++$i;
		}
		$dots = '' === $dots ? '' : '<span class="lbf-swatches"' . ( $only ? ' role="radiogroup" aria-label="' . esc_attr( '' !== $field['label'] ? $field['label'] : $this->name() ) . '"' : '' ) . '>' . $dots . '</span>';
		if ( $only ) {
			return $dots;
		}

		return '<span class="lbf-color" data-lbf-colors><span class="lbf-color-box"><input type="color" class="lbf-color-pick" tabindex="-1" aria-hidden="true" value="' . esc_attr( preg_match( '/^#[0-9a-f]{6}$/D', $value ) ? $value : '#ffffff' ) . '" hidden>'
			. $this->input( 'text', '' === $field['placeholder'] ? array( 'placeholder' => '#1d4ed8' ) + $field : $field, $value, $ctx, array( 'maxlength' => 7, 'autocomplete' => 'off', 'spellcheck' => 'false' ) ) . '</span>' . $dots . '</span>';
	}

	/**
	 * With the name the owner gave it.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		$value    = is_scalar( $value ) ? (string) $value : '';
		$swatches = self::swatches( $field );

		return empty( $swatches[ $value ] ) ? $value : $swatches[ $value ] . ' (' . $value . ')';
	}

	/**
	 * Its script.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return $field['only_swatches'] ? array() : array( 'color' );
	}
}
