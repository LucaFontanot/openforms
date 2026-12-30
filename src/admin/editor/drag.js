// Dragging by pointer: from the palette onto the form, or within the form.
// The keyboard has its own way (move buttons), so nothing here handles keys.
import { useState, useRef, useCallback } from '../wp';

export function useDrag( canvas, onDrop ) {
	const [ ghost, setGhost ] = useState( null );
	const [ target, setTarget ] = useState( null );
	const state = useRef( {} );
	const drop = useRef( onDrop );
	drop.current = onDrop;

	const find = ( x, y ) => {
		const box = canvas.current;
		if ( ! box ) {
			return null;
		}
		const area = box.getBoundingClientRect();
		if ( x < area.left || x > area.right || y < area.top || y > area.bottom ) {
			return null;
		}
		const cards = [ ...box.querySelectorAll( '[data-of-index]' ) ];
		let best = null;
		let distance = Infinity;
		cards.forEach( ( card ) => {
			const r = card.getBoundingClientRect();
			const dx = x < r.left ? r.left - x : x > r.right ? x - r.right : 0;
			const dy = y < r.top ? r.top - y : y > r.bottom ? y - r.bottom : 0;
			const d = dy * 4 + dx;
			if ( d < distance ) {
				distance = d;
				best = card;
			}
		} );
		if ( ! best ) {
			return 0;
		}
		const r = best.getBoundingClientRect();
		const full = r.width > area.width * 0.75;
		const rtl = document.documentElement.dir === 'rtl';
		const after = full ? y > r.top + r.height / 2 : rtl ? x < r.left + r.width / 2 : x > r.left + r.width / 2;
		return Number( best.dataset.ofIndex ) + ( after ? 1 : 0 );
	};

	const start = useCallback( ( e, source ) => {
		if ( e.button !== 0 ) {
			return;
		}
		const origin = { x: e.clientX, y: e.clientY };
		let moving = false;
		let at = null;
		state.current.dragged = false;
		const move = ( ev ) => {
			if ( ! moving && Math.hypot( ev.clientX - origin.x, ev.clientY - origin.y ) < 6 ) {
				return;
			}
			moving = true;
			state.current.dragged = true;
			ev.preventDefault();
			// Scroll the form when the pointer nears its edges.
			const box = canvas.current;
			if ( box ) {
				const r = box.getBoundingClientRect();
				if ( ev.clientY < r.top + 50 ) {
					box.scrollTop -= 14;
				} else if ( ev.clientY > r.bottom - 50 ) {
					box.scrollTop += 14;
				}
			}
			at = find( ev.clientX, ev.clientY );
			setGhost( { x: ev.clientX, y: ev.clientY, source } );
			setTarget( at );
		};
		const end = ( ev ) => {
			window.removeEventListener( 'pointermove', move );
			window.removeEventListener( 'pointerup', end );
			window.removeEventListener( 'pointercancel', end );
			window.removeEventListener( 'keydown', cancel );
			setGhost( null );
			setTarget( null );
			if ( moving && at !== null && ev.type === 'pointerup' ) {
				drop.current( source, at );
			}
		};
		const cancel = ( ev ) => ev.key === 'Escape' && end( { type: 'cancel' } );
		window.addEventListener( 'pointermove', move );
		window.addEventListener( 'pointerup', end );
		window.addEventListener( 'pointercancel', end );
		window.addEventListener( 'keydown', cancel );
	}, [] );

	// A click that ends a drag is not a click.
	const clicked = useCallback( () => ! state.current.dragged || ( state.current.dragged = false ), [] );

	return { ghost, target, start, clicked };
}
