// How the rest of a form follows a new key or a new choice, and what a removal would leave behind.
import { __, sprintf } from '../wp';
import { fieldLabel, fieldType, texts } from './model';
import { NAMES, stepName } from './after/keys';
import { withKey, withChoice, inText, placesOf, placesOfChoices } from './references';
import { sourceHash } from './md5';

// Settings that a kind of field declares as "one of the other fields".
const picks = ( field ) => ( fieldType( field.type ).settings || [] ).filter( ( s ) => s.type === 'field' ).map( ( s ) => s.key );

// Translations are kept by the path of their text, and so are the marks of their originals.
const paths = ( maps, move, edit = ( v ) => v ) => Object.fromEntries( Object.entries( maps || {} ).map( ( [ lang, map ] ) => [ lang, Object.fromEntries( Object.entries( map ).map( ( [ path, v ] ) => [ move( path ), edit( v, path ) ] ) ) ] ) );

export function renameKey( doc, id, to ) {
	const from = doc.fields.find( ( f ) => f.id === id ).key;
	if ( from === to ) {
		return doc;
	}
	const start = `field.${ from }.`;
	const move = ( path ) => ( path.startsWith( start ) ? `field.${ to }.` + path.slice( start.length ) : path );
	const next = withKey( doc, from, to, picks );
	const was = Object.fromEntries( texts( doc ).map( ( t ) => [ t.path, t.text ] ) );
	return {
		...next,
		fields: next.fields.map( ( f ) => ( f.id === id ? { ...f, key: to } : f ) ),
		translations: paths( doc.translations, move, ( text ) => inText( text, from, to ) ),
		// The original has another tag in it now, but says the same: its translation stays good.
		translation_sources: paths( doc.translation_sources, move, ( mark, path ) => ( was[ path ] !== undefined && inText( was[ path ], from, to ) !== was[ path ] && sourceHash( was[ path ] ) === mark ? sourceHash( inText( was[ path ], from, to ) ) : mark ) ),
	};
}

// The stored value of a choice changes: rules, routes, feeds, defaults and translations follow.
export function renameOption( doc, key, from, to ) {
	if ( from === to ) {
		return doc;
	}
	const any = ( v ) => ( Array.isArray( v ) ? v.map( any ) : v === from ? to : v );
	const moved = Object.fromEntries( [ 'option', 'option_description' ].map( ( k ) => [ `field.${ key }.${ k }.${ from }`, `field.${ key }.${ k }.${ to }` ] ) );
	const move = ( path ) => moved[ path ] || path;
	const next = withChoice( doc, key, from, to );
	return {
		...next,
		fields: next.fields.map( ( f ) => ( f.key !== key ? f : {
			...f,
			default: any( f.default ),
			options: f.options.map( ( o ) => ( o.value === from ? { ...o, value: to } : o ) ),
			logic: ( f.logic || [] ).map( ( r ) => ( r.action === 'set' ? { ...r, value: any( r.value ) } : r ) ),
		} ) ),
		translations: paths( doc.translations, move ),
		translation_sources: paths( doc.translation_sources, move ),
	};
}

// What is not in use would not miss the field.
function idle( { part, id, item, path } ) {
	if ( part === 'settings' ) {
		return id === 'copy' ? ! item.mode || item.mode === 'off' : ( id === 'optin' || NAMES.includes( id ) ) && ! item.enabled;
	}
	if ( part === 'notifications' ) {
		return path[ 0 ] === 'delay' ? item.delay.mode !== 'date' : path[ 0 ] === 'blocks' ? item.format !== 'blocks' : path[ 0 ] === 'message' && item.format === 'blocks';
	}
	return false;
}

function describe( { kind, part, id, item, path } ) {
	if ( part === 'fields' ) {
		return sprintf( {
			rule: __( 'A rule of “%s”', 'openforms' ),
			formula: __( 'The formula of “%s”', 'openforms' ),
			text: __( 'The text of “%s”', 'openforms' ),
		}[ kind ] || __( 'A setting of “%s”', 'openforms' ), fieldLabel( item ) );
	}
	if ( part === 'notifications' ) {
		return sprintf( {
			reply_to: __( 'Reply address of the e-mail “%s”', 'openforms' ),
			to: __( 'A recipient of the e-mail “%s”', 'openforms' ),
			cc: __( 'A recipient of the e-mail “%s”', 'openforms' ),
			bcc: __( 'A recipient of the e-mail “%s”', 'openforms' ),
			routes: __( 'A recipient of the e-mail “%s”', 'openforms' ),
			when: __( 'A condition of the e-mail “%s”', 'openforms' ),
			delay: __( 'The day the e-mail “%s” leaves', 'openforms' ),
		}[ path[ 0 ] ] || __( 'The text of the e-mail “%s”', 'openforms' ), item.name || item.id );
	}
	if ( part === 'confirmations' ) {
		return __( 'What the visitor sees after sending', 'openforms' );
	}
	if ( part === 'integrations' ) {
		return sprintf( __( 'What is sent to the integration “%s”', 'openforms' ), item.name || id );
	}
	if ( NAMES.includes( id ) ) {
		return sprintf( __( 'After sending: “%s”', 'openforms' ), stepName( id ) );
	}
	return { copy: __( 'The copy for the person who fills in the form', 'openforms' ), optin: __( 'The e-mail that asks to confirm the address', 'openforms' ) }[ id ] || __( 'The settings of the form', 'openforms' );
}
const listed = ( places ) => [ ...new Set( places.filter( ( p ) => ! idle( p ) ).map( describe ) ) ];

// The places that would be left pointing at nothing if this field were removed.
export const usesOf = ( doc, field ) => listed( placesOf( doc, field.key, picks ).filter( ( p ) => p.part !== 'fields' || p.id !== field.id ) );

// The places that compare this field with one of these values, or set it to one.
export function usesOfOptions( doc, field, values ) {
	const own = ( field.logic || [] ).some( ( r ) => r.action === 'set' && [].concat( r.value ).some( ( v ) => values.includes( v ) ) );
	return listed( [ ...( own ? [ { kind: 'rule', part: 'fields', item: field, path: [] } ] : [] ), ...placesOfChoices( doc, field.key, values ) ] );
}
