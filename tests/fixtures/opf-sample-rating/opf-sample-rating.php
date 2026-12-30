<?php
/**
 * Plugin Name: Sample rating field for OpenForms
 * Description: Test fixture: a field type made with the public API only. Never shipped.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'openforms_register_fields', 'opf_sample_rating_register' );
add_action( 'openforms_loaded', 'opf_sample_rating_register' );

function opf_sample_rating_register() {
	if ( ! class_exists( 'OpenForms\Api\Field' ) ) {
		return;
	}
	require_once __DIR__ . '/class-opf-sample-rating.php';
	if ( is_wp_error( OpenForms\Api\Fields::get( 'sample_rating' ) ) ) {
		OpenForms\Api\Fields::register( 'Opf_Sample_Rating' );
	}
}
