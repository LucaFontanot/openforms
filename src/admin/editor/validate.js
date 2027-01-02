// Settings the server would silently empty: said beside the control instead.
import { __, sprintf } from '../wp';
import { PLAIN, NUMBERS, isNumeric, doubt, isWhole } from './number';
import { flat } from './inside';

const DATE = /^(\d{4}-\d{2}-\d{2}|today|[+-]\d{1,4} (day|week|month|year)s?)$/;
const TIME = /^([01]\d|2[0-3]):[0-5]\d$/;
const WHOLE = /^\d+$/;
const realDate = ( text ) => ! /^\d/.test( text ) || new Date( text + 'T00:00:00Z' ).toISOString?.().startsWith( text );
const isDate = ( text ) => {
	try {
		return DATE.test( text.toLowerCase() ) && realDate( text );
	} catch ( e ) {
		return false;
	}
};

const DATES = [ 'date', 'daterange' ];
const RANGES = { decimals: 6, step: 720 };
export const COUNTS = [ 'decimals', 'step', 'minlength', 'maxlength', 'rows', 'min_choices', 'max_choices' ];

export function settingError( field, key, value ) {
	const text = String( value ?? '' ).trim();
	if ( Array.isArray( value ) || text === '' ) {
		return '';
	}
	if ( key === 'min' || key === 'max' || key === 'default' ) {
		if ( DATES.includes( field.type ) && key !== 'default' && ! isDate( text ) ) {
			return __( 'Write a date like 2027-01-31, today, or a distance such as +30 days.', 'liberonda-forms' );
		}
		if ( field.type === 'date' && key === 'default' && ! ( /^\d{4}-\d{2}-\d{2}$/.test( text ) && isDate( text ) ) ) {
			return __( 'Write a date like 2027-01-31.', 'liberonda-forms' );
		}
		if ( field.type === 'time' && ! TIME.test( text ) ) {
			return __( 'Write a time like 09:30.', 'liberonda-forms' );
		}
		if ( NUMBERS.includes( field.type ) && ! PLAIN.test( text ) ) {
			return __( 'Write a number, for example 10 or 2.5.', 'liberonda-forms' );
		}
		return '';
	}
	if ( COUNTS.includes( key ) ) {
		if ( ! WHOLE.test( text ) || ( RANGES[ key ] && Number( text ) > RANGES[ key ] ) ) {
			return RANGES[ key ] ? __( 'Write a whole number in the allowed range.', 'liberonda-forms' ) + ' 0–' + RANGES[ key ] : __( 'Write a whole number.', 'liberonda-forms' );
		}
	}
	return '';
}

export function firstProblem( doc ) {
	for ( const field of flat( doc.fields ) ) {
		for ( const key of [ 'default', 'min', 'max', 'step', 'decimals', 'minlength', 'maxlength', 'rows', 'min_choices', 'max_choices' ] ) {
			const message = settingError( field, key, field[ key ] );
			if ( message ) {
				return { field, key, message };
			}
		}
	}
	return formProblem( doc ) || ruleProblem( doc );
}

// Counts and days of the form itself.
function formProblem( doc ) {
	const s = doc.settings || {};
	const unreadable = ( v ) => v !== undefined && v !== '' && ! isWhole( v );
	const wrong = [ s.privacy && s.privacy.retention_days, s.limit && s.limit.entries ].find( unreadable );
	if ( wrong !== undefined ) {
		return { key: 'setting', message: sprintf( __( 'In Settings, “%s” is not a whole number.', 'liberonda-forms' ), wrong ) };
	}
	const days = s.copy && s.copy.delivery === 'link' ? s.copy.days : undefined;
	return unreadable( days ) || String( days ) === '0' ? { key: 'copy', message: sprintf( __( 'In E-mails, the days the link works: “%s” is not a whole number above 0.', 'liberonda-forms' ), days ) } : null;
}

// The first value of a rule, or filled in by one, that is not a number where it must be.
function ruleProblem( doc ) {
	const byKey = Object.fromEntries( flat( doc.fields ).map( ( f ) => [ f.key, f ] ) );
	const wrongIn = ( group ) => {
		for ( const rule of ( group && group.rules ) || [] ) {
			const target = byKey[ rule.field ];
			const found = rule.rules ? wrongIn( rule ) : isNumeric( target ) && ! [ 'empty', 'filled' ].includes( rule.op ) && [].concat( rule.value ?? '' ).map( doubt ).find( Boolean );
			if ( found ) {
				return found;
			}
		}
		return '';
	};
	const say = ( value, field, key = 'rule' ) => ( { field, key, message: sprintf( __( 'A rule has “%s” where a number is needed.', 'liberonda-forms' ), value ) } );
	for ( const field of flat( doc.fields ) ) {
		for ( const rule of field.logic || [] ) {
			const value = wrongIn( rule.when ) || ( rule.action === 'set' && isNumeric( field ) && doubt( rule.value ) );
			if ( value ) {
				return say( value, field );
			}
		}
		for ( const option of field.options || [] ) {
			const value = wrongIn( option.when );
			if ( value ) {
				return say( value, field, 'option' );
			}
		}
	}
	for ( const item of [ ...( doc.notifications || [] ), ...( doc.confirmations || [] ) ] ) {
		const value = [ item, ...( item.routes || [] ) ].map( ( x ) => wrongIn( x.when ) ).find( Boolean );
		if ( value ) {
			return say( value );
		}
	}
	return null;
}
