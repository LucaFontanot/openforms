		/* Pages. */

		const pageNodes = () => all( '.opf-page[data-opf-page]' );
		const pageShown = ( node ) => ! node.dataset.opfOff;

		// The page that is open: when a rule hides one before it, its place changes and it stays.
		let open = '';
		// When a rule hides the open page itself, the nearest one before it.
		const samePage = () => {
			const nodes = pageNodes();
			const at = nodes.findIndex( ( node ) => node.dataset.opfPage === open );
			showPage( nodes.slice( 0, at + 1 ).filter( pageShown ).length - 1 );
		};

		const showPage = ( wanted, focus ) => {
			const nodes = pageNodes();
			const list = nodes.filter( pageShown );
			const paged = nodes.length > 1 && list.length > 0;
			index = Math.max( 0, Math.min( wanted, list.length - 1 ) );
			open = list[ index ]?.dataset.opfPage || open;
			nodes.forEach( ( node ) => ( node.hidden = ! pageShown( node ) || ( paged && node !== list[ index ] ) ) );
			const last = ! paged || index === list.length - 1;
			all( '.opf-actions [data-opf-back]' ).forEach( ( el ) => ( el.hidden = ! paged || 0 === index ) );
			all( '.opf-actions [data-opf-next]' ).forEach( ( el ) => ( el.hidden = last ) );
			all( '.opf-actions .opf-submit, .opf-actions .opf-copy-ask' ).forEach( ( el ) => ( el.hidden = ! last ) );
			// Boxes of other plugins go with the button.
			all( '.opf-extras' ).forEach( ( el ) => ( el.hidden = ! last && ! el.closest( '.opf-page' ) ) );
			for ( const box of all( '[data-opf-progress]' ) ) {
				box.hidden = ! paged;
				if ( ! paged ) {
					continue;
				}
				const title = data.pages.find( ( page ) => page.key === list[ index ].dataset.opfPage )?.title || '';
				const fill = box.querySelector( '.opf-progress-fill' );
				if ( fill ) {
					const label = ( title ? ui.step : ui.stepOf ).replace( '%1$s', index + 1 ).replace( '%2$s', list.length ).replace( '%3$s', () => title );
					fill.style.inlineSize = ( ( index + 1 ) / list.length ) * 100 + '%';
					box.querySelector( '[data-opf-progress-text]' ).textContent = label;
					const bar = box.querySelector( '[role="progressbar"]' );
					bar.setAttribute( 'aria-valuenow', index + 1 );
					bar.setAttribute( 'aria-valuemax', list.length );
					bar.setAttribute( 'aria-valuetext', label );
				}
				box.querySelectorAll( '.opf-steps li' ).forEach( ( li, n ) => {
					const at = list.findIndex( ( node ) => node.dataset.opfPage === data.pages[ n ]?.key );
					li.hidden = at < 0;
					li.classList.toggle( 'opf-done', at >= 0 && at < index );
					if ( at === index ) {
						li.setAttribute( 'aria-current', 'step' );
					} else {
						li.removeAttribute( 'aria-current' );
					}
				} );
			}
			if ( focus && paged ) {
				list[ index ].querySelector( '.opf-page-title' )?.focus();
				emit( 'page', { page: index + 1, key: list[ index ].dataset.opfPage } );
			}
		};

