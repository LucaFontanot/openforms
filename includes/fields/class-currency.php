<?php
/**
 * Amounts of money.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A number with a currency.
 */
class Currency extends Number {

	/** Type key. */
	public function type(): string {
		return 'currency';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Amount of money', 'openforms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'currency';
	}

	/** Extra settings. */
	public function settings(): array {
		$settings               = parent::settings();
		$settings[2]['default'] = 2;
		$settings[]             = array( 'key' => 'currency', 'type' => 'text', 'label' => __( 'Currency', 'openforms' ), 'help' => __( 'Three-letter code, such as EUR or USD.', 'openforms' ), 'default' => 'EUR' );

		return $settings;
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array(
			'min'      => '0',
			'max'      => '',
			'decimals' => 2,
			'currency' => 'EUR',
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field             = parent::sanitize_config( $field );
		$code              = strtoupper( self::clean( isset( $field['currency'] ) ? $field['currency'] : '' ) );
		$field['currency'] = preg_match( '/^[A-Z]{3}$/', $code ) ? $code : 'EUR';

		return $field;
	}

	/**
	 * The input after the currency code.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$id                 = $ctx['id'] . '-currency';
		$ctx['describedby'] = trim( ( isset( $ctx['describedby'] ) ? $ctx['describedby'] : '' ) . ' ' . $id );

		return '<span class="opf-affixed"><span class="opf-affix" id="' . esc_attr( $id ) . '">'
			. esc_html( isset( $field['currency'] ) ? $field['currency'] : 'EUR' ) . '</span>'
			. parent::control( $field, $value, $ctx ) . '</span>';
	}

	/**
	 * Amount and currency code.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		$amount = parent::format( $value, $field, $lang );

		return '' === $amount ? '' : $amount . ' ' . ( isset( $field['currency'] ) ? $field['currency'] : 'EUR' );
	}
}
