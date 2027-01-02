<?php
/**
 * Answers that are not sent yet: kept in the browser, saved to continue later, seen by the owner.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Drafts\Clock;
use Liberonda\Forms\Drafts\Letters;
use Liberonda\Forms\Drafts\Options;
use Liberonda\Forms\Drafts\Panel;
use Liberonda\Forms\Drafts\Personal;
use Liberonda\Forms\Drafts\Plain;
use Liberonda\Forms\Drafts\Store;
use Liberonda\Forms\Drafts\View;
use Liberonda\Forms\Drafts\Visitor;

defined( 'ABSPATH' ) || exit;

/**
 * Everything is off until the owner of a form switches it on, each part by itself. Passwords,
 * signatures, payments and fields marked as sensitive are never kept, neither here nor in the
 * browser.
 */
class Drafts {

	/** Add hooks. */
	public static function init() {
		Form_Parts::add( Options::NAME, array( Options::class, 'clean' ), array( Options::class, 'texts' ) );
		Visitor::init();
		Plain::init();
		Panel::init();
		Letters::init();
		Clock::init();
		Personal::init();
		add_action( 'liberonda_forms_form_deleted', array( Store::class, 'forget_form' ) );
	}

	/** Whether a form keeps anything at all. */
	public static function active( array $doc ): bool {
		$set = Options::of( $doc );
		return $set['browser'] || $set['later'] || $set['unfinished'];
	}

	/** Names of the style sheets a form needs. */
	public static function styles( array $doc ): array {
		return self::active( $doc ) ? array( 'drafts' ) : array();
	}

	/** What stands under the buttons of a form. */
	public static function after_buttons( array $form ): string {
		return View::after_buttons( $form );
	}

	/** What the page says above a form that was opened again without JavaScript. */
	public static function note( array $form ): string {
		return View::note( $form );
	}

	/** What the script needs to know, under the name "drafts"; empty when nothing is on. */
	public static function page_data( array $form ): array {
		return View::page_data( $form );
	}

	/** The words used where the owner wrote none, for the panel. */
	public static function panel_data() {
		return array( 'words' => Options::words() );
	}

	/** Problems shown with the others of the form. */
	public static function issues( array $doc, callable $add ) {
		Options::issues( $doc, $add );
	}

	/**
	 * The form was sent: what was kept of it goes, and nobody is reminded of it.
	 *
	 * @param array $entry Entry.
	 * @param array $doc   Document.
	 * @param array $post  The request, untrusted.
	 * @param array $meta  As in Submission::process().
	 */
	public static function finished( array $entry, array $doc, array $post, array $meta ) {
		unset( $doc, $meta );
		$form_id = (int) $entry['form_id'];
		$row     = isset( $post['liberonda_forms_draft_token'] ) ? Store::find( $post['liberonda_forms_draft_token'], $form_id ) : null;
		if ( $row ) {
			Store::delete( $row );
		}
		if ( ! empty( $entry['email_hash'] ) ) {
			Store::calm( $form_id, $entry['email_hash'] );
		}
	}
}
