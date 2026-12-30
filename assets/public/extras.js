/* Boxes that other plugins add to a form: what the server says about them after sending. */
( function () {
	( window.opfModules = window.opfModules || {} ).extras = ( form, api ) => {
		const dom = form.id;
		const describe = ( el, on ) => {
			const id = el.id + '-error';
			const ids = ( el.getAttribute( 'aria-describedby' ) || '' ).split( ' ' ).filter( ( one ) => one && one !== id );
			el.setAttribute( 'aria-describedby', ids.concat( on ? id : [] ).join( ' ' ) );
		};
		const clear = ( el ) => {
			document.getElementById( el.id + '-error' )?.remove();
			el.removeAttribute( 'aria-invalid' );
			describe( el, false );
			delete el.dataset.opfExtra;
		};
		const mark = ( el, message ) => {
			el.dataset.opfExtra = dom;
			el.setAttribute( 'aria-invalid', 'true' );
			describe( el, true );
			const said = document.createElement( 'span' );
			said.className = 'opf-error opf-extra-error';
			said.id = el.id + '-error';
			said.textContent = message;
			document.getElementById( said.id )?.remove();
			( el.closest( 'label' ) || el ).after( said );
		};
		// The server printed some already, after a sending without the script.
		document.querySelectorAll( `[data-opf-extras][data-opf-form="${ dom }"] [aria-invalid]` ).forEach( ( el ) => ( el.dataset.opfExtra = dom ) );

		api.on( 'submit', () => document.querySelectorAll( `[data-opf-extra="${ dom }"]` ).forEach( clear ) );
		api.on( 'error', ( event ) => {
			const extra = event.detail.answer?.extra;
			const box = document.querySelector( `[data-opf-form="${ dom }"] .opf-summary-errors` );
			if ( ! extra || ! box ) {
				return;
			}
			const list = box.querySelector( 'ul' ) || box.appendChild( document.createElement( 'ul' ) );
			for ( const [ id, message ] of Object.entries( extra ) ) {
				const el = document.getElementById( id );
				const link = document.createElement( 'a' );
				link.href = '#' + ( el ? id : dom );
				link.textContent = message;
				link.addEventListener( 'click', ( click ) => {
					click.preventDefault();
					if ( el && ! el.matches( 'input, select, textarea, button, a' ) ) {
						el.tabIndex = -1;
					}
					el?.focus();
				} );
				list.appendChild( document.createElement( 'li' ) ).append( link );
				if ( el ) {
					mark( el, message );
				}
			}
		} );
		const changed = ( event ) => event.target.dataset?.opfExtra === dom && clear( event.target );
		document.addEventListener( 'input', changed );
		document.addEventListener( 'change', changed );
	};
}() );
