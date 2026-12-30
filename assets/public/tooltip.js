// Tooltips of the forms. Without this script they open while the pointer or the focus is on the
// question mark; with it a tap opens and closes them, Esc closes them, and they stay in the page.
( () => {
	const tips = '[data-opf-tip]';
	const text = ( tip ) => tip.querySelector( '.opf-tip-text' );

	const place = ( tip ) => {
		const box = text( tip );
		box.style.setProperty( '--opf-tip-shift', '0px' );
		const at = box.getBoundingClientRect();
		const room = document.documentElement.clientWidth;
		const shift = at.left < 8 ? 8 - at.left : at.right > room - 8 ? room - 8 - at.right : 0;
		box.style.setProperty( '--opf-tip-shift', shift + 'px' );
		tip.classList.toggle( 'opf-tip-below', at.top < 8 );
	};
	const close = ( except ) =>
		document.querySelectorAll( tips + '.opf-open' ).forEach( ( tip ) => tip !== except && tip.classList.remove( 'opf-open' ) );
	const open = ( tip ) => {
		close( tip );
		tip.classList.remove( 'opf-shut', 'opf-tip-below' );
		tip.classList.add( 'opf-open' );
		place( tip );
	};
	const find = ( target ) => ( target.closest ? target.closest( tips ) : null );

	document.addEventListener( 'click', ( event ) => {
		const tip = find( event.target );
		if ( ! tip ) {
			close();
		} else if ( event.target.closest( '.opf-tip-button' ) ) {
			// The focus of this very tap has opened it already.
			if ( tip.classList.contains( 'opf-open' ) && ! tip.dataset.fresh ) {
				tip.classList.remove( 'opf-open' );
				tip.classList.add( 'opf-shut' );
			} else {
				open( tip );
			}
			delete tip.dataset.fresh;
		}
	} );
	document.addEventListener( 'focusin', ( event ) => {
		const tip = find( event.target );
		if ( ! tip ) {
			return close();
		}
		if ( ! tip.classList.contains( 'opf-open' ) ) {
			tip.dataset.fresh = '1';
			setTimeout( () => delete tip.dataset.fresh, 400 );
			open( tip );
		}
	} );
	document.addEventListener( 'focusout', ( event ) => find( event.target )?.classList.remove( 'opf-open', 'opf-shut' ) );
	document.addEventListener( 'pointerover', ( event ) => {
		const tip = 'mouse' === event.pointerType && find( event.target );
		if ( tip && ! tip.classList.contains( 'opf-shut' ) && ! tip.classList.contains( 'opf-open' ) ) {
			tip.dataset.fresh = '1';
			open( tip );
		}
	} );
	document.addEventListener( 'pointerout', ( event ) => {
		const tip = 'mouse' === event.pointerType && find( event.target );
		if ( tip && ! tip.contains( event.relatedTarget ) ) {
			tip.classList.remove( 'opf-shut' );
			delete tip.dataset.fresh;
			if ( ! tip.contains( document.activeElement ) ) {
				tip.classList.remove( 'opf-open' );
			}
		}
	} );
	document.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' === event.key ) {
			document.querySelectorAll( tips ).forEach( ( tip ) => {
				if ( tip.classList.contains( 'opf-open' ) || tip.matches( ':hover, :focus-within' ) ) {
					tip.classList.remove( 'opf-open' );
					tip.classList.add( 'opf-shut' );
				}
			} );
		}
	} );
} )();
