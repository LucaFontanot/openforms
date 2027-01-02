/**
 * Liberonda Forms signatures: drawn with smooth lines that get thinner with speed, or typed and drawn
 * in a handwriting font. What is sent is a small picture, dark ink on white.
 */
( function () {
	'use strict';

	const pads = new WeakMap();
	const pad = ( { key }, api ) => pads.get( api.field( key ) || {} );

	( window.liberondaFormsTypes = window.liberondaFormsTypes || {} ).signature = {
		read: ( field, api ) => {
			const one = pad( field, api );
			return one ? one.value() : api.controls( field.key ).map( ( el ) => el.value.trim() ).find( Boolean ) || '';
		},
		// Nobody else signs: a rule can only clear it.
		write: ( field, api, value ) => '' === value && pad( field, api )?.clear( true ),
		check: ( field, api, state ) => ( state.required && ! ( window.liberondaFormsTypes.signature.read( field, api ) ) ? [ 'required' ] : null ),
		shown: ( field, api ) => ( window.liberondaFormsTypes.signature.read( field, api ) ? '\u2713' : '' ),
	};

	const make = ( tag, props, ...children ) => {
		const node = document.createElement( tag );
		for ( const [ name, value ] of Object.entries( props || {} ) ) {
			node.setAttribute( name, value );
		}
		node.append( ...children );
		return node;
	};
	const WIDTH = 600;

	( window.liberondaFormsModules = window.liberondaFormsModules || {} ).signature = ( form, api ) => {
		const words = api.config.texts.ui;
		for ( const field of api.config.fields ) {
			const wrap = 'signature' === field.type ? api.field( field.key ) : null;
			const root = wrap?.querySelector( '[data-lbf-sign]' );
			if ( ! root ) {
				continue;
			}
			const { lbfSign: ways, lbfName: name } = root.dataset;
			const typed = root.querySelector( '.lbf-sign-typed' );
			const input = typed.querySelector( 'input' );
			const kept = root.querySelector( 'input[type="hidden"]' );
			const note = root.querySelector( '.lbf-sign-kept' );
			const ink = getComputedStyle( root ).getPropertyValue( '--lbf-ink' ).trim() || '#111827';
			const both = 'both' === ways;
			const canvas = make( 'canvas', { 'aria-hidden': 'true' } );
			const hint = make( 'span', { class: 'lbf-sign-hint' }, words.signHere );
			const board = make( 'span', { class: 'lbf-sign-pad lbf-box', role: 'img', tabindex: '0', 'aria-label': both ? words.signPad : words.signOnly }, canvas, hint );
			const image = make( 'input', { type: 'hidden', name: name + '[image]', form: form.id } );
			const mark = make( 'input', { type: 'hidden', name: name + '[mark]', form: form.id } );
			const live = make( 'span', { class: 'lbf-sr', 'aria-live': 'polite' } );
			const act = ( text ) => make( 'button', { type: 'button', class: 'lbf-sign-act' }, text );
			const [ draw, type, undo, clear ] = [ words.signDraw, words.signType, words.signUndo, words.signClear ].map( act );
			const bar = make( 'span', { class: 'lbf-sign-bar' }, undo, clear );
			if ( both ) {
				bar.prepend( make( 'span', { class: 'lbf-sign-ways' }, draw, type ) );
			}
			// Lines as shares of the pad, so that turning the phone does not cut them.
			let lines = [];
			let way = 'type' === ways || ( both && input.value ) ? 'type' : 'draw';
			let now = null;

			const size = () => ( { w: board.clientWidth, h: board.clientHeight } );
			const paint = ( target, w, h, scale ) => {
				const c = target.getContext( '2d' );
				c.setTransform( scale, 0, 0, scale, 0, 0 );
				c.lineCap = c.lineJoin = 'round';
				c.strokeStyle = c.fillStyle = ink;
				const thick = Math.max( 1.4, w / 260 );
				for ( const line of lines ) {
					const points = line.map( ( [ x, y, p ] ) => [ x * w, y * w, thick * p ] );
					if ( 1 === points.length ) {
						c.beginPath();
						c.arc( points[ 0 ][ 0 ], points[ 0 ][ 1 ], thick, 0, 7 );
						c.fill();
					}
					for ( let i = 1; i < points.length; i++ ) {
						const [ a, b, d ] = [ points[ Math.max( 0, i - 2 ) ], points[ i - 1 ], points[ i ] ];
						c.beginPath();
						c.lineWidth = d[ 2 ] * 1.5;
						c.moveTo( ( a[ 0 ] + b[ 0 ] ) / 2, ( a[ 1 ] + b[ 1 ] ) / 2 );
						c.quadraticCurveTo( b[ 0 ], b[ 1 ], ( b[ 0 ] + d[ 0 ] ) / 2, ( b[ 1 ] + d[ 1 ] ) / 2 );
						c.stroke();
					}
				}
			};
			const redraw = () => {
				const { w, h } = size();
				if ( ! w ) {
					return;
				}
				const scale = Math.min( 3, window.devicePixelRatio || 1 );
				canvas.width = w * scale;
				canvas.height = h * scale;
				paint( canvas, w, h, scale );
				hint.hidden = lines.length > 0;
			};
			// What is sent.
			const sheet = () => {
				const { w, h } = size();
				const out = make( 'canvas' );
				if ( 'type' === way ) {
					out.width = WIDTH;
					out.height = 160;
				} else {
					out.width = WIDTH;
					out.height = Math.min( 1500, Math.round( ( WIDTH * h ) / ( w || 1 ) ) );
				}
				const c = out.getContext( '2d' );
				c.fillStyle = '#fff';
				c.fillRect( 0, 0, out.width, out.height );
				if ( 'type' === way ) {
					const text = input.value.trim();
					const font = getComputedStyle( input ).fontFamily;
					let px = 84;
					do {
						c.font = `${ px }px ${ font }`;
						px -= 4;
					} while ( px > 14 && c.measureText( text ).width > WIDTH - 40 );
					c.fillStyle = ink;
					c.textAlign = 'center';
					c.textBaseline = 'middle';
					c.fillText( text, WIDTH / 2, 84 );
				} else {
					paint( out, w, h, WIDTH / ( w || 1 ) );
				}
				return out.toDataURL( 'image/png' );
			};
			const signed = () => ( 'type' === way ? '' !== input.value.trim() : lines.length > 0 );
			const forget = () => {
				kept?.remove();
				note?.remove();
			};
			const settle = () => {
				const on = signed();
				image.value = on ? sheet() : '';
				mark.value = on ? Array.from( crypto.getRandomValues( new Uint8Array( 8 ) ), ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' ) : '';
				forget();
				buttons();
				api.changed( field.key );
			};
			const buttons = () => {
				const off = !! api.state( field.key )?.disabled;
				typed.hidden = 'type' !== way;
				board.hidden = 'draw' !== way;
				undo.hidden = 'draw' !== way;
				undo.disabled = off || ! lines.length;
				clear.disabled = off || ! signed();
				draw.setAttribute( 'aria-pressed', 'draw' === way );
				type.setAttribute( 'aria-pressed', 'type' === way );
				draw.disabled = type.disabled = off;
			};
			const reset = ( quiet ) => {
				lines = [];
				input.value = '';
				redraw();
				if ( quiet ) {
					image.value = mark.value = '';
					forget();
					buttons();
					return;
				}
				settle();
				live.textContent = words.signEmpty;
			};
			pads.set( wrap, {
				value: () => ( signed() || image.value || kept?.isConnected ? '1' : '' ),
				clear: reset,
			} );

			// The name goes as a picture: the script is here.
			input.removeAttribute( 'name' );
			input.setAttribute( 'form', form.id );
			input.addEventListener( 'input', settle );

			const point = ( event, last ) => {
				const area = canvas.getBoundingClientRect();
				const x = ( event.clientX - area.left ) / area.width;
				const y = ( event.clientY - area.top ) / area.width;
				let press = 1;
				if ( 'pen' === event.pointerType && event.pressure ) {
					press = 0.5 + event.pressure;
				} else if ( last ) {
					const speed = Math.hypot( x - last[ 0 ], y - last[ 1 ] ) * 40;
					press = last[ 2 ] * 0.7 + Math.max( 0.55, 1.3 - speed ) * 0.3;
				}
				return [ x, y, press ];
			};
			canvas.addEventListener( 'pointerdown', ( event ) => {
				if ( event.button || now || api.state( field.key )?.disabled ) {
					return;
				}
				event.preventDefault();
				canvas.setPointerCapture( event.pointerId );
				now = { id: event.pointerId, line: [ point( event ) ] };
				lines.push( now.line );
				redraw();
			} );
			canvas.addEventListener( 'pointermove', ( event ) => {
				if ( now?.id !== event.pointerId ) {
					return;
				}
				const more = event.getCoalescedEvents?.() || [];
				for ( const one of more.length ? more : [ event ] ) {
					now.line.push( point( one, now.line[ now.line.length - 1 ] ) );
				}
				redraw();
			} );
			const lift = ( event ) => {
				if ( now?.id === event.pointerId ) {
					now = null;
					settle();
					live.textContent = words.signDone;
				}
			};
			canvas.addEventListener( 'pointerup', lift );
			canvas.addEventListener( 'pointercancel', lift );
			undo.addEventListener( 'click', () => {
				lines.pop();
				redraw();
				settle();
				( undo.disabled ? board : undo ).focus();
			} );
			clear.addEventListener( 'click', () => {
				reset();
				( 'type' === way ? input : board ).focus();
			} );
			const choose = ( to ) => () => {
				if ( way === to ) {
					return;
				}
				way = to;
				buttons();
				redraw();
				settle();
				if ( 'type' === to ) {
					input.focus();
				}
			};
			draw.addEventListener( 'click', choose( 'draw' ) );
			type.addEventListener( 'click', choose( 'type' ) );

			if ( 'type' !== ways ) {
				typed.before( board );
			}
			root.append( bar, image, mark, live );
			if ( 'type' === ways ) {
				bar.hidden = true;
			}
			buttons();
			redraw();
			if ( signed() ) {
				settle();
			}
			if ( window.ResizeObserver ) {
				new ResizeObserver( redraw ).observe( board );
			}
			api.on( 'change', buttons );
		}
	};
}() );
