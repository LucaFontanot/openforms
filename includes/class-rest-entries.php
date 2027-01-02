<?php
/**
 * Panel routes for entries and mail.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the mail log.

/**
 * Every route checks a capability.
 */
class Rest_Entries {

	const ACTIONS = array( 'read', 'unread', 'archive', 'trash', 'restore', 'delete', 'release', 'reject' );

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** Register the routes. */
	public static function routes() {
		$read   = 'liberonda_forms_read_entries';
		$manage = 'liberonda_forms_manage_settings';
		$routes = array(
			array( '/entries', 'GET', 'index', $read ),
			array( '/entries/bulk', 'POST', 'bulk', $read ),
			array( '/entries/(?P<id>\d+)', 'GET', 'show', $read ),
			array( '/entries/(?P<id>\d+)', 'PATCH', 'update', $read ),
			array( '/entries/(?P<id>\d+)', 'DELETE', 'destroy', $read ),
			array( '/entries/(?P<id>\d+)/notes', 'POST', 'add_note', $read ),
			array( '/mail', 'GET', 'mail', $manage ),
			array( '/mail/(?P<id>\d+)', 'GET', 'mail_one', $manage ),
			array( '/mail/(?P<id>\d+)/resend', 'POST', 'resend', $manage ),
			array( '/mail/test', 'POST', 'test', $manage ),
		);
		foreach ( $routes as $route ) {
			Rest::route( '/admin' . $route[0], $route[1], array( self::class, $route[2] ), $route[3] );
		}
	}

	private static function missing() {
		return Rest::error( 'liberonda_forms_not_found', __( 'Not found.', 'liberonda-forms' ), 404 );
	}

	private static function item( array $entry, $full ) {
		static $titles = array();
		$doc = Entries::doc( $entry );
		if ( ! isset( $titles[ $entry['form_id'] ] ) ) {
			$form                          = Forms::get( $entry['form_id'] );
			$titles[ $entry['form_id'] ] = $form ? $form['title'] : '';
		}
		$user = $entry['user_id'] ? get_userdata( $entry['user_id'] ) : null;
		$item = array(
			'id'         => $entry['id'],
			'form_id'    => $entry['form_id'],
			'form_title' => $titles[ $entry['form_id'] ],
			'version'    => $entry['version'],
			'status'     => $entry['status'],
			'lang'       => $entry['lang'],
			'user_id'    => $entry['user_id'],
			'user_name'  => $user ? $user->display_name : '',
			'source_url' => $entry['source_url'],
			'ip'         => (string) $entry['ip'],
			'spam_score' => $entry['spam_score'],
			'created_at' => $entry['created_at'],
			'updated_at' => $entry['updated_at'],
			'fields'     => $doc ? Merge_Tags::rows( $doc, $entry, array( 'mask' => false, 'link_ttl' => HOUR_IN_SECONDS ) ) : array(),
			'reasons'    => $entry['spam_reasons'],
			'waiting'    => Restrictions::waiting( $entry['id'] ),
			'payment'    => Payments\Tags::short( $entry['id'] ),
		);
		if ( $full ) {
			$item['fields'] = $doc ? self::offered( $doc, $entry, $item['fields'] ) : array();

			$notes = array();
			foreach ( Entries::notes( $entry['id'] ) as $note ) {
				$author  = $note['user_id'] ? get_userdata( $note['user_id'] ) : null;
				$notes[] = array(
					'id'         => (int) $note['id'],
					'kind'       => $note['kind'],
					'text'       => $note['text'],
					'user'       => $author ? $author->display_name : '',
					'created_at' => $note['created_at'],
				);
			}
			$item['notes'] = $notes;
			$item['after'] = After\Rest_After::about( $entry );
			$item['place'] = Restrictions\Waiting::about( $entry );
			$item['mail']  = Mailer::log( array( 'entry' => $entry['id'], 'per_page' => 100 ) )['items'];
		}
		return $item;
	}

	/** The answers with what their fields offer, so that they can be corrected: in the language of the entry, as the form was. */
	private static function offered( array $doc, array $entry, array $rows ) {
		return Languages::in(
			$entry['lang'],
			static function () use ( $doc, $entry, $rows ) {
				$fields = array_column( Schema::localize( $doc, $entry['lang'] )['fields'], null, 'key' );
				foreach ( $rows as $i => $row ) {
					$field      = $fields[ $row['key'] ];
					$rows[ $i ] = self::choices( $row, $field );
					if ( 'repeater' !== $field['type'] ) {
						continue;
					}
					// What can be written in each row.
					$rows[ $i ]['inner']     = array();
					$rows[ $i ]['row_title'] = Repeater\View::title_pattern( $field );
					foreach ( Repeater\View::inputs( $field ) as $inner ) {
						$rows[ $i ]['inner'][] = self::choices(
							array(
								'key'       => $inner['key'],
								'label'     => Repeater\View::label( $inner ),
								'type'      => $inner['type'],
								'sensitive' => ! empty( $inner['sensitive'] ),
							),
							$inner
						);
					}
				}
				return $rows;
			}
		);
	}

	/** An answer with the choices its field offers. */
	private static function choices( array $row, array $field ) {
		$type = Fields::get( $field['type'] );
		if ( $type instanceof Fields\Choice ) {
			$row['options'] = array();
			foreach ( Fields\Choice::choices( $field ) as $option ) {
				$row['options'][] = array(
					'value' => (string) $option['value'],
					'label' => isset( $option['label'] ) && '' !== $option['label'] ? (string) $option['label'] : (string) $option['value'],
				);
			}
		} elseif ( $type instanceof Fields\Date && ! empty( $field['with_time'] ) ) {
			$row['times'] = array();
			foreach ( $type->times( $field ) as $time ) {
				$row['times'][] = array(
					'value' => $time,
					'label' => Fields\Time::show( $time ),
				);
			}
		}
		return $row;
	}

	/** GET entries. */
	public static function index( \WP_REST_Request $request ) {
		$args = array_intersect_key( $request->get_query_params(), array_flip( array( 'form', 'status', 'search', 'from', 'to', 'field', 'value', 'waiting', 'payment', 'page', 'per_page', 'order' ) ) );
		$list = Entries::query( $args );
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		return array(
			'items'  => array_map(
				function ( $entry ) {
					return self::item( $entry, false );
				},
				$list['items']
			),
			'total'  => $list['total'],
			'counts' => Entries::counts( isset( $args['form'] ) ? (int) $args['form'] : 0 ),
		);
	}

	/** GET entries/{id}. */
	public static function show( \WP_REST_Request $request ) {
		$entry = Entries::get( (int) $request['id'] );
		return $entry ? self::item( $entry, true ) : self::missing();
	}

	/** PATCH entries/{id}: { status, values }. */
	public static function update( \WP_REST_Request $request ) {
		$id    = (int) $request['id'];
		$entry = Entries::get( $id );
		if ( ! $entry ) {
			return self::missing();
		}
		$values = $request->get_param( 'values' );
		if ( is_array( $values ) && $values ) {
			$done = Answers::edit( $entry, $values );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		$status = $request->get_param( 'status' );
		if ( is_string( $status ) && ! Entries::set_status( $id, $status ) ) {
			return new \WP_Error( 'liberonda_forms_status', __( 'The status could not be changed.', 'liberonda-forms' ), array( 'status' => 400 ) );
		}
		return self::item( Entries::get( $id ), true );
	}

	/** DELETE entries/{id}. */
	public static function destroy( \WP_REST_Request $request ) {
		return Entries::delete( (int) $request['id'] ) ? array( 'deleted' => true ) : self::missing();
	}

	/** POST entries/bulk: { ids, action }. */
	public static function bulk( \WP_REST_Request $request ) {
		$ids    = array_slice( array_filter( array_map( 'absint', (array) $request->get_param( 'ids' ) ) ), 0, 500 );
		$action = $request->get_param( 'action' );
		if ( ! $ids || ! in_array( $action, self::ACTIONS, true ) ) {
			return new \WP_Error( 'liberonda_forms_bulk', __( 'Nothing to do.', 'liberonda-forms' ), array( 'status' => 400 ) );
		}
		$done = 0;
		foreach ( $ids as $id ) {
			$entry = Entries::get( $id );
			if ( ! $entry ) {
				continue;
			}
			$held = 'quarantine' === $entry['status'];
			switch ( $action ) {
				case 'delete':
					$ok = Entries::delete( $id );
					break;
				case 'release':
					$ok = Entries::release( $id );
					break;
				case 'reject':
					$ok = Entries::reject( $id );
					break;
				case 'read':
				case 'unread':
					// Marking a row must not let a quarantined message through.
					$ok = ! $held && Entries::set_status( $id, 'read' === $action ? 'read' : 'new' );
					break;
				case 'restore':
					$ok = ! $held && Entries::set_status( $id, 'read' );
					break;
				default:
					$ok = Entries::set_status( $id, 'archive' === $action ? 'archived' : 'trash' );
			}
			$done += $ok ? 1 : 0;
		}
		return array( 'done' => $done );
	}

	/** POST entries/{id}/notes: { text }. */
	public static function add_note( \WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$text = $request->get_param( 'text' );
		// Kept as written, "<" included; whoever prints it escapes it.
		$text = is_string( $text ) ? Entries::cut( Schema::text( $text ), 5000 ) : '';
		if ( ! Entries::get( $id ) ) {
			return self::missing();
		}
		if ( '' === $text ) {
			return new \WP_Error( 'liberonda_forms_note', __( 'Write a note first.', 'liberonda-forms' ), array( 'status' => 400 ) );
		}
		Entries::note( $id, $text );
		return self::item( Entries::get( $id ), true );
	}

	/** GET mail. */
	public static function mail( \WP_REST_Request $request ) {
		return Mailer::log( $request->get_query_params() );
	}

	/** GET mail/{id}: the list fields and the text of the message. */
	public static function mail_one( \WP_REST_Request $request ) {
		$row = Mailer::get( (int) $request['id'] );
		if ( ! $row ) {
			return self::missing();
		}
		$out = array();
		foreach ( array( 'id', 'entry_id', 'form_id', 'kind', 'recipient', 'subject', 'status', 'attempts', 'last_error', 'next_at', 'created_at', 'sent_at', 'source', 'body_html', 'body_text' ) as $key ) {
			$out[ $key ] = in_array( $key, array( 'id', 'entry_id', 'form_id', 'attempts' ), true ) ? (int) $row[ $key ] : $row[ $key ];
		}
		$out['recipient'] = Email_Address::readable( $out['recipient'] );
		$out['explain']   = Mail_Check::explain( $out['last_error'] );
		// Sensitive values are already dots in the stored mail. A private link would show them, or confirm for the person, so it is cut.
		foreach ( array( 'body_html', 'body_text' ) as $key ) {
			$out[ $key ] = (string) preg_replace( '/(liberonda_forms_(?:receipt|confirm|file|download|pdf|ics|pay)=|lbf-draft=)[A-Za-z0-9._\-]+/', '$1••••', (string) $out[ $key ] );
		}
		return $out;
	}

	/** POST mail/{id}/resend. */
	public static function resend( \WP_REST_Request $request ) {
		return Mailer::resend( (int) $request['id'] ) ? array( 'queued' => true ) : self::missing();
	}

	/** POST mail/test: { to }. */
	public static function test( \WP_REST_Request $request ) {
		$to  = $request->get_param( 'to' );
		$to  = is_string( $to ) && '' !== $to ? $to : wp_get_current_user()->user_email;
		$row = Mailer::address( $to ) ? Mailer::test( $to ) : null;
		if ( ! $row ) {
			return new \WP_Error( 'liberonda_forms_address', __( 'That is not an e-mail address.', 'liberonda-forms' ), array( 'status' => 400 ) );
		}
		return array(
			'status'    => $row['status'],
			'recipient' => $row['recipient'],
			'error'     => $row['last_error'],
			'explain'   => Mail_Check::explain( $row['last_error'] ),
		);
	}
}
