<?php
/**
 * Amazon S3.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Services\Storage;

use Liberonda\Forms\Services\Aws_Signature;
use Liberonda\Forms\Services\Delivery;
use Liberonda\Forms\Services\Files;
use Liberonda\Forms\Services\Service;
use Liberonda\Forms\Services\Stores_Files;

defined( 'ABSPATH' ) || exit;

/**
 * Amazon S3.
 *
 * @internal
 */
class S3 extends Service {

	use Stores_Files;

	const ID = 's3';

	public function about(): array {
		return array(
			'name'     => 'Amazon S3',
			'category' => 'storage',
			'text'     => __( 'Saves files in Amazon S3 or in any storage that speaks its language: Cloudflare R2, Backblaze B2, Wasabi, MinIO, DigitalOcean Spaces.', 'liberonda-forms' ),
			'link'     => 'https://console.aws.amazon.com/iam/',
			'steps'    => array(
				__( 'Create a bucket. Keep it closed to the public.', 'liberonda-forms' ),
				__( 'Create an access key that may only write to this bucket (s3:PutObject), and copy its two parts here.', 'liberonda-forms' ),
				__( 'For a storage other than Amazon also enter its endpoint, such as https://ACCOUNT.r2.cloudflarestorage.com, and the region it names.', 'liberonda-forms' ),
			),
		);
	}

	public function keys(): array {
		return array(
			self::setting( 'access_key', __( 'Access key ID', 'liberonda-forms' ), array( 'required' => true ) ),
			array( 'stays' => true ) + self::secret( __( 'Secret access key', 'liberonda-forms' ), 'secret_key' ),
			self::setting( 'bucket', __( 'Bucket', 'liberonda-forms' ), array( 'required' => true ) ),
			self::setting(
				'region',
				__( 'Region', 'liberonda-forms' ),
				array(
					'required' => true,
					'default'  => 'eu-central-1',
					'help'     => __( 'For Cloudflare R2: auto.', 'liberonda-forms' ),
				)
			),
			self::setting( 'endpoint', __( 'Endpoint', 'liberonda-forms' ), array( 'help' => __( 'Leave empty for Amazon.', 'liberonda-forms' ) ) ),
		);
	}

	/** Address of the bucket. */
	protected function base(): string {
		$bucket   = rawurlencode( trim( $this->key( 'bucket' ) ) );
		$endpoint = untrailingslashit( trim( $this->key( 'endpoint' ) ) );
		if ( '' !== $endpoint ) {
			return "$endpoint/$bucket";
		}
		$region = preg_replace( '/[^a-z0-9-]/', '', $this->key( 'region' ) );
		// The certificate of Amazon does not cover names with dots.
		return strpos( $bucket, '.' ) ? "https://s3.$region.amazonaws.com/$bucket" : "https://$bucket.s3.$region.amazonaws.com"; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- the storage of the owner, asked by the server.
	}

	/** Writes a small file: a key that may only write cannot do anything else. */
	public function test() {
		$answer = $this->store( 'liberonda-forms-test.txt', 'Liberonda Forms', 'text/plain' );
		/* translators: %s: name of a bucket. */
		return is_wp_error( $answer ) ? $answer : sprintf( __( 'Bucket %s, a small test file was saved', 'liberonda-forms' ), $this->key( 'bucket' ) );
	}

	protected function place(): array {
		return array(
			self::value( 'folder', __( 'Folder', 'liberonda-forms' ), 'text', array( 'default' => '{form:title}', 'help' => __( 'Folders are parted by / and made when they are missing.', 'liberonda-forms' ) ) ),
		);
	}

	protected function put( $name, $bytes, $type, Delivery $d ) {
		return $this->store( implode( '/', array_map( 'rawurlencode', array_merge( Files::folders( $d->get( 'folder' ) ), array( $name ) ) ) ), $bytes, $type );
	}

	private function store( $path, $bytes, $type ) {
		$url = $this->base() . '/' . $path;
		if ( 0 !== strpos( $url, 'https://' ) ) {
			return self::no( __( 'The endpoint must begin with https://.', 'liberonda-forms' ) );
		}
		$who = array(
			'key'     => trim( $this->key( 'access_key' ) ),
			'secret'  => trim( $this->key( 'secret_key' ) ),
			'region'  => trim( $this->key( 'region' ) ),
			'service' => 's3',
		);
		return $this->call(
			'PUT',
			$url,
			array(
				'body'    => $bytes,
				'timeout' => 60,
				'headers' => Aws_Signature::headers( 'PUT', $url, $bytes, $who, array( 'content-type' => $type ) ),
			)
		);
	}
}
