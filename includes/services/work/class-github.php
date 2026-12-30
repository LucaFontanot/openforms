<?php
/**
 * GitHub.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Work;

use OpenForms\Services\Delivery;
use OpenForms\Services\Service;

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
			'text'     => __( 'Opens an issue in a repository.', 'openforms' ),
			'link'     => 'https://github.com/settings/personal-access-tokens/new',
			'steps'    => array(
				__( 'Create a fine-grained personal access token.', 'openforms' ),
				__( 'Choose the repository and give the permission Issues: Read and write. Copy the token here.', 'openforms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::secret( __( 'Personal access token', 'openforms' ) ),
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
				'label'  => __( 'Open an issue', 'openforms' ),
				'fields' => array(
					self::value( 'repository', __( 'Repository', 'openforms' ), 'text', array( 'required' => true, 'source' => 'repositories', 'help' => __( 'As owner/name.', 'openforms' ) ) ),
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
			return self::no( __( 'A repository is written as owner/name.', 'openforms' ) );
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
