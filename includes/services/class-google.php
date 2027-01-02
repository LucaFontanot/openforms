<?php
/**
 * Google services with a service account.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

defined( 'ABSPATH' ) || exit;

/**
 * A robot user with a key file: no consent screen, no app to have verified. The sheet, the
 * folder or the calendar is shared with its address like with a colleague.
 *
 * @internal
 */
abstract class Google extends Service {

	const TOKEN = 'https://oauth2.googleapis.com/token';

	/** What the robot may do. */
	abstract protected function scope(): string;

	public function keys(): array {
		return array(
			self::secret( __( 'Key file (JSON)', 'liberonda-forms' ), 'account', __( 'Paste the whole content of the file that Google gave you.', 'liberonda-forms' ) ) + array( 'large' => true ),
		);
	}

	/** Steps that are the same for all of them. */
	protected static function steps( $api, $share ) {
		return array(
			/* translators: %s: name of an API of Google. */
			sprintf( __( 'Open the Google Cloud console, choose or create a project and enable the %s.', 'liberonda-forms' ), $api ),
			__( 'Under IAM & Admin, open Service accounts and create one. It needs no role.', 'liberonda-forms' ),
			__( 'Open the new account, go to Keys, choose Add key, Create new key, JSON. A file is downloaded: paste its content here.', 'liberonda-forms' ),
			$share,
		);
	}

	/** The key file. */
	private function key_file() {
		$data = json_decode( (string) $this->key( 'account' ), true );
		return is_array( $data ) && ! empty( $data['client_email'] ) && ! empty( $data['private_key'] ) ? $data : null;
	}

	/** Address to share things with. */
	public function robot() {
		$account = $this->key_file();
		return $account ? (string) $account['client_email'] : '';
	}

	public function test() {
		$token = $this->token();
		return is_wp_error( $token ) ? $token : $this->robot();
	}

	/** A token that lasts an hour, kept encrypted. */
	private function token() {
		$account = $this->key_file();
		if ( ! $account ) {
			return self::no( __( 'This is not the content of a key file of Google.', 'liberonda-forms' ) );
		}
		$name  = 'liberonda_forms_google_' . md5( $account['client_email'] . $account['private_key'] . $this->scope() );
		$token = Vault::open( get_transient( $name ) );
		if ( '' !== $token ) {
			return $token;
		}
		$url   = static function ( $data ) {
			return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		};
		$now   = time();
		$claim = $url( '{"alg":"RS256","typ":"JWT"}' ) . '.' . $url(
			wp_json_encode(
				array(
					'iss'   => $account['client_email'],
					'scope' => $this->scope(),
					'aud'   => self::TOKEN,
					'iat'   => $now,
					'exp'   => $now + HOUR_IN_SECONDS,
				),
				JSON_UNESCAPED_SLASHES
			)
		);
		$signature = '';
		$key       = function_exists( 'openssl_pkey_get_private' ) ? openssl_pkey_get_private( $account['private_key'] ) : false;
		if ( ! $key || ! openssl_sign( $claim, $signature, $key, OPENSSL_ALGO_SHA256 ) ) {
			return self::no( __( 'The private key in the key file cannot be used. Paste the whole file again.', 'liberonda-forms' ) );
		}
		// Whoever has it can ask for a token during the next hour.
		$signed = $claim . '.' . $url( $signature );
		Vault::hide( $signed );
		$answer = Http::send(
			'POST',
			self::TOKEN,
			array(
				'form' => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $signed,
				),
			)
		);
		if ( is_wp_error( $answer ) ) {
			// Google says 400 for an account that was deleted.
			$data = (array) $answer->get_error_data();
			return isset( $data['http'] ) && 400 === $data['http'] ? new \WP_Error( 'liberonda_forms_service_auth', $answer->get_error_message(), $data ) : $answer;
		}
		$token = isset( $answer['data']['access_token'] ) ? (string) $answer['data']['access_token'] : '';
		if ( '' === $token ) {
			return self::incomplete();
		}
		set_transient( $name, Vault::seal( $token ), 50 * MINUTE_IN_SECONDS );
		return $token;
	}

	protected function call( $method, $path, array $args = array() ) {
		$token = $this->token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$args['headers'] = ( isset( $args['headers'] ) ? $args['headers'] : array() ) + array( 'Authorization' => 'Bearer ' . $token );
		return parent::call( $method, $path, $args );
	}

	/** "Not found" of Google usually means "not shared". */
	protected function shared( $answer ) {
		if ( is_wp_error( $answer ) ) {
			$data = (array) $answer->get_error_data();
			if ( isset( $data['http'] ) && in_array( $data['http'], array( 403, 404 ), true ) ) {
				/* translators: %s: email address. */
				return new \WP_Error( 'liberonda_forms_service_refused', $answer->get_error_message() . ' ' . sprintf( __( 'Check that it is shared with %s, with the right to edit.', 'liberonda-forms' ), $this->robot() ), array( 'retry' => false ) );
			}
		}
		return $answer;
	}

	/** The id inside an address copied from the browser. */
	protected static function id_of( $text ) {
		return preg_match( '~/(?:d|folders)/([A-Za-z0-9_-]{10,})~', $text, $m ) ? $m[1] : trim( $text );
	}
}
