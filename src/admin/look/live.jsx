// The form on a real page of the site, with the design being chosen. A click on something there
// opens its settings.
import { h, useState, useEffect, useRef, __ } from '../wp';
import { post } from '../api';
import { Choice, Icon } from '../ui';
import { DEVICES } from '../editor/canvas';
import { recall, keep } from '../ui/memory';
import { rows } from './tokens';

// First match wins: from the smallest thing to the form around it.
const PLACES = [
	[ '.opf-submit, .opf-next, .opf-back, .opf-actions', 'button' ],
	[ '.opf-error, .opf-errors-title', 'error' ],
	[ '.opf-help, .opf-tip', 'help' ],
	[ '.opf-choice, .opf-choices label, input[type="checkbox"], input[type="radio"]', 'choice' ],
	[ '.opf-label, legend, .opf-parts label', 'label' ],
	[ '.opf-progress, .opf-progress-track, .opf-progress-text, .opf-steps', 'progress' ],
	[ '.opf-section-title, .opf-page-title', 'section' ],
	[ '.opf-ico-mark', 'icon' ],
	[ 'input, select, textarea', 'box' ],
	[ '.opf', 'form' ],
];
const groupAt = ( el ) => ( PLACES.find( ( [ s ] ) => el.closest( s ) && el.closest( '.opf' ) ) || [] )[ 1 ];

// What the browser can show at once, before the server has answered with the exact look.
function quick( form, design ) {
	rows().forEach( ( { key, type } ) => {
		const v = design[ key ];
		if ( ! v || [ 'choice', 'image', 'icon' ].includes( type ) ) {
			return;
		}
		form.classList.add( 'opf-d-' + key );
		form.style.setProperty( '--opf-' + key, type === 'length' && /^\d+(\.\d+)?$/.test( v ) ? v + 'px' : v );
	} );
}

function wear( doc, look ) {
	doc.querySelectorAll( '.opf' ).forEach( ( form ) => {
		const rest = [ ...form.classList ].filter( ( c ) => ! /^opf-(p|d|scheme)-|^opf-(full|flat|bare)$/.test( c ) );
		form.className = [ ...rest, look.class ].join( ' ' );
		[ ...form.style ].filter( ( p ) => p.startsWith( '--opf-' ) ).forEach( ( p ) => form.style.removeProperty( p ) );
		String( look.style || '' ).split( /;(?![^(]*\))/ ).forEach( ( line ) => {
			const at = line.indexOf( ':' );
			at > 0 && form.style.setProperty( line.slice( 0, at ).trim(), line.slice( at + 1 ).trim() );
		} );
	} );
	Object.values( look.fonts || {} ).forEach( ( href ) => {
		if ( ! [ ...doc.querySelectorAll( 'link[rel="stylesheet"]' ) ].some( ( l ) => l.href === href ) ) {
			doc.head.append( Object.assign( doc.createElement( 'link' ), { rel: 'stylesheet', href } ) );
		}
	} );
}

// address( alone ): the page. doc: the form on the screen, sent along so that nothing has to be saved.
export function Live( { address, doc, design, title, onPick } ) {
	const frame = useRef();
	const sender = useRef();
	const at = useRef( null );
	const [ device, setDevice ] = useState( 'desktop' );
	const [ alone, setAlone ] = useState( () => recall( 'look-alone', false ) );
	const [ ready, setReady ] = useState( 0 );
	// The design reaches the page by itself: only the rest makes it load again.
	const rest = JSON.stringify( doc ? { ...doc, design: {}, translations: {}, notifications: [] } : '' );
	const latest = useRef();
	latest.current = { doc, design, onPick };
	const first = useRef( true );
	useEffect( () => {
		const timer = window.setTimeout( () => {
			first.current = false;
			sender.current.elements.opf_doc.value = JSON.stringify( latest.current.doc || {} );
			sender.current.submit();
		}, first.current ? 0 : 900 );
		return () => window.clearTimeout( timer );
	}, [ rest, alone ] );

	const wanted = JSON.stringify( design );
	useEffect( () => {
		const inside = frame.current && frame.current.contentDocument;
		if ( ! ready || ! inside ) {
			return undefined;
		}
		inside.querySelectorAll( '.opf' ).forEach( ( form ) => quick( form, design ) );
		let gone = false;
		const timer = window.setTimeout( () => {
			post( '/design', { design } ).then( ( look ) => ! gone && frame.current && wear( frame.current.contentDocument, look ), () => {} );
		}, 90 );
		return () => {
			gone = true;
			window.clearTimeout( timer );
		};
	}, [ ready, wanted ] );

	const loaded = () => {
		const inside = frame.current.contentDocument;
		const form = inside && inside.querySelector( '.opf' );
		if ( ! form ) {
			return;
		}
		const view = inside.defaultView;
		// Where it was before loading again; the first time, a little air above the form.
		view.scrollTo( 0, at.current ?? Math.max( 0, form.getBoundingClientRect().top + view.scrollY - 90 ) );
		view.addEventListener( 'scroll', () => ( at.current = view.scrollY ), { passive: true } );
		const style = inside.createElement( 'style' );
		style.textContent = '.of-hover{outline:2px dashed #0f4a3c!important;outline-offset:3px!important;cursor:pointer!important}';
		inside.head.append( style );
		const clear = () => inside.querySelectorAll( '.of-hover' ).forEach( ( n ) => n.classList.remove( 'of-hover' ) );
		inside.addEventListener( 'pointerover', ( e ) => {
			clear();
			const spot = e.target.closest && PLACES.map( ( [ s ] ) => e.target.closest( s ) ).find( Boolean );
			spot && spot.closest( '.opf' ) && ! spot.matches( '.opf' ) && spot.classList.add( 'of-hover' );
		} );
		inside.addEventListener( 'pointerleave', clear );
		inside.addEventListener( 'click', ( e ) => {
			const group = e.target.closest && groupAt( e.target );
			group && latest.current.onPick( group );
			// Links of the theme would leave the preview.
			if ( e.target.closest && ( e.target.closest( 'a' ) || e.target.closest( '.opf-submit' ) ) ) {
				e.preventDefault();
				e.stopPropagation();
			}
		}, true );
		setReady( ( n ) => n + 1 );
	};

	return (
		<div className={ `of-live of-live--${ device }` }>
			<div className="of-live__bar">
				<Choice label={ __( 'Where', 'openforms' ) } value={ alone ? 'alone' : 'theme' } onChange={ ( v ) => {
					keep( 'look-alone', v === 'alone' );
					at.current = null;
					setAlone( v === 'alone' );
				} } options={ [ { value: 'theme', label: __( 'In your theme', 'openforms' ) }, { value: 'alone', label: __( 'Alone', 'openforms' ) } ] } />
				<p><Icon name="info" size={ 14 } />{ __( 'Click any part of the form to change it.', 'openforms' ) }</p>
				<Choice label={ __( 'Screen size', 'openforms' ) } value={ device } onChange={ setDevice } options={ DEVICES().map( ( d ) => ( { ...d, label: <span className="screen-reader-text">{ d.title }</span> } ) ) } />
			</div>
			<form ref={ sender } method="post" action={ address( alone ) } target="of-live" hidden><input type="hidden" name="opf_doc" /></form>
			<div className="of-live__stage"><iframe ref={ frame } name="of-live" title={ title } onLoad={ loaded } /></div>
		</div>
	);
}
