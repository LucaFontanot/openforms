<?php
/**
 * Shared base of privacy and terms.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * One checkbox whose text may link to documents, written [text](privacy).
 */
abstract class Consent extends Input {

	/** Group in the panel. */
	public function group(): string {
		return 'consent';
	}

	/**
	 * The text when the owner wrote none.
	 */
	abstract protected function sentence(): string;

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'privacy_url', 'type' => 'text', 'label' => __( 'Address of the privacy policy', 'liberonda-forms' ), 'help' => __( 'Empty uses the privacy page of WordPress.', 'liberonda-forms' ), 'default' => '' ),
			array( 'key' => 'terms_url', 'type' => 'text', 'label' => __( 'Address of the terms', 'liberonda-forms' ), 'default' => '' ),
		);
	}

	/** Type settings and their defaults. A consent is required unless switched off. */
	public function defaults(): array {
		return array(
			'required'    => true,
			'privacy_url' => '',
			'terms_url'   => '',
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		foreach ( array( 'privacy_url', 'terms_url' ) as $key ) {
			$field[ $key ] = esc_url_raw( self::clean( isset( $field[ $key ] ) ? $field[ $key ] : '' ), array( 'http', 'https' ) );
		}

		return $field;
	}

	/**
	 * Ticked or not: a box left empty is not sent at all.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return '1' === self::clean( $raw ) ? '1' : '0';
	}

	/**
	 * "0" means not accepted.
	 *
	 * @param mixed $value Value.
	 */
	public function is_empty( $value ): bool {
		return '1' !== $value;
	}

	/** What to say when the box is not ticked. */
	protected function missing(): string {
		return __( 'Tick this box to continue.', 'liberonda-forms' );
	}

	/**
	 * The text with its links, escaped.
	 *
	 * @param array $field Field.
	 */
	private function text( array $field ): string {
		$text  = ! empty( $field['label'] ) ? (string) $field['label'] : $this->sentence();
		$parts = (array) preg_split( '~\[([^\[\]]+)\]\((privacy|terms|https?://[^\s()]+)\)~', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		$html  = '';

		$count = count( $parts );
		for ( $i = 0; $i < $count; $i += 3 ) {
			$html .= esc_html( $parts[ $i ] );
			if ( $i + 2 >= $count ) {
				break;
			}

			$target = $parts[ $i + 2 ];
			if ( 'privacy' === $target ) {
				$target = ! empty( $field['privacy_url'] ) ? $field['privacy_url'] : get_privacy_policy_url();
			} elseif ( 'terms' === $target ) {
				$target = ! empty( $field['terms_url'] ) ? $field['terms_url'] : '';
			}

			// A new tab: leaving the page would lose what was typed.
			$html .= '' === $target ? esc_html( $parts[ $i + 1 ] )
				: '<a href="' . esc_url( $target ) . '" target="_blank" rel="noopener">' . esc_html( $parts[ $i + 1 ] ) . '</a>';
		}

		return $html;
	}

	/**
	 * The checkbox with its text, which is its label.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return '<label class="lbf-choice lbf-consent"><input type="checkbox" '
			. trim( $this->attrs( array_merge( $field, array( 'placeholder' => '' ) ), $ctx ) )
			. ' value="1"' . ( '1' === $value ? ' checked' : '' ) . '> <span>' . $this->text( $field )
			. ( empty( $ctx['required'] ) ? '' : ' <span class="lbf-required" aria-hidden="true">*</span>' ) . '</span></label>';
	}

	/**
	 * Yes or No.
	 *
	 * @param mixed  $value Value.
	 * @param array  $field Field.
	 * @param string $lang  Locale.
	 */
	public function format( $value, array $field, string $lang ): string {
		return '1' === $value ? __( 'Yes', 'liberonda-forms' ) : __( 'No', 'liberonda-forms' );
	}
}
