<?php
/**
 * Roles a form may give.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

defined( 'ABSPATH' ) || exit;

/**
 * A form is filled in by strangers. The roles it can give are those that cannot touch what
 * others made: the check looks at what a role can do now, not at its name, and is repeated
 * every time an account is made.
 *
 * @internal
 */
class Roles_Allowed {

	/** Whoever has one of these can reach further than their own things. */
	const REFUSED = '/^(manage_|activate_|install_|delete_plugins|delete_themes|update_|edit_(users|plugins|themes|files|dashboard|theme_options|others_|private_)|delete_(users|others_|private_|site)|create_(users|sites)|list_users|promote_|remove_users|add_users|switch_themes|customize|unfiltered_|import$|export$|setup_network|upgrade_network|moderate_comments|read_private_|view_site_health|resume_|level_([2-9]|10)$|liberonda_forms_|publish_pages|edit_pages|administrator$|super_admin$|view_woocommerce|assign_product|edit_shop|edit_products?$|publish_shop)/';

	/** Whether a role is safe to give. */
	public static function safe( $role ) {
		$found = is_string( $role ) ? get_role( $role ) : null;
		if ( ! $found ) {
			return false;
		}
		foreach ( array_keys( array_filter( (array) $found->capabilities ) ) as $capability ) {
			if ( preg_match( self::REFUSED, (string) $capability ) ) {
				return false;
			}
		}
		return true;
	}

	/** Safe roles: slug => name. */
	public static function names() {
		$out = array();
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			if ( self::safe( $slug ) ) {
				$out[ $slug ] = translate_user_role( $name );
			}
		}
		return $out;
	}
}
