<?php
/**
 * Entries as CSV or JSON files.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- read in batches.

/**
 * Streamed in batches, with the filters of the list.
 */
class Exporter {

	const BATCH = 200;

	/** Add hooks. */
	public static function init() {
		add_action( 'admin_post_opf_export', array( self::class, 'download' ) );
	}

	/** admin-post.php?action=opf_export. */
	public static function download() {
		if ( ! current_user_can( 'opf_read_entries' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'openforms' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'opf_export' );
		$request = wp_unslash( $_GET );
		$format  = isset( $request['format'] ) && 'json' === $request['format'] ? 'json' : 'csv';
		$args    = self::filters( $request );
		$bad     = Entry_Search::check( $args );
		if ( $bad ) {
			wp_die( esc_html( $bad->get_error_message() ), '', array( 'response' => 400 ) );
		}
		nocache_headers();
		header( 'Content-Type: ' . ( 'json' === $format ? 'application/json' : 'text/csv' ) . '; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="openforms-' . gmdate( 'Y-m-d' ) . '.' . $format . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		$out = fopen( 'php://output', 'w' );
		self::write( $format, $args, $out );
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
	private static function separator() {
		$mark = (string) Languages::in(
			get_locale(),
			static function () {
				global $wp_locale;
				return isset( $wp_locale->number_format['decimal_point'] ) ? $wp_locale->number_format['decimal_point'] : '.';
			}
		);
		$chosen = Submission::filtered( 'openforms_csv_separator', ',' === $mark ? ';' : ',' );
		// One byte that the rest of the format does not use.
		return is_string( $chosen ) && 1 === strlen( $chosen ) && false === strpos( "\"\r\n", $chosen ) ? $chosen : ',';
	}

	/** A status as the panel calls it; what a filter made of it stays. */
	private static function status( $status ) {
		$names = array(
			'new'        => __( 'New', 'openforms' ),
			'read'       => __( 'Read', 'openforms' ),
			'archived'   => __( 'Archived', 'openforms' ),
			'quarantine' => __( 'In quarantine', 'openforms' ),
			'spam'       => __( 'Spam', 'openforms' ),
			'trash'      => __( 'In the bin', 'openforms' ),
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

	/** Column keys and titles for the entries that match. */
	private static function columns( array $filters ) {
		global $wpdb;
		list( $where, $params ) = Entries::where( $filters );
		$params                 = array_merge( array( Install::table( 'entries' ) ), $params );
		// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- as above.
		$found   = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT e.form_id, e.version FROM %i e WHERE $where ORDER BY e.form_id, e.version DESC", $params ), ARRAY_A );
		$columns = array();
		foreach ( (array) $found as $row ) {
			$doc = Entries::doc( array( 'form_id' => (int) $row['form_id'], 'version' => (int) $row['version'] ) );
			foreach ( (array) ( isset( $doc['fields'] ) ? $doc['fields'] : array() ) as $field ) {
				if ( ! in_array( $field['type'], Merge_Tags::NO_INPUT, true ) && ! isset( $columns[ $field['key'] ] ) ) {
					$columns[ $field['key'] ] = '' !== (string) $field['label'] ? Merge_Tags::label( $field['label'] ) : $field['key'];
				}
			}
		}
		return $columns;
	}

	/** Write the whole export to a stream. */
	public static function write( $format, array $filters, $out ) {
		$columns = self::columns( $filters );
		$fixed   = array(
			'id'         => __( 'Number', 'openforms' ),
			'form_id'    => __( 'Form', 'openforms' ),
			'created_at' => __( 'Date (UTC)', 'openforms' ),
			'status'     => __( 'Status', 'openforms' ),
			'lang'       => __( 'Language', 'openforms' ),
			'source_url' => __( 'Page', 'openforms' ),
		);
		if ( 'json' === $format ) {
			fwrite( $out, '[' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the stream of a download.
		} else {
			fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the stream of a download.
			$mark = self::separator();
			// After the number of the form, its title.
			$titles = array_values( $fixed );
			array_splice( $titles, 2, 0, array( __( 'Form title', 'openforms' ) ) );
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
				$rows = array();
				foreach ( Merge_Tags::rows( Entries::doc( $entry ), $entry, array( 'mask' => false ) ) as $row ) {
					$rows[ $row['key'] ] = 'password' === $row['type'] ? '' : $row['text'];
				}
				$base = array();
				foreach ( array_keys( $fixed ) as $key ) {
					$base[ $key ] = $entry[ $key ];
				}
				$filtered = Submission::filtered( 'openforms_export_row', $base + array( 'fields' => $rows ), $entry, $format );
				// The columns are already written: a filter changes values, not which there are.
				if ( is_array( $filtered ) && isset( $filtered['fields'] ) && is_array( $filtered['fields'] ) ) {
					$base = array_replace( $base, array_intersect_key( $filtered, $base ) );
					$rows = array_map( 'strval', array_filter( $filtered['fields'], 'is_scalar' ) );
				}
				if ( 'json' === $format ) {
					fwrite( $out, ( $first ? '' : ',' ) . "\n" . wp_json_encode( $base + array( 'fields' => (object) $rows ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the stream of a download.
					$first = false;
					continue;
				}
				$doc            = Entries::doc( $entry );
				$base['status'] = self::status( $base['status'] );
				$line           = array_values( $base );
				array_splice( $line, 2, 0, array( isset( $doc['title'] ) ? Merge_Tags::plain( $doc['title'] ) : '' ) );
				foreach ( array_keys( $columns ) as $key ) {
					$line[] = isset( $rows[ $key ] ) ? $rows[ $key ] : '';
				}
				fputcsv( $out, array_map( array( self::class, 'cell' ), $line ), $mark, '"', '' );
			}
			fflush( $out );
		} while ( count( $ids ) === self::BATCH );
		if ( 'json' === $format ) {
			fwrite( $out, "\n]\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the stream of a download.
		}
	}
}
