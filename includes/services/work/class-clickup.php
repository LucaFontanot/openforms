<?php
/**
 * ClickUp.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Work;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * ClickUp.
 *
 * @internal
 */
class Clickup extends Service {

	const ID = 'clickup';

	public function about(): array {
		return array(
			'name'     => 'ClickUp',
			'category' => 'work',
			'text'     => __( 'Adds a task to a list, with custom fields.', 'liberonda-forms' ),
			'link'     => 'https://app.clickup.com/settings/apps',
			'steps'    => array(
				__( 'In ClickUp open your settings, then ClickUp API.', 'liberonda-forms' ),
				__( 'Generate the personal API token (it begins with pk_) and copy it here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API token', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.clickup.com/api/v2';
	}

	protected function auth(): array {
		return array( 'Authorization' => $this->key( 'api_key' ) );
	}

	public function test() {
		return self::account( $this->get( '/user' ), 'user.username', 'user.email' );
	}

	public function actions(): array {
		return array(
			'task' => array(
				'label'  => __( 'Add a task', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'team', __( 'Workspace', 'liberonda-forms' ), 'teams', array( 'required' => true ) ),
					self::pick( 'space', __( 'Space', 'liberonda-forms' ), 'spaces', array( 'required' => true, 'needs' => array( 'team' ) ) ),
					self::pick( 'list', __( 'List', 'liberonda-forms' ), 'lists', array( 'required' => true, 'needs' => array( 'space' ) ) ),
					self::subject(),
					self::message(),
					self::tag_names(),
					self::value( 'priority', __( 'Priority', 'liberonda-forms' ), 'pick', array( 'choices' => array( '' => __( 'None', 'liberonda-forms' ), '1' => __( 'Urgent', 'liberonda-forms' ), '2' => __( 'High', 'liberonda-forms' ), '3' => __( 'Normal', 'liberonda-forms' ), '4' => __( 'Low', 'liberonda-forms' ) ), 'default' => '' ) ),
				),
				'more'   => array( 'source' => 'fields', 'needs' => array( 'list' ) ),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'teams' === $source ) {
			return self::options( self::at( $this->get( '/team' ), 'teams' ), 'id', 'name' );
		}
		if ( 'spaces' === $source ) {
			return empty( $values['team'] ) ? array() : self::options( self::at( $this->get( '/team/' . rawurlencode( $values['team'] ) . '/space' ), 'spaces' ), 'id', 'name' );
		}
		if ( 'fields' === $source ) {
			// Only those that take a plain text.
			return empty( $values['list'] ) ? array() : self::options(
				self::at( $this->get( '/list/' . rawurlencode( $values['list'] ) . '/field' ), 'fields' ),
				'id',
				'name',
				static function ( $field ) {
					return ! in_array( self::account( $field, 'type' ), array( 'text', 'short_text', 'email', 'phone', 'url', 'number', 'currency' ), true );
				}
			);
		}
		if ( empty( $values['space'] ) ) {
			return array();
		}
		$space = '/space/' . rawurlencode( $values['space'] );
		$out   = self::options( self::at( $this->get( "$space/list" ), 'lists' ), 'id', 'name' );
		$more  = self::at( $this->get( "$space/folder" ), 'folders' );
		foreach ( is_wp_error( $out ) || is_wp_error( $more ) ? array() : self::rows( $more, 'name' ) as $folder ) {
			foreach ( self::options( isset( $folder['lists'] ) ? $folder['lists'] : array(), 'id', 'name' ) as $list ) {
				$out[] = array( 'label' => $folder['name'] . ': ' . $list['label'] ) + $list;
			}
		}
		return $out;
	}

	public function send( Delivery $d ) {
		$task = array(
			'name'        => $d->get( 'subject' ),
			'description' => $d->get( 'message' ),
			'tags'        => $d->many( 'tags' ),
		);
		if ( '' !== $d->get( 'priority' ) ) {
			$task['priority'] = (int) $d->get( 'priority' );
		}
		foreach ( $d->custom() as $id => $value ) {
			$task['custom_fields'][] = array(
				'id'    => (string) $id,
				'value' => $value,
			);
		}
		return self::done( $this->call( 'POST', '/list/' . rawurlencode( $d->get( 'list' ) ) . '/task', array( 'json' => $task ) ) );
	}
}
