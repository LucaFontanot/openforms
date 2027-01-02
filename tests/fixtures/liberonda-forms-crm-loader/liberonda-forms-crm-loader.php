<?php
/**
 * Switches the sample CRM on only for users whose login starts with "lbftr", so a shared site
 * is not changed for anybody else. Copied to mu-plugins by tests/e2e/admin-services.spec.js.
 *
 * @package Liberonda\Forms
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function () {
		if ( 0 === strpos( wp_get_current_user()->user_login, 'lbftr' ) && ! function_exists( 'liberonda_forms_sample_crm_register' ) ) {
			require WP_CONTENT_DIR . '/plugins/liberonda-forms/tests/fixtures/liberonda-forms-sample-crm/liberonda-forms-sample-crm.php';
		}
	},
	0
);
