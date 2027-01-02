<?php
/**
 * What a field starts with, when that depends on who opens the page, where and when.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Pages are cached: only what is the same for everybody is printed. The rest is written by the
 * script, which asks for the data of a logged-in person on a route that no cache keeps.
 */
class Start_Values {

	const PATTERN = '/\{(user|page|date|query|utm|referrer|site|form)(?::([^{}]{1,80}))?\}/';

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** For the lists of the panel. */
	public static function panel_data(): array {
		return Merge_Tags::catalog();
	}

	/** Register the route. */
	public static function routes() {
		// Public: a cached page asks for the values of whoever is looking, and only the cookie of that person gets any.
		Rest::route( '/me/(?P<form>\d{1,10})', 'GET', array( self::class, 'me' ), Rest::ANYONE );
	}

	/**
	 * What a field starts with, by box; "" is the only box of a simple field.
	 *
	 * @param array $field Field.
	 * @return string[] Only texts with placeholders.
	 */
	public static function templates( array $field ): array {
		if ( 'name' === $field['type'] ) {
			if ( empty( $field['from_user'] ) ) {
				return array();
			}
			return 'full' === $field['name_format'] ? array( 'first' => '{user:name}' ) : array(
				'first' => '{user:first_name}',
				'last'  => '{user:last_name}',
			);
		}
		if ( 'hidden' === $field['type'] && isset( $field['source'] ) && 'default' !== $field['source'] ) {
			return array();
		}
		$type = Fields::get( $field['type'] );
		$text = isset( $field['default'] ) && is_string( $field['default'] ) ? $field['default'] : '';

		return $type && $type->is_input() && 'password' !== $field['type'] && preg_match( self::PATTERN, $text ) ? array( '' => $text ) : array();
	}

	/**
	 * The starting value as the page may print it: nothing when a part of it is not the same for
	 * everybody.
	 *
	 * @param mixed $default Default of a field.
	 * @param array $form    Title of the form as "title".
	 * @return mixed
	 */
	public static function printed( $default, array $form = array() ) {
		if ( ! is_string( $default ) || false === strpos( $default, '{' ) ) {
			return $default;
		}
		$text = self::here( $default, $form );

		return preg_match( self::PATTERN, $text ) ? '' : $text;
	}

	/**
	 * Fills in what belongs to the page, the form and the site.
	 *
	 * @param string $text Text.
	 * @param array  $form Title of the form as "title".
	 */
	private static function here( $text, array $form ): string {
		return (string) preg_replace_callback(
			self::PATTERN,
			static function ( $m ) use ( $form ) {
				$page = is_singular() ? get_queried_object_id() : 0;
				switch ( $m[1] . ':' . ( isset( $m[2] ) ? $m[2] : '' ) ) {
					case 'form:title':
						return isset( $form['title'] ) ? (string) $form['title'] : '';
					case 'site:name':
						return wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
					case 'site:url':
						return home_url( '/' );
					case 'page:id':
						return $page ? (string) $page : '';
					case 'page:title':
						return $page ? wp_specialchars_decode( wp_strip_all_tags( get_the_title( $page ) ), ENT_QUOTES ) : $m[0];
				}
				return $m[0];
			},
			$text
		);
	}

	/**
	 * What the script is told of a field.
	 *
	 * @param array $field Field.
	 * @param array $form  Title of the form as "title".
	 * @return array Box => text with the placeholders left to the script.
	 */
	public static function client( array $field, array $form ): array {
		$out = array();
		foreach ( self::templates( $field ) as $box => $text ) {
			$text = self::here( $text, $form );
			if ( preg_match( self::PATTERN, $text ) ) {
				$out[ $box ] = $text;
			}
		}

		return $out;
	}

	/**
	 * Data of a person, only what the fields of a form ask for.
	 *
	 * @param array $doc     Document.
	 * @param int   $user_id Person.
	 * @return string[] Name after "user:" => value.
	 */
	public static function of_user( array $doc, $user_id ): array {
		$out = array();
		foreach ( Repeater\Rows::flat( $doc['fields'] ) as $field ) {
			foreach ( self::templates( $field ) as $text ) {
				preg_match_all( self::PATTERN, $text, $found, PREG_SET_ORDER );
				foreach ( $found as $m ) {
					if ( 'user' === $m[1] && isset( $m[2] ) ) {
						$out[ $m[2] ] = self::user( $m[2], $user_id );
					}
				}
			}
		}

		return $out;
	}

	/**
	 * One thing of a person.
	 *
	 * @param string $name    name, first_name, last_name, email, login, id, website, or meta.{key}.
	 * @param int    $user_id Person.
	 */
	public static function user( $name, $user_id ): string {
		$user = $user_id ? get_userdata( $user_id ) : false;
		if ( ! $user ) {
			return '';
		}
		switch ( $name ) {
			case 'name':
				$full = trim( $user->first_name . ' ' . $user->last_name );
				return '' !== $full ? $full : (string) $user->display_name;
			case 'first_name':
			case 'last_name':
				return (string) $user->$name;
			case 'email':
				return (string) $user->user_email;
			case 'login':
				return (string) $user->user_login;
			case 'website':
				return (string) $user->user_url;
			case 'id':
				return (string) $user->ID;
		}
		if ( ! preg_match( '/^meta\.([A-Za-z0-9_\-]{1,70})$/D', (string) $name, $m ) || ! self::allowed( $m[1] ) ) {
			return '';
		}
		$value = get_user_meta( $user_id, $m[1], true );

		return is_scalar( $value ) ? Schema::text( (string) $value ) : '';
	}

	/** Whether the detail of a person can leave the server: nothing private, no keys, no rights. */
	private static function allowed( $key ): bool {
		$safe = ! is_protected_meta( $key, 'user' ) && ! preg_match( '/pass|pwd|token|secret|session|capabilit|user_level|key|hash|nonce|otp|2fa|totp|recovery/i', $key );

		/**
		 * Whether a field may start with this detail of the logged-in person.
		 *
		 * @param bool   $safe Whether it looks safe.
		 * @param string $key  Meta key.
		 */
		return (bool) Submission::filtered( 'liberonda_forms_user_meta_allowed', $safe, $key );
	}

	/**
	 * GET me/{form}: the person's own data, to themselves only. A page of another site cannot send
	 * the header without asking first, and WordPress does not list it among those it accepts.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function me( \WP_REST_Request $request ) {
		$site = $request->get_header( 'sec_fetch_site' );
		$doc  = '1' === $request->get_header( 'x_liberonda_forms_me' ) && in_array( (string) $site, array( '', 'same-origin' ), true ) ? Forms::published( (int) $request['form'] ) : null;
		$user = $doc ? (int) wp_validate_auth_cookie( '', 'logged_in' ) : 0;

		$response = new \WP_REST_Response( array( 'user' => (object) ( $user ? self::of_user( $doc, $user ) : array() ) ) );
		$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
		$response->header( 'Vary', 'Cookie' );

		return $response;
	}
}
