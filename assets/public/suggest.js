/**
 * Liberonda Forms: "Did you mean…?" under a mistyped e-mail address.
 */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).suggest = function ( form, api ) {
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

	const COMMON = 'gmail.com googlemail.com yahoo.com yahoo.it yahoo.fr yahoo.de yahoo.es yahoo.co.uk hotmail.com hotmail.it hotmail.fr hotmail.de hotmail.es hotmail.co.uk outlook.com outlook.it outlook.fr outlook.de outlook.es live.com live.it live.fr icloud.com libero.it virgilio.it tiscali.it alice.it fastwebnet.it orange.fr wanadoo.fr laposte.net free.fr web.de gmx.de gmx.net t-online.de proton.me protonmail.com aol.com msn.com comcast.net'.split( ' ' );
	// Real ones that look like a mistake.
	const REAL = 'mail.com email.com email.it ymail.com gmx.com gmx.at gmx.ch gmx.fr me.com mac.com pm.me tim.it tin.it iol.it inwind.it sfr.fr mail.ru hotmail.nl live.nl aol.it'.split( ' ' );

	const distance = ( a, b ) => {
		const rows = [ [ ...Array( b.length + 1 ).keys() ] ];
		for ( let i = 1; i <= a.length; i++ ) {
			rows[ i ] = [ i ];
			for ( let j = 1; j <= b.length; j++ ) {
				rows[ i ][ j ] = Math.min( rows[ i - 1 ][ j ] + 1, rows[ i ][ j - 1 ] + 1, rows[ i - 1 ][ j - 1 ] + ( a[ i - 1 ] === b[ j - 1 ] ? 0 : 1 ) );
				if ( i > 1 && j > 1 && a[ i - 1 ] === b[ j - 2 ] && a[ i - 2 ] === b[ j - 1 ] ) {
					rows[ i ][ j ] = Math.min( rows[ i ][ j ], rows[ i - 2 ][ j - 2 ] + 1 );
				}
			}
		}
		return rows[ a.length ][ b.length ];
	};

	const better = ( address ) => {
		const [ , name, typed ] = /^([^\s@]+)@([^\s@]+)$/.exec( address.trim() ) || [];
		const domain = typed?.toLowerCase();
		if ( ! domain || COMMON.includes( domain ) || REAL.includes( domain ) ) {
			return '';
		}
		const [ best, far ] = COMMON.map( ( one ) => [ one, distance( domain, one ) ] ).sort( ( a, b ) => a[ 1 ] - b[ 1 ] )[ 0 ];
		if ( far <= ( best.length < 9 ? 1 : 2 ) ) {
			return `${ name }@${ best }`;
		}
		const ending = domain.replace( /\.(con|cmo|ocm|comm|cim|vom|xom|coom)$/, '.com' ).replace( /,/g, '.' );
		return ending === domain ? '' : `${ name }@${ ending }`;
	};

	const email = ( input ) => {
		const said = make( 'span', { class: 'lbf-suggest', role: 'status' } );
		around( input ).after( said );
		input.addEventListener( 'change', () => {
			const wanted = better( input.value );
			said.replaceChildren();
			if ( ! wanted ) {
				return;
			}
			const [ before, after ] = words.didYouMean.split( '%s' );
			const button = make( 'button', { type: 'button' }, wanted );
			button.addEventListener( 'click', () => {
				input.value = wanted;
				said.replaceChildren();
				send( input );
				input.focus();
			} );
			said.append( before, button, after || '' );
		} );
		input.addEventListener( 'input', () => said.replaceChildren() );
	};

	for ( const field of config.fields ) {
		const input = field.suggest ? main( field.key ) : null;
		if ( input?.id ) {
			email( input );
		}
	}
};
