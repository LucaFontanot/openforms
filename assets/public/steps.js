/* The looks of the steps, the move from one page to the next, and the last page with the answers.
   Loaded only by forms that use one of them. */
( window.opfModules = window.opfModules || {} ).steps = function ( form, api ) {
	'use strict';

	const root = `[data-opf-form="${ form.id }"]`;
	const all = ( selector ) => [ ...document.querySelectorAll( root + selector ) ];
	const setting = form.parentElement?.querySelector( ':scope > [data-opf-show]' );
	const set = setting ? JSON.parse( setting.dataset.opfShow ) : {};
	const make = ( tag, props, ...children ) => {
		const node = Object.assign( document.createElement( tag ), props );
		node.append( ...children );
		return node;
	};
	const open = () => all( '.opf-page[data-opf-page]' ).findIndex( ( page ) => ! page.hidden );

	/* Tabs and dots: what is behind can be gone back to. What is ahead opens page by page, as the
	   Next button does, so that no answer is skipped. */
	const lists = all( '[data-opf-progress]' ).filter( ( box ) => /^(tabs|dots)$/.test( box.dataset.opfProgress ) );
	for ( const box of lists ) {
		[ ...box.querySelectorAll( '.opf-steps li' ) ].forEach( ( li, n ) => {
			const button = make( 'button', { type: 'button' }, make( 'span', { className: 'opf-step-name' }, ...li.childNodes ) );
			li.append( button );
			button.addEventListener( 'click', () => go( api.config.pages[ n ].key ) );
		} );
	}
	const place = ( key ) => all( '.opf-page[data-opf-page]' ).findIndex( ( page ) => page.dataset.opfPage === key );
	const go = ( key ) => {
		const wanted = place( key );
		if ( wanted < open() ) {
			api.go( key );
			return;
		}
		for ( let before = -1; open() < wanted && open() !== before; ) {
			before = open();
			document.querySelector( `${ root } [data-opf-next]` )?.click();
		}
	};

	/* The share that is done, in place of the number of the step: the script of the forms writes
	   that whenever a page opens. */
	for ( const box of all( '[data-opf-progress="percent"]' ) ) {
		const bar = box.querySelector( '[role="progressbar"]' );
		const share = () => {
			const done = Math.round( ( bar.getAttribute( 'aria-valuenow' ) / bar.getAttribute( 'aria-valuemax' ) ) * 100 );
			box.querySelector( '[data-opf-progress-text]' ).textContent = new Intl.NumberFormat( ( api.config.lang || 'en' ).replace( /_/g, '-' ), { style: 'percent' } ).format( done / 100 );
		};
		new MutationObserver( share ).observe( bar, { attributes: true, attributeFilter: [ 'aria-valuenow', 'aria-valuemax' ] } );
		share();
	}

	/* The answers, page by page, each with a way back to it. */
	const box = set.change && document.querySelector( `.opf-page${ root }[data-opf-page="opf_review"] > .opf-fields` );
	let back = '';
	const review = () => {
		if ( ! box ) {
			return;
		}
		const groups = [];
		for ( const field of api.config.fields ) {
			const label = api.config.texts.fields[ field.key ]?.label;
			const wrap = label && api.field( field.key );
			if ( ! wrap || field.silent || /^(hidden|password)$/.test( field.type ) || ! api.state( field.key )?.visible ) {
				continue;
			}
			if ( groups.at( -1 )?.page !== field.page ) {
				groups.push( { page: field.page, rows: [] } );
			}
			const words = api.shown( field.key );
			const button = make( 'button', { type: 'button', className: 'opf-change' }, set.change );
			button.setAttribute( 'aria-label', set.changes.replace( '%s', () => label ) );
			button.addEventListener( 'click', () => change( field.key ) );
			groups.at( -1 ).rows.push(
				make( 'div', { className: 'opf-review-row' }, make( 'dt', {}, label ), make( 'dd', { className: words ? '' : 'opf-review-empty' }, words || set.empty ), button )
			);
		}
		box.replaceChildren(
			...groups.map( ( { page, rows } ) => {
				const title = api.config.pages.find( ( one ) => one.key === page )?.title;
				return make( 'div', { className: 'opf-review' }, ...( title ? [ make( 'h3', { className: 'opf-review-title' }, title ) ] : [] ), make( 'dl', {}, ...rows ) );
			} )
		);
	};
	const change = ( key ) => {
		back = key;
		if ( form.dispatchEvent( new CustomEvent( 'opf:goto', { detail: { key }, cancelable: true } ) ) ) {
			api.go( key );
			const el = api.controls( key ).find( ( one ) => one.offsetParent && 'hidden' !== one.type ) || api.field( key )?.querySelector( '[data-opf-rows]' );
			el?.focus();
		}
	};

	/* Pages come in from the side they are on. */
	const calm = window.matchMedia( '(prefers-reduced-motion: reduce)' );
	let last = open();
	api.on( 'page', () => {
		const now = open();
		const page = all( '.opf-page[data-opf-page]' )[ now ];
		// One question at a time has a move of its own.
		if ( set.move && ! set.one && page && ! calm.matches ) {
			const name = `opf-in-${ 'fade' === set.move ? 'fade' : now < last ? 'back' : 'on' }`;
			page.classList.add( name );
			page.addEventListener( 'animationend', () => page.classList.remove( name ), { once: true } );
		}
		last = now;
		if ( 'opf_review' === page?.dataset.opfPage ) {
			review();
			// Coming from a change, the row that was changed is where the person was.
			const again = back && [ ...box.querySelectorAll( '.opf-change' ) ].find( ( one ) => one.getAttribute( 'aria-label' ) === set.changes.replace( '%s', () => api.config.texts.fields[ back ].label ) );
			back = '';
			again?.focus();
		}
	} );
	api.on( 'change', () => {
		last = open();
		if ( box && ! box.closest( '.opf-page' ).hidden ) {
			review();
		}
	} );
	review();
};
