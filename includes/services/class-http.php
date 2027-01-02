<?php
/**
 * Requests to outside services.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

defined( 'ABSPATH' ) || exit;

/**
 * One door for everything that leaves the site: no private addresses, no silent redirects, a
 * time limit, and errors a person can read.
 *
 * @internal
 */
class Http {

	const TIMEOUT = 15;

	/** Ports besides 80, 443 and 8080: n8n answers on 5678. */
	const PORTS = array( 5678, 8443 );

	/** @var array[]|null What was sent and answered, while somebody is watching a test. */
	private static $watched = null;

	/** Do something and tell what was sent meanwhile: { result, requests }. */
	public static function watch( callable $work ) {
		self::$watched = array();
		try {
			$result = $work();
			return array(
				'result'   => $result,
				'requests' => self::$watched,
			);
		} finally {
			self::$watched = null;
		}
	}

	/**
	 * Send a request.
	 *
	 * @param string $method GET, POST, PUT, PATCH or DELETE.
	 * @param string $url    Address.
	 * @param array  $args   { headers, query, json, form, body, timeout }.
	 * @return array|\WP_Error { status, headers, body, data }. An error says in its data whether
	 *                         trying again can help, and carries the status and the answer.
	 */
	public static function send( $method, $url, array $args = array() ) {
		if ( ! empty( $args['query'] ) ) {
			$url .= ( strpos( $url, '?' ) ? '&' : '?' ) . self::query( $args['query'] );
		}
		$headers = ( isset( $args['headers'] ) ? $args['headers'] : array() ) + array( 'Accept' => 'application/json' );
		$body    = null;
		if ( isset( $args['json'] ) ) {
			$body                    = is_string( $args['json'] ) ? $args['json'] : wp_json_encode( $args['json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$headers['Content-Type'] = isset( $headers['Content-Type'] ) ? $headers['Content-Type'] : 'application/json; charset=utf-8';
		} elseif ( isset( $args['form'] ) ) {
			$body                    = is_string( $args['form'] ) ? $args['form'] : self::query( $args['form'] );
			$headers['Content-Type'] = 'application/x-www-form-urlencoded; charset=utf-8';
		} elseif ( isset( $args['body'] ) ) {
			$body = $args['body'];
		}
		$response = self::raw(
			$url,
			array(
				'method'      => $method,
				'timeout'     => isset( $args['timeout'] ) ? $args['timeout'] : self::TIMEOUT,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => $body,
				// The version of the plugin and the address of the site are nobody's business.
				'user-agent'  => 'Liberonda Forms for WordPress',
			)
		);
		if ( null !== self::$watched ) {
			$error           = is_wp_error( $response );
			self::$watched[] = array(
				'method' => $method,
				'url'    => Vault::clean( $url ),
				'body'   => is_string( $body ) && preg_match( '//u', $body ) ? \Liberonda\Forms\Entries::cut( Vault::clean( $body ), 4000 ) : ( null === $body ? '' : size_format( strlen( $body ) ) ),
				'status' => $error ? 0 : (int) wp_remote_retrieve_response_code( $response ),
				'answer' => \Liberonda\Forms\Entries::cut( Vault::clean( $error ? $response->get_error_message() : wp_check_invalid_utf8( wp_remote_retrieve_body( $response ), true ) ), 4000 ),
			);
		}
		if ( is_wp_error( $response ) ) {
			$blocked = 'liberonda_forms_service_address' === $response->get_error_code();
			return new \WP_Error(
				$blocked ? 'liberonda_forms_service_address' : 'liberonda_forms_service_unreachable',
				/* translators: %s: error message. */
				$blocked ? $response->get_error_message() : sprintf( __( 'The service cannot be reached: %s', 'liberonda-forms' ), $response->get_error_message() ),
				array( 'retry' => ! $blocked )
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$text   = (string) wp_remote_retrieve_body( $response );
		$data   = json_decode( $text, true );
		$out    = array(
			'status'  => $status,
			'headers' => wp_remote_retrieve_headers( $response ),
			'body'    => $text,
			'data'    => is_array( $data ) ? $data : array(),
		);
		return $status >= 200 && $status < 300 ? $out : self::refused( $out );
	}

	/** The request itself, kept inside the public internet unless the site says otherwise. */
	private static function raw( $url, array $args ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		/**
		 * Whether requests may go to a private address, such as an n8n of the local network.
		 *
		 * @param bool   $allowed False.
		 * @param string $host    Host.
		 * @param string $url     Whole address.
		 */
		$private  = (bool) \Liberonda\Forms\Submission::filtered( 'liberonda_forms_allow_private_hosts', false, $host, $url );
		$external = static function ( $is, $asked ) use ( $private, $host ) {
			return $is || ( $private && strtolower( $asked ) === strtolower( $host ) );
		};
		$port     = (int) wp_parse_url( $url, PHP_URL_PORT );
		$ports    = static function ( $list ) use ( $private, $port ) {
			return array_merge( (array) $list, self::PORTS, $private && $port ? array( $port ) : array() );
		};
		add_filter( 'http_request_host_is_external', $external, 10, 2 );
		add_filter( 'http_allowed_safe_ports', $ports );
		try {
			return Address::guard(
				$url,
				$private,
				static function () use ( $url, $args ) {
					return wp_safe_remote_request( $url, $args );
				}
			);
		} finally {
			remove_filter( 'http_request_host_is_external', $external, 10 );
			remove_filter( 'http_allowed_safe_ports', $ports );
		}
	}

	/** Lists become name=a&name=b only where the name says so ("name[]"). */
	public static function query( array $values ) {
		$out = array();
		foreach ( $values as $name => $value ) {
			foreach ( is_array( $value ) ? $value : array( $value ) as $one ) {
				if ( null !== $one ) {
					$out[] = rawurlencode( $name ) . '=' . rawurlencode( is_bool( $one ) ? ( $one ? 'true' : 'false' ) : (string) $one );
				}
			}
		}
		return implode( '&', $out );
	}

	private static function refused( array $answer ) {
		$status = $answer['status'];
		$said   = self::message( $answer['data'] );
		if ( '' === $said && false === stripos( $answer['body'], '<html' ) ) {
			$said = trim( wp_strip_all_tags( $answer['body'] ) );
		}
		$said = \Liberonda\Forms\Entries::cut( Vault::clean( $said ), 300 );
		if ( 401 === $status || 403 === $status ) {
			$code = 'liberonda_forms_service_auth';
			$text = __( 'The service did not accept the key, or the key may not do this.', 'liberonda-forms' );
		} elseif ( $status >= 300 && $status < 400 ) {
			$code = 'liberonda_forms_service_moved';
			$text = __( 'The address answers with a redirect. Use the address it leads to.', 'liberonda-forms' );
		} elseif ( 429 === $status ) {
			$code = 'liberonda_forms_service_busy';
			$text = __( 'The service asks to slow down.', 'liberonda-forms' );
		} elseif ( $status >= 500 ) {
			$code = 'liberonda_forms_service_down';
			/* translators: %d: HTTP status. */
			$text = sprintf( __( 'The service has a problem of its own (%d).', 'liberonda-forms' ), $status );
		} else {
			$code = 'liberonda_forms_service_refused';
			/* translators: %d: HTTP status. */
			$text = sprintf( __( 'The service refused the request (%d).', 'liberonda-forms' ), $status );
		}
		return new \WP_Error(
			$code,
			trim( $text . ' ' . $said ),
			array(
				'retry'  => 429 === $status || $status >= 500 || 408 === $status,
				'http'   => $status,
				'answer' => $answer['data'],
			)
		);
	}

	/** The words of an error, wherever a service puts them. */
	private static function message( $data, $depth = 0 ) {
		if ( is_string( $data ) ) {
			return $data;
		}
		if ( ! is_array( $data ) || $depth > 4 ) {
			return '';
		}
		foreach ( array( 'error_description', 'message', 'detail', 'description', 'title', 'error_message', 'Message', 'errorMessages', 'errors', 'error', 'reason' ) as $key ) {
			if ( ! empty( $data[ $key ] ) ) {
				$text = self::message( $data[ $key ], $depth + 1 );
				// "The given data was invalid." alone helps nobody.
				$more = 'errors' !== $key && ! empty( $data['errors'] ) ? self::message( $data['errors'], $depth + 1 ) : '';
				if ( '' !== $text ) {
					return '' !== $more && $more !== $text ? $text . ' ' . $more : $text;
				}
			}
		}
		$parts = array();
		foreach ( array_slice( $data, 0, 5, true ) as $key => $value ) {
			$text = self::message( $value, $depth + 1 );
			if ( '' !== $text && $depth > 0 ) {
				$parts[] = is_string( $key ) && is_array( $value ) ? $key . ': ' . $text : $text;
			}
		}
		return implode( ' ', array_unique( $parts ) );
	}

	/** Value of a Basic authorisation header. */
	public static function basic( $user, $password = '' ) {
		return 'Basic ' . base64_encode( $user . ':' . $password ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/**
	 * Body of a multipart request.
	 *
	 * @param array[] $parts   { name, type, value, filename }.
	 * @param string  $subtype form-data or related.
	 * @return array { body, type }.
	 */
	public static function multipart( array $parts, $subtype = 'form-data' ) {
		$line = 'lbf' . wp_generate_password( 24, false );
		$body = '';
		foreach ( $parts as $part ) {
			$body .= "--$line\r\n";
			if ( isset( $part['name'] ) ) {
				$body .= 'Content-Disposition: form-data; name="' . $part['name'] . '"' . ( isset( $part['filename'] ) ? '; filename="' . str_replace( array( '"', "\r", "\n" ), '_', $part['filename'] ) . '"' : '' ) . "\r\n";
			}
			$body .= isset( $part['type'] ) ? "Content-Type: {$part['type']}\r\n" : '';
			$body .= "\r\n{$part['value']}\r\n";
		}
		return array(
			'body' => $body . "--$line--\r\n",
			'type' => "multipart/$subtype; boundary=$line",
		);
	}
}
