<?php
/**
 * Base of every outside service this plugin knows.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

use Liberonda\Forms\Api\Integration;
use Liberonda\Forms\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * What it is called, which keys it needs, how its requests are signed.
 *
 * @internal
 */
abstract class Connection extends Integration {

	/** Name of the service in documents and tables. */
	const ID = '';

	/** service, captcha or spam. */
	const KIND = 'service';

	/** Start of the option with what happened to a connection; "@" and the id follow. */
	const STATE = 'liberonda_forms_integration_';

	/** @var array|null Settings that are not saved, while somebody asks where they lead. */
	private $tried = null;

	/**
	 * What the panel shows.
	 *
	 * @return array { name, category, text, steps: how to find the key, link: where it is }.
	 */
	abstract public function about(): array;

	/** Settings of the site, as Api\Integration::site_settings(), with "required". */
	abstract public function keys(): array;

	/**
	 * Ask the service whether the keys work.
	 *
	 * @return string|\WP_Error What the service says it is connected to.
	 */
	abstract public function test();

	/** Start of every address. */
	protected function base(): string {
		return '';
	}

	/** Headers that carry the key. */
	protected function auth(): array {
		return array();
	}

	final public function id(): string {
		return static::ID;
	}

	public function name(): string {
		return $this->about()['name'];
	}

	public function description(): string {
		return $this->about()['text'];
	}

	public function site_settings(): array {
		return $this->keys();
	}

	public function run( array $entry, array $form, array $settings ) {
		return true;
	}

	public function configured(): bool {
		foreach ( $this->keys() as $key ) {
			if ( ! empty( $key['required'] ) && '' === trim( (string) $this->key( $key['key'] ) ) ) {
				return false;
			}
		}
		return true;
	}

	/** One key or setting of the site. */
	public function key( $name ) {
		if ( null !== $this->tried ) {
			return isset( $this->tried[ $name ] ) ? $this->tried[ $name ] : null;
		}
		return $this->site_setting( $name );
	}

	/**
	 * Where requests would go with these settings: the server, and each address on a list, since
	 * many people share the server of an automation.
	 */
	final public function places( array $values ) {
		$this->tried = $values;
		try {
			$urls = array_merge( array( $this->base() ), $this instanceof OAuth ? $this->servers() : array() );
		} finally {
			$this->tried = null;
		}
		$out = array();
		foreach ( $urls as $url ) {
			$parts = (array) wp_parse_url( $url );
			if ( ! empty( $parts['host'] ) ) {
				$out[] = strtolower( $parts['scheme'] . '://' . $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
			}
		}
		foreach ( wp_list_filter( $this->keys(), array( 'type' => 'channels' ) ) as $item ) {
			$out = array_merge( $out, array_column( array_filter( (array) $values[ $item['key'] ], 'is_array' ), 'url' ) );
		}
		return $out;
	}

	/** https and the host of an address the owner typed, however he wrote it. */
	protected function server( $name ) {
		return 'https://' . Places::host( $this->key( $name ) );
	}

	/** A request to the service, with its key. */
	protected function call( $method, $path, array $args = array() ) {
		if ( preg_match( '~(^|/)\.\.?(/|$)|[\x00-\x20\\\\]~', (string) strtok( $path, '?' ) ) ) {
			// A value in a path must not lead to another one; encoding leaves full stops as they are.
			return self::no( __( 'A value chosen in the form is not valid for this service.', 'liberonda-forms' ) );
		}
		$args['headers'] = ( isset( $args['headers'] ) ? $args['headers'] : array() ) + $this->auth();
		return Http::send( $method, preg_match( '~^https?://~', $path ) ? $path : $this->base() . $path, $args );
	}

	/** The data of a GET request. */
	protected function get( $path, array $query = array(), array $args = array() ) {
		$answer = $this->call( 'GET', $path, array( 'query' => $query ) + $args );
		return is_wp_error( $answer ) ? $answer : $answer['data'];
	}

	/** What is remembered of the connection: account, tested, error, and tokens. */
	public function state( $name = null ) {
		$all = (array) get_option( self::STATE . '@' . static::ID, array() );
		return null === $name ? $all : ( isset( $all[ $name ] ) ? $all[ $name ] : null );
	}

	/** Change some of it; null takes a value away. */
	public function remember( array $changes ) {
		$all = array_filter(
			array_merge( $this->state(), $changes ),
			static function ( $value ) {
				return null !== $value;
			}
		);
		if ( $all !== $this->state() ) {
			update_option( self::STATE . '@' . static::ID, $all, false );
		}
	}

	/** Whatever must never be written down: keys, addresses that work like keys, tokens. */
	public function hidden() {
		foreach ( $this->keys() as $item ) {
			// Reading a key, even one from before there was a vault, makes it known as a secret.
			$value = $this->key( $item['key'] );
			if ( 'secret' === $item['type'] ) {
				Vault::hide( $value );
			} elseif ( 'channels' === $item['type'] ) {
				Vault::hide( array_column( array_filter( (array) $value, 'is_array' ), 'url' ) );
			}
		}
		foreach ( array( 'access', 'refresh' ) as $name ) {
			Vault::open( $this->state( $name ) );
		}
		return Vault::hidden();
	}

	/** Forget keys, tokens and lists. */
	public function disconnect() {
		delete_option( Integrations::OPTION . static::ID );
		delete_option( self::STATE . '@' . static::ID );
	}

	/** connected, attention or off. */
	public function health() {
		$stored = (array) get_option( Integrations::OPTION . static::ID, array() );
		foreach ( $stored as $value ) {
			$first = is_array( $value ) ? reset( $value ) : $value;
			if ( Vault::lost( is_array( $first ) && isset( $first['url'] ) ? $first['url'] : $first ) ) {
				return 'attention';
			}
		}
		if ( ! $this->configured() ) {
			return 'off';
		}
		return $this->state( 'error' ) ? 'attention' : 'connected';
	}

	/** Why it needs attention. */
	public function trouble() {
		if ( 'attention' !== $this->health() ) {
			return '';
		}
		$error = $this->state( 'error' );
		return $error ? (string) $error : __( 'The stored key can no longer be read, usually because the security keys in wp-config.php were changed. Enter it again.', 'liberonda-forms' );
	}

	/** A key field, the usual one. */
	protected static function secret( $label, $key = 'api_key', $help = '' ) {
		return array(
			'key'      => $key,
			'type'     => 'secret',
			'label'    => $label,
			'help'     => $help,
			'required' => true,
		);
	}

	/** Any other setting. */
	protected static function setting( $key, $label, array $more = array() ) {
		return array(
			'key'   => $key,
			'label' => $label,
		) + $more + array( 'type' => 'text' );
	}

	/** An error that trying again does not mend. */
	protected static function no( $message ) {
		return new \WP_Error( 'liberonda_forms_service_refused', $message, array( 'retry' => false ) );
	}
}
