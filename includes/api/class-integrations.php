<?php
/**
 * Registration and state of integrations.
 *
 * @package OpenForms
 */

namespace OpenForms\Api;

use OpenForms\Integrations as Runner;

defined( 'ABSPATH' ) || exit;

/**
 * Public, semantically versioned. PHP code is trusted: no method looks at the current user.
 */
class Integrations {

	/**
	 * Adds an integration. Call it on openforms_register_integrations, or earlier. Does not check
	 * the current user.
	 *
	 * @param string|Integration $class Class name or object of a class that extends Api\Integration.
	 * @return true|\WP_Error opf_integration_class, opf_integration_id or opf_registered.
	 */
	public static function register( $class ) {
		return Runner::register( $class );
	}

	/**
	 * Every registered integration. Does not check the current user.
	 *
	 * @return array[] By id, each with id, name, description, settings, site_settings, configured.
	 */
	public static function all() {
		$out = array();
		foreach ( Runner::all() as $id => $integration ) {
			$out[ $id ] = Runner::describe( $integration );
		}
		return $out;
	}

	/**
	 * The settings of the site for one integration, secrets included: never print them. Does not
	 * check the current user.
	 *
	 * @param string $id Integration.
	 * @return array|\WP_Error opf_not_found.
	 */
	public static function settings( $id ) {
		$integration = Runner::get( $id );
		return $integration ? Runner::site_values( $integration ) : self::missing();
	}

	/**
	 * Changes some settings of the site. A key that is left out stays. Does not check the
	 * current user.
	 *
	 * @param string $id      Integration.
	 * @param array  $partial Key => value.
	 * @return true|\WP_Error opf_not_found or opf_unknown_key.
	 */
	public static function save_settings( $id, array $partial ) {
		$integration = Runner::get( $id );
		return $integration ? Runner::save_site( $integration, $partial ) : self::missing();
	}

	/**
	 * The runs of an entry. Does not check the current user.
	 *
	 * @param int $entry_id Entry.
	 * @return array[] Each with integration, status (queued, running, done, failed), attempts,
	 *                 last_error, next_at, done_at (UTC).
	 */
	public static function status( $entry_id ) {
		return Runner::runs( Args::id( $entry_id ) );
	}

	/**
	 * Tries a failed run again from the start. Does not check the current user.
	 *
	 * @param int    $entry_id Entry.
	 * @param string $id       Integration.
	 * @return true|\WP_Error opf_not_found when there is no failed run.
	 */
	public static function retry( $entry_id, $id ) {
		return is_string( $id ) && Runner::retry( Args::id( $entry_id ), $id ) ? true : self::missing();
	}

	private static function missing() {
		return new \WP_Error( 'opf_not_found', __( 'There is no such integration or run.', 'openforms' ), array( 'status' => 404 ) );
	}
}
