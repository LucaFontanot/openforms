<?php
/**
 * Routes of the restrictions.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Restrictions;

use Liberonda\Forms\After\Origin;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Rest;
use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * A cached page may be hours old, and is the same for everybody: the script asks how things are
 * now. The route tells a person only what the page would tell them.
 *
 * @internal
 */
class Live {

	/** Register the routes. */
	public static function routes() {
		// Public: whether the form is open and how many places are left, as the page itself shows.
		Rest::route( '/limits/(?P<form>\d{1,10})', 'GET', array( self::class, 'state' ), Rest::ANYONE );
		Rest::route( '/admin/limits/password', 'POST', array( self::class, 'password' ), 'liberonda_forms_manage_forms' );
		Rest::route( '/admin/entries/(?P<id>\d+)/place', 'POST', array( self::class, 'place' ), 'liberonda_forms_read_entries' );
	}

	/** GET limits/{form}. Whether a password is asked is no secret, and the page asks for it itself. */
	public static function state( \WP_REST_Request $request ) {
		$id  = (int) $request['form'];
		$doc = Forms::published( $id );
		if ( ! $doc ) {
			return self::respond( array( 'reason' => 'closed' ), 404 );
		}
		$who = array(
			'user_id' => get_current_user_id() ? get_current_user_id() : Origin::user(),
			'browser' => (string) $request->get_header( 'X-Liberonda-Forms-Browser' ),
			'ip'      => Counter::client_ip(),
		);

		return self::respond(
			Screen::in(
				$doc,
				$request['lang'],
				static function ( $local ) use ( $id, $who, $request ) {
					$state = Screen::state( $id, $local, $who );
					$out   = array(
						'reason' => $state['reason'],
						'now'    => Clock::now(),
					);
					if ( '' === $state['reason'] ) {
						return $out + array(
							'closes' => Screen::closes( $local ),
							'places' => (object) self::places( $id, $local ),
						);
					}
					$links = Group::of( $local )['links'];

					return $out + array(
						'at'    => $state['at'],
						'html'  => Screen::words( $id, $local, $state['reason'], $state['at'], absint( $request['page'] ) ),
						// Another form is drawn by the page, which has to be made again for that.
						'again' => isset( $links[ $state['reason'] ] ) && 'form' === $links[ $state['reason'] ]['to'],
					);
				}
			)
		);
	}

	/**
	 * What the script writes next to the choices.
	 *
	 * @param int   $id  Form.
	 * @param array $doc Document.
	 * @return array Field key => list of value, text, whether it can still be chosen.
	 */
	public static function places( $id, array $doc ): array {
		$out = array();
		foreach ( Places::shown( $id, $doc ) as $key => $values ) {
			foreach ( $values as $value => $one ) {
				$out[ $key ][] = array( (string) $value, Places::words( $one ), ! $one['full'] || $one['list'] );
			}
		}

		return $out;
	}

	private static function respond( array $data, $status = 200 ) {
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
		$response->header( 'Vary', 'Cookie, X-Liberonda-Forms-Browser' );

		return $response;
	}

	/** POST admin/limits/password: the form keeps only what comes back. */
	public static function password( \WP_REST_Request $request ) {
		$word = $request['password'];
		if ( ! is_string( $word ) || '' === trim( $word ) || strlen( $word ) > 1000 ) {
			return Rest::error( 'liberonda_forms_password', __( 'Write a password.', 'liberonda-forms' ) );
		}

		return array( 'hash' => Password::hash( $word ) );
	}

	/** POST admin/entries/{id}/place: a place from the waiting list. */
	public static function place( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! Entries::get( $id ) ) {
			return Rest::error( 'liberonda_forms_not_found', __( 'This entry does not exist any more.', 'liberonda-forms' ), 404 );
		}
		if ( ! Waiting::give( $id ) ) {
			return Rest::error( 'liberonda_forms_not_waiting', __( 'This entry is not on the waiting list.', 'liberonda-forms' ), 409 );
		}

		return array( 'done' => true );
	}
}
