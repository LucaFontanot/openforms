<?php
/**
 * Panel routes of the integrations, of their runs on an entry and of the history of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Captcha\Captcha;
use Liberonda\Forms\Services\Library;
use Liberonda\Forms\Services\Runner;

defined( 'ABSPATH' ) || exit;

/**
 * Secrets go in and never come back.
 *
 * @internal
 */
class Rest_Integrations {

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** Register the routes. */
	public static function routes() {
		$one = '/admin/integrations/(?P<id>[a-z][a-z0-9_-]{0,63})/settings';
		Rest::route( '/admin/integrations', 'GET', array( self::class, 'index' ), 'liberonda_forms_manage_forms' );
		Rest::route( $one, 'GET', array( self::class, 'show' ), 'liberonda_forms_manage_settings' );
		Rest::route( $one, 'PUT', array( self::class, 'save' ), 'liberonda_forms_manage_settings' );
		$runs = '/admin/entries/(?P<id>\d+)/integrations';
		Rest::route( $runs, 'GET', array( self::class, 'runs' ), 'liberonda_forms_read_entries' );
		Rest::route( $runs . '/(?P<integration>[a-z][a-z0-9_-]{0,63}(?::[a-z0-9]{1,20})?)/retry', 'POST', array( self::class, 'retry' ), 'liberonda_forms_read_entries' );
		Rest::route( '/admin/forms/(?P<id>\d+)/history', 'GET', array( self::class, 'history' ), 'liberonda_forms_manage_forms' );
	}

	/** GET admin/integrations. */
	public static function index() {
		Library::prime();
		$failed = Runner::failures();
		$out    = array();
		foreach ( Integrations::all() + Captcha::all() + \Liberonda\Forms\Payments\Gateways::all() as $id => $integration ) {
			$out[] = Integrations::describe( $integration ) + array( 'failed' => isset( $failed[ $id ] ) ? $failed[ $id ] : 0 );
		}
		return $out;
	}

	private static function missing() {
		return Rest::error( 'liberonda_forms_not_found', __( 'Not found.', 'liberonda-forms' ), 404 );
	}

	/** GET admin/integrations/{id}/settings. */
	public static function show( \WP_REST_Request $request ) {
		$integration = Library::find( $request['id'] );
		if ( ! $integration ) {
			return self::missing();
		}
		$values = Integrations::site_values( $integration );
		$set    = array();
		foreach ( Integrations::describe( $integration )['site_settings'] as $item ) {
			if ( 'secret' === $item['type'] ) {
				$set[ $item['key'] ]    = '' !== (string) $values[ $item['key'] ];
				$values[ $item['key'] ] = '';
			} elseif ( 'channels' === $item['type'] ) {
				foreach ( $values[ $item['key'] ] as $i => $channel ) {
					// Whoever knows such an address can use it: only its host is shown.
					$values[ $item['key'] ][ $i ]['host'] = (string) wp_parse_url( $channel['url'], PHP_URL_HOST );
					$values[ $item['key'] ][ $i ]['url']  = '';
				}
			}
		}
		return array(
			'values'     => (object) $values,
			'secret_set' => (object) $set,
		);
	}

	/** PUT admin/integrations/{id}/settings: { values }. */
	public static function save( \WP_REST_Request $request ) {
		$integration = Library::find( $request['id'] );
		if ( ! $integration ) {
			return self::missing();
		}
		$values = $request->get_param( 'values' );
		$values = is_array( $values ) ? $values : array();
		foreach ( Integrations::describe( $integration )['site_settings'] as $item ) {
			// The panel never has the stored secret, so an empty box means "as before"; null clears it.
			if ( 'secret' === $item['type'] && array_key_exists( $item['key'], $values ) && '' === $values[ $item['key'] ] ) {
				unset( $values[ $item['key'] ] );
			}
		}
		$saved = Integrations::save_site( $integration, $values );
		return is_wp_error( $saved ) ? $saved : self::show( $request );
	}

	/** GET admin/entries/{id}/integrations: { runs: [ { integration, name, status, attempts, last_error, next_at, done_at } ] }. */
	public static function runs( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		$entry = Entries::get( $id );
		if ( ! $entry ) {
			return self::missing();
		}
		$doc  = (array) Entries::doc( $entry );
		$runs = array();
		foreach ( Integrations::runs( $id ) as $run ) {
			$runs[] = array( 'integration' => $run['integration'], 'name' => Runner::label( $run['integration'], $doc ) ) + $run;
		}
		return array( 'runs' => $runs );
	}

	/** POST admin/entries/{id}/integrations/{integration}/retry: the runs as they are after it. */
	public static function retry( \WP_REST_Request $request ) {
		$done = Api\Integrations::retry( (int) $request['id'], $request['integration'] );
		return is_wp_error( $done ) ? $done : self::runs( $request );
	}

	/** GET admin/forms/{id}/history: what assistants changed, newest first. */
	public static function history( \WP_REST_Request $request ) {
		return Form_Log::read( (int) $request['id'] );
	}
}
