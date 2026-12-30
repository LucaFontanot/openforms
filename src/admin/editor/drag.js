// Dragging by pointer: from the palette onto the form, or within the form.
// The keyboard has its own way (move buttons), so nothing here handles keys.
import { useState, useRef, useCallback } from '../wp';

// How far above or below the form a field may be held while the form scrolls under it.
const OVER = 90;

// kindOf( id ): the type of a field on the canvas.
export function useDrag( canvas, onDrop, kindOf ) {
	const [ ghost, setGhost ] = useState( null );
	const [ target, setTarget ] = useState( null );
	const state = useRef( {} );
	const drop = useRef( onDrop );
	drop.current = onDrop;
	const kind = useRef( kindOf );
	kind.current = kindOf;

	const find = ( x, y, source ) => {
		const box = canvas.current;
		if ( ! box ) {
			return null;
		}
		const area = box.getBoundingClientRect();
		if ( x < area.left || x > area.right || y < area.top - OVER || y > area.bottom + OVER ) {
			return null;
		}
		y = Math.min( Math.max( y, area.top + 1 ), area.bottom - 1 );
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
			return { at: 0, id: null, edge: '' };
		}
		const r = best.getBoundingClientRect();
		const index = Number( best.dataset.ofIndex );
		const id = best.dataset.ofId;
		const rtl = document.documentElement.dir === 'rtl';
		const across = ( rtl ? r.right - x : x - r.left ) / r.width;
		const whole = best.classList.contains( 'of-card--break' );
		const sides = ! whole && y > r.top && y < r.bottom && ! /^(page|section)$/.test( source.type || kind.current( source.id ) );
		// The outer part of a field means "beside it", the rest above or below.
		const shared = r.width < area.width * 0.6;
		const reach = shared ? 0.5 : 0.2;
		if ( sides && across < reach ) {
			return { at: index, id, edge: 'start', side: 'start' };
		}
		if ( sides && across > 1 - reach ) {
			return { at: index + 1, id, edge: 'end', side: 'end' };
		}
		const after = whole || y > r.top + r.height / 2;
		return { at: index + ( after ? 1 : 0 ), id, edge: after ? 'bottom' : 'top' };
	};

	const start = useCallback( ( e, source ) => {
		if ( e.button !== 0 ) {
			return;
		}
		const origin = { x: e.clientX, y: e.clientY };
		let moving = false;
		let at = null;
		let hand = null;
		let timer = 0;
		state.current.dragged = false;
		const look = () => {
			at = find( hand.x, hand.y, source );
			setGhost( { ...hand, source } );
			setTarget( at );
		};
		// The form keeps scrolling while the pointer rests near its edge, faster further out.
		const scroll = () => {
			const box = canvas.current;
			const r = box && box.getBoundingClientRect();
			if ( r && hand.x > r.left && hand.x < r.right ) {
				const up = r.top + 50 - hand.y;
				const down = hand.y - r.bottom + 50;
				const step = up > 0 ? -Math.min( 18, 4 + up / 5 ) : down > 0 ? Math.min( 18, 4 + down / 5 ) : 0;
				const was = box.scrollTop;
				box.scrollTop += step;
				if ( box.scrollTop !== was ) {
					look();
				}
			}
			timer = window.requestAnimationFrame( scroll );
		};
		const move = ( ev ) => {
			if ( ! moving && Math.hypot( ev.clientX - origin.x, ev.clientY - origin.y ) < 6 ) {
				return;
			}
			moving = true;
			state.current.dragged = true;
			ev.preventDefault();
			hand = { x: ev.clientX, y: ev.clientY };
			look();
			if ( ! timer ) {
				timer = window.requestAnimationFrame( scroll );
			}
		};
		const end = ( ev ) => {
			window.cancelAnimationFrame( timer );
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
