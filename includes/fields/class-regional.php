<?php
/**
 * Base of state and postcode: rules of one country.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Countries;

defined( 'ABSPATH' ) || exit;

/**
 * The country is fixed, or taken from another field.
 */
abstract class Regional extends Place {

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'country', 'type' => 'select', 'label' => __( 'Country', 'liberonda-forms' ), 'choices' => array( '' => __( 'None', 'liberonda-forms' ) ) + Countries::all( get_locale() ), 'default' => '' ),
			array( 'key' => 'country_field', 'type' => 'text', 'label' => __( 'Or take the country from this field', 'liberonda-forms' ), 'help' => __( 'Key of a country or address field.', 'liberonda-forms' ), 'default' => '' ),
		);
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array(
			'country'       => '',
			'country_field' => '',
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$country                = isset( $field['country'] ) ? $field['country'] : '';
		$field['country']       = Countries::exists( $country ) ? $country : '';
		$key                    = self::clean( isset( $field['country_field'] ) ? $field['country_field'] : '' );
		$field['country_field'] = preg_match( '/^[a-z][a-z0-9_]{0,39}$/', $key ) ? $key : '';

		return $field;
	}

	/**
	 * The country whose rules apply now, empty when not known.
	 *
	 * @param array $field Field.
	 * @param array $ctx   Context of validate().
	 */
	protected static function applies( array $field, array $ctx ): string {
		$country = self::country_of( isset( $field['country_field'] ) ? $field['country_field'] : '', $ctx );

		return '' !== $country ? $country : ( isset( $field['country'] ) ? (string) $field['country'] : '' );
	}
}
