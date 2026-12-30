/**
 * OpenForms counter: characters used of the most allowed, for text with a limit. Seen always,
 * spoken only near the limit.
 */
( window.opfModules = window.opfModules || {} ).counter = function ( form, api ) {
	const words = api.config.texts.ui;

	// Counted as the server keeps it: runs of spaces in one line are one, tags are not text.
	const length = ( value, type ) => {
		let kept = value;
		if ( 'richtext' === type ) {
			kept = value.replace( /<[^>]*>|&#?\w+;/g, ( m ) => ( '&' === m[ 0 ] ? '.' : '' ) );
		} else if ( 'text' === type ) {
			kept = value.replace( /[\r\n\t ]+/g, ' ' ).trim();
		}
		return [ ...kept.replace( /\r\n/g, '\n' ) ].length;
	};

	const counters = [];
	for ( const { key, type, maxlength } of api.config.fields ) {
		const input = maxlength && [ 'text', 'textarea', 'richtext' ].includes( type ) && form.elements.namedItem( `opf[${ key }]` );
		if ( ! input ) {
			continue;
		}
		const shown = document.createElement( 'span' );
		shown.className = 'opf-count';
		shown.dir = 'ltr';
		shown.setAttribute( 'aria-hidden', 'true' );
		const said = document.createElement( 'span' );
		said.setAttribute( 'role', 'status' );
		// Set from the script, so a content security policy lets it through.
		said.style.cssText = 'position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap';
		input.after( shown, said );
		counters.push( { input, type, max: maxlength, shown, said, timer: 0 } );
	}

	const count = ( item, speak ) => {
		const used = length( item.input.value, item.type );
		const left = item.max - used;
		item.shown.textContent = `${ used } / ${ item.max }`;
		item.shown.classList.toggle( 'opf-over', left < 0 );
		clearTimeout( item.timer );
		const near = left <= Math.min( 20, Math.ceil( item.max / 10 ) );
		if ( ! near ) {
			item.said.textContent = '';
		} else if ( speak ) {
			// After a pause, not at every key.
			item.timer = setTimeout( () => ( item.said.textContent = ( left < 0 ? words.over : words.left ).replace( '%s', Math.abs( left ) ) ), 700 );
		}
	};

	document.addEventListener( 'input', ( event ) => {
		const item = counters.find( ( one ) => one.input === event.target );
		if ( item ) {
			count( item, true );
		}
	} );
	const all = () => counters.forEach( ( item ) => count( item, false ) );
	all();
	// What the browser puts back when the page is shown again, and what a reset empties.
	window.addEventListener( 'pageshow', () => setTimeout( all, 0 ) );
	form.addEventListener( 'reset', () => setTimeout( all, 0 ) );
	api.on( 'success', all );
};
