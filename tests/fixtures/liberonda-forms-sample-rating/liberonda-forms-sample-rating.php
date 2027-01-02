<?php
/**
 * Plugin Name: Sample rating field for Liberonda Forms
 * Description: Test fixture: a field type made with the public API only. Never shipped.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'liberonda_forms_register_fields', 'liberonda_forms_sample_rating_register' );
add_action( 'liberonda_forms_loaded', 'liberonda_forms_sample_rating_register' );

function liberonda_forms_sample_rating_register() {
	if ( ! class_exists( 'Liberonda\Forms\Api\Field' ) ) {
		return;
	}
	require_once __DIR__ . '/class-liberonda-forms-sample-rating.php';
	if ( is_wp_error( Liberonda\Forms\Api\Fields::get( 'sample_rating' ) ) ) {
		Liberonda\Forms\Api\Fields::register( 'Liberonda_Forms_Sample_Rating' );
	}
}
