<?php
/**
 * A picture.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A picture of the media library, with a caption and a link if wanted.
 */
class Image extends Display {

	/** Type key. */
	public function type(): string {
		return 'image';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Picture', 'liberonda-forms' );
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'image', 'type' => 'image', 'label' => __( 'Picture', 'liberonda-forms' ), 'default' => 0, 'group' => 'content' ),
			array( 'key' => 'alt', 'type' => 'text', 'label' => __( 'What the picture shows', 'liberonda-forms' ), 'help' => __( 'Read aloud to those who cannot see it. Leave it empty for a decoration.', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'content' ),
			array( 'key' => 'caption', 'type' => 'text', 'label' => __( 'Caption', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'content' ),
			array( 'key' => 'link_url', 'type' => 'text', 'label' => __( 'Address to open with a click', 'liberonda-forms' ), 'default' => '', 'group' => 'content' ),
			array( 'key' => 'image_width', 'type' => 'number', 'label' => __( 'Width in percent', 'liberonda-forms' ), 'default' => 100, 'min' => 5, 'max' => 100, 'group' => 'look' ),
			array( 'key' => 'rounded', 'type' => 'toggle', 'label' => __( 'Round corners, as the boxes', 'liberonda-forms' ), 'default' => false, 'group' => 'look' ),
			self::side(),
		);
	}

	/**
	 * Cleans the type settings.
	 *
	 * @param array $field Field.
	 */
	public function sanitize_config( array $field ): array {
		$field                = self::ids( parent::sanitize_config( $field ), array( 'image' ) );
		$field['link_url']    = self::address( $field['link_url'] );
		$field['image_width'] = is_int( $field['image_width'] ) ? max( 5, min( 100, $field['image_width'] ) ) : $field['image_width'];

		return $field;
	}

	/**
	 * The picture.
	 *
	 * @param array $field Field.
	 * @param mixed $value Unused.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		$html = self::picture( $field['image'], 'large', array( 'alt' => $field['alt'], 'class' => 'lbf-picture-image' . ( $field['rounded'] ? ' lbf-round' : '' ) ) );
		if ( '' === $html ) {
			return '';
		}
		if ( '' !== $field['link_url'] ) {
			// A new tab: leaving the page would lose what was typed.
			$html = '<a href="' . esc_url( $field['link_url'] ) . '" target="_blank" rel="noopener">' . $html . '</a>';
		}

		return '<figure class="lbf-picture lbf-at-' . esc_attr( $field['text_align'] ) . '" style="--lbf-picture:' . (int) $this->number_setting( $field, 'image_width', 100 ) . '%">' . $html
			. ( '' === $field['caption'] ? '' : '<figcaption>' . esc_html( $field['caption'] ) . '</figcaption>' ) . '</figure>';
	}
}
