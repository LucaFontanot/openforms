<?php
/**
 * Fields made of several boxes.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * The names of the boxes: the owner's own words, and where they stand. Whatever the choice, a
 * screen reader finds a label for each box.
 */
trait Composed {

	/** Where the names of the boxes stand, and how the boxes follow each other. */
	protected function box_settings( $arrange = true ): array {
		$settings = array(
			array(
				'key'     => 'sub_labels',
				'type'    => 'select',
				'label'   => __( 'Names of the boxes', 'liberonda-forms' ),
				'help'    => __( 'Hidden names are still read aloud by screen readers.', 'liberonda-forms' ),
				'choices' => array(
					'above'       => __( 'Above the box', 'liberonda-forms' ),
					'below'       => __( 'Below the box', 'liberonda-forms' ),
					'placeholder' => __( 'Inside the box, until something is written', 'liberonda-forms' ),
					'hidden'      => __( 'Hidden', 'liberonda-forms' ),
				),
				'default' => 'above',
				'group'   => 'look',
			),
		);
		if ( $arrange ) {
			$settings[] = array(
				'key'     => 'part_layout',
				'type'    => 'select',
				'label'   => __( 'Arrange the boxes', 'liberonda-forms' ),
				'choices' => array(
					'row'   => __( 'Side by side where there is room', 'liberonda-forms' ),
					'stack' => __( 'One under the other', 'liberonda-forms' ),
				),
				'default' => 'row',
				'group'   => 'look',
			);
		}
		return $settings;
	}

	/**
	 * Classes of the element around the boxes.
	 *
	 * @param array  $field Field.
	 * @param string $more  Further classes.
	 */
	protected static function boxes_class( array $field, $more = '' ): string {
		$where = isset( $field['sub_labels'] ) ? $field['sub_labels'] : 'above';

		return 'lbf-parts' . ( '' === $more ? '' : ' ' . $more )
			. ( 'above' === $where ? '' : ' lbf-sub-' . $where )
			. ( isset( $field['part_layout'] ) && 'stack' === $field['part_layout'] ? ' lbf-parts-stack' : '' );
	}

	/**
	 * Name of a box: the owner's, or ours.
	 *
	 * @param array  $field Field.
	 * @param string $part  Box.
	 * @param string $name  Our name.
	 */
	protected static function box_name( array $field, $part, $name ): string {
		return isset( $field['part_labels'][ $part ] ) && '' !== $field['part_labels'][ $part ] ? (string) $field['part_labels'][ $part ] : (string) $name;
	}

	/**
	 * The grey text of a box: the owner's, or its name when the name stands inside.
	 *
	 * @param array  $field Field.
	 * @param string $part  Box.
	 * @param string $name  Our name.
	 */
	protected static function box_hint( array $field, $part, $name ): string {
		if ( isset( $field['part_placeholders'][ $part ] ) && '' !== $field['part_placeholders'][ $part ] ) {
			return (string) $field['part_placeholders'][ $part ];
		}

		return isset( $field['sub_labels'] ) && 'placeholder' === $field['sub_labels'] ? self::box_name( $field, $part, $name ) : '';
	}

	/**
	 * One box with its name.
	 *
	 * @param array  $field   Field.
	 * @param array  $ctx     Context of control(); its "required" is that of the box.
	 * @param string $part    Box.
	 * @param string $name    Our name.
	 * @param string $control Escaped HTML of the control, whose id is "{id}-{part}".
	 */
	protected static function box( array $field, array $ctx, $part, $name, $control ): string {
		$mark = empty( $ctx['part_marks'] ) ? '' : '<span class="lbf-required lbf-part-mark" aria-hidden="true"' . ( empty( $ctx['required'] ) ? ' hidden' : '' ) . '> *</span>';

		return '<span class="lbf-part lbf-part-' . esc_attr( $part ) . '" data-lbf-part="' . esc_attr( $part ) . '">'
			. self::box_label( $field, $ctx['id'] . '-' . $part, self::box_name( $field, $part, $name ), $mark ) . $control . self::box_error( $ctx, $part ) . '</span>';
	}

	/** What is wrong with a box, under it. The control points to it, see Field::attrs(). */
	private static function box_error( array $ctx, $part ): string {
		return empty( $ctx['part_errors'][ $part ] ) ? '' : '<span class="lbf-error" id="' . esc_attr( $ctx['id'] . '-' . $part ) . '-error">' . wp_kses_post( $ctx['part_errors'][ $part ] ) . '</span>';
	}

	/** The label element of a box: always there, seen or not. */
	private static function box_label( array $field, $id, $name, $mark = '' ): string {
		$unseen = isset( $field['sub_labels'] ) && in_array( $field['sub_labels'], array( 'placeholder', 'hidden' ), true );

		return '<label for="' . esc_attr( $id ) . '"' . ( $unseen ? ' class="lbf-sr"' : '' ) . '>' . esc_html( $name ) . $mark . '</label>';
	}

	/**
	 * The box where the same thing is typed again. It is not a part of the value.
	 *
	 * @param array    $field   Field.
	 * @param array    $ctx     Context of control().
	 * @param string   $name    Our name.
	 * @param callable $control Given the field and the context of the box, returns its HTML.
	 */
	protected static function again( array $field, array $ctx, $name, callable $control ): string {
		$ctx['name'] .= '[confirm]';
		$ctx['id']   .= '-confirm';
		$own          = array_merge( $field, array( 'placeholder' => self::box_hint( $field, 'confirm', $name ) ) );

		return '<span class="lbf-part lbf-part-confirm' . ( isset( $field['sub_labels'] ) && 'above' !== $field['sub_labels'] ? ' lbf-sub-' . esc_attr( $field['sub_labels'] ) : '' ) . '">'
			. self::box_label( $field, $ctx['id'], self::box_name( $field, 'confirm', $name ) ) . $control( $own, $ctx ) . '</span>';
	}
}
