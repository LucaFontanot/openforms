<?php
/**
 * Signature of requests to Amazon S3 and to storage that speaks its language.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Signature version 4, as described in the documentation of Amazon S3.
 *
 * @internal
 */
class Aws_Signature {

	/**
	 * Headers of a signed request.
	 *
	 * @param string $method  Method.
	 * @param string $url     Address; its path must be encoded already.
	 * @param string $payload Body.
	 * @param array  $who     { key, secret, region, service }.
	 * @param array  $headers More headers to sign.
	 * @param int    $now     Time, for the tests.
	 */
	public static function headers( $method, $url, $payload, array $who, array $headers = array(), $now = 0 ) {
		$now    = $now ? $now : time();
		$parts  = wp_parse_url( $url );
		$stamp  = gmdate( 'Ymd\THis\Z', $now );
		$day    = substr( $stamp, 0, 8 );
		$hash   = hash( 'sha256', $payload );
		$signed = array_change_key_case( $headers ) + array(
			'host'                 => $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ),
			'x-amz-content-sha256' => $hash,
			'x-amz-date'           => $stamp,
		);
		ksort( $signed );
		$lines = '';
		foreach ( $signed as $name => $value ) {
			$lines .= $name . ':' . trim( preg_replace( '/\s+/', ' ', $value ) ) . "\n";
		}
		$names = implode( ';', array_keys( $signed ) );
		$query = array();
		foreach ( isset( $parts['query'] ) ? explode( '&', $parts['query'] ) : array() as $pair ) {
			$query[] = false === strpos( $pair, '=' ) ? $pair . '=' : $pair;
		}
		sort( $query );
		$request = implode( "\n", array( $method, isset( $parts['path'] ) ? $parts['path'] : '/', implode( '&', $query ), $lines, $names, $hash ) );
		$scope   = "$day/{$who['region']}/{$who['service']}/aws4_request";
		$text    = "AWS4-HMAC-SHA256\n$stamp\n$scope\n" . hash( 'sha256', $request );
		$key     = 'AWS4' . $who['secret'];
		foreach ( array( $day, $who['region'], $who['service'], 'aws4_request' ) as $step ) {
			$key = hash_hmac( 'sha256', $step, $key, true );
		}
		// WordPress sets the host itself.
		unset( $signed['host'] );
		return $signed + array( 'authorization' => "AWS4-HMAC-SHA256 Credential={$who['key']}/$scope, SignedHeaders=$names, Signature=" . hash_hmac( 'sha256', $text, $key ) );
	}
}
