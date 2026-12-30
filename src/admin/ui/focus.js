// Keeps the keyboard somewhere sensible: when the focused element goes away or
// is locked for a moment, focus moves to its neighbour, never to the page body.
const WANTED = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), summary, [tabindex="0"]';

export function keepFocus( root ) {
	let last = null;
	let trail = [];
	let locked = false;
	const remember = ( el ) => {
		last = el;
		locked = false;
		trail = [];
		for ( let node = el; node && node !== root && node.parentElement; node = node.parentElement ) {
			trail.push( { parent: node.parentElement, index: Array.prototype.indexOf.call( node.parentElement.children, node ) } );
		}
	};
	const visible = ( el ) => el.getClientRects().length > 0;
	const neighbour = () => {
		for ( const { parent, index } of trail ) {
			if ( ! parent.isConnected ) {
				continue;
			}
			const siblings = Array.from( parent.children );
			// The one now in its place, then those after, then those before.
			const order = siblings.slice( index ).concat( siblings.slice( 0, index ).reverse() );
			for ( const sibling of order ) {
				const found = [ sibling, ...sibling.querySelectorAll( WANTED ) ].find( ( el ) => el.matches( WANTED ) && visible( el ) );
				if ( found ) {
					return found;
				}
			}
		}
		return root.querySelector( WANTED );
	};
	const check = () => {
		if ( ! last || ( document.activeElement && document.activeElement !== document.body ) || document.querySelector( 'dialog[open]' ) ) {
			return;
		}
		// Gone, or switched off for good (not merely while a request runs).
		if ( ! last.isConnected || ( last.disabled && ! last.getAttribute( 'aria-busy' ) ) ) {
			const next = neighbour();
			if ( next ) {
				next.focus();
			}
		} else if ( locked && ! last.disabled ) {
			last.focus( { preventScroll: true } );
		}
	};
	root.addEventListener( 'focusin', ( e ) => remember( e.target ) );
	new window.MutationObserver( () => {
		locked = locked || !! ( last && last.isConnected && last.disabled );
		window.requestAnimationFrame( check );
	} ).observe( document.body, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'disabled', 'aria-busy' ] } );
}
