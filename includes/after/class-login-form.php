<?php
/**
 * The login form of WordPress on a page.
 *
 * @package OpenForms
 */

namespace OpenForms\After;

defined( 'ABSPATH' ) || exit;

/**
 * [openforms_login]: it posts to WordPress itself, so second factors and limits of other plugins
 * work as always, and no password passes through a form of ours.
 */
class Login_Form {

	/** Add hooks. */
	public static function init() {
		add_shortcode( 'openforms_login', array( self::class, 'shortcode' ) );
	}

	/**
	 * [openforms_login redirect="/members" register="/sign-up"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'redirect' => '',
				'register' => '',
			),
			$atts,
			'openforms_login'
		);
		$here = home_url( add_query_arg( array() ) );
		// A page elsewhere is never opened after a login.
		$back = wp_validate_redirect( '' !== $atts['redirect'] ? self::full( $atts['redirect'] ) : $here, home_url( '/' ) );
		\OpenForms\Style_Parts::enqueue( array( 'after' ) );
		if ( is_user_logged_in() ) {
			return '<div class="opf-login"><p>' . esc_html(
				/* translators: %s: name of the person. */
				sprintf( __( 'You are logged in as %s.', 'openforms' ), wp_get_current_user()->display_name )
			) . ' <a href="' . esc_url( wp_logout_url( $here ) ) . '">' . esc_html__( 'Log out', 'openforms' ) . '</a></p></div>';
		}
		$links = '<a href="' . esc_url( wp_lostpassword_url( $here ) ) . '">' . esc_html__( 'Forgot your password?', 'openforms' ) . '</a>';
		if ( '' !== $atts['register'] ) {
			$links .= ' <a href="' . esc_url( wp_validate_redirect( self::full( $atts['register'] ), home_url( '/' ) ) ) . '">' . esc_html__( 'Create an account', 'openforms' ) . '</a>';
		}
		return '<div class="opf-login">' . wp_login_form(
			array(
				'echo'     => false,
				'redirect' => $back,
				'form_id'  => wp_unique_id( 'opf-login-' ),
			)
		) . '<p class="opf-login-links">' . $links . '</p></div>';
	}

	private static function full( $address ) {
		return 0 === strpos( $address, '/' ) && 0 !== strpos( $address, '//' ) ? home_url( $address ) : esc_url_raw( $address );
	}
}
