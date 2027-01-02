<?php
/**
 * Retention, export and erasure.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own tables.

/**
 * Old entries leave by themselves; a person's entries can be found by address.
 */
class Privacy {

	const PAGE = 100;

	/** Add hooks. */
	public static function init() {
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( 'liberonda_forms_daily_event', Hooks::safe( array( self::class, 'cleanup' ) ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		add_action( 'admin_init', array( self::class, 'policy' ) );
		Services\Policy::init();
	}

	/** Make sure the daily event exists. */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'liberonda_forms_daily_event' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'liberonda_forms_daily_event' );
		}
	}

	/** Days an entry of a form is kept; 0 is for ever. */
	public static function retention( $form_id ) {
		$form = Forms::get( $form_id );
		$doc  = null;
		if ( $form ) {
			// What was published counts, not a change still being edited.
			$doc = Entries::doc( array( 'form_id' => $form_id, 'version' => $form['version'] ) );
		}
		$days = Cleaner::whole( isset( $doc['settings']['privacy']['retention_days'] ) ? $doc['settings']['privacy']['retention_days'] : 0 );
		// Deleting is the last thing to do on a doubtful value: an unreadable one keeps everything.
		if ( null === $days ) {
			return 0;
		}
		return $days ? $days : (int) Cleaner::whole( Settings::get( 'privacy.retention_days' ) );
	}

	/** Delete what is older than allowed, quarantine included. */
	public static function cleanup() {
		global $wpdb;
		$table = Install::table( 'entries' );
		$stop  = time() + 60;
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT form_id FROM %i', $table ) ) as $form_id ) {
			$days = self::retention( (int) $form_id );
			if ( ! $days ) {
				continue;
			}
			$limit = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
			do {
				$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id = %d AND created_at < %s ORDER BY id LIMIT %d', $table, $form_id, $limit, self::PAGE ) );
				foreach ( $ids as $id ) {
					Entries::delete( (int) $id );
				}
			} while ( count( $ids ) === self::PAGE && time() < $stop );
		}
		// Messages that belong to no entry: digests and tests.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE entry_id = 0 AND created_at < %s', Install::table( 'mail' ), gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) );
	}

	/** Keys of the e-mail fields of every version of every form: form id => keys. */
	private static function email_keys() {
		global $wpdb;
		$docs = array_merge(
			(array) $wpdb->get_results( $wpdb->prepare( 'SELECT id AS form_id, doc FROM %i', Install::table( 'forms' ) ), ARRAY_A ),
			(array) $wpdb->get_results( $wpdb->prepare( 'SELECT form_id, doc FROM %i', Install::table( 'versions' ) ), ARRAY_A )
		);
		$out  = array();
		foreach ( $docs as $row ) {
			$doc = json_decode( $row['doc'], true );
			foreach ( isset( $doc['fields'] ) ? (array) $doc['fields'] : array() as $field ) {
				if ( 'email' === $field['type'] ) {
					$out[ (int) $row['form_id'] ][ $field['key'] ] = $field['key'];
				}
				// Under this name the answers in the rows of a group are searched.
				foreach ( Repeater\Rows::fields( $field ) as $inner ) {
					if ( 'email' === $inner['type'] ) {
						$name = $field['key'] . '.' . $inner['key'];

						$out[ (int) $row['form_id'] ][ $name ] = $name;
					}
				}
			}
		}
		return $out;
	}

	/** The spellings of an address, ASCII first; empty when it is not one. */
	private static function forms_of( $email ) {
		$email = strtolower( Email_Address::stored( $email ) );
		return is_email( $email ) ? array_values( array_unique( array( $email, strtolower( Email_Address::readable( $email ) ) ) ) ) : array();
	}

	/** E-mails of the site to an address: those in the queue and those waiting for it. */
	private static function messages( array $forms, array $own ) {
		global $wpdb;
		$in   = implode( ',', array_fill( 0, count( $forms ), '%s' ) );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, entry_id, subject, body_text, created_at FROM %i WHERE recipient IN ($in) ORDER BY id DESC LIMIT %d", array_merge( array( Install::table( 'mail' ) ), $forms, array( self::PAGE ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
		foreach ( Mail_Spill::to( $forms ) as $mail ) {
			$rows[] = $mail + array(
				'id'         => $mail['uid'],
				'entry_id'   => 0,
				'subject'    => '',
				'body_text'  => '',
				'created_at' => '',
			);
		}
		$out = array();
		foreach ( $rows as $row ) {
			$items = array(
				array(
					'name'  => __( 'Date (UTC)', 'liberonda-forms' ),
					'value' => $row['created_at'],
				),
				array(
					'name'  => __( 'Subject', 'liberonda-forms' ),
					'value' => Entries::readable( $row['subject'] ),
				),
			);
			// A message about somebody else's answers, sent to staff, stays theirs.
			if ( ! $row['entry_id'] || in_array( (int) $row['entry_id'], $own, true ) ) {
				$items[] = array(
					'name'  => __( 'Text', 'liberonda-forms' ),
					'value' => Entries::readable( $row['body_text'] ),
				);
			}
			$out[] = array(
				'group_id'    => 'liberonda-forms-mail',
				'group_label' => __( 'E-mails sent to you', 'liberonda-forms' ),
				'item_id'     => 'liberonda-forms-mail-' . $row['id'],
				'data'        => $items,
			);
		}
		return $out;
	}

	/** Ids of the entries of a person. */
	public static function find( $email, $offset = 0, $limit = self::PAGE ) {
		global $wpdb;
		$forms = self::forms_of( $email );
		if ( ! $forms ) {
			return array();
		}
		$email = $forms[0];
		$or     = array( 'e.email_hash = %s' );
		$params = array( Install::table( 'entries' ), Entries::email_hash( $email ) );
		$user   = get_user_by( 'email', $email );
		if ( $user ) {
			// Staff send forms for other people: an entry with another address is not about them.
			$or[]     = "(e.user_id = %d AND e.email_hash = '')";
			$params[] = $user->ID;
		}
		foreach ( self::email_keys() as $form_id => $keys ) {
			$or[] = 'EXISTS (SELECT 1 FROM %i v WHERE v.entry_id = e.id AND v.form_id = %d AND v.value IN (' . implode( ',', array_fill( 0, count( $forms ), '%s' ) ) . ') AND v.field_key IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . '))';
			array_push( $params, Install::table( 'values' ), $form_id );
			$params = array_merge( $params, $forms );
			$params = array_merge( $params, array_values( $keys ) );
		}
		array_push( $params, $limit, $offset );
		$or = implode( ' OR ', $or );
		// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- conditions are literals with their placeholders.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT e.id FROM %i e WHERE $or ORDER BY e.id LIMIT %d OFFSET %d", $params ) ) );
	}

	/** Register the exporter. */
	public static function exporters( $list ) {
		$list['liberonda-forms'] = array(
			'exporter_friendly_name' => __( 'Liberonda Forms entries', 'liberonda-forms' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $list;
	}

	/** Register the eraser. */
	public static function erasers( $list ) {
		$list['liberonda-forms'] = array(
			'eraser_friendly_name' => __( 'Liberonda Forms entries', 'liberonda-forms' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $list;
	}

	/** One page of the personal data of an address. */
	public static function export( $email, $page = 1 ) {
		$ids  = self::find( $email, ( max( 1, (int) $page ) - 1 ) * self::PAGE );
		$data = array();
		foreach ( $ids as $id ) {
			$entry = Entries::get( $id );
			$doc   = Entries::doc( $entry );
			$form  = Forms::get( $entry['form_id'] );
			$items = array(
				array(
					'name'  => __( 'Form', 'liberonda-forms' ),
					'value' => $form ? $form['title'] : (string) $entry['form_id'],
				),
				array(
					'name'  => __( 'Date (UTC)', 'liberonda-forms' ),
					'value' => $entry['created_at'],
				),
				array(
					'name'  => __( 'Page', 'liberonda-forms' ),
					'value' => $entry['source_url'],
				),
				array(
					'name'  => __( 'Language', 'liberonda-forms' ),
					'value' => $entry['lang'],
				),
			);
			if ( $entry['ip'] ) {
				$items[] = array(
					'name'  => __( 'IP address', 'liberonda-forms' ),
					'value' => $entry['ip'],
				);
			}
			foreach ( Merge_Tags::rows( $doc, $entry, array( 'mask' => false, 'skip' => array( 'password' ) ) ) as $row ) {
				$text    = empty( $row['table'] ) ? $row['text'] : nl2br( Merge_Tags::safe( $row['text'] ) );
				$items[] = array(
					'name'  => $row['label'],
					'value' => empty( $row['files'] ) ? $text : Merge_Tags::linked( $row['files'], 'html' ),
				);
			}
			foreach ( Extras::readable( Extras::read( $id ) ) as $name => $value ) {
				$items[] = array(
					'name'  => $name,
					'value' => $value,
				);
			}
			$items  = array_merge( $items, Integrations::personal_data( $id ), Payments\Tags::personal( $id ) );
			if ( Restrictions::waiting( $id ) ) {
				$items[] = array(
					'name'  => __( 'Waiting list', 'liberonda-forms' ),
					'value' => __( 'Waiting for a place', 'liberonda-forms' ),
				);
			}
			$data[] = array(
				'group_id'    => 'liberonda-forms-entries',
				'group_label' => __( 'Messages sent through forms', 'liberonda-forms' ),
				'item_id'     => 'liberonda-forms-entry-' . $id,
				'data'        => $items,
			);
		}
		$done  = count( $ids ) < self::PAGE;
		$forms = self::forms_of( $email );
		// With the last page of entries: the messages.
		if ( $done && $forms ) {
			$data = array_merge( $data, self::messages( $forms, self::find( $email, 0, 10000 ) ) );
		}
		return array(
			'data' => $data,
			'done' => $done,
		);
	}

	/** Delete one batch of the entries of an address, and the mail still addressed to it. */
	public static function erase( $email, $page = 1 ) {
		global $wpdb;
		unset( $page ); // Deleted rows do not come back, so the first page is always the next.
		$ids     = self::find( $email );
		$removed = 0;
		foreach ( $ids as $id ) {
			$removed += Entries::delete( $id ) ? 1 : 0;
		}
		$forms = self::forms_of( $email );
		if ( $forms ) {
			$in       = implode( ',', array_fill( 0, count( $forms ), '%s' ) );
			$removed += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE recipient IN ($in)", array_merge( array( Install::table( 'mail' ) ), $forms ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
			$removed += Mail_Spill::forget_recipient( $forms );
		}
		$kept = count( $ids ) - count( array_filter( $ids, function ( $id ) {
			return ! Entries::get( $id );
		} ) );
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => $kept > 0,
			'messages'       => array(),
			// Stop when a batch is short, or when nothing could be deleted.
			'done'           => count( $ids ) < self::PAGE || 0 === $removed,
		);
	}

	/** A setting of the forms, as the settings of their published or working copy say. */
	private static function form_settings( $name ) {
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT doc FROM %i', Install::table( 'forms' ) ) ) as $json ) {
			$doc = json_decode( $json, true );
			if ( ! empty( $doc['settings']['privacy'][ $name ] ) ) {
				$out[] = $doc['settings']['privacy'][ $name ];
			}
		}
		return $out;
	}

	private static function ip_sentence() {
		return Settings::get( 'privacy.store_ip' ) || self::form_settings( 'store_ip' )
			? __( 'Your IP address is stored with the message.', 'liberonda-forms' )
			: __( 'Your IP address is not stored.', 'liberonda-forms' );
	}

	private static function retention_sentence() {
		$days = (int) Cleaner::whole( Settings::get( 'privacy.retention_days' ) );
		if ( $days > 0 ) {
			/* translators: %d: number of days. */
			$text = sprintf( _n( 'Messages are deleted %d day after they were sent.', 'Messages are deleted %d days after they were sent.', $days, 'liberonda-forms' ), $days );
		} else {
			$text = __( 'Messages are kept until the owner of the site deletes them.', 'liberonda-forms' );
		}
		return self::form_settings( 'retention_days' ) ? $text . ' ' . __( 'Some forms set another time.', 'liberonda-forms' ) : $text;
	}

	/** Text offered to the privacy policy guide of WordPress. */
	public static function policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$texts = array(
			__( 'When you send a form on this site, we store what you wrote, the date, the language and the page you sent it from. If you are logged in, the message is linked to your account.', 'liberonda-forms' ),
			__( 'To stop unwanted messages, the site scores each one on the server itself. It counts messages per network with a hash that changes every day.', 'liberonda-forms' ),
			self::ip_sentence(),
			__( 'A form that may be sent a limited number of times from a browser keeps a random number in that browser, and the site keeps a hash of it with the message. It is of no use on another form or another site.', 'liberonda-forms' ),
			__( 'Messages are sent by e-mail to the people who answer them. If you ask for a copy, it goes to the address you wrote in the form.', 'liberonda-forms' ),
			self::retention_sentence(),
			__( 'You can ask to see or delete your messages. What you receive holds your answers and the e-mails sent to you; it does not hold the score given against unwanted messages or the internal notes of the staff.', 'liberonda-forms' ),
		);
		if ( Settings::get( 'stats.enabled' ) ) {
			$texts[] = __( 'We count how many people see, start and send our forms, by day, kind of device, page, language and the site they came from. These numbers say nothing about a single person, and no cookie is used.', 'liberonda-forms' );
		}
		$texts = array_merge( $texts, Services\Policy::texts() );
		wp_add_privacy_policy_content( 'Liberonda Forms', wp_kses_post( '<p>' . implode( '</p><p>', $texts ) . '</p>' ) );
	}
}
