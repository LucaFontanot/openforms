<?php
/**
 * Where a request may go.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * Looks a host up, refuses what is not the public internet, and makes the connection go to the
 * very addresses that were checked: a name can answer something else the second time.
 *
 * @internal
 */
class Address {

	/** What an owner reads about servers of his own. */
	const DOCS = 'https://github.com/LucaFontanot/liberonda-forms#services-on-your-own-network';

	/** IPv4 that is not the public internet: IANA special purpose registry, multicast, reserved. */
	const CLOSED4 = array( '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4' );

	/** The only part of IPv6 in public use, and what is special inside it. */
	const OPEN6   = '2000::/3';
	const CLOSED6 = array( '2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20' );

	/** IPv4 behind a translator: the last four bytes are the real address. */
	const NAT64 = '64:ff9b::/96';

	/** Whether an address belongs to the public internet. */
	public static function is_public( $ip ) {
		$ip = Counter::unmap( $ip );
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		if ( self::in( $ip, self::NAT64 ) ) {
			$ip = inet_ntop( substr( inet_pton( $ip ), 12 ) );
		}
		$six = false !== strpos( $ip, ':' );
		if ( $six && ! self::in( $ip, self::OPEN6 ) ) {
			return false;
		}
		foreach ( $six ? self::CLOSED6 : self::CLOSED4 as $range ) {
			if ( self::in( $ip, $range ) ) {
				return false;
			}
		}
		return true;
	}

	private static function in( $ip, $range ) {
		list( $start, $bits ) = explode( '/', $range );
		$ip                   = inet_pton( $ip );
		$start                = inet_pton( $start );
		if ( strlen( $ip ) !== strlen( $start ) ) {
			return false;
		}
		$whole = intdiv( (int) $bits, 8 );
		$rest  = (int) $bits % 8;
		if ( substr( $ip, 0, $whole ) !== substr( $start, 0, $whole ) ) {
			return false;
		}
		$mask = 0xFF & ( 0xFF << ( 8 - $rest ) );
		return 0 === $rest || ( ord( $ip[ $whole ] ) & $mask ) === ( ord( $start[ $whole ] ) & $mask );
	}

	/** All addresses of a host, IPv4 first. */
	private static function lookup( $host ) {
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}
		$ips = gethostbynamel( $host );
		$ips = $ips ? $ips : array();
		if ( function_exists( 'dns_get_record' ) && strpos( $host, '.' ) ) {
			// A name without IPv6 may make PHP warn.
			$more = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$ips  = array_merge( $ips, array_column( $more ? $more : array(), 'ipv6' ) );
		}
		return $ips;
	}

	/** Whether this is the address of the website itself, which everybody can reach anyway. */
	private static function is_home( $url ) {
		$place = static function ( $url ) {
			$parts = array_change_key_case( (array) wp_parse_url( $url ) ) + array( 'scheme' => '', 'host' => '', 'port' => 0 );
			$port  = $parts['port'] ? $parts['port'] : ( 'https' === strtolower( $parts['scheme'] ) ? 443 : 80 );
			return array( strtolower( $parts['host'] ), $port );
		};
		return $place( $url ) === $place( home_url() );
	}

	/**
	 * Check an address.
	 *
	 * @param string $url Address.
	 * @return string[]|\WP_Error What the connection must go to; nothing for the site itself.
	 */
	public static function check( $url ) {
		if ( self::is_home( $url ) ) {
			return array();
		}
		$host = trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' );
		if ( '' === $host || strpbrk( $host, ':[]' ) ) {
			// WordPress asks no address written as IPv6.
			return self::invalid();
		}
		$ips = self::lookup( $host );
		if ( ! $ips ) {
			/* translators: %s: name of a host. */
			return new \WP_Error( 'liberonda_forms_service_unknown', sprintf( __( 'The name %s could not be found.', 'liberonda-forms' ), $host ) );
		}
		foreach ( $ips as $ip ) {
			if ( ! self::is_public( $ip ) ) {
				return self::closed( $host );
			}
		}
		return $ips;
	}

	private static function refused( $text ) {
		return new \WP_Error( 'liberonda_forms_service_address', $text );
	}

	private static function invalid() {
		return self::refused( __( 'This address is not valid. It begins with http:// or https:// and has no user name or password in it.', 'liberonda-forms' ) );
	}

	/** Says what the owner can do: the service is often his own. */
	private static function closed( $host ) {
		return self::refused(
			sprintf(
				/* translators: 1: name of a host, 2: name of a filter, 3: web address. */
				__( '%1$s is on this server or in a private network. Liberonda Forms does not send there by itself, so that nobody can use a form to reach what is inside. If the program is yours, allow it with the filter %2$s. An example: %3$s', 'liberonda-forms' ),
				$host,
				'liberonda_forms_allow_private_hosts',
				self::DOCS
			)
		);
	}

	/** What WordPress refuses though the host is fine: another port, or an address that is none. */
	private static function unasked( $url ) {
		$port = (int) wp_parse_url( $url, PHP_URL_PORT );
		if ( ! $port || ! preg_match( '~^https?://[^/@]+(?:[/?#]|$)~i', $url ) || in_array( $port, array_merge( array( 80, 443, 8080 ), Http::PORTS ), true ) ) {
			return self::invalid();
		}
		return self::refused(
			sprintf(
				/* translators: 1: number of a port, 2: name of a filter, 3: web address. */
				__( 'Liberonda Forms does not send to port %1$d by itself: it is not a usual one for web services. If the program is yours, allow its host with the filter %2$s. An example: %3$s', 'liberonda-forms' ),
				$port,
				'liberonda_forms_allow_private_hosts',
				self::DOCS
			)
		);
	}

	/** The line that tells curl where a host is. */
	public static function pin( $url, array $ips, $version ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$port = (int) wp_parse_url( $url, PHP_URL_PORT );
		$port = $port ? $port : ( 0 === stripos( $url, 'https:' ) ? 443 : 80 );
		foreach ( $ips as $i => $ip ) {
			$ips[ $i ] = strpos( $ip, ':' ) ? "[$ip]" : $ip;
		}
		// Older versions take one address only.
		return "$host:$port:" . ( version_compare( $version, '7.59.0', '>=' ) ? implode( ',', $ips ) : $ips[0] );
	}

	/**
	 * Do a request inside the public internet.
	 *
	 * @param string   $url  Address.
	 * @param bool     $open Whether the owner lets it lead anywhere.
	 * @param callable $work Makes the request.
	 * @return mixed What $work returns.
	 */
	public static function guard( $url, $open, callable $work ) {
		$ips   = array();
		$check = static function ( $done, $args, $asked ) use ( $url, $open, &$ips ) {
			// Whoever answers in place of the network makes no connection to look after.
			if ( false !== $done || $asked !== $url ) {
				return $done;
			}
			$found = $open ? array() : self::check( $url );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			$ips = $found;
			return wp_http_validate_url( $url ) ? false : self::unasked( $url );
		};
		$pin   = static function ( $handle, $args, $asked ) use ( $url, &$ips ) {
			if ( $ips && wp_parse_url( $asked, PHP_URL_HOST ) === wp_parse_url( $url, PHP_URL_HOST ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions
				curl_setopt( $handle, CURLOPT_RESOLVE, array( self::pin( $url, $ips, curl_version()['version'] ) ) );
			}
		};
		add_filter( 'pre_http_request', $check, PHP_INT_MAX, 3 );
		add_action( 'http_api_curl', $pin, PHP_INT_MAX, 3 );
		try {
			return $work();
		} finally {
			remove_filter( 'pre_http_request', $check, PHP_INT_MAX );
			remove_action( 'http_api_curl', $pin, PHP_INT_MAX );
		}
	}
}
