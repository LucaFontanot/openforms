<?php
/**
 * An address that shows one form and nothing else, to share in a message or behind a QR code.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Display;

use Liberonda\Forms\Forms;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Preview;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Address: /?liberonda_form={id}. It answers only for a published form whose owner switched it on.
 */
class Window {

	/** Name in the address. */
	const QUERY = 'liberonda_form';

	/**
	 * The address of a form.
	 *
	 * @param int $id Form; 0 for the address without the number.
	 * @return string
	 */
	public static function url( $id ): string {
		return home_url( '/?' . self::QUERY . '=' ) . ( $id ? (int) $id : '' );
	}

	/** Prints the form instead of the page. */
	public static function show() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a public address that only shows.
		if ( ! isset( $_GET[ self::QUERY ] ) || ! is_scalar( $_GET[ self::QUERY ] ) || ! ( is_front_page() || is_home() ) ) {
			return;
		}
		$id = absint( $_GET[ self::QUERY ] );
		// phpcs:enable
		$doc  = $id ? Forms::published( $id ) : null;
		$part = $doc ? Options::of( $doc ) : null;
		if ( ! $part || ! $part['page'] ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}
		$title = Schema::localize( $doc, Languages::pick( $doc, Languages::current() ) )['title'];
		status_header( 200 );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		add_filter( 'show_admin_bar', '__return_false' );
		add_filter( 'pre_get_document_title', Preview::document_title( $title ), 99 );
		// The address of the front page is not the one of this form.
		remove_action( 'wp_head', 'rel_canonical' );
		// No other form opens over this one.
		remove_action( 'wp_footer', array( Layers::class, 'footer' ), 3 );

		// Before the head, so that the styles are queued in time.
		$html  = Renderer::form( $id );
		$quiet = 'one' === $part['mode'] ? ' style="position:absolute;width:1px;height:1px;margin:0;overflow:hidden;clip-path:inset(50%)"' : '';

		$liberonda_forms_html = '<h1 class="lbf-window-title"' . $quiet . '>' . Renderer::text( $title ) . '</h1>' . $html;
		require LIBERONDA_FORMS_PATH . 'includes/display/window.php';
		exit;
	}
}
