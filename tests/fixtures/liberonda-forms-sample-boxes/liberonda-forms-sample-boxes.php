<?php
/**
 * Plugin Name: Liberonda Forms sample boxes
 * Description: Example for developers, and fixture of the browser tests: boxes added to a form with liberonda_forms_extra_html, checked with liberonda_forms_extra_errors and kept with liberonda_forms_entry_meta.
 *
 * @package Liberonda\Forms
 */

defined( 'ABSPATH' ) || exit;

/** Only forms whose title starts so get the boxes. */
function liberonda_forms_sample_boxes_wanted( $form_id ) {
	$form = Liberonda\Forms\Forms::published( $form_id );
	return $form && 0 === strpos( (string) $form['title'], 'E2E boxes' );
}

add_filter(
	'liberonda_forms_extra_html',
	static function ( $html, $form_id, array $context ) {
		if ( ! liberonda_forms_sample_boxes_wanted( $form_id ) ) {
			return $html;
		}
		// Ids carry the instance, so that two copies of a form stay apart.
		$id = esc_attr( $context['instance'] ) . '-x-';
		return $html
			. '<p><label><input type="checkbox" id="' . $id . 'terms" name="lbfx[terms]" value="yes" required> I accept the [sample] terms</label></p>'
			. '<p><label for="' . $id . 'code">Code (LBF)</label> <input type="text" id="' . $id . 'code" name="lbfx[code]"></p>'
			. '<p><label for="' . $id . 'size">Size</label> <select id="' . $id . 'size" name="lbfx[size]"><option value="s">Small</option><option value="l">Large</option></select></p>'
			. '<p><label for="' . $id . 'why">Why</label> <textarea id="' . $id . 'why" name="lbfx[why]"></textarea></p>'
			. '<input type="hidden" name="lbfx[seen]" value="v1">';
	},
	10,
	3
);

add_filter(
	'liberonda_forms_extra_errors',
	static function ( array $errors, $form_id, array $request, array $context ) {
		if ( ! liberonda_forms_sample_boxes_wanted( $form_id ) ) {
			return $errors;
		}
		$box = isset( $request['lbfx'] ) && is_array( $request['lbfx'] ) ? $request['lbfx'] : array();
		$id  = $context['instance'] . '-x-';
		if ( ! isset( $box['terms'] ) ) {
			$errors[ $id . 'terms' ] = 'Accept the terms.';
		}
		if ( ! isset( $box['code'] ) || 'LBF' !== $box['code'] ) {
			$errors[ $id . 'code' ] = 'The code is wrong.';
		}
		if ( isset( $box['why'] ) && 'bad' === $box['why'] ) {
			$errors[ $id . 'why' ] = 'Say why.';
		}
		return $errors;
	},
	10,
	4
);

add_filter(
	'liberonda_forms_entry_meta',
	static function ( array $meta, $form_id, array $request ) {
		if ( liberonda_forms_sample_boxes_wanted( $form_id ) && isset( $request['lbfx'] ) && is_array( $request['lbfx'] ) ) {
			$meta['sample-boxes'] = array_map( 'sanitize_textarea_field', array_filter( $request['lbfx'], 'is_string' ) );
		}
		return $meta;
	},
	10,
	3
);
