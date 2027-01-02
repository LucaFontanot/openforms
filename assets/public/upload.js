/**
 * Liberonda Forms files: dropped or chosen, sent at once in pieces with their progress, tried again
 * after a lost connection. The form then carries only the names the server gave them.
 */
( function () {
	'use strict';

	const lists = new WeakMap();
	const listOf = ( { key }, api ) => lists.get( api.field( key ) || {} );

	( window.liberondaFormsTypes = window.liberondaFormsTypes || {} ).file = {
		read: ( field, api ) => {
			const list = listOf( field, api );
			return list ? list.values() : [ ...( api.field( field.key )?.querySelector( 'input[type="file"]' )?.files || [] ) ].map( ( file ) => file.name );
		},
		// A script cannot choose a file, only take files away.
		write: ( field, api, value ) => ( '' === value || ! value?.length ) && listOf( field, api )?.clear(),
		check: ( field, api, state ) => {
			const list = listOf( field, api );
			const words = api.config.texts.ui;
			if ( list?.busy() ) {
				return { message: words.fileWait };
			}
			if ( list?.failed() ) {
				return { message: words.fileFix };
			}
			const count = window.liberondaFormsTypes.file.read( field, api ).length;
			if ( ! count ) {
				return state.required ? [ 'required' ] : null;
			}
			return count > field.most ? [ 'many' ] : count < field.least ? [ 'few' ] : null;
		},
		shown: ( field, api ) => ( listOf( field, api )?.names() || window.liberondaFormsTypes.file.read( field, api ) ).join( ', ' ),
	};

	const make = ( tag, props, ...children ) => {
		const node = document.createElement( tag );
		for ( const [ name, value ] of Object.entries( props || {} ) ) {
			node.setAttribute( name, value );
		}
		node.append( ...children );
		return node;
	};
	const stopped = () => Object.assign( new Error( 'stopped' ), { stopped: true } );
	// An event that has passed is not told again: whoever waited asks here.
	const going = ( signal ) => {
		if ( signal?.aborted ) {
			throw stopped();
		}
	};
	const pause = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );

	// A photograph made smaller here, where it saves the visitor's data. One that is small enough,
	// or that this browser cannot read, goes as it is.
	const shrink = async ( file, side ) => {
		if ( ! side || ! /^image\/(jpeg|png|webp)$/.test( file.type ) || ! window.createImageBitmap ) {
			return file;
		}
		try {
			const picture = await createImageBitmap( file, { imageOrientation: 'from-image' } );
			const share = side / Math.max( picture.width, picture.height );
			if ( share >= 1 ) {
				picture.close();
				return file;
			}
			const canvas = make( 'canvas' );
			canvas.width = Math.round( picture.width * share );
			canvas.height = Math.round( picture.height * share );
			const paper = canvas.getContext( '2d' );
			paper.imageSmoothingQuality = 'high';
			paper.drawImage( picture, 0, 0, canvas.width, canvas.height );
			picture.close();
			const blob = await new Promise( ( done ) => canvas.toBlob( done, file.type, 0.88 ) );
			// A browser that cannot write this type gives another one.
			return blob && blob.type === file.type ? new File( [ blob ], file.name, { type: file.type } ) : file;
		} catch ( error ) {
			return file;
		}
	};

	( window.liberondaFormsModules = window.liberondaFormsModules || {} ).upload = ( form, api ) => {
		const { config } = api;
		const words = config.texts.ui;
		// Two at a time, over the whole form: a phone has one connection.
		let running = 0;
		const waiting = [];
		const next = () => {
			while ( running < 2 && waiting.length ) {
				running++;
				waiting
					.shift()()
					.catch( () => {} )
					.finally( () => {
						running--;
						next();
					} );
			}
		};

		const post = ( path, body, { signal, progress } = {} ) =>
			new Promise( ( done, fail ) => {
				going( signal );
				const call = new XMLHttpRequest();
				call.open( 'POST', config.rest + path );
				call.setRequestHeader( 'Accept', 'application/json' );
				call.timeout = 120000;
				call.upload.onprogress = ( event ) => progress?.( event.loaded );
				call.onload = () => {
					let answer = null;
					try {
						answer = JSON.parse( call.responseText );
					} catch ( error ) {
						answer = null;
					}
					done( { status: call.status, answer } );
				};
				call.onerror = call.ontimeout = () => fail( new TypeError( 'network' ) );
				call.onabort = () => fail( stopped() );
				signal?.addEventListener( 'abort', () => call.abort() );
				call.send( body );
			} );

		const bytes = ( n ) => {
			const large = n >= 1048576;
			const size = n / ( large ? 1048576 : 1024 );
			return size.toLocaleString( config.lang.replace( /_/g, '-' ).split( '-' ).slice( 0, 2 ).join( '-' ), { maximumFractionDigits: size < 10 ? 1 : 0 } ) + ' ' + words.fileUnits[ large ? 1 : 0 ];
		};

		for ( const field of config.fields ) {
			const wrap = 'file' === field.type ? api.field( field.key ) : null;
			const root = wrap?.querySelector( '[data-lbf-files]' );
			const input = root?.querySelector( 'input[type="file"]' );
			if ( ! input ) {
				continue;
			}
			const says = config.texts.fields[ field.key ];
			const name = root.dataset.lbfFiles;
			const box = root.querySelector( '.lbf-drop' );
			const rows = root.querySelector( '.lbf-file-list' );
			const live = root.querySelector( '[aria-live]' );
			const camera = root.querySelector( '[data-lbf-camera]' );
			let items = [];

			const changed = () => {
				const off = !! api.state( field.key )?.disabled;
				items.forEach( ( item ) => ( item.input.disabled = off || ! item.value ) );
				api.changed( field.key );
			};
			const count = () => items.filter( ( item ) => 'bad' !== item.state || item.retry ).length;

			const show = ( item, state, text ) => {
				item.state = state;
				item.row.classList.toggle( 'lbf-file-bad', 'bad' === state );
				item.says.textContent = text;
				item.bar.hidden = 'busy' !== state;
				item.again.hidden = 'bad' !== state || ! item.retry;
			};

			const forget = ( upload ) => {
				const body = new FormData();
				body.append( 'upload', upload );
				post( 'upload/remove', body ).catch( () => {} );
			};

			const drop = ( item, quiet ) => {
				item.stop.abort();
				if ( item.upload ) {
					forget( item.upload );
				}
				if ( item.picture ) {
					URL.revokeObjectURL( item.picture );
				}
				const at = items.indexOf( item );
				items = items.filter( ( one ) => one !== item );
				item.row.remove();
				if ( ! quiet ) {
					live.textContent = words.fileGone.replace( '%s', () => item.name );
					( items[ Math.min( at, items.length - 1 ) ]?.gone || input ).focus();
					changed();
				}
			};

			const send = async ( item ) => {
				const { signal } = item.stop;
				if ( signal.aborted ) {
					return;
				}
				show( item, 'busy', bytes( item.file.size ) );
				let tries = 0;
				// A phone that changes network fails for a moment: three more tries, each later.
				const sure = async ( work ) => {
					for ( ;; ) {
						try {
							const found = await work();
							if ( ! ( found.status >= 500 || null === found.answer ) || tries >= 3 ) {
								return found;
							}
						} catch ( error ) {
							if ( error.stopped || tries >= 3 ) {
								throw error;
							}
						}
						await pause( 1000 * 2 ** tries++ );
						going( signal );
					}
				};
				const failed = ( text, retry ) => {
					item.retry = retry;
					show( item, 'bad', text );
					live.textContent = `${ item.name }: ${ text }`;
					changed();
				};
				try {
					item.file = await shrink( item.file, field.side );
					going( signal );
					if ( item.file.size > field.bytes ) {
						failed( says.size, false );
						return;
					}
					if ( ! item.upload ) {
						const token = await api.token();
						going( signal );
						const body = new FormData();
						for ( const [ part, value ] of Object.entries( { token, field: field.key, name: item.name, size: item.file.size, lang: config.lang } ) ) {
							body.append( part, value );
						}
						const { answer } = await sure( () => post( 'upload/' + config.id, body, { signal } ) );
						if ( signal.aborted && answer?.upload ) {
							// Taken away while the answer was arriving: the server has a place for it.
							forget( answer.upload );
						}
						going( signal );
						if ( 'ok' !== answer?.status ) {
							failed( answer?.message || says.failed, ! /^(kind|size|empty|field)$/.test( answer?.code ) );
							return;
						}
						item.upload = answer.upload;
						item.piece = answer.piece;
						item.offset = 0;
					}
					for ( ;; ) {
						const from = item.offset;
						const body = new FormData();
						body.append( 'upload', item.upload );
						body.append( 'offset', from );
						body.append( 'lang', config.lang );
						body.append( 'piece', item.file.slice( from, from + item.piece ), 'piece' );
						const progress = ( sent ) => {
							const share = Math.min( 1, ( from + sent ) / item.file.size );
							item.fill.style.inlineSize = share * 100 + '%';
							item.bar.setAttribute( 'aria-valuenow', Math.round( share * 100 ) );
						};
						const { answer } = await sure( () => post( 'upload/piece', body, { signal, progress } ) );
						going( signal );
						if ( 'ok' === answer?.status ) {
							item.value = item.input.value = answer.value;
							show( item, 'done', bytes( answer.size ) );
							live.textContent = words.fileDone.replace( '%s', () => item.name );
							changed();
							return;
						}
						if ( 'more' !== answer?.status || ( answer.offset <= from && ++tries > 5 ) ) {
							if ( /^(kind|gone)$/.test( answer?.code ) ) {
								item.upload = '';
							}
							failed( answer?.message || says.failed, 'kind' !== answer?.code );
							return;
						}
						if ( answer.offset > from ) {
							tries = 0;
						}
						item.offset = answer.offset;
					}
				} catch ( error ) {
					if ( ! error.stopped ) {
						failed( error instanceof TypeError ? words.network : says.failed, true );
					}
				}
			};

			const add = ( file ) => {
				const extension = ( /\.([^.]+)$/.exec( file.name )?.[ 1 ] || '' ).toLowerCase();
				const item = { file, name: file.name, state: 'busy', value: '', upload: '', offset: 0, retry: false, stop: new AbortController() };
				const face = make( 'span', { class: 'lbf-file-face', 'aria-hidden': 'true' }, make( 'span', {}, extension.slice( 0, 4 ).toUpperCase() ) );
				if ( /^image\/(jpeg|png|gif|webp|avif)$/.test( file.type ) && file.size < 3e7 ) {
					item.picture = URL.createObjectURL( file );
					const image = make( 'img', { src: item.picture, alt: '' } );
					image.onload = () => face.replaceChildren( image );
				}
				item.says = make( 'span', { class: 'lbf-file-state' } );
				item.fill = make( 'span' );
				item.bar = make( 'span', { class: 'lbf-file-bar', role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': 0, 'aria-label': file.name }, item.fill );
				item.again = make( 'button', { type: 'button', class: 'lbf-file-act', 'aria-label': words.fileRetry.replace( '%s', () => file.name ) }, words.fileAgain );
				item.gone = make( 'button', { type: 'button', class: 'lbf-file-act', 'aria-label': words.fileRemove.replace( '%s', () => file.name ) }, '\u2715' );
				item.input = make( 'input', { type: 'hidden', name, form: form.id, disabled: '' } );
				item.row = make( 'span', { class: 'lbf-file lbf-box', role: 'listitem' }, face, make( 'span', { class: 'lbf-file-name', title: file.name }, file.name ), item.says, make( 'span', { class: 'lbf-file-acts' }, item.again, item.gone ), item.bar, item.input );
				item.gone.addEventListener( 'click', () => drop( item ) );
				item.again.addEventListener( 'click', () => {
					item.retry = false;
					show( item, 'busy', bytes( item.file.size ) );
					item.gone.focus();
					waiting.push( () => send( item ) );
					next();
					changed();
				} );
				items.push( item );
				rows.append( item.row );
				const wrong = ! field.extensions.includes( extension ) ? 'kind' : ! file.size ? 'failed' : file.size > field.bytes && ! ( field.side && /^image\/(jpeg|png|webp)$/.test( file.type ) ) ? 'size' : '';
				if ( wrong ) {
					show( item, 'bad', says[ wrong ] );
					live.textContent = `${ file.name }: ${ says[ wrong ] }`;
				} else if ( config.preview ) {
					item.value = file.name;
					show( item, 'done', words.filePreview );
				} else {
					show( item, 'busy', bytes( file.size ) );
					waiting.push( () => send( item ) );
				}
			};

			const take = ( files ) => {
				if ( api.state( field.key )?.disabled || ! files.length ) {
					return;
				}
				// Where one file is wanted, another takes its place.
				if ( 1 === field.most && ! kept().length ) {
					[ ...items ].forEach( ( item ) => drop( item, true ) );
				}
				const room = Math.max( 0, field.most - count() - kept().length );
				[ ...files ].slice( 0, room ).forEach( add );
				changed();
				if ( files.length > room ) {
					live.textContent = says.many;
					more.textContent = says.many;
				}
				more.hidden = files.length <= room;
				next();
			};

			// Files that came with the form without the script, shown again after a mistake.
			const kept = () => [ ...root.querySelectorAll( '.lbf-file-kept input:checked' ) ];
			const more = make( 'span', { class: 'lbf-error', hidden: '' } );
			rows.after( more );

			lists.set( wrap, {
				values: () => kept().map( ( el ) => el.value ).concat( items.filter( ( item ) => item.value ).map( ( item ) => item.value ) ),
				names: () => kept().map( ( el ) => el.value.slice( 33 ) ).concat( items.filter( ( item ) => item.value ).map( ( item ) => item.name ) ),
				busy: () => items.some( ( item ) => 'busy' === item.state ),
				failed: () => items.some( ( item ) => 'bad' === item.state ),
				clear: () => [ ...items ].forEach( ( item ) => drop( item, true ) ),
			} );

			// From here on the files travel by themselves.
			input.removeAttribute( 'name' );
			input.required = false;
			root.classList.add( 'lbf-files-live' );
			const chosen = ( event ) => {
				event.stopPropagation();
				const files = [ ...event.target.files ];
				event.target.value = '';
				take( files );
			};
			input.addEventListener( 'input', ( event ) => event.stopPropagation() );
			input.addEventListener( 'change', chosen );
			for ( const type of [ 'dragenter', 'dragover' ] ) {
				box.addEventListener( type, ( event ) => {
					event.preventDefault();
					box.classList.add( 'lbf-drop-over' );
				} );
			}
			for ( const type of [ 'dragleave', 'drop' ] ) {
				box.addEventListener( type, () => box.classList.remove( 'lbf-drop-over' ) );
			}
			box.addEventListener( 'drop', ( event ) => {
				event.preventDefault();
				take( event.dataTransfer?.files || [] );
			} );
			wrap.addEventListener( 'paste', ( event ) => take( event.clipboardData?.files || [] ) );

			// Only where there is a camera to hold: elsewhere it would open the same window.
			if ( camera && window.matchMedia( '(pointer: coarse)' ).matches && field.extensions.some( ( one ) => /^(jpe?g|png|webp|heic|mp4|mov)$/.test( one ) ) ) {
				const lens = make( 'input', { type: 'file', accept: field.extensions.includes( 'jpg' ) || field.extensions.includes( 'jpeg' ) ? 'image/*' : 'video/*', capture: camera.dataset.lbfCamera, hidden: '' } );
				lens.addEventListener( 'input', ( event ) => event.stopPropagation() );
				lens.addEventListener( 'change', chosen );
				camera.after( lens );
				camera.hidden = false;
				camera.addEventListener( 'click', () => lens.click() );
			}

			api.on( 'change', () => {
				const off = !! api.state( field.key )?.disabled;
				input.disabled = off;
				items.forEach( ( item ) => ( item.input.disabled = off || ! item.value ) );
			} );
			api.changed( field.key );
		}

		// Leaving now would lose what is on its way.
		window.addEventListener( 'beforeunload', ( event ) => {
			if ( running ) {
				event.preventDefault();
			}
		} );
	};
}() );
