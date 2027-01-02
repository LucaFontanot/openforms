<?php
/**
 * Panel routes of the services: details, tests, live lists, runs, signing in, captcha.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

use Liberonda\Forms\Captcha\Captcha;
use Liberonda\Forms\Integrations;
use Liberonda\Forms\Rest;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * Who builds forms may look at lists and send tests; keys belong to who manages the settings.
 *
 * @internal
 */
class Rest_Services {

	/** Tests one person may make in an hour, all services together. */
	const TESTS = 60;

	/** Register the routes. */
	public static function routes() {
		$one   = '/admin/integrations/(?P<id>[a-z][a-z0-9_-]{0,63})';
		$forms = 'liberonda_forms_manage_forms';
		$keys  = 'liberonda_forms_manage_settings';
		Rest::route( $one, 'GET', array( self::class, 'show' ), $forms );
		Rest::route( $one . '/choices', 'POST', array( self::class, 'choices' ), $forms );
		Rest::route( $one . '/test', 'POST', array( self::class, 'test' ), $keys );
		Rest::route( $one . '/settings', 'DELETE', array( self::class, 'disconnect' ), $keys );
		Rest::route( $one . '/start', 'POST', array( self::class, 'start' ), $keys );
		Rest::route( $one . '/runs', 'GET', array( self::class, 'runs' ), 'liberonda_forms_read_entries' );
		Rest::route( $one . '/retry', 'POST', array( self::class, 'retry' ), 'liberonda_forms_read_entries' );
		Rest::route( '/admin/forms/(?P<id>\d+)/integrations/test', 'POST', array( self::class, 'try_feed' ), $forms );
		Rest::route( '/admin/captcha', 'GET', array( Captcha::class, 'panel_data' ), $forms );
		Rest::route( '/admin/captcha', 'PUT', array( self::class, 'save_captcha' ), $keys );
		// Services send the owner back here after signing in. It only leads on to the panel.
		Rest::route( '/connected', 'GET', array( OAuth::class, 'pass_on' ), Rest::ANYONE );
	}

	/** What the list of the panel shows of a service, on top of Integrations::describe(). */
	public static function summary( Connection $service ) {
		$about = $service->about();
		return array(
			'kind'     => $service::KIND,
			'category' => $about['category'],
			'health'   => $service->health(),
			'trouble'  => $service->trouble(),
			'account'  => (string) $service->state( 'account' ),
			'tested'   => (int) $service->state( 'tested' ),
		);
	}

	private static function service( \WP_REST_Request $request ) {
		$service = Library::find( $request['id'] );
		return $service instanceof Connection ? $service : Rest::error( 'liberonda_forms_not_found', __( 'Not found.', 'liberonda-forms' ), 404 );
	}

	/** GET admin/integrations/{id}. */
	public static function show( \WP_REST_Request $request ) {
		$service = Library::find( $request['id'] );
		if ( ! $service ) {
			return Rest::error( 'liberonda_forms_not_found', __( 'Not found.', 'liberonda-forms' ), 404 );
		}
		$out = Integrations::describe( $service );
		if ( $service instanceof Connection ) {
			$about = $service->about();
			$out  += array(
				'steps' => $about['steps'],
				'link'  => $about['link'],
			);
		}
		if ( $service instanceof Service ) {
			$out['actions'] = array();
			foreach ( $service->actions() as $id => $action ) {
				$fields = array_map( array( self::class, 'field' ), $action['fields'] );
				$more   = isset( $action['more'] ) ? $action['more'] : null;
				if ( $more && isset( $more['when'] ) ) {
					$more['when'] = (object) $more['when'];
				}
				$out['actions'][] = array(
					'id'     => (string) $id,
					'label'  => $action['label'],
					'fields' => $fields,
					'more'   => $more,
				);
			}
			$out['outside'] = $service->outside();
			$out['forms']   = array();
			foreach ( Runner::forms( $service->id() ) as $id => $title ) {
				$out['forms'][] = array(
					'id'    => (int) $id,
					'title' => (string) $title,
				);
			}
		}
		if ( $service instanceof \Liberonda\Forms\Payments\Gateway ) {
			$out['copies'] = $service->copies();
		}
		if ( $service instanceof OAuth ) {
			$out['oauth'] = array(
				'callback' => OAuth::callback(),
				'has_app'  => $service->has_app(),
				'signed'   => $service->configured(),
			);
		}
		if ( $service instanceof Google ) {
			$out['robot'] = $service->robot();
		}
		return $out;
	}

	/** Choices as a list: an object loses its order when the names are numbers. */
	private static function field( array $field ) {
		if ( isset( $field['choices'] ) ) {
			$list = array();
			foreach ( $field['choices'] as $value => $label ) {
				$list[] = array(
					'value' => (string) $value,
					'label' => $label,
				);
			}
			$field['choices'] = $list;
		}
		if ( isset( $field['when'] ) ) {
			$field['when'] = (object) $field['when'];
		}
		return $field;
	}

	/** POST admin/integrations/{id}/choices: { source, values, fresh }. */
	public static function choices( \WP_REST_Request $request ) {
		$service = self::service( $request );
		if ( is_wp_error( $service ) || ! $service instanceof Service ) {
			return is_wp_error( $service ) ? $service : array();
		}
		if ( ! $service->configured() ) {
			return Rest::error( 'liberonda_forms_not_connected', __( 'This integration is not connected yet.', 'liberonda-forms' ), 409 );
		}
		$source = (string) $request->get_param( 'source' );
		$values = $request->get_param( 'values' );
		$list   = Library::choices( $service, $source, is_array( $values ) ? $values : array(), (bool) $request->get_param( 'fresh' ) );
		return is_wp_error( $list ) ? $list : array( 'items' => $list );
	}

	/** POST admin/integrations/{id}/test. */
	public static function test( \WP_REST_Request $request ) {
		$service = self::service( $request );
		if ( is_wp_error( $service ) ) {
			return $service;
		}
		if ( ! $service->configured() ) {
			return Rest::error( 'liberonda_forms_not_connected', __( 'Fill in the required settings and save them first.', 'liberonda-forms' ), 409 );
		}
		$account = Library::check( $service );
		return is_wp_error( $account ) ? $account : array( 'account' => $account ) + self::show( $request );
	}

	/** DELETE admin/integrations/{id}/settings. */
	public static function disconnect( \WP_REST_Request $request ) {
		$service = self::service( $request );
		if ( is_wp_error( $service ) ) {
			return $service;
		}
		$service->disconnect();
		return self::show( $request );
	}

	/** POST admin/integrations/{id}/start: where the owner signs in. */
	public static function start( \WP_REST_Request $request ) {
		$service = self::service( $request );
		if ( is_wp_error( $service ) || ! $service instanceof OAuth || ! $service->has_app() ) {
			return is_wp_error( $service ) ? $service : Rest::error( 'liberonda_forms_no_app', __( 'Enter the client ID and the client secret and save them first.', 'liberonda-forms' ), 409 );
		}
		return array( 'url' => $service->start() );
	}

	/** GET admin/integrations/{id}/runs. */
	public static function runs( \WP_REST_Request $request ) {
		return array( 'runs' => Runner::recent( $request['id'] ) );
	}

	/** POST admin/integrations/{id}/retry: every failed run of the last 30 days. */
	public static function retry( \WP_REST_Request $request ) {
		return array( 'started' => Runner::retry_all( $request['id'] ) ) + self::runs( $request );
	}

	/** POST admin/forms/{id}/integrations/test: { doc, service, feed }. The form need not be saved. */
	public static function try_feed( \WP_REST_Request $request ) {
		$service = Integrations::get( $request->get_param( 'service' ) );
		$doc     = $request->get_param( 'doc' );
		if ( ! $service instanceof Service || ! is_array( $doc ) || ! is_array( $request->get_param( 'feed' ) ) ) {
			return Rest::error( 'liberonda_forms_not_found', __( 'Not found.', 'liberonda-forms' ), 404 );
		}
		if ( ! $service->configured() ) {
			return Rest::error( 'liberonda_forms_not_connected', __( 'This integration is not connected yet.', 'liberonda-forms' ), 409 );
		}
		// A test is the real thing: texts cost money, and an outside service gets a request.
		if ( ! Counter::attempt( 'try' . get_current_user_id(), self::TESTS ) ) {
			return Rest::error( 'liberonda_forms_too_many_tests', __( 'That was a lot of tests. Try again in an hour.', 'liberonda-forms' ), 429 );
		}
		$form = (int) $request['id'];
		$doc  = Schema::sanitize( $doc );
		$feed = Feeds::clean( array( $request->get_param( 'feed' ) ), $service )[0];

		$doc['id'] = $form;
		$entry     = Runner::sample( $doc, $form );
		$seen      = Http::watch(
			static function () use ( $service, $entry, $doc, $feed ) {
				return Library::guarded(
					static function () use ( $service, $entry, $doc, $feed ) {
						return Feeds::deliver( $service, $entry, $doc, $feed, true );
					}
				);
			}
		);
		$result    = $seen['result'];
		$requests  = array();
		foreach ( $seen['requests'] as $one ) {
			foreach ( array( 'url', 'body', 'answer' ) as $part ) {
				$one[ $part ] = \Liberonda\Forms\Redactor::redact( (string) $one[ $part ], $service->hidden() );
			}
			$requests[] = $one;
		}
		$ok = ! is_wp_error( $result );
		return array(
			'ok'       => $ok,
			'message'  => $ok ? ( is_string( $result ) ? Library::clean_error( $service, $result ) : __( 'The service accepted the test.', 'liberonda-forms' ) ) : Library::clean_error( $service, $result->get_error_message() ),
			'requests' => $requests,
			'refused'  => Feeds::refusal( $feed, $entry, $doc ),
		);
	}

	/** PUT admin/captcha. */
	public static function save_captcha( \WP_REST_Request $request ) {
		Captcha::save_site( array_intersect_key( (array) $request->get_json_params(), Captcha::site() ) );
		return Captcha::panel_data();
	}
}
