// The twelve columns: which fields share a row, and what widths make one.
import { moveItem } from './model';

export const COLUMNS = { sixth: 2, quarter: 3, third: 4, half: 6, 'two-thirds': 8, 'three-quarters': 9, 'five-sixths': 10, full: 12 };
const NAMES = Object.entries( COLUMNS );
export const breaks = ( f ) => f.type === 'page' || f.type === 'section';
const span = ( f ) => ( breaks( f ) ? 12 : COLUMNS[ f.width ] || 12 );

export const nearestWidth = ( columns ) => NAMES.reduce( ( best, one ) => ( Math.abs( one[ 1 ] - columns ) < Math.abs( best[ 1 ] - columns ) ? one : best ) )[ 0 ];

// Indexes of the fields on the same row as field i.
export function rowOf( fields, i ) {
	let row = [];
	let sum = 0;
	for ( let n = 0; n < fields.length; n++ ) {
		const w = span( fields[ n ] );
		if ( sum + w > 12 ) {
			if ( row.includes( i ) ) {
				return row;
			}
			row = [];
			sum = 0;
		}
		row.push( n );
		sum += w;
	}
	return row.includes( i ) ? row : [ i ];
}

// Puts a field at the side of another one and shares the row between them.
export function beside( fields, field, targetId, side ) {
	const from = fields.findIndex( ( f ) => f.id === field.id );
	const target = fields.findIndex( ( f ) => f.id === targetId );
	const row = rowOf( fields, target ).map( ( n ) => fields[ n ].id );
	const to = target + ( side === 'end' ? 1 : 0 );
	let next;
	if ( from < 0 ) {
		next = fields.slice();
		next.splice( to, 0, field );
	} else {
		next = moveItem( fields, from, to > from ? to - 1 : to );
	}
	const members = [ ...new Set( [ ...row, field.id ] ) ];
	if ( ( from >= 0 && row.includes( field.id ) ) || members.length > 4 ) {
		return next;
	}
	const width = [ 'full', 'half', 'third', 'quarter' ][ members.length - 1 ];
	return next.map( ( f ) => ( members.includes( f.id ) ? { ...f, width } : f ) );
}
