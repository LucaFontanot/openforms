// A real form, very small: one drawing by the server, dressed in each look.
import { h, useState, useEffect, useRef, __, _x } from '../wp';
import { boot, post } from '../api';
import { Stage } from '../editor/stage';

const sample = () => ( {
	schema: 1,
	title: __( 'Sample', 'liberonda-forms' ),
	language: boot().site_language,
	fields: [
		{ id: 'fsample1', key: 'sample_name', type: 'text', label: __( 'Your name', 'liberonda-forms' ), placeholder: 'Ada Lovelace', width: 'full' },
		{ id: 'fsample2', key: 'sample_mail', type: 'email', label: __( 'E-mail', 'liberonda-forms' ), placeholder: 'ada@example.com', width: 'full' },
		{ id: 'fsample3', key: 'sample_choice', type: 'radio', label: __( 'Plan', 'liberonda-forms' ), width: 'full', default: 'a', layout: 'inline', options: [ { value: 'a', label: __( 'Basic', 'liberonda-forms' ) }, { value: 'b', label: _x( 'Full', 'name of a sample plan', 'liberonda-forms' ) } ] },
	],
	settings: { submit: __( 'Send', 'liberonda-forms' ) },
	design: {},
	notifications: [],
	confirmations: [],
} );

let drawing = null;
const draw = () => {
	drawing = drawing || post( '/render', { id: 0, doc: sample() } );
	drawing.catch( () => ( drawing = null ) );
	return drawing;
};

export const sampleHtml = () => draw().then( ( out ) => out.html );

// Asked in one request for all the looks on the screen.
const known = {};
export async function looksOf( designs ) {
	const missing = Object.fromEntries( Object.entries( designs ).filter( ( [ k, d ] ) => ! known[ k + JSON.stringify( d ) ] ) );
	const keys = Object.keys( missing );
	for ( let i = 0; i < keys.length; i += 90 ) {
		const part = Object.fromEntries( keys.slice( i, i + 90 ).map( ( k ) => [ k, missing[ k ] ] ) );
		const { looks } = await post( '/render/looks', { designs: part, alone: true } );
		Object.keys( part ).forEach( ( k ) => ( known[ k + JSON.stringify( part[ k ] ) ] = looks[ k ] ) );
	}
	return Object.fromEntries( Object.entries( designs ).map( ( [ k, d ] ) => [ k, known[ k + JSON.stringify( d ) ] ] ) );
}

export function useLooks( designs ) {
	const [ looks, setLooks ] = useState( {} );
	const key = JSON.stringify( designs );
	useEffect( () => {
		let gone = false;
		Object.keys( designs ).length && looksOf( designs ).then( ( out ) => ! gone && setLooks( out ), () => {} );
		return () => {
			gone = true;
		};
	}, [ key ] );
	return looks;
}

// Drawn when it comes into view: a long gallery costs nothing until it is looked at.
export function useSeen() {
	const ref = useRef();
	const [ seen, setSeen ] = useState( false );
	useEffect( () => {
		const watch = new window.IntersectionObserver( ( list ) => list.some( ( e ) => e.isIntersecting ) && setSeen( true ), { rootMargin: '200px' } );
		watch.observe( ref.current );
		return () => watch.disconnect();
	}, [] );
	return [ ref, seen ];
}

export function Thumb( { look } ) {
	const [ ref, seen ] = useSeen();
	const [ html, setHtml ] = useState( '' );
	useEffect( () => {
		let gone = false;
		seen && draw().then( ( out ) => ! gone && setHtml( out.html ), () => {} );
		return () => {
			gone = true;
		};
	}, [ seen ] );
	return <span ref={ ref } className="lbf-a-thumb" aria-hidden="true">{ seen && html && look ? <Stage html={ html } look={ look } air="34px" /> : null }</span>;
}

// A picture of a whole form: what = { template } or { form }.
const forms = {};
export function FormThumb( { what, stamp = '' } ) {
	const [ ref, seen ] = useSeen();
	const key = JSON.stringify( what ) + stamp;
	const [ out, setOut ] = useState( forms[ key ] || null );
	useEffect( () => {
		let gone = false;
		if ( seen && ! forms[ key ] ) {
			post( '/render', what ).then( ( r ) => {
				forms[ key ] = r;
				! gone && setOut( r );
			}, () => {} );
		}
		return () => {
			gone = true;
		};
	}, [ seen, key ] );
	return <span ref={ ref } className="lbf-a-thumb lbf-a-thumb--form" aria-hidden="true">{ out ? <Stage html={ out.html } look={ { class: out.class, style: out.style, fonts: out.fonts } } air="38px" /> : null }</span>;
}
