<?php
/**
 * The daily counters.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Stats;

use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Install;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own table.

/**
 * One row for each form, day, kind and item. Kinds: view, start, sent; time (seconds, in steps);
 * page (reached); last, last_page (where people left); view_ and sent_ with device, source, ref
 * and lang; guard (see allowed(), kept for one day).
 *
 * @internal
 */
class Store {

	/** Where the steps of the time to fill in a form begin, in seconds. */
	const STEPS = array( 0, 10, 20, 30, 45, 60, 90, 120, 180, 240, 300, 420, 600, 900, 1200, 1800, 2700, 3600, 7200 );

	/** Different items of one kind, form and day. What comes after them is "other". */
	const ITEMS = 200;

	/** The item that stands for all others. */
	const OTHER = '*';

	/** Kinds whose items a visitor could make up. */
	const OPEN = array( 'view_source', 'view_ref', 'sent_source', 'sent_ref' );

	/** What one of the 256 counters of a form may always hold in a day. */
	const QUIET = 400;

	/** The same where all visitors seem to have one address, behind a proxy. */
	const SHARED = 20000;

	/** Whether changed() has run in this request. */
	private static $changed = false;

	/** The step a time belongs to. */
	public static function bucket( $seconds ): int {
		$found = 0;
		foreach ( self::STEPS as $step ) {
			if ( $seconds >= $step ) {
				$found = $step;
			}
		}
		return $found;
	}

	/**
	 * Counts one of each.
	 *
	 * @param int     $form_id Form.
	 * @param string  $day     Y-m-d, in the time of the site.
	 * @param array[] $rows    Lists of kind and item.
	 */
	public static function add( $form_id, $day, array $rows ) {
		global $wpdb;
		if ( ! $rows ) {
			return;
		}
		$params = array( Install::table( 'stats' ) );
		foreach ( $rows as $row ) {
			$item = (string) $row[1];
			if ( in_array( $row[0], self::OPEN, true ) ) {
				$item = self::known_or_other( $form_id, $day, $row[0], $item );
			}
			array_push( $params, $form_id, $day, $row[0], $item );
		}
		$values = implode( ',', array_fill( 0, count( $rows ), '(%d,%s,%s,%s,1)' ) );
		$quiet  = $wpdb->suppress_errors( true );
		$wpdb->query( $wpdb->prepare( "INSERT INTO %i (form_id,day,kind,item,n) VALUES $values ON DUPLICATE KEY UPDATE n = n + 1", $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- only placeholders.
		$wpdb->suppress_errors( $quiet );
	}

	/** Takes one of each back: who seemed to leave has returned. */
	public static function take_back( $form_id, $day, array $rows ) {
		global $wpdb;
		foreach ( $rows as $row ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET n = n - 1 WHERE form_id = %d AND day = %s AND kind = %s AND item = %s AND n > 0', Install::table( 'stats' ), $form_id, $day, $row[0], $row[1] ) );
		}
	}

	/** The item, or "other" when the day has enough different ones. */
	private static function known_or_other( $form_id, $day, $kind, $item ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) items, SUM(item = %s) known FROM %i WHERE form_id = %d AND day = %s AND kind = %s', $item, Install::table( 'stats' ), $form_id, $day, $kind ), ARRAY_A );
		return $row && (int) $row['items'] >= self::ITEMS && ! (int) $row['known'] ? self::OTHER : $item;
	}

	/**
	 * Whether one more request of this network is believed. All networks share 256 counters, chosen
	 * by a keyed hash that changes every day, so a counter never points to a person; one that is far
	 * above the others is a program that makes numbers up.
	 */
	public static function allowed( $form_id, $day ): bool {
		global $wpdb;
		$address = Counter::client_ip();
		$slot    = substr( Counter::hash( 'stats|' . $form_id . '|' . Counter::network( $address ) ), 0, 2 );
		$row     = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(n) total, SUM(IF(item = %s, n, 0)) own FROM %i WHERE form_id = %d AND day = %s AND kind = 'guard'", $slot, Install::table( 'stats' ), $form_id, $day ), ARRAY_A );
		$most    = max( Counter::is_private( $address ) ? self::SHARED : self::QUIET, 8 * ( $row ? (int) $row['total'] : 0 ) / 256 );
		if ( $row && (int) $row['own'] >= $most ) {
			return false;
		}
		self::add( $form_id, $day, array( array( 'guard', $slot ) ) );
		return true;
	}

	/** Once a day: what is older than the owner wants, and the counters of allowed(). */
	public static function cleanup() {
		global $wpdb;
		$table = Install::table( 'stats' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE kind = 'guard' AND day < %s", $table, wp_date( 'Y-m-d' ) ) );
		$days = (int) Cleaner::whole( Settings::get( 'stats.keep_days' ) );
		if ( $days > 0 ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', $table, wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) ) );
		}
	}

	/** The form is gone, and its numbers with it. */
	public static function forget_form( $form_id ) {
		global $wpdb;
		$wpdb->delete( Install::table( 'stats' ), array( 'form_id' => (int) $form_id ), array( '%d' ) );
		self::changed();
	}

	/** Nothing worked out before this moment is shown any more. */
	public static function changed() {
		if ( ! self::$changed ) {
			self::$changed = true;
			set_transient( 'liberonda_forms_stats_since', wp_generate_password( 8, false ), WEEK_IN_SECONDS );
		}
	}

	/**
	 * A result kept for some minutes.
	 *
	 * @param array    $of   What it depends on.
	 * @param callable $make Works it out; an error is not kept.
	 * @return mixed
	 */
	public static function cached( array $of, callable $make ) {
		$name  = 'liberonda_forms_stats_' . md5( wp_json_encode( array( $of, determine_locale(), (string) get_transient( 'liberonda_forms_stats_since' ), LIBERONDA_FORMS_VERSION ) ) );
		$found = get_transient( $name );
		if ( is_array( $found ) ) {
			return $found;
		}
		$found = $make();
		if ( is_array( $found ) ) {
			set_transient( $name, $found, 5 * MINUTE_IN_SECONDS );
			// The next change of this request must be told again.
			self::$changed = false;
		}
		return $found;
	}

	/**
	 * Sums of the chosen kinds.
	 *
	 * @param int[]    $forms Forms.
	 * @param string   $from  First day.
	 * @param string   $to    Last day.
	 * @param string[] $kinds Kinds.
	 * @param string   $by    Column next to the kind: day, item or form_id.
	 * @return array Kind => array( value of the column => number ).
	 */
	public static function sums( array $forms, $from, $to, array $kinds, $by ): array {
		global $wpdb;
		$out = array_fill_keys( $kinds, array() );
		if ( ! $forms ) {
			return $out;
		}
		$in   = implode( ',', array_fill( 0, count( $forms ), '%d' ) );
		$of   = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
		$args = array_merge( array( $by, Install::table( 'stats' ) ), $forms, array( $from, $to ), $kinds, array( $by ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT kind, %i what, SUM(n) n FROM %i WHERE form_id IN ($in) AND day BETWEEN %s AND %s AND kind IN ($of) GROUP BY kind, %i", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- only placeholders.
		foreach ( (array) $rows as $row ) {
			if ( (int) $row['n'] > 0 ) {
				$out[ $row['kind'] ][ $row['what'] ] = (int) $row['n'];
			}
		}
		return $out;
	}

	/** Share of the views that became a message, or null while nobody has seen the form. */
	public static function rate( $sent, $views ) {
		// Without JavaScript a message arrives and its view was never told.
		return $views ? round( min( 100, 100 * $sent / $views ), 1 ) : null;
	}

	/** The last 30 days of each form that has been seen, for the list of forms. */
	public static function recent(): array {
		return self::cached(
			array( 'recent', wp_date( 'Y-m-d' ) ),
			static function () {
				global $wpdb;
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT form_id, SUM(IF(kind = 'view', n, 0)) views, SUM(IF(kind = 'start', n, 0)) starts, SUM(IF(kind = 'sent', n, 0)) sent FROM %i WHERE day >= %s AND kind IN ('view','start','sent') GROUP BY form_id", Install::table( 'stats' ), wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ) ), ARRAY_A );
				$out  = array();
				foreach ( (array) $rows as $row ) {
					$one  = array(
						'views'  => (int) $row['views'],
						'starts' => (int) $row['starts'],
						'sent'   => (int) $row['sent'],
					);
					$rate = self::rate( $one['sent'], $one['views'] );
					if ( null !== $rate ) {
						$out[ (int) $row['form_id'] ] = $one + array( 'rate' => $rate );
					}
				}
				return $out;
			}
		);
	}
}
