// Numbers, days and times as the language of the panel writes them.
import { __, sprintf, isRTL } from '../wp';

const lang = () => document.documentElement.lang || undefined;

export const num = ( n, digits = 0 ) => Number( n ).toLocaleString( lang(), { maximumFractionDigits: digits } );

export const percent = ( n, of ) => ( of ? sprintf( __( '%s%%', 'liberonda-forms' ), num( ( 100 * n ) / of, ( 100 * n ) / of < 10 ? 1 : 0 ) ) : '–' );

// A day has no time zone: it is written as it stands.
export const dayText = ( day, style = { day: 'numeric', month: 'short' } ) => new Date( day + 'T00:00:00Z' ).toLocaleDateString( lang(), { ...style, timeZone: 'UTC' } );

export const weekday = ( n, style = 'long' ) => new Date( Date.UTC( 2023, 0, 1 + n ) ).toLocaleDateString( lang(), { weekday: style, timeZone: 'UTC' } );

export const shift = ( day, days ) => {
	const d = new Date( day + 'T00:00:00Z' );
	d.setUTCDate( d.getUTCDate() + days );
	return d.toISOString().slice( 0, 10 );
};

export const duration = ( seconds ) => {
	if ( seconds === null || seconds === undefined ) {
		return '–';
	}
	if ( seconds < 60 ) {
		return sprintf( __( '%d s', 'liberonda-forms' ), seconds );
	}
	const minutes = Math.floor( seconds / 60 );
	if ( minutes < 60 ) {
		return seconds % 60 && minutes < 10 ? sprintf( __( '%1$d min %2$d s', 'liberonda-forms' ), minutes, seconds % 60 ) : sprintf( __( '%d min', 'liberonda-forms' ), Math.round( seconds / 60 ) );
	}
	return sprintf( __( '%1$d h %2$d min', 'liberonda-forms' ), Math.floor( minutes / 60 ), minutes % 60 );
};

// Round steps for an axis that begins at zero.
export const ticks = ( most ) => {
	const top = Math.max( 4, most );
	const power = 10 ** Math.floor( Math.log10( top / 4 ) );
	const step = Math.max( 1, [ 1, 2, 2.5, 5, 10 ].map( ( x ) => x * power ).filter( ( x ) => Number.isInteger( x ) ).find( ( x ) => x * 4 >= top ) || 10 * power );
	const out = [];
	for ( let at = 0; at < top + step; at += step ) {
		out.push( at );
		if ( at >= top ) {
			break;
		}
	}
	return out;
};

export const rtl = () => isRTL();
