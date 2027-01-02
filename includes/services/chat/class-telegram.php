<?php
/**
 * Telegram.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Chat;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Telegram.
 *
 * @internal
 */
class Telegram extends Service {

	const ID = 'telegram';

	public function about(): array {
		return array(
			'name'     => 'Telegram',
			'category' => 'chat',
			'text'     => __( 'Writes to a person, a group or a channel through your own bot.', 'liberonda-forms' ),
			'link'     => 'https://t.me/BotFather',
			'steps'    => array(
				__( 'In Telegram write to @BotFather, send /newbot and follow the steps. Copy the token it gives you here.', 'liberonda-forms' ),
				__( 'Write anything to the new bot, or add it to your group and write there: the chat then appears in the list of the form.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'Token of the bot', 'liberonda-forms' ), 'token' ),
		);
	}

	protected function base(): string {
		return 'https://api.telegram.org/bot' . $this->key( 'token' );
	}

	protected function call( $method, $path, array $args = array() ) {
		$answer = parent::call( $method, $path, $args );
		if ( is_wp_error( $answer ) ) {
			$data = (array) $answer->get_error_data();
			if ( isset( $data['http'] ) && 404 === $data['http'] ) {
				// The token is part of the address, so a wrong one is "not found".
				return new \WP_Error( 'liberonda_forms_service_auth', __( 'Telegram does not know this token.', 'liberonda-forms' ), array( 'retry' => false ) );
			}
			if ( isset( $data['http'] ) && 403 === $data['http'] ) {
				// The bot was blocked or removed from one chat; the token is fine.
				return self::no( $answer->get_error_message() );
			}
		}
		return $answer;
	}

	public function test() {
		$name = self::account( $this->get( '/getMe' ), 'result.username' );
		return is_wp_error( $name ) ? $name : '@' . $name;
	}

	public function actions(): array {
		return array(
			'post' => array(
				'label'  => __( 'Send a message', 'liberonda-forms' ),
				'fields' => array(
					self::value( 'chat', __( 'Chat', 'liberonda-forms' ), 'text', array( 'required' => true, 'source' => 'chats', 'help' => __( 'Choose a chat that wrote to the bot, or enter its number or the @name of a public channel.', 'liberonda-forms' ) ) ),
					self::value( 'topic', __( 'Number of the topic', 'liberonda-forms' ), 'text', array( 'help' => __( 'Only for groups with topics.', 'liberonda-forms' ) ) ),
					self::message(),
					self::flag( 'silent', __( 'Without a sound', 'liberonda-forms' ) ),
				),
			),
		);
	}

	public function choices( $source, array $values ) {
		$updates = self::at( $this->get( '/getUpdates' ), 'result' );
		$out     = array();
		foreach ( is_wp_error( $updates ) ? array() : self::rows( $updates ) as $update ) {
			foreach ( array( 'message', 'channel_post', 'my_chat_member' ) as $kind ) {
				if ( isset( $update[ $kind ]['chat']['id'] ) ) {
					$chat               = $update[ $kind ]['chat'];
					$out[ $chat['id'] ] = array(
						'value' => (string) $chat['id'],
						'label' => isset( $chat['title'] ) ? $chat['title'] : trim( self::account( $chat, 'first_name' ) . ' ' . self::account( $chat, 'last_name' ) ),
					);
				}
			}
		}
		return is_wp_error( $updates ) ? $updates : array_values( $out );
	}

	public function send( Delivery $d ) {
		$body = array(
			'chat_id'              => $d->get( 'chat' ),
			'text'                 => Entries::cut( $d->get( 'message' ), 4000 ),
			'disable_notification' => $d->on( 'silent' ),
			'link_preview_options' => array( 'is_disabled' => true ),
		);
		if ( ctype_digit( $d->get( 'topic' ) ) ) {
			$body['message_thread_id'] = (int) $d->get( 'topic' );
		}
		return self::done( $this->call( 'POST', '/sendMessage', array( 'json' => $body ) ) );
	}
}
