/**
 * Liberonda Forms payments: the bill that changes while the form is filled in. Amounts are counted in
 * the smallest unit of the currency, as includes/payments/class-quote.php does, and only for the
 * eyes: the server works the bill out again from what it saved.
 */
( function () {
	'use strict';

	const DECIMAL = /^\d{1,12}(\.\d{1,10})?$/;
	// Nobody pays more than this online.
	const MOST = 99999999;

	const own = ( object, key ) => Object.prototype.hasOwnProperty.call( object || {}, key );
	const put = ( text, ...words ) => words.reduce( ( out, word, n ) => out.replace( `%${ n + 1 }$s`, () => word ).replace( '%s', () => word ), text );

	// "19.9" as 1990, digit by digit; null when it is no amount.
	const units = ( text, places ) => {
		if ( ! DECIMAL.test( text ) ) {
			return null;
		}
		const [ whole, rest = '' ] = text.split( '.' );
		return Number( whole + rest.slice( 0, places ).padEnd( places, '0' ) ) + ( rest.length > places && rest[ places ] >= '5' ? 1 : 0 );
	};

	// A part of an amount, half a unit rounded up. Large products leave what a number holds exactly.
	const share = ( amount, points, of = 10000 ) => Number( ( 2n * BigInt( amount ) * BigInt( points ) + BigInt( of ) ) / ( 2n * BigInt( of ) ) );

	const money = ( pay, api, amount ) => {
		const digits = String( Math.abs( amount ) ).padStart( pay.places + 1, '0' );
		const text = pay.places ? digits.slice( 0, -pay.places ) + '.' + digits.slice( -pay.places ) : digits;
		return window.liberondaFormsCalc.written( ( amount < 0 ? '-' : '' ) + text, api.config.number, pay.pattern );
	};

	const seen = ( api, key ) => {
		const state = api.state( key );
		return state && state.visible && ! state.disabled ? state.value : '';
	};

	/* What was chosen in the boxes. */

	const box = ( api, pay, part, pick ) => api.controls( pay.key ).find( ( el ) => part === api.part( el, pay.key ) && ( ! pick || el.checked ) );

	const typed = ( api, pay ) => {
		const radio = box( api, pay, 'amount', true );
		if ( radio && 'other' !== radio.value ) {
			return radio.value;
		}
		const text = api.number( box( api, pay, 'own' )?.value || '' );
		return '' === text || DECIMAL.test( text ) ? text : '?';
	};

	const read = ( api, pay ) => ( {
		amount: 'choice' === pay.source ? typed( api, pay ) : '',
		code: ( box( api, pay, 'code' )?.value || '' ).toUpperCase().replace( /[^A-Z0-9_-]+/g, '' ).slice( 0, 40 ),
		repeat: box( api, pay, 'repeat', true ) ? '1' : '',
		provider: box( api, pay, 'provider', true )?.value || '',
	} );

	// What is wrong with the chosen amount, or its units.
	const chosen = ( api, pay, amount ) => {
		const { words } = pay;
		if ( '?' === amount ) {
			return { problem: words.number };
		}
		const found = units( amount, pay.places );
		if ( ! found ) {
			return { problem: words.choose };
		}
		if ( pay.choices.includes( found ) ) {
			return { found };
		}
		if ( ! pay.other ) {
			return { problem: words.listed };
		}
		if ( found < pay.min ) {
			return { problem: put( words.least, money( pay, api, pay.min ) ) };
		}
		return pay.max && found > pay.max ? { problem: put( words.most, money( pay, api, pay.max ) ) } : { found };
	};

	/* The lines of products and priced choices, as Calculations::totals() names them. */

	const lines = ( pay, items, get, before = '' ) => {
		const out = [];
		const { decimal } = window.liberondaFormsCalc;
		const add = ( label, quantity, price ) => {
			if ( quantity > 0 && price ) {
				const amount = quantity * price;
				out.push( {
					label,
					quantity: decimal( quantity, 6, true ),
					price: signed( decimal( price, pay.places ), pay.places ),
					amount: signed( decimal( amount, pay.places ), pay.places ),
				} );
			}
		};
		for ( const item of items ) {
			const value = get( item.key );
			if ( '' === value || null === value || undefined === value ) {
				continue;
			}
			const label = before + item.label;
			if ( item.rows ) {
				( Array.isArray( value ) ? value : [] ).filter( ( row ) => row && 'object' === typeof row && ! Object.keys( row ).some( ( key ) => key.startsWith( '_' ) && row[ key ] ) ).forEach( ( row, n ) => {
					out.push( ...lines( pay, item.rows, ( key ) => row[ key ] ?? '', `${ item.title.replaceAll( '{n}', () => n + 1 ) }, ` ) );
				} );
			} else if ( own( item, 'price' ) ) {
				add( label, Number( value ) || 0, item.price );
			} else {
				const times = item.times ? get( item.times ) : '';
				for ( const one of [ value ].flat().map( String ) ) {
					if ( own( item.amounts, one ) ) {
						add( own( item.names, one ) ? `${ label }: ${ item.names[ one ] }` : label, '' === times || undefined === times ? 1 : Number( times ) || 0, item.amounts[ one ] );
					}
				}
			}
		}
		return out;
	};

	// A choice may take something off.
	const signed = ( text, places ) => ( '-' === text[ 0 ] ? -units( text.slice( 1 ), places ) : units( text, places ) ) || 0;

	const quote = ( api, pay, code ) => {
		const answer = read( api, pay );
		const out = { lines: [], subtotal: 0, discount: 0, code: '', tax: 0, total: 0, problem: '' };
		const line = ( amount ) => ( amount > 0 ? [ { label: pay.label, quantity: '1', price: amount, amount } ] : [] );
		if ( 'total' === pay.source ) {
			const found = lines( pay, pay.items, ( key ) => seen( api, key ) );
			const sum = found.reduce( ( all, one ) => all + one.amount, 0 );
			const told = pay.total ? String( seen( api, pay.total ) ) : '';
			out.subtotal = Math.max( 0, /^-?\d+(\.\d+)?$/.test( told ) ? signed( window.liberondaFormsCalc.decimal( Number( told ), pay.places ), pay.places ) : sum );
			out.lines = sum === out.subtotal ? found : line( out.subtotal );
		} else if ( 'choice' === pay.source ) {
			const { found = 0, problem = '' } = chosen( api, pay, answer.amount );
			Object.assign( out, { subtotal: found, problem, lines: line( found ) } );
		} else {
			Object.assign( out, { subtotal: pay.amount, lines: line( pay.amount ) } );
		}
		if ( code && code.code === answer.code && out.subtotal >= code.least ) {
			out.code = code.code;
			out.discount = Math.min( out.subtotal, code.points ? share( out.subtotal, code.points ) : code.units );
		}
		const rest = out.subtotal - out.discount;
		if ( pay.tax ) {
			out.tax = pay.included ? rest - share( rest, 10000, 10000 + pay.tax ) : share( rest, pay.tax );
		}
		out.total = rest + ( pay.included ? 0 : out.tax );
		out.repeats = 'always' === pay.repeat || ( 'choice' === pay.repeat && !! answer.repeat );
		return out;
	};

	const due = ( api, pay ) => {
		if ( ! pay.when ) {
			return true;
		}
		const values = Object.fromEntries( api.config.fields.map( ( { key } ) => [ key, seen( api, key ) ] ) );
		const numeric = new Map( pay.numeric.map( ( key ) => [ key, true ] ) );
		// A group is compared by the number of its rows.
		api.config.fields.forEach( ( { key, type } ) => 'repeater' === type && numeric.set( key, 'rows' ) );
		return window.liberondaFormsLogic.test( pay.when, values, numeric );
	};

	// The codes that were checked, for each form of the page.
	const codes = new WeakMap();

	( window.liberondaFormsTypes = window.liberondaFormsTypes || {} ).payment = {
		read: ( field, api ) => ( api.config.pay ? read( api, api.config.pay ) : '' ),
		check: ( field, api ) => {
			const { pay } = api.config;
			if ( ! pay || ! due( api, pay ) || 'choice' !== pay.source ) {
				return null;
			}
			const { problem } = chosen( api, pay, read( api, pay ).amount );
			return problem ? { message: problem, part: 'amount' } : null;
		},
		shown: ( field, api ) => {
			const { pay } = api.config;
			if ( ! pay || ! due( api, pay ) ) {
				return '';
			}
			const bill = quote( api, pay, codes.get( api.config ) );
			return bill.total ? money( pay, api, bill.total ) : '';
		},
		write: ( field, value ) => value,
	};

	( window.liberondaFormsModules = window.liberondaFormsModules || {} ).payment = ( form, api ) => {
		const { pay } = api.config;
		const wrap = pay && api.field( pay.key );
		const place = wrap?.querySelector( '[data-lbf-bill]' );
		if ( ! place || ! window.liberondaFormsCalc || ! window.liberondaFormsLogic ) {
			return;
		}
		const { words } = pay;
		const aloud = wrap.querySelector( '[data-lbf-bill-said]' );
		let timer = 0;
		let last = '';

		const row = ( kind, label, amount ) => {
			const tr = document.createElement( 'tr' );
			tr.className = 'lbf-pay-' + kind;
			const th = document.createElement( 'th' );
			th.scope = 'row';
			th.textContent = label;
			const td = document.createElement( 'td' );
			td.textContent = amount;
			tr.append( th, td );
			return tr;
		};

		const draw = ( quiet ) => {
			const needed = due( api, pay );
			const bill = quote( api, pay, codes.get( api.config ) );
			const show = ( amount ) => money( pay, api, amount );
			for ( const part of wrap.querySelectorAll( '.lbf-pay > [data-lbf-part]' ) ) {
				part.hidden = ! needed || ( 'provider' === part.dataset.lbfPart && ! bill.total && ! bill.problem );
			}
			if ( ! needed || ( ! bill.total && ! bill.problem ) ) {
				const none = document.createElement( 'p' );
				none.className = 'lbf-pay-later';
				none.textContent = words.nothing;
				place.replaceChildren( none );
			} else {
				const rows = bill.lines.map( ( one ) => row( 'line', '1' === one.quantity ? one.label : put( words.many, one.label, window.liberondaFormsCalc.written( one.quantity, api.config.number ), show( one.price ) ), show( one.amount ) ) );
				if ( bill.discount ) {
					rows.push( row( 'discount', put( words.discount, bill.code ), show( -bill.discount ) ) );
				}
				if ( bill.tax && ! pay.included ) {
					rows.push( row( 'tax', pay.taxName, show( bill.tax ) ) );
				}
				rows.push( row( 'total', bill.repeats ? pay.rhythm : words.total, bill.problem ? '\u2013' : show( bill.total ) ) );
				if ( bill.tax && pay.included ) {
					rows.push( row( 'included', put( words.includes, pay.taxName ), show( bill.tax ) ) );
				}
				const table = document.createElement( 'table' );
				table.append( ...rows );
				place.replaceChildren( table );
			}
			const said = needed && bill.total <= MOST ? `${ words.total }: ${ show( bill.total ) }` : '';
			if ( said !== last ) {
				last = said;
				clearTimeout( timer );
				// Read aloud after a pause, not at every key.
				if ( ! quiet && aloud ) {
					timer = setTimeout( () => ( aloud.textContent = said ), 900 );
				}
			}
			tellCode();
		};

		/* A discount code is asked about one at a time: the page never holds the list. */

		const input = box( api, pay, 'code' );
		const apply = wrap.querySelector( '[data-lbf-code]' );
		const note = wrap.querySelector( '[data-lbf-code-said]' );
		let asked = '';
		let answer = '';

		const tell = ( text ) => {
			if ( note && note.textContent !== text ) {
				note.textContent = text;
			}
		};
		const tellCode = () => {
			const code = codes.get( api.config );
			const now = read( api, pay ).code;
			if ( ! now ) {
				tell( '' );
			} else if ( code && code.code === now ) {
				tell( code.least && quote( api, pay, null ).subtotal < code.least ? code.message : put( words.applied, code.code ) );
			} else {
				tell( asked === now ? answer : '' );
			}
		};
		const ask = async () => {
			const now = read( api, pay ).code;
			if ( ! now || now === asked ) {
				return;
			}
			asked = now;
			answer = api.config.preview ? words.preview : words.checking;
			tellCode();
			if ( api.config.preview ) {
				return;
			}
			const body = new FormData();
			body.append( 'form', api.config.id );
			body.append( 'code', now );
			body.append( 'lang', api.config.lang );
			let got = null;
			try {
				got = await ( await fetch( api.config.rest + 'pay/code', { method: 'POST', body, credentials: 'omit' } ) ).json();
			} catch ( error ) {
				got = null;
			}
			if ( asked !== now ) {
				return;
			}
			if ( got?.ok ) {
				codes.set( api.config, got );
			} else {
				answer = got?.message || words.offline;
			}
			if ( ! got ) {
				// The next try asks again.
				asked = '';
				tell( answer );
				return;
			}
			draw();
		};
		if ( input && apply ) {
			apply.hidden = false;
			apply.addEventListener( 'click', () => {
				if ( read( api, pay ).code ) {
					ask();
				} else {
					input.focus();
				}
			} );
			input.addEventListener( 'change', ask );
			input.addEventListener( 'keydown', ( event ) => {
				if ( 'Enter' === event.key ) {
					event.preventDefault();
					ask();
				}
			} );
		}

		// Writing an amount chooses "another amount", and choosing a ready one empties the box.
		const free = box( api, pay, 'own' );
		const radios = api.controls( pay.key ).filter( ( el ) => 'radio' === el.type && 'amount' === api.part( el, pay.key ) );
		const other = radios.find( ( el ) => 'other' === el.value );
		if ( free && other ) {
			free.addEventListener( 'input', () => {
				if ( free.value && ! other.checked ) {
					other.checked = true;
					api.changed( pay.key );
				}
			} );
			radios.forEach( ( el ) =>
				el.addEventListener( 'change', () => {
					if ( el === other ) {
						free.focus();
					} else {
						free.value = '';
					}
				} )
			);
		}

		draw( true );
		if ( read( api, pay ).code ) {
			ask();
		}
		api.on( 'change', () => draw() );
	};
}() );
