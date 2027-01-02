// Numbers as the owner writes them, in the language of the panel, and the one plain
// form that is stored: digits, a leading minus, a point for decimals.
import { __, sprintf } from '../wp';
import { boot } from '../api';

export const PLAIN = /^-?\d{1,15}(\.\d+)?$/;

// Fields whose stored answer is a plain number. A repeating group is compared by how many there are.
export const NUMBERS = [ 'number', 'currency' ];
export const isNumeric = ( field ) => !! field && ( NUMBERS.includes( field.type ) || field.type === 'repeater' );

// The same languages as the server (Number::separators).
export function separators( locale = boot().locale || 'en_US' ) {
	if ( /^(de|it|fr)_(CH|LI)/.test( locale ) ) {
		return [ '.', "'" ];
	}
	const point = /^(en|ja|ko|zh|th|he|hi|bn|gu|ta|te|kn|ml|mr|ne|my|km|si|ar|ary|fa|ur|ms|sw|am|tl|ga|cy)(_|$)/.test( locale ) || /^es_(MX|US|GT|DO|PR|PE|HN|NI|PA|SV)/.test( locale );
	return point ? [ '.', ',' ] : [ ',', '.' ];
}

// A stored number in the owner's writing; anything else as it is.
export function written( value, locale ) {
	const text = String( value ?? '' );
	if ( ! PLAIN.test( text ) ) {
		return text;
	}
	const [ point, group ] = separators( locale );
	const [ whole, part ] = text.split( '.' );
	return whole.replace( /\B(?=(\d{3})+(?!\d))/g, group ) + ( part === undefined ? '' : point + part );
}

const esc = ( sign ) => sign.replace( /[.']/g, '\\$&' );
const clean = ( sign, digits, part ) => sign + ( digits.replace( /^0+(?=\d)/, '' ) ) + ( part ? '.' + part : '' );

// The plain form of what was typed, or null when it cannot be read.
export function read( typed, locale ) {
	const [ point, group ] = separators( locale );
	// Spaces and apostrophes only ever separate thousands.
	const text = String( typed ?? '' ).trim().replace( /(\d)[\s\u00a0\u202f'](?=\d{3}(\D|$))/g, '$1' );
	const g = group === "'" ? ',' : group;
	let m = new RegExp( `^(-?)(\\d{1,3}(?:${ esc( g ) }\\d{3})+)(?:${ esc( point ) }(\\d+))?$` ).exec( text );
	if ( m && m[ 2 ][ 0 ] !== '0' ) {
		return clean( m[ 1 ], m[ 2 ].split( g ).join( '' ), m[ 3 ] );
	}
	// Either sign as the decimal one, when it cannot be grouping thousands.
	m = /^(-?)(\d+)(?:[.,](\d+))?$/.exec( text );
	if ( ! m ) {
		return null;
	}
	const out = clean( m[ 1 ], m[ 2 ], m[ 3 ] );
	return PLAIN.test( out ) ? out : null;
}

// A value of a rule or a sample answer: no zeros after the last decimal, and a merge tag
// stays as it is.
const free = ( v ) => v === '' || v.includes( '{' );
export function readValue( typed, locale ) {
	const text = String( typed ?? '' ).trim();
	const out = free( text ) ? null : read( text, locale );
	return out === null ? text : out.replace( /(\.\d*?)0+$/, '$1' ).replace( /\.$/, '' );
}

// What is wrong with a stored value: not a plain number, or a writing the panel never
// produces and the owner may have meant as thousands ("1.000" where a point groups them).
export function doubt( value, locale ) {
	const text = String( value ?? '' );
	if ( free( text ) ) {
		return '';
	}
	const grouped = separators( locale )[ 1 ] === '.' && /^-?[1-9]\d{0,2}\.\d{2}0$/.test( text );
	return PLAIN.test( text ) && ! grouped ? '' : text;
}

// Counts and days: digits only. "1.000" is a thousand where a point groups thousands,
// and unreadable where it is the decimal sign.
export const isWhole = ( value ) => /^\d{1,9}$/.test( String( value ?? '' ) );
export function readWhole( typed, locale ) {
	const text = String( typed ?? '' ).trim();
	const out = text === '' ? '0' : read( text, locale );
	return isWhole( out ) ? Number( out ) : text;
}

// What to say under the box about text that was typed.
export function readingNote( typed, locale ) {
	const text = String( typed ?? '' ).trim();
	const out = read( text, locale );
	if ( out === null ) {
		return '';
	}
	const shown = written( out, locale );
	// One sign before exactly three digits can be read two ways.
	const two = /^-?([1-9]\d{0,2})[.,](\d{3})$/.exec( text );
	if ( two ) {
		const thousands = Number( two[ 1 ] + two[ 2 ] );
		const fraction = Number( two[ 1 ] + '.' + two[ 2 ] );
		const [ taken, other ] = Math.abs( Number( out ) ) === thousands ? [ thousands, fraction ] : [ fraction, thousands ];
		const say = ( n ) => String( n ).replace( '.', separators( locale )[ 0 ] );
		return sprintf( __( 'Read as %1$s, not %2$s.', 'liberonda-forms' ), say( taken ), say( other ) );
	}
	return shown === text ? '' : sprintf( __( 'Read as %s', 'liberonda-forms' ), shown );
}
