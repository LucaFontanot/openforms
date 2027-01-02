<?php
/**
 * Answers that may be given only once.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Asked after the anti-bot, so that nobody can try a list of addresses, and again under a lock just
 * before saving, so that two people at once cannot both have the last one.
 */
class Unique {

	/**
	 * The fields of a form with that setting, and the groups with one of them in their rows.
	 *
	 * @param array $doc Document.
	 * @return array[]
	 */
	public static function fields( array $doc ): array {
		return array_filter(
			$doc['fields'],
			static function ( $field ) {
				return ! empty( $field['unique'] ) || array_filter( array_column( Repeater\Rows::fields( $field ), 'unique' ) );
			}
		);
	}

	/**
	 * The answers to ask about.
	 *
	 * @param array $doc    Document.
	 * @param array $values Answers.
	 * @return array[] { field, key: where it is stored, name: of its error, value }.
	 */
	private static function answers( array $doc, array $values ): array {
		$out = array();
		foreach ( self::fields( $doc ) as $field ) {
			$key   = $field['key'];
			$value = isset( $values[ $key ] ) ? $values[ $key ] : '';
			if ( 'repeater' !== $field['type'] ) {
				if ( is_string( $value ) && '' !== $value ) {
					$out[] = array(
						'field' => $field,
						'key'   => $key,
						'name'  => $key,
						'value' => $value,
					);
				}
				continue;
			}
			foreach ( Repeater\Rows::filled( $value ) as $n => $row ) {
				foreach ( Repeater\Rows::fields( $field ) as $inner ) {
					$one = isset( $row[ $inner['key'] ] ) ? $row[ $inner['key'] ] : '';
					if ( ! empty( $inner['unique'] ) && is_string( $one ) && '' !== $one ) {
						$out[] = array(
							'field' => $inner,
							'key'   => $key . '.' . $inner['key'],
							'name'  => $key . '.' . $n . '.' . $inner['key'],
							'value' => $one,
						);
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Errors for the answers another message already holds. Spam and deleted messages do not count.
	 *
	 * @param int   $form_id Form.
	 * @param array $doc     Document in the language of the visitor.
	 * @param array $values  Answers.
	 * @param int   $except  Message that does not count: the one being changed.
	 * @return array Field key, or "group.row.key", => array( message ).
	 */
	public static function errors( $form_id, array $doc, array $values, $except = 0 ): array {
		$errors = array();
		$here   = array();
		foreach ( self::answers( $doc, $values ) as $one ) {
			$field = $one['field'];
			$same  = $one['key'] . ' ' . strtolower( $one['value'] );
			if ( isset( $here[ $same ] ) ) {
				$errors[ $one['name'] ] = array( 'message' => __( 'This answer is already in another row. Use another one.', 'liberonda-forms' ) );
			} elseif ( self::holder( $form_id, $one['key'], $one['value'], (int) $except ) ) {
				$errors[ $one['name'] ] = array( 'message' => ! empty( $field['errors']['unique'] ) ? $field['errors']['unique'] : __( 'This answer was already given in another message. Use another one.', 'liberonda-forms' ) );
			}
			$here[ $same ] = true;
		}

		return $errors;
	}

	/**
	 * Writes the changed answers of a stored message, unless another one holds them. An answer that
	 * stays as it was is not asked about: the setting may be newer than the message.
	 *
	 * @param array $entry Entry.
	 * @param array $doc   Its document.
	 * @param array $clean Answers, checked.
	 * @return true|\WP_Error The error has the messages of the fields in its data.
	 */
	public static function change( array $entry, array $doc, array $clean ) {
		$new = array_filter(
			$clean,
			static function ( $value, $key ) use ( $entry ) {
				return ! isset( $entry['data'][ $key ] ) || $entry['data'][ $key ] !== $value;
			},
			ARRAY_FILTER_USE_BOTH
		);
		foreach ( self::fields( $doc ) as $field ) {
			$key = $field['key'];
			if ( 'repeater' !== $field['type'] || empty( $new[ $key ] ) ) {
				continue;
			}
			// Of the rows too: what one of them already held may stay.
			$had = Repeater\Rows::filled( isset( $entry['data'][ $key ] ) ? $entry['data'][ $key ] : array() );
			foreach ( $new[ $key ] as $n => $row ) {
				foreach ( Repeater\Rows::fields( $field ) as $inner ) {
					if ( isset( $row[ $inner['key'] ] ) && in_array( $row[ $inner['key'] ], array_column( $had, $inner['key'] ), true ) ) {
						unset( $new[ $key ][ $n ][ $inner['key'] ] );
					}
				}
			}
		}
		$ask    = (bool) array_intersect_key( $new, array_flip( array_column( self::fields( $doc ), 'key' ) ) );
		$lock   = 'limit' . (int) $entry['form_id'];
		$failed = new \WP_Error( 'liberonda_forms_not_saved', __( 'The change could not be saved.', 'liberonda-forms' ), array( 'status' => 500 ) );
		if ( $ask && ! Spam\Counter::lock( $lock, 10 ) ) {
			return $failed;
		}
		try {
			$taken = $ask ? self::errors( (int) $entry['form_id'], $doc, $new, (int) $entry['id'] ) : array();
			if ( $taken ) {
				// The panel marks the whole group.
				foreach ( $taken as $name => $error ) {
					$group = explode( '.', $name )[0];
					if ( $group !== $name ) {
						unset( $taken[ $name ] );
						$taken += array( $group => $error );
					}
				}
				return new \WP_Error(
					'liberonda_forms_invalid',
					__( 'Please check the fields marked below.', 'liberonda-forms' ),
					array(
						'status' => 422,
						'errors' => array_map( 'strval', array_combine( array_keys( $taken ), array_column( $taken, 'message' ) ) ),
					)
				);
			}

			return Entries::update_values( $entry['id'], $clean ) ? true : $failed;
		} finally {
			if ( $ask ) {
				Spam\Counter::unlock( $lock );
			}
		}
	}

	/**
	 * A message comes back from spam or the trash. It is never refused: a note says which of its
	 * answers another message holds by now.
	 *
	 * @param int $id Entry.
	 */
	public static function returned( $id ) {
		$entry = Entries::get( $id );
		$doc   = $entry ? Entries::doc( $entry ) : array();
		if ( empty( $doc['fields'] ) ) {
			return;
		}
		$said = array_column( Entries::notes( $id ), 'text' );
		foreach ( self::answers( $doc, $entry['data'] ) as $one ) {
			$field = $one['field'];
			$other = self::holder( (int) $entry['form_id'], $one['key'], $one['value'], (int) $id );
			if ( ! $other ) {
				continue;
			}
			/* translators: 1: name of the field, 2: number of the other message. */
			$text = sprintf( __( 'Duplicate: the answer to "%1$s" is also in entry %2$d, although it may be given only once.', 'liberonda-forms' ), '' !== $field['label'] ? $field['label'] : $field['key'], $other );
			if ( ! in_array( $text, $said, true ) ) {
				Entries::note( $id, $text, 'event' );
			}
		}
	}

	/** Another message with the same answer, 0 when there is none. */
	private static function holder( $form_id, $key, $value, $except ): int {
		global $wpdb;
		// The short column has the index, the long one the whole text.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT v.entry_id FROM %i v INNER JOIN %i e ON e.id = v.entry_id WHERE v.form_id = %d AND v.field_key = %s AND v.value = %s AND v.text_value = %s AND e.status NOT IN ( %s, %s ) AND e.id <> %d LIMIT 1',
				Install::table( 'values' ),
				Install::table( 'entries' ),
				$form_id,
				$key,
				Entries::cut( $value, 190 ),
				$value,
				'spam',
				'trash',
				$except
			)
		);
	}
}
