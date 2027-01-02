<?php
/**
 * Payments as a CSV file.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Exporter;

defined( 'ABSPATH' ) || exit;

/**
 * With the filters of the list, for the accountant.
 *
 * @internal
 */
class Export {

	const ACTION = 'liberonda_forms_payments_export';

	/** Add hooks. */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'download' ) );
	}

	/** Address of the file; the panel adds the filters. */
	public static function url() {
		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'_wpnonce' => wp_create_nonce( self::ACTION ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/** admin-post.php?action=liberonda_forms_payments_export. */
	public static function download() {
		if ( ! current_user_can( 'liberonda_forms_read_entries' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'liberonda-forms' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$args = array_intersect_key( wp_unslash( $_GET ), array_flip( array_diff( Listing::ARGS, array( 'page', 'per_page' ) ) ) );
		$bad  = Listing::check( $args );
		if ( $bad ) {
			wp_die( esc_html( $bad->get_error_message() ), '', array( 'response' => 400 ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="liberonda-forms-payments-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		self::write( $args, fopen( 'php://output', 'w' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the stream of a download.
		exit;
	}

	/** Write the whole file to a stream. */
	public static function write( array $args, $out ) {
		$mark = Exporter::separator();
		$line = static function ( array $cells ) use ( $out, $mark ) {
			fputcsv( $out, array_map( array( Exporter::class, 'cell' ), $cells ), $mark, '"', '' );
		};
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the stream of a download.
		$line(
			array(
				__( 'Number', 'liberonda-forms' ),
				__( 'Date (UTC)', 'liberonda-forms' ),
				__( 'Paid on (UTC)', 'liberonda-forms' ),
				__( 'Status', 'liberonda-forms' ),
				__( 'Amount', 'liberonda-forms' ),
				__( 'Given back', 'liberonda-forms' ),
				__( 'Currency', 'liberonda-forms' ),
				__( 'How it was paid', 'liberonda-forms' ),
				__( 'Test', 'liberonda-forms' ),
				__( 'Form', 'liberonda-forms' ),
				__( 'Entry', 'liberonda-forms' ),
				__( 'E-mail address', 'liberonda-forms' ),
				__( 'Discount code', 'liberonda-forms' ),
				__( 'Payment reference', 'liberonda-forms' ),
				__( 'Number at the provider', 'liberonda-forms' ),
			)
		);
		$args['per_page'] = 200;
		// A payment made meanwhile would push rows to the next page: a row is written once.
		$seen = array();
		for ( $page = 1; ; $page++ ) {
			$args['page'] = $page;
			$rows         = Listing::query( $args )['rows'];
			foreach ( $rows as $row ) {
				if ( isset( $seen[ $row['id'] ] ) ) {
					continue;
				}
				$seen[ $row['id'] ] = true;

				$item = Listing::item( $row );
				$line(
					array(
						$row['id'],
						$row['created_at'],
						(string) $row['paid_at'],
						$item['state_name'],
						$item['amount'],
						Units::decimal( $row['refunded'], $row['currency'] ),
						$row['currency'],
						$item['method'],
						'test' === $row['mode'] ? __( 'Yes', 'liberonda-forms' ) : '',
						$item['form_title'],
						$row['entry_id'] ? $row['entry_id'] : '',
						$item['who'],
						$row['code'],
						$item['reference'],
						'' !== $row['charge'] ? $row['charge'] : $row['ref'],
					)
				);
			}
			fflush( $out );
			if ( count( $rows ) < 200 ) {
				break;
			}
		}
	}
}
