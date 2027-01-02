<?php
/**
 * Who may send a form, when and how many times.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Restrictions;

use Liberonda\Forms\Install;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables, read as they are now.

/**
 * The same questions are asked for the page, for the live state and, under the lock of the form,
 * before an entry is stored: only the last answer counts.
 *
 * @internal
 */
class Rules {

	/**
	 * The first reason why this person may not send the form now.
	 *
	 * @param int   $id    Form.
	 * @param array $group Clean group.
	 * @param array $who   user_id, browser (as sent) and ip. "trusted": a call from PHP of the site,
	 *                     which is no visitor and is asked only about time and numbers.
	 * @param int   $now   Unix time.
	 * @return array reason, '' when there is none, and at: when it may change by itself, or 0.
	 */
	public static function look( $id, array $group, array $who, $now ): array {
		$who  += array(
			'user_id' => 0,
			'browser' => '',
			'ip'      => '',
			'trusted' => false,
		);
		$hours = Clock::hours( $group['hours'], $now );
		if ( ! $hours['open'] ) {
			return self::say( 'hours', $hours['until'] );
		}
		// The period that ends last: until then the form stays closed.
		foreach ( array( 'month', 'week', 'day' ) as $period ) {
			if ( $group['counts'][ $period ] && self::received( $id, Clock::start( $period, $now ) ) >= $group['counts'][ $period ] ) {
				return self::say( 'period', Clock::opening( $group['hours'], Clock::end( $period, $now ) ) );
			}
		}
		if ( ! $who['trusted'] ) {
			if ( ! self::from_here( $group['countries'], $who['ip'] ) ) {
				return self::say( 'country' );
			}
			$reason = self::access( $group['access'], (int) $who['user_id'] );
			if ( '' !== $reason ) {
				return self::say( $reason );
			}
		}
		$person = $group['person'];
		$since  = Clock::start( $person['every'], $now );
		$used   = 0;
		if ( 'account' === $person['by'] ) {
			if ( ! $who['user_id'] ) {
				return $who['trusted'] ? self::say( '' ) : self::say( 'login' );
			}
			$used = self::received( $id, $since, (int) $who['user_id'] );
		} elseif ( 'browser' === $person['by'] && self::is_browser( $who['browser'] ) ) {
			$used = self::from_browser( $id, $since, $who['browser'] );
		}
		if ( $used >= $person['times'] ) {
			return self::say( 'person', 'ever' === $person['every'] ? 0 : Clock::end( $person['every'], $now ) );
		}

		return self::say( '' );
	}

	private static function say( $reason, $at = 0 ): array {
		return array(
			'reason' => $reason,
			'at'     => (int) $at,
		);
	}

	/** "", "login" or "role". */
	private static function access( array $access, $user_id ): string {
		if ( 'all' === $access['who'] ) {
			return '';
		}
		if ( 'out' === $access['who'] ) {
			return $user_id ? 'role' : '';
		}
		$user = $user_id ? get_userdata( $user_id ) : false;
		if ( ! $user ) {
			return 'login';
		}

		return 'in' === $access['who'] || array_intersect( $access['roles'], (array) $user->roles ) ? '' : 'role';
	}

	/** The plugin never asks anybody where an address is: a site that knows says so. */
	private static function from_here( array $countries, $ip ): bool {
		if ( 'none' === $countries['mode'] || ! $countries['list'] ) {
			return true;
		}
		/**
		 * The country of a visitor, for forms open to some countries only. It must be answered from
		 * a source on this site, since it runs for every page with such a form.
		 *
		 * @param string $country Two capital letters, or '' when not known: then the visitor may enter.
		 * @param string $ip      Address of the visitor.
		 */
		$country = Submission::filtered( 'liberonda_forms_visitor_country', '', $ip );
		$country = is_string( $country ) ? strtoupper( $country ) : '';

		return ! preg_match( '/^[A-Z]{2}$/D', $country ) || in_array( $country, $countries['list'], true ) === ( 'only' === $countries['mode'] );
	}

	/** Entries of a form in the inbox since a moment, of everybody or of one account. */
	private static function received( $id, $since, $user_id = 0 ): int {
		global $wpdb;
		$from = gmdate( 'Y-m-d H:i:s', $since );
		$sql  = "SELECT COUNT(*) FROM %i WHERE form_id = %d AND status IN ('new','read','archived') AND created_at >= %s";
		// phpcs:disable WordPress.DB.PreparedSQL -- literals with their placeholders.
		return (int) $wpdb->get_var(
			$user_id
				? $wpdb->prepare( $sql . ' AND user_id = %d', Install::table( 'entries' ), $id, $from, $user_id )
				: $wpdb->prepare( $sql, Install::table( 'entries' ), $id, $from )
		);
		// phpcs:enable
	}

	private static function from_browser( $id, $since, $browser ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT e.id) FROM %i m INNER JOIN %i e ON e.id = m.entry_id WHERE m.form_id = %d AND m.kind = 'browser' AND m.mark = %s AND e.status IN ('new','read','archived') AND e.created_at >= %s",
				Install::table( 'marks' ),
				Install::table( 'entries' ),
				$id,
				self::browser_mark( $id, $browser ),
				gmdate( 'Y-m-d H:i:s', $since )
			)
		);
	}

	/**
	 * Whether a text is a value our script makes for a browser.
	 *
	 * @param mixed $value Value, untrusted.
	 */
	public static function is_browser( $value ): bool {
		return is_string( $value ) && preg_match( '/^[A-Za-z0-9]{20,40}$/D', $value );
	}

	/** What is stored of it: of no use on another form or another site. */
	public static function browser_mark( $id, $browser ): string {
		return substr( hash_hmac( 'sha256', 'browser|' . (int) $id . '|' . $browser, Settings::secret() ), 0, 40 );
	}

	/**
	 * Whether the answer that tells people apart was sent as often as it may.
	 *
	 * @param int   $id     Form.
	 * @param array $person Group "person".
	 * @param array $data   Answers.
	 * @param int   $now    Unix time.
	 */
	public static function answered( $id, array $person, array $data, $now ): bool {
		global $wpdb;
		$value = isset( $data[ $person['field'] ] ) ? $data[ $person['field'] ] : '';
		if ( 'field' !== $person['by'] || '' === $person['field'] || ! is_scalar( $value ) || '' === (string) $value ) {
			return false;
		}
		$value = (string) $value;
		// The short column has the index, the long one the whole text.
		$used = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT e.id) FROM %i v INNER JOIN %i e ON e.id = v.entry_id WHERE v.form_id = %d AND v.field_key = %s AND v.value = %s AND v.text_value = %s AND e.status IN ('new','read','archived') AND e.created_at >= %s",
				Install::table( 'values' ),
				Install::table( 'entries' ),
				$id,
				$person['field'],
				Entries::cut( Entries::storable( 'values', 'value', $value ), 190 ),
				Entries::storable( 'values', 'text_value', $value ),
				gmdate( 'Y-m-d H:i:s', Clock::start( $person['every'], $now ) )
			)
		);

		return $used >= $person['times'];
	}

	/**
	 * Whether the age of a person is outside what the form asks.
	 *
	 * @param array $age  Group "age".
	 * @param array $data Answers.
	 * @param int   $now  Unix time.
	 */
	public static function wrong_age( array $age, array $data, $now ): bool {
		$born = '' !== $age['field'] && isset( $data[ $age['field'] ] ) ? $data[ $age['field'] ] : '';
		if ( ! $age['min'] && ! $age['max'] ) {
			return false;
		}
		// An empty date is a matter of whether the field is required.
		if ( ! is_string( $born ) || '' === $born ) {
			return false;
		}
		$years = Clock::age( $born, $now );

		return null === $years || $years < $age['min'] || ( $age['max'] && $years > $age['max'] );
	}
}
