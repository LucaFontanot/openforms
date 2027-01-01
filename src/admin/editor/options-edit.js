// Changes to the choices of a field, apart from how they are shown.
import { renameOption } from './rename';
import { flat, editField } from './inside';

export const value = ( text ) => String( text ).normalize( 'NFKD' ).replace( /[\u0300-\u036f]/g, '' ).toLowerCase().replace( /[^\p{L}\p{N}]+/gu, '_' ).replace( /^_+|_+$/g, '' ).slice( 0, 60 );

export function unique( list, wanted, own ) {
	const base = wanted || 'option';
	let v = base;
	for ( let n = 2; list.some( ( o, i ) => i !== own && o.value === v ); n++ ) {
		v = base + '_' + n;
	}
	return v;
}

// A pasted list as choices. A line keeps the saved value of the choice it was:
// same words, or its value written, or the same place when only the words changed.
export function fromList( options, text ) {
	const lines = text.split( '\n' ).map( ( l ) => l.trim() ).filter( Boolean );
	const taken = new Set();
	const match = lines.map( () => null );
	const claim = ( test ) => lines.forEach( ( line, i ) => {
		if ( ! match[ i ] ) {
			const old = options.find( ( o, n ) => ! taken.has( o ) && test( o, line, n === i ) );
			if ( old ) {
				taken.add( old );
				match[ i ] = old;
			}
		}
	} );
	claim( ( o, line ) => o.label === line );
	claim( ( o, line ) => o.value === line );
	claim( ( o, line, samePlace ) => samePlace );
	const next = [];
	lines.forEach( ( label, i ) => {
		const old = match[ i ];
		next.push( old ? { ...old, label } : { value: unique( [ ...next, ...taken ], value( label ) ), label, when: null } );
	} );
	return next;
}

// The words of a choice change. A value the panel made up follows them, but only while the form
// was never published: after that, entries may hold it.
export function relabel( doc, fieldId, i, label, published ) {
	const field = flat( doc.fields ).find( ( f ) => f.id === fieldId );
	const now = field.options;
	const old = now[ i ];
	const next = { ...doc, fields: editField( doc.fields, fieldId, ( f ) => ( { ...f, options: now.map( ( o, n ) => ( n === i ? { ...o, label } : o ) ) } ) ) };
	if ( ! published && /^option(_\d+)?$/.test( old.value ) && value( label ) && ! /^option_\d+$/.test( value( label ) ) ) {
		return renameOption( next, field.key, old.value, unique( now, value( label ), i ) );
	}
	return next;
}
