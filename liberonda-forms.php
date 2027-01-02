<?php
/**
 * Plugin Name:       Liberonda Forms – Multilingual Form Builder
 * Description:       Free and open multilingual forms that work with and without JavaScript, with stored entries, e-mail, a local anti-bot and privacy tools.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Luca Fontanot
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       liberonda-forms
 * Domain Path:       /languages
 *
 * @package Liberonda\Forms
 */

defined( 'ABSPATH' ) || exit;

define( 'LIBERONDA_FORMS_VERSION', '1.0.0' );
define( 'LIBERONDA_FORMS_DB_VERSION', '1' );
define( 'LIBERONDA_FORMS_API_VERSION', '1.0' );
define( 'LIBERONDA_FORMS_FILE', __FILE__ );
define( 'LIBERONDA_FORMS_PATH', plugin_dir_path( __FILE__ ) );
define( 'LIBERONDA_FORMS_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'Liberonda\\Forms\\' ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class_name, 16 ) );
		$name  = 'class-' . strtolower( str_replace( '_', '-', array_pop( $parts ) ) ) . '.php';
		$dir   = $parts ? strtolower( str_replace( '_', '-', implode( '/', $parts ) ) ) . '/' : '';
		$file  = LIBERONDA_FORMS_PATH . 'includes/' . $dir . $name;
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

require LIBERONDA_FORMS_PATH . 'includes/functions.php';

register_activation_hook( __FILE__, array( 'Liberonda\\Forms\\Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Liberonda\\Forms\\Install', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Liberonda\\Forms\\Plugin', 'boot' ) );
