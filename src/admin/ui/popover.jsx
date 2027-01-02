// A small panel beside the control that opened it.
import { h, useState, useEffect, useLayoutEffect, useRef, createPortal } from '../wp';
import { cx } from './index';

const FOCUS = 'input:not([disabled]):not([type="hidden"]), button:not([disabled]):not([tabindex="-1"]), select, textarea, a[href], [tabindex="0"]';

// anchor: an element, or { x, y } in the window.
export function Popover( { anchor, onClose, children, label, width = 280, className, side = 'bottom', focus = true } ) {
	const ref = useRef();
	const [ place, setPlace ] = useState( null );
	const box = () => ( anchor && anchor.getBoundingClientRect ? anchor.getBoundingClientRect() : { left: anchor.x, right: anchor.x, top: anchor.y, bottom: anchor.y, width: 0 } );
	const put = () => {
		const el = ref.current;
		if ( ! el ) {
			return;
		}
		const a = box();
		const rtl = document.documentElement.dir === 'rtl';
		const high = el.offsetHeight;
		const wide = Math.min( width + 24, window.innerWidth - 16 ); // With the padding of the box.
		let left;
		let top;
		if ( side === 'side' ) {
			// Where there is more room: a panel on the left opens to the right, and the other way round.
			left = a.left > window.innerWidth - a.right ? a.left - wide - 10 : a.right + 10;
			top = a.top - 12;
		} else {
			left = rtl ? a.right - wide : a.left;
			top = a.bottom + 6 + high > window.innerHeight - 8 && a.top - high - 6 > 8 ? a.top - high - 6 : a.bottom + 6;
		}
		setPlace( {
			left: Math.round( Math.min( Math.max( 8, left ), window.innerWidth - wide - 8 ) ),
			top: Math.round( Math.max( 8, Math.min( top, window.innerHeight - high - 8 ) ) ),
			width: wide,
		} );
	};
	useLayoutEffect( put, [] );
	useEffect( () => {
		const el = ref.current;
		const before = document.activeElement;
		if ( focus ) {
			const first = el.querySelector( '[data-lbf-a-first]' ) || el.querySelector( FOCUS );
			first && first.focus( { preventScroll: true } );
		}
		const sized = window.ResizeObserver && new window.ResizeObserver( put );
		sized && sized.observe( el );
		const away = ( e ) => {
			const path = e.composedPath ? e.composedPath() : [];
			// Another panel opened from this one lies outside it in the page, not in meaning.
			if ( path.includes( el ) || path.includes( anchor ) || path.some( ( n ) => n.dataset && n.dataset.lbfAPopover && Number( n.dataset.lbfAPopover ) > Number( el.dataset.lbfAPopover ) ) ) {
				return;
			}
			onCloseRef.current();
		};
		window.addEventListener( 'pointerdown', away, true );
		window.addEventListener( 'resize', put );
		return () => {
			sized && sized.disconnect();
			window.removeEventListener( 'pointerdown', away, true );
			window.removeEventListener( 'resize', put );
			const active = document.activeElement;
			if ( focus && ( active === document.body || el.contains( active ) ) && before && before.isConnected ) {
				before.focus( { preventScroll: true } );
			}
		};
	}, [] );
	const onCloseRef = useRef( onClose );
	onCloseRef.current = onClose;
	const depth = useRef( document.querySelectorAll( '[data-lbf-a-popover]' ).length + 1 );
	// An open dialog covers everything else: the panel must be inside it.
	const root = useRef( ( anchor && anchor.closest && anchor.closest( 'dialog[open]' ) ) || document.body );
	return createPortal(
		<div
			ref={ ref }
			data-lbf-a-popover={ depth.current }
			className={ cx( 'lbf-a-app lbf-a-popover', className ) }
			role="dialog"
			aria-label={ label }
			// See-through, not hidden: what is hidden cannot take the focus.
			style={ place ? { left: place.left, top: place.top, width: place.width } : { opacity: 0, width } }
			onKeyDown={ ( e ) => {
				if ( e.key === 'Escape' ) {
					e.stopPropagation();
					e.preventDefault();
					onClose();
				} else if ( e.key === 'Tab' && focus ) {
					const all = [ ...ref.current.querySelectorAll( FOCUS ) ].filter( ( x ) => x.getClientRects().length );
					const at = all.indexOf( document.activeElement );
					if ( ( e.shiftKey && at <= 0 ) || ( ! e.shiftKey && at === all.length - 1 ) ) {
						e.preventDefault();
						( all[ e.shiftKey ? all.length - 1 : 0 ] || ref.current ).focus();
					}
				}
			} }
		>{ children }</div>,
		root.current
	);
}

// A button and the panel it opens; children get a way to close it.
export function Drop( { button, children, label, width, side, className } ) {
	const [ at, setAt ] = useState( null );
	return (
		<span className="lbf-a-drop">
			{ button( { onClick: ( e ) => setAt( at ? null : e.currentTarget ), 'aria-expanded': !! at, 'aria-haspopup': 'dialog' } ) }
			{ at && <Popover anchor={ at } label={ label } width={ width } side={ side } className={ className } onClose={ () => setAt( null ) }>{ children( () => setAt( null ) ) }</Popover> }
		</span>
	);
}
