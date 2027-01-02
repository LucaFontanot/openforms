<?php
/**
 * A mail server of the owner, instead of the one of the site.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Off until somebody fills it in. The password is kept encrypted, in an option of its own, and
 * never goes back to a browser.
 */
class Mail_Server {

	const OPTION = 'liberonda_forms_mail_server';

	/** Add hooks. */
	public static function init() {
		// Late, but before a plugin or a test site that insists on its own server.
		add_action( 'phpmailer_init', array( self::class, 'whole_site' ), 1000 );
	}

	/** Known services: where they answer and what to know. */
	public static function presets() {
		$row = static function ( $name, $host, $port, $encryption, $user, $note ) {
			return compact( 'name', 'host', 'port', 'encryption', 'user', 'note' );
		};
		return array(
			'gmail'     => $row( 'Gmail, Google Workspace', 'smtp.gmail.com', 587, 'tls', '', __( 'Use your full address and an app password, not the password of your account. App passwords need two-step verification.', 'liberonda-forms' ) ),
			'microsoft' => $row( 'Microsoft 365', 'smtp.office365.com', 587, 'tls', '', __( 'Microsoft switches off sending with a password unless your administrator allows it. In the Microsoft 365 admin centre, turn on "Authenticated SMTP" for this mailbox.', 'liberonda-forms' ) ),
			'brevo'     => $row( 'Brevo', 'smtp-relay.brevo.com', 587, 'tls', '', __( 'Take the login and the SMTP key from "SMTP and API" in Brevo.', 'liberonda-forms' ) ),
			'mailgun'   => $row( 'Mailgun', 'smtp.mailgun.org', 587, 'tls', '', __( 'Use the SMTP credentials of your domain. For a domain in the EU region the server is smtp.eu.mailgun.org.', 'liberonda-forms' ) ),
			'sendgrid'  => $row( 'SendGrid', 'smtp.sendgrid.net', 587, 'tls', 'apikey', __( 'The user is the word "apikey"; the password is an API key that may send mail.', 'liberonda-forms' ) ),
			'ses'       => $row( 'Amazon SES', 'email-smtp.eu-west-1.amazonaws.com', 587, 'tls', '', __( 'Put your region in the name of the server. Use SMTP credentials made in SES, not the keys of your AWS account.', 'liberonda-forms' ) ), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- the name of a mail server.
			'aruba'     => $row( 'Aruba', 'smtps.aruba.it', 465, 'ssl', '', __( 'The user is the full address of the mailbox.', 'liberonda-forms' ) ),
			'register'  => $row( 'Register.it', 'authsmtp.securemail.pro', 465, 'ssl', '', __( 'The user is the full address of the mailbox. If it does not connect, compare the server with the one in your control panel.', 'liberonda-forms' ) ),
			'ovh'       => $row( 'OVHcloud', 'ssl0.ovh.net', 465, 'ssl', '', __( 'For MX Plan mailboxes. The user is the full address. Exchange and Pro mailboxes have another server, shown in your control panel.', 'liberonda-forms' ) ),
		);
	}

	private static function defaults() {
		return array(
			'enabled'    => false,
			'scope'      => 'liberonda_forms',
			'preset'     => '',
			'host'       => '',
			'port'       => 587,
			'encryption' => 'tls',
			'user'       => '',
			'password'   => '',
		);
	}

	private static function read() {
		return array_merge( self::defaults(), array_intersect_key( (array) get_option( self::OPTION, array() ), self::defaults() ) );
	}

	/** The settings for the panel: whether there is a password, not which. */
	public static function shown() {
		$out                 = self::read();
		$out['has_password'] = '' !== $out['password'];
		// Another key of the site cannot open what the old one locked.
		$out['broken']       = '' !== $out['password'] && null === self::open( $out['password'] );
		unset( $out['password'] );
		return $out;
	}

	/**
	 * Change the settings.
	 *
	 * @param array $new Keys to change; "password" only when it is a new one, '' to forget it.
	 * @return true|\WP_Error
	 */
	public static function save( array $new ) {
		$old  = self::read();
		$text = static function ( $key ) use ( $new, $old ) {
			return isset( $new[ $key ] ) && is_scalar( $new[ $key ] ) ? Cleaner::line( $new[ $key ] ) : $old[ $key ];
		};
		$out  = array(
			'enabled'    => isset( $new['enabled'] ) ? rest_sanitize_boolean( $new['enabled'] ) : $old['enabled'],
			'scope'      => Cleaner::choice( $text( 'scope' ), array( 'liberonda_forms', 'site' ) ),
			'preset'     => isset( self::presets()[ $text( 'preset' ) ] ) ? $text( 'preset' ) : '',
			'host'       => strtolower( $text( 'host' ) ),
			'port'       => Cleaner::whole( $text( 'port' ) ),
			'encryption' => Cleaner::choice( $text( 'encryption' ), array( 'tls', 'ssl', 'none' ) ),
			'user'       => $text( 'user' ),
			'password'   => $old['password'],
		);
		if ( '' !== $out['host'] && ! preg_match( '/^[a-z0-9](?:[a-z0-9.-]{0,250}[a-z0-9])?$/D', $out['host'] ) ) {
			return Rest::error( 'liberonda_forms_host', __( 'Write only the name of the server, such as smtp.example.com.', 'liberonda-forms' ), 422 );
		}
		if ( ! $out['port'] || $out['port'] > 65535 ) {
			return Rest::error( 'liberonda_forms_port', __( 'The port is a number, most often 587 or 465.', 'liberonda-forms' ), 422 );
		}
		if ( $out['enabled'] && '' === $out['host'] ) {
			return Rest::error( 'liberonda_forms_host', __( 'Write the name of the server before you switch it on.', 'liberonda-forms' ), 422 );
		}
		if ( isset( $new['password'] ) && is_string( $new['password'] ) ) {
			$out['password'] = '' === $new['password'] ? '' : self::lock( $new['password'] );
		} elseif ( $out['host'] !== $old['host'] ) {
			// A password is for the server it was written for: it is not shown to another one.
			$out['password'] = '';
		}
		update_option( self::OPTION, $out, false );
		return true;
	}

	private static function key() {
		return hash( 'sha256', Settings::secret() . wp_salt( 'secure_auth' ), true );
	}

	private static function lock( $text ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $text, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	/** Null when it cannot be opened. */
	private static function open( $locked ) {
		$bytes = base64_decode( $locked, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( ! is_string( $bytes ) || strlen( $bytes ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		try {
			$text = sodium_crypto_secretbox_open( substr( $bytes, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );
		} catch ( \Throwable $e ) {
			$text = false;
		}
		return false === $text ? null : $text;
	}

	/** Every mail of WordPress, when the owner wants it. */
	public static function whole_site( $mailer ) {
		if ( 'site' === self::read()['scope'] ) {
			self::apply( $mailer );
		}
	}

	/**
	 * Point a mailer to the server.
	 *
	 * @param object $mailer PHPMailer.
	 * @return callable|null Puts back what was there; null when nothing was changed.
	 */
	public static function apply( $mailer ) {
		$set = self::read();
		if ( ! $set['enabled'] || '' === $set['host'] || ! method_exists( $mailer, 'isSMTP' ) ) {
			return null;
		}
		$password = '' === $set['password'] ? '' : (string) self::open( $set['password'] );
		$new      = array(
			'Mailer'      => 'smtp',
			'Host'        => $set['host'],
			'Port'        => (int) $set['port'],
			'SMTPSecure'  => 'none' === $set['encryption'] ? '' : $set['encryption'],
			'SMTPAutoTLS' => true,
			'SMTPAuth'    => '' !== $set['user'],
			'AuthType'    => '',
			'Username'    => $set['user'],
			'Password'    => $password,
		);
		$old      = array();
		foreach ( $new as $name => $value ) {
			$old[ $name ]  = isset( $mailer->$name ) ? $mailer->$name : '';
			$mailer->$name = $value;
		}
		return static function () use ( $mailer, $old ) {
			foreach ( $old as $name => $value ) {
				$mailer->$name = $value;
			}
		};
	}

	/** Values that must not appear in a message or a log. */
	public static function secret() {
		$set = self::read();
		return '' === $set['password'] ? '' : (string) self::open( $set['password'] );
	}
}
