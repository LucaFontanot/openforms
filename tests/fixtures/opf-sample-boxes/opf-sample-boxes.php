<?php
/**
 * Plugin Name: OpenForms sample boxes
 * Description: Example for developers, and fixture of the browser tests: boxes added to a form with openforms_extra_html, checked with openforms_extra_errors and kept with openforms_entry_meta.
 *
 * @package OpenForms
 */

defined( 'ABSPATH' ) || exit;

/** Only forms whose title starts so get the boxes. */
function opf_sample_boxes_wanted( $form_id ) {
	$form = OpenForms\Forms::published( $form_id );
	return $form && 0 === strpos( (string) $form['title'], 'E2E boxes' );
}

add_filter(
	'openforms_extra_html',
	static function ( $html, $form_id, array $context ) {
		if ( ! opf_sample_boxes_wanted( $form_id ) ) {
			return $html;
		}
		// Ids carry the instance, so that two copies of a form stay apart.
		$id = esc_attr( $context['instance'] ) . '-x-';
		return $html
			. '<p><label><input type="checkbox" id="' . $id . 'terms" name="opfx[terms]" value="yes" required> I accept the [sample] terms</label></p>'
			. '<p><label for="' . $id . 'code">Code (OPF)</label> <input type="text" id="' . $id . 'code" name="opfx[code]"></p>'
			. '<p><label for="' . $id . 'size">Size</label> <select id="' . $id . 'size" name="opfx[size]"><option value="s">Small</option><option value="l">Large</option></select></p>'
			. '<p><label for="' . $id . 'why">Why</label> <textarea id="' . $id . 'why" name="opfx[why]"></textarea></p>'
			. '<input type="hidden" name="opfx[seen]" value="v1">';
	},
	10,
	3
);

add_filter(
	'openforms_extra_errors',
	static function ( array $errors, $form_id, array $request, array $context ) {
		if ( ! opf_sample_boxes_wanted( $form_id ) ) {
			return $errors;
		}
		$box = isset( $request['opfx'] ) && is_array( $request['opfx'] ) ? $request['opfx'] : array();
		$id  = $context['instance'] . '-x-';
		if ( ! isset( $box['terms'] ) ) {
			$errors[ $id . 'terms' ] = 'Accept the terms.';
		}
		if ( ! isset( $box['code'] ) || 'OPF' !== $box['code'] ) {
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
	'openforms_entry_meta',
	static function ( array $meta, $form_id, array $request ) {
		if ( opf_sample_boxes_wanted( $form_id ) && isset( $request['opfx'] ) && is_array( $request['opfx'] ) ) {
			$meta['sample-boxes'] = array_map( 'sanitize_textarea_field', array_filter( $request['opfx'], 'is_string' ) );
		}
		return $meta;
	},
	10,
	3
);
