<?php
/**
 * Which answers the list of entries shows as columns.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * One choice per person and form, in the user meta "liberonda_forms_preferences". The answers themselves
 * are already in each entry of the list: no query per row.
 */
class Columns {

	const USUAL = 4;

	const MOST = 20;

	/** Adds the hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** Registers the routes. */
	public static function routes() {
		Rest::route( '/admin/columns/(?P<form>\d+)', 'GET', array( __CLASS__, 'show' ), 'liberonda_forms_read_entries' );
		Rest::route( '/admin/columns/(?P<form>\d+)', 'PUT', array( __CLASS__, 'save' ), 'liberonda_forms_read_entries' );
	}

	/**
	 * GET /admin/columns/{form}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function show( $request ) {
		$form = Forms::get( (int) $request['form'] );
		return $form ? self::answer( $form ) : Rest::error( 'liberonda_forms_not_found', __( 'This form does not exist.', 'liberonda-forms' ), 404 );
	}

	/**
	 * PUT /admin/columns/{form} with "keys": a list in order, or null for the usual ones.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function save( $request ) {
		$form = Forms::get( (int) $request['form'] );
		if ( ! $form ) {
			return self::show( $request );
		}
		$all  = self::preferences();
		$keys = $request['keys'];
		if ( is_array( $keys ) ) {
			$known = array_column( self::available( $form ), 'key' );
			$keys  = array_values( array_unique( array_filter( $keys, 'is_string' ) ) );

			$all['columns'][ $form['id'] ] = array_slice( array_values( array_intersect( $keys, $known ) ), 0, self::MOST );
		} else {
			unset( $all['columns'][ $form['id'] ] );
		}
		update_user_meta( get_current_user_id(), 'liberonda_forms_preferences', $all );
		return self::answer( $form );
	}

	/**
	 * The choice of the current user and what can be chosen.
	 *
	 * @param array $form As Forms::get() returns it.
	 * @return array form, columns (keys), chosen, available (key, label, type, sensitive).
	 */
	private static function answer( array $form ) {
		$available = self::available( $form );
		$all       = self::preferences();
		$mine      = isset( $all['columns'][ $form['id'] ] ) ? (array) $all['columns'][ $form['id'] ] : null;
		$keys      = null === $mine ? array() : array_values( array_intersect( $mine, array_column( $available, 'key' ) ) );
		// A choice whose fields are all gone counts as no choice; an empty one stays empty.
		$chosen = null !== $mine && ( $keys || ! $mine );
		if ( ! $chosen ) {
			$usual = array_filter(
				$available,
				static function ( $field ) {
					// A sensitive answer is on the screen only when somebody asks for it.
					return ! $field['sensitive'] && 'hidden' !== $field['type'];
				}
			);
			$keys  = array_slice( array_column( $usual, 'key' ), 0, self::USUAL );
		}
		return array(
			'form'      => $form['id'],
			'columns'   => $keys,
			'chosen'    => $chosen,
			'available' => $available,
		);
	}

	/**
	 * The answers of the published form; of the working copy when it was never published.
	 *
	 * @param array $form Form.
	 * @return array[]
	 */
	private static function available( array $form ) {
		$live = $form['version'] ? Forms::version( $form['id'], $form['version'] ) : null;
		$out  = array();
		foreach ( $live ? $live['fields'] : $form['doc']['fields'] as $field ) {
			$type = Fields::get( $field['type'] );
			// A password is never stored.
			if ( 'password' === $field['type'] || ( $type && ! $type->is_input() ) ) {
				continue;
			}
			$label = '' !== $field['label'] ? $field['label'] : ( $type ? $type->name() : $field['key'] );
			$out[] = array(
				'key'       => $field['key'],
				'label'     => (string) preg_replace( '/\[([^\[\]]+)\]\([^()\s]+\)/', '$1', $label ),
				'type'      => $field['type'],
				'sensitive' => Repeater\View::is_sensitive( $field ),
			);
		}
		return $out;
	}

	/** What the current user has chosen in the panel. */
	private static function preferences() {
		$all = get_user_meta( get_current_user_id(), 'liberonda_forms_preferences', true );
		return is_array( $all ) ? $all : array();
	}
}
