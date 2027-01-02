<?php
/**
 * Unfinished entries in the panel.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Drafts;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Fields;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Hooks;
use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Rest;
use Liberonda\Forms\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * Only what the visitor let the owner read: a draft saved for its writer alone is counted, never
 * shown.
 *
 * @internal
 */
class Panel {

	const PER_PAGE = 20;

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** Register the routes. */
	public static function routes() {
		Rest::route( '/admin/drafts', 'GET', array( self::class, 'index' ), 'liberonda_forms_read_entries' );
		Rest::route( '/admin/drafts/(?P<id>\d{1,18})', 'GET', array( self::class, 'show' ), 'liberonda_forms_read_entries' );
		Rest::route( '/admin/drafts/(?P<id>\d{1,18})', 'DELETE', array( self::class, 'delete' ), 'liberonda_forms_read_entries' );
		Rest::route( '/admin/drafts/(?P<id>\d{1,18})/entry', 'POST', array( self::class, 'entry' ), 'liberonda_forms_read_entries' );
	}

	/** The draft of a request, if the owner may see it. */
	private static function row( \WP_REST_Request $request ) {
		$row = Store::get( (int) $request['id'] );
		return $row && $row['shown'] && strtotime( $row['expires_at'] . ' UTC' ) > time() ? $row : Rest::error( 'not_found', __( 'This unfinished entry is not here any more: it was sent, deleted or kept for too long.', 'liberonda-forms' ), 404 );
	}

	/** GET admin/drafts: form, page. */
	public static function index( \WP_REST_Request $request ) {
		$found = Store::shown( absint( $request['form'] ), absint( $request['page'] ), self::PER_PAGE );
		return array(
			'items'    => array_map( array( self::class, 'item' ), $found['items'] ),
			'total'    => $found['total'],
			'private'  => $found['private'],
			'per_page' => self::PER_PAGE,
		);
	}

	/** GET admin/drafts/{id}. */
	public static function show( \WP_REST_Request $request ) {
		$row = self::row( $request );
		return is_wp_error( $row ) ? $row : self::item( $row );
	}

	/** DELETE admin/drafts/{id}. */
	public static function delete( \WP_REST_Request $request ) {
		$row = self::row( $request );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		return Store::delete( $row ) ? array( 'deleted' => true ) : Rest::error( 'failed', __( 'It could not be deleted.', 'liberonda-forms' ), 500 );
	}

	/** A draft as the panel shows it. */
	private static function item( array $row ): array {
		list( $doc, $answers ) = Personal::read( $row );

		$form  = Forms::get( $row['form_id'] );
		$entry = array(
			'id'      => 0,
			'form_id' => $row['form_id'],
			'data'    => $answers,
			'lang'    => $row['lang'],
		);
		$rows  = $doc ? Merge_Tags::rows( $doc, $entry, array( 'mask' => false, 'link_ttl' => HOUR_IN_SECONDS ) ) : array();
		// A box that is not ticked says "No", which nobody answered yet.
		$rows  = array_values(
			array_filter(
				$rows,
				static function ( $one ) {
					$type = Fields::get( $one['type'] );
					return ! $type || ! $type->is_empty( $one['value'] );
				}
			)
		);
		$pages  = $doc ? Kept::pages( $doc ) : array();
		$titles = array_values( $pages );
		$page   = min( $row['page'], max( 0, count( $pages ) - 1 ) );
		return array(
			'id'          => $row['id'],
			'form_id'     => $row['form_id'],
			'form_title'  => $form ? $form['title'] : '',
			'created_at'  => $row['created_at'],
			'updated_at'  => $row['updated_at'],
			'expires_at'  => $row['expires_at'],
			'reminded_at' => $row['reminded_at'],
			'remind_at'   => $row['remind_at'],
			'source_url'  => esc_url_raw( $row['source_url'] ),
			'lang'        => $row['lang'],
			'page'        => $page + 1,
			'pages'       => max( 1, count( $pages ) ),
			'page_title'  => isset( $titles[ $page ] ) ? $titles[ $page ] : '',
			'answered'    => count( $rows ),
			'questions'   => max( count( $rows ), $doc ? count( array_filter( Kept::fields( $doc ), array( self::class, 'asked' ) ) ) : 0 ),
			'fields'      => $rows,
		);
	}

	private static function asked( array $field ): bool {
		return ! Fields::get( $field['type'] )->silent( $field );
	}

	/**
	 * POST admin/drafts/{id}/entry: keeps it among the entries. Nobody pressed "Send", so no e-mail
	 * leaves and no service hears of it; the history says where it comes from.
	 */
	public static function entry( \WP_REST_Request $request ) {
		$row = self::row( $request );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		list( $doc, $answers ) = Personal::read( $row );
		// Empty answers say nothing in an entry that was never sent.
		$answers = array_filter(
			$answers,
			static function ( $value ) {
				return '' !== $value && array() !== $value && null !== $value;
			}
		);
		if ( ! $doc || ! $answers ) {
			return Rest::error( 'empty', __( 'There is nothing to keep: no answer is readable.', 'liberonda-forms' ), 422 );
		}
		$id = Entries::create(
			array(
				'form_id'    => $row['form_id'],
				'version'    => $row['version'],
				'status'     => 'new',
				'lang'       => $row['lang'],
				'data'       => $answers,
				'email_hash' => $row['email_hash'],
				'source_url' => $row['source_url'],
			)
		);
		if ( ! $id ) {
			return Rest::error( 'failed', __( 'The entry could not be saved.', 'liberonda-forms' ), 500 );
		}
		Uploads::claim( Entries::get( $id ), $doc );
		/* translators: %s: date and time. */
		Entries::note( $id, sprintf( __( 'Kept from an unfinished entry of %s. The visitor did not press the send button, and no e-mail was sent.', 'liberonda-forms' ), get_date_from_gmt( $row['updated_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ), 'event', 0 );
		Store::delete( $row );
		/**
		 * Fires when somebody keeps an unfinished entry as an entry.
		 *
		 * @param int $entry_id Entry.
		 * @param int $form_id  Form.
		 */
		Hooks::action( 'liberonda_forms_draft_to_entry', $id, $row['form_id'] );
		return array( 'id' => $id );
	}
}
