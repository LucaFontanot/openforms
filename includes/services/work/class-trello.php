<?php
/**
 * Trello.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Work;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Trello.
 *
 * @internal
 */
class Trello extends Service {

	const ID = 'trello';

	public function about(): array {
		return array(
			'name'     => 'Trello',
			'category' => 'work',
			'text'     => __( 'Adds a card to a list.', 'liberonda-forms' ),
			'link'     => 'https://trello.com/power-ups/admin',
			'steps'    => array(
				__( 'On the page of Power-Ups create a Power-Up of your own; only the name matters. Under API key generate a key and copy it here.', 'liberonda-forms' ),
				__( 'Next to the key follow the link "Token", allow the access and copy the token here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API key', 'liberonda-forms' ) ),
			self::secret( __( 'Token', 'liberonda-forms' ), 'token' ),
		);
	}

	protected function base(): string {
		return 'https://api.trello.com/1';
	}

	protected function auth(): array {
		return array( 'Authorization' => sprintf( 'OAuth oauth_consumer_key="%s", oauth_token="%s"', trim( $this->key( 'api_key' ) ), trim( $this->key( 'token' ) ) ) );
	}

	public function test() {
		return self::account( $this->get( '/members/me' ), 'fullName', 'username' );
	}

	public function actions(): array {
		return array(
			'card' => array(
				'label'  => __( 'Add a card', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'board', __( 'Board', 'liberonda-forms' ), 'boards', array( 'required' => true ) ),
					self::pick( 'list', __( 'List', 'liberonda-forms' ), 'lists', array( 'required' => true, 'needs' => array( 'board' ) ) ),
					self::subject(),
					self::message(),
					self::value( 'labels', __( 'Labels', 'liberonda-forms' ), 'many', array( 'source' => 'labels', 'needs' => array( 'board' ) ) ),
					self::value( 'due', __( 'Days until it is due', 'liberonda-forms' ), 'text', array( 'help' => __( 'Empty: no date.', 'liberonda-forms' ) ) ),
				),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'boards' === $source ) {
			return self::options(
				$this->get(
					'/members/me/boards',
					array(
						'filter' => 'open',
						'fields' => 'name',
					)
				),
				'id',
				'name'
			);
		}
		if ( empty( $values['board'] ) ) {
			return array();
		}
		$items = $this->get( '/boards/' . rawurlencode( $values['board'] ) . '/' . ( 'labels' === $source ? 'labels' : 'lists' ) );
		foreach ( is_wp_error( $items ) ? array() : self::rows( $items, 'id' ) as $i => $item ) {
			// A label often has a colour and no name.
			$items[ $i ]['name'] = self::account( $item, 'name', 'color' );
		}
		return self::options( $items, 'id', 'name' );
	}

	public function send( Delivery $d ) {
		$body = array(
			'idList' => $d->get( 'list' ),
			'name'   => $d->get( 'subject' ),
			'desc'   => Entries::cut( $d->get( 'message' ), 16000 ),
			'pos'    => 'top',
		);
		if ( $d->many( 'labels' ) ) {
			$body['idLabels'] = implode( ',', $d->many( 'labels' ) );
		}
		if ( is_numeric( $d->get( 'due' ) ) ) {
			$body['due'] = gmdate( 'c', time() + (int) $d->get( 'due' ) * DAY_IN_SECONDS );
		}
		return self::done( $this->call( 'POST', '/cards', array( 'json' => $body ) ) );
	}
}
