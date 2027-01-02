<?php
/**
 * The private link to one's own answers.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The address holds only a signed entry number and an expiry.
 */
class Receipt {

	/** Add hooks. */
	public static function init() {
		add_action( 'template_redirect', array( self::class, 'serve' ), 1 );
	}

	/** The link to an entry. */
	public static function url( $entry_id, $days ) {
		return add_query_arg( 'liberonda_forms_receipt', Settings::sign(
			'receipt',
			array(
				'e' => (int) $entry_id,
				'x' => time() + $days * DAY_IN_SECONDS,
			),
			$days * DAY_IN_SECONDS
		), home_url( '/' ) );
	}

	/** Print a template of the plugin, or the theme's version of it. */
	public static function template( $name, array $data ) {
		if ( class_exists( Templates::class ) ) {
			return Templates::render( $name, $data );
		}
		ob_start();
		include dirname( __DIR__ ) . '/templates/' . $name . '.php';
		return (string) ob_get_clean();
	}

	/** Answer a receipt address. */
	public static function serve() {
		if ( ! isset( $_GET['liberonda_forms_receipt'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is signed.
			return;
		}
		$token = is_string( $_GET['liberonda_forms_receipt'] ) ? sanitize_text_field( wp_unslash( $_GET['liberonda_forms_receipt'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page  = self::page( $token );
		nocache_headers();
		header( 'Cache-Control: no-store, private, max-age=0' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=UTF-8' );
		status_header( $page['status'] );
		echo $page['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes.
		exit;
	}

	/** Status and HTML of the page of a token. */
	public static function page( $token ) {
		$data  = strlen( $token ) < 2000 ? Settings::unsign( 'receipt', $token ) : null;
		$entry = $data ? Entries::get( (int) $data['e'] ) : null;
		if ( $entry && in_array( $entry['status'], array( 'spam', 'trash' ), true ) ) {
			$entry = null;
		}
		$lang = $entry && $entry['lang'] ? $entry['lang'] : get_locale();
		$html = Languages::in(
			$lang,
			function () use ( $entry, $data, $lang ) {
				$view = array(
					'available' => (bool) $entry,
					'title'     => __( 'This link is no longer valid.', 'liberonda-forms' ),
					'rows'      => array(),
					'date'      => '',
					'expires'   => '',
					'site'      => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
					'lang'      => str_replace( '_', '-', $lang ),
					'rtl'       => (bool) Languages::is_rtl( $lang ),
				);
				if ( $entry ) {
					$doc             = Schema::localize( Entries::doc( $entry ), $lang );
					$view['title']   = (string) $doc['title'];
					$view['rows']    = Copy::rows( $doc, $entry, false );
					$view['date']    = wp_date( get_option( 'date_format' ), strtotime( $entry['created_at'] . ' UTC' ) );
					$view['expires'] = isset( $data['x'] ) ? wp_date( get_option( 'date_format' ), (int) $data['x'] ) : '';
				}
				return self::template( 'receipt', $view );
			}
		);
		return array(
			'status' => $entry ? 200 : 404,
			'html'   => $html,
		);
	}
}
