<?php
/**
 * The statistics as CSV files.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Stats;

use Liberonda\Forms\Exporter;

defined( 'ABSPATH' ) || exit;

/**
 * What the page shows, one number on each line, for a spreadsheet.
 *
 * @internal
 */
class Download {

	/** Answers admin-post.php?action=liberonda_forms_stats&what=visits or answers. */
	public static function send() {
		if ( ! current_user_can( 'liberonda_forms_read_entries' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'liberonda-forms' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'liberonda_forms_stats' );
		$request = wp_unslash( $_GET );
		$answers = isset( $request['what'] ) && 'answers' === $request['what'];
		$args    = Routes::filters( $request );
		$found   = $answers ? Reports::of( $args ) : Figures::of( isset( $args['form'] ) ? absint( $args['form'] ) : 0, isset( $args['from'] ) ? $args['from'] : '', isset( $args['to'] ) ? $args['to'] : '' );
		if ( is_wp_error( $found ) ) {
			$data = $found->get_error_data();
			wp_die( esc_html( $found->get_error_message() ), '', array( 'response' => isset( $data['status'] ) ? (int) $data['status'] : 400 ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="liberonda-forms-' . ( $answers ? 'answers' : 'statistics' ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		self::write( fopen( 'php://output', 'w' ), $answers ? self::answer_lines( $found ) : self::visit_lines( $found ) );
		exit;
	}

	/**
	 * Writes lines to a stream.
	 *
	 * @param resource $out   Stream.
	 * @param array[]  $lines Lines of cells.
	 */
	public static function write( $out, array $lines ) {
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the stream of a download.
		$mark = Exporter::separator();
		foreach ( $lines as $line ) {
			fputcsv( $out, array_map( array( Exporter::class, 'cell' ), $line ), $mark, '"', '' );
		}
	}

	/** Lines for the numbers of the forms. */
	public static function visit_lines( array $found ): array {
		$lines = array( array( __( 'What', 'liberonda-forms' ), __( 'Item', 'liberonda-forms' ), __( 'Views', 'liberonda-forms' ), __( 'Started', 'liberonda-forms' ), __( 'Sent', 'liberonda-forms' ) ) );
		foreach ( $found['days'] as $day ) {
			$lines[] = array( __( 'Day', 'liberonda-forms' ), $day['day'], $day['views'], $day['starts'], $day['sent'] );
		}
		$groups = array(
			'device' => __( 'Device', 'liberonda-forms' ),
			'source' => __( 'Page', 'liberonda-forms' ),
			'ref'    => __( 'Came from', 'liberonda-forms' ),
			'lang'   => __( 'Language', 'liberonda-forms' ),
		);
		foreach ( $groups as $group => $name ) {
			foreach ( $found[ $group ] as $row ) {
				$lines[] = array( $name, $row['label'], $row['views'], '', $row['sent'] );
			}
		}
		$left = isset( $found['left'] ) ? $found['left'] : array();
		if ( $left ) {
			$lines[] = array();
			$lines[] = array( __( 'Last field before leaving', 'liberonda-forms' ), __( 'People', 'liberonda-forms' ) );
			foreach ( $left as $row ) {
				$lines[] = array( $row['label'], $row['n'] );
			}
		}
		return $lines;
	}

	/** Lines for the summary of the answers. */
	public static function answer_lines( array $found ): array {
		$lines = array( array( __( 'Question', 'liberonda-forms' ), __( 'Answer', 'liberonda-forms' ), __( 'How many', 'liberonda-forms' ), __( 'Percent', 'liberonda-forms' ) ) );
		foreach ( $found['cards'] as $card ) {
			$name    = ( '' === $card['group'] ? '' : $card['group'] . ': ' ) . $card['label'];
			$lines[] = array( $name, __( 'Entries with an answer', 'liberonda-forms' ), $card['answered'], self::percent( $card['answered'], $found['read'] ) );
			foreach ( isset( $card['facts'] ) ? $card['facts'] : array() as $fact ) {
				$lines[] = array( $name, $fact[0], $fact[1], '' );
			}
			if ( isset( $card['nps'] ) ) {
				$lines[] = array( $name, __( 'Recommendation score', 'liberonda-forms' ), $card['nps']['score'], '' );
				foreach ( $card['nps']['groups'] as $group ) {
					$lines[] = array( $name, $group['label'], $group['n'], self::percent( $group['n'], $card['rows'] ) );
				}
			}
			foreach ( array( 'bars', 'series', 'words' ) as $part ) {
				foreach ( isset( $card[ $part ] ) ? $card[ $part ] : array() as $bar ) {
					$lines[] = array( $name, $bar['label'], $bar['n'], self::percent( $bar['n'], $card['rows'] ) );
				}
			}
			foreach ( isset( $card['places'] ) ? $card['places'] : array() as $place ) {
				/* translators: %s: a choice that people put in order. */
				$lines[] = array( $name, sprintf( __( '%s: average place', 'liberonda-forms' ), $place['label'] ), $place['text'], '' );
			}
			foreach ( isset( $card['table'] ) ? $card['table']['rows'] : array() as $row ) {
				foreach ( $card['table']['columns'] as $i => $column ) {
					$lines[] = array( $name, $row['label'] . ': ' . $column, $row['cells'][ $i ], self::percent( $row['cells'][ $i ], $row['total'] ) );
				}
			}
		}
		return $lines;
	}

	private static function percent( $n, $of ): string {
		return $of ? Numbers::show( 100 * $n / $of ) : '';
	}
}
