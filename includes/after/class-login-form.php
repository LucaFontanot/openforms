<?php
/**
 * The login form of WordPress on a page.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

defined( 'ABSPATH' ) || exit;

/**
 * [liberonda_forms_login]: it posts to WordPress itself, so second factors and limits of other plugins
 * work as always, and no password passes through a form of ours.
 */
class Login_Form {

	/** Add hooks. */
	public static function init() {
		add_shortcode( 'liberonda_forms_login', array( self::class, 'shortcode' ) );
	}

	/**
	 * [liberonda_forms_login redirect="/members" register="/sign-up"].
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
			'liberonda_forms_login'
		);
		$here = home_url( add_query_arg( array() ) );
		// A page elsewhere is never opened after a login.
		$back = wp_validate_redirect( '' !== $atts['redirect'] ? self::full( $atts['redirect'] ) : $here, home_url( '/' ) );
		\Liberonda\Forms\Style_Parts::enqueue( array( 'after' ) );
		if ( is_user_logged_in() ) {
			return '<div class="lbf-login"><p>' . esc_html(
				/* translators: %s: name of the person. */
				sprintf( __( 'You are logged in as %s.', 'liberonda-forms' ), wp_get_current_user()->display_name )
			) . ' <a href="' . esc_url( wp_logout_url( $here ) ) . '">' . esc_html__( 'Log out', 'liberonda-forms' ) . '</a></p></div>';
		}
		$links = '<a href="' . esc_url( wp_lostpassword_url( $here ) ) . '">' . esc_html__( 'Forgot your password?', 'liberonda-forms' ) . '</a>';
		if ( '' !== $atts['register'] ) {
			$links .= ' <a href="' . esc_url( wp_validate_redirect( self::full( $atts['register'] ), home_url( '/' ) ) ) . '">' . esc_html__( 'Create an account', 'liberonda-forms' ) . '</a>';
		}
		return '<div class="lbf-login">' . wp_login_form(
			array(
				'echo'     => false,
				'redirect' => $back,
				'form_id'  => wp_unique_id( 'lbf-login-' ),
			)
		) . '<p class="lbf-login-links">' . $links . '</p></div>';
	}

	private static function full( $address ) {
		return 0 === strpos( $address, '/' ) && 0 !== strpos( $address, '//' ) ? home_url( $address ) : esc_url_raw( $address );
	}
}
