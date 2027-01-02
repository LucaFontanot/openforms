<?php
/**
 * Services that are nothing but an address to post to.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Slack, Discord, Teams, Google Chat: each channel gives out an address, and whoever knows it can
 * write there. The addresses are secrets of the site; a form only names a channel.
 *
 * @internal
 */
abstract class Channels extends Service {

	/** Hosts the addresses must lead to, as a pattern. */
	const HOSTS = '';

	/** Post a text. */
	abstract protected function post( $url, $text, $title, $everyone, $link );

	/** Whether the panel offers "tell everyone". */
	protected function can_ping() {
		return true;
	}

	public function keys(): array {
		return array(
			array(
				'key'      => 'channels',
				'type'     => 'channels',
				'label'    => __( 'Channels', 'liberonda-forms' ),
				'required' => true,
				'help'     => __( 'One address for each channel. Give it the name you want to see in the forms.', 'liberonda-forms' ),
			),
		);
	}

	public function configured(): bool {
		return (bool) $this->channels();
	}

	/** Channels with an address. */
	protected function channels() {
		return array_filter(
			(array) $this->key( 'channels' ),
			static function ( $channel ) {
				return is_array( $channel ) && ! empty( $channel['url'] );
			}
		);
	}

	public function choices( $source, array $values ) {
		return self::options( $this->channels(), 'id', 'name' );
	}

	/** An address of the service, or an error. */
	protected function checked( $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) && preg_match( static::HOSTS, $host ) ) {
			return $url;
		}
		/* translators: %s: name of a service. */
		return self::no( sprintf( __( 'This is not an address of %s.', 'liberonda-forms' ), $this->name() ) );
	}

	/** Says hello in every channel: these addresses cannot be tried any other way. */
	public function test() {
		$names = array();
		foreach ( $this->channels() as $channel ) {
			$url    = $this->checked( $channel['url'] );
			$answer = is_wp_error( $url ) ? $url : $this->post( $url, __( 'The forms of the website can now write here.', 'liberonda-forms' ), get_option( 'blogname' ), false, '' );
			if ( is_wp_error( $answer ) ) {
				return new \WP_Error( $answer->get_error_code(), $channel['name'] . ': ' . $answer->get_error_message(), $answer->get_error_data() );
			}
			$names[] = $channel['name'];
		}
		return implode( ', ', $names );
	}

	public function actions(): array {
		$fields = array(
			self::pick( 'channel', __( 'Channel', 'liberonda-forms' ), 'channels', array( 'required' => true ) ),
			self::subject(),
			self::message( '', array( 'default' => '{all_fields}' ) ),
			self::flag( 'link', __( 'Add a link to the entry in Liberonda Forms', 'liberonda-forms' ), array( 'default' => true ) ),
		);
		if ( $this->can_ping() ) {
			$fields[] = self::flag( 'everyone', __( 'Notify everyone in the channel', 'liberonda-forms' ) );
		}
		return array(
			'post' => array(
				'label'  => __( 'Post a message', 'liberonda-forms' ),
				'fields' => $fields,
			),
		);
	}

	public function send( Delivery $d ) {
		foreach ( $this->channels() as $channel ) {
			if ( $channel['id'] === $d->get( 'channel' ) ) {
				$url = $this->checked( $channel['url'] );
				return is_wp_error( $url ) ? $url : self::done( $this->post( $url, $d->get( 'message' ), $d->get( 'subject' ), $d->on( 'everyone' ), $d->on( 'link' ) ? $d->fill( '{entry:link}', 'line' ) : '' ) );
			}
		}
		return self::no( __( 'The channel chosen in the form no longer exists.', 'liberonda-forms' ) );
	}
}
