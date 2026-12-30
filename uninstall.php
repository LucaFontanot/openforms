<?php
/**
 * Removes plugin data, only when the site owner opted in. Secrets always go.
 *
 * @package OpenForms
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Already there when the plugin was loaded by the same request, as with WP-CLI's --deactivate.
if ( ! class_exists( 'OpenForms\\Install', false ) ) {
	require __DIR__ . '/includes/class-install.php';
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $openforms_site ) {
		switch_to_blog( $openforms_site );
		OpenForms\Install::uninstall();
		restore_current_blog();
	}
} else {
	OpenForms\Install::uninstall();
}
