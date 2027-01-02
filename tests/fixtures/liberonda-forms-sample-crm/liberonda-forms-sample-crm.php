<?php
/**
 * Plugin Name: Sample CRM integration for Liberonda Forms
 * Description: Test fixture: an integration that fails twice and then succeeds. Never shipped.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'liberonda_forms_register_integrations', 'liberonda_forms_sample_crm_register' );

function liberonda_forms_sample_crm_register() {
	require_once __DIR__ . '/class-liberonda-forms-sample-crm.php';
	Liberonda\Forms\Api\Integrations::register( 'Liberonda_Forms_Sample_Crm' );
}
