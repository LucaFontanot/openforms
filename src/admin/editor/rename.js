// What points at a field or at one of its choices, and how it follows a change.
import { __, sprintf } from '../wp';
import { fieldLabel } from './model';

const mapRules = ( group, edit ) => ( group && group.rules ? { ...group, rules: group.rules.map( ( r ) => ( r.rules ? mapRules( r, edit ) : edit( r ) ) ) } : group );

// Every condition of the document, edited by the same function.
function mapConditions( doc, edit ) {
	const when = ( item ) => ( item && item.when ? { ...item, when: mapRules( item.when, edit ) } : item );
	return {
		...doc,
		fields: doc.fields.map( ( f ) => ( { ...f, logic: ( f.logic || [] ).map( when ), ...( f.options ? { options: f.options.map( when ) } : {} ) } ) ),
		notifications: ( doc.notifications || [] ).map( ( n ) => ( { ...when( n ), routes: ( n.routes || [] ).map( when ) } ) ),
		confirmations: ( doc.confirmations || [] ).map( when ),
	};
}

export function renameKey( doc, id, to ) {
	const field = doc.fields.find( ( f ) => f.id === id );
	const from = field.key;
	if ( from === to ) {
		return doc;
	}
	const tag = ( text ) => ( typeof text === 'string' ? text.replace( new RegExp( `\\{field:${ from }(?=[.}])`, 'g' ), '{field:' + to ) : text );
	const next = mapConditions( doc, ( r ) => ( r.field === from ? { ...r, field: to } : r ) );
	const copy = ( next.settings || {} ).copy || {};
	return {
		...next,
		fields: next.fields.map( ( f ) => ( {
			...f,
			key: f.id === id ? to : f.key,
			...Object.fromEntries( Object.entries( f ).filter( ( [ k, v ] ) => v === from && f.id !== id && k.endsWith( '_field' ) ).map( ( [ k ] ) => [ k, to ] ) ),
		} ) ),
		settings: { ...next.settings, copy: { ...copy, email_field: copy.email_field === from ? to : copy.email_field, fields: ( copy.fields || [] ).map( ( k ) => ( k === from ? to : k ) ) } },
		notifications: next.notifications.map( ( n ) => ( {
			...n,
			reply_to: n.reply_to === from ? to : n.reply_to,
			to: ( n.to || [] ).map( tag ),
			cc: ( n.cc || [] ).map( tag ),
			bcc: ( n.bcc || [] ).map( tag ),
			routes: n.routes.map( ( r ) => ( { ...r, to: tag( r.to ) } ) ),
			subject: tag( n.subject ),
			message: tag( n.message ),
		} ) ),
		confirmations: next.confirmations.map( ( c ) => ( { ...c, message: tag( c.message ), url: tag( c.url ) } ) ),
		translations: Object.fromEntries( Object.entries( doc.translations || {} ).map( ( [ lang, map ] ) => [ lang, Object.fromEntries( Object.entries( map ).map( ( [ path, text ] ) => [ path.startsWith( `field.${ from }.` ) ? `field.${ to }.` + path.slice( from.length + 7 ) : path, tag( text ) ] ) ) ] ) ),
	};
}

// The stored value of a choice changes: rules, routes, defaults and translations follow.
export function renameOption( doc, key, from, to ) {
	if ( from === to ) {
		return doc;
	}
	const one = ( v ) => ( v === from ? to : v );
	const any = ( v ) => ( Array.isArray( v ) ? v.map( one ) : one( v ) );
	const next = mapConditions( doc, ( r ) => ( r.field === key ? { ...r, value: any( r.value ) } : r ) );
	const path = `field.${ key }.option.`;
	return {
		...next,
		fields: next.fields.map( ( f ) => ( f.key !== key ? f : {
			...f,
			default: any( f.default ),
			options: f.options.map( ( o ) => ( o.value === from ? { ...o, value: to } : o ) ),
			logic: f.logic.map( ( r ) => ( r.action === 'set' ? { ...r, value: any( r.value ) } : r ) ),
		} ) ),
		translations: Object.fromEntries( Object.entries( doc.translations || {} ).map( ( [ lang, map ] ) => [ lang, Object.fromEntries( Object.entries( map ).map( ( [ p, text ] ) => [ p === path + from ? path + to : p, text ] ) ) ] ) ),
	};
}

const reads = ( group, key ) => ( ( group && group.rules ) || [] ).some( ( r ) => ( r.rules ? reads( r, key ) : r.field === key ) );

// The places that would be left pointing at nothing if this field were removed.
export function usesOf( doc, field ) {
	const key = field.key;
	const tag = new RegExp( `\\{field:${ key }[.}]` );
	const tagged = ( ...texts ) => texts.flat().some( ( t ) => typeof t === 'string' && tag.test( t ) );
	const out = [];
	doc.fields.filter( ( f ) => f.id !== field.id ).forEach( ( f ) => {
		if ( ( f.logic || [] ).some( ( r ) => reads( r.when, key ) ) || ( f.options || [] ).some( ( o ) => reads( o.when, key ) ) ) {
			out.push( sprintf( __( 'A rule of “%s”', 'openforms' ), fieldLabel( f ) ) );
		}
		if ( Object.entries( f ).some( ( [ k, v ] ) => k.endsWith( '_field' ) && v === key ) ) {
			out.push( sprintf( __( 'A setting of “%s”', 'openforms' ), fieldLabel( f ) ) );
		}
	} );
	( doc.notifications || [] ).forEach( ( n ) => {
		const name = n.name || n.id;
		if ( n.reply_to === key ) {
			out.push( sprintf( __( 'Reply address of the e-mail “%s”', 'openforms' ), name ) );
		}
		if ( tagged( n.to || [], n.cc || [], n.bcc || [], ( n.routes || [] ).map( ( r ) => r.to ) ) ) {
			out.push( sprintf( __( 'A recipient of the e-mail “%s”', 'openforms' ), name ) );
		}
		if ( tagged( n.subject, n.message ) ) {
			out.push( sprintf( __( 'The text of the e-mail “%s”', 'openforms' ), name ) );
		}
		if ( reads( n.when, key ) || ( n.routes || [] ).some( ( r ) => reads( r.when, key ) ) ) {
			out.push( sprintf( __( 'A condition of the e-mail “%s”', 'openforms' ), name ) );
		}
	} );
	( doc.confirmations || [] ).forEach( ( c ) => {
		if ( reads( c.when, key ) || tagged( c.message, c.url ) ) {
			out.push( __( 'What the visitor sees after sending', 'openforms' ) );
		}
	} );
	const copy = ( doc.settings || {} ).copy || {};
	if ( copy.mode && copy.mode !== 'off' && ( copy.email_field === key || ( copy.fields || [] ).includes( key ) ) ) {
		out.push( __( 'The copy for the person who fills in the form', 'openforms' ) );
	}
	return [ ...new Set( out ) ];
}

const holds = ( v, values ) => ( Array.isArray( v ) ? v : [ v ] ).some( ( x ) => values.includes( x ) );
const compares = ( group, key, values ) => ( ( group && group.rules ) || [] ).some( ( r ) => ( r.rules ? compares( r, key, values ) : r.field === key && holds( r.value, values ) ) );

// The places that compare this field with one of these values.
export function usesOfOptions( doc, field, values ) {
	const key = field.key;
	const out = [];
	doc.fields.forEach( ( f ) => {
		if ( ( f.logic || [] ).some( ( r ) => compares( r.when, key, values ) || ( f.id === field.id && r.action === 'set' && holds( r.value, values ) ) ) || ( f.options || [] ).some( ( o ) => compares( o.when, key, values ) ) ) {
			out.push( sprintf( __( 'A rule of “%s”', 'openforms' ), fieldLabel( f ) ) );
		}
	} );
	( doc.notifications || [] ).forEach( ( n ) => {
		const name = n.name || n.id;
		if ( ( n.routes || [] ).some( ( r ) => compares( r.when, key, values ) ) ) {
			out.push( sprintf( __( 'A recipient of the e-mail “%s”', 'openforms' ), name ) );
		}
		if ( compares( n.when, key, values ) ) {
			out.push( sprintf( __( 'A condition of the e-mail “%s”', 'openforms' ), name ) );
		}
	} );
	if ( ( doc.confirmations || [] ).some( ( c ) => compares( c.when, key, values ) ) ) {
		out.push( __( 'What the visitor sees after sending', 'openforms' ) );
	}
	return [ ...new Set( out ) ];
}
