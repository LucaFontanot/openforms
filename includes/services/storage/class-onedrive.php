<?php
/**
 * OneDrive.
 *
 * @package OpenForms
 */

namespace OpenForms\Services\Storage;

use OpenForms\Services\Delivery;
use OpenForms\Services\Files;
use OpenForms\Services\OAuth;
use OpenForms\Services\Stores_Files;

defined( 'ABSPATH' ) || exit;

/**
 * OneDrive.
 *
 * @internal
 */
class Onedrive extends OAuth {

	use Stores_Files;

	const ID = 'onedrive';

	public function about(): array {
		return array(
			'name'     => 'OneDrive',
			'category' => 'storage',
			'text'     => __( 'Saves files and entries in OneDrive, personal or of a company.', 'openforms' ),
			'link'     => 'https://entra.microsoft.com/#view/Microsoft_AAD_RegisteredApps/ApplicationsListBlade',
			'steps'    => array(
				__( 'In the Microsoft Entra admin center open App registrations and choose New registration.', 'openforms' ),
				__( 'As the redirect address, of the type Web, enter the address shown here.', 'openforms' ),
				__( 'Under API permissions add the delegated permissions Files.ReadWrite and User.Read of Microsoft Graph.', 'openforms' ),
				__( 'Copy the Application (client) ID, and under Certificates & secrets make a client secret and copy its value.', 'openforms' ),
				__( 'Save, then sign in below.', 'openforms' ),
			),
		);
	}

	public function keys(): array {
		return array_merge(
			self::app_keys( __( 'Application (client) ID', 'openforms' ) ),
			array(
				self::setting(
					'tenant',
					__( 'Directory (tenant) ID', 'openforms' ),
					array(
						'default' => 'common',
						'help'    => __( 'Leave "common" unless the app is only for one organisation.', 'openforms' ),
					)
				),
			)
		);
	}

	protected function oauth(): array {
		$tenant = preg_replace( '/[^A-Za-z0-9.-]/', '', (string) $this->key( 'tenant' ) );
		$start  = 'https://login.microsoftonline.com/' . ( '' !== $tenant ? $tenant : 'common' ) . '/oauth2/v2.0/';
		return array(
			'authorize' => $start . 'authorize',
			'token'     => $start . 'token',
			'scope'     => 'offline_access User.Read Files.ReadWrite',
		);
	}

	protected function base(): string {
		return 'https://graph.microsoft.com/v1.0';
	}

	public function test() {
		return self::account( $this->get( '/me' ), 'userPrincipalName', 'displayName' );
	}

	protected function place(): array {
		return array(
			self::value( 'folder', __( 'Folder', 'openforms' ), 'text', array( 'default' => 'OpenForms/{form:title}', 'help' => __( 'Folders are parted by / and made when they are missing.', 'openforms' ) ) ),
		);
	}

	protected function put( $name, $bytes, $type, Delivery $d ) {
		$path = implode( '/', array_map( 'rawurlencode', array_merge( Files::folders( $d->get( 'folder' ) ), array( $name ) ) ) );
		return $this->call(
			'PUT',
			"/me/drive/root:/$path:/content?@microsoft.graph.conflictBehavior=rename",
			array(
				'body'    => $bytes,
				'timeout' => 60,
				'headers' => array( 'Content-Type' => $type ),
			)
		);
	}
}
