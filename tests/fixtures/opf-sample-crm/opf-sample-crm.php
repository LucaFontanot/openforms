<?php
/**
 * Plugin Name: Sample CRM integration for OpenForms
 * Description: Test fixture: an integration that fails twice and then succeeds. Never shipped.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'openforms_register_integrations', 'opf_sample_crm_register' );

function opf_sample_crm_register() {
	require_once __DIR__ . '/class-opf-sample-crm.php';
	OpenForms\Api\Integrations::register( 'Opf_Sample_Crm' );
}
