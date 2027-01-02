// The form document in the browser: identifiers, fields, translatable texts, rules.
import { __, sprintf, useState, useRef, useCallback, useMemo } from '../wp';
import { boot } from '../api';
import { stepTexts } from './after/keys';
import { draftTexts } from './drafts/keys';
import { flat, inside, isGroup } from './inside';

export const uid = ( prefix ) => prefix + Array.from( window.crypto.getRandomValues( new Uint8Array( 3 ) ), ( b ) => b.toString( 16 ).padStart( 2, '0' ) ).join( '' );

export const fieldType = ( type ) => boot().field_types.find( ( t ) => t.type === type ) || { type, name: type, group: 'data', icon: 'forms', is_input: true, parts: {}, settings: [], defaults: {} };

const slug = ( text ) => String( text ).normalize( 'NFKD' ).replace( /[̀-ͯ]/g, '' ).toLowerCase().replace( /[^a-z0-9]+/g, '_' ).replace( /^[^a-z]+|_+$/g, '' ).slice( 0, 36 );

// A type whose plugin is switched off: kept as it is, and only removed on purpose.
export const isUnknown = ( field ) => ! boot().field_types.some( ( t ) => t.type === field.type );

export function uniqueKey( fields, wanted, fallback, ownId ) {
	const base = slug( wanted ) || slug( fallback ) || 'field';
	const taken = new Set( flat( fields ).filter( ( f ) => f.id !== ownId ).map( ( f ) => f.key ) );
	let key = base;
	for ( let n = 2; taken.has( key ); n++ ) {
		key = base + '_' + n;
	}
	return key;
}

export const validKey = ( fields, key, ownId ) => /^[a-z][a-z0-9_]{0,39}$/.test( key ) && ! flat( fields ).some( ( f ) => f.id !== ownId && f.key === key );

export function newField( fields, type ) {
	const t = fieldType( type );
	let id = uid( 'f' );
	while ( flat( fields ).some( ( f ) => f.id === id ) ) {
		id = uid( 'f' );
	}
	const field = {
		...JSON.parse( JSON.stringify( t.defaults || {} ) ),
		id,
		key: uniqueKey( fields, type, 'field' ),
		type,
		// Visitors would read the title of a page or a section: none unless the owner writes one.
		label: type === 'page' || type === 'section' ? '' : consent( type ) || t.name,
		help: '',
		placeholder: '',
		default: '',
		// Consent is asked for unless the owner says otherwise.
		required: type === 'privacy' || type === 'terms' || !! ( t.defaults || {} ).required,
		width: 'full',
		label_position: ( t.defaults || {} ).label_position || '',
		class: '',
		tooltip: '',
		icon: '',
		sensitive: type === 'password',
		errors: { required: '' },
		logic: [],
	};
	if ( t.has_options && ! ( field.options && field.options.length ) ) {
		field.options = [ 1, 2 ].map( ( n ) => ( { value: 'option_' + n, label: sprintf( __( 'Option %d', 'liberonda-forms' ), n ), when: null } ) );
	}
	// An empty group would show nothing to start from.
	if ( isGroup( field ) ) {
		const all = [ ...fields, field ];
		field.fields = [ { ...newField( all, 'text' ), key: uniqueKey( all, 'name' ), label: __( 'Name', 'liberonda-forms' ) } ];
	}
	return field;
}

export const moveItem = ( list, from, to ) => {
	const next = list.slice();
	next.splice( to, 0, next.splice( from, 1 )[ 0 ] );
	return next;
};

// Consent labels carry links written as [text](target); only the text names the field.
export const plain = ( text ) => String( text || '' ).replace( /\[([^\]]*)\]\([^)]*\)/g, '$1' );

// The words of an HTML text, read by a parser that runs and loads nothing.
export const htmlText = ( html ) => new window.DOMParser().parseFromString( String( html || '' ), 'text/html' ).body.textContent || '';

// A consent text carries its links as [words](target): only the words are read here.
export const linkWords = ( text ) => String( text || '' ).replace( /\[([^\[\]]+)\]\([^\s()]+\)/g, '$1' );
// The sentence a new consent box starts with, the same the server falls back to.
const consent = ( type ) => ( { privacy: __( 'I have read the [privacy policy](privacy).', 'liberonda-forms' ), terms: __( 'I accept the [terms](terms).', 'liberonda-forms' ) }[ type ] );
export const fieldLabel = ( f ) => ( f && ( plain( linkWords( f.label ) ) || fieldType( f.type ).name + ' (' + f.key + ')' ) ) || '';

/* Translatable texts, as path => text, with what each one is. */

// Texts of the blocks of an e-mail, those in columns included. As Mail_Blocks::texts() names them.
function mailTexts( blocks ) {
	const names = { text: __( 'Heading', 'liberonda-forms' ), html: __( 'Text', 'liberonda-forms' ), label: __( 'Button', 'liberonda-forms' ), alt: __( 'What the picture shows', 'liberonda-forms' ), name: __( 'Name', 'liberonda-forms' ), role: __( 'Role', 'liberonda-forms' ), details: __( 'Details', 'liberonda-forms' ) };
	return blocks.flatMap( ( b ) => ( b.columns ? mailTexts( b.columns.flat() ) : Object.keys( names ).map( ( k ) => ( { path: `${ b.id }.${ k }`, text: b[ k ], what: names[ k ] } ) ) ) );
}

export function texts( doc ) {
	const out = [];
	const add = ( path, text, group, what ) => {
		// As the server counts: anything written, spaces included.
		if ( typeof text === 'string' && text !== '' ) {
			out.push( { path, text, group, what } );
		}
	};
	const s = doc.settings || {};
	const general = __( 'General', 'liberonda-forms' );
	add( 'title', doc.title, general, __( 'Form title', 'liberonda-forms' ) );
	add( 'settings.submit', s.submit, general, __( 'Send button', 'liberonda-forms' ) );
	add( 'settings.next', s.next, general, __( 'Next button', 'liberonda-forms' ) );
	add( 'settings.back', s.back, general, __( 'Back button', 'liberonda-forms' ) );
	add( 'settings.limit.message', s.limit && s.limit.message, general, __( 'Message when the form is closed', 'liberonda-forms' ) );
	const names = { label: __( 'Label', 'liberonda-forms' ), help: __( 'Help text', 'liberonda-forms' ), placeholder: __( 'Placeholder', 'liberonda-forms' ), content: __( 'Content', 'liberonda-forms' ), tooltip: __( 'Tooltip', 'liberonda-forms' ) };
	const ofField = ( f, start, group ) => {
		Object.keys( names ).forEach( ( k ) => add( `${ start }.${ k }`, f[ k ], group, names[ k ] ) );
		// Text settings declared by the field type are translatable too.
		( fieldType( f.type ).settings || [] ).forEach( ( set ) => {
			if ( ( set.type === 'text' || set.type === 'textarea' ) && set.translate && ! names[ set.key ] ) {
				add( `${ start }.${ set.key }`, f[ set.key ], group, set.label );
			}
		} );
		( f.options || [] ).forEach( ( o ) => {
			add( `${ start }.option.${ o.value }`, o.label, group, __( 'Choice', 'liberonda-forms' ) );
			add( `${ start }.option_description.${ o.value }`, o.description, group, __( 'Description of a choice', 'liberonda-forms' ) );
		} );
		( f.matrix_rows || [] ).forEach( ( r ) => add( `${ start }.matrix_rows.${ r.value }`, r.label, group, __( 'Row', 'liberonda-forms' ) ) );
		Object.entries( f.part_labels || {} ).forEach( ( [ part, text ] ) => add( `${ start }.part_labels.${ part }`, text, group, __( 'Name of a box', 'liberonda-forms' ) ) );
		Object.entries( f.part_placeholders || {} ).forEach( ( [ part, text ] ) => add( `${ start }.part_placeholders.${ part }`, text, group, __( 'Placeholder', 'liberonda-forms' ) ) );
		Object.entries( f.errors || {} ).forEach( ( [ code, text ] ) => add( `${ start }.error.${ code }`, text, group, __( 'Error message', 'liberonda-forms' ) ) );
		inside( f ).forEach( ( inner ) => ofField( inner, `${ start }.fields.${ inner.key }`, `${ group }: ${ fieldLabel( inner ) }` ) );
	};
	( doc.fields || [] ).forEach( ( f ) => ofField( f, `field.${ f.key }`, fieldLabel( f ) ) );
	( doc.notifications || [] ).forEach( ( n ) => {
		const group = sprintf( __( 'E-mail: %s', 'liberonda-forms' ), n.name || n.id );
		add( `notification.${ n.id }.subject`, n.subject, group, __( 'Subject', 'liberonda-forms' ) );
		add( `notification.${ n.id }.preheader`, n.preheader, group, __( 'Preview text', 'liberonda-forms' ) );
		if ( n.format === 'blocks' ) {
			mailTexts( n.blocks || [] ).forEach( ( t ) => add( `notification.${ n.id }.blocks.${ t.path }`, t.text, group, t.what ) );
		} else {
			add( `notification.${ n.id }.message`, n.message, group, __( 'Message', 'liberonda-forms' ) );
		}
	} );
	const mails = __( 'All e-mails', 'liberonda-forms' );
	add( 'settings.mail.footer', s.mail && s.mail.footer, mails, __( 'Text at the bottom', 'liberonda-forms' ) );
	add( 'settings.mail.address', s.mail && s.mail.address, mails, __( 'Address', 'liberonda-forms' ) );
	add( 'settings.captcha.consent', s.captcha && s.captcha.consent, general, __( 'Text that asks for consent', 'liberonda-forms' ) );
	if ( s.optin && s.optin.enabled ) {
		const group = __( 'E-mail: confirm the address', 'liberonda-forms' );
		Object.entries( { subject: __( 'Subject', 'liberonda-forms' ), message: __( 'Message', 'liberonda-forms' ), button: __( 'Button', 'liberonda-forms' ), done_message: __( 'Page after confirming', 'liberonda-forms' ) } ).forEach( ( [ key, what ] ) => add( `settings.optin.${ key }`, s.optin[ key ], group, what ) );
	}
	( doc.confirmations || [] ).forEach( ( c, i ) => {
		const group = sprintf( __( 'Confirmation %d', 'liberonda-forms' ), i + 1 );
		if ( c.type === 'message' || Number( c.delay ) ) {
			add( `confirmation.${ c.id }.message`, c.message, group, __( 'Message', 'liberonda-forms' ) );
			( c.buttons || [] ).forEach( ( b ) => add( `confirmation.${ c.id }.button_${ b.id }`, b.label, group, __( 'Button', 'liberonda-forms' ) ) );
		}
	} );
	stepTexts( doc, add );
	draftTexts( doc, add );
	return out;
}

export const missing = ( doc, lang ) => texts( doc ).filter( ( t ) => ! ( ( doc.translations || {} )[ lang ] || {} )[ t.path ] );

/* Undo and redo. Typing in one place counts as one step. */

export function useHistory( initial ) {
	const [ state, setState ] = useState( { past: [], now: initial, future: [] } );
	const last = useRef( { tag: null, at: 0 } );
	const change = useCallback( ( next, tag ) => {
		const at = Date.now();
		const merge = tag && last.current.tag === tag && at - last.current.at < 1200;
		last.current = { tag, at };
		setState( ( s ) => {
			const value = typeof next === 'function' ? next( s.now ) : next;
			if ( value === s.now ) {
				return s;
			}
			return { past: merge ? s.past : [ ...s.past.slice( -99 ), s.now ], now: value, future: [] };
		} );
	}, [] );
	return useMemo( () => ( {
		doc: state.now,
		change,
		canUndo: state.past.length > 0,
		canRedo: state.future.length > 0,
		undo: () => {
			last.current = { tag: null, at: 0 };
			setState( ( s ) => ( s.past.length ? { past: s.past.slice( 0, -1 ), now: s.past[ s.past.length - 1 ], future: [ s.now, ...s.future ] } : s ) );
		},
		redo: () => {
			last.current = { tag: null, at: 0 };
			setState( ( s ) => ( s.future.length ? { past: [ ...s.past, s.now ], now: s.future[ 0 ], future: s.future.slice( 1 ) } : s ) );
		},
		// What the server cleaned after a save takes the place of the current step.
		replace: ( value ) => setState( ( s ) => ( { ...s, now: value } ) ),
	} ), [ state, change ] );
}
