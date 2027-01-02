/**
 * Liberonda Forms help while typing: passwords, numbers with buttons and separators,
 * and capital letters.
 */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).typing = function ( form, api ) {
	const { config } = api;
	const words = config.texts.ui;
	const make = ( tag, props, ...children ) => {
		const node = document.createElement( tag );
		for ( const [ name, value ] of Object.entries( props || {} ) ) {
			node.setAttribute( name, value );
		}
		node.append( ...children );
		return node;
	};
	const send = ( input ) => {
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	};
	// The outermost thing around a box that is still inside its field or part.
	const around = ( input ) => {
		let node = input;
		while ( node.parentElement && ! node.parentElement.matches( '.lbf-field, .lbf-part, fieldset' ) ) {
			node = node.parentElement;
		}
		return node;
	};
	const main = ( key ) => form.elements.namedItem( `liberonda_forms[${ key }]` ) || form.elements.namedItem( `liberonda_forms[${ key }][value]` );

	/* Password. */

	const EYE = 'M1 8s2.5-5 7-5 7 5 7 5-2.5 5-7 5-7-5-7-5zM8 5.8a2.2 2.2 0 1 0 0 4.4 2.2 2.2 0 0 0 0-4.4z';
	const drawn = ( path ) => {
		const svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		svg.setAttribute( 'viewBox', '0 0 16 16' );
		svg.setAttribute( 'width', '18' );
		svg.setAttribute( 'height', '18' );
		svg.setAttribute( 'aria-hidden', 'true' );
		const line = document.createElementNS( 'http://www.w3.org/2000/svg', 'path' );
		line.setAttribute( 'd', path );
		line.setAttribute( 'fill', 'none' );
		line.setAttribute( 'stroke', 'currentColor' );
		line.setAttribute( 'stroke-width', '1.3' );
		svg.append( line );
		return svg;
	};

	// An estimate: how many signs, of how many kinds, less what everybody writes.
	const strength = ( text ) => {
		if ( ! text ) {
			return -1;
		}
		const kinds = [ [ /\p{Ll}/u, 26 ], [ /\p{Lu}/u, 26 ], [ /\p{N}/u, 10 ], [ /[^\p{L}\p{N}]/u, 30 ] ];
		const pool = kinds.reduce( ( sum, [ kind, size ] ) => sum + ( kind.test( text ) ? size : 0 ), 0 );
		const low = text.toLowerCase();
		let length = [ ...text ].length;
		for ( const word of [ 'password', 'passwort', 'contrase', 'qwerty', 'qwertz', 'azerty', 'asdf', 'admin', 'welcome', 'letmein', 'iloveyou', 'abc', '123' ] ) {
			if ( low.includes( word ) ) {
				length -= word.length - 1;
			}
		}
		for ( let n = 1; n < low.length; n++ ) {
			// Repeated signs and steps such as 1234 or abcd add next to nothing.
			const step = low.charCodeAt( n ) - low.charCodeAt( n - 1 );
			length -= 0 === step ? 0.8 : 1 === Math.abs( step ) ? 0.5 : 0;
		}
		length -= /(19|20)\d\d/.test( text ) ? 2.5 : 0;
		const bits = Math.max( 0, length ) * Math.log2( pool );
		return bits < 25 ? 0 : bits < 40 ? 1 : bits < 55 ? 2 : bits < 75 ? 3 : 4;
	};

	const password = ( field, input ) => {
		const wrap = make( 'span', { class: 'lbf-pass' } );
		input.before( wrap );
		wrap.append( input );
		if ( field.show ) {
			const again = form.elements.namedItem( `liberonda_forms[${ field.key }][confirm]` );
			const button = make( 'button', { type: 'button', class: 'lbf-pass-show', 'aria-label': words.passShow, 'aria-controls': input.id }, drawn( EYE ) );
			const show = ( on ) => {
				for ( const one of [ input, again ] ) {
					if ( one ) {
						one.type = on ? 'text' : 'password';
					}
				}
				button.setAttribute( 'aria-label', on ? words.passHide : words.passShow );
				button.classList.toggle( 'lbf-on', on );
			};
			button.addEventListener( 'click', () => show( 'password' === input.type ) );
			// Back to dots, or the browser would remember it among ordinary texts.
			form.addEventListener( 'submit', () => show( false ), true );
			wrap.append( button );
		}
		if ( field.strength ) {
			const bar = make( 'span', { class: 'lbf-strength-bar', 'aria-hidden': 'true' }, ...[ 1, 2, 3, 4 ].map( () => make( 'span' ) ) );
			const seen = make( 'span', { class: 'lbf-strength-text', 'aria-hidden': 'true' } );
			const said = make( 'span', { class: 'lbf-sr', role: 'status' } );
			const box = make( 'span', { class: 'lbf-strength' }, bar, seen, said );
			let timer;
			const measure = () => {
				const score = strength( input.value );
				box.hidden = score < 0;
				box.dataset.score = score;
				[ ...bar.children ].forEach( ( one, n ) => one.classList.toggle( 'lbf-on', n < Math.max( 1, score ) && score >= 0 ) );
				seen.textContent = words.passStrength[ score ] || '';
				clearTimeout( timer );
				timer = setTimeout( () => ( said.textContent = seen.textContent ), 900 );
			};
			around( input ).after( box );
			input.addEventListener( 'input', measure );
			form.addEventListener( 'reset', () => setTimeout( measure, 0 ) );
			measure();
		}
	};

	/* Numbers. */

	const written = ( value, grouped ) => {
		const [ point, group ] = config.number;
		const [ , sign, whole, fraction ] = /^(-?)(\d+)(?:\.(\d+))?$/.exec( value ) || [];
		if ( undefined === whole ) {
			return null;
		}
		return sign + ( grouped ? whole.replace( /\B(?=(\d{3})+$)/g, group ) : whole ) + ( fraction ? point + fraction : '' );
	};

	const number = ( field, input ) => {
		if ( field.thousands ) {
			input.addEventListener( 'change', () => {
				input.value = written( api.number( input.value ), true ) ?? input.value;
			} );
		}
		if ( ! field.stepper ) {
			return;
		}
		const decimals = ( text ) => ( String( text ).split( '.' )[ 1 ] || '' ).length;
		const step = ( by ) => {
			if ( input.disabled || input.readOnly ) {
				return;
			}
			const now = api.number( input.value );
			const [ min, max ] = [ field.min, field.max ].map( ( one ) => ( undefined === one || '' === one ? null : Number( one ) ) );
			let next;
			if ( ! /^-?\d+(\.\d+)?$/.test( now ) ) {
				next = min ?? 0;
			} else {
				next = Number( now ) + by * field.stepper;
			}
			next = Math.max( min ?? -Infinity, Math.min( max ?? Infinity, next ) );
			input.value = written( next.toFixed( Math.min( 6, Math.max( decimals( field.stepper ), decimals( now ) ) ) ), field.thousands );
			send( input );
		};
		const button = ( by, name, sign ) => {
			const node = make( 'button', { type: 'button', class: 'lbf-step', 'aria-label': name, 'aria-controls': input.id }, sign );
			node.addEventListener( 'click', () => step( by ) );
			return node;
		};
		const less = button( -1, words.less, '\u2212' );
		const more = button( 1, words.more, '+' );
		const box = make( 'span', { class: 'lbf-box lbf-stepper' } );
		const target = around( input );
		target.before( box );
		box.append( less, target, more );
		input.addEventListener( 'keydown', ( event ) => {
			if ( 'ArrowUp' === event.key || 'ArrowDown' === event.key ) {
				event.preventDefault();
				step( 'ArrowUp' === event.key ? 1 : -1 );
			}
		} );
		const sync = () => {
			const now = Number( api.number( input.value ) || NaN );
			less.disabled = input.disabled || ( undefined !== field.min && now <= Number( field.min ) );
			more.disabled = input.disabled || ( undefined !== field.max && now >= Number( field.max ) );
		};
		api.on( 'change', sync );
		sync();
	};

	/* Text. */

	const letters = ( how, text ) =>
		'upper' === how ? text.toLocaleUpperCase() : 'lower' === how ? text.toLocaleLowerCase() : text.replace( /(?<![\p{L}\p{M}\p{N}'’])\p{Ll}/gu, ( letter ) => letter.toUpperCase() );

	for ( const field of config.fields ) {
		const input = main( field.key );
		if ( ! input?.id ) {
			continue;
		}
		if ( 'password' === field.type && ( field.show || field.strength ) ) {
			password( field, input );
		}
		if ( field.stepper || field.thousands ) {
			number( field, input );
		}
		if ( field.transform ) {
			input.addEventListener( 'change', () => ( input.value = letters( field.transform, input.value ) ) );
		}
	}
};
