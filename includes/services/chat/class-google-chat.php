<?php
/**
 * Google Chat.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Chat;

use OpenForms\Entries;
use OpenForms\Services\Channels;

defined( 'ABSPATH' ) || exit;

/**
 * Google Chat.
 *
 * @internal
 */
class Google_Chat extends Channels {

	const ID = 'google-chat';

	const HOSTS = '/^chat\.googleapis\.com$/D';

	public function about(): array {
		return array(
			'name'     => 'Google Chat',
			'category' => 'chat',
			'text'     => __( 'Posts each entry in a space.', 'openforms' ),
			'link'     => 'https://chat.google.com/',
			'steps'    => array(
				__( 'In Google Chat open the space, its menu, Apps & integrations, and choose Webhooks.', 'openforms' ),
				__( 'Give the webhook a name, save, and copy its address here. A Google Workspace account is needed.', 'openforms' ),
				__( 'The test button writes a short greeting in every channel.', 'openforms' ),
			),
		);
	}

	protected function post( $url, $text, $title, $everyone, $link ) {
		$parts = array_filter(
			array(
				$everyone ? '<users/all>' : '',
				'' !== $title ? '*' . str_replace( '*', '', $title ) . '*' : '',
				// "<" would begin a mention.
				Entries::cut( str_replace( '<', "\u{2039}", $text ), 3500 ),
				$link,
			),
			'strlen'
		);
		return $this->call( 'POST', $url, array( 'json' => array( 'text' => implode( "\n\n", $parts ) ) ) );
	}
}
