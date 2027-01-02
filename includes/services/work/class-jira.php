<?php
/**
 * Jira.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Work;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Http;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Jira.
 *
 * @internal
 */
class Jira extends Service {

	const ID = 'jira';

	/**
	 * How the addresses of accounts end.
	 *
	 * https://support.atlassian.com/organization-administration/docs/ip-addresses-and-domains-for-atlassian-cloud-products/
	 * names them all, the government cloud too. Sites of the Isolated Cloud have a name of their own: they need
	 * the filter liberonda_forms_service_hosts.
	 */
	const HOSTS = array( 'atlassian.net', 'jira.com', 'atlassian-us-gov-mod.net', 'atlassian-us-gov-mod.com' );

	public function about(): array {
		return array(
			'name'     => 'Jira',
			'category' => 'work',
			'text'     => __( 'Creates an issue in a project of Jira Cloud.', 'liberonda-forms' ),
			'link'     => 'https://id.atlassian.com/manage-profile/security/api-tokens',
			'steps'    => array(
				__( 'On the page of API tokens choose Create API token and copy it here.', 'liberonda-forms' ),
				__( 'Enter the address of your site, such as example.atlassian.net, and the e-mail address of the account the token belongs to.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'site', __( 'Address of the site', 'liberonda-forms' ), array( 'required' => true, 'placeholder' => 'example.atlassian.net', 'hosts' => self::HOSTS ) ),
			self::setting( 'user', __( 'E-mail address of the account', 'liberonda-forms' ), array( 'required' => true ) ),
			self::secret( __( 'API token', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return $this->server( 'site' ) . '/rest/api/3';
	}

	protected function auth(): array {
		return array( 'Authorization' => Http::basic( trim( $this->key( 'user' ) ), $this->key( 'api_key' ) ) );
	}

	public function test() {
		return self::account( $this->get( '/myself' ), 'displayName', 'emailAddress' );
	}

	public function actions(): array {
		return array(
			'issue' => array(
				'label'  => __( 'Create an issue', 'liberonda-forms' ),
				'fields' => array(
					self::pick( 'project', __( 'Project', 'liberonda-forms' ), 'projects', array( 'required' => true ) ),
					self::pick( 'type', _x( 'Type', 'kind of issue in Jira', 'liberonda-forms' ), 'types', array( 'required' => true, 'needs' => array( 'project' ) ) ),
					self::subject(),
					self::message(),
					self::tag_names(),
				),
			),
		);
	}

	public function choices( $source, array $values ) {
		if ( 'projects' === $source ) {
			return self::options( self::at( $this->get( '/project/search', array( 'maxResults' => 100 ) ), 'values' ), 'id', 'name' );
		}
		return empty( $values['project'] ) ? array() : self::options(
			self::at( $this->get( '/issue/createmeta/' . rawurlencode( $values['project'] ) . '/issuetypes' ), 'issueTypes' ),
			'id',
			'name',
			static function ( $type ) {
				return ! empty( $type['subtask'] );
			}
		);
	}

	public function send( Delivery $d ) {
		$paragraphs = array();
		foreach ( array_filter( explode( "\n", $d->get( 'message' ) ), 'strlen' ) as $line ) {
			$paragraphs[] = array(
				'type'    => 'paragraph',
				'content' => array(
					array(
						'type' => 'text',
						'text' => $line,
					),
				),
			);
		}
		$fields = array(
			'project'     => array( 'id' => $d->get( 'project' ) ),
			'issuetype'   => array( 'id' => $d->get( 'type' ) ),
			// Jira allows one line of 255 letters.
			'summary'     => Entries::cut( $d->get( 'subject' ), 250 ),
			'description' => array(
				'type'    => 'doc',
				'version' => 1,
				'content' => $paragraphs,
			),
		);
		if ( $d->many( 'tags' ) ) {
			$fields['labels'] = array_map(
				static function ( $tag ) {
					return (string) preg_replace( '/\s+/u', '-', $tag );
				},
				$d->many( 'tags' )
			);
		}
		return self::done( $this->call( 'POST', '/issue', array( 'json' => array( 'fields' => $fields ) ) ) );
	}
}
