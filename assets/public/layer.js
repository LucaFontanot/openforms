/* Forms that open over or beside the page. Until one opens it is only text in the page: its own
   scripts and styles come when it does. What a browser remembers (when it was closed, whether it
   was sent) stays in that browser: no cookie, nothing is asked of the site. */
( function () {
	'use strict';

	const source = document.getElementById( 'lbf-layers' );
	if ( ! source ) {
		return;
	}
	const given = JSON.parse( source.textContent );
	// The panel shows one, open at once.
	const sample = ! Array.isArray( given );
	const PLACES = { popup: [ 'center', 'top', 'bottom' ], slide: [ 'end', 'start' ], bar: [ 'bottom', 'top' ], panel: [ 'end', 'start' ], screen: [ '' ] };
	const COVERS = /^(popup|panel|screen)$/;
	const STOPS = 'a[href], button:not(:disabled), input:not([type="hidden"]):not(:disabled), select:not(:disabled), textarea:not(:disabled), iframe, summary, [contenteditable="true"], [tabindex]:not([tabindex="-1"])';
	const calm = window.matchMedia( '(prefers-reduced-motion: reduce)' );
	const phone = () => window.matchMedia( '(max-width: 40rem)' ).matches;

	const layers = [];
	let open = null;

	/* Memory. */

	const memory = {};
	const recall = ( area, name ) => {
		try {
			return JSON.parse( window[ area ].getItem( name ) ) || {};
		} catch ( error ) {
			return memory[ name ] || {};
		}
	};
	const keep = ( area, name, value ) => {
		memory[ name ] = value;
		try {
			window[ area ].setItem( name, JSON.stringify( value ) );
		} catch ( error ) {
			// Kept for this page only.
		}
	};
	const nameOf = ( layer ) => 'lbf-layer-' + layer.id;
	const note = ( layer, more ) => ! sample && keep( 'localStorage', nameOf( layer ), { ...recall( 'localStorage', nameOf( layer ) ), ...more } );

	/* Who and when. */

	const device = () => {
		const side = Math.min( window.screen.width, window.screen.height );
		if ( ! window.matchMedia( '(pointer: coarse)' ).matches ) {
			return window.innerWidth <= 640 ? 'phone' : 'desktop';
		}
		return side < 600 ? 'phone' : 'tablet';
	};
	// Where the visit began: the page on which the form opens may be another one.
	const arrival = () => {
		let from = recall( 'sessionStorage', 'lbf-came' );
		if ( undefined === from.site ) {
			const query = new URLSearchParams( window.location.search );
			let site = '';
			try {
				site = document.referrer ? new URL( document.referrer ).hostname : '';
			} catch ( error ) {
				// Not an address: nothing is known.
			}
			from = { site: site === window.location.hostname ? '' : site };
			for ( const name of [ 'utm_source', 'utm_medium', 'utm_campaign' ] ) {
				from[ name ] = ( query.get( name ) || '' ).slice( 0, 200 );
			}
			keep( 'sessionStorage', 'lbf-came', from );
		}
		return from;
	};
	const sameSite = ( asked, came ) => {
		const wanted = asked.toLowerCase().replace( /^https?:\/\//, '' ).replace( /^www\./, '' ).replace( /\/.*$/, '' );
		const host = came.replace( /^www\./, '' );
		// "google" is every Google; "example.com" is that site and what is under it.
		return wanted.includes( '.' ) ? host === wanted || host.endsWith( '.' + wanted ) : host.split( '.' ).includes( wanted );
	};
	const fits = ( layer ) => {
		const who = layer.who || {};
		const stop = layer.stop || {};
		const now = Date.now() / 1000;
		const inside = document.body.classList.contains( 'logged-in' );
		return ! ( stop.from && now < stop.from ) && ! ( stop.until && now > stop.until )
			&& ! ( who.devices && ! who.devices.includes( device() ) )
			&& ! ( who.people && ( 'in' === who.people ) !== inside )
			&& ! ( who.from && ! who.from.some( ( { kind, value } ) => ( 'site' === kind ? sameSite( value, arrival().site ) : arrival()[ kind ].toLowerCase() === value.toLowerCase() ) ) );
	};
	const mayCome = ( layer ) => {
		const stop = layer.stop || {};
		const past = recall( 'localStorage', nameOf( layer ) );
		if ( ( stop.sent && past.sent ) || ( stop.closed && past.closed >= stop.closed ) || ( 'never' === layer.phone && phone() ) ) {
			return false;
		}
		if ( 'visit' === stop.again ) {
			return ! recall( 'sessionStorage', nameOf( layer ) ).seen;
		}
		return 'number' !== typeof stop.again || ! past.at || Date.now() - past.at > stop.again * 86400000;
	};

	/* Loading the form. */

	let policy;
	const trusted = ( kind, value ) => {
		if ( ! window.trustedTypes ) {
			return value;
		}
		policy = policy || window.trustedTypes.createPolicy( 'liberonda-forms-layer', { createHTML: ( text ) => text, createScript: ( text ) => text, createScriptURL: ( text ) => text } );
		return policy[ kind ]( value );
	};
	// Resolves also when it fails or takes too long: a form without one of its files still works.
	const arrived = ( el ) => new Promise( ( done ) => {
		el.addEventListener( 'load', done, { once: true } );
		el.addEventListener( 'error', done, { once: true } );
		window.setTimeout( done, 8000 );
	} );
	const whole = ( src ) => new URL( src, document.baseURI ).href;
	const fetched = new Map();
	const inline = ( tag, text ) => {
		const el = document.createElement( tag );
		el.textContent = 'script' === tag ? trusted( 'createScript', text ) : text;
		document.head.append( el );
	};
	const sheet = ( { src, before, after } ) => {
		let wait;
		if ( src && ! fetched.has( whole( src ) ) && ! [ ...document.querySelectorAll( 'link[rel="stylesheet"]' ) ].some( ( el ) => el.href === whole( src ) ) ) {
			const link = Object.assign( document.createElement( 'link' ), { rel: 'stylesheet', href: src } );
			wait = arrived( link );
			fetched.set( whole( src ), wait );
			document.head.append( link );
		}
		for ( const text of [ before, after ] ) {
			if ( text ) {
				inline( 'style', text );
			}
		}
		return wait || fetched.get( src && whole( src ) );
	};
	const program = async ( { src, before, after } ) => {
		if ( before ) {
			inline( 'script', before );
		}
		if ( src && ! fetched.has( whole( src ) ) && ! [ ...document.scripts ].some( ( el ) => el.src === whole( src ) ) ) {
			const script = document.createElement( 'script' );
			script.src = trusted( 'createScriptURL', src );
			const wait = arrived( script );
			fetched.set( whole( src ), wait );
			document.head.append( script );
		}
		await fetched.get( src && whole( src ) );
		if ( after ) {
			inline( 'script', after );
		}
	};
	const load = ( layer ) => {
		layer.loaded = layer.loaded || ( async () => {
			for ( const { src } of layer.scripts || [] ) {
				if ( src ) {
					document.head.append( Object.assign( document.createElement( 'link' ), { rel: 'preload', as: 'script', href: src } ) );
				}
			}
			const styles = ( layer.styles || [] ).map( sheet );
			for ( const script of layer.scripts || [] ) {
				await program( script );
			}
			const box = document.createElement( 'template' );
			box.innerHTML = trusted( 'createHTML', layer.text );
			const inside = box.content.firstElementChild;
			const links = [ ...inside.querySelectorAll( 'link[rel="stylesheet"]' ) ].map( ( link ) => {
				if ( [ ...document.querySelectorAll( 'link[rel="stylesheet"]' ) ].some( ( el ) => el.href === link.href ) ) {
					link.remove();
					return null;
				}
				return arrived( link );
			} );
			layer.root.querySelector( '.lbf-layer-form' ).append( ...inside.childNodes );
			const art = layer.root.querySelector( 'template.lbf-layer-picture' );
			if ( art ) {
				const picture = document.createElement( 'div' );
				picture.className = 'lbf-layer-art lbf-layer-art-' + art.dataset.lbfSide;
				picture.append( document.importNode( art.content, true ) );
				art.replaceWith( picture );
				layer.box.classList.add( 'lbf-layer-pictured-' + art.dataset.lbfSide );
			}
			document.dispatchEvent( new Event( 'liberonda_forms:boot' ) );
			await Promise.all( [ ...styles, ...links ] );
			wear( layer );
		} )();
		return layer.loaded;
	};

	/* Colours. */

	const clear = ( colour ) => 'transparent' === colour || /[,/]\s*0(\.0+)?\s*\)$/.test( colour );
	// Those of the page, as it is painted now; a form with a ground of its own fills the layer.
	const paint = ( el ) => {
		let paper = 'Canvas';
		for ( let node = document.body; node; node = node.parentElement ) {
			const colour = getComputedStyle( node ).backgroundColor;
			if ( ! clear( colour ) ) {
				paper = colour;
				break;
			}
		}
		el.style.setProperty( '--lbf-l-paper', paper );
		el.style.setProperty( '--lbf-l-ink', getComputedStyle( document.body ).color );
	};
	const wear = ( layer ) => {
		const form = layer.root.querySelector( '.lbf-layer-form > .lbf' );
		if ( ! form || ! layer.root.classList.contains( 'lbf-layer-own' ) ) {
			return;
		}
		const style = getComputedStyle( form );
		const look = { color: style.color };
		for ( const name of [ 'backgroundColor', 'backgroundImage', 'backgroundPosition', 'backgroundSize', 'backgroundRepeat', 'colorScheme' ] ) {
			look[ name ] = style[ name ];
		}
		if ( clear( look.backgroundColor ) ) {
			delete look.backgroundColor;
		}
		Object.assign( layer.box.style, look );
		layer.root.classList.add( 'lbf-layer-worn' );
	};

	/* Opening and closing. */

	let quieted = [];
	let scroll = null;
	const still = ( layer ) => {
		quieted = [ ...document.body.children ].filter( ( el ) => el !== layer.root && ! el.inert && ! /^(SCRIPT|STYLE|TEMPLATE|NOSCRIPT|LINK)$/.test( el.tagName ) );
		quieted.forEach( ( el ) => ( el.inert = true ) );
		const html = document.documentElement;
		const room = window.innerWidth - html.clientWidth;
		scroll = { overflow: html.style.overflow, room: html.style.paddingInlineEnd };
		html.style.overflow = 'hidden';
		if ( room > 0 ) {
			html.style.paddingInlineEnd = room + 'px';
		}
	};
	const stir = () => {
		quieted.forEach( ( el ) => ( el.inert = false ) );
		quieted = [];
		if ( scroll ) {
			document.documentElement.style.overflow = scroll.overflow;
			document.documentElement.style.paddingInlineEnd = scroll.room;
			scroll = null;
		}
	};
	const dress = ( layer, way, place ) => {
		const root = layer.root;
		[ ...root.classList ].filter( ( name ) => /^lbf-layer-(way|at|size|enter)-/.test( name ) ).forEach( ( name ) => root.classList.remove( name ) );
		root.classList.add( 'lbf-layer-way-' + way, 'lbf-layer-at-' + ( place || 'full' ), 'lbf-layer-size-' + ( layer.size || 'm' ), 'lbf-layer-enter-' + ( layer.enter || 'rise' ) );
	};
	const placeFor = ( layer, way ) => ( PLACES[ way ].includes( layer.place ) ? layer.place : PLACES[ way ][ 0 ] );

	// By itself on a phone, and for a long form in a bar: first a strip, then the form.
	const strip = ( layer, way ) => {
		open = layer;
		layer.as = 'strip';
		layer.covers = false;
		dress( layer, 'strip', 'bar' === way ? placeFor( layer, way ) : 'bottom' );
		paint( layer.root );
		layer.box.hidden = true;
		layer.strip.hidden = false;
		layer.root.hidden = false;
		buttons();
	};

	const show = async ( layer, { way = layer.way, opener = null, auto = false } = {} ) => {
		if ( open && open !== layer ) {
			if ( auto ) {
				return;
			}
			close( open, true );
		}
		if ( open === layer && 'form' === layer.as ) {
			layer.box.focus();
			return;
		}
		const long = ! layer.root.classList.contains( 'lbf-layer-short' );
		if ( ( auto && phone() && 'same' !== layer.phone ) || ( 'bar' === way && ( long || phone() ) && 'strip' !== layer.as ) ) {
			layer.opener = opener;
			strip( layer, way );
			return;
		}
		// The strip of a bar leads to the whole form.
		const full = 'bar' === way && ( long || phone() ) ? 'popup' : way;
		open = layer;
		layer.as = 'form';
		layer.opener = opener;
		opener?.setAttribute( 'aria-busy', 'true' );
		await load( layer );
		opener?.removeAttribute( 'aria-busy' );
		// Closed, or another one was opened, while this was loading.
		if ( open !== layer || 'form' !== layer.as ) {
			return;
		}
		const veil = 'screen' === full || false !== layer.veil;
		layer.covers = COVERS.test( full ) && veil;
		layer.strip.hidden = true;
		layer.box.hidden = false;
		dress( layer, full, placeFor( layer, full ) );
		paint( layer.root );
		layer.root.classList.toggle( 'lbf-layer-veil', layer.covers );
		layer.box.setAttribute( 'role', 'dialog' );
		if ( layer.covers ) {
			layer.box.setAttribute( 'aria-modal', 'true' );
			still( layer );
		} else {
			layer.box.removeAttribute( 'aria-modal' );
		}
		layer.root.hidden = false;
		buttons();
		// What comes by itself beside the page does not take anybody away from what they are doing.
		if ( layer.covers || ! auto ) {
			layer.box.focus( { preventScroll: true } );
		} else {
			tell( layer.box.getAttribute( 'aria-label' ) );
		}
		layer.root.dispatchEvent( new CustomEvent( 'liberonda_forms:open', { bubbles: true, detail: { form: layer.id } } ) );
	};

	const close = ( layer, quick ) => {
		if ( open !== layer ) {
			return;
		}
		const inside = layer.root.contains( document.activeElement ) || document.activeElement === document.body;
		const end = () => {
			if ( open !== layer ) {
				layer.root.hidden = true;
			}
			layer.root.classList.remove( 'lbf-layer-out' );
		};
		open = null;
		layer.as = '';
		stir();
		if ( quick || calm.matches || 'none' === layer.enter ) {
			end();
		} else {
			layer.root.classList.add( 'lbf-layer-out' );
			window.setTimeout( end, 180 );
		}
		if ( ! layer.sent ) {
			note( layer, { closed: ( recall( 'localStorage', nameOf( layer ) ).closed || 0 ) + 1, at: Date.now() } );
		}
		buttons();
		if ( inside && layer.opener?.isConnected && layer.opener.offsetParent ) {
			layer.opener.focus( { preventScroll: true } );
		} else if ( inside && layer.button?.isConnected && ! layer.button.hidden ) {
			layer.button.focus( { preventScroll: true } );
		}
		layer.opener = null;
		layer.root.dispatchEvent( new CustomEvent( 'liberonda_forms:close', { bubbles: true, detail: { form: layer.id } } ) );
	};

	const voice = document.createElement( 'p' );
	voice.setAttribute( 'role', 'status' );
	Object.assign( voice.style, { position: 'absolute', width: '1px', height: '1px', margin: 0, overflow: 'hidden', clipPath: 'inset(50%)' } );
	document.body.append( voice );
	const tell = ( text ) => ( voice.textContent = text );

	// The button that stays on the page goes away while its form is open.
	const buttons = () => layers.forEach( ( layer ) => layer.button && ( layer.button.hidden = open === layer || ! layer.here ) );

	/* The layers of this page. */

	for ( const one of sample ? [ given ] : given ) {
		const root = document.querySelector( `[data-lbf-layer="${ one.id }"]` );
		const plain = root?.nextElementSibling;
		if ( ! plain || ! plain.matches( 'noscript.lbf-layer-plain' ) ) {
			continue;
		}
		const layer = {
			...one,
			root,
			box: root.querySelector( '.lbf-layer-box' ),
			strip: root.querySelector( '.lbf-layer-strip' ),
			button: document.querySelector( `[data-lbf-layer-button="${ one.id }"]` ),
			text: plain.textContent,
			here: !! one.comes && ( sample || fits( one ) ),
			as: '',
		};
		// Straight in the page: a part of the theme with a transform of its own would hold it.
		document.body.append( root, ...( layer.button ? [ layer.button ] : [] ) );
		if ( layer.button ) {
			paint( layer.button );
			layer.button.setAttribute( 'aria-haspopup', 'dialog' );
		}
		layers.push( layer );

		root.addEventListener( 'click', ( event ) => {
			if ( event.target.closest( '[data-lbf-layer-close]' ) ) {
				close( layer );
			} else if ( event.target.closest( '[data-lbf-layer-more]' ) ) {
				show( layer, { opener: layer.opener } );
			}
		} );
		// Pressed and let go outside: a text selected by dragging out of a box closes nothing.
		let pressed = false;
		root.addEventListener( 'pointerdown', ( event ) => ( pressed = event.target === root ) );
		root.addEventListener( 'click', ( event ) => {
			if ( pressed && event.target === root && layer.covers && false !== layer.outside ) {
				close( layer );
			}
		} );
	}
	if ( ! layers.length ) {
		return;
	}
	buttons();

	/* What opens them: links, buttons, parts of the page the owner named. */

	const within = ( el, selector ) => {
		try {
			return selector ? el.closest( selector ) : null;
		} catch ( error ) {
			return null;
		}
	};
	const asked = ( target ) => {
		if ( ! target.closest || target.closest( '[data-lbf-layer]' ) ) {
			return null;
		}
		for ( const layer of layers ) {
			if ( layer.button && layer.button.contains( target ) ) {
				return { layer, opener: layer.button };
			}
			const link = target.closest( 'a[href*="#lbf-open"]' );
			const here = link && link.pathname === window.location.pathname && link.host === window.location.host;
			const opener = ( here && [ `#lbf-open-${ layer.id }` ].includes( link.hash ) && link )
				|| target.closest( `.lbf-open-${ layer.id }` )
				|| ( layer.here && within( target, layer.click ) );
			if ( opener ) {
				return { layer, opener, way: opener.dataset.lbfWay };
			}
		}
		return null;
	};
	document.addEventListener( 'click', ( event ) => {
		if ( event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey ) {
			return;
		}
		const found = asked( event.target );
		if ( found ) {
			event.preventDefault();
			show( found.layer, { way: PLACES[ found.way ] ? found.way : found.layer.way, opener: found.opener } );
		}
	} );
	// Its files begin to arrive when somebody is about to ask for it.
	for ( const name of [ 'pointerover', 'focusin' ] ) {
		document.addEventListener( name, ( event ) => {
			const found = asked( event.target );
			if ( found && ! found.layer.loaded ) {
				load( found.layer );
			}
		}, { passive: true } );
	}
	// A picture or a box that opens a form can be reached with the keyboard too.
	for ( const layer of layers ) {
		let list = [];
		try {
			list = document.querySelectorAll( [ `.lbf-open-${ layer.id }`, ...( layer.here && layer.click ? [ layer.click ] : [] ) ].join() );
		} catch ( error ) {
			window.console?.warn( 'Liberonda Forms: ' + layer.click );
		}
		for ( const el of list ) {
			if ( el.matches( 'a[href], button, input, summary' ) || el.querySelector( 'a[href], button' ) || el.hasAttribute( 'tabindex' ) ) {
				continue;
			}
			el.tabIndex = 0;
			el.setAttribute( 'role', 'button' );
			el.addEventListener( 'keydown', ( event ) => {
				if ( event.target === el && ( 'Enter' === event.key || ' ' === event.key ) ) {
					event.preventDefault();
					el.click();
				}
			} );
		}
	}

	/* Keyboard. */

	// Something open inside the form closes first. Asked before the form hears of the key.
	let inner = false;
	document.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' === event.key && open ) {
			inner = !! open.root.querySelector( '.lbf-layer-form :is([aria-expanded="true"], .lbf-tip.lbf-open)' );
		}
	}, true );
	document.addEventListener( 'keydown', ( event ) => {
		if ( ! open ) {
			return;
		}
		if ( 'Escape' === event.key && ! event.defaultPrevented && ! inner && ( open.covers || open.root.contains( event.target ) ) ) {
			close( open );
		}
		if ( 'Tab' === event.key && open.covers && open.root.contains( event.target ) ) {
			const stops = [ ...open.box.querySelectorAll( STOPS ) ].filter( ( el ) => el.offsetParent );
			const edge = event.shiftKey ? stops[ 0 ] : stops[ stops.length - 1 ];
			const other = event.shiftKey ? stops[ stops.length - 1 ] : stops[ 0 ];
			// A group of radio buttons has one stop, which may not be the last of them.
			const group = edge && 'radio' === edge.type && edge.name === event.target.name;
			if ( event.target === edge || group || ( event.shiftKey && event.target === open.box ) ) {
				event.preventDefault();
				other?.focus();
			}
		}
	} );

	/* Sent, here or in the same form on a page: it does not come back by itself. */

	document.addEventListener( 'liberonda_forms:success', ( event ) => {
		const id = Number( event.target.querySelector?.( '[name="liberonda_forms_form"]' )?.value );
		const layer = layers.find( ( one ) => one.id === id );
		if ( layer ) {
			layer.sent = true;
			note( layer, { sent: 1, at: Date.now() } );
		}
	} );

	if ( sample ) {
		show( layers[ 0 ] );
		return;
	}

	/* By themselves. */

	const come = ( layer ) => {
		if ( layer.came || open || ! mayCome( layer ) ) {
			return;
		}
		// Nobody is interrupted while writing: it waits for a better moment.
		if ( document.activeElement?.matches( 'input:not([type="button"], [type="submit"], [type="checkbox"], [type="radio"]), textarea, select, [contenteditable="true"]' ) ) {
			window.setTimeout( come, 4000, layer );
			return;
		}
		layer.came = true;
		note( layer, { at: Date.now() } );
		keep( 'sessionStorage', nameOf( layer ), { seen: 1 } );
		show( layer, { auto: true } );
	};
	const wait = ( layer, auto ) => {
		if ( undefined !== auto.after ) {
			window.setTimeout( come, auto.after * 1000, layer );
		}
		if ( auto.scroll ) {
			const look = () => {
				const length = document.documentElement.scrollHeight - window.innerHeight;
				if ( length > 0 && ( window.scrollY / length ) * 100 >= auto.scroll ) {
					window.removeEventListener( 'scroll', look );
					come( layer );
				}
			};
			window.addEventListener( 'scroll', look, { passive: true } );
		}
		if ( auto.leave && window.matchMedia( '(hover: hover) and (pointer: fine)' ).matches ) {
			const born = Date.now();
			const out = ( event ) => {
				if ( ! event.relatedTarget && event.clientY <= 0 && Date.now() - born > 1500 ) {
					document.removeEventListener( 'mouseout', out );
					come( layer );
				}
			};
			document.addEventListener( 'mouseout', out );
		}
		if ( auto.idle ) {
			let timer;
			const again = () => {
				window.clearTimeout( timer );
				timer = window.setTimeout( () => {
					names.forEach( ( name ) => window.removeEventListener( name, again ) );
					come( layer );
				}, auto.idle * 1000 );
			};
			const names = [ 'pointermove', 'pointerdown', 'keydown', 'scroll' ];
			names.forEach( ( name ) => window.addEventListener( name, again, { passive: true } ) );
			again();
		}
		if ( auto.seen ) {
			let el = null;
			try {
				el = document.querySelector( auto.seen );
			} catch ( error ) {
				window.console?.warn( 'Liberonda Forms: ' + auto.seen );
			}
			if ( el ) {
				const watch = new IntersectionObserver( ( entries ) => {
					if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
						watch.disconnect();
						come( layer );
					}
				}, { threshold: 0.2 } );
				watch.observe( el );
			}
		}
	};
	// The page may already have something to say: an answer after the road without the script, or a
	// link from another page that leads to a form.
	const hash = /^#(?:liberonda-forms?-(?=\d+$)|lbf-draft=)(\d+)/.exec( window.location.hash );
	const called = layers.find( ( layer ) => /class="lbf-(confirmation|summary-errors)"/.test( layer.text ) ) || ( hash && layers.find( ( layer ) => layer.id === Number( hash[ 1 ] ) ) );
	if ( called ) {
		show( called, 'bar' === called.way ? { way: 'popup' } : {} );
	}
	for ( const layer of layers ) {
		if ( layer.here && layer.auto && mayCome( layer ) ) {
			wait( layer, layer.auto );
		}
	}
}() );
