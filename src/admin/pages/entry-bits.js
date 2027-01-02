// Shared by the list and the detail of entries.
import { __, _x } from '../wp';

export const ENTRY_STATUS = () => ( {
	new: { tone: 'info', label: __( 'New', 'liberonda-forms' ) },
	read: { tone: 'neutral', label: _x( 'Read', 'status of an entry', 'liberonda-forms' ) },
	archived: { tone: 'neutral', label: __( 'Archived', 'liberonda-forms' ) },
	quarantine: { tone: 'warn', label: __( 'In quarantine', 'liberonda-forms' ) },
	spam: { tone: 'fail', label: __( 'Spam', 'liberonda-forms' ) },
	trash: { tone: 'fail', label: __( 'In the bin', 'liberonda-forms' ) },
} );

export const asText = ( v ) => ( v === null || v === undefined ? '' : Array.isArray( v ) ? v.join( ', ' ) : typeof v === 'object' ? Object.values( v ).filter( Boolean ).join( ' ' ) : String( v ) );

export const reasonsOf = ( entry ) => ( entry.reasons || entry.spam_reasons || [] ).map( ( r ) => ( typeof r === 'string' ? r : r.text ) ).filter( Boolean );

// Answers that are a yes or a no.
export const isTick = ( field ) => [ 'privacy', 'terms', 'toggle', 'yesno' ].includes( field.type );

// Text fields people use for a name, by their key.
const FULL = /^(your_?|full_?)?name$|^(nome|nominativo|nome_(e_)?cognome)$/;
const FIRST = /^(first_?name|given_?name|firstname)$/;
const LAST = /^(last_?name|surname|family_?name|cognome)$/;

/** Who wrote: the name, else the address. Sensitive answers are never used. */
export function person( entry ) {
	const fields = ( entry.fields || [] ).filter( ( f ) => ! f.sensitive && ( f.text || asText( f.value ) ) );
	const text = ( test ) => {
		const found = fields.find( test );
		return found ? String( found.text || asText( found.value ) ).trim() : '';
	};
	const written = ( pattern ) => text( ( f ) => f.type === 'text' && pattern.test( f.key ) );
	const email = text( ( f ) => f.type === 'email' );
	const name = text( ( f ) => f.type === 'name' ) || [ written( FIRST ) || written( FULL ), written( LAST ) ].filter( Boolean ).join( ' ' );
	return { name: name || email, email, initials: name ? initials( name ) : email.charAt( 0 ).toUpperCase() };
}

const initials = ( name ) => {
	const words = name.split( /\s+/ ).filter( ( w ) => /^\p{L}/u.test( w ) && ! w.endsWith( '.' ) );
	return [ words[ 0 ], words.length > 1 ? words[ words.length - 1 ] : '' ].map( ( w ) => [ ...( w || '' ) ][ 0 ] || '' ).join( '' ).toUpperCase();
};

// The first answers of an entry, to recognise it in a list. Sensitive ones stay hidden.
export function summary( entry ) {
	if ( entry.fields ) {
		return entry.fields.map( ( f ) => ( f.sensitive ? '••••' : f.text || asText( f.value ) ) ).filter( Boolean ).slice( 0, 3 ).join( ' · ' );
	}
	return Object.values( entry.data || {} ).map( asText ).filter( Boolean ).slice( 0, 3 ).join( ' · ' );
}
