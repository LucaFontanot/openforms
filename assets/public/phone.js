/**
 * Liberonda Forms telephone: a number typed with its prefix selects the country. As one box, the country
 * is a button with its letters and code, and the number is spaced while it is typed.
 */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).phone = function ( form, api ) {
	const words = api.config.texts.ui;

	// How the digits after the calling code are grouped where the habit is known; elsewhere in
	// threes. A rule may name the first digits it is for: "^3:3-3-4".
	const GROUPS = {
		1: '3-3-4',
		7: '3-3-2-2',
		30: '3-3-4',
		31: '^6:1-2-2-2-2|2-3-2-2',
		32: '^4:3-2-2-2|1-3-2-2',
		33: '1-2-2-2-2',
		34: '3-2-2-2',
		39: '^3:3-3-4|^0[26]:2-4-4|3-3-4',
		41: '2-3-2-2',
		43: '3-3-4',
		44: '^7:4-6|^2:2-4-4|4-6',
		45: '2-2-2-2',
		46: '2-3-2-2',
		47: '3-2-3',
		48: '3-3-3',
		49: '^1:3-4-4|2-4-4',
		55: '2-5-4',
		61: '^4:3-3-3|1-4-4',
		81: '2-4-4',
		86: '3-4-4',
		91: '5-5',
		351: '3-3-3',
		353: '2-3-4',
		420: '3-3-3',
	};

	const spaced = ( digits, code ) => {
		const rule = ( GROUPS[ code ] || '' ).split( '|' ).find( ( one ) => '^' !== one[ 0 ] || new RegExp( one.split( ':' )[ 0 ] ).test( digits ) ) || '';
		const sizes = rule.split( ':' ).pop().split( '-' ).map( Number ).filter( Boolean );
		const out = [];
		let rest = digits;
		while ( rest ) {
			const size = sizes.length ? sizes.shift() : rest.length < 5 ? rest.length : 3;
			out.push( rest.slice( 0, size ) );
			rest = rest.slice( size );
		}
		return out.join( ' ' );
	};
	const whole = ( digits, code ) => `+${ code }${ digits ? ' ' + spaced( digits, code ) : '' }`;
	const codeOf = ( select ) => select?.selectedOptions[ 0 ]?.dataset.code || '';

	const follow = ( input, select ) => {
		const typed = input.value.replace( /[\s().\-/]/g, '' ).match( /^(?:\+|00)(\d+)/ );
		if ( ! select || ! typed ) {
			return;
		}
		const found = [ ...select.options ].filter( ( option ) => option.dataset.code && typed[ 1 ].startsWith( option.dataset.code ) );
		// Countries that share a prefix: the one already chosen stays.
		if ( found.length && ! found.some( ( option ) => option.selected ) ) {
			select.value = ( found.find( ( option ) => 'main' in option.dataset ) || found[ 0 ] ).value;
			select.dispatchEvent( new Event( 'lbf-follow' ) );
		}
	};

	const tidy = ( input, select ) => {
		// Only while writing at the end: in the middle of a number the cursor would jump. Dashes and
		// brackets are the person's own way of writing.
		if ( input.selectionStart !== input.value.length || ! /^[+\d ]+$/.test( input.value ) ) {
			return;
		}
		const abroad = /^\s*(\+|00)/.exec( input.value );
		const digits = input.value.replace( /\D/g, '' );
		const code = codeOf( select );
		if ( ! code ) {
			return;
		}
		if ( ! abroad ) {
			input.value = spaced( digits, code );
			return;
		}
		const bare = '00' === abroad[ 1 ] ? digits.slice( 2 ) : digits;
		if ( bare.startsWith( code ) ) {
			input.value = whole( bare.slice( code.length ), code );
		}
	};

	const span = ( name, text ) => {
		const node = document.createElement( 'span' );
		node.className = name;
		node.textContent = text;
		return node;
	};
	const flag = ( option ) => {
		const node = span( 'lbf-flag', '' );
		node.setAttribute( 'aria-hidden', 'true' );
		if ( option ) {
			// The sheet has a row for the first letter and a column for the second.
			const [ row, column ] = [ ...option.value ].map( ( letter ) => letter.charCodeAt( 0 ) - 65 );
			node.style.backgroundPosition = `${ -20 * column }px ${ -15 * row }px`;
		} else {
			node.classList.add( 'lbf-flag-none' );
		}
		return node;
	};
	// The closed box says the country in two letters: the sheet of flags is for the open list.
	const iso = ( option ) => {
		const node = span( 'lbf-iso', option.value );
		node.setAttribute( 'aria-hidden', 'true' );
		return node;
	};
	// The code is a number: it reads from the left in every language.
	const dial = ( option ) => {
		const node = span( 'lbf-dial', '+' + option.dataset.code );
		node.dir = 'ltr';
		return node;
	};

	// The region the languages of the browser speak of.
	const guess = ( select ) => {
		const known = ( region ) => region && [ ...select.options ].some( ( option ) => option.value === region );
		try {
			const all = ( navigator.languages || [] ).map( ( language ) => new Intl.Locale( language ) );
			const said = all.map( ( one ) => one.region ).find( known );
			if ( said ) {
				return said;
			}
			// "it" alone means Italy more often than not; "en" and "es" are spoken in too many places.
			const first = all[ 0 ]?.maximize();
			return first && ! /^(en|es|ar|pt|zh)$/.test( first.language ) && known( first.region ) ? first.region : '';
		} catch ( error ) {
			return '';
		}
	};

	const combos = [];
	for ( const box of api.all( '.lbf-phone' ) ) {
		const select = box.querySelector( 'select[data-lbf-phone-country]' );
		const input = box.querySelector( 'input[type="tel"]' );
		if ( input?.form !== form || ! select ) {
			continue;
		}
		if ( select.hasAttribute( 'data-lbf-detect' ) && ! select.value && ! input.value ) {
			select.value = guess( select );
		}
		if ( ! box.classList.contains( 'lbf-phone-one' ) || ! window.liberondaFormsCombo ) {
			continue;
		}
		const combo = window.liberondaFormsCombo( select, {
			words,
			className: 'lbf-dials',
			face: flag,
			text: ( option ) => {
				const row = document.createDocumentFragment();
				row.append( option.text.replace( / \+\d+$/, '' ), ' ', dial( option ) );
				return row;
			},
			button: ( option ) => ( option ? [ iso( option ), dial( option ) ] : [ flag() ] ),
			name: ( option ) => ( option ? words.telCountry.replace( '%s', option.text ) : words.telNone ),
		} );
		box.classList.add( 'lbf-ready' );
		combos.push( combo );
		let before = codeOf( select );
		select.addEventListener( 'lbf-follow', () => {
			before = codeOf( select );
			combo.sync();
		} );
		select.addEventListener( 'change', () => {
			// Another country: a number that starts with the old code follows it.
			const bare = input.value.replace( /[^\d+]/g, '' );
			const code = codeOf( select );
			if ( code && before && code !== before && bare.startsWith( '+' + before ) ) {
				input.value = whole( bare.slice( 1 + before.length ), code );
			}
			before = code;
			input.focus();
		} );
		follow( input, select );
		input.value = input.value.replace( /^\+(\d+)$/, ( all, digits ) => {
			const code = codeOf( select );
			return code && digits.startsWith( code ) ? whole( digits.slice( code.length ), code ) : all;
		} );
	}

	// Controls may sit anywhere on the page, so the document is watched.
	document.addEventListener( 'input', ( event ) => {
		const input = event.target;
		const box = input.form === form && 'tel' === input.type && api.holds( input ) && input.closest( '.lbf-phone' );
		if ( ! box ) {
			return;
		}
		const select = box.querySelector( 'select[data-lbf-phone-country]' );
		follow( input, select );
		if ( box.classList.contains( 'lbf-ready' ) && 'deleteContentBackward' !== event.inputType ) {
			tidy( input, select );
		}
	} );
	const sync = () => combos.forEach( ( combo ) => combo.sync() );
	api.on( 'change', sync );
	form.addEventListener( 'reset', () => setTimeout( sync, 0 ) );
};

/*
 * Reading a number: the same E.164 as Fields\Phone_Numbers on the server, so that rules, uniqueness
 * and summaries speak of the number that is stored. tests/vectors/phone.json holds both to it.
 */
( function () {
	// Country, calling code, shortest, longest and usual length, trunk prefix, length of the example.
	// Written by tools/countries.mjs, do not edit.
	const COUNTRIES = 'AC247,4,9,6,,5 AD376,5,12,9,,6 AE971,6,12,12,0,9 AF93,8,12,9,0,9 AG1,10,10,10,1,10 AI1,10,10,10,1,10 AL355,5,12,9,0,9 AM374,7,11,8,0,8 AO244,8,12,9,,9 AQ672,4,12,12,,6 AR54,7,13,11,0,11 AS1,10,10,10,1,10 AT43,4,13,13,0,11 AU61,4,13,10,0,9 AW297,6,10,7,,7 AX358,4,12,12,0,9 AZ994,8,12,9,0,9 BA387,7,12,9,0,8 BB1,10,10,10,1,10 BD880,5,12,10,0,10 BE32,7,12,9,0,9 BF226,7,11,8,,8 BG359,5,12,9,0,9 BH973,7,11,8,,8 BI257,7,11,8,,8 BJ229,7,12,10,,10 BL590,8,12,9,0,9 BM1,10,10,10,1,10 BN673,6,10,7,,7 BO591,7,12,9,0,8 BQ599,6,10,7,,7 BR55,7,13,11,0,11 BS1,10,10,10,1,10 BT975,5,11,8,,8 BV47,4,13,12,,8 BW267,6,11,8,,8 BY375,5,12,11,80,9 BZ501,6,10,7,,7 CA1,10,10,10,1,10 CC61,4,13,10,0,9 CD243,6,12,10,0,9 CF236,7,11,8,,8 CG242,8,12,9,,9 CH41,8,13,12,0,9 CI225,7,12,10,,10 CK682,4,8,5,,5 CL56,7,13,11,,9 CM237,7,12,9,,9 CN86,6,13,12,0,11 CO57,7,13,11,0,10 CR506,7,11,8,,8 CU53,5,13,10,0,8 CV238,6,10,7,,7 CW599,6,11,8,,8 CX61,4,13,10,0,9 CY357,7,11,8,,8 CZ420,8,12,9,,9 DE49,4,13,13,0,11 DJ253,7,11,8,,8 DK45,7,11,8,,8 DM1,10,10,10,1,10 DO1,10,10,10,1,10 DZ213,7,12,9,0,9 EC593,7,12,9,0,9 EE372,6,12,10,,8 EG20,7,13,10,0,10 EH212,8,12,9,0,9 ER291,6,10,7,0,7 ES34,8,12,9,,9 ET251,8,12,9,0,9 FI358,4,12,12,0,9 FJ679,6,10,7,,7 FK500,4,8,5,,5 FM691,6,10,7,,7 FO298,5,9,6,,6 FR33,8,12,9,0,9 GA241,6,12,9,0,8 GB44,6,13,10,0,10 GD1,10,10,10,1,10 GE995,8,12,9,0,9 GF594,8,12,9,0,9 GG44,6,13,10,0,10 GH233,8,12,9,0,9 GI350,7,11,8,,8 GL299,5,9,6,,6 GM220,6,10,7,,7 GN224,7,12,9,,9 GP590,8,12,9,0,9 GQ240,8,12,9,,9 GR30,9,13,10,,10 GS500,4,11,8,,5 GT502,7,11,8,,8 GU1,10,10,10,1,10 GW245,6,12,9,,9 GY592,6,10,7,,7 HK852,7,12,9,,8 HM672,4,12,12,,6 HN504,7,11,8,,8 HR385,5,12,9,0,9 HT509,7,11,8,,8 HU36,7,12,9,06,9 ID62,6,13,13,0,11 IE353,6,12,10,0,9 IL972,7,12,10,0,9 IM44,6,13,10,0,10 IN91,9,13,10,0,10 IO246,6,10,7,,7 IQ964,7,12,10,0,10 IR98,4,12,10,0,10 IS354,6,12,9,,7 IT39,4,13,11,,10 JE44,6,13,10,0,10 JM1,10,10,10,1,10 JO962,7,12,9,0,9 JP81,8,13,10,0,10 KE254,6,12,10,0,9 KG996,8,12,9,0,9 KH855,7,12,9,0,8 KI686,5,11,8,0,8 KM269,6,10,7,,7 KN1,10,10,10,1,10 KP850,5,12,12,0,10 KR82,5,13,11,0,10 KW965,7,11,8,,8 KY1,10,10,10,1,10 KZ7,10,10,10,8,10 LA856,7,12,10,0,10 LB961,6,11,8,0,8 LC1,10,10,10,1,10 LI423,6,12,9,0,9 LK94,8,12,9,0,9 LR231,6,12,9,0,9 LS266,7,11,8,,8 LT370,7,11,8,8,8 LU352,4,12,11,,9 LV371,7,11,8,,8 LY218,7,12,9,0,9 MA212,8,12,9,0,9 MC377,7,12,9,0,9 MD373,7,11,8,0,8 ME382,7,12,9,0,8 MF590,8,12,9,0,9 MG261,8,12,9,0,9 MH692,6,10,7,1,7 MK389,7,11,8,0,8 ML223,7,11,8,,8 MM95,5,13,10,0,10 MN976,7,12,10,0,8 MO853,7,11,8,,8 MP1,10,10,10,1,10 MQ596,8,12,9,0,9 MR222,7,11,8,,8 MS1,10,10,10,1,10 MT356,7,11,8,,8 MU230,6,11,8,,8 MV960,6,10,7,,7 MW265,6,12,9,0,9 MX52,9,13,11,,10 MY60,6,13,10,0,9 MZ258,7,12,9,,9 NA264,6,12,10,0,9 NC687,5,9,6,,6 NE227,7,11,8,,8 NF672,4,9,6,,6 NG234,6,12,11,0,10 NI505,7,11,8,,8 NL31,8,13,11,0,9 NO47,7,11,8,,8 NP977,7,12,10,0,10 NR674,6,10,7,,7 NU683,4,10,7,,7 NZ64,6,13,10,0,9 OM968,7,11,8,,8 PA507,6,11,8,,8 PE51,7,12,9,0,9 PF689,5,11,8,,8 PG675,6,11,8,,8 PH63,6,12,10,0,10 PK92,7,13,11,0,10 PL48,6,12,9,,9 PM508,5,12,9,0,6 PN64,6,13,10,0,9 PR1,10,10,10,1,10 PS970,7,12,9,0,9 PT351,8,12,9,,9 PW680,6,10,7,,7 PY595,6,12,9,0,9 QA974,6,11,8,,8 RE262,8,12,9,0,9 RO40,6,12,9,0,9 RS381,5,12,12,0,9 RU7,10,10,10,8,10 RW250,8,12,9,0,9 SA966,7,12,9,0,9 SB677,4,10,7,,7 SC248,6,10,7,,7 SD249,8,12,9,0,9 SE46,6,13,10,0,9 SG65,7,11,8,,8 SH290,4,9,6,,5 SI386,7,11,8,0,8 SJ47,7,11,8,,8 SK421,6,12,9,0,9 SL232,7,11,8,0,8 SM378,5,12,10,,10 SN221,8,12,9,,9 SO252,5,12,9,0,8 SR597,5,10,7,,7 SS211,8,12,9,0,9 ST239,6,10,7,,7 SV503,6,11,8,,8 SX1,10,10,10,1,10 SY963,7,12,9,0,9 SZ268,7,11,8,,8 TA290,4,9,6,,4 TC1,10,10,10,1,10 TD235,7,11,8,,8 TF262,5,12,12,,9 TG228,7,11,8,,8 TH66,7,12,9,0,9 TJ992,8,12,9,,9 TK690,4,10,7,,4 TL670,6,11,8,,8 TM993,7,11,8,8,8 TN216,7,11,8,,8 TO676,4,10,7,,7 TR90,9,13,10,0,10 TT1,10,10,10,1,10 TV688,4,10,7,,6 TW886,7,12,9,0,9 TZ255,8,12,9,0,9 UA380,8,12,9,0,9 UG256,8,12,9,0,9 UM1,10,10,10,1,10 US1,10,10,10,1,10 UY598,7,11,8,0,8 UZ998,8,12,9,,9 VA39,5,13,11,,10 VC1,10,10,10,1,10 VE58,9,13,10,0,10 VG1,10,10,10,1,10 VI1,10,10,10,1,10 VN84,6,13,11,0,9 VU678,4,10,7,,7 WF681,5,12,9,,6 WS685,5,12,7,,7 XK383,6,12,9,0,8 YE967,6,12,9,0,9 YT262,8,12,9,0,9 ZA27,5,13,9,0,9 ZM260,8,12,9,0,9 ZW263,5,12,10,0,9';
	const RULES = {};
	const SHARED = {};
	for ( const row of COUNTRIES.split( ' ' ) ) {
		const [ code, min, max, usual, trunk, length ] = row.slice( 2 ).split( ',' );
		RULES[ row.slice( 0, 2 ) ] = { code, min: +min, max: +max, usual: +usual, trunk, length: +length };
		( SHARED[ code ] = SHARED[ code ] || [] ).push( row.slice( 0, 2 ) );
	}
	// As Phone::MAIN and Phone::USUAL.
	const MAIN = [ 'US', 'RU', 'IT', 'GB', 'NO', 'AU', 'MA', 'RE', 'SH', 'FI', 'GP', 'CW', 'NF' ];
	const USUAL = {
		27: '[1-8]\\d{8}',
		31: '[1-57]\\d{8}|6\\d{8}',
		32: '[1-9]\\d{7,8}',
		33: '[1-79]\\d{8}',
		34: '[6-9]\\d{8}',
		36: '[1-9]\\d{7,8}',
		39: '0\\d{5,10}|3\\d{8,9}',
		41: '[2-9]\\d{8}',
		43: '6[4-9]\\d{8,9}|1\\d{7}',
		44: '[1-3]\\d{8,9}|[78]\\d{9}',
		45: '[2-9]\\d{7}',
		46: '7\\d{8}|8\\d{6,8}',
		47: '[2-9]\\d{7}',
		48: '[1-9]\\d{8}',
		49: '1[5-7]\\d{8,9}|(?:30|40|69|89)\\d{5,9}|(?:211|221|341|351|511|711|911)\\d{4,8}',
		52: '[2-9]\\d{9}',
		55: '[1-9]{2}(?:9\\d{8}|[2-5]\\d{7})',
		65: '[3689]\\d{7}',
		7: '[3-9]\\d{9}',
		81: '[789]0\\d{8}|[36]\\d{8}',
		91: '[6-9]\\d{9}',
	};

	const argentina = ( digits ) => {
		digits = digits.replace( /^0+/, '' );
		const number = 13 === digits.length && '9' === digits[ 0 ] ? digits.slice( 1 ) : digits;
		if ( 12 === number.length ) {
			for ( const area of number.startsWith( '11' ) ? [ 2 ] : [ 3, 4 ] ) {
				if ( '15' === number.slice( area, area + 2 ) ) {
					return '9' + number.slice( 0, area ) + number.slice( area + 2 );
				}
			}
		}
		return digits;
	};

	// Without what is dialled inside a country but is not part of the number.
	const national = ( digits, { code, trunk, length }, abroad ) => {
		switch ( code ) {
			case '52':
				return ( abroad ? /^1(\d{10})$/ : /^(?:044|045|01)(\d{10})$/ ).exec( digits )?.[ 1 ] || digits;
			case '54':
				return argentina( digits );
			case '375':
				return /^80([1-9]\d{6,})$/.exec( digits )?.[ 1 ] || ( '0' === digits[ 0 ] ? digits.slice( 1 ) : /^8([1-9]\d{8,})$/.exec( digits )?.[ 1 ] || digits );
			case '241':
				return /^0\d{8}$/.test( digits ) ? digits.slice( 1 ) : digits;
			case '250':
				return /^0(?!6)/.test( digits ) ? digits.slice( 1 ) : digits;
		}
		if ( ! trunk ) {
			return digits;
		}
		if ( '0' === trunk[ 0 ] && digits.startsWith( trunk ) ) {
			return digits.slice( trunk.length );
		}
		if ( '0' === digits[ 0 ] ) {
			return digits.slice( 1 );
		}
		return digits.startsWith( trunk ) && digits.length > length ? digits.slice( trunk.length ) : digits;
	};

	// A number typed without a plus; as typed when it does not fit the country or is not certain.
	const domestic = ( digits, rules, typed ) => {
		const { code, min, max, usual, trunk } = rules;
		const own = national( digits, rules, false );
		const kept = own.length >= min && own.length <= max ? '+' + code + own : typed;
		if ( ! digits.startsWith( code ) ) {
			return digits.startsWith( '011' ) && own.length > usual ? typed : kept;
		}
		const after = digits.slice( code.length );
		const rest = national( after, rules, true );
		if ( rest.length < min || rest.length > usual ) {
			return kept;
		}
		const other = '+' + code + rest;
		if ( ! USUAL[ code ] ) {
			return own.length > usual ? other : kept;
		}
		const pattern = new RegExp( `^(?:${ USUAL[ code ] })$` );
		const asOwn = pattern.test( own );
		if ( asOwn !== pattern.test( rest ) ) {
			return asOwn ? kept : other;
		}
		if ( asOwn ) {
			return trunk && after.startsWith( trunk ) ? other : typed;
		}
		return own.length > usual ? other : typed;
	};

	const e164 = ( typed, country, figures ) => {
		let text = figures( typed )
			.replace( /[ \t\n\r\f\v\u00a0\u202f\u200e\u200f\u061c]+/g, '' )
			.replace( /[\p{Pd}\u2212]/gu, '-' )
			.replace( /^\((\+|00)(\d+)\)/, '$1$2' );
		if ( ! /^\+?[0-9().\-/]+$/.test( text ) ) {
			return typed;
		}
		let rules = RULES[ country ];
		if ( '1' === rules?.code && text.startsWith( '011' ) ) {
			text = '00' + text.slice( 3 );
		}
		const bare = ( from ) => from.replace( /\D/g, '' );
		if ( ! /^(\+|00)/.test( text ) ) {
			return rules ? domestic( bare( text ), rules, typed ) : typed;
		}
		const skip = '+' === text[ 0 ] ? 0 : 2;
		const digits = bare( text ).slice( skip );
		const code = [ 1, 2, 3 ].map( ( length ) => digits.slice( 0, length ) ).find( ( start ) => SHARED[ start ] );
		if ( ! code ) {
			return typed;
		}
		if ( rules?.code !== code ) {
			rules = RULES[ MAIN.find( ( one ) => SHARED[ code ].includes( one ) ) || SHARED[ code ][ 0 ] ];
		}
		// "+44 (0)20": the bracketed zero is dialled only inside the country.
		const rest = rules.trunk && text.includes( '(0)' ) ? bare( text.replaceAll( '(0)', '' ) ).slice( skip + code.length ) : digits.slice( code.length );
		return '+' + code + national( rest, rules, true );
	};

	( window.liberondaFormsTypes = window.liberondaFormsTypes || {} ).phone = {
		read: ( field, api ) => {
			const part = ( name ) => api.controls( field.key ).find( ( el ) => name === api.part( el, field.key ) )?.value || '';
			return e164( part( 'number' ).replace( /^[ \t]+|[ \t]+$/g, '' ), part( 'country' ) || field.home, api.figures );
		},
	};
}() );
