// The steps after sending: their names and their texts.
import { __, sprintf } from '../../wp';

export const NAMES = [ 'download', 'pdf', 'calendar', 'account', 'post', 'approval', 'front' ];
export const stepName = ( name ) => ( {
	download: __( 'Give a file', 'liberonda-forms' ),
	pdf: __( 'Make a PDF', 'liberonda-forms' ),
	calendar: __( 'Add to the calendar', 'liberonda-forms' ),
	account: __( 'Make an account', 'liberonda-forms' ),
	post: __( 'Write a post', 'liberonda-forms' ),
	approval: __( 'Ask for my approval', 'liberonda-forms' ),
	front: __( 'Show the entries on a page', 'liberonda-forms' ),
} )[ name ];

// What translators find, with the names Part::texts() of the server gives.
export function stepTexts( doc, add ) {
	const words = { title: __( 'Title', 'liberonda-forms' ), button: __( 'Button', 'liberonda-forms' ), subject: __( 'Subject', 'liberonda-forms' ), mail_message: __( 'E-mail', 'liberonda-forms' ), wait_message: __( 'While the person waits', 'liberonda-forms' ), header: __( 'Top of the page', 'liberonda-forms' ), footer: __( 'Bottom of the page', 'liberonda-forms' ), name: __( 'Name of the file', 'liberonda-forms' ), place: __( 'Place', 'liberonda-forms' ), details: __( 'Details', 'liberonda-forms' ), yes_subject: __( 'Approved: subject', 'liberonda-forms' ), yes_message: __( 'Approved: message', 'liberonda-forms' ), no_subject: __( 'Refused: subject', 'liberonda-forms' ), no_message: __( 'Refused: message', 'liberonda-forms' ), empty: __( 'When there is nothing', 'liberonda-forms' ) };
	const keys = {
		download: [ 'title', 'button', 'subject', 'mail_message', 'wait_message' ],
		pdf: [ 'title', 'header', 'footer', 'name' ],
		calendar: [ 'title', 'place', 'details' ],
		account: [ 'subject', 'mail_message' ],
		approval: [ 'yes_subject', 'yes_message', 'no_subject', 'no_message' ],
		front: [ 'empty' ],
	};
	Object.entries( keys ).forEach( ( [ name, list ] ) => {
		const part = ( doc.settings || {} )[ name ];
		if ( ! part || ! part.enabled || ( name === 'account' && part.mode !== 'register' ) ) {
			return;
		}
		const group = sprintf( __( 'After sending: %s', 'liberonda-forms' ), stepName( name ) );
		list.forEach( ( k ) => add( `settings.${ name }.${ k }`, part[ k ], group, words[ k ] ) );
		if ( name === 'download' ) {
			part.files.forEach( ( f ) => add( `settings.download.name_${ f.id }`, f.name, group, __( 'Name of a file', 'liberonda-forms' ) ) );
		}
		if ( name === 'pdf' ) {
			part.blocks.forEach( ( b ) => {
				add( `settings.pdf.block_${ b.id }_text`, b.text, group, __( 'Heading', 'liberonda-forms' ) );
				add( `settings.pdf.block_${ b.id }_html`, b.html, group, __( 'Text', 'liberonda-forms' ) );
			} );
		}
	} );
}
