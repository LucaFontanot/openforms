<?php
/**
 * Dropbox.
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
 * Dropbox.
 *
 * @internal
 */
class Dropbox extends OAuth {

	use Stores_Files;

	const ID = 'dropbox';

	public function about(): array {
		return array(
			'name'     => 'Dropbox',
			'category' => 'storage',
			'text'     => __( 'Saves files and entries in your Dropbox.', 'liberonda-forms' ),
			'link'     => 'https://www.dropbox.com/developers/apps',
			'steps'    => array(
				__( 'In the App Console of Dropbox create an app with scoped access and the access type "App folder".', 'liberonda-forms' ),
				__( 'Under Permissions tick files.content.write and account_info.read, and submit.', 'liberonda-forms' ),
				__( 'Under Settings add the redirect address shown here, then copy the App key and the App secret.', 'liberonda-forms' ),
				__( 'Save, then sign in below.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return self::app_keys( __( 'App key', 'liberonda-forms' ), __( 'App secret', 'liberonda-forms' ) );
	}

	protected function oauth(): array {
		return array(
			'authorize' => 'https://www.dropbox.com/oauth2/authorize',
			'token'     => 'https://api.dropboxapi.com/oauth2/token',
			'extra'     => array( 'token_access_type' => 'offline' ),
		);
	}

	public function test() {
		// The method takes no arguments, and Dropbox wants to see just that.
		return self::account( self::data_of( $this->call( 'POST', 'https://api.dropboxapi.com/2/users/get_current_account', array( 'json' => 'null' ) ) ), 'name.display_name', 'email' );
	}

	private static function data_of( $answer ) {
		return is_wp_error( $answer ) ? $answer : $answer['data'];
	}

	protected function place(): array {
		return array(
			self::value( 'folder', __( 'Folder', 'liberonda-forms' ), 'text', array( 'default' => '/{form:title}', 'help' => __( 'Folders are parted by / and made when they are missing.', 'liberonda-forms' ) ) ),
		);
	}

	protected function put( $name, $bytes, $type, Delivery $d ) {
		$path = '/' . implode( '/', array_merge( Files::folders( $d->get( 'folder' ) ), array( $name ) ) );
		return $this->call(
			'POST',
			'https://content.dropboxapi.com/2/files/upload',
			array(
				'body'    => $bytes,
				'timeout' => 60,
				'headers' => array(
					'Content-Type'    => 'application/octet-stream',
					// JSON in a header: everything beyond ASCII is escaped.
					'Dropbox-API-Arg' => str_replace(
						"\x7f",
						'\\u007f',
						wp_json_encode(
							array(
								'path'       => $path,
								'mode'       => 'add',
								'autorename' => true,
							),
							JSON_UNESCAPED_SLASHES
						)
					),
				),
			)
		);
	}
}
