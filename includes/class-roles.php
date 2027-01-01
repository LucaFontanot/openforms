<?php
/**
 * Which roles may manage forms, read entries and translate forms.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * The roles of the site hold the answer themselves: nothing is stored twice, and a role that
 * is removed takes its rights with it. On a network every site has its own roles.
 */
class Roles {

	/** Name in the panel => capability. Managing the settings is never offered. */
	const RIGHTS = array(
		'manage'    => 'opf_manage_forms',
		'read'      => 'opf_read_entries',
		'translate' => 'opf_translate_forms',
		'refund'    => 'opf_refund_payments',
	);

	/** Adds the hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** Registers the routes. */
	public static function routes() {
		Rest::route( '/admin/roles', 'GET', array( __CLASS__, 'all' ), 'opf_manage_settings' );
		Rest::route( '/admin/roles', 'PUT', array( __CLASS__, 'save' ), 'opf_manage_settings' );
	}

	/**
	 * GET /admin/roles.
	 *
	 * @return array { roles: [ { slug, name, manage, read, translate, refund, locked } ], may: { change, manage, read, translate, refund } }.
	 */
	public static function all() {
		$out = array();
		foreach ( wp_roles()->roles as $slug => $role ) {
			$item = array(
				'slug'   => (string) $slug,
				'name'   => translate_user_role( $role['name'] ),
				'locked' => 'administrator' === $slug,
			);
			foreach ( self::RIGHTS as $name => $capability ) {
				$item[ $name ] = ! empty( $role['capabilities'][ $capability ] );
			}
			$out[] = $item;
		}
		// What the person at work may do here: change roles, and give each of the rights.
		$may = array( 'change' => current_user_can( 'promote_users' ) );
		foreach ( self::RIGHTS as $name => $capability ) {
			$may[ $name ] = current_user_can( $capability );
		}
		return array(
			'roles' => $out,
			'may'   => $may,
		);
	}

	/**
	 * PUT /admin/roles with "roles": slug => { manage, read, translate, refund }. What is not named stays.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	public static function save( $request ) {
		$roles = $request['roles'];
		if ( ! is_array( $roles ) ) {
			return Rest::error( 'opf_roles', __( 'The roles are missing.', 'openforms' ) );
		}
		if ( ! current_user_can( 'promote_users' ) ) {
			return Rest::error( 'opf_right', __( 'Changing what a role may do needs the right to change the roles of users.', 'openforms' ), 403 );
		}
		// Judged before anything is written: all of it is saved, or nothing.
		foreach ( $roles as $slug => $rights ) {
			$role = is_string( $slug ) && 'administrator' !== $slug && is_array( $rights ) ? get_role( $slug ) : null;
			foreach ( $role ? self::RIGHTS : array() as $name => $capability ) {
				if ( isset( $rights[ $name ] ) && rest_sanitize_boolean( $rights[ $name ] ) && ! $role->has_cap( $capability ) && ! current_user_can( $capability ) ) {
					return Rest::error( 'opf_right', __( 'You can give only the rights you have yourself.', 'openforms' ), 403 );
				}
			}
		}
		foreach ( $roles as $slug => $rights ) {
			// Administrators always may; a role that is gone is not made again.
			$role = is_string( $slug ) && 'administrator' !== $slug && is_array( $rights ) ? get_role( $slug ) : null;
			if ( ! $role ) {
				continue;
			}
			foreach ( self::RIGHTS as $name => $capability ) {
				if ( ! isset( $rights[ $name ] ) ) {
					continue;
				}
				if ( rest_sanitize_boolean( $rights[ $name ] ) ) {
					$role->add_cap( $capability );
				} else {
					$role->remove_cap( $capability );
				}
			}
		}
		return self::all();
	}
}
