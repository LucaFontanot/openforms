<?php
/**
 * A number the form works out.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Formula_Parser;
use Liberonda\Forms\Money;
use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * A total on the page, or a value kept out of sight. What the browser sends for it is not read:
 * Calculations works it out again.
 */
class Calculation extends Input {

	/** Type key. */
	public function type(): string {
		return 'calculation';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Calculation', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'price';
	}

	/** Its value is worked out. */
	public function prefillable(): bool {
		return false;
	}

	/**
	 * Whether it is kept out of sight.
	 *
	 * @param array $field Field.
	 */
	public function silent( array $field ): bool {
		return ! empty( $field['hide'] );
	}

	/**
	 * Nobody typed it.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 */
	public function answered( $value, array $field ): bool {
		return false;
	}

	/** Extra settings. */
	public function settings(): array {
		$number = array( 'format' => 'number' );

		return array(
			array( 'key' => 'formula', 'type' => 'formula', 'label' => __( 'Formula', 'liberonda-forms' ), 'default' => '', 'group' => 'content' ),
			array( 'key' => 'hide', 'type' => 'toggle', 'label' => __( 'Do not show it to visitors', 'liberonda-forms' ), 'help' => __( 'It is worked out and kept with the entry. Conditions can use it. A careful visitor can still find it in the page.', 'liberonda-forms' ), 'default' => false, 'group' => 'content' ),
			array( 'key' => 'total', 'type' => 'toggle', 'label' => __( 'This is the total to pay', 'liberonda-forms' ), 'default' => false, 'group' => 'content' ),
			array(
				'key'     => 'format',
				'type'    => 'select',
				'label'   => __( 'Write it as', 'liberonda-forms' ),
				'choices' => array(
					'number'   => __( 'Number', 'liberonda-forms' ),
					'currency' => __( 'Amount of money', 'liberonda-forms' ),
				),
				'default' => 'number',
				'group'   => 'format',
			),
			array( 'key' => 'currency', 'type' => 'select', 'label' => __( 'Currency', 'liberonda-forms' ), 'choices' => Money::currencies(), 'default' => 'EUR', 'group' => 'format', 'show_if' => array( 'format' => 'currency' ) ),
			array( 'key' => 'decimals', 'type' => 'number', 'label' => __( 'Decimal places', 'liberonda-forms' ), 'default' => 2, 'min' => 0, 'max' => 6, 'group' => 'format' ),
			array( 'key' => 'prefix', 'type' => 'text', 'label' => __( 'Before the number', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'format', 'show_if' => $number ),
			array( 'key' => 'suffix', 'type' => 'text', 'label' => __( 'After the number', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'format', 'show_if' => $number ),
			array(
				'key'     => 'total_look',
				'type'    => 'select',
				'label'   => __( 'Look', 'liberonda-forms' ),
				'choices' => array(
					'plain' => __( 'Plain', 'liberonda-forms' ),
					'large' => __( 'Large number', 'liberonda-forms' ),
					'bar'   => __( 'Bar with the name on one side', 'liberonda-forms' ),
				),
				'default' => 'plain',
				'group'   => 'look',
				'show_if' => array( 'hide' => false ),
			),
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$formula           = isset( $field['formula'] ) ? $field['formula'] : '';
		$field             = parent::sanitize_config( $field );
		$field['formula']  = substr( Schema::text( $formula ), 0, Formula_Parser::LONGEST );
		$field['currency'] = Money::code( $field['currency'] );
		$field['decimals'] = is_int( $field['decimals'] ) ? min( 6, $field['decimals'] ) : $field['decimals'];

		return $field;
	}

	/**
	 * Nobody writes it by hand.
	 *
	 * @param mixed $value New value.
	 * @param mixed $old   Stored value.
	 */
	public function revised( $value, $old ) {
		return $old;
	}

	/**
	 * What is posted for it counts for nothing.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return '';
	}

	/**
	 * A result is never the visitor's mistake.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	public function validate( $value, array $field, array $ctx ): array {
		return array();
	}

	/** Around the number: "%s kg" or a currency sign. */
	public static function pattern( array $field, $lang ): string {
		return 'currency' === $field['format'] ? Money::pattern( $field['currency'], $lang ) : str_replace( '%s', '', $field['prefix'] ) . '%s' . str_replace( '%s', '', $field['suffix'] );
	}

	/**
	 * Where the script writes the result; until then a note that it comes after sending.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		if ( $this->silent( $field ) ) {
			return '';
		}

		return '<output class="lbf-total lbf-total-' . esc_attr( $field['total_look'] ) . ( 'bar' === $field['total_look'] ? ' lbf-box' : '' ) . '" id="' . esc_attr( $ctx['id'] ) . '" data-lbf-total aria-live="off">'
			. '<span class="lbf-total-later">' . esc_html__( 'Worked out when you send the form.', 'liberonda-forms' ) . '</span>'
			. '<span class="lbf-total-value" hidden>&ndash;</span><span class="lbf-sr" aria-live="polite" aria-atomic="true"></span></output>';
	}

	/**
	 * With the signs of the language.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		return preg_match( \Liberonda\Forms\Logic::DECIMAL, $value ) ? Money::put( self::pattern( $field, $lang ), $value, $lang ) : $value;
	}

	/**
	 * Its script.
	 *
	 * @param array $field Field.
	 */
	public function scripts( array $field ): array {
		return array( 'calc' );
	}
}
