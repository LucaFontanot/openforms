// Where the words of the document are in the drawing, so that typing shows at once and a click
// on a word can edit it. The drawing is never read back: the document is the only source.
import { __, sprintf } from '../wp';
import { fieldType } from './model';
import { flat, inside, isGroup as repeats } from './inside';

const isPage = ( f ) => f.type === 'page';
const isGroup = ( f ) => f.type === 'page' || f.type === 'section';

export const elementOf = ( stage, f ) => {
	const key = window.CSS.escape( f.key );
	// In a row of a repeating group the name says the group and the row too: "people][0][name".
	return stage.querySelector( `[data-lbf-field="${ key }"], [data-lbf-section="${ key }"], [data-lbf-page="${ key }"]` ) || stage.querySelector( `[data-lbf-field$="][${ key }"]` );
};

// Texts of one field, as path => text. Paths: "label", "part_labels.first", "options.2".
export function wordsOf( f ) {
	const parts = fieldType( f.type ).parts || {};
	const out = { label: f.label, help: f.help };
	( f.options || [] ).forEach( ( o, i ) => {
		out[ 'options.' + i ] = o.label;
	} );
	Object.keys( parts ).forEach( ( p ) => {
		out[ 'part_labels.' + p ] = ( f.part_labels || {} )[ p ] || parts[ p ];
	} );
	return out;
}

export function readPath( f, path ) {
	const [ key, sub ] = path.split( '.' );
	if ( key === 'options' ) {
		return ( ( f.options || [] )[ sub ] || {} ).label || '';
	}
	return sub ? ( f[ key ] || {} )[ sub ] || ( key === 'part_labels' ? ( fieldType( f.type ).parts || {} )[ sub ] : '' ) || '' : f[ key ] || '';
}

function textNode( el, text, taken ) {
	const wanted = String( text || '' ).trim();
	if ( ! wanted ) {
		return null;
	}
	const { SHOW_TEXT, SHOW_ELEMENT, FILTER_REJECT, FILTER_SKIP, FILTER_ACCEPT } = window.NodeFilter;
	const walker = document.createTreeWalker( el, SHOW_TEXT | SHOW_ELEMENT, {
		acceptNode: ( n ) => {
			if ( n.nodeType === 1 ) {
				return n.matches( '.lbf-sr, option, .lbf-fields, .lbf-a-stub' ) ? FILTER_REJECT : FILTER_SKIP;
			}
			return FILTER_ACCEPT;
		},
	} );
	for ( let n = walker.nextNode(); n; n = walker.nextNode() ) {
		if ( ! taken.has( n ) && n.data.trim() === wanted ) {
			taken.add( n );
			return n;
		}
	}
	return null;
}

const BOX = 'input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]):not([type="date"]):not([type="time"]):not([type="range"]):not([type="file"]):not([type="color"]), textarea';

// Every word that can be typed over: "field id|path" => { node } or { input }.
export function findMarks( stage, doc ) {
	const marks = new Map();
	flat( doc.fields ).forEach( ( f ) => {
		const el = elementOf( stage, f );
		if ( ! el ) {
			return;
		}
		const taken = new Set();
		Object.entries( wordsOf( f ) ).forEach( ( [ path, text ] ) => {
			const node = textNode( el, text, taken );
			node && marks.set( f.id + '|' + path, { node } );
		} );
		if ( isGroup( f ) || repeats( f ) || f.type === 'hidden' ) {
			return;
		}
		el.querySelectorAll( '[data-lbf-part]' ).forEach( ( part ) => {
			const input = part.querySelector( BOX );
			input && marks.set( f.id + '|part_placeholders.' + part.dataset.lbfPart, { input } );
		} );
		const input = el.querySelector( BOX );
		if ( input && ! input.closest( '[data-lbf-part]' ) && ! ( f.options || [] ).length ) {
			marks.set( f.id + '|placeholder', { input } );
		}
	} );
	const actions = [ ...stage.querySelectorAll( '.lbf-actions' ) ].pop();
	[ 'submit', 'next', 'back' ].forEach( ( key ) => {
		const button = actions && actions.querySelector( `.lbf-${ key }` );
		const node = button && [ ...button.childNodes ].find( ( n ) => n.nodeType === 3 && n.data.trim() );
		node && marks.set( 'form|' + key, { node, button } );
	} );
	return marks;
}

// Writes the words of the document over those of an older drawing.
export function freshen( stage, marks, doc ) {
	flat( doc.fields ).forEach( ( f ) => {
		const el = elementOf( stage, f );
		const width = 'lbf-w-' + ( f.width || 'full' );
		if ( el && ! isGroup( f ) && f.type !== 'hidden' && ! el.classList.contains( width ) ) {
			[ ...el.classList ].filter( ( c ) => /^lbf-w-/.test( c ) ).forEach( ( c ) => el.classList.remove( c ) );
			el.classList.add( width );
		}
	} );
	marks.forEach( ( mark, id ) => {
		const [ owner, path ] = id.split( '|' );
		const f = owner !== 'form' && flat( doc.fields ).find( ( x ) => x.id === owner );
		if ( owner !== 'form' && ! f ) {
			return;
		}
		if ( mark.input ) {
			const text = readPath( f, path );
			if ( mark.input.placeholder !== text ) {
				mark.input.placeholder = text;
			}
			return;
		}
		const text = f ? readPath( f, path ) : doc.settings[ path ];
		// Markup is drawn by the server only.
		if ( text && ! /[<[]/.test( text ) && mark.node.data.trim() !== String( text ).trim() ) {
			mark.node.data = text + ( /\s$/.test( mark.node.data ) ? ' ' : '' );
		}
	} );
}

// What visitors do not see still needs a place where it can be picked: hidden fields, breaks
// between pages, sections without a title, fields the drawing does not have yet.
export function addStubs( stage, doc ) {
	stage.querySelectorAll( '.lbf-a-stub' ).forEach( ( n ) => n.remove() );
	const all = stage.querySelector( '.lbf-body' ) || stage.querySelector( '.lbf-fields' );
	let pages = 0;
	const lay = ( fields, body ) => {
		let before = null;
		fields.forEach( ( f ) => {
			before = stand( f, body, before ) || before;
		} );
	};
	const stand = ( f, body, before ) => {
		let el = elementOf( stage, f );
		pages += isPage( f ) ? 1 : 0;
		const make = ( text, kind ) => {
			const stub = document.createElement( 'div' );
			stub.className = 'lbf-a-stub' + ( kind ? ' lbf-a-stub--' + kind : '' );
			stub.dataset.lbfAStub = f.id;
			stub.textContent = text;
			return stub;
		};
		if ( el && isPage( f ) ) {
			el.prepend( make( sprintf( __( 'Page %d', 'liberonda-forms' ), pages ), 'break' ) );
		} else if ( el && f.type === 'section' && ! f.label ) {
			el.prepend( make( __( 'Section without a title', 'liberonda-forms' ) ) );
		} else if ( body && ( ! el || f.type === 'hidden' || ! el.getClientRects().length ) ) {
			const t = fieldType( f.type );
			el = make( isPage( f ) ? sprintf( __( 'Page %d', 'liberonda-forms' ), pages ) : f.type === 'hidden' ? sprintf( __( '%s: visitors do not see it', 'liberonda-forms' ), f.label || t.name ) : f.label || t.name, isPage( f ) && 'break' );
			const inner = before && before.matches( '[data-lbf-page], [data-lbf-section]' ) && before.querySelector( '.lbf-fields' );
			if ( inner ) {
				inner.prepend( el );
			} else if ( before ) {
				before.after( el );
			} else {
				body.prepend( el );
			}
		}
		// The fields of a repeating group, in the first of its rows.
		const row = el && repeats( f ) && el.querySelector( '.lbf-row-fields' );
		if ( row && inside( f ).length ) {
			lay( f.fields, row );
		} else if ( row ) {
			const empty = make( __( 'Nothing to fill in yet: add a field here.', 'liberonda-forms' ) );
			delete empty.dataset.lbfAStub;
			row.prepend( empty );
		}
		return el;
	};
	lay( doc.fields, all );
}

// The rectangle of each field inside the sheet; of a section, a page or a repeating group, only
// its heading. "all" is the height of a whole group.
export function measure( stage, doc, sheet ) {
	const base = sheet.getBoundingClientRect();
	const boxes = {};
	flat( doc.fields ).forEach( ( f ) => {
		const stub = stage.querySelector( `[data-lbf-a-stub="${ f.id }"]` );
		const el = elementOf( stage, f );
		const whole = isGroup( f ) && el ? el : stub || el;
		if ( ! whole ) {
			return;
		}
		const r = whole.getBoundingClientRect();
		let bottom = r.bottom;
		if ( isGroup( f ) && el ) {
			const inner = el.querySelector( '.lbf-fields' );
			bottom = inner ? Math.max( r.top + 28, inner.getBoundingClientRect().top - 6 ) : r.bottom;
		}
		const rows = el && repeats( f ) && el.querySelector( '[data-lbf-rows]' );
		if ( rows ) {
			bottom = Math.max( r.top + 24, rows.getBoundingClientRect().top - 6 );
		}
		boxes[ f.id ] = { x: Math.round( r.left - base.left ), y: Math.round( r.top - base.top ), w: Math.round( r.width ), h: Math.round( Math.max( 24, bottom - r.top ) ), ...( rows ? { all: Math.round( r.height ) } : {} ) };
	} );
	return boxes;
}

export const markRect = ( mark ) => {
	if ( mark.input ) {
		return mark.input.getBoundingClientRect();
	}
	const range = document.createRange();
	range.selectNodeContents( mark.node );
	return range.getBoundingClientRect();
};

// The mark under a point of the window.
export function markAt( marks, x, y, owner ) {
	for ( const [ id, mark ] of marks ) {
		if ( id.startsWith( owner + '|' ) ) {
			const r = markRect( mark );
			if ( r.width && x >= r.left - 3 && x <= r.right + 6 && y >= r.top - 3 && y <= r.bottom + 3 ) {
				return id;
			}
		}
	}
	return null;
}
