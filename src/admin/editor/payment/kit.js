// What the parts of the tab Payments share.
import { __, _n, sprintf } from '../../wp';
import { boot } from '../../api';

export const shop = () => ( boot().modules || {} ).payments || { providers: {}, currencies: [ 'EUR' ], export: '' };

// The group as the server stores it when nothing was chosen.
const EMPTY = {
	enabled: false, when: null, source: 'fixed', label: '', amount: '', currency: '', choices: [], other: true, min: '', max: '', providers: [], codes: [],
	tax: false, tax_rate: '', tax_label: '', tax_included: true, repeat: 'off', every: 1, unit: 'month', times: 0,
	hold: true, days: 3, bank_days: 14, remind: 0, email_field: '', unpaid: 'keep', note_message: '',
};
export const paymentOf = ( doc ) => ( { ...EMPTY, ...( doc.settings || {} ).payment } );

// The currency the form counts in, as Calculations::currency() finds it.
const counted = ( doc ) => {
	const has = ( test ) => ( doc.fields.find( ( f ) => f.currency && test( f ) ) || {} ).currency;
	return has( ( f ) => f.type === 'calculation' && f.format === 'currency' && f.total ) || has( ( f ) => f.type === 'product' ) || has( ( f ) => f.type === 'calculation' && f.format === 'currency' ) || has( ( f ) => f.type === 'currency' ) || 'EUR';
};
export const currencyOf = ( doc, set ) => ( set.currency && set.source !== 'total' ? set.currency : counted( doc ) );

export const currencyName = ( code ) => {
	try {
		return `${ code }, ${ new Intl.DisplayNames( [ document.documentElement.lang || 'en' ], { type: 'currency' } ).of( code ) }`;
	} catch ( e ) {
		return code;
	}
};

export const money = ( amount, code ) => {
	const number = Number( String( amount ).replace( ',', '.' ) );
	try {
		return new Intl.NumberFormat( document.documentElement.lang || undefined, { style: 'currency', currency: code } ).format( number );
	} catch ( e ) {
		return `${ amount } ${ code }`;
	}
};

export const isAmount = ( text ) => text === '' || /^\d{1,8}([.,]\d{1,2})?$/.test( text );
export const wrong = ( text ) => ( isAmount( text ) ? undefined : __( 'Write a number, such as 19.90.', 'liberonda-forms' ) );

export const rhythm = ( set ) => {
	const n = Number( set.every ) || 1;
	return {
		day: n === 1 ? __( 'every day', 'liberonda-forms' ) : sprintf( _n( 'every %d day', 'every %d days', n, 'liberonda-forms' ), n ),
		week: n === 1 ? __( 'every week', 'liberonda-forms' ) : sprintf( _n( 'every %d week', 'every %d weeks', n, 'liberonda-forms' ), n ),
		month: n === 1 ? __( 'every month', 'liberonda-forms' ) : sprintf( _n( 'every %d month', 'every %d months', n, 'liberonda-forms' ), n ),
		year: __( 'every year', 'liberonda-forms' ),
	}[ set.unit ];
};
