<?php
/**
 * Switches the sample CRM on only for users whose login starts with "opftr", so a shared site
 * is not changed for anybody else. Copied to mu-plugins by tests/e2e/admin-services.spec.js.
 *
 * @package OpenForms
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function () {
		if ( 0 === strpos( wp_get_current_user()->user_login, 'opftr' ) && ! function_exists( 'opf_sample_crm_register' ) ) {
			require WP_CONTENT_DIR . '/plugins/openforms/tests/fixtures/opf-sample-crm/opf-sample-crm.php';
		}
	},
	0
);
