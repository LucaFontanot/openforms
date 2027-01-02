<?php
/**
 * What the page of a form shows and knows about drafts.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Drafts;

use Liberonda\Forms\Drafts;

defined( 'ABSPATH' ) || exit;

/**
 * Pages are cached: nothing here is about one visitor, apart from the page made after a post.
 *
 * @internal
 */
class View {

	/** The button, the note to the visitor and, without JavaScript, the box for a saved link. */
	public static function after_buttons( array $form ): string {
		$set = Options::of( $form['doc'] );
		if ( ! Drafts::active( $form['doc'] ) ) {
			return '';
		}
		$dom  = esc_attr( $form['dom'] );
		$html = '<input type="hidden" name="liberonda_forms_draft_token" value="' . esc_attr( Plain::token( $form['id'] ) ) . '" form="' . $dom . '">';
		if ( $set['later'] ) {
			$html .= '<p class="lbf-draft-line"><button type="submit" class="lbf-draft-save" name="liberonda_forms_draft" value="save" formnovalidate form="' . $dom . '">' . esc_html( Options::say( $set, 'button' ) ) . '</button></p>';
		}
		if ( $set['unfinished'] && '' === $set['consent_field'] ) {
			$html .= '<p class="lbf-draft-note">' . esc_html( Options::say( $set, 'note' ) ) . '</p>';
		}
		if ( $set['later'] && ! $form['preview'] ) {
			$html .= '<noscript><div class="lbf-draft-back"><label>' . esc_html__( 'Did you save your answers before? Paste the link here to continue.', 'liberonda-forms' )
				. ' <input type="text" name="liberonda_forms_draft_link" autocomplete="off" form="' . $dom . '"></label> '
				. '<button type="submit" name="liberonda_forms_draft" value="open" formnovalidate form="' . $dom . '">' . esc_html__( 'Continue', 'liberonda-forms' ) . '</button></div></noscript>';
		}
		return '<div class="lbf-draft" data-lbf-draft data-lbf-form="' . $dom . '">' . $html . '</div>';
	}

	/** What is said above the form after a saved link was pasted in it. */
	public static function note( array $form ): string {
		$html = '';
		foreach ( Plain::notes( $form['id'] ) as $line ) {
			$html .= '<p class="lbf-draft-said">' . esc_html( $line ) . '</p>';
		}
		return '' === $html ? '' : '<div role="status">' . $html . '</div>';
	}

	/** For the script. */
	public static function page_data( array $form ): array {
		$doc = $form['doc'];
		if ( ! Drafts::active( $doc ) ) {
			return array();
		}
		$set    = Options::of( $doc );
		$never  = array();
		$inside = array();
		foreach ( $doc['fields'] as $field ) {
			if ( Kept::secret( $field ) ) {
				$never[] = $field['key'];
			} elseif ( Kept::secrets_inside( $field ) ) {
				$inside[ $field['key'] ] = Kept::secrets_inside( $field );
			}
		}
		$kept = $set['later'] || $set['unfinished'];
		return array(
			'drafts' => array(
				'version'    => isset( $doc['version'] ) ? (int) $doc['version'] : 0,
				'shape'      => Kept::shape( $doc ),
				'browser'    => $set['browser'] ? $set['browser_days'] : 0,
				'later'      => $set['later'],
				'mail'       => $set['later'] && $set['later_mail'],
				'unfinished' => $set['unfinished'],
				'consent'    => $set['consent_field'],
				'never'      => $never,
				'inside'     => (object) $inside,
				'forgotten'  => Kept::forgotten( $doc ),
				'words'      => self::words( $kept ),
			),
		);
	}

	/** Words of the script; a form that only uses the browser needs few of them. */
	private static function words( $kept ): array {
		$words = array(
			'found'   => __( 'We kept your answers.', 'liberonda-forms' ),
			'go'      => __( 'Continue', 'liberonda-forms' ),
			'restart' => __( 'Start again', 'liberonda-forms' ),
			'back'    => __( 'Your answers are back.', 'liberonda-forms' ),
			'changed' => __( 'The form has changed since then. What still fits is back: please look over your answers.', 'liberonda-forms' ),
			'files'   => __( 'Files must be chosen again.', 'liberonda-forms' ),
			/* translators: %s: names of fields. */
			'never'   => __( 'These are never kept, please fill them in again: %s.', 'liberonda-forms' ),
			'close'   => __( 'Close', 'liberonda-forms' ),
		);
		return ! $kept ? $words : $words + array(
			'title'   => __( 'Your answers are saved', 'liberonda-forms' ),
			/* translators: %s: date. */
			'until'   => __( 'Use this link to continue on any device, until %s. Whoever has it can read your answers.', 'liberonda-forms' ),
			'link'    => __( 'Your link', 'liberonda-forms' ),
			'copy'    => __( 'Copy the link', 'liberonda-forms' ),
			'copied'  => __( 'Copied', 'liberonda-forms' ),
			'marked'  => __( 'The link is selected: copy it with your keyboard.', 'liberonda-forms' ),
			'email'   => __( 'Or send it to this e-mail address', 'liberonda-forms' ),
			'send'    => __( 'Send', 'liberonda-forms' ),
			'address' => __( 'Enter a valid e-mail address.', 'liberonda-forms' ),
			'saving'  => __( 'Saving…', 'liberonda-forms' ),
			'failed'  => __( 'Your answers could not be saved. Please try again.', 'liberonda-forms' ),
			'wait'    => __( 'A file is still arriving. Try again when it is there.', 'liberonda-forms' ),
			'preview' => __( 'This is a preview: here visitors get their link.', 'liberonda-forms' ),
			'opening' => __( 'Your answers are on their way…', 'liberonda-forms' ),
		);
	}
}
