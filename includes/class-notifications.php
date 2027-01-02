<?php
/**
 * Who is told about an accepted entry.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The owner's recipients, the tags that name an e-mail field and the limits on those.
 */
class Notifications {

	private static function matches( $when, array $doc, array $entry ) {
		return empty( $when ) || Logic::test( $when, Entries::values( $doc, $entry['data'] ), $doc['fields'] );
	}

	/**
	 * Turn the owner's recipient list into addresses.
	 * A tag may only name an e-mail field, so no free text ever becomes a recipient.
	 *
	 * @param array $typed Gets, as keys, the addresses the visitor typed.
	 * @param array $owned Gets, as keys, the addresses the owner of the form wrote.
	 */
	private static function recipients( array $list, array $doc, array $entry, array &$typed, array &$owned ) {
		$out = array();
		foreach ( $list as $item ) {
			$item = trim( (string) $item );
			$mine = true;
			if ( '{site:email}' === $item ) {
				$item = get_option( 'admin_email' );
			} elseif ( preg_match( '/^\{field:([a-z0-9_]+)\}$/', $item, $m ) ) {
				$item = '';
				$mine = false;
				foreach ( $doc['fields'] as $field ) {
					if ( $field['key'] === $m[1] && 'email' === $field['type'] && isset( $entry['data'][ $m[1] ] ) ) {
						$item = $entry['data'][ $m[1] ];
					}
				}
				if ( Mailer::address( $item ) ) {
					$typed[ strtolower( $item ) ] = true;
				}
			}
			$address = Mailer::address( $item );
			if ( $address && $mine ) {
				$owned[ strtolower( $address ) ] = true;
			}
			if ( $address ) {
				$out[ strtolower( $address ) ] = $address;
			}
		}
		return array_values( $out );
	}

	/**
	 * Queue the notifications of a form for an accepted entry.
	 *
	 * @param array  $entry  Entry.
	 * @param array  $doc    Form.
	 * @param string $ip     Address of the visitor, '' when nobody waits.
	 * @param string $moment What has just happened: "sent", "confirmed" (the address),
	 *                       "approved" or "rejected" (the entry), "waiting" or "placed" (the list),
	 *                       "unpaid", "paid", "failed" or "refunded" (the payment).
	 */
	public static function send( array $entry, array $doc, $ip = '', $moment = 'sent' ) {
		$waits   = 'sent' === $moment ? Mail_Optin::ask( $entry, $doc, $ip ) : Mail_Optin::PENDING === Mail_Optin::state( $entry['id'] );
		$reached = array( 'sent', $moment );
		if ( 'confirmed' === $moment ) {
			// The entry may have been answered while the address was not confirmed yet.
			$reached[] = After\Approval::state( $entry['id'] );
			$reached[] = Restrictions\Waiting::moment( $entry['id'] );
			$reached   = array_merge( $reached, Payments\Arrival::reached( $entry['id'] ) );
		}
		// The owner reads in the main language of the form.
		$lang = isset( $doc['language'] ) ? $doc['language'] : '';
		Languages::in(
			$lang ? $lang : get_locale(),
			function () use ( $entry, $doc, $lang, $ip, $moment, $waits, $reached ) {
				foreach ( (array) ( isset( $doc['notifications'] ) ? $doc['notifications'] : array() ) as $n ) {
					$event = isset( $n['event'] ) ? $n['event'] : 'sent';
					$holds = ! empty( $n['confirmed'] );
					// Without an address to confirm there is nothing to wait for.
					if ( 'confirmed' === $moment ? ! $holds || ! in_array( $event, $reached, true ) : $event !== $moment || ( $waits && $holds ) ) {
						continue;
					}
					try {
						if ( ! empty( $n['enabled'] ) && self::matches( isset( $n['when'] ) ? $n['when'] : null, $doc, $entry ) ) {
							self::one( $n, $entry, $doc, $lang, $ip, 'confirmed' === $moment ? self::queued( $entry, $n ) : array() );
						}
					} catch ( \Throwable $e ) {
						// One broken notification must not silence the others.
						Entries::note( $entry['id'], 'notification failed: ' . $e->getMessage(), 'event', 0 );
					}
				}
			}
		);
	}

	/** Whether an e-mail of the form leaves only when somebody has accepted or refused this entry. */
	public static function awaits( array $doc, array $entry ) {
		foreach ( (array) ( isset( $doc['notifications'] ) ? $doc['notifications'] : array() ) as $n ) {
			if ( ! empty( $n['enabled'] ) && isset( $n['event'] ) && in_array( $n['event'], array( 'approved', 'rejected' ), true ) && self::matches( isset( $n['when'] ) ? $n['when'] : null, $doc, $entry ) ) {
				return true;
			}
		}
		return false;
	}

	/** Who has this e-mail in the queue already: a confirmation that was interrupted is done again. */
	private static function queued( array $entry, array $n ) {
		global $wpdb;
		$rows = empty( $n['id'] ) ? array() : $wpdb->get_col( $wpdb->prepare( "SELECT recipient FROM %i WHERE entry_id = %d AND source = %s AND kind = 'notification'", Install::table( 'mail' ), $entry['id'], $n['id'] ) ); // phpcs:ignore WordPress.DB
		return array_fill_keys( array_map( 'strtolower', $rows ), true );
	}

	/** @param array $done Gets no second copy: addresses, in small letters, as keys. */
	private static function one( array $n, array $entry, array $doc, $lang, $ip, array $done = array() ) {
		$to = (array) $n['to'];
		foreach ( (array) ( isset( $n['routes'] ) ? $n['routes'] : array() ) as $route ) {
			if ( ! empty( $route['to'] ) && self::matches( isset( $route['when'] ) ? $route['when'] : null, $doc, $entry ) ) {
				$to = array_merge( $to, explode( ',', $route['to'] ) );
			}
		}
		$typed = array();
		$owned = array();
		$lists = array();
		foreach ( array(
			'to'  => $to,
			'cc'  => isset( $n['cc'] ) ? (array) $n['cc'] : array(),
			'bcc' => isset( $n['bcc'] ) ? (array) $n['bcc'] : array(),
		) as $name => $list ) {
			$lists[ $name ] = self::recipients( $list, $doc, $entry, $typed, $owned );
		}
		// Writing to a typed address is what a spammer would want: limits for the address and for the network.
		// The owner's own addresses are never limited. A release from quarantine has no network.
		$over = array();
		foreach ( array_keys( array_diff_key( $typed, $owned ) ) as $email ) {
			if ( ( '' !== $ip && ! Spam\Counter::attempt( 'vn' . Spam\Counter::hash( Spam\Counter::network( $ip ) ), Spam\Counter::send_limit( $ip ) ) )
				|| ! Spam\Counter::attempt( 'v' . Spam\Counter::hash( Spam\Counter::mailbox( $email ) ), 10 ) ) {
				$over[ $email ] = true;
			}
		}
		// Nothing disappears: what is over the limit stays in the log, to be sent by hand.
		$extra = array();
		foreach ( $lists as $name => $list ) {
			$lists[ $name ] = array();
			foreach ( $list as $address ) {
				if ( isset( $over[ strtolower( $address ) ] ) ) {
					$extra[] = $address;
				} else {
					$lists[ $name ][] = $address;
				}
			}
		}
		// Somebody must be in "to": the copies take its place.
		foreach ( array( 'cc', 'bcc' ) as $name ) {
			if ( ! $lists['to'] ) {
				$lists['to']    = $lists[ $name ];
				$lists[ $name ] = array();
			}
		}
		$to  = $lists['to'];
		$cc  = $lists['cc'];
		$bcc = $lists['bcc'];
		if ( ! $to && ! $extra ) {
			$name = isset( $n['name'] ) ? (string) $n['name'] : '';
			/* translators: %s: name of the notification. */
			$why = sprintf( __( 'The notification "%s" was not sent: there is no valid recipient.', 'liberonda-forms' ), $name );
			Entries::note( $entry['id'], $why, 'event', 0 );
			Mailer::queue(
				array(
					'entry_id' => $entry['id'],
					'form_id'  => $entry['form_id'],
					'subject'  => $name,
					'status'   => 'failed',
					'error'    => $why,
				)
			);
			return;
		}
		$due = Mail_Design::due( $n, $entry );
		if ( null === $due ) {
			/* translators: %s: name of the notification. */
			Entries::note( $entry['id'], sprintf( __( 'The notification "%s" was not sent: the date it counts from is missing, or its moment has passed.', 'liberonda-forms' ), isset( $n['name'] ) ? (string) $n['name'] : '' ), 'event', 0 );
			return;
		}
		$headers = array();
		foreach ( array( 'Cc' => $cc, 'Bcc' => $bcc ) as $name => $list ) {
			foreach ( $list as $address ) {
				$headers[] = $name . ': ' . $address;
			}
		}
		$reply = ! empty( $n['reply_to'] ) && isset( $entry['data'][ $n['reply_to'] ] ) ? Mailer::address( $entry['data'][ $n['reply_to'] ] ) : '';
		if ( $reply ) {
			$headers[] = 'Reply-To: ' . $reply;
		}
		$from = Mailer::address( isset( $n['from_email'] ) ? $n['from_email'] : '' );
		$from = $from ? $from : ( empty( $n['from_name'] ) ? '' : Mail_Delivery::sender() );
		if ( $from ) {
			$name      = Mail_Delivery::name( empty( $n['from_name'] ) ? Settings::get( 'mail.from_name' ) : Merge_Tags::replace( $n['from_name'], array( 'doc' => $doc, 'entry' => $entry, 'lang' => $lang ), 'line' ) );
			$headers[] = 'From: ' . ( '' !== $name ? '"' . $name . '" ' : '' ) . '<' . $from . '>';
		}
		if ( isset( $n['priority'] ) && 'normal' !== $n['priority'] ) {
			$headers[] = 'X-Priority: ' . ( 'high' === $n['priority'] ? '1 (Highest)' : '5 (Lowest)' );
			$headers[] = 'Importance: ' . ucfirst( $n['priority'] );
		}
		// The person reads in the language of the page that was filled in.
		$read = isset( $n['language'] ) && 'visitor' === $n['language'] && ! empty( $entry['lang'] ) ? $entry['lang'] : $lang;
		$mail = Languages::in(
			$read ? $read : get_locale(),
			static function () use ( $n, $entry, $doc, $lang, $read ) {
				$local = $read === $lang ? $doc : Schema::localize( $doc, $read );
				$said  = isset( $n['id'] ) ? array_column( $local['notifications'], null, 'id' ) : array();
				return Mail_Design::compose( isset( $n['id'], $said[ $n['id'] ] ) ? $said[ $n['id'] ] : $n, $local, $entry, $read );
			}
		);
		$attach = isset( $n['attach'] ) ? (array) $n['attach'] : array();
		// A field can ask for its files to go with the e-mails for the owner, never with one for the sender.
		if ( empty( $attach['uploads'] ) && ! $typed && array_filter( array_column( $doc['fields'], 'attach' ) ) ) {
			$attach['uploads'] = 'fields';
		}
		$first = true;
		foreach ( array_merge( $to, $extra ) as $address ) {
			$sendable = ! isset( $over[ strtolower( $address ) ] );
			if ( isset( $done[ strtolower( $address ) ] ) ) {
				$first = $first && ! $sendable;
				continue;
			}
			Mailer::queue(
				( $sendable ? array() : array(
					'status' => 'failed',
					'error'  => __( 'Not sent: too many messages to this address in one hour. You can send it again from here.', 'liberonda-forms' ),
				) ) + array(
					'entry_id'  => $entry['id'],
					'form_id'   => $entry['form_id'],
					'kind'      => 'notification',
					'recipient' => $address,
					'source'    => isset( $n['id'] ) ? $n['id'] : '',
					'subject'   => $mail['subject'],
					'body_html' => $mail['html'],
					'body_text' => $mail['text'],
					// Cc and Bcc go once, not with every recipient.
					'headers'   => $first && $sendable ? $headers : array_values( preg_grep( '/^B?cc:/i', $headers, PREG_GREP_INVERT ) ),
					'next_at'   => $due ? gmdate( 'Y-m-d H:i:s', max( time(), $due ) ) : '',
					'attach'    => $attach,
				)
			);
			$first = $first && ! $sendable;
		}
	}
}
