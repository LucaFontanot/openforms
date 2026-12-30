// Files of the media library by their number, asked once.
import { useState, useEffect } from '../../wp';

const known = {};
const waiting = {};

function ask( ids ) {
	const key = ids.join();
	waiting[ key ] = waiting[ key ] || window.wp.apiFetch( { path: `/wp/v2/media?per_page=50&include=${ key }` } ).then( ( list ) => {
		ids.forEach( ( id ) => {
			const file = list.find( ( f ) => f.id === id );
			const medium = file && file.media_details && file.media_details.sizes && file.media_details.sizes.medium;
			// null: it was deleted.
			known[ id ] = file ? { url: medium ? medium.source_url : file.source_url, name: String( file.source_url || '' ).split( '/' ).pop(), alt: file.alt_text } : null;
		} );
		delete waiting[ key ];
	}, () => {
		delete waiting[ key ];
	} );
	return waiting[ key ];
}

export function useMedia( ids ) {
	const [ , tell ] = useState( 0 );
	const wanted = ids.filter( ( id ) => id > 0 );
	useEffect( () => {
		const missing = wanted.filter( ( id ) => known[ id ] === undefined );
		let gone = false;
		if ( missing.length ) {
			ask( missing ).then( () => ! gone && tell( ( n ) => n + 1 ) );
		}
		return () => {
			gone = true;
		};
	}, [ wanted.join() ] );
	return known;
}
