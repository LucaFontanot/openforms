<?php
/**
 * Microsoft Teams.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Chat;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Channels;

defined( 'ABSPATH' ) || exit;

/**
 * Microsoft Teams.
 *
 * @internal
 */
class Teams extends Channels {

	const ID = 'teams';

	const HOSTS = '/./';

	public function about(): array {
		return array(
			'name'     => 'Microsoft Teams',
			'category' => 'chat',
			'text'     => __( 'Posts each entry as a card in a channel or chat.', 'liberonda-forms' ),
			'link'     => 'https://teams.microsoft.com/',
			'steps'    => array(
				__( 'In Teams open the menu of the channel and choose Workflows.', 'liberonda-forms' ),
				__( 'Choose the template "Send webhook alerts to a channel", follow the steps and copy the address at the end.', 'liberonda-forms' ),
				__( 'Old addresses of "Incoming Webhook" connectors no longer work.', 'liberonda-forms' ),
				__( 'The test button writes a short greeting in every channel.', 'liberonda-forms' ),
			),
		);
	}

	protected function can_ping() {
		return false;
	}

	protected function post( $url, $text, $title, $everyone, $link ) {
		// Markdown works in these texts, and a single line break is swallowed.
		$lines = preg_replace( '/([\\\\`*_\\[\\]#])/', '\\\\$1', $text );
		$body  = array(
			array(
				'type'   => 'TextBlock',
				'text'   => $title,
				'weight' => 'Bolder',
				'size'   => 'Medium',
				'wrap'   => true,
			),
			array(
				'type' => 'TextBlock',
				'text' => str_replace( "\n", "\n\n", Entries::cut( $lines, 20000 ) ),
				'wrap' => true,
			),
		);
		$card  = array(
			'$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
			'type'    => 'AdaptiveCard',
			'version' => '1.4',
			'body'    => $body,
			'msteams' => array( 'width' => 'Full' ),
		);
		if ( '' !== $link ) {
			$card['actions'] = array(
				array(
					'type'  => 'Action.OpenUrl',
					'title' => __( 'Open in Liberonda Forms', 'liberonda-forms' ),
					'url'   => $link,
				),
			);
		}
		return $this->call(
			'POST',
			$url,
			array(
				'json' => array(
					'type'        => 'message',
					'attachments' => array(
						array(
							'contentType' => 'application/vnd.microsoft.card.adaptive',
							'contentUrl'  => null,
							'content'     => $card,
						),
					),
				),
			)
		);
	}
}
