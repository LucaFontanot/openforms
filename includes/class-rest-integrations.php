<?php
/**
 * Panel routes of the integrations, of their runs on an entry and of the history of a form.
 *
 * @package OpenForms
 */

namespace OpenForms;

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
		Rest::route( '/admin/integrations', 'GET', array( self::class, 'index' ), 'opf_manage_forms' );
		Rest::route( $one, 'GET', array( self::class, 'show' ), 'opf_manage_settings' );
		Rest::route( $one, 'PUT', array( self::class, 'save' ), 'opf_manage_settings' );
		$runs = '/admin/entries/(?P<id>\d+)/integrations';
		Rest::route( $runs, 'GET', array( self::class, 'runs' ), 'opf_read_entries' );
		Rest::route( $runs . '/(?P<integration>[a-z][a-z0-9_-]{0,63})/retry', 'POST', array( self::class, 'retry' ), 'opf_read_entries' );
		Rest::route( '/admin/forms/(?P<id>\d+)/history', 'GET', array( self::class, 'history' ), 'opf_manage_forms' );
	}

	/** GET admin/integrations. */
	public static function index() {
		return array_values( array_map( array( Integrations::class, 'describe' ), Integrations::all() ) );
	}

	private static function missing() {
		return Rest::error( 'opf_not_found', __( 'Not found.', 'openforms' ), 404 );
	}

	/** GET admin/integrations/{id}/settings. */
	public static function show( \WP_REST_Request $request ) {
		$integration = Integrations::get( $request['id'] );
		if ( ! $integration ) {
			return self::missing();
		}
		$values = Integrations::site_values( $integration );
		$set    = array();
		foreach ( Integrations::describe( $integration )['site_settings'] as $item ) {
			if ( 'secret' === $item['type'] ) {
				$set[ $item['key'] ]    = '' !== (string) $values[ $item['key'] ];
				$values[ $item['key'] ] = '';
			}
		}
		return array(
			'values'     => (object) $values,
			'secret_set' => (object) $set,
		);
	}

	/** PUT admin/integrations/{id}/settings: { values }. */
	public static function save( \WP_REST_Request $request ) {
		$integration = Integrations::get( $request['id'] );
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
		if ( ! Entries::get( $id ) ) {
			return self::missing();
		}
		$runs = array();
		foreach ( Integrations::runs( $id ) as $run ) {
			$integration = Integrations::get( $run['integration'] );
			$name        = $integration ? Integrations::describe( $integration )['name'] : $run['integration'];
			$runs[]      = array( 'integration' => $run['integration'], 'name' => $name ) + $run;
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
