<?php
/**
 * A link that looks like a button.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Fields;
use Liberonda\Forms\Icons;

defined( 'ABSPATH' ) || exit;

/**
 * To a price list, a phone number, a page to read first.
 */
class Button extends Display {

	/** Type key. */
	public function type(): string {
		return 'button';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Link button', 'liberonda-forms' );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'link_url', 'type' => 'text', 'label' => __( 'Address', 'liberonda-forms' ), 'help' => __( 'A page, or mailto: and tel: for an e-mail or a call.', 'liberonda-forms' ), 'default' => '', 'group' => 'content' ),
			array( 'key' => 'new_tab', 'type' => 'toggle', 'label' => __( 'Open in a new tab', 'liberonda-forms' ), 'help' => __( 'In the same tab, what was typed in the form would be lost.', 'liberonda-forms' ), 'default' => true, 'group' => 'content' ),
			array(
				'key'     => 'button_look',
				'type'    => 'select',
				'label'   => __( 'Look', 'liberonda-forms' ),
				'choices' => array(
					'fill'    => __( 'Filled', 'liberonda-forms' ),
					'outline' => __( 'Outline', 'liberonda-forms' ),
					'link'    => __( 'As a link', 'liberonda-forms' ),
				),
				'default' => 'outline',
				'group'   => 'look',
			),
			self::side(),
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field             = parent::sanitize_config( $field );
		$field['link_url'] = self::address( $field['link_url'], array( 'http', 'https', 'mailto', 'tel' ) );

		return $field;
	}

	/**
	 * A button that goes nowhere is said in the panel.
	 *
	 * @param array $field Clean field.
	 */
	public function problems( array $field ): array {
		/* translators: %s: field label. */
		return parent::problems( $field ) + ( '' === $field['link_url'] ? array( 'link_url' => sprintf( __( 'The link button "%s" has no address.', 'liberonda-forms' ), Fields::called( $field ) ) ) : array() );
	}

	/**
	 * The link.
	 *
	 * @param array $field Field.
	 * @param mixed $value Unused.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		if ( '' === $field['link_url'] ) {
			return '';
		}
		$text  = '' !== $field['label'] ? $field['label'] : $field['link_url'];
		$class = 'lbf-link-button lbf-link-' . $field['button_look'] . ( 'fill' === $field['button_look'] ? ' wp-element-button wp-block-button__link' : '' );
		$tab   = $field['new_tab'] && preg_match( '/^https?:/', $field['link_url'] ) ? ' target="_blank" rel="noopener"' : '';

		return '<div class="lbf-at-' . esc_attr( $field['text_align'] ) . '"><a class="' . esc_attr( $class ) . '" href="' . esc_url( $field['link_url'], array( 'http', 'https', 'mailto', 'tel' ) ) . '"' . $tab . '>'
			. Icons::svg( isset( $field['icon'] ) ? $field['icon'] : '' ) . '<span>' . esc_html( $text ) . '</span></a></div>';
	}
}
