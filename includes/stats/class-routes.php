<?php
/**
 * Routes of the statistics.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Stats;

use Liberonda\Forms\Forms;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Logic;
use Liberonda\Forms\Rest;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * One public route that only counts, and two for the panel.
 *
 * @internal
 */
class Routes {

	/** Pages one request may name. */
	const PAGES = 50;

	/** Register. */
	public static function routes() {
		// Public: the script tells what was looked at. Only daily counters grow, and programs are left out.
		Rest::route( '/seen', 'POST', array( self::class, 'seen' ), Rest::ANYONE );
		$day  = array( 'type' => 'string', 'default' => '' );
		$form = array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 );
		Rest::route(
			'/admin/statistics',
			'GET',
			array( self::class, 'figures' ),
			'liberonda_forms_read_entries',
			array(
				'form' => $form,
				'from' => $day,
				'to'   => $day,
			)
		);
		Rest::route(
			'/admin/statistics/answers',
			'GET',
			array( self::class, 'answers' ),
			'liberonda_forms_read_entries',
			array(
				'form'   => $form,
				'from'   => $day,
				'to'     => $day,
				'status' => $day,
				'field'  => $day,
				'value'  => $day,
			)
		);
	}

	/**
	 * What the script of a form tells. The answer is the same whether it was counted or not.
	 *
	 * @param \WP_REST_Request $request JSON as plain text, so that a browser sends it while the page closes.
	 */
	public static function seen( $request ) {
		$body = (string) $request->get_body();
		$told = strlen( $body ) < 6000 ? json_decode( $body, true ) : null;
		if ( is_array( $told ) ) {
			self::count( $told );
		}
		$response = new \WP_REST_Response( array( 'ok' => true ) );
		$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
		return $response;
	}

	/** Checks what was told and counts it. */
	private static function count( array $told ) {
		$token = isset( $told['token'] ) && is_string( $told['token'] ) && strlen( $told['token'] ) < 1000 ? Settings::unsign( 'token', $told['token'] ) : null;
		$id    = $token && isset( $token['f'] ) ? (int) $token['f'] : 0;
		$doc   = $id ? Forms::published( $id ) : null;
		$agent = Visit::agent();
		if ( ! $doc || ! Stats::on( $doc ) || Visit::skipped( $id, $agent ) || Stats::is_manager() ) {
			return;
		}
		$day  = wp_date( 'Y-m-d' );
		$rows = array();
		$keys = self::keys( $doc );
		if ( ! empty( $told['view'] ) ) {
			$lang = isset( $told['lang'] ) && is_string( $told['lang'] ) ? $told['lang'] : '';
			$rows = array(
				array( 'view', '' ),
				array( 'view_device', Visit::device( $agent ) ),
				array( 'view_source', Visit::source( isset( $told['post'] ) ? $told['post'] : 0, isset( $told['path'] ) ? $told['path'] : '' ) ),
				array( 'view_ref', Visit::referrer( isset( $told['ref'] ) ? $told['ref'] : '' ) ),
				array( 'view_lang', Languages::pick( $doc, $lang ) ),
			);
		}
		if ( ! empty( $told['start'] ) ) {
			$rows[] = array( 'start', '' );
		}
		$pages = isset( $told['pages'] ) && is_array( $told['pages'] ) ? array_slice( $told['pages'], 0, self::PAGES ) : array();
		foreach ( array_unique( array_filter( $pages, 'is_string' ) ) as $page ) {
			if ( in_array( $page, $keys['pages'], true ) ) {
				$rows[] = array( 'page', $page );
			}
		}
		$left = self::left( isset( $told['left'] ) ? $told['left'] : null, $keys );
		$back = self::left( isset( $told['back'] ) ? $told['back'] : null, $keys );
		if ( ( $rows || $left || $back ) && Store::allowed( $id, $day ) ) {
			Store::add( $id, $day, array_merge( $rows, $left ) );
			Store::take_back( $id, $day, $back );
		}
	}

	/** The field and the page where somebody left: { field, page }. */
	private static function left( $told, array $keys ): array {
		$rows = array();
		if ( ! is_array( $told ) ) {
			return $rows;
		}
		if ( isset( $told['field'] ) && is_string( $told['field'] ) && in_array( $told['field'], $keys['fields'], true ) ) {
			$rows[] = array( 'last', $told['field'] );
		}
		if ( count( $keys['pages'] ) > 1 && isset( $told['page'] ) && is_string( $told['page'] ) && in_array( $told['page'], $keys['pages'], true ) ) {
			$rows[] = array( 'last_page', $told['page'] );
		}
		return $rows;
	}

	/** Keys of the fields that take an answer, and of the pages; the first may have none. */
	private static function keys( array $doc ): array {
		$fields = array();
		foreach ( $doc['fields'] as $field ) {
			if ( ! in_array( $field['type'], Logic::NO_ANSWER, true ) ) {
				$fields[] = (string) $field['key'];
			}
		}
		return array(
			'fields' => $fields,
			'pages'  => array_column( Figures::pages( $doc ), 'key' ),
		);
	}

	/** Numbers of one form or of all. */
	public static function figures( $request ) {
		return rest_ensure_response( Figures::of( (int) $request['form'], (string) $request['from'], (string) $request['to'] ) );
	}

	/** Summary of the answers of a form. */
	public static function answers( $request ) {
		return rest_ensure_response( Reports::of( self::filters( $request ) ) );
	}

	/** The filters of a report, from a route or the address of a download. */
	public static function filters( $request ): array {
		$out = array();
		foreach ( array( 'form', 'from', 'to', 'status', 'field', 'value' ) as $key ) {
			$value = isset( $request[ $key ] ) ? $request[ $key ] : '';
			if ( is_scalar( $value ) && '' !== (string) $value ) {
				$out[ $key ] = (string) $value;
			}
		}
		return $out;
	}
}
