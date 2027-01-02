<?php
/**
 * Saving and continuing without JavaScript.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Drafts;

use Liberonda\Forms\After\Origin;
use Liberonda\Forms\Answers;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Hooks;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Submission_Page;
use Liberonda\Forms\Templates;
use Liberonda\Forms\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * The button of the form posts it to its own page with "liberonda_forms_draft": save answers with a page that
 * holds the link, mail sends that link, open shows the form again with the answers in it.
 *
 * @internal
 */
class Plain {

	/** What was opened in this request: form => { token, notes }. */
	private static $opened = array();

	/** Add hooks. */
	public static function init() {
		// Before the form itself is read.
		add_action( 'template_redirect', Hooks::safe( array( self::class, 'handle' ) ), 0 );
	}

	/** Token of the draft opened in this request, for the form to carry. */
	public static function token( $form_id ): string {
		return isset( self::$opened[ $form_id ] ) ? self::$opened[ $form_id ]['token'] : '';
	}

	/** What to say about it. */
	public static function notes( $form_id ): array {
		return isset( self::$opened[ $form_id ] ) ? self::$opened[ $form_id ]['notes'] : array();
	}

	/** Reads what was posted. */
	public static function handle() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- pages are cached, so there is no nonce; nothing happens in the name of a user.
		if ( ! isset( $_POST['liberonda_forms_draft'], $_POST['liberonda_forms_form'] ) || ! is_string( $_POST['liberonda_forms_draft'] ) || ! is_scalar( $_POST['liberonda_forms_form'] ) || isset( $_GET['liberonda_forms_preview'] ) ) {
			return;
		}
		$do = sanitize_key( $_POST['liberonda_forms_draft'] );
		if ( ! in_array( $do, array( 'save', 'mail', 'open' ), true ) ) {
			return;
		}
		$post    = wp_unslash( $_POST );
		$form_id = absint( $post['liberonda_forms_form'] );
		// It is not a message: nothing else may read it as one.
		unset( $_POST['liberonda_forms_form'] );
		nocache_headers();
		$doc  = Forms::published( $form_id );
		$lang = $doc ? Languages::pick( $doc, isset( $post['liberonda_forms_lang'] ) && is_string( $post['liberonda_forms_lang'] ) ? $post['liberonda_forms_lang'] : '' ) : get_locale();
		if ( 'open' === $do ) {
			self::open( $form_id, $doc, $post, $lang );
			return;
		}
		// Another site can post here with the cookies of a member.
		if ( ! Origin::own() && get_current_user_id() ) {
			wp_set_current_user( 0 );
		}
		if ( 'save' === $do ) {
			$post = Uploads::receive( $form_id, $post, $_FILES );
		}
		// phpcs:enable
		$page = Languages::in(
			$lang,
			static function () use ( $do, $form_id, $post, $lang ) {
				return 'save' === $do ? self::saved( $form_id, $post, $lang ) : self::mailed( $form_id, $post, $lang );
			}
		);
		header( 'Cache-Control: no-store, private, max-age=0' );
		header( 'Referrer-Policy: same-origin' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=UTF-8' );
		status_header( $page['status'] );
		echo $page['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes.
		exit;
	}

	/** The form with the answers of a link that was pasted in it. */
	private static function open( $form_id, $doc, array $post, $lang ) {
		$token = isset( $post['liberonda_forms_draft_token'] ) && is_string( $post['liberonda_forms_draft_token'] ) ? $post['liberonda_forms_draft_token'] : '';
		if ( isset( $post['liberonda_forms_draft_link'] ) && is_string( $post['liberonda_forms_draft_link'] ) && preg_match( '/([0-9a-f]{64})\s*$/D', $post['liberonda_forms_draft_link'], $found ) ) {
			$token = $found[1];
		}
		$done = $doc ? Saving::open( $form_id, $token, $lang ) : Saving::lost();
		if ( is_wp_error( $done ) ) {
			// The words of the visitor are still in the request, and stay in the form.
			$answers = $doc ? Kept::answers( $doc, isset( $post['liberonda_forms'] ) ? $post['liberonda_forms'] : array() ) : array();
			$told    = Languages::in(
				$lang,
				static function () use ( $token ) {
					return Store::is_token( $token ) ? Saving::lost()->get_error_message() : __( 'This is not a link to saved answers. Paste all of it.', 'liberonda-forms' );
				}
			);

			self::$opened[ $form_id ] = array(
				'token' => '',
				'notes' => array( $told ),
			);
		} else {
			$answers = $done['answers'];
			$told    = Languages::in(
				$lang,
				static function () use ( $doc, $lang ) {
					$never = Kept::forgotten( Schema::localize( $doc, $lang ) );
					/* translators: %s: names of fields. */
					return array_merge( array( __( 'Your answers are back.', 'liberonda-forms' ) ), $never ? array( sprintf( __( 'These are never kept, please fill them in again: %s.', 'liberonda-forms' ), implode( ', ', $never ) ) ) : array() );
				}
			);

			self::$opened[ $form_id ] = array(
				'token' => $token,
				'notes' => array_merge( $told, $done['notes'] ),
			);
		}
		if ( $doc ) {
			$read = Answers::read( Schema::localize( $doc, $lang ), array( 'liberonda_forms' => $answers ), $lang );
			Submission_Page::show(
				$form_id,
				array(
					'status' => 'draft',
					'values' => array_diff_key( $read[0], $read[2] ),
				)
			);
		}
	}

	/** Saves, and gives the page with the link. */
	private static function saved( $form_id, array $post, $lang ): array {
		$done = Saving::save( $form_id, $post, true );
		if ( is_wp_error( $done ) ) {
			return self::page( $form_id, $lang, array( 'text' => $done->get_error_message() ), $done->get_error_data()['status'] );
		}
		return self::page( $form_id, $lang, self::link( $done['row'], $done['token'] ) );
	}

	/** Sends the link, and gives the same page again. */
	private static function mailed( $form_id, array $post, $lang ): array {
		$token = isset( $post['liberonda_forms_draft_token'] ) ? $post['liberonda_forms_draft_token'] : '';
		$done  = Saving::mail( $form_id, $token, isset( $post['liberonda_forms_draft_email'] ) ? $post['liberonda_forms_draft_email'] : '' );
		$row   = Store::find( $token, $form_id );
		$said  = is_wp_error( $done ) ? $done->get_error_message() : Visitor::on_its_way();
		return self::page( $form_id, $lang, array( 'said' => $said ) + ( $row ? self::link( $row, $token ) : array() ), is_wp_error( $done ) ? $done->get_error_data()['status'] : 200 );
	}

	private static function link( array $row, $token ): array {
		$doc = Forms::published( $row['form_id'] );
		$set = Options::of( $doc ? $doc : array() );
		return array(
			'link'  => Saving::link( $row, $token ),
			'token' => $token,
			'until' => Saving::until( $row ),
			'back'  => $row['source_url'],
			'mail'  => $set['later'] && $set['later_mail'],
			'never' => $doc ? Kept::forgotten( Schema::localize( $doc, $row['lang'] ) ) : array(),
		);
	}

	/** Status and HTML of a page. */
	private static function page( $form_id, $lang, array $view, $status = 200 ): array {
		return array(
			'status' => $status,
			'html'   => Templates::render(
				'draft',
				$view + array(
					'form'  => $form_id,
					'text'  => '',
					'said'  => '',
					'link'  => '',
					'token' => '',
					'until' => '',
					'back'  => '',
					'mail'  => false,
					'never' => array(),
					'title' => empty( $view['link'] ) ? __( 'Your answers were not saved', 'liberonda-forms' ) : __( 'Your answers are saved', 'liberonda-forms' ),
					'site'  => wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ),
					'code'  => $lang,
					'lang'  => str_replace( '_', '-', $lang ),
					'rtl'   => (bool) Languages::is_rtl( $lang ),
				)
			),
		);
	}
}
