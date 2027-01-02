// How the rest of a form follows a new key or a new choice, and what a removal would leave behind.
import { __, sprintf } from '../wp';
import { fieldLabel, fieldType, texts } from './model';
import { NAMES, stepName } from './after/keys';
import { withKey, withChoice, inText, placesOf, placesOfChoices } from './references';
import { sourceHash } from './md5';
import { withPlaceRenamed } from './limits/places';
import { flat, groupOf, mapFields, inside } from './inside';

// Settings that a kind of field declares as "one of the other fields".
const picks = ( field ) => ( fieldType( field.type ).settings || [] ).filter( ( s ) => s.type === 'field' ).map( ( s ) => s.key );

// Translations are kept by the path of their text, and so are the marks of their originals.
const paths = ( maps, move, edit = ( v ) => v ) => Object.fromEntries( Object.entries( maps || {} ).map( ( [ lang, map ] ) => [ lang, Object.fromEntries( Object.entries( map ).map( ( [ path, v ] ) => [ move( path ), edit( v, path ) ] ) ) ] ) );

export function renameKey( doc, id, to ) {
	const from = flat( doc.fields ).find( ( f ) => f.id === id ).key;
	const group = groupOf( doc.fields, id );
	const home = group ? `field.${ group.key }.fields.` : 'field.';
	const within = group ? group.key : '';
	if ( from === to ) {
		return doc;
	}
	const start = `${ home }${ from }.`;
	const move = ( path ) => ( path.startsWith( start ) ? `${ home }${ to }.` + path.slice( start.length ) : path );
	const next = withKey( doc, from, to, picks, within );
	const was = Object.fromEntries( texts( doc ).map( ( t ) => [ t.path, t.text ] ) );
	return {
		...next,
		fields: mapFields( next.fields, ( f ) => ( f.id === id ? { ...f, key: to } : f ) ),
		translations: paths( doc.translations, move, ( text ) => inText( text, from, to, within ) ),
		// The original has another tag in it now, but says the same: its translation stays good.
		translation_sources: paths( doc.translation_sources, move, ( mark, path ) => ( was[ path ] !== undefined && inText( was[ path ], from, to, within ) !== was[ path ] && sourceHash( was[ path ] ) === mark ? sourceHash( inText( was[ path ], from, to, within ) ) : mark ) ),
	};
}

// The stored value of a choice changes: rules, routes, feeds, defaults and translations follow.
export function renameOption( doc, key, from, to ) {
	if ( from === to ) {
		return doc;
	}
	const any = ( v ) => ( Array.isArray( v ) ? v.map( any ) : v === from ? to : v );
	const group = doc.fields.find( ( f ) => inside( f ).some( ( x ) => x.key === key ) );
	const home = group ? `field.${ group.key }.fields.${ key }` : `field.${ key }`;
	const moved = Object.fromEntries( [ 'option', 'option_description' ].map( ( k ) => [ `${ home }.${ k }.${ from }`, `${ home }.${ k }.${ to }` ] ) );
	const move = ( path ) => moved[ path ] || path;
	const next = withPlaceRenamed( withChoice( doc, key, from, to ), key, from, to );
	return {
		...next,
		fields: mapFields( next.fields, ( f ) => ( f.key !== key ? f : {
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
			rule: __( 'A rule of “%s”', 'liberonda-forms' ),
			formula: __( 'The formula of “%s”', 'liberonda-forms' ),
			text: __( 'The text of “%s”', 'liberonda-forms' ),
		}[ kind ] || __( 'A setting of “%s”', 'liberonda-forms' ), fieldLabel( item ) );
	}
	if ( part === 'notifications' ) {
		return sprintf( {
			reply_to: __( 'Reply address of the e-mail “%s”', 'liberonda-forms' ),
			to: __( 'A recipient of the e-mail “%s”', 'liberonda-forms' ),
			cc: __( 'A recipient of the e-mail “%s”', 'liberonda-forms' ),
			bcc: __( 'A recipient of the e-mail “%s”', 'liberonda-forms' ),
			routes: __( 'A recipient of the e-mail “%s”', 'liberonda-forms' ),
			when: __( 'A condition of the e-mail “%s”', 'liberonda-forms' ),
			delay: __( 'The day the e-mail “%s” leaves', 'liberonda-forms' ),
		}[ path[ 0 ] ] || __( 'The text of the e-mail “%s”', 'liberonda-forms' ), item.name || item.id );
	}
	if ( part === 'confirmations' ) {
		return __( 'What the visitor sees after sending', 'liberonda-forms' );
	}
	if ( part === 'integrations' ) {
		return sprintf( __( 'What is sent to the integration “%s”', 'liberonda-forms' ), item.name || id );
	}
	if ( NAMES.includes( id ) ) {
		return sprintf( __( 'After sending: “%s”', 'liberonda-forms' ), stepName( id ) );
	}
	return { copy: __( 'The copy for the person who fills in the form', 'liberonda-forms' ), optin: __( 'The e-mail that asks to confirm the address', 'liberonda-forms' ), limits: __( 'The limits of the form', 'liberonda-forms' ), payment: __( 'The payment of the form', 'liberonda-forms' ), drafts: __( 'Save and continue later', 'liberonda-forms' ) }[ id ] || __( 'The settings of the form', 'liberonda-forms' );
}
const listed = ( places ) => [ ...new Set( places.filter( ( p ) => ! idle( p ) ).map( describe ) ) ];

// The places that would be left pointing at nothing if this field were removed. group: the key of
// the repeating group it was in.
export const usesOf = ( doc, field, group ) => listed( placesOf( doc, field.key, picks, group ).filter( ( p ) => p.part !== 'fields' || p.id !== field.id ) );

// The places that compare this field with one of these values, or set it to one.
export function usesOfOptions( doc, field, values ) {
	const own = ( field.logic || [] ).some( ( r ) => r.action === 'set' && [].concat( r.value ).some( ( v ) => values.includes( v ) ) );
	return listed( [ ...( own ? [ { kind: 'rule', part: 'fields', item: field, path: [] } ] : [] ), ...placesOfChoices( doc, field.key, values ) ] );
}

// A copy of a field with names of its own. The fields of a copied group look at each other, not at
// those of the first one. newId() and newKey( wanted ) give names nobody has.
export function copyOf( field, newId, newKey ) {
	let copy = { ...JSON.parse( JSON.stringify( field ) ), id: newId(), key: newKey( field.key ) };
	inside( copy ).forEach( ( { id, key } ) => {
		const to = newKey( key );
		copy = withKey( { fields: [ copy ] }, key, to, picks, copy.key ).fields[ 0 ];
		copy = { ...copy, fields: copy.fields.map( ( f ) => ( f.id === id ? { ...f, id: newId(), key: to } : f ) ) };
	} );
	return copy;
}

// The translations of a field that went into a group, out of one, or from one to another.
export function movedTexts( doc, key, from, to ) {
	const start = from ? `field.${ from }.fields.${ key }.` : `field.${ key }.`;
	const end = to ? `field.${ to }.fields.${ key }.` : `field.${ key }.`;
	const move = ( path ) => ( path.startsWith( start ) ? end + path.slice( start.length ) : path );
	return from === to ? doc : { ...doc, translations: paths( doc.translations, move ), translation_sources: paths( doc.translation_sources, move ) };
}
