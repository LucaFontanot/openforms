<?php
/**
 * The table of the drafts.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Drafts;

use Liberonda\Forms\Install;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Upload_Store;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own table.

/**
 * A draft is found only by its token, of which the table holds a keyed hash. The reminder has a
 * token of its own, because the first one is not known here any more.
 *
 * "data" is { liberonda_forms: the answers as posted, to: address that asked for the link, remind: address of
 * the reminder, mine: the person asked to save it }.
 *
 * @internal
 */
class Store {

	const EMPTY_DATA = array(
		'liberonda_forms'    => array(),
		'to'     => '',
		'remind' => '',
		'mine'   => false,
	);

	/** A new token: 32 random bytes. */
	public static function token(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	/** Whether a text can be a token. */
	public static function is_token( $token ): bool {
		return is_string( $token ) && 1 === preg_match( '/^[0-9a-f]{64}$/D', $token );
	}

	/** What the table holds of a token. */
	public static function hash( $token ): string {
		return hash_hmac( 'sha256', 'draft|' . $token, Settings::secret() );
	}

	/** A date for the table, in UTC. */
	public static function date( $time ): string {
		return gmdate( 'Y-m-d H:i:s', (int) $time );
	}

	/**
	 * The draft of a token.
	 *
	 * @param mixed $token   Token, untrusted.
	 * @param int   $form_id Form it must belong to.
	 * @return array|null Null also when its time is over.
	 */
	public static function find( $token, $form_id ) {
		global $wpdb;
		if ( ! self::is_token( $token ) ) {
			return null;
		}
		$hash = self::hash( $token );
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE ( token_hash = %s OR second_hash = %s ) AND form_id = %d AND expires_at > %s LIMIT 1', Install::table( 'drafts' ), $hash, $hash, $form_id, self::date( time() ) ), ARRAY_A );
		return $row ? self::decode( $row ) : null;
	}

	/** A draft by its number, for the panel and WP-Cron. */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Install::table( 'drafts' ), $id ), ARRAY_A );
		return $row ? self::decode( $row ) : null;
	}

	private static function decode( array $row ): array {
		foreach ( array( 'id', 'form_id', 'version', 'page', 'shown' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		$data        = json_decode( (string) $row['data'], true );
		$row['data'] = ( is_array( $data ) ? $data : array() ) + self::EMPTY_DATA;
		return $row;
	}

	/**
	 * Writes a new draft.
	 *
	 * @param array  $set   Columns, "data" as an array.
	 * @param string $token Its token.
	 * @return int Id, 0 when the table refused it.
	 */
	public static function add( array $set, $token ): int {
		global $wpdb;
		$now         = self::date( time() );
		$set['data'] = wp_json_encode( $set['data'] );
		$done        = false !== $set['data'] && $wpdb->insert(
			Install::table( 'drafts' ),
			$set + array(
				'token_hash' => self::hash( $token ),
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		return $done ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Changes a draft.
	 *
	 * @param int   $id  Id.
	 * @param array $set Columns.
	 * @return bool False when it is not there any more: sent, or deleted, a moment ago.
	 */
	public static function change( $id, array $set ): bool {
		global $wpdb;
		if ( isset( $set['data'] ) ) {
			$set['data'] = wp_json_encode( $set['data'] );
			if ( false === $set['data'] ) {
				return false;
			}
		}
		$done = $wpdb->update( Install::table( 'drafts' ), $set, array( 'id' => (int) $id ) );
		// Zero rows also when nothing differs.
		return $done || ( 0 === $done && (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', Install::table( 'drafts' ), $id ) ) );
	}

	/** Takes the reminder of a draft, once: of two runs at the same time only one gets it. */
	public static function claim_reminder( $id ): bool {
		global $wpdb;
		return 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET reminded_at = %s, remind_at = NULL WHERE id = %d AND reminded_at IS NULL AND remind_at IS NOT NULL', Install::table( 'drafts' ), self::date( time() ), $id ) );
	}

	/** Nobody with this address is reminded of a form that was sent meanwhile. */
	public static function calm( $form_id, $email_hash ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET remind_at = NULL WHERE form_id = %d AND ( email_hash = %s OR sent_hash = %s )', Install::table( 'drafts' ), $form_id, $email_hash, $email_hash ) );
	}

	/** Deletes a draft and the files that only it held. */
	public static function delete( array $row ): bool {
		global $wpdb;
		$done = false !== $wpdb->delete( Install::table( 'drafts' ), array( 'id' => $row['id'] ) );
		if ( $done ) {
			// A file that an entry took is not waiting any more, and stays.
			foreach ( self::uids( $row['data']['liberonda_forms'] ) as $uid ) {
				$file = Upload_Store::get( $uid );
				if ( $file && $file['form_id'] === $row['form_id'] ) {
					Upload_Store::discard( $file );
				}
			}
		}
		return $done;
	}

	/** Names of files anywhere in the answers, also those of fields the form lost since. */
	public static function uids( array $answers ): array {
		$out = array();
		array_walk_recursive(
			$answers,
			static function ( $one ) use ( &$out ) {
				if ( is_string( $one ) && preg_match( '~^([0-9a-f]{32})/~', $one, $found ) ) {
					$out[ $found[1] ] = $found[1];
				}
			}
		);
		return array_values( $out );
	}

	/**
	 * Keeps the waiting files of a draft until its end, and lets go those it does not hold any
	 * more. The daily sweep removes a file one day after its date, so the date moves forward.
	 *
	 * @param int      $form_id Form.
	 * @param string[] $now     Files it holds.
	 * @param string[] $before  Files it held.
	 * @param int      $until   Its end.
	 */
	public static function hold( $form_id, array $now, array $before, $until ) {
		foreach ( Upload_Store::many( array_merge( $now, $before ), true ) as $uid => $file ) {
			if ( 'temp' === $file['status'] && $file['form_id'] === (int) $form_id ) {
				Upload_Store::change( $uid, array( 'created_at' => self::date( in_array( (string) $uid, $now, true ) ? $until - DAY_IN_SECONDS : time() ) ) );
			}
		}
	}

	/** Drafts whose reminder is due. */
	public static function due( $most ): array {
		global $wpdb;
		$now = self::date( time() );
		return array_map( array( self::class, 'decode' ), (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE remind_at <= %s AND reminded_at IS NULL AND expires_at > %s ORDER BY remind_at LIMIT %d', Install::table( 'drafts' ), $now, $now, $most ), ARRAY_A ) );
	}

	/** Drafts whose time is over. */
	public static function over( $most ): array {
		global $wpdb;
		return array_map( array( self::class, 'decode' ), (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE expires_at <= %s ORDER BY id LIMIT %d', Install::table( 'drafts' ), self::date( time() ), $most ), ARRAY_A ) );
	}

	/** Drafts of a person: written in the form, or asked for by e-mail. */
	public static function of_person( $email_hash, $most, $offset = 0 ): array {
		global $wpdb;
		return '' === $email_hash ? array() : array_map( array( self::class, 'decode' ), (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email_hash = %s OR sent_hash = %s ORDER BY id LIMIT %d OFFSET %d', Install::table( 'drafts' ), $email_hash, $email_hash, $most, $offset ), ARRAY_A ) );
	}

	/**
	 * What the owner may see.
	 *
	 * @param int $form_id Form, 0 for all.
	 * @param int $page    Page.
	 * @param int $most    Rows of a page.
	 * @return array { items, total, private: how many others only their writers can open }.
	 */
	public static function shown( $form_id, $page, $most ): array {
		global $wpdb;
		$table = Install::table( 'drafts' );
		$now   = self::date( time() );
		$count = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(shown = 1) AS shown, SUM(shown = 0) AS hidden FROM %i WHERE expires_at > %s AND ( 0 = %d OR form_id = %d )', $table, $now, $form_id, $form_id ), ARRAY_A );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE shown = 1 AND expires_at > %s AND ( 0 = %d OR form_id = %d ) ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d', $table, $now, $form_id, $form_id, $most, ( max( 1, $page ) - 1 ) * $most ), ARRAY_A );
		return array(
			'items'   => array_map( array( self::class, 'decode' ), (array) $rows ),
			'total'   => (int) ( $count ? $count['shown'] : 0 ),
			'private' => (int) ( $count ? $count['hidden'] : 0 ),
		);
	}

	/** Removes every draft of a form that was deleted. Its files go with the form. */
	public static function forget_form( $form_id ) {
		global $wpdb;
		$wpdb->delete( Install::table( 'drafts' ), array( 'form_id' => (int) $form_id ) );
	}
}
