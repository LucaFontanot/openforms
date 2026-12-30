// The real form inside the panel. It lives in a shadow tree: its styles and those of the theme
// reach nothing else, and those of the panel do not reach it.
import { h, useState, useEffect, useLayoutEffect, useRef } from '../wp';
import { get } from '../api';
import { dress } from './dress';

const OWN = `
:host { display: block; }
.of-stage { margin: 0; padding: var(--of-air, 40px); min-height: 100%; text-align: start; }
.of-stage > .opf { max-width: none; margin: 0; }
.of-stage * { animation-duration: 0s !important; }
.opf-trap, .opf-preview-note, .opf-messages { display: none !important; }
.of-stage--pages .opf-actions [hidden] { display: inline-flex !important; }
.of-editing { visibility: hidden !important; }
input.of-editing, textarea.of-editing { visibility: visible !important; }
.of-editing::placeholder { opacity: 0 !important; }
.of-stub { grid-column: 1 / -1; display: flex; align-items: center; min-height: 36px; padding: 6px 14px; border: 1.5px dashed #a8bab3; border-radius: 8px; background: rgb(255 255 255 / .7); color: #4f625a; font: 500 14px/1.4 system-ui, sans-serif; }
.of-stub--break { gap: 12px; min-height: 28px; margin: 8px 0 14px; padding: 0; border: 0; background: none; font-weight: 600; }
.of-stub--break::before, .of-stub--break::after { content: ""; flex: 1; border-top: 1.5px dashed #8fbfa8; }
`;

const sheetOf = ( text, base ) => {
	const sheet = new window.CSSStyleSheet();
	sheet.replaceSync( base ? text.replace( /url\((['"]?)(?!data:|https?:|\/|#)([^'")]+)\1\)/g, ( all, q, path ) => `url("${ new URL( path, base ) }")` ) : text );
	return sheet;
};

// Asked once for the whole page: the style sheet of the forms and the styles of the theme.
let styles;
const load = () => {
	styles = styles || get( '/render/theme' ).then( async ( out ) => {
		if ( out.faces ) {
			const el = document.createElement( 'style' );
			el.textContent = out.faces;
			document.head.append( el );
		}
		const text = ( url ) => window.fetch( url ).then( ( r ) => ( r.ok ? r.text() : '' ) ).catch( () => '' );
		const files = await Promise.all( out.files.map( text ) );
		const forms = await Promise.all( out.forms.map( text ) );
		return {
			theme: [ ...files.map( ( css, i ) => sheetOf( css, out.files[ i ] ) ), sheetOf( out.css ) ],
			forms: forms.map( ( css, i ) => sheetOf( css, out.forms[ i ] ) ),
			own: sheetOf( OWN ),
		};
	} );
	// Asked again next time, when the site did not answer.
	styles.catch( () => ( styles = null ) );
	return styles;
};

// Font faces only work in the page itself, not in a shadow tree.
export const addFonts = ( urls ) => Object.values( urls || {} ).forEach( ( href ) => {
	if ( ! [ ...document.querySelectorAll( 'link[data-of-font]' ) ].some( ( l ) => l.dataset.ofFont === href ) ) {
		const link = Object.assign( document.createElement( 'link' ), { rel: 'stylesheet', href } );
		link.dataset.ofFont = href;
		document.head.append( link );
	}
} );

// html: the form as the server draws it. onDraw( stage ) runs after each drawing, before it is seen.
export function Stage( { html, look, alone, pages, air, onDraw, innerRef } ) {
	const host = useRef();
	const stage = useRef();
	const [ ready, setReady ] = useState( false );
	useLayoutEffect( () => {
		const root = host.current.shadowRoot || host.current.attachShadow( { mode: 'open' } );
		if ( ! stage.current ) {
			stage.current = document.createElement( 'div' );
			root.append( stage.current );
		}
		if ( innerRef ) {
			innerRef.current = stage.current;
		}
	}, [] );
	useEffect( () => {
		let gone = false;
		load().then( ( s ) => {
			if ( ! gone ) {
				host.current.shadowRoot.adoptedStyleSheets = [ ...( alone ? [] : s.theme ), ...s.forms, s.own ];
				setReady( true );
			}
		}, () => {} );
		return () => {
			gone = true;
		};
	}, [ alone ] );
	useLayoutEffect( () => {
		stage.current.innerHTML = html || '';
		dress( stage.current );
	}, [ html ] );
	useLayoutEffect( () => {
		const form = stage.current.querySelector( '.opf' );
		if ( look && form ) {
			form.className = 'opf opf-whole ' + look.class;
			form.setAttribute( 'style', look.style || '' );
			addFonts( look.fonts );
		}
		stage.current.className = 'of-stage' + ( pages ? ' of-stage--pages' : '' );
		ready && onDraw && onDraw( stage.current );
	} );
	return <div ref={ host } className="of-stagehost" style={ { '--of-air': air, visibility: ready ? undefined : 'hidden' } } aria-hidden="true" inert="" />;
}
