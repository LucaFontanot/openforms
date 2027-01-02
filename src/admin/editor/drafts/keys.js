// The settings of "Save and continue later" and their texts.
import { __, sprintf } from '../../wp';

// As the server stores the group when nothing was chosen.
const EMPTY = { browser: false, browser_days: 7, later: false, later_days: 30, later_mail: true, button: '', later_subject: '', later_message: '', unfinished: false, unfinished_days: 30, consent_field: '', email_field: '', note: '', remind: false, remind_hours: 24, remind_subject: '', remind_message: '' };

export const draftsOf = ( settings ) => ( { ...EMPTY, ...( settings || {} ).drafts } );
export const draftsOn = ( settings ) => {
	const set = draftsOf( settings );
	return !! ( set.browser || set.later || set.unfinished );
};

// What translators find, with the names Options::texts() of the server gives.
export function draftTexts( doc, add ) {
	const set = draftsOf( doc.settings );
	const group = __( 'Save and continue later', 'liberonda-forms' );
	const one = ( key, what ) => add( `settings.drafts.${ key }`, set[ key ], group, what );
	if ( set.later ) {
		one( 'button', __( 'Button', 'liberonda-forms' ) );
		if ( set.later_mail ) {
			one( 'later_subject', sprintf( __( 'E-mail with the link: %s', 'liberonda-forms' ), __( 'Subject', 'liberonda-forms' ) ) );
			one( 'later_message', sprintf( __( 'E-mail with the link: %s', 'liberonda-forms' ), __( 'Message', 'liberonda-forms' ) ) );
		}
	}
	if ( set.unfinished && ! set.consent_field ) {
		one( 'note', __( 'Text under the form', 'liberonda-forms' ) );
	}
	if ( set.remind ) {
		one( 'remind_subject', sprintf( __( 'Reminder: %s', 'liberonda-forms' ), __( 'Subject', 'liberonda-forms' ) ) );
		one( 'remind_message', sprintf( __( 'Reminder: %s', 'liberonda-forms' ), __( 'Message', 'liberonda-forms' ) ) );
	}
}
