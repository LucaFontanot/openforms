<?php
/**
 * Akismet.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Captcha;

use Liberonda\Forms\Services\Connection;
use Liberonda\Forms\Services\Http;
use Liberonda\Forms\Services\Vault;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the message, where a captcha looks at who sends it.
 *
 * @internal
 */
class Akismet extends Connection {

	const ID   = 'akismet';
	const KIND = 'spam';

	const URL = 'https://rest.akismet.com/1.1/';

	public function about(): array {
		return array(
			'name'     => 'Akismet',
			'category' => 'spam',
			'text'     => __( 'Reads each entry and compares it with the unwanted ones of millions of websites.', 'liberonda-forms' ),
			'link'     => 'https://akismet.com/account/',
			'steps'    => array(
				__( 'Copy the API key of your Akismet account here. When the Akismet plugin is set up on this site, its key is used and this box can stay empty.', 'liberonda-forms' ),
				__( 'The text of the message, the name, the e-mail address, the IP address and the browser of the visitor are sent to Akismet. Answers marked as sensitive are not.', 'liberonda-forms' ),
				__( 'What Akismet takes for spam waits in quarantine.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			array( 'required' => false ) + self::secret( __( 'API key', 'liberonda-forms' ) ),
		);
	}

	/** The key entered here, or the one of the Akismet plugin. */
	private function own_key() {
		$key = trim( (string) $this->key( 'api_key' ) );
		if ( '' !== $key ) {
			return $key;
		}
		return defined( 'WPCOM_API_KEY' ) ? (string) constant( 'WPCOM_API_KEY' ) : trim( (string) get_option( 'wordpress_api_key' ) );
	}

	public function configured(): bool {
		return '' !== $this->own_key();
	}

	public function hidden() {
		Vault::hide( $this->own_key() );
		return parent::hidden();
	}

	public function test() {
		$answer = Http::send(
			'POST',
			self::URL . 'verify-key',
			array(
				'form' => array(
					'api_key' => $this->own_key(),
					'blog'    => home_url( '/' ),
				),
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		return 'valid' === trim( $answer['body'] ) ? __( 'The key is valid.', 'liberonda-forms' ) : self::no( __( 'Akismet does not know this key.', 'liberonda-forms' ) );
	}

	/**
	 * Whether Akismet takes a message for spam.
	 *
	 * @return bool|null Null when it did not answer.
	 */
	public function is_spam( array $doc, array $data, array $meta ) {
		$texts = array();
		$name  = '';
		$email = '';
		foreach ( \Liberonda\Forms\Repeater\Rows::answers( $doc, $data ) as $answer ) {
			list( $field, $value ) = $answer;
			if ( ! empty( $field['sensitive'] ) || ! in_array( $field['type'], array( 'text', 'textarea', 'richtext', 'name', 'email', 'url' ), true ) ) {
				continue;
			}
			$text = trim( implode( ' ', array_filter( (array) $value, 'is_string' ) ) );
			if ( 'name' === $field['type'] && '' === $name ) {
				$name = $text;
			} elseif ( 'email' === $field['type'] && '' === $email ) {
				$email = $text;
			} elseif ( '' !== $text ) {
				$texts[] = wp_strip_all_tags( $text );
			}
		}
		$answer = Http::send(
			'POST',
			self::URL . 'comment-check',
			array(
				'form'    => array_filter(
					array(
						'api_key'              => $this->own_key(),
						'blog'                 => home_url( '/' ),
						'user_ip'              => $meta['ip'],
						'user_agent'           => $meta['user_agent'],
						'referrer'             => $meta['source_url'],
						'permalink'            => $meta['source_url'],
						'comment_type'         => 'contact-form',
						'comment_author'       => $name,
						'comment_author_email' => $email,
						'comment_content'      => implode( "\n\n", $texts ),
						'blog_lang'            => get_locale(),
						'blog_charset'         => 'UTF-8',
					),
					'strlen'
				),
				'timeout' => Provider::PATIENCE,
			)
		);
		if ( is_wp_error( $answer ) ) {
			return null;
		}
		$said = trim( $answer['body'] );
		if ( 'true' === $said || 'false' === $said ) {
			return 'true' === $said;
		}
		$this->remember( array( 'error' => __( 'Akismet does not accept the key.', 'liberonda-forms' ) ) );
		return null;
	}
}
