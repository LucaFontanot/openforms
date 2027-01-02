<?php
/**
 * Names under which answers may be stored in WordPress.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

defined( 'ABSPATH' ) || exit;

/**
 * A user or a post keeps its rights, sessions and hidden settings in the same place as harmless
 * details. A form writes only under names that are none of these.
 *
 * @internal
 */
class Meta_Names {

	const REFUSED = '/capabilit|user_level|user-settings|session|token|secret|password|passwd|api_?key|nonce|_pass$|^pass$|role|^(wp|liberonda_forms|closedpostboxes|metaboxhidden|meta-box|managenav|manage|screen_layout|dismissed|show_|use_ssl|admin_color|primary_blog|source_domain|rich_editing|syntax_highlighting|comment_shortcuts|locale$|default_password|two_factor|totp|webauthn|persisted_|elementor_|enclosure|php)/i';

	/** Whether answers may be written under a name. */
	public static function safe( $name ) {
		global $wpdb;
		return is_string( $name ) && preg_match( '/^[A-Za-z][A-Za-z0-9_-]{0,99}$/D', $name ) && ! preg_match( self::REFUSED, $name )
			&& 0 !== stripos( $name, $wpdb->base_prefix ) && ! is_protected_meta( $name, 'user' ) && ! is_protected_meta( $name, 'post' );
	}
}
