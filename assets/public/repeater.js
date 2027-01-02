/**
 * Liberonda Forms repeating groups: rows are added, removed with a way back, duplicated, and moved with
 * buttons or by dragging. The form itself reads and checks what is in them; here the page is kept.
 * Without this script the rows printed by the server can be filled in.
 */
( function () {
	'use strict';

	const MARK = '__liberonda_forms_row__';
	// Modules that help with one field: they start again in each new row. One of another plugin does
	// when it has the property "rows" and uses api.all(), api.holds() and api.config.fields.
	const HELPERS = /^(address|phone|counter|rating|slider|ranking|color|combobox|calendar|choices|typing|suggest|grow|richtext|prefill|calc)$/;
	const DRAWN = {
		up: 'M8 13V3M3.5 7.5 8 3l4.5 4.5',
		down: 'M8 3v10M3.5 8.5 8 13l4.5-4.5',
		copy: 'M6 6h7.5v7.5H6zM10 6V2.5H2.5V10H6',
		remove: 'M3.5 3.5l9 9M12.5 3.5l-9 9',
	};

	const sheets = new WeakMap();

	const make = ( tag, props, ...children ) => {
		const node = document.createElement( tag );
		for ( const [ name, value ] of Object.entries( props || {} ) ) {
			node.setAttribute( name, value );
		}
		node.append( ...children );
		return node;
	};
	const drawn = ( path ) => {
		const svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		const line = document.createElementNS( 'http://www.w3.org/2000/svg', 'path' );
		for ( const [ name, value ] of Object.entries( { viewBox: '0 0 16 16', width: '16', height: '16', 'aria-hidden': 'true' } ) ) {
			svg.setAttribute( name, value );
		}
		for ( const [ name, value ] of Object.entries( { d: path, fill: 'none', stroke: 'currentColor', 'stroke-width': '1.5', 'stroke-linecap': 'round', 'stroke-linejoin': 'round' } ) ) {
			line.setAttribute( name, value );
		}
		svg.append( line );
		return svg;
	};

	// Starts the helpers of the controls in one row, with an API that sees only that row.
	const begin = ( form, api, { node, fields } ) => {
		const names = new Map( fields.map( ( field ) => [ field.sub, field.key ] ) );
		const { calc } = api.config;
		const config = { ...api.config, fields };
		if ( calc ) {
			config.calc = { ...calc, list: calc.list.filter( ( item ) => item.row && names.has( item.key ) ).map( ( item ) => ( { ...item, key: names.get( item.key ) } ) ) };
		}
		const narrow = Object.assign( Object.create( api ), {
			row: node,
			config,
			all: ( selector ) => [ ...node.querySelectorAll( selector ) ],
			holds: ( el ) => node.contains( el ),
			// A row that was removed hears nothing until it is back.
			on: ( name, fn ) => api.on( name, ( event ) => node.isConnected && fn( event ) ),
		} );
		for ( const [ name, module ] of Object.entries( window.liberondaFormsModules || {} ) ) {
			if ( ! HELPERS.test( name ) && ! module.rows ) {
				continue;
			}
			try {
				module( form, narrow );
			} catch ( error ) {
				window.console?.error( error );
			}
		}
	};

	// What was written in one row, put in another that has the same controls.
	const copyControls = ( from, to ) => {
		const suffix = ( el, node ) => el.name.slice( el.name.indexOf( `][${ node.dataset.lbfRow }]` ) + node.dataset.lbfRow.length + 3 );
		const choice = ( el ) => /^(checkbox|radio)$/.test( el.type );
		const name = ( el, node ) => suffix( el, node ) + ( choice( el ) ? '=' + el.value : '' );
		const controls = ( node ) => [ ...node.querySelectorAll( '.lbf-row-fields :is(input, select, textarea)[name]' ) ];
		const had = new Map( controls( from ).map( ( el ) => [ name( el, from ), el ] ) );
		for ( const el of controls( to ) ) {
			const source = had.get( name( el, to ) );
			if ( ! source ) {
				continue;
			}
			if ( choice( el ) ) {
				el.checked = source.checked;
			} else if ( 'SELECT' === el.tagName && 'SELECT' === source.tagName ) {
				[ ...el.options ].forEach( ( option ) => ( option.selected = [ ...source.selectedOptions ].some( ( one ) => one.value === option.value ) ) );
			} else {
				el.value = source.value;
			}
		}
	};

	const open = ( field, api ) => {
		const wrap = api.field( field.key );
		const box = wrap?.querySelector( '[data-lbf-rows]' );
		const template = wrap?.querySelector( 'template[data-lbf-row-template]' );
		if ( ! box || ! template ) {
			return null;
		}
		if ( sheets.has( wrap ) ) {
			return sheets.get( wrap );
		}
		const { key } = field;
		const form = document.getElementById( wrap.dataset.lbfForm );
		const words = api.config.texts.ui;
		// The number of rows may be the answer of another field: then nobody adds or removes.
		const free = ! field.from;
		const add = wrap.querySelector( '[data-lbf-row-add]' );
		const said = make( 'span', { class: 'lbf-sr', role: 'status' } );
		const back = make( 'p', { class: 'lbf-row-back', hidden: '' } );
		const tools = new WeakMap();
		// Rows taken away because the number went down: they come back with what was in them.
		let parked = [];
		let next = 0;

		const rows = () => api.rowsOf( key );
		const nodes = () => [ ...box.querySelectorAll( ':scope > [data-lbf-row]' ) ];
		const titleOf = ( node ) => rows().find( ( row ) => row.node === node )?.title || '';
		const off = () => !! api.state( key )?.disabled;
		const tell = ( text ) => ( said.textContent = text );
		const report = ( action ) => form.dispatchEvent( new CustomEvent( 'liberonda_forms:rows', { bubbles: true, detail: { key, count: nodes().length, action } } ) );
		const enter = ( node ) => [ ...node.querySelectorAll( '.lbf-row-fields :is(input:not([type="hidden"]), select, textarea, button, [contenteditable="true"])' ) ].find( ( el ) => ! el.disabled && el.tabIndex >= 0 && el.getClientRects().length )?.focus();

		const refresh = () => {
			const list = rows();
			const [ least, most ] = api.rowLimits( key );
			const still = off();
			list.forEach( ( { node, title }, n ) => {
				node.querySelector( '.lbf-row-title' ).textContent = title;
				const own = tools.get( node );
				if ( ! own ) {
					return;
				}
				for ( const [ button, text ] of [ [ own.up, words.rowUp ], [ own.down, words.rowDown ], [ own.copy, words.rowCopy ], [ own.remove, words.rowRemove ] ] ) {
					const label = text.replace( '%s', () => title );
					button.setAttribute( 'aria-label', label );
					button.title = label;
				}
				own.up.disabled = still || 0 === n;
				own.down.disabled = still || n === list.length - 1;
				own.up.hidden = own.down.hidden = own.grip.hidden = list.length < 2;
				own.copy.disabled = still || list.length >= most;
				own.remove.disabled = still;
				own.remove.hidden = list.length <= least;
			} );
			if ( add ) {
				add.disabled = still || list.length >= most;
			}
			const undo = back.querySelector( 'button' );
			if ( undo ) {
				undo.disabled = still || list.length >= most;
			}
			wrap.classList.toggle( 'lbf-rows-none', ! free && ! list.length );
		};
		const changed = ( action ) => {
			refresh();
			api.changed( key );
			report( action );
		};
		const forget = () => {
			back.hidden = true;
			back.replaceChildren();
		};

		const move = ( node, by ) => {
			const list = nodes();
			const other = list[ list.indexOf( node ) + by ];
			if ( ! other || off() ) {
				return;
			}
			const title = titleOf( node );
			other[ by > 0 ? 'after' : 'before' ]( node );
			changed( 'move' );
			tell( words.rowMoved.replace( '%1$s', () => title ).replace( '%2$s', nodes().indexOf( node ) + 1 ).replace( '%3$s', list.length ) );
		};

		const drag = ( node, grip ) => ( event ) => {
			if ( event.button || off() ) {
				return;
			}
			event.preventDefault();
			grip.setPointerCapture( event.pointerId );
			node.classList.add( 'lbf-row-held' );
			const title = titleOf( node );
			let start = event.clientY;
			let moved = false;
			const follow = ( at ) => {
				node.style.translate = `0 ${ at.clientY - start }px`;
				const list = nodes();
				const here = list.indexOf( node );
				const mine = node.getBoundingClientRect();
				const over = list.find( ( other, n ) => {
					const area = other.getBoundingClientRect();
					const line = area.top + area.height / 2;
					return ( n < here && mine.top < line ) || ( n > here && mine.bottom > line );
				} );
				if ( over ) {
					const top = node.offsetTop;
					over[ list.indexOf( over ) > here ? 'after' : 'before' ]( node );
					start += node.offsetTop - top;
					node.style.translate = `0 ${ at.clientY - start }px`;
					moved = true;
					// Moving it in the page lets the pointer go.
					grip.setPointerCapture( at.pointerId );
				}
			};
			const end = () => {
				grip.removeEventListener( 'pointermove', follow );
				grip.removeEventListener( 'pointerup', end );
				grip.removeEventListener( 'pointercancel', end );
				node.classList.remove( 'lbf-row-held' );
				node.style.translate = '';
				if ( moved ) {
					changed( 'move' );
					tell( words.rowMoved.replace( '%1$s', () => title ).replace( '%2$s', nodes().indexOf( node ) + 1 ).replace( '%3$s', nodes().length ) );
				}
			};
			grip.addEventListener( 'pointermove', follow );
			grip.addEventListener( 'pointerup', end );
			grip.addEventListener( 'pointercancel', end );
		};

		const remove = ( node ) => {
			const list = nodes();
			const at = list.indexOf( node );
			const title = titleOf( node );
			node.remove();
			forget();
			const undo = make( 'button', { type: 'button', class: 'lbf-row-undo' }, words.rowUndo );
			undo.addEventListener( 'click', () => {
				const now = nodes();
				if ( now[ at ] ) {
					now[ at ].before( node );
				} else {
					box.append( node );
				}
				forget();
				changed( 'add' );
				tell( words.rowBack.replace( '%s', () => titleOf( node ) ) );
				enter( node );
			} );
			back.append( words.rowRemoved.replace( '%s', () => title ) + ' ', undo );
			back.hidden = false;
			changed( 'remove' );
			tell( `${ words.rowRemoved.replace( '%s', () => title ) }. ${ words.rowsNow.replace( '%s', list.length - 1 ) }` );
			// The keyboard stays where the row was.
			const near = tools.get( nodes()[ Math.min( at, list.length - 2 ) ] );
			( near && ! near.remove.hidden ? near.remove : add || undo ).focus();
		};

		// Puts the buttons in the head of a row and starts its controls.
		const settle = ( node ) => {
			if ( free ) {
				const tool = ( name, act ) => {
					const button = make( 'button', { type: 'button', class: `lbf-row-tool lbf-row-${ name }` }, drawn( DRAWN[ name ] ) );
					button.addEventListener( 'click', act );
					return button;
				};
				const shift = ( by ) => () => {
					move( node, by );
					const { up, down } = tools.get( node );
					const [ one, two ] = by < 0 ? [ up, down ] : [ down, up ];
					( one.disabled ? two : one ).focus();
				};
				const own = {
					grip: make( 'span', { class: 'lbf-row-grip', 'aria-hidden': 'true' }, ...Array.from( { length: 6 }, () => make( 'i' ) ) ),
					up: tool( 'up', shift( -1 ) ),
					down: tool( 'down', shift( 1 ) ),
					copy: tool( 'copy', () => insert( node ) ),
					remove: tool( 'remove', () => remove( node ) ),
				};
				own.grip.addEventListener( 'pointerdown', drag( node, own.grip ) );
				tools.set( node, own );
				const head = node.querySelector( '.lbf-row-head' );
				head.prepend( own.grip );
				head.append( make( 'span', { class: 'lbf-row-tools' }, own.up, own.down, own.copy, own.remove ) );
			}
			const row = rows().find( ( one ) => one.node === node );
			if ( row ) {
				begin( form, api, row );
			}
			return row;
		};

		// A new row after another one, or at the end. from: a row to take the answers of.
		const create = ( after, from ) => {
			const node = document.importNode( template.content, true ).firstElementChild;
			const id = String( next++ );
			for ( const el of [ node, ...node.querySelectorAll( '*' ) ] ) {
				for ( const { name, value } of [ ...el.attributes ] ) {
					if ( value.includes( MARK ) ) {
						el.setAttribute( name, value.replaceAll( MARK, id ) );
					}
				}
			}
			if ( after ) {
				after.after( node );
			} else {
				box.append( node );
			}
			if ( from ) {
				copyControls( from, node );
			}
			const row = settle( node );
			const source = from && rows().find( ( one ) => one.node === from );
			( source ? source.fields : [] ).forEach( ( one, n ) => {
				// What is not kept in plain controls, such as an order.
				const type = window.liberondaFormsTypes?.[ one.type ];
				if ( type?.read && type.write ) {
					type.write( row.fields[ n ], api, type.read( one, api ) );
				}
			} );
			return node;
		};
		const insert = ( from ) => {
			if ( off() || nodes().length >= api.rowLimits( key )[ 1 ] ) {
				return;
			}
			forget();
			const node = create( from, from );
			changed( 'add' );
			tell( words.rowAdded.replace( '%s', () => titleOf( node ) ) );
			enter( node );
		};

		// As many rows as asked for, without a word: for what fills in the form by itself.
		const fit = ( wanted ) => {
			const count = Math.max( 0, Math.min( field.most, Math.floor( Number( wanted ) ) || 0 ) );
			const list = nodes();
			if ( list.length === count ) {
				return;
			}
			forget();
			for ( let n = list.length; n > count; n-- ) {
				parked.push( list[ n - 1 ] );
				list[ n - 1 ].remove();
			}
			for ( let n = list.length; n < count; n++ ) {
				if ( parked.length ) {
					box.append( parked.pop() );
				} else {
					create();
				}
			}
			refresh();
			api.update();
			report( 'fit' );
		};

		const reset = () => {
			nodes().forEach( ( node ) => node.remove() );
			parked = [];
			forget();
			for ( let n = 0; n < field.begin; n++ ) {
				create();
			}
			refresh();
		};

		const sheet = { fit };
		sheets.set( wrap, sheet );
		next = Math.max( -1, ...nodes().map( ( node ) => Number( node.dataset.lbfRow ) ) ) + 1;
		nodes().forEach( settle );
		box.after( back, said );
		if ( add ) {
			add.hidden = false;
			add.addEventListener( 'click', () => insert() );
		}
		// The browser empties the controls; the rows go back to those of a new page.
		form.addEventListener( 'reset', reset );
		const follow = () => {
			if ( ! free ) {
				const [ wanted ] = api.rowLimits( key );
				if ( wanted !== nodes().length ) {
					fit( wanted );
					return;
				}
			}
			refresh();
		};
		api.on( 'change', follow );
		follow();
		return sheet;
	};

	( window.liberondaFormsTypes = window.liberondaFormsTypes || {} ).repeater = {
		// api.rows( key, count )
		rows: ( field, api, count ) => open( field, api )?.fit( count ),
		write: ( field, api, value ) => {
			const list = Array.isArray( value ) ? value : [];
			open( field, api )?.fit( list.length );
			api.rowsOf( field.key ).forEach( ( row, n ) => row.fields.forEach( ( one ) => 'calculation' !== one.type && api.write( one, list[ n ]?.[ one.sub ] ?? '' ) ) );
		},
		shown: ( field, api ) =>
			api
				.rowsOf( field.key )
				.filter( ( row ) => ! row.blank )
				.map( ( row ) => {
					const answers = row.fields
						.filter( ( one ) => api.config.texts.fields[ one.sub ] && ! one.silent && 'hidden' !== one.type && api.state( one.key )?.visible )
						.map( ( one ) => [ api.config.texts.fields[ one.sub ].label, api.shown( one.key ) ] )
						.filter( ( [ , text ] ) => text );
					return `${ row.title }: ${ answers.map( ( [ label, text ] ) => ( field.fields.length > 1 ? `${ label }: ${ text }` : text ) ).join( '; ' ) }`;
				} )
				.join( '\n' ),
	};

	( window.liberondaFormsModules = window.liberondaFormsModules || {} ).repeater = ( form, api ) => {
		for ( const field of api.config.fields ) {
			if ( 'repeater' === field.type ) {
				open( field, api );
			}
		}
	};
}() );
