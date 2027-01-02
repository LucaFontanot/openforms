<?php
/**
 * Slack.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Chat;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Channels;

defined( 'ABSPATH' ) || exit;

/**
 * Slack.
 *
 * @internal
 */
class Slack extends Channels {

	const ID = 'slack';

	const HOSTS = '/^hooks\.slack(-gov)?\.com$/D';

	public function about(): array {
		return array(
			'name'     => 'Slack',
			'category' => 'chat',
			'text'     => __( 'Posts each entry in a channel.', 'liberonda-forms' ),
			'link'     => 'https://api.slack.com/apps',
			'steps'    => array(
				__( 'Open the page of Slack apps, create an app for your workspace and switch on Incoming Webhooks.', 'liberonda-forms' ),
				__( 'Choose Add New Webhook, choose the channel and copy its address here. Repeat for each channel.', 'liberonda-forms' ),
				__( 'The test button writes a short greeting in every channel.', 'liberonda-forms' ),
			),
		);
	}

	protected function post( $url, $text, $title, $everyone, $link ) {
		$safe  = static function ( $text ) {
			return str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $text );
		};
		$title = $safe( $title );
		$parts = array(
			array(
				'type' => 'section',
				'text' => array(
					'type' => 'mrkdwn',
					'text' => ( $everyone ? '<!channel> ' : '' ) . ( '' !== $title ? '*' . str_replace( '*', '', $title ) . "*\n" : '' ) . Entries::cut( $safe( $text ), 2700 ),
				),
			),
		);
		if ( '' !== $link ) {
			$parts[] = array(
				'type'     => 'actions',
				'elements' => array(
					array(
						'type' => 'button',
						'text' => array(
							'type' => 'plain_text',
							'text' => __( 'Open in Liberonda Forms', 'liberonda-forms' ),
						),
						'url'  => $link,
					),
				),
			);
		}
		return $this->call(
			'POST',
			$url,
			array(
				'json' => array(
					'text'   => '' !== $title ? $title : Entries::cut( $safe( $text ), 150 ),
					'blocks' => $parts,
				),
			)
		);
	}
}
