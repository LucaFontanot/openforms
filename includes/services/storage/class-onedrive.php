<?php
/**
 * OneDrive.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Storage;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Files;
use Liberonda\Forms\Services\OAuth;
use Liberonda\Forms\Services\Stores_Files;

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
			'text'     => __( 'Saves files and entries in OneDrive, personal or of a company.', 'liberonda-forms' ),
			'link'     => 'https://entra.microsoft.com/#view/Microsoft_AAD_RegisteredApps/ApplicationsListBlade',
			'steps'    => array(
				__( 'In the Microsoft Entra admin center open App registrations and choose New registration.', 'liberonda-forms' ),
				__( 'As the redirect address, of the type Web, enter the address shown here.', 'liberonda-forms' ),
				__( 'Under API permissions add the delegated permissions Files.ReadWrite and User.Read of Microsoft Graph.', 'liberonda-forms' ),
				__( 'Copy the Application (client) ID, and under Certificates & secrets make a client secret and copy its value.', 'liberonda-forms' ),
				__( 'Save, then sign in below.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array_merge(
			self::app_keys( __( 'Application (client) ID', 'liberonda-forms' ) ),
			array(
				self::setting(
					'tenant',
					__( 'Directory (tenant) ID', 'liberonda-forms' ),
					array(
						'default' => 'common',
						'help'    => __( 'Leave "common" unless the app is only for one organisation.', 'liberonda-forms' ),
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
			self::value( 'folder', __( 'Folder', 'liberonda-forms' ), 'text', array( 'default' => 'Liberonda Forms/{form:title}', 'help' => __( 'Folders are parted by / and made when they are missing.', 'liberonda-forms' ) ) ),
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
