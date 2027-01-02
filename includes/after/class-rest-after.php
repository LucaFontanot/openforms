<?php
/**
 * Routes of the tab "After sending" and of the page of an entry.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Entries;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Media_Check;
use Liberonda\Forms\Rest;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Submission;
use Liberonda\Forms\Upload_Store;

defined( 'ABSPATH' ) || exit;

/**
 * All for people of the site; visitors have signed links instead.
 *
 * @internal
 */
class Rest_After {

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** Register the routes. */
	public static function routes() {
		$manage = 'liberonda_forms_manage_forms';
		$read   = 'liberonda_forms_read_entries';
		$files  = static function () {
			return current_user_can( 'liberonda_forms_manage_forms' ) && current_user_can( 'upload_files' );
		};
		Rest::route( '/admin/after/file', 'POST', array( self::class, 'file' ), $files );
		Rest::route( '/admin/after/vault', 'GET', array( self::class, 'vault' ), $manage );
		Rest::route( '/admin/after/preview', 'POST', array( self::class, 'preview' ), $manage );
		Rest::route( '/admin/after/font', 'POST', array( self::class, 'font' ), 'liberonda_forms_manage_settings' );
		Rest::route( '/admin/entries/(?P<id>\d+)/decide', 'POST', array( self::class, 'decide' ), $read );
		Rest::route( '/admin/entries/(?P<id>\d+)/download', 'POST', array( self::class, 'download' ), $read );
	}

	/** POST after/file: a private file for the downloads. */
	public static function file( \WP_REST_Request $request ) {
		$files = $request->get_file_params();
		return empty( $files['file'] ) || ! is_string( $files['file']['name'] ) ? Rest::error( 'liberonda_forms_upload', __( 'The file did not arrive. Try again.', 'liberonda-forms' ) ) : Vault::receive( $files['file'] );
	}

	/**
	 * GET after/vault: whether the web server keeps a private folder closed. With of=answers the
	 * folder is that of the files visitors send.
	 */
	public static function vault( \WP_REST_Request $request ) {
		$dir = 'answers' === $request['of'] ? Upload_Store::folder() : '';
		return array(
			'exposed' => Vault::exposed( $dir ),
			'folder'  => (string) wp_parse_url( Vault::address( '' !== $dir ? $dir : Vault::dir() ), PHP_URL_PATH ) . '/',
		);
	}

	/** POST after/preview: { doc, lang, form }, the PDF with sample answers. The form as saved may hold pictures its editor cannot open. */
	public static function preview( \WP_REST_Request $request ) {
		if ( ! is_array( $request['doc'] ) ) {
			return Rest::error( 'liberonda_forms_doc', __( 'The form is missing.', 'liberonda-forms' ) );
		}
		$form = is_numeric( $request['form'] ) ? Forms::get( (int) $request['form'] ) : null;
		$doc  = Media_Check::without( Schema::sanitize( $request['doc'] ), $form ? $form['doc'] : null );
		$lang = is_string( $request['lang'] ) && preg_match( '/^[A-Za-z_-]{2,20}$/D', $request['lang'] ) ? $request['lang'] : get_locale();
		try {
			$bytes = Languages::in(
				$lang,
				static function () use ( $doc, $lang ) {
					return Pdf_Document::make( Schema::localize( $doc, $lang ), Screen::sample( $doc, $lang ), $lang );
				}
			);
		} catch ( \Throwable $e ) {
			Submission::log( $e );
			return Rest::error( 'liberonda_forms_pdf', __( 'The document could not be made.', 'liberonda-forms' ) . ' ' . $e->getMessage(), 500 );
		}
		return array( 'pdf' => base64_encode( $bytes ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- bytes inside JSON.
	}

	/** POST after/font: { name }. */
	public static function font( \WP_REST_Request $request ) {
		$done = Pdf_Fonts::fetch( $request['name'] );
		return is_wp_error( $done ) ? $done : array( 'fonts' => Pdf_Fonts::more() );
	}

	/** POST entries/{id}/decide: { state }. */
	public static function decide( \WP_REST_Request $request ) {
		$state = in_array( $request['state'], array( 'approved', 'rejected' ), true ) ? $request['state'] : '';
		return '' !== $state && Approval::decide( (int) $request['id'], $state ) ? array( 'state' => $state ) : Rest::error( 'liberonda_forms_decide', __( 'Nothing changed: this entry was already dealt with, perhaps in another tab.', 'liberonda-forms' ), 409 );
	}

	/** POST entries/{id}/download: gives new days and sends the links again. */
	public static function download( \WP_REST_Request $request ) {
		$entry = Entries::get( (int) $request['id'] );
		$doc   = $entry ? Entries::doc( $entry ) : null;
		if ( ! $doc || ! After::active( $doc, 'download', $entry ) || ! Downloads::files( $doc, $entry ) ) {
			return Rest::error( 'liberonda_forms_download', __( 'This entry has no download.', 'liberonda-forms' ), 404 );
		}
		if ( Downloads::waiting( $doc, $entry ) ) {
			return Rest::error( 'liberonda_forms_download', __( 'The download still waits for a confirmation or for your approval.', 'liberonda-forms' ), 409 );
		}
		Downloads::renew( $entry );
		return array( 'sent' => (bool) Downloads::mail( $entry, $doc, true ) );
	}

	/** What the page of an entry shows of the parts. */
	public static function about( array $entry ) {
		$doc = Entries::doc( $entry );
		if ( ! $doc ) {
			return null;
		}
		$all   = State::get( $entry['id'] );
		$state = Approval::state( $entry['id'] );
		$files = array();
		$count = isset( $all['download']['count'] ) ? (array) $all['download']['count'] : array();
		$last  = array();
		foreach ( isset( $all['download']['log'] ) ? (array) $all['download']['log'] : array() as $row ) {
			$last[ $row[0] ] = $row[1];
		}
		foreach ( After::active( $doc, 'download', $entry ) ? Downloads::files( $doc, $entry ) : array() as $file ) {
			$files[] = array(
				'name'  => $file['name'],
				'count' => isset( $count[ $file['id'] ] ) ? (int) $count[ $file['id'] ] : 0,
				'last'  => isset( $last[ $file['id'] ] ) ? gmdate( 'Y-m-d H:i:s', (int) $last[ $file['id'] ] ) : '',
			);
		}
		$user = isset( $all['account']['id'] ) ? get_userdata( (int) $all['account']['id'] ) : false;
		$post = isset( $all['post'] ) ? get_post( (int) $all['post'] ) : null;
		$pdf  = Pdf::panel_doc( $entry );
		return array(
			'approval' => '' === $state && Approval::late( $entry ) ? 'pending' : $state,
			'failed'   => (bool) State::failures( $entry['id'] ),
			'files'    => $files,
			'waiting'  => $files ? Downloads::waiting( $doc, $entry ) : '',
			'limit'    => $files ? $doc['settings']['download']['limit'] : 0,
			'pdf'      => $pdf && After::fits( $pdf['settings']['pdf']['when'], $pdf, $entry ) ? add_query_arg(
				array(
					'action'   => 'liberonda_forms_pdf',
					'entry'    => (int) $entry['id'],
					'_wpnonce' => wp_create_nonce( 'liberonda_forms_pdf' ),
				),
				admin_url( 'admin-post.php' )
			) : '',
			'account'  => $user ? array(
				'name'   => $user->user_login,
				'status' => $all['account']['status'],
				'url'    => current_user_can( 'edit_user', $user->ID ) ? get_edit_user_link( $user->ID ) : '',
			) : null,
			'post'     => $post ? array(
				'title'  => get_the_title( $post ),
				'status' => $post->post_status,
				'url'    => (string) get_edit_post_link( $post->ID, 'raw' ),
			) : null,
		);
	}
}
