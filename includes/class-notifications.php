<?php
/**
 * Who is told about an accepted entry.
 *
 * @package OpenForms
 */

namespace OpenForms;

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

	/** Queue the notifications of a form for an accepted entry. */
	public static function send( array $entry, array $doc, $ip = '' ) {
		// The owner reads in the main language of the form.
		$lang = isset( $doc['language'] ) ? $doc['language'] : '';
		Languages::in(
			$lang ? $lang : get_locale(),
			function () use ( $entry, $doc, $lang, $ip ) {
				foreach ( (array) ( isset( $doc['notifications'] ) ? $doc['notifications'] : array() ) as $n ) {
					try {
						if ( ! empty( $n['enabled'] ) && self::matches( isset( $n['when'] ) ? $n['when'] : null, $doc, $entry ) ) {
							self::one( $n, $entry, $doc, $lang, $ip );
						}
					} catch ( \Throwable $e ) {
						// One broken notification must not silence the others.
						Entries::note( $entry['id'], 'notification failed: ' . $e->getMessage(), 'event', 0 );
					}
				}
			}
		);
	}

	private static function one( array $n, array $entry, array $doc, $lang, $ip ) {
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
			$why = sprintf( __( 'The notification "%s" was not sent: there is no valid recipient.', 'openforms' ), $name );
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
		$ctx     = array(
			'doc'   => $doc,
			'entry' => $entry,
			'lang'  => $lang,
		);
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
		$subject = Merge_Tags::replace( isset( $n['subject'] ) ? $n['subject'] : '', $ctx, 'line' );
		$subject = Entries::cut( $subject, 200 );
		$message = isset( $n['message'] ) && '' !== $n['message'] ? $n['message'] : '{all_fields}';
		$content = Merge_Tags::html( $message, $ctx );
		$text    = Merge_Tags::text( $message, $ctx );
		$broken  = Extras::unchecked( $entry );
		if ( $broken ) {
			$content .= '<p><strong>' . esc_html( Extras::warning( $broken ) ) . '</strong></p>';
			$text    .= "\n\n" . Extras::warning( $broken );
		}
		$html = Mailer::page( $subject, $content, $lang );
		$first = true;
		foreach ( array_merge( $to, $extra ) as $address ) {
			$sendable = ! isset( $over[ strtolower( $address ) ] );
			Mailer::queue(
				( $sendable ? array() : array(
					'status' => 'failed',
					'error'  => __( 'Not sent: too many messages to this address in one hour. You can send it again from here.', 'openforms' ),
				) ) + array(
					'entry_id'  => $entry['id'],
					'form_id'   => $entry['form_id'],
					'kind'      => 'notification',
					'recipient' => $address,
					'subject'   => $subject,
					'body_html' => $html,
					'body_text' => $text,
					// Cc and Bcc go once, not with every recipient.
					'headers'   => $first && $sendable ? $headers : array_values( preg_grep( '/^Reply-To:/', $headers ) ),
				)
			);
			$first = $first && ! $sendable;
		}
	}
}
