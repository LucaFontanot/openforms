<?php
/**
 * Boot sequence.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Starts the modules of the plugin.
 */
final class Plugin {

	const MODULES = array(
		'Install',
		'Languages',
		'Fields',
		'Countries',
		'Rest_Forms',
		'Transfer',
		'Columns',
		'Roles',
		'Place',
		'Rest_Public',
		'Rest_Entries',
		'Submission',
		'Entries',
		'Mailer',
		'Copy',
		'Receipt',
		'Privacy',
		'Exporter',
		'Integrations',
		'Rest_Integrations',
		'Abilities',
		'Spam\\Guard',
		'Assets',
		'Blocks',
		'Shortcodes',
		'Bindings',
		'Preview',
		'Admin',
		'Compat\\Opengdpr',
		'Compat\\Elementor',
	);

	/**
	 * Whether the modules already started.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Calls init() on every module that is present.
	 */
	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		foreach ( self::MODULES as $module ) {
			$class = __NAMESPACE__ . '\\' . $module;
			if ( class_exists( $class ) && method_exists( $class, 'init' ) ) {
				call_user_func( array( $class, 'init' ) );
			}
		}

		/**
		 * Fires when every OpenForms module is ready.
		 */
		do_action( 'openforms_loaded' );
	}
}
