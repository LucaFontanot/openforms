<?php
/**
 * The scripts and styles a form would load, taken aside until it opens.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Display;

defined( 'ABSPATH' ) || exit;

/**
 * Printing a form queues its files. Here the queue is put back as it was, and the addresses go to
 * the script that opens the form.
 */
class Needs {

	/**
	 * Runs a renderer.
	 *
	 * @param callable $render Returns HTML.
	 * @return array html, scripts, styles: lists of { src, before, after }.
	 */
	public static function collect( callable $render ): array {
		$kinds = array( wp_scripts(), wp_styles() );
		$had   = array();
		foreach ( $kinds as $i => $kind ) {
			$had[ $i ] = array( $kind->queue, $kind->done, $kind->to_do );
		}
		$html = (string) $render();
		$out  = array();
		foreach ( $kinds as $i => $kind ) {
			$out[ $i ] = self::files( $kind, array_diff( $kind->queue, $had[ $i ][0] ), $had[ $i ][0], 1 === $i ? $html : '' );
			list( $kind->queue, $kind->done, $kind->to_do ) = $had[ $i ];
		}
		return array(
			'html'    => $html,
			'scripts' => $out[0],
			'styles'  => $out[1],
		);
	}

	/** The files of handles, those they depend on first. What the page has anyway is left out. */
	private static function files( $kind, array $handles, array $queue, $html ) {
		$list = new \WP_Dependencies();
		// Asked on a copy: nothing is marked as printed.
		$list->registered = $kind->registered;
		$list->all_deps( $queue );
		$there       = array_merge( $list->to_do, $kind->done );
		$list->to_do = array();
		$list->all_deps( $handles );
		$out = array();
		foreach ( array_diff( $list->to_do, $there ) as $handle ) {
			$one = $kind->registered[ $handle ];
			$src = $one->src ? $one->src : '';
			// The version of a file of WordPress is not in its address.
			$src = $src && $one->ver ? add_query_arg( 'ver', $one->ver, $src ) : $src;
			$src = $src && preg_match( '#^/(?!/)#', $src ) ? site_url( $src ) : $src;
			$row = array_filter(
				array(
					'src'    => $src && false === strpos( $html, esc_url( $src ) ) ? $src : '',
					'before' => self::text( $one, 'data' ) . self::text( $one, 'before' ),
					'after'  => self::text( $one, 'after' ),
				)
			);
			if ( $row ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	private static function text( $one, $key ) {
		return isset( $one->extra[ $key ] ) ? implode( "\n", array_filter( (array) $one->extra[ $key ], 'is_string' ) ) : '';
	}
}
