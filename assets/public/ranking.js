/**
 * Liberonda Forms order: items are dragged, or moved with buttons and arrow keys. Without this script
 * each has a list to choose its place from.
 */
( function () {
	'use strict';

	const box = ( { key }, api ) => api.field( key )?.querySelector( '[data-lbf-ranks]' );
	const items = ( list ) => [ ...list.querySelectorAll( '.lbf-rank' ) ];
	const offered = ( list, options ) => items( list ).filter( ( item ) => ! options || options.includes( item.dataset.lbfValue ) );

	const types = ( window.liberondaFormsTypes = window.liberondaFormsTypes || {} );
	types.ranking = {
		read: ( field, api ) => {
			const list = box( field, api );
			return list && 'lbfOrdered' in list.dataset ? items( list ).filter( ( item ) => ! item.hidden ).map( ( item ) => item.dataset.lbfValue ) : [];
		},
		write: ( field, api, value ) => {
			const list = box( field, api );
			const wanted = [].concat( value || [] ).map( String );
			if ( ! list ) {
				return;
			}
			const place = ( item ) => ( wanted.includes( item.dataset.lbfValue ) ? wanted.indexOf( item.dataset.lbfValue ) : wanted.length );
			list.append( ...items( list ).sort( ( a, b ) => place( a ) - place( b ) ) );
			list.toggleAttribute( 'data-lbf-ordered', wanted.length > 0 );
		},
		check: ( field, api, state ) => ( state.required && ! types.ranking.read( field, api ).length ? [ 'required' ] : null ),
		shown: ( field, api ) => {
			const list = box( field, api );
			return types.ranking
				.read( field, api )
				.map( ( value, i ) => `${ i + 1 }. ${ items( list ).find( ( item ) => item.dataset.lbfValue === value ).querySelector( '.lbf-rank-label' ).textContent }` )
				.join( ', ' );
		},
	};

	const make = ( tag, props, ...children ) => {
		const node = document.createElement( tag );
		for ( const [ name, value ] of Object.entries( props || {} ) ) {
			node.setAttribute( name, value );
		}
		node.append( ...children );
		return node;
	};

	( window.liberondaFormsModules = window.liberondaFormsModules || {} ).ranking = ( form, api ) => {
		const words = api.config.texts.ui;
		for ( const field of api.config.fields ) {
			const list = 'ranking' === field.type ? box( field, api ) : null;
			if ( ! list ) {
				continue;
			}
			const name = list.dataset.lbfRanks;
			const id = list.querySelector( 'select' )?.id;
			const live = make( 'span', { class: 'lbf-sr', 'aria-live': 'assertive' } );
			const keep = make( 'button', { type: 'button', class: 'lbf-rank-keep' }, words.rankKeep );
			const how = make( 'span', { class: 'lbf-rank-how' }, make( 'span', {}, words.rankHow ), keep );

			// Hidden inputs carry the order, whatever moves the items.
			const sync = () => {
				const on = 'lbfOrdered' in list.dataset;
				const off = api.state( field.key )?.disabled;
				const options = api.state( field.key )?.options;
				keep.hidden = on;
				const shown = offered( list, options );
				for ( const item of items( list ) ) {
					item.hidden = ! shown.includes( item );
					const input = item.querySelector( 'input' );
					input.disabled = ! on || item.hidden || !! off;
					const [ up, down ] = item.querySelectorAll( '.lbf-rank-move' );
					up.disabled = !! off || item === shown[ 0 ];
					down.disabled = !! off || item === shown[ shown.length - 1 ];
				}
			};
			const done = () => {
				list.dataset.lbfOrdered = '';
				sync();
				api.changed( field.key );
			};
			const label = ( item ) => item.querySelector( '.lbf-rank-label' ).textContent;
			const tell = ( item ) => {
				const shown = offered( list, api.state( field.key )?.options );
				live.textContent = words.rankAt.replace( '%1$s', () => label( item ) ).replace( '%2$s', shown.indexOf( item ) + 1 ).replace( '%3$s', shown.length );
			};
			const move = ( item, by ) => {
				const shown = offered( list, api.state( field.key )?.options );
				const other = shown[ shown.indexOf( item ) + by ];
				if ( ! other || api.state( field.key )?.disabled ) {
					return false;
				}
				other[ by > 0 ? 'after' : 'before' ]( item );
				done();
				tell( item );
				return true;
			};

			for ( const item of items( list ) ) {
				const text = label( item );
				item.querySelector( 'select' ).remove();
				item.querySelector( 'label' ).replaceWith( make( 'span', { class: 'lbf-rank-label' }, text ) );
				const grip = make( 'span', { class: 'lbf-rank-grip', 'aria-hidden': 'true' }, ...Array.from( { length: 6 }, () => make( 'i' ) ) );
				const buttons = [ [ -1, '\u2191', words.rankUp ], [ 1, '\u2193', words.rankDown ] ].map( ( [ by, sign, says ] ) => {
					const button = make( 'button', { type: 'button', class: 'lbf-rank-move', 'aria-label': says.replace( '%s', () => text ) }, sign );
					button.addEventListener( 'click', () => {
						move( item, by );
						// At the end the button is switched off: the other one keeps the keyboard here.
						( button.disabled ? buttons.find( ( one ) => ! one.disabled ) : button )?.focus();
					} );
					return button;
				} );
				item.append( ...buttons, make( 'input', { type: 'hidden', name: name + '[]', value: item.dataset.lbfValue, form: form.id } ) );
				item.prepend( grip );
				item.addEventListener( 'keydown', ( event ) => {
					const by = { ArrowUp: -1, ArrowDown: 1 }[ event.key ];
					if ( by ) {
						event.preventDefault();
						const button = document.activeElement;
						move( item, by );
						( button.disabled ? buttons.find( ( one ) => ! one.disabled ) : button )?.focus();
					}
				} );

				item.addEventListener( 'pointerdown', ( event ) => {
					// A finger on the text scrolls the page: it drags by the handle.
					if ( event.button || event.target.closest( 'button' ) || api.state( field.key )?.disabled || ( 'mouse' !== event.pointerType && ! event.target.closest( '.lbf-rank-grip' ) ) ) {
						return;
					}
					event.preventDefault();
					item.setPointerCapture( event.pointerId );
					item.classList.add( 'lbf-rank-held' );
					let start = event.clientY;
					let moved = false;
					const drag = ( at ) => {
						item.style.translate = `0 ${ at.clientY - start }px`;
						const middle = item.getBoundingClientRect().top + item.offsetHeight / 2;
						const shown = offered( list, api.state( field.key )?.options );
						const here = shown.indexOf( item );
						const over = shown.find( ( other, i ) => {
							const area = other.getBoundingClientRect();
							const line = area.top + area.height / 2;
							return ( i < here && middle < line ) || ( i > here && middle > line );
						} );
						if ( over ) {
							const top = item.offsetTop;
							const down = shown.indexOf( over ) > here;
							over[ down ? 'after' : 'before' ]( item );
							start += item.offsetTop - top;
							item.style.translate = `0 ${ at.clientY - start }px`;
							moved = true;
							// Moving it in the page lets the pointer go.
							item.setPointerCapture( at.pointerId );
						}
					};
					const end = () => {
						item.removeEventListener( 'pointermove', drag );
						item.removeEventListener( 'pointerup', end );
						item.removeEventListener( 'pointercancel', end );
						item.classList.remove( 'lbf-rank-held' );
						item.style.translate = '';
						if ( moved ) {
							done();
							tell( item );
						}
					};
					item.addEventListener( 'pointermove', drag );
					item.addEventListener( 'pointerup', end );
					item.addEventListener( 'pointercancel', end );
				} );
			}
			keep.addEventListener( 'click', () => {
				done();
				list.querySelector( '.lbf-rank-move:not(:disabled)' )?.focus();
			} );
			list.before( how );
			list.after( live );
			list.id = id || '';
			list.tabIndex = -1;
			list.setAttribute( 'aria-label', api.config.texts.fields[ field.key ].label );
			list.classList.add( 'lbf-ranks-live' );
			sync();
			api.on( 'change', sync );
		}
	};
}() );
