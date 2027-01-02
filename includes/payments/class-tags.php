<?php
/**
 * What the payment of an entry says in texts: placeholders, lists and files.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Payments;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Install;

defined( 'ABSPATH' ) || exit;

/**
 * {payment:amount}, {payment:status}, {payment:method}, {payment:reference} and {payment:link}.
 * Without a payment they are empty.
 *
 * @internal
 */
class Tags {

	const NAMES = array( 'amount', 'status', 'method', 'reference', 'link' );

	/** Names of the states. */
	public static function states(): array {
		return array(
			'waiting'    => __( 'To be paid', 'liberonda-forms' ),
			'processing' => __( 'On its way', 'liberonda-forms' ),
			'paid'       => __( 'Paid', 'liberonda-forms' ),
			'partly'     => __( 'Partly given back', 'liberonda-forms' ),
			'refunded'   => __( 'Given back', 'liberonda-forms' ),
			'failed'     => __( 'Did not succeed', 'liberonda-forms' ),
			'expired'    => __( 'Not paid in time', 'liberonda-forms' ),
			'review'     => __( 'To be checked', 'liberonda-forms' ),
		);
	}

	/** A state as people read it. */
	public static function state( $state ): string {
		$names = self::states();
		return isset( $names[ $state ] ) ? $names[ $state ] : (string) $state;
	}

	/** With what it was, or will be, paid. */
	public static function method( array $row ): string {
		$name = '' === $row['provider'] ? '' : Gateways::name( $row['provider'] );
		$how  = isset( $row['details']['method'] ) ? (string) $row['details']['method'] : '';
		return '' !== $how && $how !== $name ? trim( $name . ' (' . $how . ')' ) : $name;
	}

	/**
	 * A placeholder.
	 *
	 * @param string $name What stands after the colon.
	 * @param array  $ctx  { doc, entry, lang }.
	 * @return string|null Null when there is no such name.
	 */
	public static function value( $name, array $ctx ) {
		if ( ! in_array( $name, self::NAMES, true ) ) {
			return null;
		}
		$lang = ! empty( $ctx['lang'] ) ? (string) $ctx['lang'] : get_locale();
		if ( ! empty( $ctx['entry']['sample'] ) ) {
			$sample = array(
				'amount'    => Units::show( 4900, empty( $ctx['doc']['settings'] ) ? 'EUR' : Form_Settings::currency( $ctx['doc'] ), $lang ),
				'status'    => self::state( 'paid' ),
				'method'    => 'Stripe',
				'reference' => '0123456789abcdef',
				'link'      => home_url( '/' ),
			);
			return $sample[ $name ];
		}
		$row = empty( $ctx['entry']['id'] ) ? null : Store::of_entry( (int) $ctx['entry']['id'] );
		if ( ! $row ) {
			return '';
		}
		switch ( $name ) {
			case 'amount':
				return Units::show( $row['amount'], $row['currency'], $lang );
			case 'status':
				return self::state( $row['state'] );
			case 'method':
				return self::method( $row );
			case 'reference':
				return Flow::reference( $row );
		}
		return Page::url( $row );
	}

	/** "€49.00, Paid", for the place of the payment among the answers. */
	public static function line( array $entry, $lang = '' ): string {
		$row = empty( $entry['id'] ) ? null : Store::of_entry( (int) $entry['id'] );
		return $row ? Units::show( $row['amount'], $row['currency'], '' !== (string) $lang ? $lang : get_locale() ) . ', ' . self::state( $row['state'] ) : '';
	}

	/** The payment of an entry in the panel, short. */
	public static function short( $entry_id ) {
		$row = Store::of_entry( (int) $entry_id );
		return $row ? array(
			'id'     => $row['id'],
			'state'  => $row['state'],
			'mode'   => $row['mode'],
			'amount' => Units::show( $row['amount'], $row['currency'], get_user_locale() ),
			'method' => self::method( $row ),
		) : null;
	}

	/** What goes into a file with the entry. */
	public static function export( $entry_id ): array {
		$row = Store::of_entry( (int) $entry_id );
		return array(
			'payment_state'     => $row ? self::state( $row['state'] ) : '',
			'payment_amount'    => $row ? Units::decimal( $row['amount'], $row['currency'] ) : '',
			'payment_currency'  => $row ? $row['currency'] : '',
			'payment_method'    => $row ? self::method( $row ) : '',
			'payment_reference' => $row ? Flow::reference( $row ) : '',
		);
	}

	/** Whether any entry a filter of the list finds has a payment. */
	public static function asked( array $filters ): bool {
		global $wpdb;
		list( $where, $params ) = Entries::where( $filters );
		$params                 = array_merge( array( Store::table(), Install::table( 'entries' ) ), $params );
		// phpcs:ignore WordPress.DB -- conditions are literals with their placeholders.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i p INNER JOIN %i e ON e.id = p.entry_id WHERE $where LIMIT 1", $params ) );
	}

	/** Names of the columns of export(). */
	public static function columns(): array {
		return array(
			'payment_state'     => __( 'Payment', 'liberonda-forms' ),
			'payment_amount'    => __( 'Amount', 'liberonda-forms' ),
			'payment_currency'  => __( 'Currency', 'liberonda-forms' ),
			'payment_method'    => __( 'How it was paid', 'liberonda-forms' ),
			'payment_reference' => __( 'Payment reference', 'liberonda-forms' ),
		);
	}

	/** Personal data about the payments of an entry, for the export of WordPress. */
	public static function personal( $entry_id ): array {
		$out = array();
		foreach ( Store::rows_of( (int) $entry_id ) as $row ) {
			$parts = array( Units::show( $row['amount'], $row['currency'], get_locale() ), self::state( $row['state'] ), self::method( $row ), Flow::reference( $row ), (string) $row['paid_at'] );
			$out[] = array(
				'name'  => __( 'Payment', 'liberonda-forms' ),
				'value' => implode( ', ', array_filter( $parts, 'strlen' ) ),
			);
		}
		return $out;
	}
}
