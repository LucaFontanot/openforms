<?php
/**
 * Connecting by signing in, with an app that belongs to the owner of the site.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

use Liberonda\Forms\Settings;
use Liberonda\Forms\Spam\Counter;

defined( 'ABSPATH' ) || exit;

/**
 * Nobody stands between the site and the service: the owner registers an app there and enters
 * its id and secret here.
 *
 * @internal
 */
abstract class OAuth extends Service {

	/** { authorize, token, scope, extra: parameters of the first address, basic: how the app signs in }. */
	abstract protected function oauth(): array;

	/** @var \WP_Error|null Why the last token could not be renewed. */
	private $unrenewed;

	/** The address the service sends the owner back to: without a query, which some do not allow. */
	public static function callback() {
		return rest_url( 'liberonda-forms/v1/connected' );
	}

	/** The REST API does not know who came back; the panel does. Nothing is done here. */
	public static function pass_on( \WP_REST_Request $request ) {
		$query = array( 'action' => 'liberonda_forms_oauth' );
		foreach ( array( 'code', 'state', 'error', 'error_description', 'location', 'accounts-server' ) as $name ) {
			if ( is_string( $request->get_param( $name ) ) ) {
				$query[ $name ] = $request->get_param( $name );
			}
		}
		return new \WP_REST_Response( null, 302, array( 'Location' => admin_url( 'admin-post.php?' . Http::query( $query ) ) ) );
	}

	/** Id and secret of the app. */
	protected static function app_keys( $id = '', $secret = '' ) {
		return array(
			self::setting( 'client_id', $id ? $id : __( 'Client ID', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( $secret ? $secret : __( 'Client secret', 'liberonda-forms' ), 'client_secret' ),
		);
	}

	public function has_app() {
		return parent::configured();
	}

	public function configured(): bool {
		return parent::configured() && '' !== Vault::open( $this->state( 'refresh' ) ? $this->state( 'refresh' ) : $this->state( 'access' ) );
	}

	/** A sign-in that did not work has a reason to show, also before there is any connection. */
	public function health() {
		$health = parent::health();
		return 'off' === $health && $this->has_app() && $this->state( 'error' ) ? 'attention' : $health;
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Bearer ' . $this->access() );
	}

	/** Where the secret of the app and the tokens go, besides base(). */
	public function servers(): array {
		return array_values( array_intersect_key( $this->oauth(), array_flip( array( 'authorize', 'token' ) ) ) );
	}

	/** Address where the owner signs in. */
	public function start() {
		$oauth = $this->oauth();
		$query = array(
			'client_id'     => $this->key( 'client_id' ),
			'redirect_uri'  => self::callback(),
			'response_type' => 'code',
			'scope'         => isset( $oauth['scope'] ) ? $oauth['scope'] : null,
			'state'         => Settings::sign(
				'oauth',
				array(
					's' => static::ID,
					'u' => get_current_user_id(),
				),
				15 * MINUTE_IN_SECONDS
			),
		) + ( isset( $oauth['extra'] ) ? $oauth['extra'] : array() );
		return $oauth['authorize'] . '?' . Http::query( $query );
	}

	/** The owner is back with a code. */
	public function finish( $code, array $query = array() ) {
		$answer = $this->token(
			array(
				'grant_type'   => 'authorization_code',
				'code'         => $code,
				'redirect_uri' => self::callback(),
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$this->signed_in( $answer, $query );
		return true;
	}

	/** Room for what a service says when the owner signs in. */
	protected function signed_in( array $answer, array $query ) {}

	/** Ask for tokens and keep them, encrypted. */
	protected function token( array $form ) {
		$oauth   = $this->oauth();
		$headers = array();
		if ( ! empty( $oauth['basic'] ) ) {
			$headers['Authorization'] = Http::basic( $this->key( 'client_id' ), $this->key( 'client_secret' ) );
		} else {
			$form += array(
				'client_id'     => $this->key( 'client_id' ),
				'client_secret' => $this->key( 'client_secret' ),
			);
		}
		$answer = Http::send(
			'POST',
			$oauth['token'],
			array(
				'form'    => $form,
				'headers' => $headers,
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$data = $answer['data'];
		if ( empty( $data['access_token'] ) ) {
			return self::expired( isset( $data['error'] ) && is_string( $data['error'] ) ? $data['error'] : '' );
		}
		$this->remember(
			array(
				'access'  => Vault::seal( $data['access_token'] ),
				'until'   => time() + ( isset( $data['expires_in'] ) ? (int) $data['expires_in'] : 5 * YEAR_IN_SECONDS ) - MINUTE_IN_SECONDS,
				// Some services give a new one each time, others only the first.
				'refresh' => ! empty( $data['refresh_token'] ) ? Vault::seal( $data['refresh_token'] ) : $this->state( 'refresh' ),
				'error'   => null,
			)
		);
		return $data;
	}

	private static function expired( $said = '' ) {
		return new \WP_Error( 'liberonda_forms_service_auth', trim( __( 'The connection has expired. Connect again in Integrations.', 'liberonda-forms' ) . ' ' . $said ), array( 'retry' => false ) );
	}

	/** A token that is still good, renewed when needed. */
	protected function access() {
		$this->unrenewed = null;
		if ( (int) $this->state( 'until' ) > time() ) {
			return Vault::open( $this->state( 'access' ) );
		}
		// Two runs that renew at once would each throw the token of the other away.
		$held = Counter::lock( 'oauth' . static::ID, 10 );
		try {
			wp_cache_delete( \Liberonda\Forms\Integrations::OPTION . '@' . static::ID, 'options' );
			if ( (int) $this->state( 'until' ) <= time() && $this->state( 'refresh' ) ) {
				$answer = $this->token(
					array(
						'grant_type'    => 'refresh_token',
						'refresh_token' => Vault::open( $this->state( 'refresh' ) ),
					)
				);
				if ( is_wp_error( $answer ) ) {
					$data = (array) $answer->get_error_data();
					// Refused for good, or only not reachable now: then the run is tried again later.
					$this->unrenewed = isset( $data['http'] ) && in_array( $data['http'], array( 400, 401, 403 ), true ) ? self::expired( $answer->get_error_message() ) : $answer;
				}
			}
		} finally {
			if ( $held ) {
				Counter::unlock( 'oauth' . static::ID );
			}
		}
		return Vault::open( $this->state( 'access' ) );
	}

	/** A token taken back before its time is renewed once. */
	protected function call( $method, $path, array $args = array() ) {
		$answer = parent::call( $method, $path, $args );
		if ( is_wp_error( $answer ) && ! $this->unrenewed && $this->state( 'refresh' ) ) {
			$data = (array) $answer->get_error_data();
			if ( isset( $data['http'] ) && 401 === $data['http'] ) {
				$this->remember( array( 'until' => 0 ) );
				$answer = parent::call( $method, $path, $args );
			}
		}
		// "Not signed in" is only what follows: the owner needs the cause.
		return is_wp_error( $answer ) && $this->unrenewed ? $this->unrenewed : $answer;
	}

	/** Where every service sends the owner back. */
	public static function callback_page() {
		if ( ! current_user_can( 'liberonda_forms_manage_settings' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'liberonda-forms' ), '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification -- the signed state is the nonce, and names the user it was made for.
		$query   = array_map( 'sanitize_text_field', array_filter( wp_unslash( $_GET ), 'is_string' ) );
		$state   = Settings::unsign( 'oauth', isset( $query['state'] ) ? $query['state'] : '' );
		$service = is_array( $state ) && isset( $state['s'], $state['u'] ) && get_current_user_id() === (int) $state['u'] ? Library::get( $state['s'] ) : null;
		// phpcs:enable
		$result = 'failed';
		$id     = '';
		if ( $service instanceof self ) {
			$id   = $service->id();
			$done = empty( $query['code'] )
				? self::no( isset( $query['error_description'] ) ? $query['error_description'] : ( isset( $query['error'] ) ? $query['error'] : __( 'The service sent no code.', 'liberonda-forms' ) ) )
				: $service->finish( $query['code'], $query );
			if ( ! is_wp_error( $done ) ) {
				$result = 'connected';
				Library::check( $service );
			} elseif ( $service->configured() ) {
				// Signing in again was given up: the connection from before still works.
				$result = 'kept';
			} else {
				$service->remember( array( 'error' => Library::clean_error( $service, $done->get_error_message() ) ) );
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=liberonda-forms-integrations&' . Http::query( array_filter( array( 'signed' => $result, 'service' => $id ) ) ) ) );
		exit;
	}
}
