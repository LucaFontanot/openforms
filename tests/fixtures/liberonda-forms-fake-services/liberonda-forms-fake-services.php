<?php
/**
 * Invented services for tests/e2e/integrations.spec.js, copied to mu-plugins by it: no request
 * leaves the site. What was asked is kept in the option liberonda_forms_fake_services.
 *
 * @package Liberonda\Forms
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'pre_http_request',
	static function ( $done, $args, $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$say  = static function ( $body, $status = 200 ) use ( $args, $url ) {
			$asked   = (array) get_option( 'liberonda_forms_fake_services', array() );
			$asked[] = array(
				'method' => $args['method'],
				'url'    => $url,
				'body'   => is_string( $args['body'] ) ? $args['body'] : wp_json_encode( $args['body'] ),
			);
			update_option( 'liberonda_forms_fake_services', array_slice( $asked, -50 ), false );
			return array(
				'response' => array(
					'code'    => $status,
					'message' => '',
				),
				'headers'  => array(),
				'body'     => wp_json_encode( $body ),
				'cookies'  => array(),
				'filename' => null,
			);
		};
		if ( 'hooks.lbf.example' === $host ) {
			return false !== strpos( $url, 'broken' ) ? $say( array( 'message' => 'Out of order' ), 410 ) : $say( array( 'received' => true ) );
		}
		if ( 'api.mailchimp.com' === $host ) {
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			if ( false !== strpos( $path, 'merge-fields' ) ) {
				return $say( array( 'merge_fields' => array( array( 'tag' => 'FNAME', 'name' => 'First name' ), array( 'tag' => 'COMPANY', 'name' => 'Company' ) ) ) );
			}
			if ( preg_match( '~/lists$~', $path ) ) {
				return $say( array( 'lists' => array( array( 'id' => 'abc', 'name' => 'Newsletter' ) ) ) );
			}
			return $say( array( 'id' => '1', 'account_name' => 'Test account', 'health_status' => 'ok', 'tags' => array(), 'categories' => array() ) );
		}
		if ( 'challenges.cloudflare.com' === $host ) {
			return $say( array( 'success' => false !== strpos( wp_json_encode( $args['body'] ), 'good-token' ), 'error-codes' => array( 'invalid-input-response' ) ) );
		}
		return $done;
	},
	10,
	3
);
