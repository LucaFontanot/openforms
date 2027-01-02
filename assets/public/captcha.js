/* Captchas: loads the script of the service only where a form uses it, and only when it may. */
( function () {
	const WAIT = 15000;
	const PATIENCE = 60000;
	const loads = {};
	let names = 0;

	// One tag for each address, however many forms are on the page.
	const load = ( url, callback, attributes = {} ) =>
		( loads[ url ] =
			loads[ url ] ||
			new Promise( ( done, fail ) => {
				const script = document.createElement( 'script' );
				let address = url;
				if ( callback ) {
					const name = 'liberondaFormsCaptchaReady' + ++names;
					window[ name ] = done;
					address += ( url.includes( '?' ) ? '&' : '?' ) + callback + '=' + name;
				}
				Object.assign( script, attributes );
				const policy = window.trustedTypes?.createPolicy?.( 'liberonda-forms-captcha-' + names + '-' + Object.keys( loads ).length, { createScriptURL: ( text ) => text } );
				script.src = policy ? policy.createScriptURL( address ) : address;
				script.async = true;
				script.onload = () => ! callback && done();
				script.onerror = () => fail( new Error( 'captcha' ) );
				setTimeout( () => fail( new Error( 'captcha' ) ), WAIT );
				document.head.append( script );
			} ) );

	const dark = ( form ) => {
		// The colours around the form decide, not only the wish of the system.
		for ( let el = form; el; el = el.parentElement ) {
			const [ r, g, b, a = 1 ] = ( getComputedStyle( el ).backgroundColor.match( /[\d.]+/g ) || [] ).map( Number );
			if ( undefined !== r && a > 0.5 ) {
				return ( 299 * r + 587 * g + 114 * b ) / 1000 < 128;
			}
		}
		return false;
	};

	// A token of a hidden box: asked for when the form is sent.
	const later = () => {
		const one = {};
		one.promise = new Promise( ( done, fail ) => Object.assign( one, { done, fail } ) );
		return one;
	};

	/* Each driver answers with { get: a promise of a token when it is needed, reset }. */
	const drivers = {
		async recaptcha( box, config, set ) {
			await load( `https://www.google.com/recaptcha/api.js?render=explicit&hl=${ config.language }`, 'onload' );
			let waiting;
			const holder = box.appendChild( document.createElement( 'div' ) );
			const id = window.grecaptcha.render( holder, {
				sitekey: config.key,
				theme: config.theme,
				size: config.hidden ? 'invisible' : 'compact' === config.size ? 'compact' : 'normal',
				badge: { left: 'bottomleft', inline: 'inline' }[ config.position ] || 'bottomright',
				callback: ( token ) => ( set( token ), waiting?.done( token ) ),
				'expired-callback': () => set( '' ),
				'error-callback': () => waiting?.fail( new Error( 'captcha' ) ),
			} );
			return {
				get: () => {
					waiting = later();
					window.grecaptcha.execute( id );
					return waiting.promise;
				},
				reset: () => window.grecaptcha.reset( id ),
			};
		},
		async score( box, config ) {
			await load( `https://www.google.com/recaptcha/api.js?render=${ encodeURIComponent( config.key ) }&hl=${ config.language }&badge=${ { left: 'bottomleft', inline: 'inline' }[ config.position ] || 'bottomright' }` );
			await new Promise( ( done ) => window.grecaptcha.ready( done ) );
			return { get: () => window.grecaptcha.execute( config.key, { action: config.action } ), reset() {} };
		},
		async enterprise( box, config ) {
			await load( `https://www.google.com/recaptcha/enterprise.js?render=${ encodeURIComponent( config.key ) }&hl=${ config.language }&badge=${ { left: 'bottomleft', inline: 'inline' }[ config.position ] || 'bottomright' }` );
			await new Promise( ( done ) => window.grecaptcha.enterprise.ready( done ) );
			return { get: () => window.grecaptcha.enterprise.execute( config.key, { action: config.action } ), reset() {} };
		},
		async hcaptcha( box, config, set ) {
			await load( `https://js.hcaptcha.com/1/api.js?render=explicit&recaptchacompat=off&hl=${ config.language }`, 'onload' );
			const id = window.hcaptcha.render( box.appendChild( document.createElement( 'div' ) ), {
				sitekey: config.key,
				theme: config.theme,
				size: config.hidden ? 'invisible' : 'compact' === config.size ? 'compact' : 'normal',
				callback: set,
				'expired-callback': () => set( '' ),
				'chalexpired-callback': () => set( '' ),
			} );
			return {
				get: async () => ( await window.hcaptcha.execute( id, { async: true } ) ).response,
				reset: () => window.hcaptcha.reset( id ),
			};
		},
		async turnstile( box, config, set ) {
			await load( 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit', 'onload' );
			const wide = 'wide' === config.size;
			box.classList.toggle( 'lbf-captcha-wide', wide );
			const id = window.turnstile.render( box.appendChild( document.createElement( 'div' ) ), {
				sitekey: config.key,
				theme: config.theme,
				size: { compact: 'compact', wide: 'flexible' }[ config.size ] || 'normal',
				appearance: 'invisible' === config.size ? 'interaction-only' : 'always',
				language: config.language.toLowerCase(),
				action: config.action,
				'response-field': false,
				callback: set,
				'expired-callback': () => set( '' ),
			} );
			// Turnstile works on its own, also unseen: sending waits for it.
			return { slow: true, reset: () => window.turnstile.reset( id ) };
		},
		async friendly( box, config, set ) {
			await load( config.script, '', { type: 'module' } );
			const widget = window.frcaptcha.createWidget( {
				element: box.appendChild( document.createElement( 'div' ) ),
				sitekey: config.key,
				apiEndpoint: config.endpoint,
				formFieldName: null,
				theme: config.theme,
				language: config.language.toLowerCase(),
				startMode: 'focus',
			} );
			widget.addEventListener( 'frc:widget.complete', ( event ) => set( event.detail.response ) );
			widget.addEventListener( 'frc:widget.expire', () => set( '' ) );
			return { slow: true, start: () => widget.start(), reset: () => widget.reset() };
		},
	};

	const wait = ( promise, time ) =>
		Promise.race( [ promise, new Promise( ( done, fail ) => setTimeout( () => fail( new Error( 'captcha' ) ), time ) ) ] );

	( window.liberondaFormsModules = window.liberondaFormsModules || {} ).captcha = ( form, api ) => {
		const root = document.getElementById( form.id + '-captcha' );
		if ( ! root ) {
			return;
		}
		const config = JSON.parse( root.dataset.lbfCaptcha );
		const find = ( name ) => root.querySelector( name );
		const [ box, blocked, ask ] = [ '.lbf-captcha-box', '.lbf-captcha-blocked', '.lbf-captcha-ask' ].map( find );
		const [ field, state ] = [ '[name="liberonda_forms_captcha"]', '[name="liberonda_forms_captcha_state"]' ].map( find );
		let solved = '';
		let waiting;
		let starting;

		const set = ( token ) => {
			solved = token || '';
			field.value = solved;
			if ( solved ) {
				waiting?.done( solved );
				// The message beside the box has been dealt with.
				document.getElementById( root.id + '-error' )?.remove();
				root.removeAttribute( 'aria-invalid' );
			}
		};
		const start = () =>
			( starting =
				starting ||
				( async () => {
					if ( ask ) {
						ask.hidden = true;
					}
					if ( 'auto' === config.theme && 'turnstile' !== config.driver ) {
						config.theme = dark( form ) ? 'dark' : 'light';
					}
					try {
						const driver = await drivers[ config.driver ]( box, config, set );
						blocked.hidden = true;
						state.value = '';
						return driver;
					} catch ( error ) {
						blocked.hidden = false;
						state.value = 'blocked';
						return null;
					}
				} )() );

		if ( 'consent' === config.load ) {
			ask.hidden = false;
			find( '[data-lbf-captcha-load]' ).addEventListener( 'click', async () => {
				await start();
				root.tabIndex = -1;
				root.focus();
			} );
			// A consent tool may have the answer already, or get it later.
			const allowed = () => {
				if ( window.wp_has_consent?.( 'functional' ) && window.wp_consent_type ) {
					start();
				}
			};
			allowed();
			document.addEventListener( 'wp_listen_for_consent_change', allowed );
			document.addEventListener( 'liberonda_forms_captcha_allowed', start );
		} else if ( 'interaction' === config.load ) {
			const once = ( event ) => {
				if ( event.target.form === form ) {
					start();
					document.removeEventListener( 'focusin', once );
					document.removeEventListener( 'pointerdown', once );
				}
			};
			document.addEventListener( 'focusin', once );
			document.addEventListener( 'pointerdown', once );
		} else {
			start();
		}

		api.before( async () => {
			if ( solved || ( 'consent' === config.load && ! starting ) ) {
				// Not allowed yet: the server says what is missing, beside the button to allow it.
				return;
			}
			const driver = await start();
			if ( ! driver ) {
				return;
			}
			try {
				if ( config.hidden ) {
					set( await wait( driver.get(), PATIENCE ) );
				} else if ( driver.slow ) {
					waiting = later();
					driver.start?.();
					await wait( solved || waiting.promise, 8000 );
				}
			} catch ( error ) {
				// Closed or timed out: the server asks again.
			}
		} );
		// A token is good for one question only, whatever the answer was.
		const again = async () => {
			set( '' );
			( await starting )?.reset();
		};
		// Mistakes found here were never sent: the token is still good.
		api.on( 'error', ( event ) => event.detail.errors || again() );
		api.on( 'success', again );
	};
}() );
