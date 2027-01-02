<?php
/**
 * monday.com.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Work;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * monday.com.
 *
 * @internal
 */
class Monday extends Service {

	const ID = 'monday';

	public function about(): array {
		return array(
			'name'     => 'monday.com',
			'category' => 'work',
			'text'     => __( 'Adds an item to a board, with its columns.', 'liberonda-forms' ),
			'link'     => 'https://auth.monday.com/',
			'steps'    => array(
				__( 'In monday.com open your profile picture, Developers, then API token.', 'liberonda-forms' ),
				__( 'Copy your personal token here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API token', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.monday.com/v2';
	}

	protected function auth(): array {
		return array(
		'Authorization' => $this->key( 'api_key' ),
		'API-Version'   => '2026-10',
	);
	}

	/** A question in GraphQL. A mistake comes with status 200. */
	private function ask( $query, array $variables = array() ) {
		$answer = $this->call(
			'POST',
			'',
			array(
				'json' => array(
					'query'     => $query,
					'variables' => (object) $variables,
				),
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		return empty( $answer['data']['errors'] ) ? self::at( $answer['data'], 'data' ) : self::no( self::account( $answer['data'], 'errors.0.message' ) );
	}

	public function test() {
		return self::account( $this->ask( 'query { me { name account { name } } }' ), 'me.account.name', 'me.name' );
	}

	public function actions(): array {
		return array(
			'item' => array(
				'label'  => __( 'Add an item', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'board', __( 'Board', 'liberonda-forms' ), 'boards', array( 'required' => true ) ),
					self::pick( 'group', __( 'Group', 'liberonda-forms' ), 'groups', array( 'needs' => array( 'board' ) ) ),
					self::subject(),
					self::message( __( 'Update under the item', 'liberonda-forms' ), array( 'required' => false, 'default' => '{all_fields}' ) ),
				),
				'more'   => array( 'source' => 'columns', 'needs' => array( 'board' ) ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'boards' === $source ) {
			return self::options(
				self::at( $this->ask( 'query { boards (limit: 200, state: active) { id name type } }' ), 'boards' ),
				'id',
				'name',
				static function ( $board ) {
					return 'board' !== self::account( $board, 'type' );
				}
			);
		}
		if ( empty( $values['board'] ) ) {
			return array();
		}
		$part  = 'groups' === $source ? 'groups { id title }' : 'columns { id title type }';
		$items = self::at( $this->ask( 'query ($board: [ID!]) { boards (ids: $board) { ' . $part . ' } }', array( 'board' => array( $values['board'] ) ) ), 'boards.0.' . $source );
		if ( 'groups' === $source || is_wp_error( $items ) ) {
			return self::options( $items, 'id', 'title' );
		}
		$out = array();
		foreach ( self::rows( $items, 'id', 'type', 'title' ) as $column ) {
			if ( in_array( $column['type'], array( 'text', 'long_text', 'numbers', 'status', 'dropdown', 'date', 'email', 'phone', 'link' ), true ) ) {
				$out[] = array(
					'value' => $column['id'] . '|' . $column['type'],
					'label' => $column['title'],
				);
			}
		}
		return $out;
	}

	public function send( Delivery $d ) {
		$columns = array();
		foreach ( $d->custom() as $name => $value ) {
			list( $id, $type ) = array_pad( explode( '|', $name, 2 ), 2, '' );
			if ( 'email' === $type ) {
				$columns[ $id ] = array(
					'email' => $value,
					'text'  => $value,
				);
			} elseif ( 'link' === $type ) {
				$columns[ $id ] = array(
					'url'  => $value,
					'text' => $value,
				);
			} elseif ( 'long_text' === $type ) {
				$columns[ $id ] = array( 'text' => $value );
			} else {
				$columns[ $id ] = $value;
			}
		}
		$item = $this->ask(
			'mutation ($board: ID!, $group: String, $name: String!, $columns: JSON) { create_item (board_id: $board, group_id: $group, item_name: $name, column_values: $columns, create_labels_if_missing: true) { id } }',
			array(
				'board'   => $d->get( 'board' ),
				'group'   => '' !== $d->get( 'group' ) ? $d->get( 'group' ) : null,
				'name'    => Entries::cut( $d->get( 'subject' ), 250 ),
				'columns' => wp_json_encode( (object) $columns ),
			)
		);
		if ( is_wp_error( $item ) || '' === $d->get( 'message' ) ) {
			return self::done( $item );
		}
		return self::done(
			$this->ask(
				'mutation ($item: ID!, $body: String!) { create_update (item_id: $item, body: $body) { id } }',
				array(
					'item' => self::account( $item, 'create_item.id' ),
					'body' => nl2br( esc_html( $d->get( 'message' ) ) ),
				)
			)
		);
	}
}
