/**
 * Builds includes/data/countries/ and the table in assets/public/phone.js. Run by hand, commit the output.
 *
 *   node tools/countries.mjs [cache directory]
 *
 * Addresses: Google Address Data Service (CC BY 4.0). Names: Unicode CLDR
 * through Intl.DisplayNames. Telephone: the table below. See includes/data/SOURCES.md.
 */
import { mkdirSync, readFileSync, writeFileSync, existsSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join( dirname( fileURLToPath( import.meta.url ) ), '..' );
const out = join( root, 'includes/data/countries' );
const cache = process.argv[ 2 ] || join( tmpdir(), 'liberonda-forms-countries' );
const base = 'https://chromium-i18n.appspot.com/ssl-address/data';
const checked = new Date().toISOString().slice( 0, 10 );

/*
 * Territory, calling code, shortest and longest national number, trunk prefix
 * ("-" when there is none, so a leading zero is part of the number), then the
 * first digits and the length of the example. Ranges and prefixes come from
 * public numbering plans as known to the author, not checked one by one.
 */
const PHONE = `
AC 247 4 6 - 6/5
AD 376 6 9 - 3/6
AE 971 7 12 0 5/9
AF 93 9 9 0 7/9
AG 1 10 10 1 268/10
AI 1 10 10 1 264/10
AL 355 6 9 0 6/9
AM 374 8 8 0 7/8
AO 244 9 9 - 9/9
AQ 672 4 12 - 1/6
AR 54 8 11 0 911/11
AS 1 10 10 1 684/10
AT 43 4 13 0 6/11
AU 61 5 10 0 4/9
AW 297 7 7 - 5/7
AX 358 5 12 0 4/9
AZ 994 9 9 0 4/9
BA 387 8 9 0 6/8
BB 1 10 10 1 246/10
BD 880 6 10 0 1/10
BE 32 8 9 0 4/9
BF 226 8 8 - 7/8
BG 359 6 9 0 8/9
BH 973 8 8 - 3/8
BI 257 8 8 - 7/8
BJ 229 8 10 - 01/10
BL 590 9 9 0 690/9
BM 1 10 10 1 441/10
BN 673 7 7 - 7/7
BO 591 8 9 0 7/8
BQ 599 7 7 - 3/7
BR 55 8 11 0 119/11
BS 1 10 10 1 242/10
BT 975 6 8 - 17/8
BV 47 5 12 - 7/8
BW 267 7 8 - 7/8
BY 375 6 11 80 29/9
BZ 501 7 7 - 6/7
CA 1 10 10 1 506/10
CC 61 5 10 0 4/9
CD 243 7 10 0 9/9
CF 236 8 8 - 7/8
CG 242 9 9 - 06/9
CH 41 9 12 0 7/9
CI 225 8 10 - 07/10
CK 682 5 5 - 7/5
CL 56 8 11 - 9/9
CM 237 8 9 - 6/9
CN 86 7 12 0 13/11
CO 57 8 11 0 3/10
CR 506 8 8 - 8/8
CU 53 6 10 0 5/8
CV 238 7 7 - 9/7
CW 599 7 8 - 9/8
CX 61 5 10 0 4/9
CY 357 8 8 - 9/8
CZ 420 9 9 - 6/9
DE 49 4 13 0 15/11
DJ 253 8 8 - 77/8
DK 45 8 8 - 3/8
DM 1 10 10 1 767/10
DO 1 10 10 1 809/10
DZ 213 8 9 0 5/9
EC 593 8 9 0 9/9
EE 372 7 10 - 5/8
EG 20 8 10 0 1/10
EH 212 9 9 0 6/9
ER 291 7 7 0 7/7
ES 34 9 9 - 6/9
ET 251 9 9 0 9/9
FI 358 5 12 0 4/9
FJ 679 7 7 - 7/7
FK 500 5 5 - 5/5
FM 691 7 7 - 3/7
FO 298 6 6 - 2/6
FR 33 9 9 0 6/9
GA 241 7 9 0 7/8
GB 44 7 10 0 7/10
GD 1 10 10 1 473/10
GE 995 9 9 0 5/9
GF 594 9 9 0 694/9
GG 44 7 10 0 7/10
GH 233 9 9 0 2/9
GI 350 8 8 - 5/8
GL 299 6 6 - 2/6
GM 220 7 7 - 3/7
GN 224 8 9 - 6/9
GP 590 9 9 0 690/9
GQ 240 9 9 - 2/9
GR 30 10 10 - 69/10
GS 500 4 8 - 5/5
GT 502 8 8 - 5/8
GU 1 10 10 1 671/10
GW 245 7 9 - 9/9
GY 592 7 7 - 6/7
HK 852 8 9 - 5/8
HM 672 4 12 - 1/6
HN 504 8 8 - 9/8
HR 385 6 9 0 9/9
HT 509 8 8 - 3/8
HU 36 8 9 06 20/9
ID 62 7 13 0 8/11
IE 353 7 10 0 8/9
IL 972 8 10 0 5/9
IM 44 7 10 0 7/10
IN 91 10 10 0 9/10
IO 246 7 7 - 3/7
IQ 964 8 10 0 7/10
IR 98 8 10 0 9/10
IS 354 7 9 - 6/7
IT 39 6 11 - 3/10
JE 44 7 10 0 7/10
JM 1 10 10 1 876/10
JO 962 8 9 0 7/9
JP 81 9 10 0 90/10
KE 254 7 10 0 7/9
KG 996 9 9 0 7/9
KH 855 8 9 0 9/8
KI 686 5 8 0 7/8
KM 269 7 7 - 3/7
KN 1 10 10 1 869/10
KP 850 6 12 0 19/10
KR 82 7 11 0 10/10
KW 965 8 8 - 5/8
KY 1 10 10 1 345/10
KZ 7 10 10 8 7/10
LA 856 8 10 0 20/10
LB 961 7 8 0 7/8
LC 1 10 10 1 758/10
LI 423 7 9 0 6/9
LK 94 9 9 0 7/9
LR 231 7 9 0 7/9
LS 266 8 8 - 5/8
LT 370 8 8 8 6/8
LU 352 4 11 - 6/9
LV 371 8 8 - 2/8
LY 218 8 9 0 9/9
MA 212 9 9 0 6/9
MC 377 8 9 0 6/9
MD 373 8 8 0 6/8
ME 382 8 9 0 6/8
MF 590 9 9 0 690/9
MG 261 9 9 0 3/9
MH 692 7 7 1 2/7
MK 389 8 8 0 7/8
ML 223 8 8 - 6/8
MM 95 6 10 0 9/10
MN 976 8 10 0 8/8
MO 853 8 8 - 6/8
MP 1 10 10 1 670/10
MQ 596 9 9 0 696/9
MR 222 8 8 - 2/8
MS 1 10 10 1 664/10
MT 356 8 8 - 9/8
MU 230 7 8 - 5/8
MV 960 7 7 - 7/7
MW 265 7 9 0 9/9
MX 52 10 11 - 55/10
MY 60 7 10 0 1/9
MZ 258 8 9 - 8/9
NA 264 7 10 0 8/9
NC 687 6 6 - 7/6
NE 227 8 8 - 9/8
NF 672 5 6 - 3/6
NG 234 7 11 0 80/10
NI 505 8 8 - 8/8
NL 31 9 11 0 6/9
NO 47 8 8 - 4/8
NP 977 8 10 0 98/10
NR 674 7 7 - 5/7
NU 683 4 7 - 8/7
NZ 64 7 10 0 2/9
OM 968 8 8 - 9/8
PA 507 7 8 - 6/8
PE 51 8 9 0 9/9
PF 689 6 8 - 8/8
PG 675 7 8 - 7/8
PH 63 8 10 0 9/10
PK 92 8 11 0 3/10
PL 48 9 9 - 5/9
PM 508 6 9 0 5/6
PN 64 7 10 0 2/9
PR 1 10 10 1 787/10
PS 970 8 9 0 5/9
PT 351 9 9 - 9/9
PW 680 7 7 - 6/7
PY 595 7 9 0 9/9
QA 974 7 8 - 3/8
RE 262 9 9 0 692/9
RO 40 9 9 0 7/9
RS 381 6 12 0 6/9
RU 7 10 10 8 9/10
RW 250 9 9 0 7/9
SA 966 8 9 0 5/9
SB 677 5 7 - 7/7
SC 248 7 7 - 2/7
SD 249 9 9 0 9/9
SE 46 7 10 0 7/9
SG 65 8 8 - 8/8
SH 290 4 6 - 5/5
SI 386 8 8 0 3/8
SJ 47 8 8 - 4/8
SK 421 9 9 0 9/9
SL 232 8 8 0 2/8
SM 378 6 10 - 0549/10
SN 221 9 9 - 7/9
SO 252 7 9 0 7/8
SR 597 6 7 - 7/7
SS 211 9 9 0 9/9
ST 239 7 7 - 9/7
SV 503 7 8 - 7/8
SX 1 10 10 1 721/10
SY 963 8 9 0 9/9
SZ 268 8 8 - 7/8
TA 290 4 6 - 8/4
TC 1 10 10 1 649/10
TD 235 8 8 - 6/8
TF 262 6 12 - 2/9
TG 228 8 8 - 9/8
TH 66 8 9 0 8/9
TJ 992 9 9 - 9/9
TK 690 4 7 - 7/4
TL 670 7 8 - 7/8
TM 993 8 8 8 6/8
TN 216 8 8 - 2/8
TO 676 5 7 - 7/7
TR 90 10 10 0 5/10
TT 1 10 10 1 868/10
TV 688 5 7 - 9/6
TW 886 8 9 0 9/9
TZ 255 9 9 0 6/9
UA 380 9 9 0 5/9
UG 256 9 9 0 7/9
UM 1 10 10 1 808/10
US 1 10 10 1 201/10
UY 598 8 8 0 9/8
UZ 998 9 9 - 9/9
VA 39 6 11 - 06698/10
VC 1 10 10 1 784/10
VE 58 10 10 0 4/10
VG 1 10 10 1 284/10
VI 1 10 10 1 340/10
VN 84 7 11 0 9/9
VU 678 5 7 - 5/7
WF 681 6 9 - 8/6
WS 685 5 7 - 7/7
XK 383 8 9 0 4/8
YE 967 7 9 0 7/9
YT 262 9 9 0 639/9
ZA 27 9 9 0 7/9
ZM 260 9 9 0 9/9
ZW 263 8 10 0 7/9
`;

/*
 * A real number must never be refused: ranges are widened by a margin, never
 * past the 15 digits of E.164. Only plans of one fixed length stay exact.
 */
const EXACT = [ '1', '7' ];
const RANGES = {
	DE: [ 4, 13 ], IL: [ 7, 12 ], IR: [ 4, 12 ], IT: [ 4, 13 ], KI: [ 5, 11 ], KR: [ 5, 13 ],
	PH: [ 6, 12 ], PL: [ 6, 12 ], RO: [ 6, 12 ], RW: [ 8, 12 ], SK: [ 6, 12 ], SO: [ 5, 12 ],
	TW: [ 7, 12 ], WS: [ 5, 12 ], XK: [ 6, 12 ], ZA: [ 5, 13 ], ZW: [ 5, 12 ],
};

/* The example is made, not remembered: the first digits and a plain run up to the length. */
function example( shape ) {
	const [ start, length ] = shape.split( '/' );
	return start + '2345678901234567'.slice( 0, length - start.length );
}

/* Where the source rule is stricter than what people write. */
const POSTCODES = { AR: '(?:[A-HJ-NP-Z]\\d{4}(?:[A-Z]{3})?|\\d{4})' };

const phone = {};
for ( const line of PHONE.trim().split( '\n' ) ) {
	const [ cc, code, min, max, trunk, shape ] = line.split( ' ' );
	let range = RANGES[ cc ] || [ +min, +max ];
	if ( ! RANGES[ cc ] && ! EXACT.includes( code ) ) {
		range = [ Math.max( 4, min - 1 ), +max + 3 ];
	}
	phone[ cc ] = {
		phone: code,
		phone_min: range[ 0 ],
		phone_max: Math.min( 15 - code.length, range[ 1 ] ),
		// Without the margin: tells a long number from a calling code typed without its plus.
		phone_usual: Math.min( 15 - code.length, +max ),
		phone_trunk: '-' === trunk ? '' : trunk,
		phone_example: example( shape ),
	};
}

/* Locales WordPress is translated into; a file per base language, plus the variants that differ. */
const LANGUAGES = 'af am an ar as az be bg bn bo bs ca ceb ckb cs cy da de dsb dz el en eo es et eu fa fi fr fur fy ga gd gl gu haz he hi hr hsb hu hy id is it ja jv ka kab kk km kn ko ku ky lo lt lv mk ml mn mr ms my nb ne nl nn oc pa pl ps pt pt_PT ro ru sah si sk skr sl snd sq sr sv sw szl ta te th tl tr tt ug uk ur uz vi zh zh_TW zh_HK'.split( ' ' );

mkdirSync( cache, { recursive: true } );

async function get( name ) {
	const file = join( cache, name ? `${ name }.json` : 'data.json' );
	if ( ! existsSync( file ) ) {
		const answer = await fetch( name ? `${ base }/${ name }` : base, {
			headers: { 'User-Agent': 'liberonda-forms-build' },
		} );
		if ( ! answer.ok ) {
			throw new Error( `${ name }: ${ answer.status }` );
		}
		writeFileSync( file, await answer.text() );
		await new Promise( ( done ) => setTimeout( done, 400 ) );
	}
	return JSON.parse( readFileSync( file, 'utf8' ) );
}

function php( value ) {
	if ( Array.isArray( value ) ) {
		return value.length ? `array( ${ value.map( php ).join( ', ' ) } )` : 'array()';
	}
	if ( value && 'object' === typeof value ) {
		const pairs = Object.entries( value ).map( ( [ k, v ] ) => `${ php( k ) } => ${ php( v ) }` );
		return pairs.length ? `array( ${ pairs.join( ', ' ) } )` : 'array()';
	}
	if ( 'number' === typeof value || 'boolean' === typeof value ) {
		return String( value );
	}
	return `'${ String( value ).replace( /\\/g, '\\\\' ).replace( /'/g, "\\'" ) }'`;
}

function save( path, data ) {
	writeFileSync(
		join( out, path ),
		`<?php\n// Generated by tools/countries.mjs, do not edit.\ndefined( 'ABSPATH' ) || exit;\nreturn ${ php( data ) };\n`
	);
}

const TOKENS = { A: [ 'line1', 'line2' ], C: [ 'city' ], S: [ 'state' ], Z: [ 'postcode' ] };

/* Order of the parts as written on an envelope, from a format such as "%N%n%A%n%Z %C %S". */
function order( fmt ) {
	const parts = [ 'country' ];
	for ( const [ , token ] of fmt.matchAll( /%([ACSZ])/g ) ) {
		parts.push( ...TOKENS[ token ].filter( ( p ) => ! parts.includes( p ) ) );
	}
	return parts;
}

function states( data ) {
	const keys = ( data.sub_keys || '' ).split( '~' ).filter( Boolean );
	const names = ( data.sub_names || '' ).split( '~' );
	const latin = ( data.sub_lnames || '' ).split( '~' );
	const own = {};
	const other = {};
	keys.forEach( ( key, i ) => {
		own[ key ] = latin[ i ] || names[ i ] || key;
		if ( names[ i ] && names[ i ] !== own[ key ] ) {
			other[ key ] = names[ i ];
		} else if ( ! names[ i ] && key !== own[ key ] ) {
			other[ key ] = key;
		}
	} );
	return { own, other };
}

const list = ( await get( '' ) ).countries.split( '~' );
const fallback = await get( 'ZZ' );
for ( const cc of Object.keys( phone ) ) {
	if ( ! list.includes( cc ) ) {
		list.push( cc );
	}
}
list.sort();

rmSync( out, { recursive: true, force: true } );
mkdirSync( join( out, 'names' ), { recursive: true } );

const english = {};
const index = {};
for ( const cc of list ) {
	if ( ! phone[ cc ] ) {
		throw new Error( `No telephone data for ${ cc }` );
	}
	let data = {};
	try {
		data = await get( cc );
	} catch ( error ) {
		if ( ! /404/.test( error.message ) ) {
			throw error;
		}
	}
	const fmt = data.fmt || fallback.fmt;
	const format = order( fmt );
	const required = [];
	for ( const token of data.require || fallback.require || 'AC' ) {
		const part = TOKENS[ token ] && TOKENS[ token ][ 0 ];
		if ( part && format.includes( part ) ) {
			required.push( part );
		}
	}
	const { own, other } = format.includes( 'state' ) ? states( data ) : { own: {}, other: {} };
	save( `${ cc }.php`, {
		format,
		required,
		postcode: {
			regex: format.includes( 'postcode' ) ? POSTCODES[ cc ] || data.zip || '' : '',
			example: format.includes( 'postcode' ) ? ( data.zipex || '' ).split( ',' )[ 0 ] : '',
		},
		labels: {
			state: data.state_name_type || 'province',
			city: data.locality_name_type || 'city',
			postcode: data.zip_name_type || 'postal',
		},
		states: own,
		states_local: other,
		local: Object.keys( other ).length ? data.lang || '' : '',
		...phone[ cc ],
		checked,
	} );
	english[ cc ] = data.name || cc;
	index[ cc ] = [ phone[ cc ].phone, phone[ cc ].phone_min, phone[ cc ].phone_max, phone[ cc ].phone_trunk ];
}
save( 'index.php', index );

// The script of the telephone field reads numbers by the same rules.
const script = join( root, 'assets/public/phone.js' );
const table = list.map( ( cc ) => {
	const p = phone[ cc ];
	return cc + [ p.phone, p.phone_min, p.phone_max, p.phone_usual, p.phone_trunk, p.phone_example.length ].join( ',' );
} ).join( ' ' );
writeFileSync( script, readFileSync( script, 'utf8' ).replace( /(const COUNTRIES = ')[^']*/, `$1${ table }` ) );

function names( lang ) {
	const tag = lang.replace( '_', '-' );
	const display = new Intl.DisplayNames( [ tag, 'en' ], { type: 'region', fallback: 'none' } );
	const en = new Intl.DisplayNames( [ 'en' ], { type: 'region', fallback: 'none' } );
	return Object.fromEntries(
		list.map( ( cc ) => [ cc, display.of( cc ) || en.of( cc ) || english[ cc ] ] )
	);
}

const written = {};
for ( const lang of LANGUAGES ) {
	const tag = lang.replace( '_', '-' );
	// Without data of its own Intl answers in another language: the English file serves then.
	if ( ! Intl.DisplayNames.supportedLocalesOf( [ tag ] ).length ) {
		continue;
	}
	const data = names( lang );
	const parent = lang.includes( '_' ) && written[ lang.split( '_' )[ 0 ] ];
	if ( parent && JSON.stringify( parent ) === JSON.stringify( data ) ) {
		continue;
	}
	written[ lang ] = data;
	save( `names/${ lang }.php`, data );
}

console.log( `${ list.length } countries, ${ Object.keys( written ).length } languages (CLDR ${ process.versions.cldr })` );
