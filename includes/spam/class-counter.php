<?php
/**
 * Short-lived counters and database locks.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Spam;

use Liberonda\Forms\Email_Address;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Counts events in a sliding window without ever keeping a plain address.
 */
class Counter {

	/** Events kept for one key: more than any limit counts. */
	const KEEP = 2000;

	/** Take a database lock; false only when another request keeps it too long. */
	public static function lock( $name, $timeout = 5 ) {
		global $wpdb;
		// 0 is a timeout; NULL means the database offers no locks, and work goes on without.
		return '0' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::lock_name( $name ), $timeout ) );
	}

	/** Give a lock back. */
	public static function unlock( $name ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( $name ) ) );
	}

	private static function lock_name( $name ) {
		global $wpdb;
		// Lock names are shared by all sites of a database server.
		return 'liberonda_forms_' . md5( DB_NAME . $wpdb->prefix . $name );
	}

	/** Keyed hash that changes every day, so counters cannot be traced back to an address. */
	public static function hash( $value ) {
		return substr( hash_hmac( 'sha256', gmdate( 'Y-m-d' ) . '|' . $value, Settings::secret() ), 0, 32 );
	}

	/** An IPv4 address written as IPv6 is an IPv4 address. */
	public static function unmap( $ip ) {
		$packed = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false !== $packed && 16 === strlen( $packed ) && substr( $packed, 0, 12 ) === str_repeat( "\0", 10 ) . "\xff\xff" ) {
			return inet_ntop( substr( $packed, 12 ) );
		}
		return (string) $ip;
	}

	/**
	 * The address of the visitor. Forwarded headers are never read: anybody can write them.
	 * A site behind a proxy says where its proxy puts the address with the filter
	 * liberonda_forms_client_ip( $ip ), which receives REMOTE_ADDR and returns the visitor's.
	 */
	public static function client_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip     = Submission::filtered( 'liberonda_forms_client_ip', $remote );
		// Some proxies give a list: the first address in it that is one.
		if ( is_string( $ip ) && false !== strpos( $ip, ',' ) ) {
			foreach ( explode( ',', $ip ) as $part ) {
				if ( filter_var( trim( $part ), FILTER_VALIDATE_IP ) ) {
					$ip = trim( $part );
					break;
				}
			}
		}
		return self::unmap( is_string( $ip ) && filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : $remote );
	}

	/** Whether an address belongs to the local network or the server itself. */
	public static function is_private( $ip ) {
		$ip = self::unmap( $ip );
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) && false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/** True when visitors seem to arrive through a proxy that the site has not declared. */
	public static function proxy_suspected() {
		return self::is_private( self::client_ip() );
	}

	/** What is counted as one network: the whole IPv4 address, the /64 of IPv6. */
	public static function network( $ip ) {
		$ip     = self::unmap( $ip );
		$packed = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false === $packed ) {
			return 'unknown';
		}
		return bin2hex( 4 === strlen( $packed ) ? $packed : substr( $packed, 0, 8 ) );
	}

	/** Messages an hour that one network may send to typed addresses; more when a proxy hides many people. */
	public static function send_limit( $ip ) {
		return self::is_private( $ip ) ? 100 : 10;
	}

	/** The mailbox an address reaches: without +tag, and for Gmail without dots. */
	public static function mailbox( $email ) {
		$parts = explode( '@', strtolower( Email_Address::stored( $email ) ), 2 );
		if ( ! isset( $parts[1] ) ) {
			return $parts[0];
		}
		list( $local, $domain ) = $parts;
		$local                  = (string) preg_replace( '/(?<=.)\+.*$/', '', $local );
		if ( 'gmail.com' === $domain || 'googlemail.com' === $domain ) {
			$local  = str_replace( '.', '', $local );
			$domain = 'gmail.com';
		}
		return $local . '@' . $domain;
	}

	/** Events recorded under a key in the last $window seconds. */
	public static function count( $key, $window = HOUR_IN_SECONDS ) {
		return count( self::times( $key, $window ) );
	}

	/** Record one event and return how many the window holds now. */
	public static function add( $key, $window = HOUR_IN_SECONDS ) {
		$locked        = self::lock( 'c' . $key );
		$times         = self::times( $key, $window );
		$times[]       = time();
		$times         = array_slice( $times, -self::KEEP );
		set_transient( 'liberonda_forms_r_' . $key, $times, $window );
		if ( $locked ) {
			self::unlock( 'c' . $key );
		}
		return count( $times );
	}

	/** Record one event only if fewer than $max are there. Atomic. */
	public static function attempt( $key, $max, $window = HOUR_IN_SECONDS ) {
		if ( ! self::lock( 'c' . $key ) ) {
			return false;
		}
		$times = self::times( $key, $window );
		$free  = count( $times ) < $max;
		if ( $free ) {
			$times[] = time();
			set_transient( 'liberonda_forms_r_' . $key, $times, $window );
		}
		self::unlock( 'c' . $key );
		return $free;
	}

	private static function times( $key, $window ) {
		// Another request may have written since this one first read the value.
		wp_cache_delete( '_transient_liberonda_forms_r_' . $key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$times = get_transient( 'liberonda_forms_r_' . $key );
		$from  = time() - $window;
		return is_array( $times ) ? array_values(
			array_filter(
				$times,
				function ( $t ) use ( $from ) {
					return $t > $from;
				}
			)
		) : array();
	}
}
