<?php
/**
 * A password before the form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Restrictions;

use Liberonda\Forms\Forms;
use Liberonda\Forms\Settings;
use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * The page shows a box in place of the form. It is an ordinary form of its own, so it works without
 * JavaScript, and page caches do not keep the answer to a POST. The form that comes back carries a
 * signed value, which is asked for again when it is sent.
 *
 * @internal
 */
class Password {

	/** Hours a page with the form stays good. */
	const TTL = 12 * HOUR_IN_SECONDS;

	/** Wrong answers in a quarter of an hour: of one network for one form, and of all for one form. */
	const TRIES     = 10;
	const ALL_TRIES = 200;
	const WINDOW    = 15 * MINUTE_IN_SECONDS;

	/** Form => what happened to a password posted with this request: "ok", "wrong" or "wait". */
	private static $posted = array();

	/** Add hooks. */
	public static function init() {
		add_action( 'template_redirect', array( self::class, 'read' ), 1 );
	}

	/**
	 * What a form keeps of a password.
	 *
	 * @param string $password Password.
	 */
	public static function hash( $password ): string {
		return (string) password_hash( self::short( $password ), PASSWORD_BCRYPT );
	}

	/**
	 * Whether a text is one of our hashes: nothing else gets into a document.
	 *
	 * @param string $text Text.
	 */
	public static function is_hash( $text ): bool {
		return (bool) preg_match( '~^\$2y\$\d\d\$[./A-Za-z0-9]{53}$~D', $text );
	}

	/** Bcrypt reads 72 bytes and stops at a zero: a long password is made short first. */
	private static function short( $password ): string {
		return base64_encode( hash( 'sha384', trim( (string) $password ), true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- printable bytes for bcrypt.
	}

	/** A password sent by the box. */
	public static function read() {
		// phpcs:disable WordPress.Security.NonceVerification -- pages are cached, so there is no nonce; a right password changes nothing on the site.
		if ( ! isset( $_POST['liberonda_forms_word_form'], $_POST['liberonda_forms_word'] ) || ! is_scalar( $_POST['liberonda_forms_word_form'] ) || ! is_string( $_POST['liberonda_forms_word'] ) ) {
			return;
		}
		nocache_headers();
		$id   = absint( $_POST['liberonda_forms_word_form'] );
		$word = substr( wp_unslash( $_POST['liberonda_forms_word'] ), 0, 1000 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared with a hash, never stored or printed.
		// phpcs:enable
		$doc  = Forms::published( $id );
		$hash = $doc ? Group::of( $doc )['password']['hash'] : '';
		if ( '' !== $hash ) {
			self::$posted[ $id ] = self::check( $id, $hash, $word, Counter::client_ip() );
		}
	}

	/**
	 * Compares a password. Only wrong ones are counted, but each attempt is counted before it is
	 * compared, so that many at once find no gap.
	 *
	 * @param int    $id   Form.
	 * @param string $hash Hash of the form.
	 * @param string $word What was typed.
	 * @param string $ip   Address of the visitor.
	 * @return string "ok", "wrong" or "wait".
	 */
	public static function check( $id, $hash, $word, $ip ): string {
		$mine = 'pw' . Counter::hash( $id . '|' . Counter::network( $ip ) );
		$all  = 'pa' . Counter::hash( 'form' . $id );
		// Behind a proxy that the site does not declare, everybody has the same address.
		$most = Counter::is_private( $ip ) ? self::ALL_TRIES : self::TRIES;
		if ( Counter::count( $all, self::WINDOW ) >= self::ALL_TRIES || ! Counter::attempt( $mine, $most, self::WINDOW ) ) {
			return 'wait';
		}
		if ( password_verify( self::short( $word ), $hash ) ) {
			delete_transient( 'liberonda_forms_r_' . $mine );
			return 'ok';
		}
		Counter::add( $all, self::WINDOW );

		return 'wrong';
	}

	/** The signed value a form carries once the password was right. */
	public static function token( $id, $hash ): string {
		return Settings::sign( 'password', array( 'f' => (int) $id, 'h' => self::mark( $hash ) ), self::TTL );
	}

	/**
	 * Whether a value was given for this form and its present password.
	 *
	 * @param int    $id    Form.
	 * @param string $hash  Hash of the form.
	 * @param mixed  $token Value, untrusted.
	 */
	public static function good( $id, $hash, $token ): bool {
		$data = is_string( $token ) && strlen( $token ) < 1000 ? Settings::unsign( 'password', $token ) : null;
		return $data && isset( $data['f'], $data['h'] ) && (int) $data['f'] === (int) $id && hash_equals( self::mark( $hash ), (string) $data['h'] );
	}

	/** A new password makes the old pages useless. */
	private static function mark( $hash ): string {
		return substr( hash_hmac( 'sha256', $hash, Settings::secret() ), 0, 20 );
	}

	/**
	 * The signed value for the page that is being made, '' while the password is missing.
	 *
	 * @param int    $id   Form.
	 * @param string $hash Hash of the form.
	 */
	public static function given( $id, $hash ): string {
		if ( isset( self::$posted[ $id ] ) ) {
			return 'ok' === self::$posted[ $id ] ? self::token( $id, $hash ) : '';
		}
		// The form itself came back with mistakes.
		$token = isset( $_POST['liberonda_forms_pass'] ) && is_string( $_POST['liberonda_forms_pass'] ) ? sanitize_text_field( wp_unslash( $_POST['liberonda_forms_pass'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- signed.
		return '' !== $token && self::good( $id, $hash, $token ) ? $token : '';
	}

	/**
	 * What to say above the box: "", "wrong" or "wait".
	 *
	 * @param int $id Form.
	 */
	public static function said( $id ): string {
		return isset( self::$posted[ $id ] ) && 'ok' !== self::$posted[ $id ] ? self::$posted[ $id ] : '';
	}
}
