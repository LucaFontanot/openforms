// Colours as numbers: reading, writing, mixing. No interface here.
const clamp = ( n, a = 0, b = 1 ) => Math.min( b, Math.max( a, n ) );
const two = ( n ) => Math.round( clamp( n, 0, 255 ) ).toString( 16 ).padStart( 2, '0' );

// Anything CSS understands as { r, g, b, a }, or null for what depends on the page (a variable).
let paint;
export function read( text ) {
	const v = String( text || '' ).trim();
	let m = /^#([0-9a-f]{3,8})$/i.exec( v );
	if ( m && [ 3, 4, 6, 8 ].includes( m[ 1 ].length ) ) {
		const hex = m[ 1 ].length < 5 ? m[ 1 ].replace( /./g, '$&$&' ) : m[ 1 ];
		const n = ( i ) => parseInt( hex.slice( i, i + 2 ), 16 );
		return { r: n( 0 ), g: n( 2 ), b: n( 4 ), a: hex.length === 8 ? n( 6 ) / 255 : 1 };
	}
	if ( ! v || /var\(|currentcolor|inherit/i.test( v ) || ! window.CSS.supports( 'color', v ) ) {
		return null;
	}
	paint = paint || Object.assign( document.createElement( 'canvas' ), { width: 1, height: 1 } ).getContext( '2d', { willReadFrequently: true } );
	paint.clearRect( 0, 0, 1, 1 );
	paint.fillStyle = v;
	paint.fillRect( 0, 0, 1, 1 );
	const [ r, g, b, a ] = paint.getImageData( 0, 0, 1, 1 ).data;
	m = a;
	return { r, g, b, a: m / 255 };
}

export const hex = ( { r, g, b, a = 1 } ) => '#' + two( r ) + two( g ) + two( b ) + ( a < 0.996 ? two( a * 255 ) : '' );

export function toHsv( { r, g, b } ) {
	const [ x, y, z ] = [ r / 255, g / 255, b / 255 ];
	const max = Math.max( x, y, z );
	const d = max - Math.min( x, y, z );
	const h = ! d ? 0 : max === x ? ( ( y - z ) / d ) % 6 : max === y ? ( z - x ) / d + 2 : ( x - y ) / d + 4;
	return { h: ( h * 60 + 360 ) % 360, s: max ? d / max : 0, v: max };
}

export function fromHsv( { h, s, v } ) {
	const f = ( n ) => {
		const k = ( n + h / 60 ) % 6;
		return ( v - v * s * Math.max( 0, Math.min( k, 4 - k, 1 ) ) ) * 255;
	};
	return { r: f( 5 ), g: f( 3 ), b: f( 1 ) };
}

export const mix = ( a, b, part ) => ( { r: a.r + ( b.r - a.r ) * part, g: a.g + ( b.g - a.g ) * part, b: a.b + ( b.b - a.b ) * part, a: 1 } );

export const luminance = ( { r, g, b } ) => [ r, g, b ].map( ( n ) => n / 255 ).map( ( n ) => ( n <= 0.04045 ? n / 12.92 : ( ( n + 0.055 ) / 1.055 ) ** 2.4 ) ).reduce( ( sum, n, i ) => sum + n * [ 0.2126, 0.7152, 0.0722 ][ i ], 0 );

export const ratio = ( a, b ) => {
	const [ x, y ] = [ luminance( a ), luminance( b ) ].sort( ( m, n ) => n - m );
	return ( x + 0.05 ) / ( y + 0.05 );
};

// The same to the eye: a palette made again from its own main colour differs by rounding.
export const near = ( one, two ) => {
	const [ a, b ] = [ read( one ), read( two ) ];
	return !! a && !! b && [ 'r', 'g', 'b' ].every( ( k ) => Math.abs( a[ k ] - b[ k ] ) < 13 );
};

const WHITE = { r: 255, g: 255, b: 255, a: 1 };
const BLACK = { r: 0, g: 0, b: 0, a: 1 };

// The same hue moved toward black or white until it reads on what is behind it.
export function readable( colour, behind, wanted ) {
	const toward = luminance( behind ) > 0.35 ? BLACK : WHITE;
	for ( let part = 0; part <= 1; part += 0.04 ) {
		const next = mix( colour, toward, part );
		if ( ratio( next, behind ) >= wanted ) {
			return next;
		}
	}
	return toward;
}

// A whole look from one colour: calm surfaces of its hue, a button that reads, borders that show.
export function harmony( accent, scheme ) {
	const base = read( accent );
	if ( ! base ) {
		return {};
	}
	const dark = scheme === 'dark';
	const { h, s } = toHsv( base );
	const tone = ( sat, v ) => fromHsv( { h, s: Math.min( s, sat ), v } );
	const page = dark ? tone( 0.35, 0.11 ) : tone( 0.02, 0.995 );
	const box = dark ? tone( 0.3, 0.16 ) : WHITE;
	const text = dark ? tone( 0.04, 0.95 ) : tone( 0.45, 0.16 );
	const main = readable( base, page, 3 );
	const onMain = ratio( main, WHITE ) >= 4.5 ? WHITE : ratio( main, text ) >= 4.5 && ! dark ? text : ratio( main, BLACK ) >= ratio( main, WHITE ) ? tone( 0.6, 0.08 ) : WHITE;
	const out = {
		accent: main,
		text,
		background: page,
		field_background: box,
		field_text: text,
		border: readable( dark ? tone( 0.2, 0.45 ) : tone( 0.12, 0.66 ), box, 3 ),
		button_background: main,
		button_text: onMain,
		button_hover_background: mix( main, dark ? WHITE : BLACK, 0.14 ),
		choice_checked_background: mix( page, main, dark ? 0.24 : 0.1 ),
		choice_checked_text: text,
	};
	return Object.fromEntries( Object.entries( out ).map( ( [ k, v ] ) => [ k, hex( v ) ] ) );
}
