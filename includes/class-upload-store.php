<?php
/**
 * Where the files of visitors are kept.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * One row of the table and one file on the disk, under a random name without an extension that
 * a server could run. The name the visitor gave is only in the table.
 *
 * Status: "part" while it arrives, "temp" when it is whole, "kept" once it belongs to an entry.
 */
class Upload_Store {

	/** Seconds after which a file that stopped on its way is given up. */
	const IDLE = HOUR_IN_SECONDS;

	/** Rows read in this request. */
	private static $rows = array();

	/**
	 * The private folder, protected and made when it is not there.
	 *
	 * @return string Without a slash at the end; empty when it cannot be made.
	 */
	public static function folder(): string {
		static $ready = array();
		$uploads = wp_upload_dir( null, false );
		$folder  = $uploads['basedir'] . '/liberonda-forms/files';
		if ( isset( $ready[ $folder ] ) && is_dir( $folder ) ) {
			return $folder;
		}
		if ( ! wp_mkdir_p( $folder ) ) {
			return '';
		}
		$guards = array(
			'.htaccess'  => "# Liberonda Forms: files of visitors are given out by WordPress only.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n<IfModule mod_php.c>\n\tphp_flag engine off\n</IfModule>\nOptions -Indexes -ExecCGI\nRemoveHandler .php .phtml .phar .cgi .pl .py\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><security><authorization><remove users=\"*\" roles=\"\" verbs=\"\" /><add accessType=\"Deny\" users=\"*\" /></authorization></security><directoryBrowse enabled=\"false\" /></system.webServer></configuration>\n",
		);
		foreach ( $guards as $name => $text ) {
			$file = $folder . '/' . $name;
			if ( ! file_exists( $file ) && false === file_put_contents( $file, $text ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- WP_Filesystem may ask for a password.
				return '';
			}
		}
		$ready[ $folder ] = true;
		return $folder;
	}

	/** Full path of a row, or "" when what is written there is not one of our paths. */
	public static function path( array $row ): string {
		$folder = self::folder();
		return $folder && preg_match( '~^[0-9a-f]{32}/[0-9a-f]{32}\.dat$~D', $row['path'] ) ? $folder . '/' . $row['path'] : '';
	}

	/**
	 * Makes a row and its empty file.
	 *
	 * @param int    $form_id Form.
	 * @param string $key     Field.
	 * @param string $name    Clean name.
	 * @param int    $size    Bytes that are there.
	 * @param string $uid     Name of the row; a random one when empty.
	 * @return array|null
	 */
	public static function create( $form_id, $key, $name, $size, $uid = '' ) {
		global $wpdb;
		$folder = self::folder();
		if ( ! $folder ) {
			return null;
		}
		$place = bin2hex( random_bytes( 16 ) );
		$row   = array(
			'uid'        => '' === $uid ? bin2hex( random_bytes( 16 ) ) : $uid,
			'form_id'    => (int) $form_id,
			'entry_id'   => 0,
			'field_key'  => $key,
			'name'       => $name,
			'path'       => $place . '/' . bin2hex( random_bytes( 16 ) ) . '.dat',
			'mime'       => '',
			'network'    => Counter::hash( Counter::network( Counter::client_ip() ) ),
			'size'       => (int) $size,
			'status'     => 'part',
			'media_id'   => 0,
			'created_at' => current_time( 'mysql', true ),
		);
		if ( ! wp_mkdir_p( $folder . '/' . $place ) || false === file_put_contents( $folder . '/' . $row['path'], '' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return null;
		}
		$stored = $wpdb->insert( Install::table( 'files' ), array( 'name' => Entries::storable( 'files', 'name', $name ) ) + $row ); // phpcs:ignore WordPress.DB
		if ( ! $stored ) {
			self::wipe( $row );
			return null;
		}
		self::$rows[ $row['uid'] ] = $row;
		return $row;
	}

	/**
	 * A row.
	 *
	 * @param string $uid Its name.
	 * @return array|null
	 */
	public static function get( $uid ) {
		$rows = self::many( array( $uid ) );
		return isset( $rows[ $uid ] ) ? $rows[ $uid ] : null;
	}

	/**
	 * Several rows.
	 *
	 * @param string[] $uids  Their names.
	 * @param bool     $fresh Ask the database again.
	 * @return array[] Name => row.
	 */
	public static function many( array $uids, $fresh = false ): array {
		global $wpdb;
		$uids   = array_filter( array_unique( $uids ), array( self::class, 'is_uid' ) );
		$wanted = $fresh ? $uids : array_diff( $uids, array_keys( self::$rows ) );
		if ( $wanted ) {
			$marks = implode( ',', array_fill( 0, count( $wanted ), '%s' ) );
			// phpcs:ignore WordPress.DB -- one mark for each name.
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE uid IN ($marks)", array_merge( array( Install::table( 'files' ) ), array_values( $wanted ) ) ), ARRAY_A );
			foreach ( $wanted as $uid ) {
				unset( self::$rows[ $uid ] );
			}
			foreach ( (array) $found as $row ) {
				self::$rows[ $row['uid'] ] = self::typed( $row );
			}
		}
		return array_intersect_key( self::$rows, array_flip( $uids ) );
	}

	private static function typed( array $row ): array {
		$row['name'] = Entries::readable( $row['name'] );
		foreach ( array( 'form_id', 'entry_id', 'size', 'media_id' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		return $row;
	}

	/** Whether a text can be the name of a row. */
	public static function is_uid( $uid ): bool {
		return is_string( $uid ) && 1 === preg_match( '/^[0-9a-f]{32}$/D', $uid );
	}

	/**
	 * Changes a row.
	 *
	 * @param string $uid  Its name.
	 * @param array  $data Columns.
	 * @return bool
	 */
	public static function change( $uid, array $data ): bool {
		global $wpdb;
		unset( self::$rows[ $uid ] );
		return false !== $wpdb->update( Install::table( 'files' ), $data, array( 'uid' => $uid ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Another piece is there: the file counts for what arrived, and is not idle.
	 *
	 * @param string $uid  Its name.
	 * @param int    $size Bytes that are there.
	 */
	public static function grown( $uid, $size ) {
		global $wpdb;
		unset( self::$rows[ $uid ] );
		// phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET size = GREATEST(size, %d), created_at = %s WHERE uid = %s AND status = 'part'", Install::table( 'files' ), $size, current_time( 'mysql', true ), $uid ) );
	}

	/**
	 * A file is whole, once: never again for one that an entry may have by now.
	 *
	 * @param string $uid  Its name.
	 * @param string $mime Kind.
	 * @param int    $size Bytes.
	 * @return bool False when it was not on its way any more.
	 */
	public static function arrived( $uid, $mime, $size ): bool {
		global $wpdb;
		unset( self::$rows[ $uid ] );
		// phpcs:ignore WordPress.DB
		return 1 === $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'temp', mime = %s, size = %d, created_at = %s WHERE uid = %s AND status = 'part'", Install::table( 'files' ), $mime, $size, current_time( 'mysql', true ), $uid ) );
	}

	/** Gives a whole file to an entry, once: false when another entry has it. A signature has no form until then. */
	public static function claim( $uid, $form_id, $entry_id ): bool {
		global $wpdb;
		unset( self::$rows[ $uid ] );
		// phpcs:ignore WordPress.DB
		return 1 === $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'kept', entry_id = %d, form_id = %d, network = '' WHERE uid = %s AND form_id IN (0, %d) AND status = 'temp'", Install::table( 'files' ), $entry_id, $form_id, $uid, $form_id ) );
	}

	/**
	 * Files of an entry.
	 *
	 * @param int $entry_id Entry.
	 * @return array[] Name => row.
	 */
	public static function of_entry( $entry_id ): array {
		global $wpdb;
		$found = $entry_id ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE entry_id = %d', Install::table( 'files' ), $entry_id ), ARRAY_A ) : array(); // phpcs:ignore WordPress.DB
		return array_column( array_map( array( self::class, 'typed' ), (array) $found ), null, 'uid' );
	}

	/**
	 * Bytes that arrived and belong to no entry yet.
	 *
	 * @param int $form_id Form.
	 * @return array { site, form, network: that of this request }.
	 */
	public static function waiting( $form_id = 0 ): array {
		global $wpdb;
		$network = Counter::hash( Counter::network( Counter::client_ip() ) );
		// phpcs:ignore WordPress.DB
		$found = (array) $wpdb->get_row( $wpdb->prepare( "SELECT SUM(size) AS site, SUM(IF(form_id = %d, size, 0)) AS form, SUM(IF(network = %s, size, 0)) AS network FROM %i WHERE status IN ('part','temp')", $form_id, $network, Install::table( 'files' ) ), ARRAY_A );
		return array_map( 'intval', $found + array( 'site' => 0, 'form' => 0, 'network' => 0 ) );
	}

	/**
	 * Removes a file that no entry has. An entry that takes it at the same moment keeps it.
	 *
	 * @param array $row Row, as it was read.
	 * @return bool
	 */
	public static function discard( array $row ): bool {
		global $wpdb;
		unset( self::$rows[ $row['uid'] ] );
		if ( 'gone' !== $row['status'] ) {
			// phpcs:ignore WordPress.DB
			$mine = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'gone' WHERE uid = %s AND entry_id = 0 AND status IN ('part','temp')", Install::table( 'files' ), $row['uid'] ) );
			if ( 1 !== $mine ) {
				return false;
			}
		}
		return self::remove( $row );
	}

	/** Removes a file and its row. The row stays when the disk refuses, so that it is tried again. */
	public static function remove( array $row ): bool {
		global $wpdb;
		if ( ! self::wipe( $row ) ) {
			return false;
		}
		if ( $row['media_id'] ) {
			wp_delete_attachment( $row['media_id'], true );
		}
		unset( self::$rows[ $row['uid'] ] );
		return false !== $wpdb->delete( Install::table( 'files' ), array( 'uid' => $row['uid'] ) ); // phpcs:ignore WordPress.DB
	}

	private static function wipe( array $row ): bool {
		$path = self::path( $row );
		if ( '' === $path ) {
			return false;
		}
		if ( file_exists( $path ) ) {
			wp_delete_file( $path );
		}
		clearstatcache( true, $path );
		if ( file_exists( $path ) ) {
			return false;
		}
		if ( is_dir( dirname( $path ) ) ) {
			@rmdir( dirname( $path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions -- An empty folder that stays does no harm.
		}
		return true;
	}

	/**
	 * Removes what was never sent with a form: a whole file after a day, one that stopped on its
	 * way after an hour. What belongs to an entry is never touched.
	 *
	 * @param int $most Rows at a time.
	 * @return int How many.
	 */
	public static function sweep( $most = 500 ): int {
		global $wpdb;
		$ago = static function ( $seconds ) {
			return gmdate( 'Y-m-d H:i:s', time() - $seconds );
		};
		// phpcs:ignore WordPress.DB
		$found = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE entry_id = 0 AND ((status = 'part' AND created_at < %s) OR (status = 'temp' AND created_at < %s) OR status = 'gone') LIMIT %d", Install::table( 'files' ), $ago( self::IDLE ), $ago( DAY_IN_SECONDS ), $most ), ARRAY_A );
		$done  = 0;
		foreach ( $found as $row ) {
			$done += self::discard( self::typed( $row ) ) ? 1 : 0;
		}
		return $done;
	}

	/** Removes every file of a form. */
	public static function forget_form( $form_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id = %d', Install::table( 'files' ), $form_id ), ARRAY_A ) as $row ) {
			self::remove( self::typed( $row ) );
		}
	}
}
