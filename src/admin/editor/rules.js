// Conditions in words.
import { __, sprintf, useState, useEffect } from '../wp';
import { boot } from '../api';
import { fieldType, fieldLabel } from './model';
import { countryList } from './countries';
import { isNumeric, written, doubt } from './number';

// Of a repeating group, rules see how many there are.
export const ruleLabel = ( field ) => ( field.type === 'repeater' ? sprintf( __( '%s (how many)', 'openforms' ), fieldLabel( field ) ) : fieldLabel( field ) );

// States of the countries in use, fetched once; values are the codes the server stores.
const states = {};

const stateCountry = ( field, part ) => {
	if ( field.type === 'state' && ! field.country_field ) {
		return field.country || '';
	}
	return field.type === 'address' && part === 'state' && field.country_mode === 'fixed' ? field.country || '' : '';
};

export function useStates( fields ) {
	const [ , setLoaded ] = useState( 0 );
	const wanted = [ ...new Set( fields.map( ( f ) => stateCountry( f, 'state' ) ).filter( Boolean ) ) ];
	useEffect( () => {
		wanted.filter( ( code ) => ! ( code in states ) ).forEach( ( code ) => {
			states[ code ] = null;
			window.wp.apiFetch( { path: `/openforms/v1/country/${ code }?lang=${ boot().locale }` } ).then(
				( data ) => {
					states[ code ] = ( data.states || [] ).map( ( [ value, label ] ) => ( { value, label } ) );
					setLoaded( ( n ) => n + 1 );
				},
				() => delete states[ code ]
			);
		} );
	}, [ wanted.join() ] );
}

export const OPERATORS = () => [
	{ value: 'is', label: __( 'is', 'openforms' ) },
	{ value: 'not', label: __( 'is not', 'openforms' ) },
	{ value: 'contains', label: __( 'contains', 'openforms' ) },
	{ value: 'not_contains', label: __( 'does not contain', 'openforms' ) },
	{ value: 'starts', label: __( 'starts with', 'openforms' ) },
	{ value: 'ends', label: __( 'ends with', 'openforms' ) },
	{ value: 'gt', label: __( 'is more than', 'openforms' ) },
	{ value: 'gte', label: __( 'is at least', 'openforms' ) },
	{ value: 'lt', label: __( 'is less than', 'openforms' ) },
	{ value: 'lte', label: __( 'is at most', 'openforms' ) },
	{ value: 'filled', label: __( 'is filled in', 'openforms' ) },
	{ value: 'empty', label: __( 'is empty', 'openforms' ) },
	{ value: 'in', label: __( 'is one of', 'openforms' ) },
	{ value: 'not_in', label: __( 'is none of', 'openforms' ) },
];

export const noValue = ( op ) => op === 'empty' || op === 'filled';
export const listValue = ( op ) => op === 'in' || op === 'not_in';

export const ACTIONS = () => [
	{ value: 'show', label: __( 'Show this field only when', 'openforms' ), short: __( 'Shown when', 'openforms' ) },
	{ value: 'hide', label: __( 'Hide this field when', 'openforms' ), short: __( 'Hidden when', 'openforms' ) },
	{ value: 'require', label: __( 'Make it required when', 'openforms' ), short: __( 'Required when', 'openforms' ) },
	{ value: 'disable', label: __( 'Lock it when', 'openforms' ), short: __( 'Locked when', 'openforms' ) },
	{ value: 'set', label: __( 'Fill it with a value when', 'openforms' ), short: __( 'Filled when', 'openforms' ) },
];

// The choices a rule or a starting value can pick from, when the field has a fixed set.
export function choicesOf( field, part ) {
	if ( ! field ) {
		return null;
	}
	if ( field.options && field.options.length ) {
		return field.options.map( ( o ) => ( { value: o.value, label: o.label || o.value } ) );
	}
	if ( field.type === 'yesno' || field.type === 'privacy' || field.type === 'terms' ) {
		return [ { value: '1', label: __( 'Yes', 'openforms' ) }, { value: '0', label: __( 'No', 'openforms' ) } ];
	}
	if ( field.type === 'country' || ( field.type === 'address' && part === 'country' ) ) {
		const allowed = field.countries || [];
		return countryList().filter( ( [ code ] ) => ! allowed.length || allowed.includes( code ) ).map( ( [ value, label ] ) => ( { value, label } ) );
	}
	const code = stateCountry( field, part );
	return code && states[ code ] && states[ code ].length ? states[ code ] : null;
}

export function sentence( group, fields, nested ) {
	const rules = ( group && group.rules ) || [];
	if ( ! rules.length ) {
		return __( 'always', 'openforms' );
	}
	const parts = rules.map( ( r ) => {
		if ( r.rules ) {
			return sentence( r, fields, true );
		}
		const field = fields.find( ( f ) => f.key === r.field );
		const name = field ? ruleLabel( field ) : sprintf( __( 'missing field “%s”', 'openforms' ), r.field );
		const part = r.part && field ? ' (' + ( fieldType( field.type ).parts[ r.part ] || r.part ) + ')' : '';
		const op = ( OPERATORS().find( ( o ) => o.value === r.op ) || { label: r.op } ).label;
		if ( noValue( r.op ) ) {
			return `${ name }${ part } ${ op }`;
		}
		const choices = choicesOf( field, r.part );
		const show = ( v ) => ( ( choices && choices.find( ( c ) => c.value === v ) ) || { label: isNumeric( field ) && ! doubt( v ) ? written( v ) : v } ).label;
		const value = Array.isArray( r.value ) ? r.value.map( show ).join( ', ' ) : show( r.value );
		return `${ name }${ part } ${ op } “${ value ?? '' }”`;
	} );
	const text = parts.join( ' ' + ( group.match === 'any' ? __( 'or', 'openforms' ) : __( 'and', 'openforms' ) ) + ' ' );
	return nested && parts.length > 1 ? `(${ text })` : text;
}
