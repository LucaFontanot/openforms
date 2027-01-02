<?php
/**
 * The words of the server for the script of the page.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A type is asked with values that are wrong on purpose, so the page and the server say the same.
 */
trait Probes {

	/**
	 * Messages of a field.
	 *
	 * @param array  $field  Field.
	 * @param string $lang   Locale.
	 * @param array  $values Wrong values.
	 * @return array Error code => text.
	 */
	protected function said( array $field, $lang, array $values ): array {
		$messages = array();
		foreach ( $values as $value ) {
			$found = $this->validate(
				$value,
				$field,
				array(
					'lang'     => $lang,
					'required' => true,
					'options'  => null,
					'values'   => array(),
					'confirm'  => null,
				)
			);
			foreach ( $found as $code => $text ) {
				$code               = false === strpos( (string) $code, ':' ) ? $code : substr( strrchr( $code, ':' ), 1 );
				$messages[ $code ] = isset( $messages[ $code ] ) ? $messages[ $code ] : $text;
			}
		}
		return $messages;
	}

	/** Names of the errors whose text the owner may rewrite. */
	protected static function named( array $codes ): array {
		$names = array(
			'invalid' => __( 'Message when the answer is not in the right form', 'liberonda-forms' ),
			'min'     => __( 'Message when too small or too early', 'liberonda-forms' ),
			'max'     => __( 'Message when too large or too late', 'liberonda-forms' ),
			'step'    => __( 'Message when the number is between two steps', 'liberonda-forms' ),
			'kind'    => __( 'Message for a kind of file that is not accepted', 'liberonda-forms' ),
			'size'    => __( 'Message for a file that is too large', 'liberonda-forms' ),
			'few'     => __( 'Message when there are too few', 'liberonda-forms' ),
			'many'    => __( 'Message when there are too many', 'liberonda-forms' ),
		);
		return array_intersect_key( $names, array_flip( $codes ) );
	}
}
