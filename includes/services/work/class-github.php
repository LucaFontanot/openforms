<?php
/**
 * GitHub.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Work;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Service;

defined( 'ABSPATH' ) || exit;

/**
 * GitHub.
 *
 * @internal
 */
class Github extends Service {

	const ID = 'github';

	public function about(): array {
		return array(
			'name'     => 'GitHub',
			'category' => 'work',
			'text'     => __( 'Opens an issue in a repository.', 'liberonda-forms' ),
			'link'     => 'https://github.com/settings/personal-access-tokens/new',
			'steps'    => array(
				__( 'Create a fine-grained personal access token.', 'liberonda-forms' ),
				__( 'Choose the repository and give the permission Issues: Read and write. Copy the token here.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'Personal access token', 'liberonda-forms' ) ),
		);
	}

	protected function base(): string {
		return 'https://api.github.com';
	}

	protected function auth(): array {
		return array(
		'Authorization'        => 'Bearer ' . $this->key( 'api_key' ),
		'Accept'               => 'application/vnd.github+json',
		'X-GitHub-Api-Version' => '2026-03-10',
	);
	}

	public function test() {
		return self::account( $this->get( '/user' ), 'login' );
	}

	public function actions(): array {
		return array(
			'issue' => array(
				'label'  => __( 'Open an issue', 'liberonda-forms' ),
				'fields' => array(
					self::value( 'repository', __( 'Repository', 'liberonda-forms' ), 'text', array( 'required' => true, 'source' => 'repositories', 'help' => __( 'As owner/name.', 'liberonda-forms' ) ) ),
					self::subject(),
					self::message(),
					self::tag_names(),
				),
			),
		);
	}

	public function choices( $source, array $values ) {
		return self::options(
			$this->get(
				'/user/repos',
				array(
					'per_page' => 100,
					'sort'     => 'pushed',
				)
			),
			'full_name',
			'full_name'
		);
	}

	public function send( Delivery $d ) {
		$name = preg_replace( '~^https?://github\.com/|\.git$|/$~', '', $d->get( 'repository' ) );
		if ( ! preg_match( '~^[\w.-]+/[\w.-]+$~D', $name ) ) {
			return self::no( __( 'A repository is written as owner/name.', 'liberonda-forms' ) );
		}
		$body = array_filter(
			array(
				'title'  => $d->get( 'subject' ),
				// An answer must not call people by writing @name.
				'body'   => preg_replace( '/@(?=\w)/', "@\u{200B}", $d->get( 'message' ) ),
				'labels' => $d->many( 'tags' ),
			)
		);
		return self::done( $this->call( 'POST', "/repos/$name/issues", array( 'json' => $body ) ) );
	}
}
