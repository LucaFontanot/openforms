<?php
/**
 * Runs of the services this plugin knows.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Install;
use Liberonda\Forms\Integrations;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a queue of its own.

/**
 * What Integrations needs to know about feeds, and what the panel shows of their runs.
 *
 * @internal
 */
class Runner {

	/** The service and the feed of a run: "mailchimp:s1a2b3". */
	public static function parts( $run ) {
		return array_pad( explode( Feeds::MARK, (string) $run, 2 ), 2, '' );
	}

	/**
	 * Runs an accepted entry needs.
	 *
	 * @return array[] { name of the run, reason why it is skipped or empty }.
	 */
	public static function wanted( array $entry, array $doc ) {
		$out  = array();
		$list = array();
		foreach ( isset( $doc['integrations'] ) ? (array) $doc['integrations'] : array() as $id => $item ) {
			if ( Integrations::get( $id ) instanceof Service ) {
				$list[ $id ] = $item;
			} elseif ( ! empty( $item['enabled'] ) ) {
				$out[] = array( (string) $id, '' );
			}
		}
		foreach ( Feeds::due( $entry, array( 'integrations' => $list ) + $doc ) as $feed ) {
			$out[] = array( $feed['run'], $feed['why'] );
		}
		return $out;
	}

	/** Make a run. */
	public static function make( Service $service, $run, array $entry, array $doc ) {
		$feed = Feeds::find( $doc, $run );
		if ( ! $feed ) {
			return new \WP_Error( 'liberonda_forms_no_feed', __( 'This connection is no longer in the form.', 'liberonda-forms' ), array( 'retry' => false ) );
		}
		return Feeds::deliver( $service, $entry, $doc, $feed );
	}

	/** Name of a run for people: "Mailchimp: Newsletter". */
	public static function label( $run, array $doc = array() ) {
		list( $id, $feed ) = self::parts( $run );
		$integration       = Integrations::get( $id );
		$name              = $integration ? (string) Integrations::ask( $integration, 'name', $id ) : $id;
		$found             = '' !== $feed ? Feeds::find( $doc, $run ) : null;
		return $found && '' !== $found['name'] ? $name . ': ' . $found['name'] : $name;
	}

	/**
	 * The last runs of a service, over all forms.
	 *
	 * @param string $id    Service.
	 * @param int    $limit Most rows.
	 * @return array[]
	 */
	public static function recent( $id, $limit = 30 ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT j.entry_id, j.form_id, j.integration, j.status, j.attempts, j.last_error, j.next_at, j.created_at, j.done_at, f.title FROM %i j LEFT JOIN %i f ON f.id = j.form_id WHERE j.integration = %s OR j.integration LIKE %s ORDER BY j.id DESC LIMIT %d',
				Install::table( 'jobs' ),
				Install::table( 'forms' ),
				$id,
				$wpdb->esc_like( $id . Feeds::MARK ) . '%',
				$limit
			),
			ARRAY_A
		);
		$docs = array();
		foreach ( $rows as $i => $row ) {
			$form = (int) $row['form_id'];
			if ( ! isset( $docs[ $form ] ) ) {
				$docs[ $form ] = (array) \Liberonda\Forms\Forms::published( $form );
			}
			$rows[ $i ] = array(
				'entry_id' => (int) $row['entry_id'],
				'form_id'  => $form,
				'attempts' => (int) $row['attempts'],
				'form'     => (string) $row['title'],
				'name'     => self::label( $row['integration'], $docs[ $form ] ),
			) + $row;
		}
		return $rows;
	}

	/** How many runs of the last week failed: id of a service => number. */
	public static function failures() {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT SUBSTRING_INDEX(integration, ':', 1) AS id, COUNT(*) AS n FROM %i WHERE status = 'failed' AND next_at > %s GROUP BY id", Install::table( 'jobs' ), gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ) ), ARRAY_A );
		return array_map( 'intval', array_column( $rows, 'n', 'id' ) );
	}

	/** Start all failed runs of a service again. */
	public static function retry_all( $id ) {
		global $wpdb;
		$done = (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'queued', attempts = 0, next_at = %s WHERE status = 'failed' AND (integration = %s OR integration LIKE %s) AND created_at > %s", Install::table( 'jobs' ), current_time( 'mysql', true ), $id, $wpdb->esc_like( $id . Feeds::MARK ) . '%', gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
		if ( $done ) {
			Integrations::later();
		}
		return $done;
	}

	/** Forms whose working copy or published version sends to a service: id => title. */
	public static function forms( $id ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, title FROM %i WHERE doc LIKE %s ORDER BY title LIMIT 50', Install::table( 'forms' ), '%' . $wpdb->esc_like( '"' . $id . '":{"enabled":true' ) . '%' ), ARRAY_A );
		return array_column( $rows, 'title', 'id' );
	}

	/** An invented message, for tests: every field has an answer. */
	public static function sample( array $doc, $form_id ) {
		$user = wp_get_current_user();
		$mail = $user && $user->user_email ? $user->user_email : (string) get_option( 'admin_email' );
		$data = array();
		foreach ( $doc['fields'] as $field ) {
			$data[ $field['key'] ] = self::answer( $field, $mail );
			if ( 'repeater' === $field['type'] ) {
				$row = array();
				foreach ( \Liberonda\Forms\Repeater\View::inputs( $field ) as $inner ) {
					$row[ $inner['key'] ] = self::answer( $inner, $mail );
				}
				$data[ $field['key'] ] = array( array_diff_key( $row, array_flip( array_keys( $row, null, true ) ) ) );
			}
		}
		$data = array_filter(
			$data,
			static function ( $value ) {
				return null !== $value;
			}
		);
		return array(
			'id'         => 0,
			'form_id'    => (int) $form_id,
			'status'     => 'new',
			'lang'       => '',
			'data'       => $data,
			'created_at' => current_time( 'mysql', true ),
			'source_url' => home_url( '/' ),
			'meta'       => array(),
		);
	}

	private static function answer( array $field, $mail ) {
		$first = isset( $field['options'][0]['value'] ) ? $field['options'][0]['value'] : null;
		switch ( $field['type'] ) {
			case 'name':
				return array(
					'first' => __( 'Jane', 'liberonda-forms' ),
					'last'  => __( 'Example', 'liberonda-forms' ),
				);
			case 'email':
				return $mail;
			case 'phone':
				return '+390000000000';
			case 'number':
			case 'currency':
			case 'slider':
			case 'quantity':
			case 'calculation':
				return '10';
			case 'rating':
			case 'scale':
				return '4';
			case 'date':
				return gmdate( 'Y-m-d', time() + WEEK_IN_SECONDS );
			case 'time':
				return '10:30';
			case 'url':
				return home_url( '/' );
			case 'privacy':
			case 'terms':
			case 'toggle':
			case 'yesno':
				return '1';
			case 'checkboxes':
			case 'multiselect':
				return null === $first ? null : array( $first );
			case 'select':
			case 'radio':
				return $first;
			case 'text':
			case 'textarea':
				return __( 'This is a test from Liberonda Forms.', 'liberonda-forms' );
		}
		return null;
	}
}
