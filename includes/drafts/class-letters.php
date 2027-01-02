<?php
/**
 * The two e-mails with the link that opens a draft.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Drafts;

use Liberonda\Forms\Install;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Mail_Blocks;
use Liberonda\Forms\Mail_Design;
use Liberonda\Forms\Mailer;
use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * "draft" when the person asks for the link, "reminder" some hours later, once. Whoever reads one
 * can open the answers, so the message leaves the table as soon as it is sent or given up.
 *
 * @internal
 */
class Letters {

	const KINDS = array( 'draft', 'reminder' );

	/** Add hooks. */
	public static function init() {
		add_action( 'liberonda_forms_mail_sent', array( self::class, 'sent' ), 10, 2 );
		add_action( 'liberonda_forms_mail_failed', array( self::class, 'failed' ), 10, 4 );
	}

	/** Forgets a message that left. */
	public static function sent( $id, $summary ) {
		global $wpdb;
		if ( isset( $summary['kind'] ) && in_array( $summary['kind'], self::KINDS, true ) ) {
			$wpdb->delete( Install::table( 'mail' ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB
		}
	}

	/** Forgets a message that will not be tried again. */
	public static function failed( $id, $summary, $error, $final ) {
		unset( $error );
		if ( $final ) {
			self::sent( $id, $summary );
		}
	}

	/**
	 * Queues one.
	 *
	 * @param array  $row   Draft.
	 * @param array  $doc   Document, not localised.
	 * @param string $token Token of its link.
	 * @param string $kind  One of self::KINDS.
	 * @param string $to    Address.
	 */
	public static function send( array $row, array $doc, $token, $kind, $to ) {
		$lang = Languages::pick( $doc, $row['lang'] );
		$mail = Languages::in(
			$lang,
			static function () use ( $row, $doc, $token, $kind, $lang ) {
				$local = Schema::localize( $doc, $lang );
				return Mail_Design::compose( self::mail( $local, Saving::link( $row, $token ), Saving::until( $row ), $kind ), $local, self::nobody( $row, $lang ), $lang );
			}
		);
		Mailer::queue(
			array(
				'entry_id'  => 0,
				'form_id'   => $row['form_id'],
				'kind'      => $kind,
				'recipient' => $to,
				'subject'   => $mail['subject'],
				'body_html' => $mail['html'],
				'body_text' => $mail['text'],
			)
		);
	}

	/**
	 * An entry without answers: a stranger could have typed the address, so nothing that was
	 * written in the form may travel in the message.
	 */
	private static function nobody( array $row, $lang ): array {
		return array(
			'id'         => 0,
			'form_id'    => $row['form_id'],
			'version'    => $row['version'],
			'status'     => 'new',
			'lang'       => $lang,
			'user_id'    => 0,
			'source_url' => $row['source_url'],
			'created_at' => $row['created_at'],
			'data'       => array(),
			'meta'       => array(),
		);
	}

	/** The message, as a notification of the form with its look. */
	private static function mail( array $local, $url, $until, $kind ): array {
		$set  = Options::of( $local );
		$name = 'draft' === $kind ? 'later' : 'remind';
		/* translators: %s: date. */
		$foot = sprintf( __( 'The link works until %s. Whoever has it can read your answers, so do not pass it on.', 'liberonda-forms' ), $until );
		if ( 'reminder' === $kind ) {
			$foot .= ' ' . __( 'This is the only reminder. To have your answers deleted, open the link and choose "Start again".', 'liberonda-forms' );
		} else {
			$foot .= ' ' . __( 'If you did not ask for this message, you can ignore it.', 'liberonda-forms' );
		}
		return array(
			'subject'   => Options::say( $set, $name . '_subject' ),
			'preheader' => '',
			'format'    => 'blocks',
			'look'      => array(),
			'message'   => '',
			'blocks'    => Mail_Blocks::clean(
				array(
					array(
						'type' => 'text',
						'html' => Options::say( $set, $name . '_message' ),
					),
					array(
						'type'  => 'button',
						'label' => __( 'Continue', 'liberonda-forms' ),
						'url'   => $url,
					),
					array(
						'type' => 'text',
						'html' => '<p>' . esc_html( $foot ) . '</p>',
					),
				)
			),
		);
	}
}
