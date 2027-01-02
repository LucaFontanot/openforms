<?php
/**
 * Base of the services that tell people from programs.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Captcha;

use Liberonda\Forms\Services\Connection;
use Liberonda\Forms\Services\Http;

defined( 'ABSPATH' ) || exit;

/**
 * The browser gets a token from the service, the server asks the service whether it is good.
 *
 * @internal
 */
abstract class Provider extends Connection {

	const KIND = 'captcha';

	/** Seconds the visitor waits at most for the answer of the service. */
	const PATIENCE = 5;

	/** Longest token that is sent on. */
	const LONGEST = 16384;

	/** Answers that no visitor can bring about: our keys, or how the account is set up. */
	const OURS = array( 'missing-input-secret', 'invalid-input-secret', 'missing-remoteip', 'invalid-remoteip' );

	/**
	 * Answers with two causes: a token made up or made with other keys, or keys of the owner that do
	 * not belong together. Asking again could go on for ever, letting pass would open the door.
	 */
	const UNCLEAR = array( 'bad-request', 'sitekey-secret-mismatch', 'not-using-dummy-passcode', 'invalid-keys' );

	/** Name of the script in assets/public/captcha.js: recaptcha, hcaptcha, turnstile, friendly. */
	const DRIVER = '';

	/** Whether the visitor sees nothing before sending. */
	const HIDDEN = false;

	/** Whether the service answers with a score instead of yes or no. */
	const SCORED = false;

	/** Secret keys that the service publishes for tests: their answers name another site. */
	const TEST_SECRETS = array();

	/** What a form can choose of the look: names of the settings. */
	const LOOKS = array( 'theme', 'size', 'language' );

	/** Address the token is checked at. */
	abstract protected function verify_url(): string;

	/** What the script needs besides the look. */
	public function front( array $look ): array {
		return array(
			'driver' => static::DRIVER,
			'key'    => trim( (string) $this->key( 'site_key' ) ),
			'hidden' => $this->hidden_box( $look ),
		);
	}

	/** Whether the box is invisible with this look. */
	public function hidden_box( array $look ) {
		return static::HIDDEN;
	}

	public function keys(): array {
		return array(
			self::setting( 'site_key', __( 'Site key', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'Secret key', 'liberonda-forms' ), 'secret_key' ),
		);
	}

	/** Ask the service about a token: its answer, or an error when there is none. */
	protected function ask( $token ) {
		return Http::send(
			'POST',
			$this->verify_url(),
			array(
				'form'    => array(
					'secret'   => trim( (string) $this->key( 'secret_key' ) ),
					'response' => $token,
				),
				'timeout' => self::PATIENCE,
			)
		);
	}

	/**
	 * Whether a token is good.
	 *
	 * @param string $token  From the browser.
	 * @param string $action Name of the action, for services that sign it.
	 * @return array { state: pass|fail|again|down, score: 0 to 1 or null, why }. "again" asks the
	 *               visitor to solve it once more, "down" means nobody knows.
	 */
	public function verify( $token, $action ) {
		$answer = $this->ask( $token );
		if ( is_wp_error( $answer ) ) {
			$data = (array) $answer->get_error_data();
			// Some answer 400 together with the reasons.
			if ( empty( $data['answer']['error-codes'] ) ) {
				return self::unasked( $answer );
			}
			$answer = array( 'data' => (array) $data['answer'] );
		}
		return $this->read( $answer['data'], $action );
	}

	/** The answer as all services but one write it. */
	protected function read( array $data, $action ) {
		$codes = isset( $data['error-codes'] ) ? array_map( 'strval', (array) $data['error-codes'] ) : array();
		if ( empty( $data['success'] ) ) {
			if ( array_intersect( $codes, self::OURS ) ) {
				return self::verdict( 'down', implode( ', ', $codes ), null, true );
			}
			if ( array_intersect( $codes, self::UNCLEAR ) ) {
				return self::unclear( implode( ', ', $codes ) );
			}
			if ( in_array( 'internal-error', $codes, true ) ) {
				return self::verdict( 'down', implode( ', ', $codes ) );
			}
			return self::verdict( 'again', implode( ', ', $codes ) );
		}
		if ( ! $this->is_ours( isset( $data['hostname'] ) ? $data['hostname'] : null ) ) {
			/* translators: %s: name of a website. */
			return self::verdict( 'fail', sprintf( __( 'The check was solved on another website (%s).', 'liberonda-forms' ), \Liberonda\Forms\Entries::cut( sanitize_text_field( (string) $data['hostname'] ), 100 ) ) );
		}
		if ( ! empty( $data['action'] ) && $action !== $data['action'] ) {
			return self::verdict( 'fail', __( 'The check was solved for another form.', 'liberonda-forms' ) );
		}
		return $this->scored( isset( $data['score'] ) ? (float) $data['score'] : null );
	}

	/** An error without reasons. What is refused as a request may be the doing of the token. */
	protected static function unasked( \WP_Error $error, $keys = false ) {
		$data = (array) $error->get_error_data();
		return isset( $data['http'] ) && in_array( $data['http'], array( 400, 413, 414, 422 ), true )
			? self::unclear( $error->get_error_message() )
			: self::verdict( 'down', $error->get_error_message(), null, $keys );
	}

	/** Waits for a person, who also sees when it is the keys. */
	protected static function unclear( $said ) {
		/* translators: %s: words or code of the service. */
		return self::verdict( 'fail', sprintf( __( 'The check was not valid (%s). If real entries say this too, look at the keys: the site key and the secret key have to belong together.', 'liberonda-forms' ), $said ) );
	}

	/** Whether a token can be one at all: letters, digits and the signs of encoded data. */
	public static function is_token( $token ) {
		return strlen( $token ) <= static::LONGEST && preg_match( '~^[A-Za-z0-9._\~+/=:|,-]+$~D', $token );
	}

	/** Pass, with the score when there is one. */
	protected function scored( $score ) {
		return static::SCORED && null === $score
			? self::verdict( 'down', __( 'The service gave no score: the keys are of another kind of reCAPTCHA.', 'liberonda-forms' ), null, true )
			: self::verdict( 'pass', '', $score );
	}

	/** @param bool $keys Whether the keys are to blame. */
	protected static function verdict( $state, $why = '', $score = null, $keys = false ) {
		return compact( 'state', 'why', 'score', 'keys' );
	}

	/** Whether a token was made on this site. */
	protected function is_ours( $host ) {
		if ( ! is_string( $host ) || '' === $host || in_array( trim( (string) $this->key( 'secret_key' ) ), static::TEST_SECRETS, true ) ) {
			return true;
		}
		$plain = static function ( $name ) {
			return preg_replace( '/^www\./', '', strtolower( (string) $name ) );
		};
		/**
		 * Names under which this site can be reached, when there are several.
		 *
		 * @param string[] $hosts Hosts.
		 */
		$hosts = (array) \Liberonda\Forms\Submission::filtered( 'liberonda_forms_captcha_hosts', array( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( site_url(), PHP_URL_HOST ) ) );
		return in_array( $plain( $host ), array_map( $plain, $hosts ), true );
	}

	/** An invented token: the service says that it is wrong, or that the secret key is. */
	public function test() {
		$result = $this->verify( 'liberonda_forms_test', 'liberonda_forms' );
		if ( in_array( $result['state'], array( 'down', 'fail' ), true ) ) {
			return self::no( '' !== $result['why'] ? $result['why'] : __( 'The service did not answer.', 'liberonda-forms' ) );
		}
		return __( 'The secret key works. Open the preview of a form to see whether the site key does too.', 'liberonda-forms' );
	}
}
