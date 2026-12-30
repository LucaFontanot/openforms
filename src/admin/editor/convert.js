// Which types a field can become without losing what people already answered.
import { boot } from '../api';
import { fieldType } from './model';
import { breaks } from './rows';

const FAMILIES = [
	[ 'text', 'textarea', 'email', 'url', 'phone', 'username', 'mask', 'number', 'postcode' ],
	[ 'select', 'radio', 'checkboxes', 'multiselect' ],
	[ 'rating', 'scale', 'slider', 'number', 'quantity' ],
	[ 'yesno', 'toggle' ],
	[ 'page', 'section' ],
	[ 'heading', 'paragraph', 'alert' ],
];

export const kinTypes = ( type ) => {
	const known = new Set( boot().field_types.map( ( t ) => t.type ) );
	return [ ...new Set( FAMILIES.filter( ( f ) => f.includes( type ) ).flat() ) ].filter( ( t ) => known.has( t ) );
};

const COMMON = [ 'id', 'key', 'label', 'help', 'required', 'width', 'label_position', 'class', 'sensitive', 'logic', 'icon', 'icon_position', 'tooltip', 'help_position', 'style', 'prefill' ];
const MANY = [ 'checkboxes', 'multiselect' ];

export function convert( field, type ) {
	const from = fieldType( field.type );
	const to = fieldType( type );
	const next = { placeholder: '', default: '', ...JSON.parse( JSON.stringify( to.defaults || {} ) ), type };
	COMMON.forEach( ( k ) => field[ k ] !== undefined && ( next[ k ] = field[ k ] ) );
	// A setting both types have, with a value both understand.
	( to.settings || [] ).forEach( ( s ) => {
		const same = ( from.settings || [] ).find( ( o ) => o.key === s.key && o.type === s.type );
		if ( same && field[ s.key ] !== undefined && ( ! s.choices || Array.isArray( field[ s.key ] ) || String( field[ s.key ] ) in s.choices ) ) {
			next[ s.key ] = field[ s.key ];
		}
	} );
	next.errors = Object.fromEntries( Object.entries( field.errors || {} ).filter( ( [ code ] ) => code === 'required' || code in ( to.errors || {} ) ) );
	if ( to.is_input && ! to.has_options && field.placeholder && ! breaks( next ) ) {
		next.placeholder = field.placeholder;
	}
	if ( to.has_options && field.options ) {
		next.options = field.options;
		const chosen = [].concat( field.default || [] ).filter( Boolean );
		next.default = MANY.includes( type ) ? chosen : chosen[ 0 ] || '';
	}
	return next;
}
