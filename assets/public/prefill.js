/**
 * Liberonda Forms prefill: fields start with a value of the address, written here and not by the server,
 * because pages are cached. What was typed or restored is never overwritten.
 */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).prefill = function ( form, api ) {
	const LIMIT = 10000;

	const changed = ( el ) => {
		if ( 'checkbox' === el.type || 'radio' === el.type ) {
			return el.checked !== el.defaultChecked;
		}
		if ( el.options ) {
			const options = [ ...el.options ];
			if ( el.multiple ) {
				return options.some( ( option ) => option.selected !== option.defaultSelected );
			}
			return el.selectedIndex !== Math.max( 0, options.findIndex( ( option ) => option.defaultSelected ) );
		}
		return el.value !== el.defaultValue;
	};

	// The controls that hold the answer of a field, or nothing when one of them was touched.
	const untouched = ( key ) => {
		const name = `liberonda_forms[${ key }]`;
		const list = [ ...form.elements ].filter( ( el ) => el.name === name || el.name.startsWith( name + '[' ) );
		// The sub-inputs are told by what follows the name: a field may be called "country" too.
		return list.some( changed ) ? [] : list.filter( ( el ) => ! /^\[(other|confirm|country)\]$/.test( el.name.slice( name.length ) ) );
	};

	const write = ( el, wanted ) => {
		if ( 'checkbox' === el.type || 'radio' === el.type ) {
			el.checked = wanted.includes( el.value );
		} else if ( el.options ) {
			[ ...el.options ].forEach( ( option ) => ( option.selected = wanted.includes( option.value ) ) );
		} else {
			el.value = 'TEXTAREA' === el.tagName ? wanted[ 0 ] : wanted[ 0 ].replace( /[\r\n\t]+/g, ' ' );
		}
		el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	};

	// Coming back through the history, the page is as the person left it: an emptied answer stays.
	const back = 'back_forward' === window.performance.getEntriesByType( 'navigation' )[ 0 ]?.type;

	const fill = () => {
		// A form that came back from the server holds what the person sent.
		if ( document.querySelector( `[data-lbf-form="${ form.id }"] .lbf-error, [data-lbf-form="${ form.id }"] .lbf-summary-errors` ) ) {
			return;
		}
		const query = new URLSearchParams( window.location.search );
		starts( query );
		for ( const { key, prefill } of api.config.fields ) {
			if ( ! prefill ) {
				continue;
			}
			const wanted = query
				.getAll( prefill )
				.map( ( value ) => value.replace( /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/g, '' ).slice( 0, LIMIT ) )
				.filter( ( value ) => value && '__other__' !== value );
			if ( ! wanted.length ) {
				continue;
			}
			const list = untouched( key );
			// Back through the history the browser puts back what was typed, and nothing hidden.
			if ( back && ! list.every( ( el ) => 'hidden' === el.type ) ) {
				continue;
			}
			// Choices: only what is offered, anything else is ignored.
			const offered = list.flatMap( ( el ) => {
				if ( el.options ) {
					return [ ...el.options ].map( ( option ) => option.value );
				}
				return 'checkbox' === el.type || 'radio' === el.type ? [ el.value ] : [];
			} );
			if ( offered.length && ! wanted.some( ( value ) => offered.includes( value ) ) ) {
				continue;
			}
			list.forEach( ( el ) => write( el, wanted ) );
		}
	};

	/* Starting values with placeholders: who is logged in, the day, the address of the page. */

	const PLACE = /\{(user|page|date|query|utm|referrer)(?::([^{}]{1,80}))?\}/g;
	const starting = api.config.fields.filter( ( field ) => field.start );
	const who = () => {
		if ( ! starting.some( ( field ) => Object.values( field.start ).some( ( text ) => text.includes( '{user:' ) ) ) ) {
			return Promise.resolve( {} );
		}
		if ( api.config.me ) {
			return Promise.resolve( api.config.me );
		}
		// Asked apart from the page, which may be the same copy for everybody.
		return window
			.fetch( `${ api.config.rest }me/${ api.config.id }`, { headers: { 'X-Liberonda-Forms-Me': '1' }, credentials: 'same-origin', cache: 'no-store' } )
			.then( ( answer ) => answer.json() )
			.then( ( answer ) => answer.user || {} )
			.catch( () => ( {} ) );
	};
	const meaning = ( user, query, type ) => ( all, group, name = '' ) => {
		switch ( group ) {
			case 'user':
				return user[ name ] || '';
			case 'query':
				return query.get( name ) || '';
			case 'utm':
				return query.get( 'utm_' + name ) || '';
			case 'referrer':
				return document.referrer;
			case 'page':
				return { url: window.location.href.split( '#' )[ 0 ], title: document.title }[ name ] ?? '';
		}
		const day = api.day.resolve( name, api.day.today() );
		return 'date' === type ? day : api.day.written( day );
	};
	const starts = ( query ) => {
		if ( ! starting.length || back ) {
			return;
		}
		who().then( ( user ) => {
			for ( const { key, type, start } of starting ) {
				for ( const [ part, text ] of Object.entries( start ) ) {
					const value = text.replace( PLACE, meaning( user, query, type ) ).trim().slice( 0, LIMIT );
					const list = part ? [ ...form.elements ].filter( ( el ) => el.name === `liberonda_forms[${ key }][${ part }]` && ! changed( el ) ) : untouched( key );
					const offers = ( el ) => ( el.options ? [ ...el.options ].some( ( option ) => option.value === value ) : ! /^(checkbox|radio)$/.test( el.type ) || el.value === value );
					const first = value && list.find( offers );
					if ( first ) {
						write( first, [ value ] );
					}
				}
			}
		} );
	};

	// After the browser has put back what it remembers.
	const later = () => setTimeout( fill, 0 );
	if ( 'complete' === document.readyState ) {
		later();
	} else {
		window.addEventListener( 'load', later, { once: true } );
	}
};
