/**
 * Proof of work: find n so that SHA-256( salt:n ) starts with that many zero bits.
 * crypto.subtle does not exist on http pages, hence the small SHA-256 here.
 */
( function () {
	var K = [], H = [], W = [], i = 2, n = 0, j;

	// The constants are the fractional parts of roots of the first primes.
	function frac( x ) {
		return ( ( x - Math.floor( x ) ) * 4294967296 ) | 0;
	}
	for ( ; n < 64; i++ ) {
		for ( j = 2; j * j <= i && i % j; j++ ) {}
		if ( j * j > i ) {
			if ( n < 8 ) {
				H[ n ] = frac( Math.sqrt( i ) );
			}
			K[ n++ ] = frac( Math.pow( i, 1 / 3 ) );
		}
	}

	function rot( x, r ) {
		return ( x >>> r ) | ( x << ( 32 - r ) );
	}

	// First word of the digest of an ASCII string: enough for up to 32 bits.
	function hash( text ) {
		var len = text.length, blocks = ( ( len + 8 ) >> 6 ) + 1, s = H.slice(), words = [], b, t, v, a, c, d, e, f, g, h;
		for ( t = 0; t < blocks * 16; t++ ) {
			words[ t ] = 0;
		}
		for ( t = 0; t < len; t++ ) {
			words[ t >> 2 ] |= text.charCodeAt( t ) << ( 24 - ( t % 4 ) * 8 );
		}
		words[ len >> 2 ] |= 128 << ( 24 - ( len % 4 ) * 8 );
		words[ blocks * 16 - 1 ] = len * 8;
		for ( b = 0; b < blocks * 16; b += 16 ) {
			a = s[ 0 ]; v = s[ 1 ]; c = s[ 2 ]; d = s[ 3 ]; e = s[ 4 ]; f = s[ 5 ]; g = s[ 6 ]; h = s[ 7 ];
			for ( t = 0; t < 64; t++ ) {
				W[ t ] = t < 16 ? words[ b + t ] : ( W[ t - 16 ] + W[ t - 7 ] +
					( rot( W[ t - 15 ], 7 ) ^ rot( W[ t - 15 ], 18 ) ^ ( W[ t - 15 ] >>> 3 ) ) +
					( rot( W[ t - 2 ], 17 ) ^ rot( W[ t - 2 ], 19 ) ^ ( W[ t - 2 ] >>> 10 ) ) ) | 0;
				var x = ( h + ( rot( e, 6 ) ^ rot( e, 11 ) ^ rot( e, 25 ) ) + ( ( e & f ) ^ ( ~e & g ) ) + K[ t ] + W[ t ] ) | 0;
				var y = ( ( rot( a, 2 ) ^ rot( a, 13 ) ^ rot( a, 22 ) ) + ( ( a & v ) ^ ( a & c ) ^ ( v & c ) ) ) | 0;
				h = g; g = f; f = e; e = ( d + x ) | 0; d = c; c = v; v = a; a = ( x + y ) | 0;
			}
			[ a, v, c, d, e, f, g, h ].forEach( function ( add, k ) {
				s[ k ] = ( s[ k ] + add ) | 0;
			} );
		}
		return s[ 0 ] >>> 0;
	}

	window.liberondaFormsChallenge = function ( salt, bits ) {
		return new Promise( function ( resolve ) {
			var number = 0;
			( function slice() {
				var end = Date.now() + 30;
				while ( Date.now() < end ) {
					for ( var k = 0; k < 200; k++, number++ ) {
						if ( ! ( hash( salt + ':' + number ) >>> ( 32 - bits ) ) ) {
							return resolve( number );
						}
					}
				}
				// Give the page a turn between slices.
				setTimeout( slice, 0 );
			}() );
		} );
	};
}() );
