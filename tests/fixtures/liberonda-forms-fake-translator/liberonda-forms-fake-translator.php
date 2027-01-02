<?php
/**
 * A stand-in for Liberonda\Translate\API::translate_texts, for the browser tests. It calls nothing.
 * It exists only for users whose login starts with "lbftr", so a shared site is not changed
 * for anybody else. Copied to mu-plugins by tests/e2e/admin-translate.spec.js.
 *
 * @package Liberonda\Forms
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function () {
		if ( 0 !== strpos( wp_get_current_user()->user_login, 'lbftr' ) || class_exists( 'Liberonda\\Translate\\API' ) ) {
			return;
		}
		require WP_CONTENT_DIR . '/plugins/liberonda-forms/tests/fixtures/liberonda-forms-fake-translator/api.php';
	}
);
