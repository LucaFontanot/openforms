<?php
/**
 * The numbers of the page "Statistics".
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Stats;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Fields;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Install;
use Liberonda\Forms\Rest;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * One period beside the one before it.
 *
 * @internal
 */
class Figures {

	/** Longest period, in days. */
	const LONGEST = 1100;

	/** Most rows of a list; the rest is "other". */
	const ROWS = 50;

	/**
	 * Numbers of one form, or of all of them together.
	 *
	 * @param int    $form_id Form, 0 for all.
	 * @param string $from    First day, empty for 30 days ago.
	 * @param string $to      Last day, empty for today.
	 * @return array|\WP_Error
	 */
	public static function of( $form_id, $from = '', $to = '' ) {
		$to   = '' === $to ? wp_date( 'Y-m-d' ) : $to;
		$from = '' === $from ? self::shift( $to, -29 ) : $from;
		if ( ! self::is_day( $from ) || ! self::is_day( $to ) || $from > $to ) {
			return Rest::error( 'liberonda_forms_bad_filter', __( 'Choose a first day that is not after the last one.', 'liberonda-forms' ) );
		}
		$length = self::length( $from, $to );
		if ( $length > self::LONGEST ) {
			return Rest::error( 'liberonda_forms_bad_filter', __( 'Choose three years at most.', 'liberonda-forms' ) );
		}
		$form = $form_id ? Forms::get( $form_id ) : null;
		if ( $form_id && ! $form ) {
			return Rest::error( 'liberonda_forms_not_found', __( 'This form does not exist.', 'liberonda-forms' ), 404 );
		}
		return Store::cached(
			array( 'figures', $form_id, $from, $to, wp_date( 'Y-m-d' ), Settings::get( 'stats.enabled' ) ),
			static function () use ( $form_id, $form, $from, $to, $length ) {
				return self::work_out( $form_id, $form, $from, $to, $length );
			}
		);
	}

	private static function work_out( $form_id, $form, $from, $to, $length ): array {
		$ids    = $form_id ? array( (int) $form_id ) : array_map( 'intval', array_column( Forms::names(), 'id' ) );
		$main   = array( 'view', 'start', 'sent' );
		$before = array( self::shift( $from, -$length ), self::shift( $from, -1 ) );
		$now    = Store::sums( $ids, $from, $to, $main, 'day' );
		$then   = Store::sums( $ids, $before[0], $before[1], $main, 'day' );
		$kinds  = array( 'time' );
		foreach ( array( 'device', 'source', 'ref', 'lang' ) as $group ) {
			array_push( $kinds, 'view_' . $group, 'sent_' . $group );
		}
		if ( $form ) {
			array_push( $kinds, 'page', 'last', 'last_page' );
		}
		$items = Store::sums( $ids, $from, $to, $kinds, 'item' );
		$past  = Store::sums( $ids, $before[0], $before[1], array( 'time' ), 'item' );
		$days  = array();
		for ( $n = 0; $n < $length; $n++ ) {
			$day    = self::shift( $from, $n );
			$old    = self::shift( $before[0], $n );
			$days[] = array(
				'day'    => $day,
				'views'  => self::at( $now['view'], $day ),
				'starts' => self::at( $now['start'], $day ),
				'sent'   => self::at( $now['sent'], $day ),
				'before' => array( self::at( $then['view'], $old ), self::at( $then['start'], $old ), self::at( $then['sent'], $old ) ),
			);
		}
		$totals = self::totals( $now, $items['time'] );
		$doc    = $form ? Forms::published( $form_id ) : null;
		$doc    = $doc ? $doc : ( $form ? $form['doc'] : null );
		$out    = array(
			'form'    => (int) $form_id,
			'from'    => $from,
			'to'      => $to,
			'before'  => $before,
			'site'    => (bool) Settings::get( 'stats.enabled' ),
			'counted' => $doc ? Stats::on( $doc ) : (bool) Settings::get( 'stats.enabled' ),
			'status'  => $form ? $form['status'] : '',
			'totals'  => $totals,
			'past'    => self::totals( $then, $past['time'] ),
			'days'    => $days,
			'hours'   => self::hours( $form_id, $from, $to ),
		);
		foreach ( array( 'device', 'source', 'ref', 'lang' ) as $group ) {
			$out[ $group ] = self::listed( $group, $items[ 'view_' . $group ], $items[ 'sent_' . $group ] );
		}
		if ( $doc ) {
			$out['steps'] = self::steps( $doc, $totals, $items['page'] );
			$out['left']  = self::left( array( $doc, $form['doc'] ), $items['last'] );
			$pages        = self::pages( $doc );
			if ( count( $pages ) > 1 ) {
				$out['left_pages'] = array();
				foreach ( $pages as $page ) {
					$out['left_pages'][] = array(
						'label' => $page['label'],
						'n'     => self::at( $items['last_page'], $page['key'] ),
					);
				}
			}
		}
		return $out;
	}

	private static function at( array $list, $key ): int {
		return isset( $list[ $key ] ) ? $list[ $key ] : 0;
	}

	private static function totals( array $sums, array $times ): array {
		$views = array_sum( $sums['view'] );
		$sent  = array_sum( $sums['sent'] );
		return array(
			'views'  => $views,
			'starts' => array_sum( $sums['start'] ),
			'sent'   => $sent,
			'rate'   => Store::rate( $sent, $views ),
			'time'   => self::median( $times ),
		);
	}

	/**
	 * The time half of the people need, read between the steps it lies in.
	 *
	 * @param array $times Beginning of a step => how many.
	 * @return int|null Seconds.
	 */
	public static function median( array $times ) {
		$half = array_sum( $times ) / 2;
		$gone = 0;
		foreach ( Store::STEPS as $i => $step ) {
			$here = self::at( $times, $step );
			if ( $here && $gone + $here >= $half ) {
				$next = isset( Store::STEPS[ $i + 1 ] ) ? Store::STEPS[ $i + 1 ] : $step;
				return (int) round( $step + ( $next - $step ) * ( $half - $gone ) / $here );
			}
			$gone += $here;
		}
		return null;
	}

	/** Devices, pages, hosts or languages: the largest first, what is left over as one. */
	private static function listed( $group, array $views, array $sent ): array {
		$keys = array_map( 'strval', array_keys( $views + $sent ) );
		usort(
			$keys,
			static function ( $a, $b ) use ( $views, $sent ) {
				return array( self::at( $views, $b ), self::at( $sent, $b ), $a ) <=> array( self::at( $views, $a ), self::at( $sent, $a ), $b );
			}
		);
		$rest = array_merge( array_intersect( $keys, array( Store::OTHER ) ), array_slice( array_diff( $keys, array( Store::OTHER ) ), self::ROWS ) );
		$out  = array();
		foreach ( array_diff( $keys, $rest ) as $key ) {
			$out[] = Visit::named( $group, $key ) + array(
				'views' => self::at( $views, $key ),
				'sent'  => self::at( $sent, $key ),
			);
		}
		if ( $rest ) {
			$rest  = array_flip( $rest );
			$out[] = Visit::named( $group, Store::OTHER ) + array(
				'views' => array_sum( array_intersect_key( $views, $rest ) ),
				'sent'  => array_sum( array_intersect_key( $sent, $rest ) ),
			);
		}
		return $out;
	}

	/**
	 * The pages of a form, as visitors see them.
	 *
	 * @param array $doc Form.
	 * @return array[] key ('' for a first page without one), label.
	 */
	public static function pages( array $doc ): array {
		$pages = array();
		foreach ( $doc['fields'] as $i => $field ) {
			if ( 0 === $i && 'page' !== $field['type'] ) {
				$pages[] = array( '', '' );
			}
			if ( 'page' === $field['type'] ) {
				$pages[] = array( (string) $field['key'], trim( (string) $field['label'] ) );
			}
		}
		$out = array();
		foreach ( $pages as $n => $page ) {
			/* translators: %d: number of a page. */
			$number = sprintf( __( 'Page %d', 'liberonda-forms' ), $n + 1 );
			$named  = '' !== $page[1] && ! in_array( $page[1], array( 'New page', __( 'New page', 'liberonda-forms' ) ), true );
			$out[]  = array(
				'key'   => $page[0],
				'label' => $named ? $number . ': ' . $page[1] : $number,
			);
		}
		return $out;
	}

	/** From seeing the form to sending it, with its pages in between. */
	private static function steps( array $doc, array $totals, array $reached ): array {
		$steps = array(
			array( 'label' => __( 'Saw the form', 'liberonda-forms' ), 'n' => $totals['views'] ),
			array( 'label' => __( 'Started to fill it in', 'liberonda-forms' ), 'n' => $totals['starts'] ),
		);
		foreach ( array_slice( self::pages( $doc ), 1 ) as $page ) {
			$steps[] = array(
				/* translators: %s: name of a page of a form. */
				'label' => sprintf( __( 'Reached %s', 'liberonda-forms' ), $page['label'] ),
				'n'     => self::at( $reached, $page['key'] ),
			);
		}
		$steps[] = array( 'label' => __( 'Sent it', 'liberonda-forms' ), 'n' => $totals['sent'] );
		return $steps;
	}

	/** The last field people touched before they left, the most frequent first. */
	private static function left( array $docs, array $last ): array {
		$names = array();
		foreach ( $docs as $doc ) {
			foreach ( $doc['fields'] as $field ) {
				$names += array( $field['key'] => Fields::called( $field ) );
			}
		}
		arsort( $last );
		$out = array();
		foreach ( array_slice( $last, 0, self::ROWS, true ) as $key => $n ) {
			$out[] = array(
				'key'   => (string) $key,
				'label' => isset( $names[ $key ] ) ? $names[ $key ] : (string) $key,
				'gone'  => ! isset( $names[ $key ] ),
				'n'     => $n,
			);
		}
		return $out;
	}

	/** Messages by day of the week (0 is Sunday) and hour, in the time of the site. */
	private static function hours( $form_id, $from, $to ): array {
		global $wpdb;
		$out                    = array_fill( 0, 7, array_fill( 0, 24, 0 ) );
		list( $where, $params ) = Entries::where(
			array(
				'form' => $form_id ? (int) $form_id : '',
				'from' => $from,
				'to'   => $to,
			)
		);
		$params = array_merge( array( Install::table( 'entries' ) ), $params );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT LEFT(e.created_at, 13) hour, COUNT(*) n FROM %i e WHERE $where GROUP BY LEFT(e.created_at, 13)", $params ), ARRAY_A ); // phpcs:ignore WordPress.DB -- conditions are literals with their placeholders.
		foreach ( (array) $rows as $row ) {
			// Hour by hour, because the time of the site moves with the seasons.
			$at = strtotime( $row['hour'] . ':30:00 UTC' );
			$out[ (int) wp_date( 'w', $at ) ][ (int) wp_date( 'G', $at ) ] += (int) $row['n'];
		}
		return $out;
	}

	/** A day that exists, written Y-m-d. */
	public static function is_day( $text ): bool {
		return is_string( $text ) && preg_match( '/^(\d{4})-(\d\d)-(\d\d)$/D', $text, $d ) && checkdate( (int) $d[2], (int) $d[3], (int) $d[1] );
	}

	/** Some days later, or earlier. */
	public static function shift( $day, $days ): string {
		return gmdate( 'Y-m-d', strtotime( $day . ' UTC' ) + $days * DAY_IN_SECONDS );
	}

	/** Days from one to the other, both counted. */
	public static function length( $from, $to ): int {
		return 1 + (int) round( ( strtotime( $to . ' UTC' ) - strtotime( $from . ' UTC' ) ) / DAY_IN_SECONDS );
	}
}
