<?php
/**
 * A country.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

use OpenForms\Countries;

defined( 'ABSPATH' ) || exit;

/**
 * One country, stored as its two-letter code.
 */
class Country extends Place {

	/** Type key. */
	public function type(): string {
		return 'country';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Country', 'openforms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'country';
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'countries', 'type' => 'countries', 'label' => __( 'Allowed countries', 'openforms' ), 'help' => __( 'Leave empty to allow all.', 'openforms' ), 'default' => array() ),
		);
	}

	/** Type settings and their defaults. */
	public function defaults(): array {
		return array( 'countries' => array() );
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field['countries'] = self::codes( isset( $field['countries'] ) ? $field['countries'] : array() );

		return $field;
	}

	/**
	 * A country that is allowed.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		$allowed = self::codes( isset( $field['countries'] ) ? $field['countries'] : array() );

		if ( Countries::exists( $value ) && ( ! $allowed || in_array( $value, $allowed, true ) ) ) {
			return array();
		}

		return array( 'invalid' => $this->error( $field, 'invalid', $this->missing() ) );
	}

	/** What to say when nothing is chosen. */
	protected function missing(): string {
		return __( 'Choose a country from the list.', 'openforms' );
	}

	/**
	 * The select.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return $this->select_country( $field, is_string( $value ) ? $value : '', $ctx );
	}

	/**
	 * Name of the country.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return is_string( $value ) && '' !== $value ? Countries::name( $value, $lang ) : '';
	}
}
