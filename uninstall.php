<?php
/**
 * Removes plugin data, only when the site owner opted in. Secrets always go.
 *
 * @package Liberonda\Forms
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Already there when the plugin was loaded by the same request, as with WP-CLI's --deactivate.
if ( ! class_exists( 'Liberonda\\Forms\\Install', false ) ) {
	require __DIR__ . '/includes/class-install.php';
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $liberonda_forms_site ) {
		switch_to_blog( $liberonda_forms_site );
		Liberonda\Forms\Install::uninstall();
		restore_current_blog();
	}
} else {
	Liberonda\Forms\Install::uninstall();
}
