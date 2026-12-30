/**
 * OpenForms colours: the picker of the browser beside the box, and ready colours.
 */
( function () {
	'use strict';

	const FULL = /^#[0-9a-f]{6}$/;
	// As class-color.php writes it.
	const hex = ( text ) => {
		const t = text.trim().toLowerCase();
		const m = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/.exec( t );
		return m ? '#' + ( 3 === m[ 1 ].length ? m[ 1 ].replace( /./g, '$&$&' ) : m[ 1 ] ) : t;
	};
	const read = ( { key }, api ) => {
		const list = api.controls( key );
		return hex( ( 'radio' === list[ 0 ]?.type ? list.find( ( el ) => el.checked ) : list[ 0 ] )?.value || '' );
	};

	( window.opfTypes = window.opfTypes || {} ).color = {
		read,
		check: ( field, api, state ) => {
			const value = read( field, api );
			return '' === value ? ( state.required ? [ 'required' ] : null ) : FULL.test( value ) ? null : [ 'invalid' ];
		},
		shown: read,
	};

	( window.opfModules = window.opfModules || {} ).color = ( form, api ) => {
		for ( const field of api.config.fields ) {
			const box = 'color' === field.type ? api.field( field.key )?.querySelector( '[data-opf-colors]' ) : null;
			if ( ! box ) {
				continue;
			}
			const input = api.controls( field.key )[ 0 ];
			const pick = box.querySelector( '.opf-color-pick' );
			const dots = [ ...box.querySelectorAll( '[data-opf-color]' ) ];
			const put = ( value ) => {
				input.value = value;
				api.changed( field.key );
			};
			const show = () => {
				const value = read( field, api );
				if ( FULL.test( value ) ) {
					pick.value = value;
				}
				pick.disabled = input.disabled;
				dots.forEach( ( dot ) => {
					dot.disabled = input.disabled;
					dot.setAttribute( 'aria-pressed', dot.dataset.opfColor === value );
				} );
			};
			pick.hidden = false;
			pick.addEventListener( 'input', () => put( pick.value ) );
			dots.forEach( ( dot ) => {
				dot.hidden = false;
				dot.addEventListener( 'click', () => put( dot.dataset.opfColor ) );
			} );
			show();
			api.on( 'change', show );
		}
	};
}() );
