<?php
/**
 * Web address.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * An http or https address.
 */
class Url extends Input {

	use Affixed;

	/** Type key. */
	public function type(): string {
		return 'url';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Website', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'text';
	}

	/** Icon name. */
	public function icon(): string {
		return 'url';
	}

	/** Extra settings. */
	public function settings(): array {
		return array_merge( array( self::unique_setting() ), self::affix_settings() );
	}

	/** Errors the owner may rewrite. */
	public function error_codes(): array {
		return parent::error_codes() + self::unique_error();
	}

	/**
	 * Adds https:// to an address written without it.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		$text = self::clean( $raw );

		if ( preg_match( '#^[^\s/:?\#]+\.[^\s/:?\#.]{2,}(:\d+)?([/?\#]\S*)?$#u', $text ) ) {
			$text = 'https://' . $text;
		}

		return $text;
	}

	/**
	 * A web address with a host.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	protected function check( $value, array $field, array $ctx ): array {
		if ( strlen( $value ) <= 2000 && preg_match( '#^https?://([^\s/?\#@]+@)?[^\s/?\#@:.]+(\.[^\s/?\#@:.]+)+\.?(:\d+)?([/?\#][^\s<>"]*)?$#iu', $value ) ) {
			return array();
		}

		return array( 'invalid' => $this->error( $field, 'invalid', __( 'Write a web address, for example https://example.com.', 'liberonda-forms' ) ) );
	}

	/**
	 * The input.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return self::affixed(
			$field,
			$ctx,
			function ( array $ctx ) use ( $field, $value ) {
				return $this->input( 'url', $field, $value, $ctx, array( 'autocomplete' => 'url', 'inputmode' => 'url', 'maxlength' => 2000 ) );
			}
		);
	}
}
