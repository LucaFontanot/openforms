<?php
/**
 * Discord.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Chat;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Channels;

defined( 'ABSPATH' ) || exit;

/**
 * Discord.
 *
 * @internal
 */
class Discord extends Channels {

	const ID = 'discord';

	const HOSTS = '/^(ptb\.|canary\.)?discord(app)?\.com$/D';

	public function about(): array {
		return array(
			'name'     => 'Discord',
			'category' => 'chat',
			'text'     => __( 'Posts each entry in a channel of your server.', 'liberonda-forms' ),
			'link'     => 'https://discord.com/channels/@me',
			'steps'    => array(
				__( 'In Discord open the settings of your server, Integrations, Webhooks, and choose New Webhook.', 'liberonda-forms' ),
				__( 'Choose the channel, then Copy Webhook URL, and paste it here. Repeat for each channel.', 'liberonda-forms' ),
				__( 'The test button writes a short greeting in every channel.', 'liberonda-forms' ),
			),
		);
	}

	protected function post( $url, $text, $title, $everyone, $link ) {
		$embed = array_filter(
			array(
				'title'       => Entries::cut( $title, 250 ),
				'description' => Entries::cut( $text, 4000 ),
				'url'         => $link,
			)
		);
		return $this->call(
			'POST',
			$url . ( strpos( $url, '?' ) ? '&' : '?' ) . 'wait=true',
			array(
				'json' => array(
					'content'          => $everyone ? '@everyone' : '',
					'embeds'           => array( $embed ),
					// Whatever a visitor writes, only the switch of the form can call everybody.
					'allowed_mentions' => array( 'parse' => $everyone ? array( 'everyone' ) : array() ),
				),
			)
		);
	}
}
