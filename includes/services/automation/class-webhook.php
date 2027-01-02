<?php
/**
 * Webhook.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Automation;

use Liberonda\Forms\Services\Channels;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Payload;

defined( 'ABSPATH' ) || exit;

/**
 * Webhook.
 *
 * @internal
 */
class Webhook extends Channels {

	const ID = 'webhook';

	/** Headers that the request itself needs. */
	const OWN = array( 'host', 'content-length', 'transfer-encoding', 'connection' );

	public function about(): array {
		return array(
			'name'     => __( 'Webhook', 'liberonda-forms' ),
			'category' => 'automation',
			'text'     => __( 'Sends each entry to any address, in the shape you want.', 'liberonda-forms' ),
			'link'     => '',
			'steps'    => array(
				__( 'Enter the address of the program that receives the entries.', 'liberonda-forms' ),
				__( 'With a signing secret every request carries the header X-Liberonda-Forms-Signature: "t=time,v1=signature". The signature is the HMAC SHA-256 of the time, a full stop and the body.', 'liberonda-forms' ),
				__( 'The test button sends a small request to every address.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		$keys             = parent::keys();
		$keys[0]['label'] = __( 'Addresses', 'liberonda-forms' );
		$keys[0]['help']  = __( 'Give each address the name you want to see in the forms.', 'liberonda-forms' );
		return array_merge( $keys, $this->more_keys() );
	}

	/** Settings besides the addresses. */
	protected function more_keys() {
		return array(
			array( 'required' => false, 'stays' => true ) + self::secret( __( 'Signing secret', 'liberonda-forms' ), 'signing', __( 'Lets the receiver check that a request comes from this site.', 'liberonda-forms' ) ),
			array( 'required' => false ) + self::secret( __( 'Authorization header', 'liberonda-forms' ), 'authorization', __( 'For example: Bearer and a token. Sent to every address.', 'liberonda-forms' ) ),
		);
	}

	public function actions(): array {
		return array(
			'send' => array(
				'label'  => __( 'Send a request', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'channel', __( 'Address', 'liberonda-forms' ), 'channels', array( 'required' => true ) ),
					self::value(
						'method',
						__( 'Method', 'liberonda-forms' ),
						'pick',
						array(
							'choices' => array_combine( array( 'POST', 'PUT', 'PATCH', 'GET', 'DELETE' ), array( 'POST', 'PUT', 'PATCH', 'GET', 'DELETE' ) ),
							'default' => 'POST',
						)
					),
					self::content(
						array(
							'body' => __( 'A body of my own', 'liberonda-forms' ),
						)
					),
					self::value(
						'format',
						__( 'Format', 'liberonda-forms' ),
						'pick',
						array(
							'choices' => array(
								'json' => 'JSON',
								'form' => __( 'Form fields', 'liberonda-forms' ),
							),
							'default' => 'json',
						)
					),
					self::value(
						'body',
						__( 'Body', 'liberonda-forms' ),
						'area',
						array(
							'help' => __( 'Tags are filled in. In JSON write them between quotes: "name": "{field:name}".', 'liberonda-forms' ),
							'when' => array( 'content' => 'body' ),
						)
					),
					self::value(
						'headers',
						__( 'More headers', 'liberonda-forms' ),
						'area',
						array( 'help' => __( 'One on each line, such as X-Source: website. Secrets belong in the settings of the integration, not here.', 'liberonda-forms' ) )
					),
				),
				'more'   => array(
					'free' => true,
					'help' => __( 'Used when the content is "Only the values below".', 'liberonda-forms' ),
					'when' => array( 'content' => 'fields' ),
				),
			),
		);
	}

	/** What goes in the request. */
	protected static function content( array $more = array() ) {
		return self::value(
			'content',
			__( 'Content', 'liberonda-forms' ),
			'pick',
			array(
				'choices' => array(
					'flat'   => __( 'Every answer, one value each', 'liberonda-forms' ),
					'full'   => __( 'Everything, with labels and types', 'liberonda-forms' ),
					'fields' => __( 'Only the values below', 'liberonda-forms' ),
				) + $more,
				'default' => 'flat',
			)
		);
	}

	protected function post( $url, $text, $title, $everyone, $link ) {
		return $this->request(
			'POST',
			$url,
			(string) wp_json_encode(
				array(
					'event'   => 'test',
					'test'    => true,
					'message' => $text,
					'site'    => $title,
				)
			),
			'application/json; charset=utf-8'
		);
	}

	/** The request, with its signature. */
	protected function request( $method, $url, $body, $type, array $headers = array() ) {
		$keys = array_column( $this->keys(), 'key' );
		if ( in_array( 'authorization', $keys, true ) && '' !== (string) $this->key( 'authorization' ) ) {
			$headers = array( 'Authorization' => self::one_line( $this->key( 'authorization' ) ) ) + $headers;
		}
		if ( in_array( 'signing', $keys, true ) && '' !== (string) $this->key( 'signing' ) ) {
			$time                              = time();
			$headers['X-Liberonda-Forms-Signature'] = "t=$time,v1=" . hash_hmac( 'sha256', $time . '.' . $body, $this->key( 'signing' ) );
		}
		$args = array( 'headers' => $headers );
		if ( 'GET' !== $method ) {
			$args['body']                    = $body;
			$args['headers']['Content-Type'] = $type;
		}
		$answer = $this->call( $method, $url, $args );
		if ( is_wp_error( $answer ) ) {
			$data = (array) $answer->get_error_data();
			// "See the result over there": the request has been taken. Scripts of Google answer so.
			if ( isset( $data['http'] ) && in_array( $data['http'], array( 302, 303 ), true ) ) {
				return array( 'data' => array() );
			}
		}
		return $answer;
	}

	private static function one_line( $text ) {
		return trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', (string) $text ) );
	}

	public function send( Delivery $d ) {
		$url = $this->address( $d );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		$method = $d->get( 'method' );
		$form   = 'form' === $d->get( 'format' );
		$type   = $form ? 'application/x-www-form-urlencoded; charset=utf-8' : 'application/json; charset=utf-8';
		$custom = array();
		foreach ( $d->lines( 'headers' ) as $line ) {
			list( $name, $value ) = array_pad( explode( ':', $line, 2 ), 2, '' );
			$name                 = trim( $name );
			if ( preg_match( '/^[A-Za-z0-9-]{1,60}$/D', $name ) && ! in_array( strtolower( $name ), self::OWN, true ) ) {
				$custom[ $name ] = self::one_line( $value );
			}
		}
		$custom['X-Liberonda-Forms-Delivery'] = $d->once();
		if ( 'body' === $d->get( 'content' ) ) {
			if ( 'GET' === $method ) {
				return self::no( __( 'A GET request has no body. Choose another method or another content.', 'liberonda-forms' ) );
			}
			$text = isset( $d->feed['values']['body'] ) ? (string) $d->feed['values']['body'] : '';
			$body = self::filled( $d, $text, $form );
			if ( ! $form && null === json_decode( $body, true ) && 'null' !== trim( $body ) ) {
				return self::no( __( 'The body is not valid JSON. Check commas and quotes.', 'liberonda-forms' ) );
			}
		} else {
			$data = self::data( $d );
			if ( 'GET' === $method ) {
				$url .= ( strpos( $url, '?' ) ? '&' : '?' ) . self::fields( $data );
				$body = '';
			} else {
				$body = $form ? self::fields( $data ) : (string) wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			}
		}
		return self::done( $this->request( $method, $url, $body, $type, $custom ) );
	}

	/** The address a form chose. */
	protected function address( Delivery $d ) {
		foreach ( $this->channels() as $channel ) {
			if ( $channel['id'] === $d->get( 'channel' ) ) {
				return $this->checked( $channel['url'] );
			}
		}
		return self::no( __( 'The address chosen in the form no longer exists.', 'liberonda-forms' ) );
	}

	/** Only http and https; whether the host may be asked is decided by Http. */
	protected function checked( $url ) {
		return preg_match( '~^https?://~i', $url ) ? $url : self::no( __( 'An address begins with https://.', 'liberonda-forms' ) );
	}

	protected static function data( Delivery $d ) {
		switch ( $d->get( 'content' ) ) {
			case 'full':
				return Payload::entry( $d );
			case 'fields':
				return $d->custom();
		}
		return Payload::flat( $d );
	}

	/** Data as form fields: name, name[part]. */
	private static function fields( array $data ) {
		return http_build_query( (array) json_decode( (string) wp_json_encode( $data ), true ), '', '&', PHP_QUERY_RFC3986 );
	}

	/** The owner's body; an answer can never break out of its quotes. */
	private static function filled( Delivery $d, $template, $form ) {
		return (string) preg_replace_callback(
			'/\{[a-z_]+(?::[^{}"\s]{1,100})?\}/',
			static function ( $tag ) use ( $d, $form ) {
				$text = $d->fill( $tag[0] );
				if ( $text === $tag[0] ) {
					return $text;
				}
				return $form ? rawurlencode( $text ) : substr( (string) wp_json_encode( $text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 1, -1 );
			},
			$template
		);
	}
}
