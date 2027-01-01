<?php
/**
 * Drafts in the export and the erasure of personal data.
 *
 * @package OpenForms
 */

namespace OpenForms\Drafts;

use OpenForms\Answers;
use OpenForms\Entries;
use OpenForms\Forms;
use OpenForms\Languages;
use OpenForms\Merge_Tags;
use OpenForms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * A person is found by the address written in the form, or by the one the link went to.
 *
 * @internal
 */
class Personal {

	const PAGE = 50;

	/** Add hooks. */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		add_action( 'admin_init', array( self::class, 'policy' ) );
	}

	/** Register the exporter. */
	public static function exporters( $list ) {
		$list['openforms-drafts'] = array(
			'exporter_friendly_name' => __( 'OpenForms answers not sent yet', 'openforms' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $list;
	}

	/** Register the eraser. */
	public static function erasers( $list ) {
		$list['openforms-drafts'] = array(
			'eraser_friendly_name' => __( 'OpenForms answers not sent yet', 'openforms' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $list;
	}

	/** The document a draft was written with, or the form of today. */
	public static function doc( array $row ): array {
		$doc = Entries::doc( $row );
		return $doc ? $doc : array();
	}

	/**
	 * The answers of a draft as an entry would hold them, half written ones included.
	 *
	 * @return array { doc in the language of the draft, answers by key }.
	 */
	public static function read( array $row ): array {
		$doc = self::doc( $row );
		if ( ! $doc ) {
			return array( array(), array() );
		}
		return Languages::in(
			$row['lang'],
			static function () use ( $row, $doc ) {
				$local = Schema::localize( $doc, $row['lang'] );
				$found = Answers::read( $local, array( 'opf' => $row['data']['opf'] ), $row['lang'] );
				// An unreadable number is marked "!text".
				$data = array_map(
					static function ( $value ) {
						return is_string( $value ) && '' !== $value && '!' === $value[0] ? substr( $value, 1 ) : $value;
					},
					array_diff_key( $found[0], $found[2] )
				);
				return array( $local, $data );
			}
		);
	}

	/** One page of the drafts of an address. */
	public static function export( $email, $page = 1 ) {
		$rows = Store::of_person( Entries::email_hash( $email ), self::PAGE, ( max( 1, (int) $page ) - 1 ) * self::PAGE );
		$data = array();
		foreach ( $rows as $row ) {
			list( $doc, $answers ) = self::read( $row );

			$form  = Forms::get( $row['form_id'] );
			$items = array(
				array(
					'name'  => __( 'Form', 'openforms' ),
					'value' => $form ? $form['title'] : (string) $row['form_id'],
				),
				array(
					'name'  => __( 'Date (UTC)', 'openforms' ),
					'value' => $row['updated_at'],
				),
				array(
					'name'  => __( 'Deleted after (UTC)', 'openforms' ),
					'value' => $row['expires_at'],
				),
			);
			if ( '' !== $row['data']['to'] ) {
				$items[] = array(
					'name'  => __( 'The link was sent to', 'openforms' ),
					'value' => $row['data']['to'],
				);
			}
			$entry = array(
				'data' => $answers,
				'lang' => $row['lang'],
			);
			foreach ( $doc ? Merge_Tags::rows( $doc, $entry, array( 'mask' => false ) ) : array() as $one ) {
				$items[] = array(
					'name'  => $one['label'],
					'value' => empty( $one['files'] ) ? $one['text'] : Merge_Tags::linked( $one['files'], 'html' ),
				);
			}
			$data[] = array(
				'group_id'    => 'openforms-drafts',
				'group_label' => __( 'Answers you have not sent yet', 'openforms' ),
				'item_id'     => 'openforms-draft-' . $row['id'],
				'data'        => $items,
			);
		}
		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE,
		);
	}

	/** Deletes one batch of the drafts of an address. */
	public static function erase( $email, $page = 1 ) {
		unset( $page ); // Deleted rows do not come back, so the first page is always the next.
		$rows    = Store::of_person( Entries::email_hash( $email ), self::PAGE );
		$removed = 0;
		foreach ( $rows as $row ) {
			$removed += Store::delete( $row ) ? 1 : 0;
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => $removed < count( $rows ),
			'messages'       => array(),
			'done'           => count( $rows ) < self::PAGE || 0 === $removed,
		);
	}

	/** Text offered to the privacy policy guide of WordPress. */
	public static function policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		// Always the same text: one that followed the settings of every form would tell the owner that
		// it changed each time, and would read them all on each page of the panel.
		$texts = array(
			__( 'Where a form offers it, what you write is kept in your own browser for some days, so that you find it again. It does not leave your device until you send the form.', 'openforms' ),
			__( 'If you save a form to continue later, your answers are kept on this site until you send the form, delete them or reach the day the page tells you. If you ask for the link by e-mail, we keep your address with them, and we may send you one reminder.', 'openforms' ),
			__( 'Some forms save what you write as you go, also if you do not send it, and we can read it. The form says so, or asks for your consent.', 'openforms' ),
			__( 'Passwords, signatures, payments and answers marked as sensitive are never kept this way.', 'openforms' ),
		);
		wp_add_privacy_policy_content( 'OpenForms: ' . __( 'answers not sent yet', 'openforms' ), wp_kses_post( '<p>' . implode( '</p><p>', $texts ) . '</p>' ) );
	}
}
