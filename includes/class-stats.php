<?php
/**
 * Statistics of the forms: anonymous numbers for each day.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\After\Origin;
use Liberonda\Forms\Stats\Download;
use Liberonda\Forms\Stats\Routes;
use Liberonda\Forms\Stats\Store;
use Liberonda\Forms\Stats\Visit;

defined( 'ABSPATH' ) || exit;

/**
 * Views and starts are told by the script of the form, messages only by the server. There is no
 * cookie, no row for a visitor and no address: only how many, for each form and day.
 */
class Stats {

	/** Add hooks. */
	public static function init() {
		Form_Parts::add( 'stats', array( self::class, 'clean' ) );
		add_action( 'rest_api_init', array( Routes::class, 'routes' ) );
		add_action( 'admin_post_liberonda_forms_stats', array( Download::class, 'send' ) );
		add_action( 'liberonda_forms_daily_event', Hooks::safe( array( Store::class, 'cleanup' ) ) );
		add_action( 'liberonda_forms_form_deleted', array( Store::class, 'forget_form' ) );
		add_action( 'liberonda_forms_entry_released', array( self::class, 'released' ), 10, 2 );
		// What was worked out from the entries or the form is worked out again.
		foreach ( array( 'liberonda_forms_entry_deleted', 'liberonda_forms_entry_updated', 'liberonda_forms_entry_status_changed', 'liberonda_forms_form_saved', 'liberonda_forms_form_published' ) as $hook ) {
			add_action( $hook, array( Store::class, 'changed' ), 10, 0 );
		}
	}

	/**
	 * The group "stats" of the settings of a form.
	 *
	 * @param array $in From anywhere.
	 */
	public static function clean( array $in ): array {
		return array( 'enabled' => ! isset( $in['enabled'] ) || ( is_scalar( $in['enabled'] ) && rest_sanitize_boolean( $in['enabled'] ) ) );
	}

	/** Whether this form is counted: the site and the form both agree. */
	public static function on( array $doc ): bool {
		return (bool) Settings::get( 'stats.enabled' ) && self::clean( isset( $doc['settings']['stats'] ) ? (array) $doc['settings']['stats'] : array() )['enabled'];
	}

	/**
	 * Loads the script with a form that is counted.
	 *
	 * @param array $doc     Form.
	 * @param bool  $preview Nothing is counted in a preview.
	 */
	public static function enqueue( array $doc, $preview ) {
		if ( ! $preview && self::on( $doc ) ) {
			wp_enqueue_script( 'liberonda_forms_stats' );
		}
	}

	/** People who manage forms look at their own forms all day: they are not visitors. */
	public static function is_manager( $user_id = 0 ): bool {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$user_id = $user_id ? $user_id : Origin::user();
		return $user_id && user_can( $user_id, 'liberonda_forms_manage_forms' );
	}

	/**
	 * A message was stored. Called by Submission_Parts, where a failure is only logged.
	 *
	 * @param array $entry Entry.
	 * @param array $doc   Form.
	 * @param array $post  The request, untrusted.
	 * @param array $meta  As in Submission::process().
	 */
	public static function finished( array $entry, array $doc, array $post, array $meta ) {
		// Code of the site is no visitor, and what waits in quarantine is counted when it leaves it.
		if ( ! empty( $meta['trusted'] ) || ! in_array( $entry['status'], Submission_Record::INBOX, true ) || ! self::on( $doc ) ) {
			return;
		}
		$agent = isset( $meta['user_agent'] ) ? (string) $meta['user_agent'] : '';
		if ( self::is_manager( isset( $meta['user_id'] ) ? $meta['user_id'] : 0 ) || Visit::skipped( (int) $entry['form_id'], $agent ) ) {
			return;
		}
		$told = isset( $post['liberonda_forms_stats'] ) && is_string( $post['liberonda_forms_stats'] ) && strlen( $post['liberonda_forms_stats'] ) < 500 ? json_decode( $post['liberonda_forms_stats'], true ) : null;
		$told = is_array( $told ) ? $told : array();
		$rows = self::rows_of( $entry, isset( $post['liberonda_forms_source'] ) && is_scalar( $post['liberonda_forms_source'] ) ? $post['liberonda_forms_source'] : 0 );
		$rows[] = array( 'sent_device', Visit::device( $agent ) );
		if ( isset( $told['r'] ) ) {
			$rows[] = array( 'sent_ref', Visit::referrer( $told['r'] ) );
		}
		if ( isset( $told['t'] ) && is_numeric( $told['t'] ) && $told['t'] >= 0 ) {
			$rows[] = array( 'time', (string) Store::bucket( (float) $told['t'] ) );
		}
		Store::add( (int) $entry['form_id'], self::day_of( $entry ), $rows );
	}

	/**
	 * A message held when it arrived was let through: it counts now, on the day it was sent, once.
	 *
	 * @param array $entry Entry.
	 * @param array $doc   Form.
	 */
	public static function released( $entry, $doc ) {
		if ( ! is_array( $entry ) || ! is_array( $doc ) || ! self::on( $doc ) || ( ! empty( $entry['user_id'] ) && user_can( (int) $entry['user_id'], 'liberonda_forms_manage_forms' ) ) ) {
			return;
		}
		$events = array_count_values( array_column( wp_list_filter( Entries::notes( (int) $entry['id'] ), array( 'kind' => 'event' ) ), 'text' ) );
		if ( empty( $events['quarantined'] ) || ! isset( $events['released'] ) || 1 !== $events['released'] ) {
			return;
		}
		Store::add( (int) $entry['form_id'], self::day_of( $entry ), self::rows_of( $entry, 0 ) );
	}

	/** What is counted for every message. */
	private static function rows_of( array $entry, $post_id ): array {
		return array(
			array( 'sent', '' ),
			array( 'sent_source', Visit::source( $post_id, isset( $entry['source_url'] ) ? $entry['source_url'] : '' ) ),
			array( 'sent_lang', (string) $entry['lang'] ),
		);
	}

	/** The day a message was sent, in the time of the site. */
	private static function day_of( array $entry ): string {
		return empty( $entry['created_at'] ) ? wp_date( 'Y-m-d' ) : get_date_from_gmt( $entry['created_at'], 'Y-m-d' );
	}

	/** What the panel is given on every screen: the rates only where the list of forms shows them. */
	public static function panel_data(): array {
		$list = isset( $_GET['page'] ) && 'liberonda-forms' === $_GET['page']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only which screen this is.
		$may  = current_user_can( 'liberonda_forms_read_entries' );
		return array(
			'enabled' => (bool) Settings::get( 'stats.enabled' ),
			'forms'   => (object) ( $list && $may ? Store::recent() : array() ),
			'csv'     => $may ? add_query_arg(
				array(
					'action'   => 'liberonda_forms_stats',
					'_wpnonce' => wp_create_nonce( 'liberonda_forms_stats' ),
				),
				admin_url( 'admin-post.php' )
			) : '',
		);
	}
}
