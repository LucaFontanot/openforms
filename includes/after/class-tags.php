<?php
/**
 * The placeholders {download}, {pdf} and {calendar}.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Languages;

defined( 'ABSPATH' ) || exit;

/**
 * They hold private links of the entry, so they are written only where a person reads them, and
 * print nothing when their part is off.
 *
 * @internal
 */
class Tags {

	const NAMES = array( 'download', 'pdf', 'calendar' );

	/** Links behind a name: list of { name, link }, those of files also with { button, until }. */
	private static function links( $name, array $ctx ) {
		if ( empty( $ctx['doc']['settings'] ) || empty( $ctx['entry'] ) ) {
			return array();
		}
		$entry = $ctx['entry'] + array(
			'data' => array(),
			'lang' => '',
		);
		if ( 'download' === $name ) {
			return empty( $entry['sample'] ) && ! empty( $entry['id'] ) && After::active( $ctx['doc'], 'download', $entry ) && Downloads::waiting( $ctx['doc'], $entry ) ? array() : Downloads::links( $ctx['doc'], $entry );
		}
		return 'pdf' === $name ? Pdf::links( $ctx['doc'], $entry ) : Calendar::links( $ctx['doc'], $entry );
	}

	/**
	 * A placeholder filled in.
	 *
	 * @param string $name One of NAMES.
	 * @param array  $ctx  { doc, entry, lang }.
	 * @param string $mode html, text, line, url (inside a query: nothing) or address (alone in href).
	 * @return string
	 */
	public static function fill( $name, array $ctx, $mode ) {
		if ( 'url' === $mode ) {
			return '';
		}
		$out   = array();
		$links = self::links( $name, $ctx );
		$cards = $links && 'calendar' !== $name;
		if ( $cards && 'text' === $mode ) {
			return File_Card::text( $links, $links[0]['until'] );
		}
		// Where there is no room for a card, as in a heading or in a post, the plain link stays.
		if ( $cards && 'html' === $mode && isset( $ctx['look'] ) ) {
			return File_Card::mail( $links, $links[0]['button'], $links[0]['until'], $ctx['look'], (bool) Languages::is_rtl( empty( $ctx['lang'] ) ? get_locale() : $ctx['lang'] ) );
		}
		if ( $cards && 'html' === $mode && ! empty( $ctx['screen'] ) ) {
			return '<div class="lbf-after-files">' . File_Card::screen( $links, $links[0]['button'], $links[0]['until'] ) . '</div>';
		}
		foreach ( $links as $link ) {
			if ( 'address' === $mode ) {
				return $link['link'];
			}
			$out[] = 'html' === $mode ? '<a href="' . esc_url( $link['link'] ) . '">' . esc_html( $link['name'] ) . '</a>' : $link['name'] . ': ' . $link['link'];
		}
		return implode( 'html' === $mode ? '<br>' : ( 'line' === $mode ? ' ' : "\n" ), $out );
	}
}
