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
	[ '.lbf-submit, .lbf-next, .lbf-back, .lbf-actions', 'button' ],
	[ '.lbf-error, .lbf-errors-title', 'error' ],
	[ '.lbf-help, .lbf-tip', 'help' ],
	[ '.lbf-choice, .lbf-choices label, input[type="checkbox"], input[type="radio"]', 'choice' ],
	[ '.lbf-label, legend, .lbf-parts label', 'label' ],
	[ '.lbf-progress, .lbf-progress-track, .lbf-progress-text, .lbf-steps', 'progress' ],
	[ '.lbf-section-title, .lbf-page-title', 'section' ],
	[ '.lbf-ico-mark', 'icon' ],
	[ 'input, select, textarea', 'box' ],
	[ '.lbf', 'form' ],
];
const groupAt = ( el ) => ( PLACES.find( ( [ s ] ) => el.closest( s ) && el.closest( '.lbf' ) ) || [] )[ 1 ];

// What the browser can show at once, before the server has answered with the exact look.
function quick( form, design ) {
	rows().forEach( ( { key, type } ) => {
		const v = design[ key ];
		if ( ! v || [ 'choice', 'image', 'icon' ].includes( type ) ) {
			return;
		}
		form.classList.add( 'lbf-d-' + key );
		form.style.setProperty( '--lbf-' + key, type === 'length' && /^\d+(\.\d+)?$/.test( v ) ? v + 'px' : v );
	} );
}

function wear( doc, look ) {
	doc.querySelectorAll( '.lbf' ).forEach( ( form ) => {
		const rest = [ ...form.classList ].filter( ( c ) => ! /^lbf-(p|d|scheme)-|^lbf-(full|flat|bare)$/.test( c ) );
		form.className = [ ...rest, look.class ].join( ' ' );
		[ ...form.style ].filter( ( p ) => p.startsWith( '--lbf-' ) ).forEach( ( p ) => form.style.removeProperty( p ) );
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
			sender.current.elements.liberonda_forms_doc.value = JSON.stringify( latest.current.doc || {} );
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
		inside.querySelectorAll( '.lbf' ).forEach( ( form ) => quick( form, design ) );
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
		const form = inside && inside.querySelector( '.lbf' );
		if ( ! form ) {
			return;
		}
		const view = inside.defaultView;
		// Where it was before loading again; the first time, a little air above the form.
		view.scrollTo( 0, at.current ?? Math.max( 0, form.getBoundingClientRect().top + view.scrollY - 90 ) );
		view.addEventListener( 'scroll', () => ( at.current = view.scrollY ), { passive: true } );
		const style = inside.createElement( 'style' );
		style.textContent = '.lbf-a-hover{outline:2px dashed #0f4a3c!important;outline-offset:3px!important;cursor:pointer!important}';
		inside.head.append( style );
		const clear = () => inside.querySelectorAll( '.lbf-a-hover' ).forEach( ( n ) => n.classList.remove( 'lbf-a-hover' ) );
		inside.addEventListener( 'pointerover', ( e ) => {
			clear();
			const spot = e.target.closest && PLACES.map( ( [ s ] ) => e.target.closest( s ) ).find( Boolean );
			spot && spot.closest( '.lbf' ) && ! spot.matches( '.lbf' ) && spot.classList.add( 'lbf-a-hover' );
		} );
		inside.addEventListener( 'pointerleave', clear );
		inside.addEventListener( 'click', ( e ) => {
			const group = e.target.closest && groupAt( e.target );
			group && latest.current.onPick( group );
			// Links of the theme would leave the preview.
			if ( e.target.closest && ( e.target.closest( 'a' ) || e.target.closest( '.lbf-submit' ) ) ) {
				e.preventDefault();
				e.stopPropagation();
			}
		}, true );
		setReady( ( n ) => n + 1 );
	};

	return (
		<div className={ `lbf-a-live lbf-a-live--${ device }` }>
			<div className="lbf-a-live__bar">
				<Choice label={ __( 'Where', 'liberonda-forms' ) } value={ alone ? 'alone' : 'theme' } onChange={ ( v ) => {
					keep( 'look-alone', v === 'alone' );
					at.current = null;
					setAlone( v === 'alone' );
				} } options={ [ { value: 'theme', label: __( 'In your theme', 'liberonda-forms' ) }, { value: 'alone', label: __( 'Alone', 'liberonda-forms' ) } ] } />
				<p><Icon name="info" size={ 14 } />{ __( 'Click any part of the form to change it.', 'liberonda-forms' ) }</p>
				<Choice label={ __( 'Screen size', 'liberonda-forms' ) } value={ device } onChange={ setDevice } options={ DEVICES().map( ( d ) => ( { ...d, label: <span className="screen-reader-text">{ d.title }</span> } ) ) } />
			</div>
			<form ref={ sender } method="post" action={ address( alone ) } target="lbf-a-live" hidden><input type="hidden" name="liberonda_forms_doc" /></form>
			<div className="lbf-a-live__stage"><iframe ref={ frame } name="lbf-a-live" title={ title } onLoad={ loaded } /></div>
		</div>
	);
}
