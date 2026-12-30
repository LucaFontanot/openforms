// Makes the layout tables of a font readable by mPDF, which knows neither "context" lookups of
// format 3 nor sets of marks. A lookup of the first kind is written again as a "chained context"
// one, which says the same; the sets of marks are left out, so a few marks are placed more simply.
const u16 = ( b, at ) => b.readUInt16BE( at );
const u32 = ( b, at ) => b.readUInt32BE( at );

const sum = ( b ) => {
	let total = 0;
	for ( let i = 0; i < b.length; i += 4 ) {
		total = ( total + u32( Buffer.concat( [ b.subarray( i, i + 4 ), Buffer.alloc( 3 ) ], 4 ), 0 ) ) >>> 0;
	}
	return total;
};

const tables = ( font ) => {
	const out = new Map();
	for ( let i = 0; i < u16( font, 4 ); i++ ) {
		const at = 12 + i * 16;
		out.set( font.toString( 'latin1', at, at + 4 ), Buffer.from( font.subarray( u32( font, at + 8 ), u32( font, at + 8 ) + u32( font, at + 12 ) ) ) );
	}
	return out;
};

const joined = ( head, list ) => {
	const names = [ ...list.keys() ];
	const start = Buffer.alloc( 12 + names.length * 16 );
	head.copy( start, 0, 0, 12 );
	const bodies = [];
	let at = start.length;
	names.forEach( ( name, i ) => {
		const body = list.get( name );
		if ( name === 'head' ) {
			body.writeUInt32BE( 0, 8 );
		}
		const row = 12 + i * 16;
		start.write( name, row, 'latin1' );
		start.writeUInt32BE( sum( body ), row + 4 );
		start.writeUInt32BE( at, row + 8 );
		start.writeUInt32BE( body.length, row + 12 );
		bodies.push( body, Buffer.alloc( ( 4 - ( body.length % 4 ) ) % 4 ) );
		at += body.length + ( ( 4 - ( body.length % 4 ) ) % 4 );
	} );
	const font = Buffer.concat( [ start, ...bodies ] );
	const headAt = u32( font, 12 + names.indexOf( 'head' ) * 16 + 8 );
	font.writeUInt32BE( ( 0xb1b0afba - sum( font ) ) >>> 0, headAt + 8 );
	return font;
};

const coverage = ( b, at ) => b.subarray( at, at + 4 + u16( b, at + 2 ) * ( u16( b, at ) === 1 ? 2 : 6 ) );

// The chained form of a context subtable of format 3, whole, with its lists of glyphs.
const chained = ( b, at ) => {
	const glyphs = u16( b, at + 2 );
	const records = b.subarray( at + 6 + glyphs * 2, at + 6 + glyphs * 2 + u16( b, at + 4 ) * 4 );
	const lists = Array.from( { length: glyphs }, ( _, i ) => coverage( b, at + u16( b, at + 6 + i * 2 ) ) );
	const head = Buffer.alloc( 10 + glyphs * 2 );
	head.writeUInt16BE( 3, 0 );
	head.writeUInt16BE( glyphs, 4 );
	let next = head.length + records.length;
	lists.forEach( ( list, i ) => {
		head.writeUInt16BE( next, 6 + i * 2 );
		next += list.length;
	} );
	head.writeUInt16BE( u16( b, at + 4 ), 8 + glyphs * 2 );
	return Buffer.concat( [ head, records, ...lists ] );
};

const lookups = ( table, { context, chain, extension } ) => {
	const more = [];
	let end = table.length;
	const done = new Set();
	const point = ( at, target ) => table.writeUInt32BE( target - at, at + 4 );
	const list = u16( table, 8 );
	for ( let i = 0; i < u16( table, list ); i++ ) {
		const lookup = list + u16( table, list + 2 + i * 2 );
		table.writeUInt16BE( u16( table, lookup + 2 ) & ~0x10, lookup + 2 );
		const type = u16( table, lookup );
		const subtables = Array.from( { length: u16( table, lookup + 4 ) }, ( _, n ) => lookup + u16( table, lookup + 6 + n * 2 ) );
		const wrapped = type === extension;
		const inner = wrapped ? u16( table, subtables[ 0 ] + 2 ) : type;
		if ( inner !== context ) {
			continue;
		}
		const real = subtables.map( ( at ) => ( wrapped ? at + u32( table, at + 4 ) : at ) );
		const formats = new Set( real.filter( ( at ) => ! done.has( at ) ).map( ( at ) => u16( table, at ) ) );
		if ( ! formats.has( 3 ) ) {
			continue;
		}
		if ( formats.size > 1 ) {
			throw new Error( 'A context lookup of more than one format' );
		}
		table.writeUInt16BE( extension, lookup );
		subtables.forEach( ( at, n ) => {
			if ( done.has( at ) ) {
				return;
			}
			done.add( at );
			const copy = chained( table, real[ n ] );
			table.writeUInt16BE( 1, at );
			table.writeUInt16BE( chain, at + 2 );
			point( at, end );
			more.push( copy );
			end += copy.length;
		} );
	}
	return Buffer.concat( [ table, ...more ] );
};

export function readable( font ) {
	const list = tables( font );
	if ( list.has( 'GSUB' ) ) {
		list.set( 'GSUB', lookups( list.get( 'GSUB' ), { context: 5, chain: 6, extension: 7 } ) );
	}
	if ( list.has( 'GPOS' ) ) {
		list.set( 'GPOS', lookups( list.get( 'GPOS' ), { context: 7, chain: 8, extension: 9 } ) );
	}
	const marks = list.get( 'GDEF' );
	if ( marks && u16( marks, 2 ) > 0 ) {
		// Version 1.0 has no sets of marks.
		marks.writeUInt16BE( 0, 2 );
	}
	return joined( font, list );
}
