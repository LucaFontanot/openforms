<?php
/**
 * Registration of REST routes.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * REST helper.
 */
class Rest {

	const NS = 'liberonda-forms/v1';

	/**
	 * Adds a route. Call it on rest_api_init.
	 *
	 * @param string          $path       Path after liberonda-forms/v1, such as "/admin/forms".
	 * @param string          $methods    Methods, such as "GET" or "PUT, PATCH".
	 * @param callable        $callback   Gets the WP_REST_Request.
	 * @param string|callable $capability Capability needed, a permission callback, or "" for everyone.
	 * @param array           $args       Route arguments.
	 */
	public static function route( $path, $methods, $callback, $capability, array $args = array() ) {
		if ( '' === $capability ) {
			$permission = '__return_true';
		} elseif ( is_string( $capability ) ) {
			$permission = static function () use ( $capability ) {
				return current_user_can( $capability );
			};
		} else {
			$permission = $capability;
		}
		register_rest_route(
			self::NS,
			$path,
			array(
				'methods'             => $methods,
				'callback'            => $callback,
				'permission_callback' => $permission,
				'args'                => $args,
			)
		);
	}

	/**
	 * An error answer.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @param array  $data    More data.
	 * @return \WP_Error
	 */
	public static function error( $code, $message, $status = 400, array $data = array() ) {
		return new \WP_Error( $code, $message, array( 'status' => $status ) + $data );
	}
}
