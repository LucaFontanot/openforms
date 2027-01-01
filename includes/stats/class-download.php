<?php
/**
 * The statistics as CSV files.
 *
 * @package OpenForms
 */

namespace OpenForms\Stats;

use OpenForms\Exporter;

defined( 'ABSPATH' ) || exit;

/**
 * What the page shows, one number on each line, for a spreadsheet.
 *
 * @internal
 */
class Download {

	/** Answers admin-post.php?action=opf_stats&what=visits or answers. */
	public static function send() {
		if ( ! current_user_can( 'opf_read_entries' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'openforms' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'opf_stats' );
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
		header( 'Content-Disposition: attachment; filename="openforms-' . ( $answers ? 'answers' : 'statistics' ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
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
		$lines = array( array( __( 'What', 'openforms' ), __( 'Item', 'openforms' ), __( 'Views', 'openforms' ), __( 'Started', 'openforms' ), __( 'Sent', 'openforms' ) ) );
		foreach ( $found['days'] as $day ) {
			$lines[] = array( __( 'Day', 'openforms' ), $day['day'], $day['views'], $day['starts'], $day['sent'] );
		}
		$groups = array(
			'device' => __( 'Device', 'openforms' ),
			'source' => __( 'Page', 'openforms' ),
			'ref'    => __( 'Came from', 'openforms' ),
			'lang'   => __( 'Language', 'openforms' ),
		);
		foreach ( $groups as $group => $name ) {
			foreach ( $found[ $group ] as $row ) {
				$lines[] = array( $name, $row['label'], $row['views'], '', $row['sent'] );
			}
		}
		$left = isset( $found['left'] ) ? $found['left'] : array();
		if ( $left ) {
			$lines[] = array();
			$lines[] = array( __( 'Last field before leaving', 'openforms' ), __( 'People', 'openforms' ) );
			foreach ( $left as $row ) {
				$lines[] = array( $row['label'], $row['n'] );
			}
		}
		return $lines;
	}

	/** Lines for the summary of the answers. */
	public static function answer_lines( array $found ): array {
		$lines = array( array( __( 'Question', 'openforms' ), __( 'Answer', 'openforms' ), __( 'How many', 'openforms' ), __( 'Percent', 'openforms' ) ) );
		foreach ( $found['cards'] as $card ) {
			$name    = ( '' === $card['group'] ? '' : $card['group'] . ': ' ) . $card['label'];
			$lines[] = array( $name, __( 'Entries with an answer', 'openforms' ), $card['answered'], self::percent( $card['answered'], $found['read'] ) );
			foreach ( isset( $card['facts'] ) ? $card['facts'] : array() as $fact ) {
				$lines[] = array( $name, $fact[0], $fact[1], '' );
			}
			if ( isset( $card['nps'] ) ) {
				$lines[] = array( $name, __( 'Recommendation score', 'openforms' ), $card['nps']['score'], '' );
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
				$lines[] = array( $name, sprintf( __( '%s: average place', 'openforms' ), $place['label'] ), $place['text'], '' );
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
