<?php
/**
 * Asana.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Work;

use OpenForms\Services\Delivery;
use OpenForms\Services\Service;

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
			'text'     => __( 'Adds a task to a project.', 'openforms' ),
			'link'     => 'https://app.asana.com/0/my-apps',
			'steps'    => array(
				__( 'In Asana open the developer console and choose Create new token.', 'openforms' ),
				__( 'Copy the personal access token here.', 'openforms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'Personal access token', 'openforms' ) ),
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
				'label'  => __( 'Add a task', 'openforms' ),
				'fields' => array(
					self::pick( 'workspace', __( 'Workspace', 'openforms' ), 'workspaces', array( 'required' => true ) ),
					self::pick( 'project', __( 'Project', 'openforms' ), 'projects', array( 'required' => true, 'needs' => array( 'workspace' ) ) ),
					self::pick( 'section', __( 'Section', 'openforms' ), 'sections', array( 'needs' => array( 'project' ) ) ),
					self::pick( 'assignee', __( 'Assigned to', 'openforms' ), 'users', array( 'needs' => array( 'workspace' ) ) ),
					self::subject(),
					self::message(),
					self::value( 'due', __( 'Days until it is due', 'openforms' ), 'text', array( 'help' => __( 'Empty: no date.', 'openforms' ) ) ),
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
