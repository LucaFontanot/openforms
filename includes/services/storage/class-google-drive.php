<?php
/**
 * Google Drive.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Storage;

use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Google;
use Liberonda\Forms\Services\Stores_Files;

defined( 'ABSPATH' ) || exit;

/**
 * Google Drive.
 *
 * @internal
 */
class Google_Drive extends Google {

	use Stores_Files;

	const ID = 'google-drive';

	public function about(): array {
		return array(
			'name'     => 'Google Drive',
			'category' => 'storage',
			'text'     => __( 'Saves files and entries in a folder of a shared drive.', 'liberonda-forms' ),
			'link'     => 'https://console.cloud.google.com/iam-admin/serviceaccounts',
			'steps'    => self::steps( 'Google Drive API', __( 'In Google Drive open the shared drive, choose Manage members and add the address of the service account as Contributor. Folders of a normal "My Drive" do not work: Google gives these accounts no space of their own.', 'liberonda-forms' ) ),
		);
	}

	protected function scope(): string {
		return 'https://www.googleapis.com/auth/drive';
	}

	protected function place(): array {
		return array(
			self::value( 'folder', __( 'Folder', 'liberonda-forms' ), 'text', array( 'required' => true, 'plain' => true, 'help' => __( 'Open the folder in the browser and paste its address.', 'liberonda-forms' ) ) ),
		);
	}

	/** In two steps: first the name, then the content, which may be of any size. */
	protected function put( $name, $bytes, $type, Delivery $d ) {
		$start = $this->shared(
			$this->call(
				'POST',
				'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&supportsAllDrives=true',
				array(
					'json'    => array(
						'name'    => $name,
						'parents' => array( self::id_of( $d->get( 'folder' ) ) ),
					),
					'headers' => array( 'X-Upload-Content-Type' => $type ),
				)
			)
		);
		if ( is_wp_error( $start ) ) {
			return $start;
		}
		if ( empty( $start['headers']['location'] ) ) {
			return self::incomplete();
		}
		$url = (string) $start['headers']['location'];
		if ( 0 !== strpos( $url, 'https://www.googleapis.com/' ) ) {
			return self::no( __( 'Google gave no address for the file.', 'liberonda-forms' ) );
		}
		return $this->shared(
			$this->call(
				'PUT',
				$url,
				array(
					'body'    => $bytes,
					'headers' => array( 'Content-Type' => $type ),
					'timeout' => 60,
				)
			)
		);
	}
}
