<?php
/**
 * E-mails of the tab "After sending" to the person who filled in the form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Mail_Design;
use Liberonda\Forms\Mailer;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * They go to an address a stranger typed, so they are limited for each address and each network.
 * What is over the limit stays in the list of e-mails, to be sent by hand.
 *
 * @internal
 */
class Letter {

	const PER_ADDRESS = 5;

	/**
	 * Writes one to the sender, in the language of the entry.
	 *
	 * @param array    $entry Entry.
	 * @param array    $doc   Document, not localised.
	 * @param string   $to    Address.
	 * @param string   $kind  Kind in the list of e-mails.
	 * @param callable $words Gets the localised document, returns { subject, html }.
	 *                        Both may hold tags.
	 * @param bool     $asked The owner asked for it now: no limits.
	 * @return bool Whether it is on its way.
	 */
	public static function send( array $entry, array $doc, $to, $kind, callable $words, $asked = false ) {
		if ( '' === $to ) {
			/* translators: %s: kind of e-mail, for example "download". */
			Entries::note( $entry['id'], sprintf( __( 'No e-mail "%s" was sent: the answers hold no valid address.', 'liberonda-forms' ), $kind ), 'event', 0 );
			return false;
		}
		$ip   = $asked ? '' : Counter::client_ip();
		$over = ! $asked && ( ( '' !== $ip && ! wp_doing_cron() && ! current_user_can( 'liberonda_forms_read_entries' ) && ! Counter::attempt( 'an' . Counter::hash( Counter::network( $ip ) ), Counter::send_limit( $ip ) ) )
			|| ! Counter::attempt( 'aa' . Counter::hash( Counter::mailbox( $to ) ), self::PER_ADDRESS ) );
		$lang = $entry['lang'] ? $entry['lang'] : get_locale();
		$mail = Languages::in(
			$lang,
			static function () use ( $entry, $doc, $words, $lang ) {
				$local = Schema::localize( $doc, $lang );
				$text  = $words( $local );
				// In the look the e-mails of the form have.
				$made = Mail_Design::compose(
					array(
						'subject' => $text['subject'],
						'message' => $text['html'],
					),
					$local,
					$entry,
					$lang
				);
				return array(
					'subject'   => $made['subject'],
					'body_html' => $made['html'],
					'body_text' => $made['text'],
				);
			}
		);
		Mailer::queue(
			$mail + array(
				'entry_id'  => $entry['id'],
				'form_id'   => $entry['form_id'],
				'kind'      => $kind,
				'recipient' => $to,
			) + ( $over ? array(
				'status' => 'failed',
				'error'  => __( 'Not sent: too many messages to this address in one hour. You can send it again from here.', 'liberonda-forms' ),
			) : array() )
		);
		return ! $over;
	}
}
