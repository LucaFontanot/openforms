// The mark a translation keeps of the original it was made from (Schema::source_hash):
// the first twelve characters of its MD5. The browser has no MD5 of its own.
const ROTATE = [ 7, 12, 17, 22, 5, 9, 14, 20, 4, 11, 16, 23, 6, 10, 15, 21 ];
const TABLE = Array.from( { length: 64 }, ( _, i ) => Math.floor( Math.abs( Math.sin( i + 1 ) ) * 4294967296 ) >>> 0 );

export function sourceHash( text ) {
	const bytes = new window.TextEncoder().encode( String( text ) );
	const words = new Uint32Array( ( ( ( bytes.length + 8 ) >>> 6 ) + 1 ) * 16 );
	bytes.forEach( ( b, i ) => ( words[ i >>> 2 ] |= b << ( ( i % 4 ) * 8 ) ) );
	words[ bytes.length >>> 2 ] |= 0x80 << ( ( bytes.length % 4 ) * 8 );
	words[ words.length - 2 ] = bytes.length * 8;
	const out = [ 0x67452301, 0xefcdab89, 0x98badcfe, 0x10325476 ];
	for ( let at = 0; at < words.length; at += 16 ) {
		let [ a, b, c, d ] = out;
		for ( let i = 0; i < 64; i++ ) {
			const round = i >>> 4;
			const f = [ ( b & c ) | ( ~b & d ), ( d & b ) | ( ~d & c ), b ^ c ^ d, c ^ ( b | ~d ) ][ round ];
			const g = [ i, 5 * i + 1, 3 * i + 5, 7 * i ][ round ] % 16;
			const sum = ( a + f + TABLE[ i ] + words[ at + g ] ) >>> 0;
			const by = ROTATE[ round * 4 + ( i % 4 ) ];
			a = d;
			d = c;
			c = b;
			b = ( b + ( ( sum << by ) | ( sum >>> ( 32 - by ) ) ) ) >>> 0;
		}
		[ a, b, c, d ].forEach( ( v, i ) => ( out[ i ] = ( out[ i ] + v ) >>> 0 ) );
	}
	return out.map( ( v ) => [ 0, 8, 16, 24 ].map( ( s ) => ( ( v >>> s ) & 255 ).toString( 16 ).padStart( 2, '0' ) ).join( '' ) ).join( '' ).slice( 0, 12 );
}
