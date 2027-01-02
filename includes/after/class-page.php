<?php
/**
 * A page with one message.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Languages;
use Liberonda\Forms\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * What a private link answers when it has no file to give.
 *
 * @internal
 */
class Page {

	/** Prints the page and ends. */
	public static function show( $title, $text, $status, $lang ) {
		File_Server::own_headers();
		header( 'Content-Type: text/html; charset=UTF-8' );
		status_header( $status );
		$page = Templates::render(
			'after-page',
			array(
				'title' => $title,
				'text'  => $text,
				'site'  => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
				'home'  => home_url( '/' ),
				'lang'  => str_replace( '_', '-', $lang ),
				'rtl'   => (bool) Languages::is_rtl( $lang ),
			)
		);
		echo $page; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes.
		exit;
	}
}
