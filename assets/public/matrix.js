/**
 * Liberonda Forms tables of questions: what the page and the server read from them is the same.
 */
( function () {
	'use strict';

	const read = ( { key, rows = [], many }, api ) => {
		const value = {};
		const list = api.controls( key );
		for ( const row of rows ) {
			const picked = list.filter( ( el ) => el.checked && api.part( el, key ) === row ).map( ( el ) => el.value );
			if ( picked.length ) {
				value[ row ] = many ? picked : picked[ 0 ];
			}
		}
		return value;
	};

	( window.liberondaFormsTypes = window.liberondaFormsTypes || {} ).matrix = {
		read,
		write: ( { key }, api, value ) => {
			for ( const el of api.controls( key ) ) {
				el.checked = [].concat( value?.[ api.part( el, key ) ] ?? [] ).map( String ).includes( el.value );
			}
		},
		check: ( field, api, state ) => {
			if ( ! state.required ) {
				return null;
			}
			const value = read( field, api );
			const missing = ( field.rows || [] ).filter( ( row ) => ! value[ row ] );
			if ( ! missing.length ) {
				return null;
			}
			const message = api.config.texts.fields[ field.key ].required || api.config.texts.ui.fill;
			return { message, parts: Object.fromEntries( missing.map( ( row ) => [ row, message ] ) ) };
		},
		shown: ( field, api ) =>
			[ ...( api.field( field.key )?.querySelectorAll( 'tbody tr' ) || [] ) ]
				.map( ( row ) => [ row.querySelector( 'th' ).textContent.trim(), [ ...row.querySelectorAll( 'input:checked' ) ].map( ( el ) => el.nextElementSibling.textContent.trim() ).join( ', ' ) ] )
				.filter( ( [ , answer ] ) => answer )
				.map( ( pair ) => pair.join( ': ' ) )
				.join( '; ' ),
	};
}() );
