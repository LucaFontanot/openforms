/* The thank-you screen: printing, sending another answer, the countdown before the next page and
   confetti. Loaded only by forms that use one of them. Everything it does is an extra: the
   message, the files and the links are there without it. */
( () => {
	const calm = () => window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	// Prints the box alone, whatever the page around it is.
	const print = ( box ) => {
		const frame = document.createElement( 'iframe' );
		frame.setAttribute( 'aria-hidden', 'true' );
		frame.tabIndex = -1;
		frame.style.cssText = 'position:fixed;width:0;height:0;border:0;inset:auto 0 0 auto';
		document.body.append( frame );
		const page = frame.contentDocument;
		const copy = box.cloneNode( true );
		copy.querySelectorAll( '.lbf-after-buttons, .lbf-after-go, .lbf-after-files, .lbf-after-pdf, .lbf-after-calendar, button' ).forEach( ( el ) => el.remove() );
		page.documentElement.lang = document.documentElement.lang;
		page.documentElement.dir = getComputedStyle( box ).direction;
		page.title = document.title;
		const style = page.createElement( 'style' );
		style.textContent = 'body{font:12pt/1.5 system-ui,sans-serif;margin:0}dt{font-weight:600;margin-top:.6em}dd{margin:0;overflow-wrap:anywhere}';
		page.head.append( style );
		page.body.append( page.adoptNode( copy ) );
		frame.contentWindow.addEventListener( 'afterprint', () => setTimeout( () => frame.remove() ) );
		frame.contentWindow.focus();
		frame.contentWindow.print();
	};

	const confetti = () => {
		if ( calm() ) {
			return;
		}
		const canvas = document.createElement( 'canvas' );
		canvas.className = 'lbf-confetti';
		canvas.setAttribute( 'aria-hidden', 'true' );
		document.body.append( canvas );
		const width = canvas.width = window.innerWidth;
		const height = canvas.height = window.innerHeight;
		const pen = canvas.getContext( '2d' );
		const colors = [ '#ffc145', '#ff6b4a', '#0f4a3c', '#8fbfa8', '#3d7dd8' ];
		const bits = Array.from( { length: 140 }, ( _, i ) => ( {
			x: width * ( i % 2 ? 1 : 0 ),
			y: height * 0.75,
			vx: ( i % 2 ? -1 : 1 ) * ( 4 + Math.random() * 13 ) * Math.min( 1, width / 900 + 0.3 ),
			vy: -9 - Math.random() * 14,
			size: 5 + Math.random() * 7,
			turn: Math.random() * 6,
			color: colors[ i % colors.length ],
		} ) );
		const start = performance.now();
		const draw = ( now ) => {
			pen.clearRect( 0, 0, width, height );
			for ( const bit of bits ) {
				bit.vx *= 0.985;
				bit.vy += 0.38;
				bit.x += bit.vx;
				bit.y += bit.vy;
				bit.turn += 0.12;
				pen.save();
				pen.translate( bit.x, bit.y );
				pen.rotate( bit.turn );
				pen.fillStyle = bit.color;
				pen.fillRect( -bit.size / 2, -bit.size / 4, bit.size, bit.size / 2 * Math.abs( Math.cos( bit.turn ) ) + 1 );
				pen.restore();
			}
			if ( now - start < 3500 ) {
				requestAnimationFrame( draw );
			} else {
				canvas.remove();
			}
		};
		requestAnimationFrame( draw );
	};

	// Counts down to the next page. "Stay here" ends it, and so does leaving the page.
	const countdown = ( box ) => {
		const text = box.querySelector( '[data-lbf-count]' );
		const stay = box.querySelector( '[data-lbf-stay]' );
		let left = Number( box.dataset.lbfDelay ) || 0;
		if ( ! text || ! stay || ! left ) {
			return;
		}
		const write = () => {
			text.textContent = text.dataset.lbfCount.replace( '%s', left );
		};
		const timer = setInterval( () => {
			left -= 1;
			write();
			if ( left <= 0 ) {
				clearInterval( timer );
				window.location.assign( box.dataset.lbfGo );
			}
		}, 1000 );
		stay.hidden = false;
		stay.addEventListener( 'click', () => {
			clearInterval( timer );
			text.closest( 'p' ).querySelector( 'a' ).focus();
			text.remove();
			stay.remove();
		} );
		write();
	};

	const wire = ( box, fresh ) => {
		if ( box.dataset.lbfWired ) {
			return;
		}
		box.dataset.lbfWired = '1';
		box.querySelectorAll( '[data-lbf-print]' ).forEach( ( button ) => {
			button.hidden = false;
			button.addEventListener( 'click', () => print( box ) );
		} );
		if ( box.dataset.lbfGo ) {
			countdown( box );
		}
		if ( fresh && box.dataset.lbfConfetti ) {
			confetti();
		}
	};

	// The message has just been put on the page, by a sending or by a preview.
	document.addEventListener( 'liberonda_forms:thanks', () => document.querySelectorAll( '.lbf-after' ).forEach( ( box ) => wire( box, true ) ) );
	document.querySelectorAll( '.lbf-after' ).forEach( ( box ) => wire( box, false ) );
} )();
