<?php
/**
 * ClickUp.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Work;

use OpenForms\Services\Delivery;
use OpenForms\Services\Service;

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
			'text'     => __( 'Adds a task to a list, with custom fields.', 'openforms' ),
			'link'     => 'https://app.clickup.com/settings/apps',
			'steps'    => array(
				__( 'In ClickUp open your settings, then ClickUp API.', 'openforms' ),
				__( 'Generate the personal API token (it begins with pk_) and copy it here.', 'openforms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'API token', 'openforms' ) ),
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
				'label'  => __( 'Add a task', 'openforms' ),
				'fields' => array(
					self::pick( 'team', __( 'Workspace', 'openforms' ), 'teams', array( 'required' => true ) ),
					self::pick( 'space', __( 'Space', 'openforms' ), 'spaces', array( 'required' => true, 'needs' => array( 'team' ) ) ),
					self::pick( 'list', __( 'List', 'openforms' ), 'lists', array( 'required' => true, 'needs' => array( 'space' ) ) ),
					self::subject(),
					self::message(),
					self::tag_names(),
					self::value( 'priority', __( 'Priority', 'openforms' ), 'pick', array( 'choices' => array( '' => __( 'None', 'openforms' ), '1' => __( 'Urgent', 'openforms' ), '2' => __( 'High', 'openforms' ), '3' => __( 'Normal', 'openforms' ), '4' => __( 'Low', 'openforms' ) ), 'default' => '' ) ),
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
