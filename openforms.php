<?php
/**
 * Plugin Name:       OpenForms
 * Description:       Free and open multilingual forms that work with and without JavaScript, with stored entries, e-mail, a local anti-bot and privacy tools.
 * Version:           0.3.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Luca Fontanot
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       openforms
 * Domain Path:       /languages
 *
 * @package OpenForms
 */

defined( 'ABSPATH' ) || exit;

define( 'OPENFORMS_VERSION', '0.3.0' );
define( 'OPENFORMS_DB_VERSION', '8' );
define( 'OPENFORMS_API_VERSION', '1.0' );
define( 'OPENFORMS_FILE', __FILE__ );
define( 'OPENFORMS_PATH', plugin_dir_path( __FILE__ ) );
define( 'OPENFORMS_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'OpenForms\\' ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class_name, 10 ) );
		$name  = 'class-' . strtolower( str_replace( '_', '-', array_pop( $parts ) ) ) . '.php';
		$dir   = $parts ? strtolower( str_replace( '_', '-', implode( '/', $parts ) ) ) . '/' : '';
		$file  = OPENFORMS_PATH . 'includes/' . $dir . $name;
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

require OPENFORMS_PATH . 'includes/functions.php';

register_activation_hook( __FILE__, array( 'OpenForms\\Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'OpenForms\\Install', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'OpenForms\\Plugin', 'boot' ) );
