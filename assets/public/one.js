/* One question at a time. The form is the usual one: this shows its fields one by one, with a bar
   below. Without it the whole form is there. What is hidden here is hidden with its own style, so
   that "hidden" keeps meaning what the rules of the form decided. */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).one = function ( form, api ) {
	'use strict';

	const root = form.parentElement;
	const setting = root && root.querySelector( ':scope > [data-lbf-show]' );
	const words = setting ? JSON.parse( setting.dataset.lbfShow ) : {};
	const body = form.querySelector( ':scope > .lbf-body' );
	if ( ! words.one || ! body ) {
		return;
	}
	const set = words.one;
	const config = api.config;
	const info = new Map( config.fields.map( ( field ) => [ field.key, field ] ) );
	const calm = window.matchMedia( '(prefers-reduced-motion: reduce)' );
	const rtl = 'rtl' === getComputedStyle( root ).direction;
	const figure = new Intl.NumberFormat( ( config.lang || 'en' ).replace( /_/g, '-' ) );

	const make = ( tag, props, ...children ) => {
		const node = document.createElement( tag );
		for ( const [ name, value ] of Object.entries( props ) ) {
			node.setAttribute( name, value );
		}
		node.append( ...children );
		return node;
	};
	const off = ( node, yes ) => node && ( yes ? node.style.setProperty( 'display', 'none', 'important' ) : node.style.removeProperty( 'display' ) );
	const unseen = ( node ) => {
		Object.assign( node.style, { position: 'absolute', width: '1px', height: '1px', overflow: 'hidden', clipPath: 'inset(50%)' } );
		return node;
	};

	/* The steps: each question with the texts and pictures that stand before it. */

	const pages = [ ...body.querySelectorAll( ':scope > .lbf-page' ) ];
	const groups = pages.length ? pages : [ body ];
	const sections = [ ...body.querySelectorAll( '.lbf-section' ) ];
	const inGroup = new Map( groups.map( ( group ) => [ group, [ ...group.querySelectorAll( '.lbf-field, .lbf-one-of' ) ].filter( ( node ) => ! node.parentElement.closest( '.lbf-field' ) && ! node.classList.contains( 'lbf-t-hidden' ) ) ] ) );
	const nodes = [ ...inGroup.values() ].flat();
	const order = [];
	for ( const group of groups ) {
		order.push( ...inGroup.get( group ).map( ( node ) => node.dataset.lbfField ).filter( Boolean ), 'page:' + ( group.dataset.lbfPage || '' ) );
	}
	const asks = ( node ) => {
		const field = info.get( node.dataset.lbfField );
		return !! field && !! config.texts.fields[ field.key ] && ! field.silent && ! /^(hidden|calculation)$/.test( field.type ) && ! node.hidden && ! node.closest( '.lbf-section[hidden]' ) && !! api.state( field.key )?.visible;
	};
	const plan = () => groups.filter( ( group ) => ! group.dataset.lbfOff ).flatMap( ( group ) => {
		const list = [];
		let waiting = [];
		for ( const node of inGroup.get( group ) ) {
			waiting.push( node );
			if ( asks( node ) ) {
				list.push( { id: node.dataset.lbfField, key: node.dataset.lbfField, node, nodes: waiting, group } );
				waiting = [];
			}
		}
		if ( ! list.length ) {
			return [ { id: 'page:' + ( group.dataset.lbfPage || '' ), key: '', node: group, nodes: waiting, group } ];
		}
		list[ list.length - 1 ].nodes.push( ...waiting );
		return list;
	} );

	/* What is added around the questions. */

	const count = make( 'p', { class: 'lbf-one-count', role: 'status' } );
	const said = unseen( make( 'p', { role: 'alert' } ) );
	const onward = make( 'button', { type: 'button', class: 'lbf-next lbf-one-next wp-element-button wp-block-button__link' }, words.next );
	const hint = make( 'span', { class: 'lbf-one-hint', 'aria-hidden': 'true' } );
	const go = make( 'div', { class: 'lbf-actions lbf-one-go' }, onward, hint );
	const arrow = ( name, label, path ) => {
		const button = make( 'button', { type: 'button', class: 'lbf-one-arrow lbf-one-' + name, 'aria-label': label, title: label } );
		const svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		const line = document.createElementNS( 'http://www.w3.org/2000/svg', 'path' );
		line.setAttribute( 'd', path );
		svg.setAttribute( 'viewBox', '0 0 24 24' );
		svg.setAttribute( 'aria-hidden', 'true' );
		svg.append( line );
		button.append( svg );
		return button;
	};
	const before = arrow( 'before', words.back, 'M6 15l6-6 6 6' );
	const after = arrow( 'after', words.next, 'M6 9l6 6 6-6' );
	const fill = make( 'span', {} );
	const bar = make( 'div', { class: 'lbf-one-bar' }, make( 'div', { class: 'lbf-one-track', 'aria-hidden': 'true' }, fill ), before, after );

	body.before( count );
	body.after( go );
	form.append( said, bar );
	if ( ! set.numbers ) {
		unseen( count );
	}
	root.classList.add( 'lbf-one-on' );
	const actions = form.querySelector( ':scope > .lbf-actions:not(.lbf-one-go)' );
	actions?.querySelectorAll( '[data-lbf-back], [data-lbf-next]' ).forEach( ( el ) => off( el, true ) );
	const extras = [ ...form.querySelectorAll( ':scope > .lbf-extras' ) ];

	/* Letters that choose an answer. */

	const LETTERS = /^(radio|checkboxes|yesno)$/;
	const choicesOf = ( step ) => {
		const field = step.key && info.get( step.key );
		return field && LETTERS.test( field.type ) ? [ ...step.node.querySelectorAll( 'input:is([type="radio"], [type="checkbox"])' ) ].filter( ( input ) => input.value && ! input.disabled && input.closest( 'label' ) && ! input.closest( 'label' ).hidden ).slice( 0, 26 ) : [];
	};
	const letters = ( step ) => {
		if ( ! set.letters ) {
			return;
		}
		step.node.querySelectorAll( '[data-lbf-letter]' ).forEach( ( el ) => delete el.dataset.lbfLetter );
		const list = choicesOf( step );
		if ( list.length > 1 ) {
			list.forEach( ( input, n ) => ( input.closest( 'label' ).dataset.lbfLetter = String.fromCharCode( 65 + n ) ) );
		}
	};

	/* Showing a step. */

	let current = '';
	let returning = false;
	const wrong = new Set();
	const find = ( list, id = current ) => list.findIndex( ( step ) => step.id === id );

	const draw = ( list, step ) => {
		const at = list.indexOf( step );
		const last = at === list.length - 1;
		// The first page of a form has an empty key.
		if ( step.group.hidden && undefined !== step.group.dataset.lbfPage ) {
			api.go( step.group.dataset.lbfPage );
		}
		for ( const node of nodes ) {
			off( node, ! step.nodes.includes( node ) );
		}
		for ( const section of sections ) {
			off( section, ! step.nodes.some( ( node ) => section.contains( node ) ) );
		}
		const field = info.get( step.key );
		const long = !! step.node.querySelector( 'textarea, .lbf-rich' );
		const several = field && 'checkboxes' === field.type;
		root.classList.toggle( 'lbf-one-last', last );
		off( go, last );
		off( actions, ! last );
		extras.forEach( ( el ) => off( el, ! last ) );
		hint.textContent = several ? words.several : long ? words.ctrl : words.enter;
		const text = words.of.replace( '%1$s', figure.format( at + 1 ) ).replace( '%2$s', figure.format( list.length ) );
		// Said again only when it changes.
		if ( count.textContent !== text ) {
			count.textContent = text;
		}
		fill.style.inlineSize = ( ( at + 1 ) / list.length ) * 100 + '%';
		before.disabled = at < 1;
		after.disabled = last;
		letters( step );
	};

	const seen = ( el ) => el.offsetParent && el.tabIndex >= 0 && ! el.disabled && ! el.classList.contains( 'lbf-native' ) && ! el.closest( '.lbf-tip' );
	const focus = ( step ) => {
		const inside = step.key ? [ ...step.node.querySelectorAll( 'input:not([type="hidden"]), select, textarea, button, [contenteditable="true"], [tabindex]' ) ].filter( seen ) : [];
		const el = inside.find( ( one ) => 'true' === one.getAttribute( 'aria-invalid' ) ) || inside.find( ( one ) => 'radio' === one.type && one.checked ) || inside[ 0 ] || step.group.querySelector( ':scope > .lbf-page-title' ) || ( root.classList.contains( 'lbf-one-last' ) ? actions?.querySelector( '.lbf-submit' ) : onward );
		el?.focus( { preventScroll: true } );
		// In a window the question stands in the middle; in a page it must at least be in sight.
		const box = root.getBoundingClientRect();
		if ( box.top < 0 || box.top > window.innerHeight * 0.6 ) {
			( count.offsetParent ? count : step.node ).scrollIntoView( { block: 'center', behavior: calm.matches ? 'auto' : 'smooth' } );
		}
	};
	const move = ( back ) => {
		if ( ! words.move || calm.matches ) {
			return;
		}
		const name = 'fade' === words.move ? 'lbf-one-fade' : back ? 'lbf-one-down' : 'lbf-one-up';
		body.classList.remove( 'lbf-one-fade', 'lbf-one-down', 'lbf-one-up' );
		// Read, so that the same move can start again.
		void body.offsetWidth;
		body.classList.add( name );
	};
	body.addEventListener( 'animationend', ( event ) => event.target === body && body.classList.remove( 'lbf-one-fade', 'lbf-one-down', 'lbf-one-up' ) );

	const show = ( list, step, quiet ) => {
		const back = order.indexOf( step.id ) < order.indexOf( current );
		const same = step.id === current;
		current = step.id;
		said.textContent = '';
		draw( list, step );
		if ( ! quiet ) {
			if ( ! same ) {
				move( back );
			}
			focus( step );
		}
	};

	/* Going on and back. */

	const complain = ( list, step ) => {
		focus( step );
		const error = step.nodes.map( ( node ) => node.querySelector( '.lbf-error' ) ).find( Boolean );
		said.textContent = error ? words.wrong.replace( '%s', () => `${ config.texts.fields[ step.key ]?.label || '' }. ${ error.textContent }` ) : '';
	};
	const next = () => {
		const list = plan();
		const at = find( list );
		const step = list[ at ];
		if ( ! step ) {
			return;
		}
		if ( step.key && ! api.check( [ step.key ] ) ) {
			// The mistake of a group, such as products none of which is chosen, stands at its first.
			const bad = step.nodes.some( ( node ) => node.querySelector( '.lbf-error' ) ) ? step : list.find( ( one ) => one.nodes.some( ( node ) => node.querySelector( '.lbf-error' ) ) ) || step;
			if ( bad !== step ) {
				show( list, bad );
			}
			complain( list, bad );
			return;
		}
		// After putting a mistake right: the next one, or back to the end. After "Change": back there.
		const end = returning || wrong.size > 0;
		wrong.delete( step.key );
		const to = wrong.size ? list.findIndex( ( one ) => wrong.has( one.key ) ) : end ? list.length - 1 : at + 1;
		returning = false;
		const target = list[ to < 0 ? at + 1 : to ];
		if ( target ) {
			show( list, target );
		}
	};
	const previous = () => {
		const list = plan();
		const at = find( list );
		if ( at > 0 ) {
			show( list, list[ at - 1 ] );
		}
	};
	const isLast = () => {
		const list = plan();
		return find( list ) === list.length - 1;
	};
	onward.addEventListener( 'click', next );
	after.addEventListener( 'click', next );
	before.addEventListener( 'click', previous );

	// Whatever asks the browser to send before the last question goes to the next one.
	form.addEventListener( 'submit', ( event ) => {
		// "Save and continue later" sends from wherever one is.
		if ( 'liberonda_forms_draft' !== event.submitter?.name && ! isLast() ) {
			event.preventDefault();
			event.stopImmediatePropagation();
			next();
		}
	}, true );

	/* Keyboard. */

	const WRITES = 'input:not([type="radio"], [type="checkbox"], [type="button"], [type="submit"]), textarea, select, [contenteditable="true"]';
	form.addEventListener( 'keydown', ( event ) => {
		const el = event.target;
		if ( event.defaultPrevented || event.isComposing || event.altKey || event.shiftKey ) {
			return;
		}
		const strong = event.ctrlKey || event.metaKey;
		if ( 'Enter' === event.key ) {
			const long = el.matches( 'textarea, [contenteditable="true"]' );
			if ( ( long && ! strong ) || el.matches( 'button, a, summary, input:is([type="file"], [type="color"], [type="submit"], [type="button"])' ) ) {
				return;
			}
			if ( ! isLast() ) {
				event.preventDefault();
				next();
			} else if ( long ) {
				event.preventDefault();
				form.requestSubmit();
			}
			return;
		}
		if ( strong || el.matches( WRITES ) ) {
			return;
		}
		if ( /^Arrow(Up|Down)$/.test( event.key ) && el.matches( 'button:not([aria-haspopup], [aria-expanded]), input[type="checkbox"], [tabindex="-1"]' ) ) {
			event.preventDefault();
			( 'ArrowUp' === event.key ? previous : next )();
			return;
		}
		if ( set.letters && /^[a-z]$/i.test( event.key ) ) {
			const list = plan();
			const step = list[ find( list ) ];
			const choices = step ? choicesOf( step ) : [];
			const input = choices.length > 1 && choices[ event.key.toUpperCase().charCodeAt( 0 ) - 65 ];
			if ( input ) {
				event.preventDefault();
				input.focus();
				input.click();
				if ( 'radio' === input.type ) {
					chosen( input );
				}
			}
		}
	} );

	// One answer chosen with a finger, the mouse or its letter goes on by itself. Not with the
	// arrows, which choose while they move.
	let timer;
	const chosen = ( input ) => {
		window.clearTimeout( timer );
		const list = plan();
		const step = list[ find( list ) ];
		if ( ! set.onward || ! step || list[ list.length - 1 ] === step || ! /^(radio|yesno|rating|scale)$/.test( info.get( step.key )?.type || '' ) || /^__other__$/.test( input.value ) || ! step.node.contains( input ) || step.node.querySelector( 'input[type="checkbox"]' ) ) {
			return;
		}
		const id = current;
		timer = window.setTimeout( () => id === current && input.checked && next(), calm.matches ? 150 : 380 );
	};
	let pressed = 0;
	form.addEventListener( 'pointerup', () => ( pressed = Date.now() ) );
	form.addEventListener( 'click', ( event ) => {
		if ( event.target.matches( 'input[type="radio"]' ) && Date.now() - pressed < 600 ) {
			chosen( event.target );
		}
	} );

	/* What the form says. */

	api.on( 'change', () => {
		const list = plan();
		let step = list[ find( list ) ];
		if ( ! step ) {
			// A rule took the question away: the one that comes after it, or the last.
			const from = order.indexOf( current );
			step = list.find( ( one ) => order.indexOf( one.id ) > from ) || list[ list.length - 1 ];
		}
		if ( step ) {
			current = step.id;
			draw( list, step );
		}
	} );
	// Something else opened a page, such as answers that were saved before: its first question.
	api.on( 'page', ( event ) => {
		const list = plan();
		const step = list[ find( list ) ];
		if ( step && event.detail?.key && ( step.group.dataset.lbfPage || '' ) !== event.detail.key ) {
			const first = list.find( ( one ) => one.group.dataset.lbfPage === event.detail.key );
			if ( first ) {
				show( list, first, true );
			}
		}
	} );
	api.on( 'error', ( event ) => {
		const errors = event.detail?.errors || event.detail?.answer?.errors || {};
		const list = plan();
		wrong.clear();
		// Those in the rows of a group are named "people.3.name".
		const named = Object.keys( errors ).map( ( key ) => key.split( '.' )[ 0 ] );
		list.filter( ( step ) => step.key && named.includes( step.key ) ).forEach( ( step ) => wrong.add( step.key ) );
		const first = list.find( ( step ) => wrong.has( step.key ) );
		if ( first ) {
			// The list above the form would only repeat what is under the question.
			form.querySelectorAll( '.lbf-summary-errors' ).forEach( ( el ) => el.remove() );
			show( list, first );
			complain( list, first );
		}
	} );
	api.on( 'goto', ( event ) => {
		const list = plan();
		const step = list.find( ( one ) => one.key === event.detail.key );
		if ( step ) {
			event.preventDefault();
			returning = true;
			show( list, step );
		}
	} );
	api.on( 'thanks', () => {
		if ( form.querySelector( '[data-lbf-keep]' ) ) {
			const list = plan();
			wrong.clear();
			show( list, list[ 0 ], true );
			return;
		}
		window.clearTimeout( timer );
		root.classList.add( 'lbf-one-done' );
	} );

	/* The start. */

	root.classList.toggle( 'lbf-one-rtl', rtl );
	const list = plan();
	const failed = list.find( ( step ) => step.nodes.some( ( node ) => node.querySelector( '.lbf-error' ) ) );
	if ( list.length ) {
		show( list, failed || list[ 0 ], true );
	}
	const welcome = root.querySelector( ':scope > [data-lbf-welcome]' );
	if ( welcome && ! failed && ! form.querySelector( '.lbf-summary-errors' ) ) {
		off( form, true );
		welcome.hidden = false;
		welcome.querySelector( '[data-lbf-start]' ).addEventListener( 'click', () => {
			welcome.hidden = true;
			off( form, false );
			const now = plan();
			move( false );
			focus( now[ Math.max( 0, find( now ) ) ] );
		} );
	}
};
