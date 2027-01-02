<?php
/**
 * Files that are not for everyone.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Hooks;
use Liberonda\Forms\Install;
use Liberonda\Forms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A folder whose name and file names cannot be guessed, closed to Apache and IIS by files in it.
 * nginx reads no such files: there the names protect it, and the panel says how to close it. A
 * site can set LIBERONDA_FORMS_PRIVATE_DIR to a folder outside the web root.
 *
 * @internal
 */
class Vault {

	const OPTION = 'liberonda_forms_vault';

	const CRON = 'liberonda_forms_vault_sweep';

	/** Days a file no form uses, or a finished PDF, stays. */
	const KEEP = 7;

	/** Add hooks. */
	public static function init() {
		add_action( self::CRON, Hooks::safe( array( self::class, 'sweep' ) ) );
		add_action( 'admin_init', array( self::class, 'schedule' ) );
	}

	/** Once a day, only on sites that have the folder. */
	public static function schedule() {
		if ( get_option( self::OPTION ) && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/** The folder, made and closed when it is not there; '' when that is not possible. */
	public static function dir( $sub = '' ) {
		if ( defined( 'LIBERONDA_FORMS_PRIVATE_DIR' ) && LIBERONDA_FORMS_PRIVATE_DIR ) {
			$dir = untrailingslashit( LIBERONDA_FORMS_PRIVATE_DIR );
		} else {
			$name = get_option( self::OPTION );
			if ( ! is_string( $name ) || ! preg_match( '/^[0-9a-f]{32}$/D', $name ) ) {
				$name = bin2hex( random_bytes( 16 ) );
				update_option( self::OPTION, $name, false );
			}
			$uploads = wp_upload_dir( null, false );
			$dir     = $uploads['basedir'] . '/liberonda-forms-private-' . $name;
		}
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$guards = array(
			'.htaccess'  => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			'index.php'  => "<?php\n// Nothing to see.\n",
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $guards as $file => $text ) {
			if ( ! file_exists( $dir . '/' . $file ) ) {
				file_put_contents( $dir . '/' . $file, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		if ( '' !== $sub ) {
			$dir .= '/' . $sub;
			if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
				return '';
			}
		}
		return $dir;
	}

	/** Whether a text is the name of a file here; nothing else ever reaches the disk. */
	public static function is_name( $name ) {
		return is_string( $name ) && 1 === preg_match( '/^[0-9a-f]{32}\.bin$/D', $name );
	}

	/** The path of a stored file, or ''. */
	public static function path( $name ) {
		if ( ! self::is_name( $name ) ) {
			return '';
		}
		$path = self::dir() . '/' . $name;
		return is_file( $path ) ? $path : '';
	}

	/** A name that says nothing and is always the same for the same words. */
	public static function name_for( $words ) {
		return substr( hash_hmac( 'sha256', 'vault|' . $words, Settings::secret() ), 0, 32 ) . '.bin';
	}

	/** Writes a file whole or not at all. */
	public static function write( $name, $bytes ) {
		$dir = self::is_name( $name ) ? self::dir() : '';
		if ( '' === $dir ) {
			return '';
		}
		$temp = $dir . '/' . bin2hex( random_bytes( 8 ) ) . '.tmp';
		// phpcs:disable WordPress.WP.AlternativeFunctions -- a move inside one folder is atomic.
		if ( strlen( $bytes ) !== file_put_contents( $temp, $bytes ) || ! rename( $temp, $dir . '/' . $name ) ) {
			wp_delete_file( $temp );
			return '';
		}
		// phpcs:enable
		return $dir . '/' . $name;
	}

	/**
	 * Takes in a file sent by the owner.
	 *
	 * @param array $file One item of $_FILES.
	 * @return array|\WP_Error { ref, file, size }.
	 */
	public static function receive( array $file ) {
		$fail = static function ( $message ) {
			return new \WP_Error( 'liberonda_forms_upload', $message, array( 'status' => 400 ) );
		};
		if ( ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return $fail( UPLOAD_ERR_INI_SIZE === (int) $file['error'] ? __( 'The file is larger than this server accepts.', 'liberonda-forms' ) : __( 'The file did not arrive. Try again.', 'liberonda-forms' ) );
		}
		$name = sanitize_file_name( wp_unslash( (string) $file['name'] ) );
		$type = wp_check_filetype_and_ext( $file['tmp_name'], $name );
		if ( ! $type['ext'] || ! $type['type'] ) {
			return $fail( __( 'WordPress does not allow this type of file. A ZIP of it works.', 'liberonda-forms' ) );
		}
		$ref = bin2hex( random_bytes( 16 ) ) . '.bin';
		$dir = self::dir();
		if ( '' === $dir || ! move_uploaded_file( $file['tmp_name'], $dir . '/' . $ref ) ) { // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- not for the media library, which is public.
			return $fail( __( 'The folder for private files cannot be written.', 'liberonda-forms' ) );
		}
		return array(
			'ref'  => $ref,
			'file' => $name,
			'size' => (int) filesize( $dir . '/' . $ref ),
		);
	}

	/** Removes a file. */
	public static function delete( $name ) {
		$path = self::path( $name );
		if ( $path ) {
			wp_delete_file( $path );
		}
	}

	/** Removes the files whose names begin so. */
	public static function delete_like( $start ) {
		foreach ( preg_match( '/^[0-9a-f]{12,32}$/D', $start ) ? self::files() : array() as $path ) {
			if ( 0 === strpos( basename( $path ), $start ) ) {
				wp_delete_file( $path );
			}
		}
	}

	/** Paths of the stored and half written files. A site without the folder does not get one. */
	private static function files() {
		$dir   = get_option( self::OPTION ) || defined( 'LIBERONDA_FORMS_PRIVATE_DIR' ) ? self::dir() : '';
		$files = array();
		// Not glob(): GLOB_BRACE is missing on Alpine, and brackets in a path mean something to it.
		foreach ( '' !== $dir ? (array) scandir( $dir ) : array() as $name ) {
			if ( preg_match( '/\.(bin|tmp)$/D', (string) $name ) && is_file( $dir . '/' . $name ) ) {
				$files[] = $dir . '/' . $name;
			}
		}
		return $files;
	}

	/** Removes files no version of any form names, once they are old: PDFs are made again when asked. */
	public static function sweep() {
		global $wpdb;
		foreach ( self::files() as $path ) {
			if ( filemtime( $path ) > time() - self::KEEP * DAY_IN_SECONDS ) {
				continue;
			}
			$name = basename( $path );
			$like = '%' . $wpdb->esc_like( $name ) . '%';
			$used = false;
			foreach ( self::is_name( $name ) ? array( 'forms', 'versions' ) : array() as $table ) {
				$used = $used || $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE doc LIKE %s LIMIT 1', Install::table( $table ), $like ) );
				if ( '' !== $wpdb->last_error ) {
					// No answer is not a no: a file of a form could be lost.
					return;
				}
			}
			if ( ! $used ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Whether the web server hands out files of a private folder: asks the site itself for a
	 * harmless one.
	 *
	 * @param string $dir Folder under the uploads; this one when empty.
	 * @return bool|null Null when the site cannot reach itself.
	 */
	public static function exposed( $dir = '' ) {
		if ( '' === $dir ) {
			if ( defined( 'LIBERONDA_FORMS_PRIVATE_DIR' ) && LIBERONDA_FORMS_PRIVATE_DIR ) {
				return false;
			}
			$dir = self::dir();
		}
		$path = $dir . '/' . bin2hex( random_bytes( 16 ) ) . '.bin';
		if ( '' === $dir || false === file_put_contents( $path, 'liberonda-forms-probe' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return null;
		}
		$answer = wp_remote_get( self::address( $path ), array( 'timeout' => 5, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing, WordPress.NamingConventions.PrefixAllGlobals -- WordPress' own filter for requests of a site to itself.
		wp_delete_file( $path );
		return is_wp_error( $answer ) ? null : 'liberonda-forms-probe' === wp_remote_retrieve_body( $answer );
	}

	/** The address a path under the uploads would have. */
	public static function address( $path ) {
		$uploads = wp_upload_dir( null, false );
		return $uploads['baseurl'] . substr( $path, strlen( $uploads['basedir'] ) );
	}
}
