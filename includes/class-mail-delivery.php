<?php
/**
 * Handing one message of the queue to wp_mail().
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Other plugins send from our hooks, replace wp_mail() and fail after the mail has left:
 * only our own message is touched, everything changed is put back, and what may have
 * arrived is told apart from what certainly did not.
 */
class Mail_Delivery {

	/** Starts of last_error that Site Health and a later run read, in every language. */
	const UNSURE = '[may have been delivered] ';
	const PARTLY = '[partly delivered] ';

	/** Header that says which of the mails being sent is this one. */
	const HEADER = 'X-Liberonda-Forms-Mail';

	/**
	 * @param array    $row     Row of the queue.
	 * @param int      $timeout Seconds, where a visitor waits; 0 where nobody does.
	 * @param callable $handing Called just before the message can no longer be taken back.
	 * @return array error ('' when the site accepted it), unsure, refused (addresses).
	 */
	public static function send( array $row, $timeout, callable $handing ) {
		$out       = array(
			'error'   => '',
			'unsure'  => false,
			'refused' => array(),
			'missing' => array(),
		);
		$recipient = Mailer::address( $row['recipient'] );
		if ( ! $recipient ) {
			$out['error'] = 'invalid address';
			return $out;
		}
		$token   = wp_generate_password( 20, false );
		$subject = Entries::readable( $row['subject'] );
		$mine    = null;
		$smtp    = null;
		$restore = null;
		$release = null;
		$sent    = false;
		$error   = '';
		$heard   = false;
		$threw   = false;

		$alt = static function ( $mailer ) use ( $row, $timeout, $token, $recipient, $subject, $handing, &$mine, &$smtp, &$restore, &$release, &$heard, &$sent, &$error ) {
			// Not what somebody sends once ours is over.
			$heard = $heard || ( ! $sent && '' === $error );
			if ( $mine || ! self::is_ours( $mailer, $token, $recipient, $subject ) ) {
				return;
			}
			$mine    = $mailer;
			$release = Mail_Server::apply( $mailer );
			// A mail server that is slow or silent must not hold a request, or a claim, for minutes.
			list( $smtp, $restore ) = Smtp::install( $mailer, $timeout ? $timeout : Mailer::CRON_LIMIT, $timeout ? Mailer::REPLY_WAIT : Mailer::CRON_REPLY, $handing );
			// Without SMTP the message leaves as soon as this hook is over.
			if ( isset( $mailer->Mailer ) && 'smtp' !== $mailer->Mailer ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$handing();
			}
			$mailer->AltBody = Entries::readable( $row['body_text'] ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		};
		// Read what happened and put everything back, before anybody else sends through the same mailer.
		$finish = static function () use ( &$smtp, &$restore, &$release, &$sent, &$out ) {
			if ( $smtp ) {
				$out['unsure']  = $smtp->unsure();
				$out['refused'] = $smtp->taken() ? $smtp->refused() : array();
				$sent           = $sent || $smtp->taken();
				$smtp           = null;
			}
			if ( $restore ) {
				$undo    = $restore;
				$restore = null;
				$undo();
			}
			if ( $release ) {
				$undo    = $release;
				$release = null;
				$undo();
			}
		};
		// A replaced wp_mail() may tell nothing about headers; WordPress tells ours back.
		$ours      = static function ( $data ) use ( $token ) {
			return ! isset( $data['headers'] ) || ( isset( $data['headers'][ self::HEADER ] ) && $data['headers'][ self::HEADER ] === $token );
		};
		$failed    = static function ( $wp_error ) use ( $ours, $finish, &$error ) {
			if ( '' === $error && $ours( (array) $wp_error->get_error_data() ) ) {
				$error = $wp_error->get_error_message();
				$finish();
			}
		};
		$succeeded = static function ( $data ) use ( $ours, $finish, &$sent ) {
			if ( $ours( (array) $data ) ) {
				$sent = true;
				$finish();
			}
		};

		$headers   = json_decode( (string) $row['headers'], true );
		$headers   = is_array( $headers ) ? $headers : array();
		$from      = Mailer::address( Settings::get( 'mail.from_email' ) );
		$name      = self::name( Settings::get( 'mail.from_name' ) );
		$own       = preg_grep( '/^From:/i', $headers );
		if ( $own ) {
			// This e-mail has a sender of its own.
			$from = '';
			$name = preg_match( '/^From: "([^"]*)"/', reset( $own ), $m ) ? $m[1] : '';
		}
		$html      = '' !== (string) $row['body_html'];
		$headers[] = 'Content-Type: ' . ( $html ? 'text/html' : 'text/plain' ) . '; charset=UTF-8';
		$headers[] = self::HEADER . ': ' . $token;
		if ( $from ) {
			$headers[] = 'From: ' . ( $name ? '"' . $name . '" ' : '' ) . '<' . $from . '>';
		}
		$set_name = static function ( $current ) use ( $name ) {
			return $name ? $name : $current;
		};

		add_action( 'wp_mail_failed', $failed, PHP_INT_MIN );
		add_action( 'wp_mail_succeeded', $succeeded, PHP_INT_MIN );
		add_action( 'phpmailer_init', $alt, PHP_INT_MAX );
		add_filter( 'wp_mail_from_name', $set_name );
		$ok    = false;
		$asked = false;
		$files = array( 'made' => array() );
		try {
			$files          = Mail_Attachments::open( $row );
			$out['missing'] = $files['missing'];
			$asked          = true;

			$ok = wp_mail( $recipient, $subject, $html ? $row['body_html'] : Entries::readable( $row['body_text'] ), $headers, $files['files'] );
		} catch ( \Throwable $e ) {
			// An error that wp_mail_failed already gave is an answer; a throw alone is none.
			$threw = '' === $error;
			$error = $threw ? $e->getMessage() : $error;
		} finally {
			remove_action( 'wp_mail_failed', $failed, PHP_INT_MIN );
			remove_action( 'wp_mail_succeeded', $succeeded, PHP_INT_MIN );
			remove_action( 'phpmailer_init', $alt, PHP_INT_MAX );
			remove_filter( 'wp_mail_from_name', $set_name );
			Mail_Attachments::close( $files );
			try {
				$finish();
			} catch ( \Throwable $e ) {
				Submission::log( $e );
			}
		}
		if ( $heard && ! $mine ) {
			// Another plugin sent from phpmailer_init: the mailer then holds its message, and ours never leaves.
			$out['unsure']  = false;
			$out['refused'] = array();
			$out['error']   = 'Another message took the place of this one while it was being sent.';
		} elseif ( $ok || $sent ) {
			$out['unsure'] = false;
		} else {
			// No answer, or a throw before anything could tell whether it left. Before wp_mail() was
			// called nothing has left: that is tried again.
			$out['unsure'] = $out['unsure'] || null === $ok || ( $threw && $asked && ! $heard );
			$out['error']  = $error ? $error : ( null === $ok ? 'wp_mail() gave no answer' : 'wp_mail() returned false' );
		}
		return $out;
	}

	/** A name that can stand before an address in a header. */
	public static function name( $text ) {
		return trim( str_replace( array( '<', '>', '"', ',', '\\' ), '', Mailer::line( $text ) ) );
	}

	/** The address of the site's e-mails: the one of the settings, or that of WordPress. */
	public static function sender() {
		$from = Mailer::address( Settings::get( 'mail.from_email' ) );
		if ( $from ) {
			return $from;
		}
		$host = strtolower( (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) );
		return Mailer::address( apply_filters( 'wp_mail_from', 'wordpress@' . preg_replace( '/^www\./', '', $host ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- the filter of WordPress.
	}

	/** Our header, or our addressee and subject where a mailer of another plugin took no headers. */
	private static function is_ours( $mailer, $token, $recipient, $subject ) {
		if ( method_exists( $mailer, 'getCustomHeaders' ) ) {
			foreach ( (array) $mailer->getCustomHeaders() as $header ) {
				if ( isset( $header[0], $header[1] ) && self::HEADER === $header[0] ) {
					return $token === $header[1];
				}
			}
		}
		if ( ! method_exists( $mailer, 'getToAddresses' ) || ! isset( $mailer->Subject ) || $mailer->Subject !== $subject ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			return false;
		}
		foreach ( (array) $mailer->getToAddresses() as $to ) {
			if ( 0 === strcasecmp( (string) $to[0], $recipient ) ) {
				return true;
			}
		}
		return false;
	}
}
