<?php
/**
 * Panel routes for forms, logic tester and settings.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Rest_Forms.
 */
class Rest_Forms {

	/**
	 * Adds the hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public static function routes() {
		$one    = '/admin/forms/(?P<id>\d+)';
		$forms  = 'liberonda_forms_manage_forms';
		$routes = array(
			array( '/admin/forms', 'GET', 'index', $forms ),
			array( '/admin/forms', 'POST', 'create', $forms ),
			array( $one, 'GET', 'show', $forms ),
			array( $one, 'PUT', 'update', $forms ),
			array( $one, 'DELETE', 'delete', $forms ),
			array( $one . '/publish', 'POST', 'publish', $forms ),
			array( $one . '/duplicate', 'POST', 'duplicate', $forms ),
			array( $one . '/status', 'POST', 'status', $forms ),
			array( '/admin/logic', 'POST', 'logic', $forms ),
			array( '/admin/forms/check', 'POST', 'check', 'liberonda_forms_manage_forms' ),
			array( '/admin/templates', 'GET', 'templates', $forms ),
			array( '/admin/forms/names', 'GET', 'names', 'liberonda_forms_read_entries' ),
			array( '/admin/settings', 'GET', 'settings', 'liberonda_forms_manage_settings' ),
			array( '/admin/settings', 'PUT', 'save_settings', 'liberonda_forms_manage_settings' ),
		);
		foreach ( $routes as $route ) {
			Rest::route( $route[0], $route[1], array( __CLASS__, $route[2] ), $route[3] );
		}
	}

	/**
	 * GET /admin/forms: a list without the documents.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public static function index( $request ) {
		$forms = Forms::all(
			array(
				'status'   => (string) $request['status'],
				'search'   => (string) $request['search'],
				'page'     => (int) $request['page'],
				'per_page' => (int) $request['per_page'],
			)
		);
		foreach ( $forms as $i => $form ) {
			$forms[ $i ]['languages'] = $form['doc']['languages'];
			unset( $forms[ $i ]['doc'] );
		}
		return $forms;
	}

	/** GET /admin/templates: the ready forms, asked for when their gallery opens. */
	public static function templates() {
		return Ready_Forms::gallery();
	}

	/**
	 * POST /admin/forms with "template" or "doc".
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function create( $request ) {
		$doc = $request['doc'];
		if ( $request['template'] ) {
			$doc = Ready_Forms::doc( $request['template'] );
			if ( ! $doc ) {
				return Rest::error( 'liberonda_forms_template', __( 'This template does not exist.', 'liberonda-forms' ) );
			}
		}
		if ( ! is_array( $doc ) ) {
			return Rest::error( 'liberonda_forms_doc', __( 'The form is missing.', 'liberonda-forms' ) );
		}
		$clean   = Schema::sanitize( $doc );
		$refused = After\Parts::refused( $clean );
		$refused = $refused ? $refused : Media_Check::refused( $clean );
		if ( $refused ) {
			return $refused;
		}
		$id = Forms::create( $doc );
		return $id ? self::answer( $id ) : self::not_saved();
	}

	/**
	 * GET /admin/forms/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function show( $request ) {
		return self::answer( (int) $request['id'] );
	}

	/**
	 * PUT /admin/forms/{id} with "doc", and optionally "revision" and "force".
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function update( $request ) {
		$id = (int) $request['id'];
		if ( ! is_array( $request['doc'] ) ) {
			return Rest::error( 'liberonda_forms_doc', __( 'The form is missing.', 'liberonda-forms' ) );
		}
		$form = Forms::get( $id );
		if ( ! $form ) {
			return self::not_found();
		}
		$clean   = Schema::sanitize( $request['doc'] );
		$refused = After\Parts::refused( $clean, $form['doc'] );
		$refused = $refused ? $refused : Media_Check::refused( $clean, $form['doc'] );
		if ( $refused ) {
			return $refused;
		}
		return Forms::save( $id, $request['doc'], self::expected( $request ) ) ? self::answer( $id ) : self::refused();
	}

	/**
	 * DELETE /admin/forms/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function delete( $request ) {
		return Forms::delete( (int) $request['id'] ) ? array( 'deleted' => true ) : self::not_found();
	}

	/**
	 * POST /admin/forms/{id}/publish.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function publish( $request ) {
		$id   = (int) $request['id'];
		$form = Forms::get( $id );
		if ( ! $form ) {
			return self::not_found();
		}
		$revision = self::expected( $request );
		// Whoever looks at an old copy must hear that first, not the errors of another one.
		if ( '' !== $revision && $revision !== $form['revision'] ) {
			return self::conflict( $form['revision'], $form['updated_at'] );
		}
		$issues = Forms::check( $form['doc'], $id );
		if ( in_array( 'error', array_column( $issues, 'level' ), true ) ) {
			return Rest::error( 'liberonda_forms_publish', __( 'The form has errors and was not published.', 'liberonda-forms' ), 422, array( 'issues' => $issues ) );
		}
		// The draft may hold what somebody with more rights wrote: publishing is what makes it work.
		$refused = After\Parts::refused( $form['doc'], $form['version'] ? Forms::version( $id, $form['version'] ) : null );
		if ( $refused ) {
			return $refused;
		}
		return Forms::publish( $id, $revision ) ? self::answer( $id ) : self::refused();
	}

	/**
	 * POST /admin/forms/check with "doc" and, for a stored form, "id": the issues, nothing is saved.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function check( $request ) {
		if ( ! is_array( $request['doc'] ) ) {
			return Rest::error( 'liberonda_forms_doc', __( 'The form is missing.', 'liberonda-forms' ) );
		}
		return array( 'issues' => Forms::check( Schema::sanitize( $request['doc'] ), (int) $request['id'] ) );
	}

	/**
	 * GET /admin/forms/names.
	 *
	 * @return array[]
	 */
	public static function names() {
		return Forms::names();
	}

	/**
	 * The revision the caller wants to be sure about.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return string '' when any will do.
	 */
	private static function expected( $request ) {
		return rest_sanitize_boolean( $request['force'] ) || ! is_string( $request['revision'] ) ? '' : $request['revision'];
	}

	/**
	 * The answer when nothing was written.
	 *
	 * @return \WP_Error
	 */
	private static function refused() {
		$conflict = Forms::conflict();
		return $conflict ? self::conflict( $conflict['revision'], $conflict['updated_at'] ) : self::not_saved();
	}

	/**
	 * The answer when somebody else saved first.
	 *
	 * @param string $revision   Stored revision.
	 * @param string $updated_at When it was stored.
	 * @return \WP_Error
	 */
	private static function conflict( $revision, $updated_at ) {
		return Rest::error(
			'liberonda_forms_conflict',
			__( 'The form was changed in the meantime.', 'liberonda-forms' ),
			409,
			array(
				'revision'   => $revision,
				'updated_at' => $updated_at,
			)
		);
	}

	/**
	 * POST /admin/forms/{id}/duplicate.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function duplicate( $request ) {
		$form = Forms::get( (int) $request['id'] );
		if ( ! $form ) {
			return self::not_found();
		}
		$refused = After\Parts::refused( $form['doc'] );
		if ( $refused ) {
			return $refused;
		}
		$id = Forms::duplicate( $form['id'] );
		return $id ? self::answer( $id ) : self::not_found();
	}

	/**
	 * POST /admin/forms/{id}/status with "status".
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function status( $request ) {
		$id = (int) $request['id'];
		if ( ! Forms::get( $id ) ) {
			return self::not_found();
		}
		if ( ! Forms::set_status( $id, (string) $request['status'] ) ) {
			return Rest::error( 'liberonda_forms_status', __( 'This status cannot be set. Publish the form first.', 'liberonda-forms' ) );
		}
		return self::answer( $id );
	}

	/**
	 * POST /admin/logic with "doc" and "values".
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return object
	 */
	public static function logic( $request ) {
		$doc    = Schema::sanitize( (array) $request['doc'] );
		$values = (array) $request['values'];
		foreach ( $doc['fields'] as $field ) {
			// The panel tries a group by how many rows there are.
			if ( 'repeater' === $field['type'] && isset( $values[ $field['key'] ] ) && is_scalar( $values[ $field['key'] ] ) ) {
				$values[ $field['key'] ] = Repeater\Rows::sample( $values[ $field['key'] ] );
			}
		}
		return (object) Logic::state( $doc, $values );
	}

	/**
	 * GET /admin/settings.
	 *
	 * @return array
	 */
	public static function settings() {
		$settings           = Settings::get();
		$settings['design'] = (object) $settings['design'];
		// Information for the panel, not a setting: save() ignores it.
		$settings['proxy_suspected'] = class_exists( Spam\Counter::class ) && Spam\Counter::proxy_suspected();
		$settings['issues']          = Settings::problems();
		return $settings;
	}

	/**
	 * PUT /admin/settings with the settings to change.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function save_settings( $request ) {
		$partial = $request->get_json_params();
		$partial = is_array( $partial ) ? $partial : (array) $request->get_body_params();
		$issues  = Settings::problems( $partial );
		if ( $issues ) {
			return Rest::error( 'liberonda_forms_bad_number', $issues[0]['message'], 422, array( 'issues' => $issues ) );
		}
		Settings::save( $partial );
		return self::settings();
	}

	/**
	 * A form with its issues.
	 *
	 * @param int $id Form id.
	 * @return array|\WP_Error
	 */
	private static function answer( $id ) {
		$form = Forms::get( $id );
		if ( ! $form ) {
			return self::not_found();
		}
		$form['changed'] = Forms::changed( $form );
		$form['issues']  = Forms::check( $form['doc'], $form['id'] );
		$form['doc']    = self::maps( $form['doc'] );
		return $form;
	}

	/**
	 * Empty maps must reach the script as {} and not as [], or the keys it adds are lost.
	 *
	 * @param array $doc Document.
	 * @return array
	 */
	private static function maps( array $doc ) {
		$doc['design']       = (object) $doc['design'];
		$doc['translations'] = (object) $doc['translations'];

		$doc['translation_sources'] = (object) $doc['translation_sources'];
		foreach ( $doc['integrations'] as $slug => $item ) {
			if ( isset( $item['settings'] ) && array() === $item['settings'] ) {
				$doc['integrations'][ $slug ]['settings'] = new \stdClass();
			}
			foreach ( isset( $item['feeds'] ) ? $item['feeds'] : array() as $i => $feed ) {
				$doc['integrations'][ $slug ]['feeds'][ $i ]['values'] = (object) $feed['values'];
			}
		}
		$doc['integrations'] = (object) $doc['integrations'];
		$doc['fields'] = array_map( array( self::class, 'mapped' ), $doc['fields'] );
		return $doc;
	}

	/** A field, and those in its rows, whose maps stay maps also when they are empty. */
	private static function mapped( array $field ) {
		foreach ( array( 'errors', 'style', 'part_labels', 'part_placeholders' ) as $map ) {
			$field[ $map ] = (object) ( isset( $field[ $map ] ) ? $field[ $map ] : array() );
		}
		if ( Repeater\Rows::fields( $field ) ) {
			$field['fields'] = array_map( array( self::class, 'mapped' ), $field['fields'] );
		}
		return $field;
	}

	/**
	 * The answer for a missing form.
	 *
	 * @return \WP_Error
	 */
	private static function not_found() {
		return Rest::error( 'liberonda_forms_not_found', __( 'This form does not exist.', 'liberonda-forms' ), 404 );
	}

	/**
	 * The answer when the database refuses.
	 *
	 * @return \WP_Error
	 */
	private static function not_saved() {
		return Rest::error( 'liberonda_forms_save', __( 'The form could not be saved.', 'liberonda-forms' ), 500 );
	}
}
