		/* Pages. */

		const pageNodes = () => all( '.lbf-page[data-lbf-page]' );
		const pageShown = ( node ) => ! node.dataset.lbfOff;

		// The page that is open: when a rule hides one before it, its place changes and it stays.
		let open = '';
		// When a rule hides the open page itself, the nearest one before it.
		const samePage = () => {
			const nodes = pageNodes();
			const at = nodes.findIndex( ( node ) => node.dataset.lbfPage === open );
			showPage( nodes.slice( 0, at + 1 ).filter( pageShown ).length - 1 );
		};

		const showPage = ( wanted, focus ) => {
			const nodes = pageNodes();
			const list = nodes.filter( pageShown );
			const paged = nodes.length > 1 && list.length > 0;
			index = Math.max( 0, Math.min( wanted, list.length - 1 ) );
			open = list[ index ]?.dataset.lbfPage || open;
			nodes.forEach( ( node ) => ( node.hidden = ! pageShown( node ) || ( paged && node !== list[ index ] ) ) );
			const last = ! paged || index === list.length - 1;
			all( '.lbf-actions [data-lbf-back]' ).forEach( ( el ) => ( el.hidden = ! paged || 0 === index ) );
			all( '.lbf-actions [data-lbf-next]' ).forEach( ( el ) => ( el.hidden = last ) );
			all( '.lbf-actions .lbf-submit, .lbf-actions .lbf-copy-ask' ).forEach( ( el ) => ( el.hidden = ! last ) );
			// Boxes of other plugins go with the button.
			all( '.lbf-extras' ).forEach( ( el ) => ( el.hidden = ! last && ! el.closest( '.lbf-page' ) ) );
			for ( const box of all( '[data-lbf-progress]' ) ) {
				box.hidden = ! paged;
				if ( ! paged ) {
					continue;
				}
				const title = data.pages.find( ( page ) => page.key === list[ index ].dataset.lbfPage )?.title || '';
				const fill = box.querySelector( '.lbf-progress-fill' );
				if ( fill ) {
					const label = ( title ? ui.step : ui.stepOf ).replace( '%1$s', index + 1 ).replace( '%2$s', list.length ).replace( '%3$s', () => title );
					fill.style.inlineSize = ( ( index + 1 ) / list.length ) * 100 + '%';
					box.querySelector( '[data-lbf-progress-text]' ).textContent = label;
					const bar = box.querySelector( '[role="progressbar"]' );
					bar.setAttribute( 'aria-valuenow', index + 1 );
					bar.setAttribute( 'aria-valuemax', list.length );
					bar.setAttribute( 'aria-valuetext', label );
				}
				box.querySelectorAll( '.lbf-steps li' ).forEach( ( li, n ) => {
					const at = list.findIndex( ( node ) => node.dataset.lbfPage === data.pages[ n ]?.key );
					li.hidden = at < 0;
					li.classList.toggle( 'lbf-done', at >= 0 && at < index );
					if ( at === index ) {
						li.setAttribute( 'aria-current', 'step' );
					} else {
						li.removeAttribute( 'aria-current' );
					}
				} );
			}
			if ( focus && paged ) {
				list[ index ].querySelector( '.lbf-page-title' )?.focus();
				emit( 'page', { page: index + 1, key: list[ index ].dataset.lbfPage } );
			}
		};

