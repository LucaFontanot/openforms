<?php
/**
 * The answer to every file the PDF library asks for: no.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

defined( 'ABSPATH' ) || exit;

/**
 * Pictures are handed to the library as bytes. An address, of the web or of the disk, that got
 * into a document is never opened. Loaded only with the library.
 *
 * @internal
 */
class Pdf_Fetcher extends \LiberondaFormsLib\Mpdf\AssetFetcher implements \LiberondaFormsLib\Mpdf\Http\ClientInterface {

	/** Without the readers and the client of the library: there is nothing to read with. */
	public function __construct() {} // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod

	/** Nothing is read. */
	public function fetchDataFromPath( $path, $originalSrc = null ) { // phpcs:ignore WordPress.NamingConventions -- the interface of the library.
		throw new \LiberondaFormsLib\Mpdf\Exception\AssetFetchingException( 'Documents hold their own pictures.' );
	}

	/** Nothing is read from the disk. */
	public function fetchLocalContent( $path, $originalSrc ) { // phpcs:ignore WordPress.NamingConventions -- the class of the library.
		return $this->fetchDataFromPath( $path, $originalSrc );
	}

	/** Nothing is read from the web. */
	public function fetchRemoteContent( $path ) { // phpcs:ignore WordPress.NamingConventions -- the class of the library.
		return $this->fetchDataFromPath( $path );
	}

	/** Nothing is asked. */
	public function sendRequest( \LiberondaFormsLib\Psr\Http\Message\RequestInterface $request ) { // phpcs:ignore WordPress.NamingConventions -- the interface of the library.
		throw new \LiberondaFormsLib\Mpdf\Exception\AssetFetchingException( 'Documents make no requests.' );
	}
}
