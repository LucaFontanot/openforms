// Tooltips of the forms. Without this script they open while the pointer or the focus is on the
// question mark; with it a tap opens and closes them, Esc closes them, and they stay in the page.
( () => {
	const tips = '[data-lbf-tip]';
	const text = ( tip ) => tip.querySelector( '.lbf-tip-text' );

	const place = ( tip ) => {
		const box = text( tip );
		box.style.setProperty( '--lbf-tip-shift', '0px' );
		const at = box.getBoundingClientRect();
		const room = document.documentElement.clientWidth;
		const shift = at.left < 8 ? 8 - at.left : at.right > room - 8 ? room - 8 - at.right : 0;
		box.style.setProperty( '--lbf-tip-shift', shift + 'px' );
		tip.classList.toggle( 'lbf-tip-below', at.top < 8 );
	};
	const close = ( except ) =>
		document.querySelectorAll( tips + '.lbf-open' ).forEach( ( tip ) => tip !== except && tip.classList.remove( 'lbf-open' ) );
	const open = ( tip ) => {
		close( tip );
		tip.classList.remove( 'lbf-shut', 'lbf-tip-below' );
		tip.classList.add( 'lbf-open' );
		place( tip );
	};
	const find = ( target ) => ( target.closest ? target.closest( tips ) : null );

	document.addEventListener( 'click', ( event ) => {
		const tip = find( event.target );
		if ( ! tip ) {
			close();
		} else if ( event.target.closest( '.lbf-tip-button' ) ) {
			// The focus of this very tap has opened it already.
			if ( tip.classList.contains( 'lbf-open' ) && ! tip.dataset.fresh ) {
				tip.classList.remove( 'lbf-open' );
				tip.classList.add( 'lbf-shut' );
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
		if ( ! tip.classList.contains( 'lbf-open' ) ) {
			tip.dataset.fresh = '1';
			setTimeout( () => delete tip.dataset.fresh, 400 );
			open( tip );
		}
	} );
	document.addEventListener( 'focusout', ( event ) => find( event.target )?.classList.remove( 'lbf-open', 'lbf-shut' ) );
	document.addEventListener( 'pointerover', ( event ) => {
		const tip = 'mouse' === event.pointerType && find( event.target );
		if ( tip && ! tip.classList.contains( 'lbf-shut' ) && ! tip.classList.contains( 'lbf-open' ) ) {
			tip.dataset.fresh = '1';
			open( tip );
		}
	} );
	document.addEventListener( 'pointerout', ( event ) => {
		const tip = 'mouse' === event.pointerType && find( event.target );
		if ( tip && ! tip.contains( event.relatedTarget ) ) {
			tip.classList.remove( 'lbf-shut' );
			delete tip.dataset.fresh;
			if ( ! tip.contains( document.activeElement ) ) {
				tip.classList.remove( 'lbf-open' );
			}
		}
	} );
	document.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' === event.key ) {
			document.querySelectorAll( tips ).forEach( ( tip ) => {
				if ( tip.classList.contains( 'lbf-open' ) || tip.matches( ':hover, :focus-within' ) ) {
					tip.classList.remove( 'lbf-open' );
					tip.classList.add( 'lbf-shut' );
				}
			} );
		}
	} );
} )();
