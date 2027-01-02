<?php
/**
 * Amounts of money.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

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
		return __( 'Amount of money', 'liberonda-forms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'currency';
	}

	/** Extra settings. */
	public function settings(): array {
		$settings               = parent::settings();
		$settings[2]['default'] = 2;

		return array_merge(
			$settings,
			array(
				array( 'key' => 'currency', 'type' => 'text', 'label' => __( 'Currency', 'liberonda-forms' ), 'help' => __( 'Three-letter code, such as EUR or USD.', 'liberonda-forms' ), 'default' => 'EUR', 'group' => 'format' ),
				array(
					'key'     => 'currency_look',
					'type'    => 'select',
					'label'   => __( 'Show the currency as', 'liberonda-forms' ),
					'choices' => array(
						'symbol' => __( 'Its sign (€)', 'liberonda-forms' ),
						'code'   => __( 'Its code (EUR)', 'liberonda-forms' ),
					),
					'default' => 'symbol',
					'group'   => 'look',
				),
				array(
					'key'     => 'currency_side',
					'type'    => 'select',
					'label'   => __( 'Position of the currency', 'liberonda-forms' ),
					'choices' => array(
						'before' => __( 'Before the amount', 'liberonda-forms' ),
						'after'  => __( 'After the amount', 'liberonda-forms' ),
					),
					'default' => 'before',
					'group'   => 'look',
				),
			)
		);
	}

	/** An amount is not below zero unless the owner says so. */
	public function defaults(): array {
		return array_merge( parent::defaults(), array( 'min' => '0' ) );
	}

	/**
	 * Forms of the first version show the code.
	 *
	 * @param array $field Field as given.
	 * @param bool  $old   Saved by the first version.
	 */
	public function inherited( array $field, bool $old ): array {
		return $old ? array( 'currency_look' => 'code' ) : array();
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field             = parent::sanitize_config( $field );
		$code              = strtoupper( $field['currency'] );
		$field['currency'] = preg_match( '/^[A-Z]{3}$/', $code ) ? $code : 'EUR';

		return $field;
	}

	/** The sign of a currency, or its code when it has none of its own. */
	public static function sign( $code ): string {
		$signs = array(
			'AUD' => 'A$',
			'BRL' => 'R$',
			'CAD' => 'CA$',
			'CNY' => 'CN¥',
			'EUR' => '€',
			'GBP' => '£',
			'HKD' => 'HK$',
			'ILS' => '₪',
			'INR' => '₹',
			'JPY' => '¥',
			'KRW' => '₩',
			'MXN' => 'MX$',
			'NGN' => '₦',
			'NZD' => 'NZ$',
			'PHP' => '₱',
			'PLN' => 'zł',
			'CZK' => 'Kč',
			'THB' => '฿',
			'TRY' => '₺',
			'UAH' => '₴',
			'USD' => '$',
			'VND' => '₫',
		);

		return isset( $signs[ $code ] ) ? $signs[ $code ] : (string) $code;
	}

	/**
	 * The currency stands on its side, next to the owner's text if there is one.
	 *
	 * @param array  $field Field.
	 * @param string $side  before or after.
	 */
	protected function side( array $field, $side ): string {
		$text = parent::side( $field, $side );
		if ( ( isset( $field['currency_side'] ) ? $field['currency_side'] : 'before' ) !== $side ) {
			return $text;
		}
		$code = isset( $field['currency'] ) ? $field['currency'] : 'EUR';
		$sign = isset( $field['currency_look'] ) && 'symbol' === $field['currency_look'] ? self::sign( $code ) : $code;

		return trim( 'before' === $side ? $text . ' ' . $sign : $sign . ' ' . $text );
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
