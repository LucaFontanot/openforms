<?php
/**
 * What the owner of a form chooses about answers that are not sent yet.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Drafts;

use Liberonda\Forms\After\Clean;
use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Mail_Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * The group settings.drafts of a form.
 *
 * @internal
 */
class Options {

	const NAME = 'drafts';

	/** Types whose tick can be the consent to being read before sending. */
	const CONSENTS = array( 'privacy', 'terms', 'toggle', 'yesno' );

	/** The group as stored. */
	public static function clean( array $raw ) {
		return array(
			// In the browser of the visitor: nothing leaves the page.
			'browser'         => Clean::flag( $raw, 'browser' ),
			'browser_days'    => Clean::number( $raw, 'browser_days', 7, 1, 90 ),
			// On the site, when the visitor asks for it.
			'later'           => Clean::flag( $raw, 'later' ),
			'later_days'      => Clean::number( $raw, 'later_days', 30, 1, 365 ),
			'later_mail'      => Clean::flag( $raw, 'later_mail', true ),
			'button'          => Clean::line( $raw, 'button', 80 ),
			'later_subject'   => Clean::line( $raw, 'later_subject' ),
			'later_message'   => Mail_Blocks::rich( Cleaner::at( $raw, 'later_message' ) ),
			// On the site, for the owner to read.
			'unfinished'      => Clean::flag( $raw, 'unfinished' ),
			'unfinished_days' => Clean::number( $raw, 'unfinished_days', 30, 1, 180 ),
			'consent_field'   => Clean::key( $raw, 'consent_field' ),
			'email_field'     => Clean::key( $raw, 'email_field' ),
			'note'            => Clean::line( $raw, 'note', 300 ),
			'remind'          => Clean::flag( $raw, 'remind' ),
			'remind_hours'    => Clean::number( $raw, 'remind_hours', 24, 1, 720 ),
			'remind_subject'  => Clean::line( $raw, 'remind_subject' ),
			'remind_message'  => Mail_Blocks::rich( Cleaner::at( $raw, 'remind_message' ) ),
		);
	}

	/** What translators see: only what somebody can read now. */
	public static function texts( array $group ) {
		$keys = array();
		if ( $group['later'] ) {
			$keys[] = 'button';
			if ( $group['later_mail'] ) {
				array_push( $keys, 'later_subject', 'later_message' );
			}
		}
		if ( $group['unfinished'] && '' === $group['consent_field'] ) {
			$keys[] = 'note';
		}
		if ( $group['remind'] ) {
			array_push( $keys, 'remind_subject', 'remind_message' );
		}
		return array_intersect_key( $group, array_flip( $keys ) );
	}

	/** The words used where the owner wrote none, in the current language. */
	public static function words() {
		return array(
			'button'         => __( 'Save and continue later', 'liberonda-forms' ),
			'later_subject'  => __( 'Continue your form: {form:title}', 'liberonda-forms' ),
			'later_message'  => '<p>' . __( 'We kept what you wrote so far. Use the button to continue where you left off, on any device.', 'liberonda-forms' ) . '</p>',
			'note'           => __( 'What you write is saved on this site as you go, also if you do not send it.', 'liberonda-forms' ),
			'remind_subject' => __( 'You have not sent it yet: {form:title}', 'liberonda-forms' ),
			'remind_message' => '<p>' . __( 'You started to fill in our form and did not send it. Your answers are still here: use the button to finish.', 'liberonda-forms' ) . '</p>',
		);
	}

	/** The group of a document, complete, also of one saved before it existed. */
	public static function of( array $doc ): array {
		return self::clean( isset( $doc['settings'][ self::NAME ] ) ? (array) $doc['settings'][ self::NAME ] : array() );
	}

	/** A text of the owner, or ours. */
	public static function say( array $set, $key ): string {
		return '' !== $set[ $key ] ? $set[ $key ] : self::words()[ $key ];
	}

	/**
	 * What cannot work as it is.
	 *
	 * @param array    $doc Clean document.
	 * @param callable $add Gets level, code, message and field.
	 */
	public static function issues( array $doc, callable $add ) {
		$set   = self::of( $doc );
		$types = array_column( $doc['fields'], 'type', 'key' );
		if ( $set['unfinished'] && '' !== $set['consent_field'] ) {
			if ( ! isset( $types[ $set['consent_field'] ] ) ) {
				/* translators: %s: field key. */
				$add( 'error', 'drafts_consent', sprintf( __( 'Unfinished entries wait for the consent in the field "%s", which is not in the form any more: none is kept.', 'liberonda-forms' ), $set['consent_field'] ), '' );
			} elseif ( ! in_array( $types[ $set['consent_field'] ], self::CONSENTS, true ) ) {
				$add( 'error', 'drafts_consent', __( 'The consent to unfinished entries must be a box to tick.', 'liberonda-forms' ), $set['consent_field'] );
			}
		}
		if ( '' !== $set['email_field'] && ( $set['unfinished'] || $set['later'] ) && ! isset( $types[ $set['email_field'] ] ) ) {
			/* translators: %s: field key. */
			$add( 'warning', 'drafts_email', sprintf( __( 'Save and continue later uses the address in the field "%s", which is not in the form any more.', 'liberonda-forms' ), $set['email_field'] ), '' );
		}
		$asked     = $set['later'] && $set['later_mail'];
		$consented = $set['unfinished'] && '' !== $set['consent_field'] && in_array( 'email', $types, true );
		if ( $set['remind'] && ! $asked && ! $consented ) {
			$add( 'warning', 'drafts_reminder', __( 'The reminder reaches nobody: it goes to people who ask for the link by e-mail, or who tick the consent to unfinished entries and write their address.', 'liberonda-forms' ), '' );
		}
	}
}
