// Proposals for translations. The request and what came of it live outside the screen, so
// that a long wait can be left and found again.
import { useState, useEffect, __, _n, sprintf, speak } from '../wp';
import { translations } from '../api';
import { errorText } from '../hooks';

const blank = { busy: null, marks: {}, suggestions: {}, notice: null };
const store = new Map();
const listeners = new Set();
const read = ( key ) => store.get( key ) || blank;

export function update( key, patch ) {
	const now = read( key );
	store.set( key, { ...now, ...( typeof patch === 'function' ? patch( now ) : patch ) } );
	listeners.forEach( ( l ) => l() );
}

export function useProposals( key ) {
	const [ , draw ] = useState( 0 );
	useEffect( () => {
		const listener = () => draw( ( n ) => n + 1 );
		listeners.add( listener );
		return () => listeners.delete( listener );
	}, [] );
	return read( key );
}

// The server takes 300 sentences and 100000 bytes at most; smaller pieces also answer sooner.
function pieces( items ) {
	const out = [];
	let size = 0;
	items.forEach( ( item ) => {
		const bytes = new window.TextEncoder().encode( item.source ).length;
		const last = out[ out.length - 1 ];
		if ( ! last || last.length >= 60 || size + bytes > 30000 ) {
			out.push( [ item ] );
			size = bytes;
		} else {
			last.push( item );
			size += bytes;
		}
	} );
	return out;
}

export const stop = ( key ) => update( key, { busy: null } );

// items: { path, source, stale }. apply() gets the texts for sentences that had none; those
// for a sentence that already has a translation are only suggested.
export async function propose( key, { form, lang, items, apply } ) {
	const run = {};
	update( key, { busy: run, notice: null } );
	const got = {};
	let failed = '';
	for ( const piece of pieces( items ) ) {
		try {
			const out = await translations( `/forms/${ form }/translations/propose`, 'POST', { lang, texts: Object.fromEntries( piece.map( ( i ) => [ i.path, i.source ] ) ) } );
			Object.assign( got, out.texts );
		} catch ( e ) {
			failed = errorText( e );
		}
		if ( read( key ).busy !== run ) {
			return;
		}
		if ( failed ) {
			break;
		}
	}
	const found = items.filter( ( i ) => typeof got[ i.path ] === 'string' && got[ i.path ].trim() !== '' );
	const fresh = found.filter( ( i ) => ! i.stale ).map( ( i ) => ( { ...i, text: got[ i.path ] } ) );
	const marks = Object.fromEntries( fresh.map( ( i ) => [ i.path, i.text ] ) );
	const suggestions = Object.fromEntries( found.filter( ( i ) => i.stale ).map( ( i ) => [ i.path, got[ i.path ] ] ) );
	if ( fresh.length ) {
		apply( fresh );
	}
	const left = items.length - found.length;
	const text = [
		failed,
		found.length ? sprintf( _n( '%d translation proposed. Read it before you save.', '%d translations proposed. Read them before you save.', found.length, 'liberonda-forms' ), found.length ) : '',
		left ? sprintf( _n( '%d sentence could not be translated and is left as it was.', '%d sentences could not be translated and are left as they were.', left, 'liberonda-forms' ), left ) : '',
	].filter( Boolean ).join( ' ' );
	update( key, ( now ) => ( { busy: null, marks: { ...now.marks, ...marks }, suggestions: { ...now.suggestions, ...suggestions }, notice: { tone: failed ? 'fail' : left ? 'warn' : 'ok', text } } ) );
	speak( text || __( 'Nothing to translate.', 'liberonda-forms' ) );
}

// The marks of every language, for the counts beside their names.
export function useMarks() {
	useProposals( '' );
	return Object.fromEntries( [ ...store ].map( ( [ k, v ] ) => [ k, v.marks ] ) );
}
