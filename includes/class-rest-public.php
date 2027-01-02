<?php
/**
 * Routes used by the script of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Open to everybody, as the pages are; nothing here acts in the name of a user.
 */
class Rest_Public {

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** Register the routes. */
	public static function routes() {
		// Public: visitors send messages. Tokens, validation, anti-bot and rate limits stand in for a nonce.
		Rest::route( '/token/(?P<form>\d{1,10})', 'GET', array( self::class, 'token' ), Rest::ANYONE );
		Rest::route( '/submit/(?P<form>\d{1,10})', 'POST', array( self::class, 'submit' ), Rest::ANYONE );
		Rest::route( '/copy', 'POST', array( self::class, 'copy' ), Rest::ANYONE );
		Rest::route( '/queue', 'POST', array( self::class, 'queue' ), Rest::ANYONE );
	}

	private static function respond( array $data, $status = 200 ) {
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
		return $response;
	}

	/** GET token/{form}. */
	public static function token( \WP_REST_Request $request ) {
		$form = (int) $request['form'];
		if ( ! Forms::published( $form ) ) {
			return self::respond(
				array(
					'status'  => 'error',
					'message' => __( 'This form is not available.', 'liberonda-forms' ),
				),
				404
			);
		}
		return self::respond( array( 'token' => Submission::token( $form ) ) );
	}

	/** POST submit/{form}. */
	public static function submit( \WP_REST_Request $request ) {
		// Files come before, unless their own script did not load.
		$post           = Uploads::receive( (int) $request['form'], (array) $request->get_body_params(), $request->get_file_params() );
		$meta           = Submission::meta( true, $post );
		$meta['user_id'] = self::user();
		$result         = Submission::process( (int) $request['form'], $post, $meta );
		unset( $result['_entry'], $result['_confirmation'] );
		if ( ! empty( $result['queue'] ) ) {
			After_Response::expect_ping();
		}
		return self::respond( $result, Submission::http_status() );
	}

	/**
	 * The logged-in person, to find their entries later. The REST API ignores the
	 * cookie without a nonce, and cached pages have none, so only same-site requests count.
	 */
	private static function user() {
		// With a nonce WordPress has already said who it is.
		return get_current_user_id() ? get_current_user_id() : After\Origin::user();
	}

	/**
	 * POST queue: sends what waits, for sites where WP-Cron does not run. It takes nothing,
	 * says nothing, and does something only when due, at most once in 10 seconds for the site.
	 */
	public static function queue() {
		if ( ! get_transient( 'liberonda_forms_queue_ran' ) && Mail_Cron::due() ) {
			set_transient( 'liberonda_forms_queue_ran', 1, 10 );
			Mail_Cron::work();
		}
		return new \WP_REST_Response( null, 204 );
	}

	/** POST copy: ask for the copy again. */
	public static function copy( \WP_REST_Request $request ) {
		$token = $request->get_param( 'copy' );
		$data  = is_string( $token ) && strlen( $token ) < 1000 ? Settings::unsign( 'copy', $token ) : null;
		$entry = $data ? Entries::get( (int) $data['e'] ) : null;
		if ( ! $entry || in_array( $entry['status'], array( 'spam', 'trash' ), true ) ) {
			return self::respond(
				array(
					'status'  => 'error',
					'message' => __( 'The copy can no longer be sent.', 'liberonda-forms' ),
				),
				403
			);
		}
		$doc  = Entries::doc( $entry );
		$meta = Submission::meta( true, array() );
		return Languages::in(
			$entry['lang'],
			function () use ( $entry, $doc, $meta ) {
				if ( ! Copy::request( $entry, $doc, $meta['ip'] ) ) {
					return self::respond(
						array(
							'status'  => 'error',
							'message' => __( 'Too many copies were asked for. Please try again later.', 'liberonda-forms' ),
						),
						429
					);
				}
				return self::respond(
					array(
						'status'  => 'ok',
						'message' => __( 'The copy is on its way.', 'liberonda-forms' ),
					)
				);
			}
		);
	}
}
