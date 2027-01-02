<?php
/**
 * Summary of the answers to a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Stats;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Entry_Search;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Install;
use Liberonda\Forms\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the stored entries in batches, the newest first, and gives a card for each question.
 *
 * @internal
 */
class Reports {

	/** Entries read at once. */
	const BATCH = 500;

	/** Entries read at most: the answer says when there are more. */
	const MOST = 20000;

	/** Kinds of questions whose answers can be chosen as a filter. */
	const FILTERS = array( 'choice', 'yesno', 'points' );

	/**
	 * The report.
	 *
	 * @param array $args form, and from, to, status, field, value as in the list of entries.
	 * @return array|\WP_Error
	 */
	public static function of( array $args ) {
		$bad = Entry_Search::check( $args );
		if ( $bad ) {
			return $bad;
		}
		$form = empty( $args['form'] ) ? null : Forms::get( (int) $args['form'] );
		if ( ! $form ) {
			return Rest::error( 'liberonda_forms_not_found', __( 'This form does not exist.', 'liberonda-forms' ), 404 );
		}
		$questions = Questions::of( $form );
		if ( isset( $args['field'] ) ) {
			$allowed = array_filter( $questions['list'], array( self::class, 'can_filter' ) );
			if ( ! in_array( $args['field'], array_column( $allowed, 'key' ), true ) ) {
				// Also for a sensitive one: how many gave an answer would tell what it was.
				return Rest::error( 'liberonda_forms_bad_filter', __( 'The answers cannot be filtered by this field.', 'liberonda-forms' ) );
			}
		}
		return Store::cached(
			array( 'answers', $args, $form['revision'], self::newest( $form['id'] ) ),
			static function () use ( $args, $form, $questions ) {
				return self::work_out( $args, $form, $questions );
			}
		);
	}

	/** Whether the answers of a question are stored so that one of them can be looked for. */
	private static function can_filter( array $question ): bool {
		return '' === $question['parent'] && in_array( $question['kind'], self::FILTERS, true );
	}

	/** A new entry makes a new report. */
	private static function newest( $form_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE form_id = %d', Install::table( 'entries' ), $form_id ) ); // phpcs:ignore WordPress.DB
	}

	private static function work_out( array $args, array $form, array $questions ): array {
		global $wpdb;
		wp_raise_memory_limit( 'admin' );
		$tallies = array();
		$lang    = get_user_locale();
		foreach ( $questions['list'] as $question ) {
			$tallies[] = new Tally( $question, $lang );
		}
		list( $where, $params ) = Entries::where( $args );
		$params                 = array_merge( array( Install::table( 'entries' ) ), $params );
		// phpcs:disable WordPress.DB -- conditions are literals with their placeholders; read as they are now.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i e WHERE $where", $params ) );
		$read  = 0;
		$below = PHP_INT_MAX;
		do {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT e.id, e.data, e.created_at FROM %i e WHERE $where AND e.id < %d ORDER BY e.id DESC LIMIT %d", array_merge( $params, array( $below, min( self::BATCH, self::MOST - $read ) ) ) ), ARRAY_A );
			foreach ( $rows as $row ) {
				$below       = (int) $row['id'];
				$data        = json_decode( (string) $row['data'], true );
				$row['data'] = is_array( $data ) ? $data : array();
				foreach ( $tallies as $tally ) {
					$tally->take( $row );
				}
				++$read;
			}
		} while ( count( $rows ) === self::BATCH && $read < self::MOST );
		// phpcs:enable
		$cards = array();
		foreach ( $tallies as $tally ) {
			$card = $tally->card();
			// What is not in the form any more is shown only when somebody answered it.
			if ( $card['answered'] || ! $card['gone'] ) {
				$cards[] = $card;
			}
		}
		return array(
			'form'    => $form['id'],
			'title'   => $form['title'],
			'total'   => $total,
			'read'    => $read,
			'hidden'  => $questions['hidden'],
			'cards'   => $cards,
			'filters' => self::choices( $questions['list'], $cards, isset( $args['field'] ) ? $args['field'] : '', isset( $args['value'] ) ? $args['value'] : '' ),
		);
	}

	/** The answers that can be chosen as a filter: key, label and options of each question. */
	private static function choices( array $questions, array $cards, $field, $value ): array {
		$may = array_column( array_filter( $questions, array( self::class, 'can_filter' ) ), 'key' );
		$out = array();
		foreach ( $cards as $card ) {
			if ( ! in_array( $card['key'], $may, true ) || ( ! $card['answered'] && $card['key'] !== $field ) ) {
				continue;
			}
			$options = array();
			foreach ( isset( $card['bars'] ) ? $card['bars'] : ( isset( $card['series'] ) ? $card['series'] : array() ) as $bar ) {
				if ( '' !== $bar['value'] ) {
					$options[] = array(
						'value' => $bar['value'],
						'label' => $bar['label'],
					);
				}
			}
			if ( $card['key'] === $field && ! in_array( (string) $value, array_column( $options, 'value' ), true ) ) {
				// The chosen one stays in the list also when nobody gave it.
				$options[] = array(
					'value' => (string) $value,
					'label' => (string) $value,
				);
			}
			$out[] = array(
				'key'     => $card['key'],
				'label'   => $card['label'],
				'options' => $options,
			);
		}
		return $out;
	}
}
