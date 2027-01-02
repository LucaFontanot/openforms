<?php
/**
 * How choices look: a list, buttons, pills or cards, with icons, pictures and descriptions.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Icons;

defined( 'ABSPATH' ) || exit;

/**
 * Whatever the look, a choice is a label around a real radio button or checkbox.
 */
trait Choice_Looks {

	/**
	 * Settings of the look.
	 *
	 * @param bool $images Whether the choices can have pictures.
	 */
	protected function look_settings( $images = true ): array {
		$looks = array(
			'list'    => __( 'List', 'liberonda-forms' ),
			'buttons' => __( 'Buttons', 'liberonda-forms' ),
			'pills'   => __( 'Pills', 'liberonda-forms' ),
			'cards'   => __( 'Cards', 'liberonda-forms' ),
		);
		if ( $images ) {
			$looks['images'] = __( 'Cards with a picture', 'liberonda-forms' );
		}
		$settings = array(
			array( 'key' => 'display', 'type' => 'select', 'label' => __( 'Show the choices as', 'liberonda-forms' ), 'choices' => $looks, 'default' => 'list', 'group' => 'look' ),
			array(
				'key'     => 'layout',
				'type'    => 'select',
				'label'   => __( 'Arrange the choices', 'liberonda-forms' ),
				'help'    => __( 'On a narrow screen there are as many columns as fit.', 'liberonda-forms' ),
				'choices' => array(
					'1'   => __( 'One column', 'liberonda-forms' ),
					'2'   => __( 'Two columns', 'liberonda-forms' ),
					'3'   => __( 'Three columns', 'liberonda-forms' ),
					'4'   => __( 'Four columns', 'liberonda-forms' ),
					'5'   => __( 'Five columns', 'liberonda-forms' ),
					'6'   => __( 'Six columns', 'liberonda-forms' ),
					'row' => __( 'In a row', 'liberonda-forms' ),
				),
				'default' => '1',
				'group'   => 'look',
			),
			array(
				'key'     => 'check_mark',
				'type'    => 'select',
				'label'   => __( 'Mark of a choice', 'liberonda-forms' ),
				'choices' => array(
					'start'  => __( 'Before the text', 'liberonda-forms' ),
					'end'    => __( 'After the text', 'liberonda-forms' ),
					'corner' => __( 'In the corner', 'liberonda-forms' ),
					'none'   => __( 'Only the colour of the box', 'liberonda-forms' ),
				),
				'default' => 'start',
				'group'   => 'look',
				'show_if' => array( 'display' => array( 'cards', 'images' ) ),
			),
		);
		if ( $images ) {
			$settings[] = array(
				'key'     => 'image_ratio',
				'type'    => 'select',
				'label'   => __( 'Shape of the pictures', 'liberonda-forms' ),
				'choices' => array(
					'4-3'  => __( 'Landscape (4:3)', 'liberonda-forms' ),
					'1-1'  => __( 'Square', 'liberonda-forms' ),
					'16-9' => __( 'Wide (16:9)', 'liberonda-forms' ),
					'3-4'  => __( 'Portrait (3:4)', 'liberonda-forms' ),
					'auto' => __( 'As the picture is', 'liberonda-forms' ),
				),
				'default' => '4-3',
				'group'   => 'look',
				'show_if' => array( 'display' => 'images' ),
			);
		}

		return $settings;
	}

	/**
	 * Classes of the element around the choices.
	 *
	 * @param array $field Field.
	 */
	protected static function list_class( array $field ): string {
		$columns = isset( $field['layout'] ) ? (string) $field['layout'] : '1';
		$display = isset( $field['display'] ) ? $field['display'] : 'list';
		$class   = 'lbf-choices' . ( in_array( $columns, array( '2', '3', '4', '5', '6', 'row' ), true ) ? ' lbf-cols-' . $columns : '' );
		if ( 'list' === $display ) {
			return $class;
		}
		$class .= ' lbf-as-' . $display;
		if ( 'cards' === $display || 'images' === $display ) {
			$class .= ' lbf-mark-' . ( isset( $field['check_mark'] ) ? $field['check_mark'] : 'start' );
		}

		return $class;
	}

	/**
	 * Shape of the pictures, as a variable.
	 *
	 * @param array $field Field.
	 */
	protected static function list_style( array $field ): string {
		if ( ! isset( $field['display'], $field['image_ratio'] ) || 'images' !== $field['display'] ) {
			return '';
		}

		return ' style="--lbf-image-ratio:' . esc_attr( str_replace( '-', '/', $field['image_ratio'] ) ) . '"';
	}

	/**
	 * One choice.
	 *
	 * @param array  $option value, label, icon, image, description.
	 * @param string $input  Escaped HTML of the radio button or checkbox.
	 * @param array  $field  Field.
	 */
	protected static function choice( array $option, $input, array $field ): string {
		$label  = isset( $option['label'] ) && '' !== $option['label'] ? $option['label'] : (string) $option['value'];
		$image  = self::option_image( $option, isset( $field['display'] ) && 'images' === $field['display'] ? 'medium_large' : 'thumbnail' );
		$icon   = self::option_icon( $option );
		$about  = isset( $option['description'] ) ? (string) $option['description'] : '';
		$simple = '' === $image && '' === $icon && '' === $about;
		if ( $simple ) {
			return '<label class="lbf-choice">' . $input . ' <span>' . esc_html( $label ) . '</span></label>';
		}

		return '<label class="lbf-choice lbf-choice-rich' . ( '' === $image ? '' : ' lbf-has-image' ) . '">' . $input . ' ' . $image . $icon
			. '<span class="lbf-choice-text"><span class="lbf-choice-label">' . esc_html( $label ) . '</span>'
			. ( '' === $about ? '' : ' <span class="lbf-choice-about">' . esc_html( $about ) . '</span>' ) . '</span></label>';
	}

	/**
	 * The picture of a choice. The label says what it is; its own text is read when it adds to it.
	 *
	 * @param array  $option Option.
	 * @param string $size   Size of the media library.
	 */
	private static function option_image( array $option, $size ): string {
		if ( empty( $option['image'] ) ) {
			return '';
		}
		$id    = (int) $option['image'];
		$alt   = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$label = isset( $option['label'] ) ? (string) $option['label'] : '';
		$html  = wp_get_attachment_image(
			$id,
			$size,
			false,
			array(
				'class'   => 'lbf-choice-img',
				'alt'     => 0 === strcasecmp( $alt, $label ) ? '' : $alt,
				'loading' => 'lazy',
				'sizes'   => 'thumbnail' === $size ? '64px' : '(max-width: 600px) 50vw, 320px',
			)
		);

		return '' === $html ? '' : '<span class="lbf-choice-image">' . $html . '</span>';
	}

	/**
	 * The icon of a choice.
	 *
	 * @param array $option Option.
	 */
	private static function option_icon( array $option ): string {
		$svg = ! empty( $option['icon'] ) && class_exists( Icons::class ) && method_exists( Icons::class, 'svg' ) ? (string) Icons::svg( $option['icon'] ) : '';

		return '' === $svg ? '' : '<span class="lbf-choice-icon" aria-hidden="true">' . $svg . '</span>';
	}

	/**
	 * Picture and description for the list that can be searched.
	 *
	 * @param array $option Option.
	 */
	protected static function option_data( array $option ): string {
		$html = empty( $option['description'] ) ? '' : ' data-about="' . esc_attr( $option['description'] ) . '"';
		$src  = empty( $option['image'] ) ? '' : (string) wp_get_attachment_image_url( (int) $option['image'], 'thumbnail' );

		return $html . ( '' === $src ? '' : ' data-image="' . esc_url( $src ) . '"' );
	}
}
