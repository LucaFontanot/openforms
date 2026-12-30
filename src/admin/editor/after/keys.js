// The steps after sending: their names and their texts.
import { __, sprintf } from '../../wp';

export const NAMES = [ 'download', 'pdf', 'calendar', 'account', 'post', 'approval', 'front' ];
export const stepName = ( name ) => ( {
	download: __( 'Give a file', 'openforms' ),
	pdf: __( 'Make a PDF', 'openforms' ),
	calendar: __( 'Add to the calendar', 'openforms' ),
	account: __( 'Make an account', 'openforms' ),
	post: __( 'Write a post', 'openforms' ),
	approval: __( 'Ask for my approval', 'openforms' ),
	front: __( 'Show the entries on a page', 'openforms' ),
} )[ name ];

// What translators find, with the names Part::texts() of the server gives.
export function stepTexts( doc, add ) {
	const words = { title: __( 'Title', 'openforms' ), button: __( 'Button', 'openforms' ), subject: __( 'Subject', 'openforms' ), mail_message: __( 'E-mail', 'openforms' ), wait_message: __( 'While the person waits', 'openforms' ), header: __( 'Top of the page', 'openforms' ), footer: __( 'Bottom of the page', 'openforms' ), name: __( 'Name of the file', 'openforms' ), place: __( 'Place', 'openforms' ), details: __( 'Details', 'openforms' ), yes_subject: __( 'Approved: subject', 'openforms' ), yes_message: __( 'Approved: message', 'openforms' ), no_subject: __( 'Refused: subject', 'openforms' ), no_message: __( 'Refused: message', 'openforms' ), empty: __( 'When there is nothing', 'openforms' ) };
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
		const group = sprintf( __( 'After sending: %s', 'openforms' ), stepName( name ) );
		list.forEach( ( k ) => add( `settings.${ name }.${ k }`, part[ k ], group, words[ k ] ) );
		if ( name === 'download' ) {
			part.files.forEach( ( f ) => add( `settings.download.name_${ f.id }`, f.name, group, __( 'Name of a file', 'openforms' ) ) );
		}
		if ( name === 'pdf' ) {
			part.blocks.forEach( ( b ) => {
				add( `settings.pdf.block_${ b.id }_text`, b.text, group, __( 'Heading', 'openforms' ) );
				add( `settings.pdf.block_${ b.id }_html`, b.html, group, __( 'Text', 'openforms' ) );
			} );
		}
	} );
}
