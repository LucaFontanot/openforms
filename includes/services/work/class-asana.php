<?php
/**
 * Asana.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Work;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Asana.
 *
 * @internal
 */
class Asana extends Service {

	const ID = 'asana';

	public function about(): array {
		return array(
			'name'     => 'Asana',
			'category' => 'work',
			'text'     => __( 'Adds a task to a project.', 'liberonda-forms' ),
			'link'     => 'https://app.asana.com/0/my-apps',
			'steps'    => array(
				__( 'In Asana open the developer console and choose Create new token.', 'liberonda-forms' ),
				__( 'Copy the personal access token here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'Personal access token', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://app.asana.com/api/1.0';
	}

	protected function auth(): array {
		return array( 'Authorization' => 'Bearer ' . $this->key( 'api_key' ) );
	}

	public function test() {
		return self::account( $this->get( '/users/me' ), 'data.name', 'data.email' );
	}

	public function actions(): array {
		return array(
			'task' => array(
				'label'  => __( 'Add a task', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'workspace', __( 'Workspace', 'liberonda-forms' ), 'workspaces', array( 'required' => true ) ),
					self::pick( 'project', __( 'Project', 'liberonda-forms' ), 'projects', array( 'required' => true, 'needs' => array( 'workspace' ) ) ),
					self::pick( 'section', __( 'Section', 'liberonda-forms' ), 'sections', array( 'needs' => array( 'project' ) ) ),
					self::pick( 'assignee', __( 'Assigned to', 'liberonda-forms' ), 'users', array( 'needs' => array( 'workspace' ) ) ),
					self::subject(),
					self::message(),
					self::value( 'due', __( 'Days until it is due', 'liberonda-forms' ), 'text', array( 'help' => __( 'Empty: no date.', 'liberonda-forms' ) ) ),
				),
			),
		);
	}

	public function choices( $source, array $values ) {
		$paths = array(
			'workspaces' => array( '/workspaces', '', '' ),
			'projects'   => array( '/projects', 'workspace', 'workspace' ),
			'users'      => array( '/users', 'workspace', 'workspace' ),
			'sections'   => array( '/projects/%s/sections', '', 'project' ),
		);
		if ( ! isset( $paths[ $source ] ) ) {
			return array();
		}
		list( $path, $filter, $needs ) = $paths[ $source ];
		if ( $needs && empty( $values[ $needs ] ) ) {
			return array();
		}
		$query = array( 'limit' => 100 );
		if ( $filter ) {
			$query[ $filter ] = $values[ $needs ];
		}
		if ( 'projects' === $source ) {
			$query['archived'] = 'false';
		}
		return self::options( self::at( $this->get( $needs ? sprintf( $path, rawurlencode( $values[ $needs ] ) ) : $path, $query ), 'data' ), 'gid', 'name' );
	}

	public function send( Delivery $d ) {
		$task = array(
			'name'  => $d->get( 'subject' ),
			'notes' => $d->get( 'message' ),
		);
		if ( '' !== $d->get( 'section' ) ) {
			$task['memberships'] = array(
				array(
					'project' => $d->get( 'project' ),
					'section' => $d->get( 'section' ),
				),
			);
		} else {
			$task['projects'] = array( $d->get( 'project' ) );
		}
		if ( '' !== $d->get( 'assignee' ) ) {
			$task['assignee'] = $d->get( 'assignee' );
		}
		if ( is_numeric( $d->get( 'due' ) ) ) {
			$task['due_on'] = wp_date( 'Y-m-d', time() + (int) $d->get( 'due' ) * DAY_IN_SECONDS );
		}
		return self::done( $this->call( 'POST', '/tasks', array( 'json' => array( 'data' => $task ) ) ) );
	}
}
