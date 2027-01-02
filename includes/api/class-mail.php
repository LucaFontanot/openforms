<?php
/**
 * The mail queue, for other plugins.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Api;

use Liberonda\Forms\Languages;
use Liberonda\Forms\Mailer;

defined( 'ABSPATH' ) || exit;

/**
 * Public, semantically versioned. PHP code is trusted: no method looks at the current user.
 * Never pass an address that a visitor or an assistant chose without a limit of your own.
 */
class Mail {

	/**
	 * Writes e-mails into the queue, sent after the request with retries and a log. Does not
	 * check the current user.
	 *
	 * @param array $args to (address or list), subject, message (simple HTML or plain text),
	 *                    entry_id, form_id (to file it with them).
	 * @return int[]|\WP_Error One id for each address, 0 for one that could not be written yet
	 *                         and will be tried again; liberonda_forms_address or liberonda_forms_invalid.
	 */
	public static function queue( array $args ) {
		$recipients = (array) ( isset( $args['to'] ) ? $args['to'] : array() );
		if ( ! Args::single( $args, array( 'subject', 'message', 'entry_id', 'form_id' ) ) || array_filter( $recipients, 'is_array' ) || array_filter( $recipients, 'is_object' ) ) {
			return Args::bad();
		}
		$to      = array_values( array_filter( (array) ( isset( $args['to'] ) ? $args['to'] : array() ) ) );
		$valid   = array_filter( array_map( array( Mailer::class, 'address' ), $to ) );
		$subject = isset( $args['subject'] ) ? trim( (string) $args['subject'] ) : '';
		$message = isset( $args['message'] ) ? trim( (string) $args['message'] ) : '';
		if ( ! $to || count( $valid ) !== count( $to ) ) {
			return new \WP_Error( 'liberonda_forms_address', __( 'That is not an e-mail address.', 'liberonda-forms' ), array( 'status' => 400 ) );
		}
		if ( '' === $subject || '' === $message ) {
			return new \WP_Error( 'liberonda_forms_invalid', __( 'An e-mail needs a subject and a message.', 'liberonda-forms' ), array( 'status' => 400 ) );
		}
		$locale = get_locale();
		$html   = Languages::in(
			$locale,
			static function () use ( $subject, $message, $locale ) {
				return Mailer::page( $subject, wp_kses_post( wpautop( $message ) ), $locale );
			}
		);
		$ids    = array();
		foreach ( $valid as $address ) {
			$ids[] = Mailer::queue(
				array(
					'kind'      => 'custom',
					'recipient' => $address,
					'subject'   => $subject,
					'body_html' => $html,
					'body_text' => trim( wp_strip_all_tags( $message ) ),
					'entry_id'  => isset( $args['entry_id'] ) ? (int) $args['entry_id'] : 0,
					'form_id'   => isset( $args['form_id'] ) ? (int) $args['form_id'] : 0,
				)
			);
		}
		return $ids;
	}

	/**
	 * The log of the queue, newest first, without the bodies. Does not check the current user.
	 *
	 * @param array $args entry, status (queued, held, sending, sent, failed), page, per_page.
	 * @return array|\WP_Error items, total; liberonda_forms_invalid.
	 */
	public static function log( array $args = array() ) {
		if ( ! Args::single( $args, array( 'entry', 'status', 'page', 'per_page' ) ) ) {
			return Args::bad();
		}
		return Mailer::log( $args );
	}

	/**
	 * Sends a message of the log again. Does not check the current user.
	 *
	 * @param int $id Message.
	 * @return true|\WP_Error liberonda_forms_not_found.
	 */
	public static function resend( $id ) {
		return Mailer::resend( Args::id( $id ) ) ? true : new \WP_Error( 'liberonda_forms_not_found', __( 'There is no message to send again with this number.', 'liberonda-forms' ), array( 'status' => 404 ) );
	}
}
