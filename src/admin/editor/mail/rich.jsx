// Text with answers in it, written as it will be read: an answer is a chip with its name.
import { h, Fragment, useState, useEffect, useRef, useId, __, sprintf } from '../../wp';
import { cx } from '../../ui';
import { ColorButton } from '../../ui/color-picker';
import { TagMenu, LinkBox } from './rich-menus';
import { tagName } from './helpers';

const TAG = /\{(?:field|form|entry|site|page|user|date|all_fields|download|pdf|calendar|payment)(?::[a-z0-9_.]+)?\}/g;

function chip( tag, fields, page = document ) {
	const el = page.createElement( 'span' );
	const name = tagName( tag, fields );
	el.className = 'lbf-a-tag' + ( name ? '' : ' is-lost' );
	el.contentEditable = 'false';
	el.dataset.tag = tag;
	el.textContent = name || tag;
	return el;
}

const ATTRIBUTES = [ 'href', 'src', 'alt', 'width', 'height' ];

const toHex = ( color ) => {
	const m = /rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/.exec( color );
	return m ? '#' + m.slice( 1, 4 ).map( ( n ) => Number( n ).toString( 16 ).padStart( 2, '0' ) ).join( '' ) : /^#[0-9a-f]{6}$/i.test( color ) ? color : '';
};

// Stored text to what is shown. Tags inside an address stay in the address.
function show( value, fields, line ) {
	const page = new window.DOMParser().parseFromString( line ? '' : String( value || '' ), 'text/html' );
	if ( line ) {
		page.body.textContent = String( value || '' );
	}
	// What the server would drop is dropped before it can run here.
	page.body.querySelectorAll( 'script,style,iframe,object,embed,form,link,meta,svg,math' ).forEach( ( el ) => el.remove() );
	page.body.querySelectorAll( '*' ).forEach( ( el ) => {
		const color = el.style.color && toHex( el.style.color );
		[ ...el.attributes ].forEach( ( a ) => ( ! ATTRIBUTES.includes( a.name ) || /^\s*(javascript|data|vbscript):/i.test( a.value ) ) && el.removeAttribute( a.name ) );
		// A text of somebody else must not lie over the panel.
		if ( color ) {
			el.style.color = color;
		}
	} );
	const walk = page.createTreeWalker( page.body, window.NodeFilter.SHOW_TEXT );
	const nodes = [];
	while ( walk.nextNode() ) {
		nodes.push( walk.currentNode );
	}
	nodes.forEach( ( node ) => {
		const text = node.data;
		let last = 0;
		const parts = [];
		text.replace( TAG, ( tag, at ) => {
			parts.push( text.slice( last, at ), chip( tag, fields, page ) );
			last = at + tag.length;
			return tag;
		} );
		if ( last ) {
			node.replaceWith( ...parts.filter( ( p ) => p !== '' ), text.slice( last ) );
		}
	} );
	return page.body.innerHTML;
}

const KEEP = 'STRONG B EM I U A UL OL LI P BR SPAN H1 H2 H3 BLOCKQUOTE TABLE TBODY THEAD TR TD TH IMG HR'.split( ' ' );
const INLINE = 'B STRONG I EM A SPAN BR U'.split( ' ' );

// What is shown to stored text.
function read( root, line ) {
	const copy = root.cloneNode( true );
	copy.querySelectorAll( '[data-tag]' ).forEach( ( el ) => el.replaceWith( el.dataset.tag ) );
	if ( line ) {
		const text = copy.textContent.replace( /[\s\u00A0]+/g, ' ' );
		return text === ' ' ? '' : text;
	}
	[ ...copy.querySelectorAll( '*' ) ].reverse().forEach( ( el ) => {
		if ( el.tagName === 'DIV' ) {
			const p = document.createElement( 'p' );
			p.append( ...el.childNodes );
			el.replaceWith( p );
			return;
		}
		const color = el.style.color && toHex( el.style.color );
		if ( ! KEEP.includes( el.tagName ) || ( el.tagName === 'SPAN' && ! color ) ) {
			el.replaceWith( ...el.childNodes );
			return;
		}
		[ ...el.attributes ].forEach( ( a ) => ! ATTRIBUTES.includes( a.name ) && el.removeAttribute( a.name ) );
		if ( color ) {
			el.setAttribute( 'style', `color:${ color }` );
		}
	} );
	// Text the browser left outside of any paragraph.
	if ( copy.childNodes.length && [ ...copy.childNodes ].every( ( n ) => n.nodeType === 3 || INLINE.includes( n.tagName ) ) ) {
		const p = document.createElement( 'p' );
		p.append( ...copy.childNodes );
		copy.append( p );
	}
	return copy.textContent.trim() || copy.querySelector( 'img,hr' ) ? copy.innerHTML : '';
}

const DRAWN = {
	link: 'M10 14a4 4 0 0 0 6 .4l3-3a4.2 4.2 0 0 0-6-6l-1.6 1.6M14 10a4 4 0 0 0-6-.4l-3 3a4.2 4.2 0 0 0 6 6l1.6-1.6',
	dots: 'M10 6h10M10 12h10M10 18h10M4.5 6h.01M4.5 12h.01M4.5 18h.01',
	numbers: 'M11 6h9M11 12h9M11 18h9M4 4.5l1.5-.8V9M3.800 14.400c.3-1.600 3-1.400 2.700.2-.2 1-2.700 2.400-2.700 3.400h2.900',
};
const Draw = ( { name } ) => <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={ DRAWN[ name ] } /></svg>;

/**
 * line: one line of plain text. bare: no frame, for text on the drawing of an e-mail.
 * onSlash: "/" in an empty text. onEmptyBack: Backspace in an empty text.
 */
// A text that cannot hold an answer has no fields to offer.
const NONE = [];
export function Rich( { label, help, value = '', onChange, fields = NONE, line, bare, placeholder, style, onSlash, onEmptyBack, autoFocus, optional } ) {
	const ref = useRef();
	const sent = useRef( null );
	const spot = useRef( null );
	const [ menu, setMenu ] = useState( null );
	const [ link, setLink ] = useState( null );
	const id = useId();

	useEffect( () => {
		if ( value !== sent.current ) {
			ref.current.innerHTML = show( value, fields, line );
			sent.current = value;
		}
	}, [ value ] );
	// A field that was renamed renames its chips.
	const names = fields.map( ( f ) => f.key + f.label ).join();
	useEffect( () => {
		ref.current.querySelectorAll( '[data-tag]' ).forEach( ( el ) => {
			const name = tagName( el.dataset.tag, fields );
			el.textContent = name || el.dataset.tag;
			el.classList.toggle( 'is-lost', ! name );
		} );
	}, [ names ] );
	useEffect( () => {
		if ( autoFocus ) {
			ref.current.focus();
			// The sample words of a new block give way to the first letter typed.
			const all = document.createRange();
			all.selectNodeContents( ref.current );
			select( all );
			mark();
		}
	}, [] );

	const emit = () => {
		const next = read( ref.current, line );
		sent.current = next;
		onChange( next );
	};
	const mark = () => {
		const s = window.getSelection();
		if ( s.rangeCount && ref.current && ref.current.contains( s.anchorNode ) ) {
			spot.current = s.getRangeAt( 0 ).cloneRange();
		}
	};
	const select = ( range ) => {
		const s = window.getSelection();
		s.removeAllRanges();
		s.addRange( range );
	};
	const back = () => {
		const kept = spot.current;
		ref.current.focus();
		if ( kept && ref.current.contains( kept.startContainer ) ) {
			spot.current = kept;
		} else {
			const last = ref.current.lastElementChild;
			spot.current = document.createRange();
			spot.current.selectNodeContents( last && last.tagName === 'P' ? last : ref.current );
			spot.current.collapse( false );
		}
		select( spot.current );
	};
	const insert = ( tag ) => {
		setMenu( null );
		back();
		const range = spot.current;
		range.deleteContents();
		// A place for the caret after the chip.
		const space = document.createTextNode( '\u00A0' );
		range.insertNode( space );
		range.insertNode( chip( tag, fields ) );
		range.setStartAfter( space );
		range.collapse( true );
		select( range );
		mark();
		emit();
	};
	const run = ( command, data ) => {
		back();
		document.execCommand( 'styleWithCSS', false, command === 'foreColor' );
		document.execCommand( command, false, data );
		mark();
		emit();
	};
	const openLink = ( anchor ) => {
		mark();
		const node = spot.current && spot.current.startContainer;
		const a = node && ( node.nodeType === 1 ? node : node.parentElement ).closest( 'a' );
		const mine = a && ref.current.contains( a ) ? a : null;
		setLink( { anchor, a: mine, url: mine ? mine.getAttribute( 'href' ) : '' } );
	};
	const saveLink = ( url ) => {
		const { a } = link;
		setLink( null );
		if ( a && ref.current.contains( a ) ) {
			if ( url ) {
				a.setAttribute( 'href', url );
			} else {
				a.replaceWith( ...a.childNodes );
			}
			back();
			emit();
		} else if ( url ) {
			back();
			if ( spot.current.collapsed ) {
				const el = document.createElement( 'a' );
				el.setAttribute( 'href', url );
				el.textContent = url.replace( /^(https?:\/\/|mailto:|tel:)/, '' ).replace( /\/$/, '' );
				spot.current.insertNode( el );
				emit();
			} else {
				run( 'createLink', url );
			}
		}
	};
	const keys = ( e ) => {
		const empty = ! ref.current.textContent.trim();
		if ( line && e.key === 'Enter' ) {
			e.preventDefault();
		} else if ( e.key === '{' ) {
			e.preventDefault();
			mark();
			setMenu( ref.current );
		} else if ( e.key === '/' && empty && onSlash ) {
			e.preventDefault();
			onSlash( ref.current );
		} else if ( e.key === 'Backspace' && empty && onEmptyBack ) {
			e.preventDefault();
			onEmptyBack();
		} else if ( ! line && ( e.ctrlKey || e.metaKey ) && e.key.toLowerCase() === 'k' ) {
			e.preventDefault();
			openLink( ref.current );
		}
	};
	// Buttons must not take the caret away from the text.
	const tool = ( name, content, action ) => <button type="button" className="lbf-a-tool" aria-label={ name } title={ name } onMouseDown={ ( e ) => e.preventDefault() } onClick={ action }>{ content }</button>;
	const Tag = bare ? 'div' : 'span';
	return (
		<div className={ cx( 'lbf-a-rich', line && 'lbf-a-rich--line', bare && 'lbf-a-rich--bare' ) }>
			{ ! bare && <Tag className="lbf-a-rich__label" id={ id } onClick={ () => ref.current.focus() }>{ label }{ optional && <span className="lbf-a-field__opt">{ __( 'optional', 'liberonda-forms' ) }</span> }</Tag> }
			<div className="lbf-a-rich__box">
				<div
					ref={ ref }
					className="lbf-a-rich__text"
					contentEditable
					suppressContentEditableWarning
					role="textbox"
					tabIndex={ 0 }
					dir="auto"
					style={ style }
					aria-multiline={ ! line }
					aria-label={ bare ? label : undefined }
					aria-labelledby={ bare ? undefined : id }
					aria-describedby={ help ? id + '-d' : undefined }
					data-placeholder={ placeholder }
					data-empty={ ! value || undefined }
					onInput={ emit }
					onKeyDown={ keys }
					onKeyUp={ mark }
					onMouseUp={ mark }
					onFocus={ () => document.execCommand( 'defaultParagraphSeparator', false, 'p' ) }
					onBlur={ mark }
					onPaste={ ( e ) => {
						e.preventDefault();
						const text = e.clipboardData.getData( 'text/plain' );
						document.execCommand( 'insertText', false, line ? text.replace( /\s+/g, ' ' ) : text );
					} }
					onDrop={ ( e ) => e.preventDefault() }
				/>
				<div className="lbf-a-rich__tools" role="group" aria-label={ sprintf( __( 'Tools for %s', 'liberonda-forms' ), label ) }>
					{ ! line && (
						<Fragment>
							{ tool( __( 'Bold', 'liberonda-forms' ), <b>B</b>, () => run( 'bold' ) ) }
							{ tool( __( 'Italic', 'liberonda-forms' ), <i>I</i>, () => run( 'italic' ) ) }
							{ tool( __( 'Link', 'liberonda-forms' ), <Draw name="link" />, ( e ) => openLink( e.currentTarget ) ) }
							{ tool( __( 'List with dots', 'liberonda-forms' ), <Draw name="dots" />, () => run( 'insertUnorderedList' ) ) }
							{ tool( __( 'List with numbers', 'liberonda-forms' ), <Draw name="numbers" />, () => run( 'insertOrderedList' ) ) }
							<span className="lbf-a-tool--color" onMouseDownCapture={ mark }><ColorButton label={ __( 'Text colour', 'liberonda-forms' ) } value="" fallback="#122b23" onChange={ ( v ) => run( 'foreColor', v.slice( 0, 7 ) ) } /></span>
						</Fragment>
					) }
					<button type="button" className="lbf-a-tool lbf-a-tool--tag" aria-haspopup="dialog" onMouseDown={ ( e ) => e.preventDefault() } onClick={ ( e ) => {
						mark();
						setMenu( e.currentTarget );
					} }>{ __( 'Insert answer', 'liberonda-forms' ) }<span className="screen-reader-text"> { sprintf( __( 'into %s', 'liberonda-forms' ), label ) }</span></button>
				</div>
			</div>
			{ help && <p id={ id + '-d' } className="lbf-a-field__help">{ help }</p> }
			{ menu && <TagMenu anchor={ menu } fields={ fields } all={ ! line } onPick={ insert } onClose={ () => setMenu( null ) } /> }
			{ link && <LinkBox anchor={ link.anchor } url={ link.url } fields={ fields } onSave={ saveLink } onClose={ () => setLink( null ) } /> }
		</div>
	);
}
