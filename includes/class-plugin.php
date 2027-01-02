<?php
/**
 * Boot sequence.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Starts the modules of the plugin.
 */
final class Plugin {

	const MODULES = array(
		'Install',
		'Languages',
		'Icons',
		'Fonts',
		'Design',
		'Custom_Css',
		'Fields',
		'Countries',
		'Rest_Forms',
		'Transfer',
		'Columns',
		'Roles',
		'Place',
		'Rest_Public',
		'Start_Values',
		'Rest_Entries',
		'Submission',
		'Uploads',
		'Calculations',
		'Entries',
		'Mailer',
		'Copy',
		'Receipt',
		'Privacy',
		'Exporter',
		'Integrations',
		'Services\\Library',
		'Captcha\\Captcha',
		'Display',
		'Restrictions',
		'Drafts',
		'Payments\\Payments',
		'After\\After',
		'Mail_Design',
		'Stats',
		'Rest_Integrations',
		'Abilities',
		'Spam\\Guard',
		'Assets',
		'Blocks',
		'Shortcodes',
		'Bindings',
		'Preview',
		'Admin',
		'Compat\\Liberonda_Privacy',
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
		 * Fires when every Liberonda Forms module is ready.
		 */
		Hooks::action( 'liberonda_forms_loaded' );
	}
}
