		/* Sending. */

		// Without an answer in five seconds the message goes without a token. Who asks while one is
		// on its way waits for that one.
		let asking = null;
		const fetchToken = () => {
			asking = asking || request( 'token/' + data.id, { cache: 'no-store' }, 5000 )
				.then( ( answer ) => ( token = answer?.token ? { value: answer.token, at: Date.now() } : null ) )
				.catch( () => ( token = null ) )
				.finally( () => ( asking = null ) );
			return asking;
		};

		const solve = async ( salt, bits ) => {
			if ( ! window.liberondaFormsChallenge ) {
				await new Promise( ( done, fail ) => {
					const script = make( 'script' );
					script.src = trusted( 'createScriptURL', data.challenge );
					script.onload = done;
					script.onerror = () => {
						script.remove();
						fail( new TypeError( 'challenge' ) );
					};
					document.head.append( script );
				} );
			}
			return window.liberondaFormsChallenge( salt, bits );
		};

		const setBusy = ( on ) => {
			busy = on;
			form.setAttribute( 'aria-busy', on );
			for ( const button of all( '.lbf-actions .lbf-submit' ) ) {
				if ( on ) {
					// Beside an icon only the text changes.
					const text = button.querySelector( '.lbf-button-text' ) || button;
					button.dataset.label = text.textContent;
					text.textContent = ui.sending;
					button.setAttribute( 'aria-disabled', 'true' );
				} else if ( button.dataset.label ) {
					( button.querySelector( '.lbf-button-text' ) || button ).textContent = button.dataset.label;
					button.removeAttribute( 'aria-disabled' );
				}
			}
		};

		const restart = () => {
			setBusy( false );
			// What a reset of the browser does not empty.
			for ( const field of data.fields ) {
				if ( 'file' === field.type || 'signature' === field.type ) {
					window.liberondaFormsTypes?.[ field.type ]?.write?.( field, api, '' );
				}
			}
			form.reset();
			for ( const key of Object.keys( typed ) ) {
				delete typed[ key ];
			}
			attempt = '';
			pending = token = null;
			update();
			showPage( 0 );
			if ( ! data.preview ) {
				fetchToken();
			}
		};

		const finish = ( answer ) => {
			const confirmation = make( 'div', { class: 'lbf-confirmation', role: 'status', tabindex: '-1' } );
			try {
				// Written by the owner and cleaned by the server.
				confirmation.innerHTML = trusted( 'createHTML', answer.confirmation?.html || '' );
			} catch ( error ) {
				window.console?.error( error );
			}
			// The message is stored: whatever happens here, the visitor is thanked.
			if ( ! confirmation.hasChildNodes() ) {
				confirmation.textContent = ui.thanks;
			}
			if ( answer.copy ) {
				confirmation.append( make( 'p', {}, make( 'button', { type: 'button', class: 'lbf-send-copy wp-element-button wp-block-button__link', 'data-lbf-copy': answer.copy }, ui.copy ) ) );
			}
			const box = messageBox();
			box.replaceChildren( confirmation );
			box.closest( '.lbf-piece' )?.removeAttribute( 'hidden' );
			// The owner may leave the form under the message, empty and ready for another answer.
			if ( confirmation.querySelector( '[data-lbf-keep]' ) ) {
				restart();
			} else {
				for ( const node of [ ...form.children, ...all( ':not(form):not(.lbf-when)' ) ] ) {
					if ( ! node.contains( box ) && ! box.contains( node ) ) {
						node.hidden = true;
					}
				}
			}
			wireCopy();
			confirmation.focus( { preventScroll: !! confirmation.querySelector( '[data-lbf-still]' ) } );
			emit( 'thanks', { answer } );
		};

		// Modules that need a moment before the message leaves, such as a captcha.
		const befores = [];

		const send = async () => {
			for ( const before of befores ) {
				try {
					await before();
				} catch ( error ) {
					window.console?.error( error );
				}
			}
			if ( null === pending && ( ! token || Date.now() - token.at > 86400000 ) ) {
				await fetchToken();
			}
			const sent = pending ?? ( token?.value || '' );
			const body = withoutBlanks( new FormData( form ) );
			last = body;
			body.set( 'liberonda_forms_token', sent );
			// The id of this form: other plugins build the ids of their errors from it. The input of
			// the page keeps its own, which finds this copy again without the script.
			body.set( 'liberonda_forms_instance', form.id );
			attempt = attempt || Array.from( crypto.getRandomValues( new Uint8Array( 16 ) ), ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
			body.set( 'liberonda_forms_try', attempt );
			body.set( 'liberonda_forms_signals', JSON.stringify( { webdriver: !! navigator.webdriver, ...signals, ms: Date.now() - opened } ) );
			try {
				let answer = await post( 'submit/' + data.id, body );
				for ( let tries = 0; 'challenge' === answer?.status && tries < 3; tries++ ) {
					body.set( 'liberonda_forms_salt', answer.salt );
					body.set( 'liberonda_forms_proof', await solve( answer.salt, answer.bits ) );
					answer = await post( 'submit/' + data.id, body );
				}
				pending = null;
				return { answer, body };
			} catch ( error ) {
				// The server may have it already, however early the connection dropped.
				pending = sent;
				throw error;
			}
		};

		// The road without JavaScript, with the same token and name so that nothing is stored twice.
		// Never after "ok".
		const natively = ( body = last ) => {
			for ( const name of [ 'liberonda_forms_token', 'liberonda_forms_try', 'liberonda_forms_signals' ] ) {
				if ( body?.get( name ) ) {
					form.append( make( 'input', { type: 'hidden', name, value: body.get( name ) } ) );
				}
			}
			HTMLFormElement.prototype.submit.call( form );
		};

		const handle = ( { answer, body } ) => {
			if ( ! KNOWN.test( answer?.status ) ) {
				natively( body );
				return;
			}
			if ( 'ok' === answer.status ) {
				stored = true;
				attempt = '';
				// Good for one message: who comes back with the Back button sends with another.
				token = null;
				emit( 'success', { answer } );
				if ( 'redirect' === answer.confirmation?.type ) {
					window.location.assign( answer.confirmation.url );
				} else {
					finish( answer );
				}
				// Mail that waits goes now; nobody waits for it, and it outlives the page.
				if ( answer.queue ) {
					fetch( data.rest + 'queue', { method: 'POST', keepalive: true } ).catch( () => {} );
				}
				return;
			}
			setBusy( false );
			if ( answer.errors ) {
				answer.errors = fromServer( answer.errors );
			}
			report( answer.message || ui.network, answer.errors );
			emit( 'error', { answer } );
		};

