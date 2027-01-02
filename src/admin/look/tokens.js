// The table of what can be styled, and what a key is worth when nobody set it.
import { __ } from '../wp';
import { boot } from '../api';

export const rows = () => boot().design_tokens || [];
export const presets = () => boot().design_presets || [];
export const rowOf = ( key ) => rows().find( ( r ) => r.key === key );

// Of one field the first group only holds its colours and letters: called “Form” it was taken for the whole form.
export const GROUPS = ( scope = 'form' ) => [
	scope === 'field' ? { id: 'form', label: __( 'Colours and letters', 'liberonda-forms' ), icon: 'palette' } : { id: 'form', label: __( 'Form', 'liberonda-forms' ), icon: 'forms' },
	{ id: 'label', label: __( 'Labels', 'liberonda-forms' ), icon: 'text' },
	{ id: 'help', label: __( 'Help and tooltips', 'liberonda-forms' ), icon: 'info' },
	{ id: 'box', label: __( 'Boxes', 'liberonda-forms' ), icon: 'mask' },
	{ id: 'focus', label: __( 'Box in use', 'liberonda-forms' ), icon: 'textarea' },
	{ id: 'icon', label: __( 'Icons in boxes', 'liberonda-forms' ), icon: 'star' },
	{ id: 'choice', label: __( 'Choices', 'liberonda-forms' ), icon: 'radio' },
	{ id: 'button', label: __( 'Buttons', 'liberonda-forms' ), icon: 'plus' },
	{ id: 'button_hover', label: __( 'Buttons under the pointer', 'liberonda-forms' ), icon: 'plus' },
	{ id: 'progress', label: __( 'Progress', 'liberonda-forms' ), icon: 'page' },
	{ id: 'section', label: __( 'Titles of sections and pages', 'liberonda-forms' ), icon: 'section' },
	{ id: 'error', label: __( 'Errors', 'liberonda-forms' ), icon: 'warning' },
	{ id: 'message', label: __( 'Messages after sending', 'liberonda-forms' ), icon: 'check' },
];

const presetDesign = ( id, scheme ) => {
	const p = presets().find( ( one ) => one.id === id ) || {};
	return ( p.scheme && [ 'light', 'dark' ].includes( scheme ) && scheme !== p.scheme ? p.other : p.design ) || {};
};
const complete = ( id ) => !! id && ( presets().find( ( p ) => p.id === id ) || { category: 'basic' } ).category !== 'basic';

// Site, then form, then field: the same order and the same exception as the server.
export function layered( ...designs ) {
	let out = {};
	designs.filter( Boolean ).forEach( ( d ) => {
		if ( d.preset && d.preset !== ( out.preset || 'theme' ) && ( complete( out.preset ) || complete( d.preset ) ) ) {
			out = {};
		}
		out = { ...out, ...d };
	} );
	return { ...presetDesign( out.preset, out.scheme ), ...out };
}

// What is seen when a key is not set: the key it copies, or the usual value.
export function inherited( key, under, seen = [] ) {
	if ( under[ key ] !== undefined && under[ key ] !== '' ) {
		return under[ key ];
	}
	const row = rowOf( key );
	if ( ! row || seen.includes( key ) ) {
		return '';
	}
	return ( row.from && inherited( row.from, under, [ ...seen, key ] ) ) || row.placeholder || '';
}

export const put = ( design, key, value ) => {
	const next = { ...design };
	if ( value === '' || value === undefined || value === null ) {
		delete next[ key ];
	} else {
		next[ key ] = String( value );
	}
	return next;
};
