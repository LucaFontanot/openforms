/* The looks of the steps, the move from one page to the next, and the last page with the answers.
   Loaded only by forms that use one of them. */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).steps = function ( form, api ) {
	'use strict';

	const root = `[data-lbf-form="${ form.id }"]`;
	const all = ( selector ) => [ ...document.querySelectorAll( root + selector ) ];
	const setting = form.parentElement?.querySelector( ':scope > [data-lbf-show]' );
	const set = setting ? JSON.parse( setting.dataset.lbfShow ) : {};
	const make = ( tag, props, ...children ) => {
		const node = Object.assign( document.createElement( tag ), props );
		node.append( ...children );
		return node;
	};
	const open = () => all( '.lbf-page[data-lbf-page]' ).findIndex( ( page ) => ! page.hidden );

	/* Tabs and dots: what is behind can be gone back to. What is ahead opens page by page, as the
	   Next button does, so that no answer is skipped. */
	const lists = all( '[data-lbf-progress]' ).filter( ( box ) => /^(tabs|dots)$/.test( box.dataset.lbfProgress ) );
	for ( const box of lists ) {
		[ ...box.querySelectorAll( '.lbf-steps li' ) ].forEach( ( li, n ) => {
			const button = make( 'button', { type: 'button' }, make( 'span', { className: 'lbf-step-name' }, ...li.childNodes ) );
			li.append( button );
			button.addEventListener( 'click', () => go( api.config.pages[ n ].key ) );
		} );
	}
	const place = ( key ) => all( '.lbf-page[data-lbf-page]' ).findIndex( ( page ) => page.dataset.lbfPage === key );
	const go = ( key ) => {
		const wanted = place( key );
		if ( wanted < open() ) {
			api.go( key );
			return;
		}
		for ( let before = -1; open() < wanted && open() !== before; ) {
			before = open();
			document.querySelector( `${ root } [data-lbf-next]` )?.click();
		}
	};

	/* The share that is done, in place of the number of the step: the script of the forms writes
	   that whenever a page opens. */
	for ( const box of all( '[data-lbf-progress="percent"]' ) ) {
		const bar = box.querySelector( '[role="progressbar"]' );
		const share = () => {
			const done = Math.round( ( bar.getAttribute( 'aria-valuenow' ) / bar.getAttribute( 'aria-valuemax' ) ) * 100 );
			box.querySelector( '[data-lbf-progress-text]' ).textContent = new Intl.NumberFormat( ( api.config.lang || 'en' ).replace( /_/g, '-' ), { style: 'percent' } ).format( done / 100 );
		};
		new MutationObserver( share ).observe( bar, { attributes: true, attributeFilter: [ 'aria-valuenow', 'aria-valuemax' ] } );
		share();
	}

	/* The answers, page by page, each with a way back to it. */
	const box = set.change && document.querySelector( `.lbf-page${ root }[data-lbf-page="liberonda_forms_review"] > .lbf-fields` );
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
			const button = make( 'button', { type: 'button', className: 'lbf-change' }, set.change );
			button.setAttribute( 'aria-label', set.changes.replace( '%s', () => label ) );
			button.addEventListener( 'click', () => change( field.key ) );
			groups.at( -1 ).rows.push(
				make( 'div', { className: 'lbf-review-row' }, make( 'dt', {}, label ), make( 'dd', { className: words ? '' : 'lbf-review-empty' }, words || set.empty ), button )
			);
		}
		box.replaceChildren(
			...groups.map( ( { page, rows } ) => {
				const title = api.config.pages.find( ( one ) => one.key === page )?.title;
				return make( 'div', { className: 'lbf-review' }, ...( title ? [ make( 'h3', { className: 'lbf-review-title' }, title ) ] : [] ), make( 'dl', {}, ...rows ) );
			} )
		);
	};
	const change = ( key ) => {
		back = key;
		if ( form.dispatchEvent( new CustomEvent( 'liberonda_forms:goto', { detail: { key }, cancelable: true } ) ) ) {
			api.go( key );
			const el = api.controls( key ).find( ( one ) => one.offsetParent && 'hidden' !== one.type ) || api.field( key )?.querySelector( '[data-lbf-rows]' );
			el?.focus();
		}
	};

	/* Pages come in from the side they are on. */
	const calm = window.matchMedia( '(prefers-reduced-motion: reduce)' );
	let last = open();
	api.on( 'page', () => {
		const now = open();
		const page = all( '.lbf-page[data-lbf-page]' )[ now ];
		// One question at a time has a move of its own.
		if ( set.move && ! set.one && page && ! calm.matches ) {
			const name = `lbf-in-${ 'fade' === set.move ? 'fade' : now < last ? 'back' : 'on' }`;
			page.classList.add( name );
			page.addEventListener( 'animationend', () => page.classList.remove( name ), { once: true } );
		}
		last = now;
		if ( 'liberonda_forms_review' === page?.dataset.lbfPage ) {
			review();
			// Coming from a change, the row that was changed is where the person was.
			const again = back && [ ...box.querySelectorAll( '.lbf-change' ) ].find( ( one ) => one.getAttribute( 'aria-label' ) === set.changes.replace( '%s', () => api.config.texts.fields[ back ].label ) );
			back = '';
			again?.focus();
		}
	} );
	api.on( 'change', () => {
		last = open();
		if ( box && ! box.closest( '.lbf-page' ).hidden ) {
			review();
		}
	} );
	review();
};
