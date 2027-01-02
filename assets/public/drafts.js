/**
 * Liberonda Forms answers that are not sent yet: kept in this browser, saved on the site to continue
 * later with a link, saved as they are written where the owner may read them. Each part works only
 * when the form asks for it. Fields that must never be kept are named by the server, which checks
 * again what it gets.
 */
( function () {
	'use strict';

	const LINK = /^#lbf-draft=(\d+)\.([0-9a-f]{64})$/;
	const DAY = 86400000;
	const WRITTEN = /^(number|currency|quantity|product)$/;
	const CONSENT = /^(privacy|terms)$/;

	const make = ( tag, props, ...children ) => {
		const node = document.createElement( tag );
		for ( const [ name, value ] of Object.entries( props || {} ) ) {
			node.setAttribute( name, value );
		}
		node.append( ...children );
		return node;
	};

	// Storage can be full, or forbidden by the browser: the form works all the same.
	const store = ( area, name, value ) => {
		try {
			if ( undefined === value ) {
				return JSON.parse( window[ area ].getItem( name ) );
			}
			if ( null === value ) {
				window[ area ].removeItem( name );
			} else {
				window[ area ].setItem( name, JSON.stringify( value ) );
			}
		} catch ( error ) {
			// Nothing is kept.
		}
		return null;
	};
	const nameOf = ( id ) => 'lbf-draft-' + id;
	const forget = ( id ) => {
		store( 'localStorage', nameOf( id ), null );
		store( 'sessionStorage', nameOf( id ), null );
	};

	// "liberonda_forms[key][a][]" is [ "key", "a", "" ].
	const pathOf = ( name ) => [ ...name.slice( 15 ).matchAll( /\[([^\]]*)\]/g ) ].map( ( found ) => found[ 1 ] );

	// Names and values as PHP reads them: { key: text, list or parts }. The rows of a group get names
	// that are no numbers: an object puts those in order, and a row that was moved would go back.
	const nest = ( entries, types ) => {
		const out = {};
		for ( const [ name, value ] of entries ) {
			const path = pathOf( name );
			if ( 'repeater' === types.get( path[ 0 ] ) && path.length > 1 ) {
				path[ 1 ] = 'row-' + path[ 1 ];
			}
			let place = out;
			path.forEach( ( part, i ) => {
				const at = '' === part ? Object.keys( place ).filter( ( key ) => /^\d+$/.test( key ) ).length : part;
				if ( i === path.length - 1 ) {
					place[ at ] = value;
				} else {
					place[ at ] = place[ at ] && 'object' === typeof place[ at ] ? place[ at ] : {};
					place = place[ at ];
				}
			} );
		}
		return out;
	};
	const listOf = ( value ) =>
		( null !== value && 'object' === typeof value
			? Object.keys( value )
					.filter( ( key ) => /^\d+$/.test( key ) )
					.map( ( key ) => value[ key ] )
			: undefined === value || null === value ? [] : [ value ]
		).filter( ( one ) => 'object' !== typeof one ).map( String );
	const isEmpty = ( value ) => ( value && 'object' === typeof value ? Object.values( value ).every( isEmpty ) : undefined === value || null === value || '' === value );

	// Only the first copy of a form on a page takes the link, and only once.
	const taken = new Set();
	const linked = ( id ) => {
		const found = LINK.exec( window.location.hash );
		if ( ! found || Number( found[ 1 ] ) !== id || taken.has( found[ 2 ] ) ) {
			return '';
		}
		taken.add( found[ 2 ] );
		// Not in the address any more: it would end in bookmarks, in shared links and on screens.
		window.history.replaceState( window.history.state, '', window.location.pathname + window.location.search );
		return found[ 2 ];
	};

	( window.liberondaFormsModules = window.liberondaFormsModules || {} ).drafts = function ( form, api ) {
		const { config } = api;
		const set = config.drafts;
		if ( ! set ) {
			return;
		}
		const { words } = set;
		const { id } = config;
		const types = new Map( config.fields.map( ( field ) => [ field.key, field.type ] ) );
		const preview = !! config.preview;
		const dom = form.id;
		const piece = document.querySelector( `.lbf-piece[data-lbf-form="${ dom }"]` );
		const root = piece || form.parentElement;
		const foot = document.querySelector( `[data-lbf-draft][data-lbf-form="${ dom }"]` );
		const hidden = [ ...form.elements ].find( ( el ) => 'liberonda_forms_draft_token' === el.name );

		let token = '';
		// The visitor did something: what scripts fill in by themselves is no reason to keep anything.
		let touched = false;
		let asking = false;
		let filling = false;
		let ended = false;
		let shown = false;
		let before = '';
		let busy = null;
		let timer = 0;

		const useToken = ( value ) => {
			token = value || '';
			if ( hidden ) {
				hidden.value = token;
			}
			store( 'sessionStorage', nameOf( id ), token ? { token } : null );
		};

		/* Reading the form. */

		const collect = ( files ) =>
			[ ...new FormData( form ) ].filter( ( [ name, value ] ) => {
				if ( ! name.startsWith( 'liberonda_forms[' ) || 'string' !== typeof value ) {
					return false;
				}
				const path = pathOf( name );
				return ! set.never.includes( path[ 0 ] ) && ! ( set.inside[ path[ 0 ] ] || [] ).includes( path[ 2 ] ) && ( files || 'file' !== types.get( path[ 0 ] ) );
			} );
		const pageNow = () => {
			const open = [ ...document.querySelectorAll( `.lbf-page[data-lbf-form="${ dom }"]` ) ].find( ( page ) => ! page.hidden );
			return open ? Math.max( 0, config.pages.findIndex( ( page ) => page.key === open.dataset.lbfPage ) ) : 0;
		};

		const body = ( fields ) => {
			const data = new FormData();
			for ( const [ name, value ] of Object.entries( { liberonda_forms_lang: config.lang, liberonda_forms_draft_token: token, ...fields } ) ) {
				data.append( name, value );
			}
			return data;
		};
		const packed = ( way ) => {
			const data = body( { liberonda_forms_draft: way, liberonda_forms_draft_page: pageNow(), liberonda_forms_address: window.location.href.split( '#' )[ 0 ], liberonda_forms_source: form.elements.liberonda_forms_source?.value || '' } );
			collect( true ).forEach( ( [ name, value ] ) => data.append( name, value ) );
			return data;
		};
		const post = async ( path, data ) => {
			const answer = await fetch( `${ config.rest }draft/${ id }${ path }`, { method: 'POST', body: data, headers: { Accept: 'application/json' } } );
			return answer.json();
		};

		/* Putting answers back. */

		const fill = ( list, value, at ) => {
			// Controls with the same name take their values in order.
			const turn = {};
			for ( const el of list ) {
				const path = pathOf( el.name ).slice( at );
				const last = path.pop();
				let place = value;
				for ( const part of path ) {
					place = place && 'object' === typeof place ? place[ part ] : undefined;
				}
				const many = undefined === last || '' === last;
				const given = many ? listOf( place ) : listOf( place && 'object' === typeof place ? place[ last ] : undefined );
				if ( 'checkbox' === el.type || 'radio' === el.type ) {
					el.checked = given.includes( el.value );
				} else if ( 'SELECT' === el.tagName && el.multiple ) {
					[ ...el.options ].forEach( ( option ) => ( option.selected = given.includes( option.value ) ) );
				} else if ( 'file' !== el.type ) {
					const n = ( turn[ el.name ] = ( turn[ el.name ] ?? -1 ) + 1 );
					if ( 'SELECT' !== el.tagName ) {
						el.value = given[ n ] ?? '';
					} else if ( [ ...el.options ].some( ( option ) => option.value === ( given[ n ] ?? '' ) ) ) {
						// A choice that is gone leaves the list as it is.
						el.value = given[ n ] ?? '';
					}
				}
			}
		};

		const fillRows = ( key, value ) => {
			const rows = Object.values( value && 'object' === typeof value ? value : {} ).filter( ( row ) => row && 'object' === typeof row );
			api.rows( key, rows.length );
			const groups = new Map();
			// The form gives no controls for a group as a whole: they are found by their names.
			for ( const el of [ ...form.elements ].filter( ( one ) => ( one.name || '' ).startsWith( `liberonda_forms[${ key }][` ) ) ) {
				const [ , row, inner ] = pathOf( el.name );
				if ( row && inner && '_' !== inner ) {
					groups.set( row, [ ...( groups.get( row ) || [] ), el ] );
				}
			}
			[ ...groups.values() ].forEach( ( list, n ) => rows[ n ] && fill( list, rows[ n ], 2 ) );
			// An order is not kept in plain controls.
			api.rowsOf( key ).forEach( ( row, n ) => row.fields.forEach( ( one ) => 'ranking' === one.type && rows[ n ]?.[ one.sub ] && api.write( one, listOf( rows[ n ][ one.sub ] ) ) ) );
		};

		const fillFiles = ( key, value ) => {
			const box = api.field( key )?.querySelector( '[data-lbf-files]' );
			box?.querySelectorAll( '.lbf-file-kept[data-lbf-back]' ).forEach( ( el ) => el.remove() );
			for ( const one of box ? listOf( value ) : [] ) {
				const input = make( 'input', { type: 'checkbox', form: dom, name: box.dataset.lbfFiles, value: one } );
				input.checked = true;
				box.prepend( make( 'label', { class: 'lbf-choice lbf-file-kept', 'data-lbf-back': '' }, input, ' ', make( 'span', {}, one.slice( 33 ) ) ) );
			}
		};

		const putBack = ( answers, same ) => {
			filling = true;
			// Twice: an answer can change the choices, the boxes or the rows of another field.
			for ( const second of [ false, true ] ) {
				for ( const { key, type } of config.fields ) {
					if ( ! config.texts.fields[ key ] || set.never.includes( key ) || 'calculation' === type ) {
						continue;
					}
					const given = Object.prototype.hasOwnProperty.call( answers, key );
					if ( ! given ) {
						// Nothing was ticked. Or the field was out of sight, and then it stays as it is.
						if ( same && second && api.state( key )?.visible && ! CONSENT.test( type ) ) {
							api.controls( key ).forEach( ( el ) => /^(checkbox|radio)$/.test( el.type ) && ! el.closest( '.lbf-file-kept' ) && ( el.checked = false ) );
							api.changed( key );
						}
						continue;
					}
					const value = answers[ key ];
					if ( 'file' === type ) {
						if ( ! second ) {
							fillFiles( key, value );
						}
					} else if ( 'repeater' === type ) {
						fillRows( key, value );
					} else if ( 'ranking' === type ) {
						api.set( key, listOf( value ) );
					} else {
						fill( api.controls( key ), value, 1 );
					}
					api.changed( key );
				}
			}
			filling = false;
		};

		// Where the visitor was: the page, or the question after the last answer.
		const goBack = ( answers, page ) => {
			const start = root.querySelector( '[data-lbf-welcome]:not([hidden]) [data-lbf-start]' );
			start?.click();
			const asked = config.fields.filter( ( field ) => config.texts.fields[ field.key ] && ! field.silent && 'calculation' !== field.type && api.state( field.key )?.visible );
			const last = asked.reduce( ( found, field, n ) => ( isEmpty( answers[ field.key ] ) ? found : n ), -1 );
			const next = asked[ Math.min( last + 1, asked.length - 1 ) ];
			if ( next && ! form.dispatchEvent( new CustomEvent( 'liberonda_forms:goto', { detail: { key: next.key }, cancelable: true } ) ) ) {
				return;
			}
			if ( page > 0 && config.pages[ page ] ) {
				api.go( config.pages[ page ].key );
			}
		};

		/* The quiet bar above the form. */

		const bar = make( 'div', { class: 'lbf-draft-bar', 'data-lbf-form': dom } );
		const said = make( 'div', { role: 'status', class: 'lbf-draft-text' } );
		const buttons = make( 'div', { class: 'lbf-draft-buttons' } );
		bar.append( said, buttons );
		bar.hidden = true;
		if ( piece ) {
			piece.prepend( bar );
		} else {
			form.before( bar );
		}
		const button = ( text, run ) => {
			const el = make( 'button', { type: 'button' }, text );
			el.addEventListener( 'click', run );
			return el;
		};
		const say = ( lines, ...acts ) => {
			bar.hidden = false;
			said.replaceChildren( ...lines.filter( Boolean ).map( ( line ) => make( 'p', {}, line ) ) );
			buttons.replaceChildren( ...acts );
		};
		const quiet = () => {
			bar.hidden = true;
			said.replaceChildren();
			buttons.replaceChildren();
		};
		const again = () =>
			button( words.restart, async ( event ) => {
				event.currentTarget.setAttribute( 'aria-disabled', 'true' );
				ended = true;
				forget( id );
				if ( hidden ) {
					hidden.value = '';
				}
				if ( token ) {
					await post( '/drop', body( {} ) ).catch( () => {} );
				}
				// The page as it was. Some browsers fill in a reloaded page with what stood in it.
				form.reset();
				window.location.reload();
			} );
		const backAgain = ( notes ) => {
			say( [ words.back, ...notes, set.forgotten.length ? words.never.replace( '%s', () => set.forgotten.join( ', ' ) ) : '' ], button( words.close, quiet ), again() );
			before = JSON.stringify( collect( true ) );
		};

		/* In this browser. */

		const write = () => {
			const entries = collect( false );
			if ( entries.some( ( [ , value ] ) => '' !== value.trim() ) ) {
				store( 'localStorage', nameOf( id ), { at: Date.now(), entries, page: pageNow(), token, shape: set.shape, version: set.version, number: config.number, files: collect( true ).length > entries.length } );
			}
		};
		const kept = () => {
			const found = set.browser && store( 'localStorage', nameOf( id ) );
			if ( found && Array.isArray( found.entries ) && Date.now() - found.at < set.browser * DAY ) {
				return found;
			}
			if ( found ) {
				store( 'localStorage', nameOf( id ), null );
			}
			return null;
		};
		const fromBrowser = ( found ) => {
			const answers = nest( found.entries, types );
			for ( const [ key, type ] of types ) {
				if ( CONSENT.test( type ) && found.version !== set.version ) {
					// A tick says yes to the words that stood beside it, which may be others now.
					delete answers[ key ];
				}
				if ( WRITTEN.test( type ) && 'string' === typeof answers[ key ] && found.number && found.number.join() !== config.number.join() ) {
					answers[ key ] = answers[ key ].split( found.number[ 1 ] ).join( '' ).replace( found.number[ 0 ], config.number[ 0 ] );
				}
			}
			const same = found.shape === set.shape;
			putBack( answers, same );
			goBack( answers, same ? found.page : 0 );
			backAgain( [ same ? '' : words.changed, found.files ? words.files : '' ] );
		};

		/* On the site. */

		const open = async ( wanted ) => {
			token = wanted;
			say( [ words.opening ] );
			let answer = null;
			try {
				answer = await post( '/open', body( {} ) );
			} catch ( error ) {
				answer = null;
			}
			if ( 'ok' !== answer?.status ) {
				token = '';
				if ( 'gone' === answer?.code ) {
					useToken( '' );
				}
				say( [ answer?.message || config.texts.ui.network ], button( words.close, quiet ) );
				return false;
			}
			useToken( wanted );
			// The owner may be reading it: a consent taken back from now on must reach the site.
			shown = set.unfinished;
			putBack( answer.answers, ! answer.notes.length );
			goBack( answer.answers, answer.page );
			backAgain( answer.notes );
			return true;
		};

		const agreed = () => set.unfinished && ( ! set.consent || '1' === String( api.get( set.consent ) ) );

		// One after the other: the first answer brings the token of the next.
		const keepOnSite = () => {
			window.clearTimeout( timer );
			timer = 0;
			if ( ended || preview || ( ! agreed() && ! shown ) ) {
				return busy || Promise.resolve();
			}
			const run = ( busy || Promise.resolve() )
				.then( () => ( ended ? null : post( '', packed( 'keep' ) ) ) )
				.then( ( answer ) => {
					if ( 'ok' === answer?.status ) {
						shown = answer.kept;
						useToken( answer.token );
					} else if ( 'gone' === answer?.code ) {
						// Sent or deleted in another window: it must not come back by itself.
						useToken( '' );
						ended = true;
					}
				} )
				.catch( () => {} )
				.finally( () => {
					busy = busy === run ? null : busy;
				} );
			busy = run;
			return run;
		};

		const note = () => {
			if ( asking || filling || ended || preview || ! touched ) {
				return;
			}
			const now = JSON.stringify( collect( true ) );
			if ( now === before ) {
				return;
			}
			before = now;
			if ( set.browser ) {
				write();
			}
			if ( set.unfinished && ! timer ) {
				timer = window.setTimeout( keepOnSite, 5000 );
			}
		};

		/* "Save and continue later". */

		const line = make( 'p', { class: 'lbf-draft-status', role: 'status' } );
		const dialog = ( answer ) => {
			const name = dom + '-draft';
			// Outside of every form: Enter in these boxes sends nothing.
			const link = make( 'input', { type: 'text', readonly: '', id: name + '-link', form: 'lbf-none', value: answer.link } );
			const status = make( 'p', { class: 'lbf-draft-status', role: 'status' } );
			const copy = button( words.copy, async () => {
				link.select();
				try {
					await navigator.clipboard.writeText( answer.link );
					status.textContent = words.copied;
				} catch ( error ) {
					status.textContent = words.marked;
				}
			} );
			const parts = [
				make( 'h2', { id: name + '-title', tabindex: '-1' }, words.title ),
				make( 'p', {}, words.until.replace( '%s', () => answer.until ) ),
				make( 'label', { for: link.id }, words.link ),
				make( 'div', { class: 'lbf-draft-row' }, link, copy ),
			];
			if ( set.mail ) {
				const mail = make( 'input', { type: 'email', id: name + '-mail', form: 'lbf-none', autocomplete: 'email', 'aria-describedby': name + '-said' } );
				const first = config.fields.find( ( field ) => 'email' === field.type );
				const typed = first && api.get( first.key );
				mail.value = 'string' === typeof typed ? typed : '';
				status.id = name + '-said';
				const send = button( words.send, async () => {
					if ( send.getAttribute( 'aria-disabled' ) ) {
						return;
					}
					const wrong = ! /^\S+@\S+\.\S+$/.test( mail.value.trim() );
					mail.removeAttribute( 'aria-invalid' );
					if ( wrong ) {
						mail.setAttribute( 'aria-invalid', 'true' );
						status.textContent = words.address;
						mail.focus();
						return;
					}
					send.setAttribute( 'aria-disabled', 'true' );
					let sent = null;
					try {
						sent = await post( '/mail', body( { email: mail.value.trim() } ) );
					} catch ( error ) {
						sent = null;
					}
					send.removeAttribute( 'aria-disabled' );
					status.textContent = sent?.message || config.texts.ui.network;
				} );
				mail.addEventListener( 'keydown', ( event ) => {
					if ( 'Enter' === event.key ) {
						event.preventDefault();
						send.click();
					}
				} );
				parts.push( make( 'label', { for: mail.id }, words.email ), make( 'div', { class: 'lbf-draft-row' }, mail, send ) );
			}
			parts.push( status );
			if ( set.forgotten.length ) {
				parts.push( make( 'p', {}, words.never.replace( '%s', () => set.forgotten.join( ', ' ) ) ) );
			}
			const box = make( 'dialog', { class: 'lbf-draft-dialog', 'aria-labelledby': name + '-title' }, ...parts );
			box.append( button( words.close, () => box.close() ) );
			box.addEventListener( 'close', () => {
				box.remove();
				foot?.querySelector( '.lbf-draft-save' )?.focus();
			} );
			// Keys meant for this box are not for the form below it, nor for the window it may be in.
			box.addEventListener( 'keydown', ( event ) => event.stopPropagation() );
			root.append( box );
			box.showModal();
			box.querySelector( 'h2' ).focus();
		};

		const save = async ( event ) => {
			// The browser would post the form, for who has no script.
			event.preventDefault();
			const el = event.currentTarget;
			if ( el.getAttribute( 'aria-disabled' ) ) {
				return;
			}
			if ( preview ) {
				line.textContent = words.preview;
				return;
			}
			const files = config.fields.filter( ( field ) => 'file' === field.type );
			if ( files.some( ( field ) => window.liberondaFormsTypes?.file?.check( field, api, {} )?.message === config.texts.ui.fileWait ) ) {
				line.textContent = words.wait;
				return;
			}
			el.setAttribute( 'aria-disabled', 'true' );
			line.textContent = words.saving;
			window.clearTimeout( timer );
			timer = 0;
			let answer = null;
			try {
				await busy;
				busy = post( '', packed( 'save' ) );
				answer = await busy;
			} catch ( error ) {
				answer = null;
			}
			busy = null;
			el.removeAttribute( 'aria-disabled' );
			if ( 'ok' !== answer?.status ) {
				line.textContent = answer?.message || words.failed;
				return;
			}
			line.textContent = '';
			ended = false;
			// A bar that still asks about older answers has nothing more to ask.
			if ( asking ) {
				asking = false;
				quiet();
			}
			useToken( answer.token );
			if ( set.browser ) {
				write();
			}
			dialog( answer );
		};
		const saver = foot?.querySelector( '.lbf-draft-save' );
		if ( saver ) {
			saver.type = 'button';
			saver.addEventListener( 'click', save );
			saver.parentElement.after( line );
		}

		/* Listening. */

		const mine = ( event ) => {
			if ( event.isTrusted && ( event.target.form === form || event.target.closest?.( `[data-lbf-form="${ dom }"]` ) ) ) {
				touched = true;
			}
		};
		[ 'input', 'change', 'click', 'keydown' ].forEach( ( name ) => document.addEventListener( name, mine, true ) );
		api.on( 'change', note );
		api.on( 'page', note );
		api.before( () => {
			// What is being saved arrives before the message, which then takes its place.
			window.clearTimeout( timer );
			timer = 0;
			return busy;
		} );
		const finished = () => {
			ended = true;
			window.clearTimeout( timer );
			forget( id );
			token = '';
			if ( hidden ) {
				hidden.value = '';
			}
			quiet();
		};
		api.on( 'success', finished );
		api.on( 'thanks', () => {
			// The same form may stay, empty and ready for another answer.
			document.querySelectorAll( `.lbf-file-kept[data-lbf-back] [form="${ dom }"]` ).forEach( ( el ) => el.closest( '.lbf-file-kept' ).remove() );
			before = JSON.stringify( collect( true ) );
			touched = false;
			shown = false;
			ended = false;
		} );
		document.addEventListener( 'visibilitychange', () => {
			if ( 'hidden' !== document.visibilityState || ! timer || ended ) {
				return;
			}
			if ( token && ! busy && navigator.sendBeacon ) {
				window.clearTimeout( timer );
				timer = 0;
				navigator.sendBeacon( `${ config.rest }draft/${ id }`, packed( 'keep' ) );
			} else {
				keepOnSite();
			}
		} );

		const begin = () => {
			before = JSON.stringify( collect( true ) );
			if ( preview ) {
				return;
			}
			const wanted = linked( id );
			if ( wanted ) {
				open( wanted );
				return;
			}
			// Without JavaScript until a moment ago, or an answer with errors: what stands there is newer.
			if ( hidden?.value || document.querySelector( `.lbf-messages[data-lbf-form="${ dom }"] .lbf-summary-errors` ) ) {
				token = hidden?.value || '';
				return;
			}
			const found = kept();
			const session = store( 'sessionStorage', nameOf( id ) )?.token || '';
			if ( ! found && ! session ) {
				return;
			}
			asking = true;
			// Also when the visitor does not choose: once the form is sent, what was kept goes.
			useToken( session || found.token || '' );
			const go = button( words.go, async () => {
				asking = false;
				// The site has the files too, and what was written last.
				if ( ! ( token && ( await open( token ) ) ) && found ) {
					fromBrowser( found );
				}
				// The button that had the focus is gone.
				if ( [ null, document.body ].includes( document.activeElement ) ) {
					[ ...form.querySelectorAll( '.lbf-field :is(input:not([type="hidden"]), select, textarea)' ) ].find( ( el ) => el.offsetParent )?.focus();
				}
			} );
			say( [ words.found ], go, again() );
		};
		api.on( 'ready', begin );
		window.addEventListener( 'hashchange', () => {
			const wanted = linked( id );
			if ( wanted && ! preview ) {
				asking = false;
				open( wanted );
			}
		} );
	};

	// After the road without the script, the page shows only the thanks: nothing is left to keep.
	const sent = () => {
		for ( const script of document.querySelectorAll( 'script[data-lbf-data]' ) ) {
			try {
				const data = JSON.parse( script.textContent );
				if ( data.done ) {
					forget( data.id );
				}
			} catch ( error ) {
				// Not ours to judge: the form says what is wrong with it.
			}
		}
	};
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', sent );
	} else {
		sent();
	}
}() );
