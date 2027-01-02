/**
 * Liberonda Forms sliders and quantities: the filled part of the line, the bubble, two handles that
 * do not cross, and the buttons that add and take one.
 */
( function () {
	'use strict';

	const types = ( window.liberondaFormsTypes = window.liberondaFormsTypes || {} );
	const PLAIN = /^-?\d+(\.\d+)?$/;

	const ranges = ( { key }, api ) => api.controls( key );

	types.range = {
		read: ( field, api ) => {
			const list = ranges( field, api ).map( ( el ) => el.value );
			list.sort( ( a, b ) => a - b );
			return { from: list[ 0 ] ?? '', to: list[ 1 ] ?? '' };
		},
		write: ( field, api, value ) => {
			for ( const el of ranges( field, api ) ) {
				el.value = value?.[ api.part( el, field.key ) ] ?? '';
			}
		},
		check: () => null,
		shown: ( field, api ) => {
			const { from, to } = types.range.read( field, api );
			return [ from, to ].map( ( one ) => say( field, api, one ) ).join( ' \u2013 ' );
		},
	};

	types.slider = {
		check: () => null,
		shown: ( field, api ) => say( field, api, ranges( field, api )[ 0 ]?.value ?? '' ),
	};

	const written = ( api, value, decimals ) => {
		const [ point, group ] = api.config.number;
		if ( ! PLAIN.test( value ) ) {
			return value;
		}
		const [ whole, fraction ] = Number( value ).toFixed( decimals || 0 ).replace( '-', '' ).split( '.' );
		return ( Number( value ) < 0 ? '-' : '' ) + whole.replace( /\B(?=(\d{3})+$)/g, group ) + ( fraction ? point + fraction : '' );
	};
	const say = ( field, api, value ) => ( field.pattern || '%s' ).replace( '%s', () => written( api, value, field.decimals ) );

	types.quantity = {
		check: ( field, api, state ) => {
			const el = api.controls( field.key )[ 0 ];
			if ( 'checkbox' === el?.type ) {
				return state.required && ! el.checked ? [ 'required' ] : null;
			}
			// As the server reads it: "007", "7.0" and "-0" are 7, 7 and 0. None at all is no answer.
			const typed = api.number( el?.value || '' );
			const value = PLAIN.test( typed ) ? String( Number( typed ) + 0 ) : typed;
			if ( '' === value || '0' === value ) {
				return state.required ? [ 'required' ] : null;
			}
			if ( ! /^-?\d{1,9}$/.test( value ) ) {
				return [ 'invalid' ];
			}
			const n = Number( value );
			return n < field.min ? [ 'min' ] : n > field.max ? [ 'max' ] : ( n - field.min ) % field.step ? [ 'step' ] : null;
		},
	};
	// None of it is no answer: the summary does not name it.
	types.quantity.shown = ( field, api ) => {
		const el = api.controls( field.key )[ 0 ];
		if ( ! el || el.disabled || 'checkbox' === el.type ) {
			return el?.checked && ! el.disabled ? '1' : '';
		}
		return 0 === Number( api.number( el.value ) || 0 ) ? '' : el.value.trim();
	};
	types.product = types.quantity;

	( window.liberondaFormsModules = window.liberondaFormsModules || {} ).slider = ( form, api ) => {
		const fields = Object.fromEntries( api.config.fields.map( ( field ) => [ field.key, field ] ) );
		const keyOf = ( node ) => node.closest( '[data-lbf-field]' )?.dataset.lbfField;
		const mine = ( selector ) => api.all( selector ).filter( ( node ) => node.closest( '[data-lbf-form]' )?.dataset.lbfForm === form.id && fields[ keyOf( node ) ] );

		const slides = mine( '[data-lbf-slide]' ).map( ( box ) => ( {
			box,
			field: fields[ keyOf( box ) ],
			inputs: [ ...box.querySelectorAll( 'input[type="range"]' ) ],
			bubbles: [ ...box.querySelectorAll( '.lbf-bubble' ) ],
		} ) );

		const draw = ( { box, field, inputs, bubbles } ) => {
			const places = inputs.map( ( el ) => ( Number( el.value ) - Number( el.min ) ) / ( Number( el.max ) - Number( el.min ) || 1 ) );
			// The middle of a handle does not reach the ends of the line.
			const at = ( share ) => `calc( ${ share * 100 }% + ${ 0.5 - share } * var( --lbf-knob ) )`;
			box.style.setProperty( '--lbf-from', places.length > 1 ? at( Math.min( ...places ) ) : '0%' );
			box.style.setProperty( '--lbf-to', at( Math.max( ...places ) ) );
			inputs.forEach( ( el, i ) => {
				const text = say( field, api, el.value );
				el.setAttribute( 'aria-valuetext', text );
				if ( bubbles[ i ] ) {
					bubbles[ i ].textContent = text;
					bubbles[ i ].style.setProperty( '--lbf-at', places[ i ] * 100 + '%' );
					bubbles[ i ].style.setProperty( '--lbf-at-n', places[ i ] );
				}
			} );
			if ( box.classList.contains( 'lbf-slide-side' ) ) {
				// The line ends where the numbers begin.
				const line = box.querySelector( '.lbf-slide-line' );
				const last = inputs[ 0 ].getBoundingClientRect();
				const whole = line.getBoundingClientRect();
				if ( whole.width ) {
					line.style.setProperty( '--lbf-aside', Math.max( 0, whole.width - last.width ) + 'px' );
				}
			}
		};

		for ( const slide of slides ) {
			const { box, inputs, bubbles } = slide;
			if ( ! box.classList.contains( 'lbf-slide-none' ) ) {
				bubbles.forEach( ( bubble ) => ( bubble.hidden = false ) );
			}
			inputs.forEach( ( el, i ) =>
				el.addEventListener( 'input', () => {
					const other = inputs[ 1 - i ];
					if ( other && ( i ? Number( el.value ) < Number( other.value ) : Number( el.value ) > Number( other.value ) ) ) {
						el.value = other.value;
					}
					// Both at the top end: the lower one must be on top, or nothing could move.
					if ( other ) {
						inputs[ 0 ].style.zIndex = Number( inputs[ 0 ].value ) > ( Number( el.max ) + Number( el.min ) ) / 2 ? 2 : '';
					}
				} )
			);
			if ( window.ResizeObserver ) {
				new ResizeObserver( () => draw( slide ) ).observe( box );
			}
		}

		const steps = mine( '.lbf-step' ).map( ( button ) => {
			const input = button.parentElement.querySelector( 'input' );
			const field = fields[ keyOf( button ) ];
			const by = Number( button.dataset.lbfStep );
			button.hidden = false;
			button.addEventListener( 'click', () => {
				const now = api.number( input.value );
				const from = PLAIN.test( now ) ? Number( now ) : null;
				let next = null === from ? ( by > 0 ? Math.max( field.min, Math.min( field.max, field.step ) ) : field.min ) : from + by * field.step;
				// Onto the nearest step, within the limits.
				next = field.min + Math.round( ( next - field.min ) / field.step ) * field.step;
				next = Math.max( field.min, Math.min( field.max, next ) );
				api.set( field.key, written( api, String( next ), 0 ) );
				api.changed( field.key );
			} );
			return { button, input, field, by };
		} );

		const all = () => {
			slides.forEach( draw );
			for ( const { button, input, field, by } of steps ) {
				const now = api.number( input.value );
				button.disabled = input.disabled || ( PLAIN.test( now ) && ( by > 0 ? Number( now ) >= field.max : Number( now ) <= field.min ) );
			}
		};
		all();
		api.on( 'change', all );
	};
}() );
