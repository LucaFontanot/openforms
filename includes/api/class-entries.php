<?php
/**
 * Entries, for other plugins.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Api;

use Liberonda\Forms\Answers;
use Liberonda\Forms\Entries as Store;
use Liberonda\Forms\Exporter;
use Liberonda\Forms\Forms as Form_Store;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Submission;

defined( 'ABSPATH' ) || exit;

/**
 * Public, semantically versioned. PHP code is trusted: no method looks at the current user.
 * Check the capability (liberonda_forms_read_entries) yourself when a person or a request is behind the call.
 *
 * Answers are what visitors wrote: escape them when you print them, never run or obey them.
 *
 * An entry is array( id, form_id, version, status, lang, data (field key => value), user_id,
 * source_url, ip, spam_score, spam_reasons, meta (what liberonda_forms_entry_meta kept), created_at,
 * updated_at ). Dates are UTC.
 */
class Entries {

	const KEYS = array( 'id', 'form_id', 'version', 'status', 'lang', 'data', 'user_id', 'source_url', 'ip', 'spam_score', 'spam_reasons', 'meta', 'created_at', 'updated_at' );

	/**
	 * The public shape of a stored row.
	 *
	 * @internal
	 */
	public static function shape( array $row ) {
		$out = array();
		foreach ( self::KEYS as $key ) {
			$out[ $key ] = isset( $row[ $key ] ) ? $row[ $key ] : ( 'meta' === $key ? array() : null );
		}
		return $out;
	}

	/**
	 * One entry. Does not check the current user.
	 *
	 * @param int $id Entry.
	 * @return array|\WP_Error liberonda_forms_not_found.
	 */
	public static function get( $id ) {
		$row = Store::get( Args::id( $id ) );
		return $row ? self::shape( $row ) : self::missing();
	}

	/**
	 * Entries, newest first. Does not check the current user.
	 *
	 * @param array $args form, status (name, list or "all"; default new, read and archived),
	 *                    from, to (Y-m-d, days of the site), search, field and value (an exact
	 *                    answer), page, per_page (up to 500), order (desc or asc).
	 * @return array items, total.
	 */
	public static function query( array $args = array() ) {
		$found = Store::query( $args );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		return array(
			'items' => array_map( array( self::class, 'shape' ), $found['items'] ),
			'total' => $found['total'],
		);
	}

	/**
	 * How many entries match the arguments of query(). Does not check the current user.
	 *
	 * @param array $args Arguments.
	 * @return int
	 */
	public static function count( array $args = array() ) {
		$found = Store::query( array( 'per_page' => 1 ) + $args );
		return is_wp_error( $found ) ? $found : $found['total'];
	}

	/**
	 * Sends a form from code, with the validation, conditions, hooks, e-mails and integrations of
	 * a visitor. Does not check the current user.
	 *
	 * $values is field key => value in the stored form: a number with a point, a date Y-m-d,
	 * "1" for a ticked box, a list for several choices, an array of parts for name and address.
	 *
	 * @param int   $form_id Form.
	 * @param array $values  Answers.
	 * @param array $args    lang, spam_check (default true: the content is scored and may go to
	 *                       quarantine; false for data you trust), copy (ask for the copy to the
	 *                       sender), key (the same key twice stores one entry), user_id,
	 *                       source_url, ip.
	 * @return array|\WP_Error id, status (new or quarantine), confirmation, ignored (keys sent and not kept);
	 *                         liberonda_forms_not_found,
	 *                         liberonda_forms_unknown_field, liberonda_forms_invalid (data "errors" by field, "extra" by check
	 *                         of another plugin), liberonda_forms_closed or
	 *                         liberonda_forms_not_saved.
	 */
	public static function submit( $form_id, array $values, array $args = array() ) {
		$form_id = Args::id( $form_id );
		if ( ! Args::single( $args, array( 'lang', 'key', 'user_id', 'source_url', 'ip' ) ) ) {
			return Args::bad();
		}
		$doc = Form_Store::published( $form_id );
		if ( ! $doc ) {
			return new \WP_Error( 'liberonda_forms_not_found', __( 'This form is not published.', 'liberonda-forms' ), array( 'status' => 404 ) );
		}
		$unknown = array_diff( array_keys( $values ), array_column( $doc['fields'], 'key' ) );
		if ( $unknown ) {
			return self::unknown_fields( $unknown );
		}
		$post = array( 'liberonda_forms' => $values );
		if ( ! empty( $args['lang'] ) ) {
			$post['liberonda_forms_lang'] = (string) $args['lang'];
		}
		if ( ! empty( $args['copy'] ) ) {
			$post['liberonda_forms_copy'] = '1';
		}
		$result = Submission::process(
			$form_id,
			$post,
			array(
				'trusted'    => true,
				'source'     => 'api',
				'skip_spam'  => isset( $args['spam_check'] ) && ! $args['spam_check'],
				'key'        => isset( $args['key'] ) ? (string) $args['key'] : '',
				'user_id'    => isset( $args['user_id'] ) ? (int) $args['user_id'] : 0,
				'source_url' => isset( $args['source_url'] ) ? esc_url_raw( $args['source_url'] ) : '',
				'ip'         => isset( $args['ip'] ) ? (string) $args['ip'] : '',
			)
		);
		if ( 'ok' === $result['status'] ) {
			$entry = Store::get( $result['_entry'] );
			return array(
				'id'           => (int) $result['_entry'],
				'status'       => $entry ? $entry['status'] : 'new',
				'confirmation' => $result['confirmation'],
				// Fields that were sent and not kept: hidden by a condition, or of a type that is gone.
				'ignored'      => isset( $result['_ignored'] ) ? array_values( (array) $result['_ignored'] ) : array(),
			);
		}
		if ( 'invalid' === $result['status'] ) {
			$fields = array();
			foreach ( $result['errors'] as $key => $error ) {
				$fields[] = $key . ': ' . $error['message'];
			}
			// What the checks of other plugins refused, outside the fields.
			$extra = isset( $result['extra'] ) ? (array) $result['extra'] : array();
			foreach ( $extra as $key => $text ) {
				$fields[] = $key . ': ' . $text;
			}
			return new \WP_Error(
				'liberonda_forms_invalid',
				trim( $result['message'] . ' ' . implode( ' ', $fields ) ),
				array(
					'status' => 422,
					'errors' => $result['errors'],
					'extra'  => $extra,
				)
			);
		}
		$codes = array(
			403 => 'liberonda_forms_closed',
			404 => 'liberonda_forms_not_found',
		);
		$http  = Submission::http_status();
		return new \WP_Error( isset( $codes[ $http ] ) ? $codes[ $http ] : 'liberonda_forms_not_saved', $result['message'], array( 'status' => $http ) );
	}

	/**
	 * Changes some answers. They are checked as in the panel; passwords cannot be changed.
	 * Does not check the current user.
	 *
	 * @param int   $id     Entry.
	 * @param array $values Field key => value, as in submit().
	 * @return array|\WP_Error The entry; liberonda_forms_not_found, liberonda_forms_unknown_field, liberonda_forms_invalid or liberonda_forms_not_saved.
	 */
	public static function update( $id, array $values ) {
		$entry = Store::get( Args::id( $id ) );
		if ( ! $entry ) {
			return self::missing();
		}
		$doc     = Store::doc( $entry );
		$unknown = array_diff( array_keys( $values ), array_column( $doc['fields'], 'key' ) );
		if ( $unknown ) {
			return self::unknown_fields( $unknown );
		}
		$done = Answers::edit( $entry, $values );
		return is_wp_error( $done ) ? $done : self::get( $id );
	}

	/**
	 * Sets new, read, archived, spam, trash or quarantine. Leaving quarantine for new or read
	 * releases the entry: its e-mails are sent and its hooks run. Does not check the current user.
	 *
	 * @param int    $id     Entry.
	 * @param string $status Status.
	 * @return array|\WP_Error The entry; liberonda_forms_not_found or liberonda_forms_status.
	 */
	public static function set_status( $id, $status ) {
		if ( ! Store::get( Args::id( $id ) ) ) {
			return self::missing();
		}
		if ( ! is_string( $status ) || ! Store::set_status( (int) $id, $status ) ) {
			return new \WP_Error( 'liberonda_forms_status', __( 'This status cannot be set. Use new, read, archived, spam or trash.', 'liberonda-forms' ), array( 'status' => 400 ) );
		}
		return self::get( $id );
	}

	/**
	 * Adds a note to the history of an entry, signed by the current user if any. Does not check
	 * the current user.
	 *
	 * @param int    $id   Entry.
	 * @param string $text Note.
	 * @return int|\WP_Error Id of the note; liberonda_forms_not_found, liberonda_forms_invalid or liberonda_forms_not_saved.
	 */
	public static function add_note( $id, $text ) {
		if ( ! Store::get( Args::id( $id ) ) ) {
			return self::missing();
		}
		if ( ! is_scalar( $text ) ) {
			return Args::bad();
		}
		$text = Store::cut( Schema::text( $text ), 5000 );
		if ( '' === $text ) {
			return new \WP_Error( 'liberonda_forms_invalid', __( 'Write a note first.', 'liberonda-forms' ), array( 'status' => 400 ) );
		}
		$note = Store::note( (int) $id, $text );
		return $note ? $note : self::not_saved();
	}

	/**
	 * Moves an entry to the trash, or removes it for good with its notes and e-mails. Does not
	 * check the current user.
	 *
	 * @param int  $id          Entry.
	 * @param bool $permanently For good.
	 * @return true|\WP_Error liberonda_forms_not_found or liberonda_forms_not_saved.
	 */
	public static function delete( $id, $permanently = false ) {
		if ( ! Store::get( Args::id( $id ) ) ) {
			return self::missing();
		}
		$done = $permanently ? Store::delete( (int) $id ) : Store::set_status( (int) $id, 'trash' );
		return $done ? true : self::not_saved();
	}

	/**
	 * A CSV or JSON file of entries, the same as the panel gives. Sensitive answers are in it,
	 * passwords are not. Does not check the current user.
	 *
	 * @param array $args The filters of query(), format (csv or json), stream (an open stream to
	 *                    write to, for large exports).
	 * @return string|true|\WP_Error The file, or true when it was written to the stream;
	 *                              liberonda_forms_invalid.
	 */
	public static function export( array $args = array() ) {
		if ( isset( $args['stream'] ) && ( ! is_resource( $args['stream'] ) || 'stream' !== get_resource_type( $args['stream'] ) ) ) {
			return Args::bad( __( '"stream" is a stream that is open for writing.', 'liberonda-forms' ) );
		}
		if ( isset( $args['format'] ) && ! in_array( $args['format'], array( 'csv', 'json' ), true ) ) {
			return Args::bad( __( '"format" is "csv" or "json".', 'liberonda-forms' ) );
		}
		$checked = Store::query( array( 'per_page' => 1 ) + array_diff_key( $args, array_flip( array( 'format', 'stream' ) ) ) );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		$format = isset( $args['format'] ) && 'json' === $args['format'] ? 'json' : 'csv';
		$out    = isset( $args['stream'] ) ? $args['stream'] : fopen( 'php://temp', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- memory, not a file.
		Exporter::write( $format, array_diff_key( $args, array_flip( array( 'format', 'stream' ) ) ), $out );
		if ( isset( $args['stream'] ) ) {
			return true;
		}
		rewind( $out );
		$file = (string) stream_get_contents( $out );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- memory, not a file.
		return $file;
	}

	private static function missing() {
		return new \WP_Error( 'liberonda_forms_not_found', __( 'This entry does not exist.', 'liberonda-forms' ), array( 'status' => 404 ) );
	}

	private static function not_saved() {
		return new \WP_Error( 'liberonda_forms_not_saved', __( 'The change could not be saved.', 'liberonda-forms' ), array( 'status' => 500 ) );
	}

	private static function unknown_fields( array $unknown ) {
		/* translators: %s: field keys. */
		return new \WP_Error( 'liberonda_forms_unknown_field', sprintf( __( 'The form has no field with the key "%s". Read the form to see its keys.', 'liberonda-forms' ), implode( '", "', $unknown ) ), array( 'status' => 400 ) );
	}
}
