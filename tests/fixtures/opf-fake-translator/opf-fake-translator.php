<?php
/**
 * A stand-in for OpenTranslate\API::translate_texts, for the browser tests. It calls nothing.
 * It exists only for users whose login starts with "opftr", so a shared site is not changed
 * for anybody else. Copied to mu-plugins by tests/e2e/admin-translate.spec.js.
 *
 * @package OpenForms
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function () {
		if ( 0 !== strpos( wp_get_current_user()->user_login, 'opftr' ) || class_exists( 'OpenTranslate\\API' ) ) {
			return;
		}
		require WP_CONTENT_DIR . '/plugins/openforms/tests/fixtures/opf-fake-translator/api.php';
	}
);
