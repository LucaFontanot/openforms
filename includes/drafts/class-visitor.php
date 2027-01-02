<?php
/**
 * Routes the script of a form uses to keep its answers.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Drafts;

use Liberonda\Forms\Forms;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Open to everybody, as the pages are. The token travels in the body, never in an address.
 *
 * @internal
 */
class Visitor {

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** Register the routes. */
	public static function routes() {
		// Public: visitors keep their unfinished answers. A draft is opened only with its secret token; sending links is rate limited.
		foreach ( array( '' => 'save', '/mail' => 'mail', '/open' => 'open', '/drop' => 'drop' ) as $path => $method ) {
			Rest::route( '/draft/(?P<form>\d{1,10})' . $path, 'POST', array( self::class, $method ), Rest::ANYONE );
		}
	}

	private static function respond( array $data, $status = 200 ) {
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
		return $response;
	}

	/** Runs the work in the language of the form on the page, and gives its answer or its error. */
	private static function answer( \WP_REST_Request $request, callable $work ) {
		$post = (array) $request->get_body_params();
		$id   = (int) $request['form'];
		$doc  = Forms::published( $id );
		$lang = isset( $post['liberonda_forms_lang'] ) && is_string( $post['liberonda_forms_lang'] ) ? $post['liberonda_forms_lang'] : '';
		return Languages::in(
			$doc ? Languages::pick( $doc, $lang ) : get_locale(),
			static function () use ( $id, $post, $work, $lang ) {
				$out = $work( $id, $post, $lang );
				if ( ! is_wp_error( $out ) ) {
					return self::respond( array( 'status' => 'ok' ) + $out );
				}
				$data = $out->get_error_data();
				return self::respond(
					array(
						'status'  => 'error',
						'code'    => $out->get_error_code(),
						'message' => $out->get_error_message(),
					),
					isset( $data['status'] ) ? $data['status'] : 400
				);
			}
		);
	}

	private static function token( array $post ) {
		return isset( $post['liberonda_forms_draft_token'] ) ? $post['liberonda_forms_draft_token'] : '';
	}

	/** POST draft/{form}: the answers of the form, with "liberonda_forms_draft" = save (the person) or keep (the script). */
	public static function save( \WP_REST_Request $request ) {
		return self::answer(
			$request,
			static function ( $id, array $post ) {
				$done = Saving::save( $id, $post, isset( $post['liberonda_forms_draft'] ) && 'save' === $post['liberonda_forms_draft'] );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				return array(
					'kept'  => 'saved' === $done['status'],
					'token' => $done['token'],
					'until' => $done['row'] ? Saving::until( $done['row'] ) : '',
					'link'  => $done['row'] ? Saving::link( $done['row'], $done['token'] ) : '',
				);
			}
		);
	}

	/** POST draft/{form}/mail: the link, to "email". */
	public static function mail( \WP_REST_Request $request ) {
		return self::answer(
			$request,
			static function ( $id, array $post ) {
				$done = Saving::mail( $id, self::token( $post ), isset( $post['email'] ) ? $post['email'] : '' );
				return is_wp_error( $done ) ? $done : array( 'message' => self::on_its_way() );
			}
		);
	}

	/** What is said for every address. */
	public static function on_its_way(): string {
		return __( 'Done. If the address is right, the link arrives in a few minutes.', 'liberonda-forms' );
	}

	/** POST draft/{form}/open: the answers of a token. */
	public static function open( \WP_REST_Request $request ) {
		return self::answer(
			$request,
			static function ( $id, array $post, $lang ) {
				$done = Saving::open( $id, self::token( $post ), $lang );
				return is_wp_error( $done ) ? $done : array(
					'answers' => (object) $done['answers'],
					'page'    => $done['page'],
					'notes'   => $done['notes'],
					'until'   => Saving::until( $done['row'] ),
				);
			}
		);
	}

	/** POST draft/{form}/drop: deletes what was kept. */
	public static function drop( \WP_REST_Request $request ) {
		return self::answer(
			$request,
			static function ( $id, array $post ) {
				$done = Saving::drop( $id, self::token( $post ) );
				return is_wp_error( $done ) ? $done : array();
			}
		);
	}
}
