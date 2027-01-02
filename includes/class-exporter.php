<?php
/**
 * Entries as CSV or JSON files.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- read in batches.

/**
 * Streamed in batches, with the filters of the list.
 */
class Exporter {

	const BATCH = 200;

	/** Add hooks. */
	public static function init() {
		add_action( 'admin_post_liberonda_forms_export', array( self::class, 'download' ) );
	}

	/** admin-post.php?action=liberonda_forms_export. */
	public static function download() {
		if ( ! current_user_can( 'liberonda_forms_read_entries' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'liberonda-forms' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'liberonda_forms_export' );
		$request = wp_unslash( $_GET );
		$format  = isset( $request['format'] ) && 'json' === $request['format'] ? 'json' : 'csv';
		$args    = self::filters( $request );
		$bad     = Entry_Search::check( $args );
		if ( $bad ) {
			wp_die( esc_html( $bad->get_error_message() ), '', array( 'response' => 400 ) );
		}
		nocache_headers();
		header( 'Content-Type: ' . ( 'json' === $format ? 'application/json' : 'text/csv' ) . '; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="liberonda-forms-' . gmdate( 'Y-m-d' ) . '.' . $format . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		$out = fopen( 'php://output', 'w' );
		self::write( $format, $args, $out, isset( $request['rows'] ) && 'lines' === $request['rows'] );
		exit;
	}

	/** The filters among what stands in the address of a download. */
	public static function filters( array $request ) {
		return array_intersect_key( $request, array_flip( array_diff( Entry_Search::ARGS, array( 'only' ) ) ) );
	}

	/**
	 * A cell that a spreadsheet will not run as a formula, also when it splits the
	 * cell at a separator, a tab or a line break. Plain numbers stay numbers.
	 */
	public static function cell( $value ) {
		$value = (string) $value;
		$safe  = preg_replace( '/(^|[,;\t\r\n])([ "]*+)(?![+\-]?\d+(?:[.,]\d+)?[ "]*(?:$|[,;\t\r\n]))([=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}])/u', "$1$2'$3", $value );
		$safe  = null === $safe ? "'" . $value : $safe;
		return preg_match( '/^[\t\r\n]/', $safe ) ? "'" . $safe : $safe;
	}

	/** What a spreadsheet of the site's language splits at: where the comma marks decimals, the semicolon. */
	public static function separator() {
		$mark = (string) Languages::in(
			get_locale(),
			static function () {
				global $wp_locale;
				return isset( $wp_locale->number_format['decimal_point'] ) ? $wp_locale->number_format['decimal_point'] : '.';
			}
		);
		$chosen = Submission::filtered( 'liberonda_forms_csv_separator', ',' === $mark ? ';' : ',' );
		// One byte that the rest of the format does not use.
		return is_string( $chosen ) && 1 === strlen( $chosen ) && false === strpos( "\"\r\n", $chosen ) ? $chosen : ',';
	}

	/** A status as the panel calls it; what a filter made of it stays. */
	private static function status( $status ) {
		$names = array(
			'new'        => __( 'New', 'liberonda-forms' ),
			'read'       => __( 'Read', 'liberonda-forms' ),
			'archived'   => __( 'Archived', 'liberonda-forms' ),
			'quarantine' => __( 'In quarantine', 'liberonda-forms' ),
			'spam'       => __( 'Spam', 'liberonda-forms' ),
			'trash'      => __( 'In the bin', 'liberonda-forms' ),
		);
		return isset( $names[ $status ] ) ? $names[ $status ] : $status;
	}

	private static function batch( array $filters, $after ) {
		global $wpdb;
		list( $where, $params ) = Entries::where( $filters );
		$params                 = array_merge( array( Install::table( 'entries' ) ), $params, array( $after, self::BATCH ) );
		// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- conditions are literals with their placeholders.
		return (array) $wpdb->get_col( $wpdb->prepare( "SELECT e.id FROM %i e WHERE $where AND e.id > %d ORDER BY e.id LIMIT %d", $params ) );
	}

	/**
	 * Column keys and titles for the entries that match.
	 *
	 * @param array $filters Filters.
	 * @param bool  $lines   Whether each answer in the rows of a group has a column: "people.name".
	 */
	private static function columns( array $filters, $lines = false ) {
		global $wpdb;
		list( $where, $params ) = Entries::where( $filters );
		$params                 = array_merge( array( Install::table( 'entries' ) ), $params );
		// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- as above.
		$found   = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT e.form_id, e.version FROM %i e WHERE $where ORDER BY e.form_id, e.version DESC", $params ), ARRAY_A );
		$columns = array();
		foreach ( (array) $found as $row ) {
			$doc = Entries::doc( array( 'form_id' => (int) $row['form_id'], 'version' => (int) $row['version'] ) );
			foreach ( (array) ( isset( $doc['fields'] ) ? $doc['fields'] : array() ) as $field ) {
				if ( $lines && 'repeater' === $field['type'] ) {
					$name = '' !== (string) $field['label'] ? Merge_Tags::label( $field['label'] ) : $field['key'];
					foreach ( Repeater\View::inputs( $field ) as $inner ) {
						$columns += array( $field['key'] . '.' . $inner['key'] => $name . ': ' . Repeater\View::label( $inner ) );
					}
					continue;
				}
				if ( ! in_array( $field['type'], Merge_Tags::NO_INPUT, true ) && ! isset( $columns[ $field['key'] ] ) ) {
					$columns[ $field['key'] ] = '' !== (string) $field['label'] ? Merge_Tags::label( $field['label'] ) : $field['key'];
				}
			}
		}
		return $columns;
	}

	/** The rows of a group by the keys of their fields: array of { key: text }. */
	private static function table( array $table ) {
		$keys = array_column( $table['columns'], 'key' );
		return array_map(
			static function ( $row ) use ( $keys ) {
				return array_combine( $keys, $row['cells'] );
			},
			$table['rows']
		);
	}

	/**
	 * Write the whole export to a stream.
	 *
	 * @param string   $format  csv or json.
	 * @param array    $filters Filters.
	 * @param resource $out     Stream.
	 * @param bool     $lines   CSV: a line for each row of a group, with the other answers repeated,
	 *                          instead of all the rows in one cell.
	 */
	public static function write( $format, array $filters, $out, $lines = false ) {
		$columns = self::columns( $filters, $lines && 'csv' === $format );
		$fixed   = array(
			'id'         => __( 'Number', 'liberonda-forms' ),
			'form_id'    => __( 'Form', 'liberonda-forms' ),
			'created_at' => __( 'Date (UTC)', 'liberonda-forms' ),
			'status'     => __( 'Status', 'liberonda-forms' ),
			'lang'       => __( 'Language', 'liberonda-forms' ),
			'source_url' => __( 'Page', 'liberonda-forms' ),
		);
		// Only where somebody was asked for money.
		$paid   = Payments\Tags::asked( $filters );
		$fixed += $paid ? Payments\Tags::columns() : array();
		if ( 'json' === $format ) {
			fwrite( $out, '[' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the stream of a download.
		} else {
			fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the stream of a download.
			$mark = self::separator();
			// After the number of the form, its title.
			$titles = array_values( $fixed );
			array_splice( $titles, 2, 0, array( __( 'Form title', 'liberonda-forms' ) ) );
			fputcsv( $out, array_map( array( self::class, 'cell' ), array_merge( $titles, array_values( $columns ) ) ), $mark, '"', '' );
		}
		$after = 0;
		$first = true;
		do {
			$ids = self::batch( $filters, $after );
			foreach ( $ids as $id ) {
				$after = (int) $id;
				$entry = Entries::get( $after );
				if ( ! $entry ) {
					continue;
				}
				$rows   = array();
				$tables = array();
				foreach ( Merge_Tags::rows( Entries::doc( $entry ), $entry, array( 'mask' => false ) ) as $row ) {
					$rows[ $row['key'] ] = 'password' === $row['type'] ? '' : $row['text'];
					if ( ! empty( $row['table'] ) ) {
						$tables[ $row['key'] ] = array( $row['text'], self::table( $row['table'] ) );
					}
				}
				$base = array();
				$entry += $paid ? Payments\Tags::export( $entry['id'] ) : array();
				foreach ( array_keys( $fixed ) as $key ) {
					$base[ $key ] = $entry[ $key ];
				}
				$filtered = Submission::filtered( 'liberonda_forms_export_row', $base + array( 'fields' => $rows ), $entry, $format );
				// The columns are already written: a filter changes values, not which there are.
				if ( is_array( $filtered ) && isset( $filtered['fields'] ) && is_array( $filtered['fields'] ) ) {
					$base = array_replace( $base, array_intersect_key( $filtered, $base ) );
					$rows = array_map( 'strval', array_filter( $filtered['fields'], 'is_scalar' ) );
				}
				// What a filter wrote in place of the rows is one text.
				foreach ( $tables as $key => $table ) {
					if ( ! isset( $rows[ $key ] ) || $rows[ $key ] !== $table[0] ) {
						unset( $tables[ $key ] );
					}
				}
				if ( 'json' === $format ) {
					$rows = array_replace( $rows, array_map( 'end', $tables ) );
					fwrite( $out, ( $first ? '' : ',' ) . "\n" . wp_json_encode( $base + array( 'fields' => (object) $rows ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the stream of a download.
					$first = false;
					continue;
				}
				$doc            = Entries::doc( $entry );
				$base['status'] = self::status( $base['status'] );
				$line           = array_values( $base );
				array_splice( $line, 2, 0, array( isset( $doc['title'] ) ? Merge_Tags::plain( $doc['title'] ) : '' ) );
				$tables = $lines ? array_map( 'end', $tables ) : array();
				$count  = $tables ? max( array_map( 'count', $tables ) ) : 1;
				for ( $n = 0; $n < $count; $n++ ) {
					$cells = $line;
					foreach ( array_keys( $columns ) as $key ) {
						$parts = explode( '.', $key, 2 );
						if ( isset( $parts[1] ) ) {
							$cells[] = isset( $tables[ $parts[0] ][ $n ][ $parts[1] ] ) ? $tables[ $parts[0] ][ $n ][ $parts[1] ] : '';
						} else {
							$cells[] = isset( $rows[ $key ] ) ? $rows[ $key ] : '';
						}
					}
					fputcsv( $out, array_map( array( self::class, 'cell' ), $cells ), $mark, '"', '' );
				}
			}
			fflush( $out );
		} while ( count( $ids ) === self::BATCH );
		if ( 'json' === $format ) {
			fwrite( $out, "\n]\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the stream of a download.
		}
	}
}
