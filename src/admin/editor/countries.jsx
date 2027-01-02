import { h, useState, __, sprintf } from '../wp';
import { boot } from '../api';
import { Check, Icon, Button } from '../ui';

const CODES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GT GU GW GY HK HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG US UY UZ VA VC VE VG VI VN VU WF WS XK YE YT ZA ZM ZW'.split( ' ' );

let names;
export function countryList() {
	if ( ! names ) {
		const locale = ( boot().locale || 'en_US' ).replace( '_', '-' );
		const intl = new Intl.DisplayNames( [ locale, 'en' ], { type: 'region' } );
		names = CODES.map( ( c ) => [ c, intl.of( c ) ] ).sort( ( a, b ) => a[ 1 ].localeCompare( b[ 1 ], locale ) );
	}
	return names;
}

export function Countries( { label, help, value, onChange } ) {
	const [ search, setSearch ] = useState( '' );
	const list = countryList();
	const name = ( c ) => ( list.find( ( n ) => n[ 0 ] === c ) || [ c, c ] )[ 1 ];
	const q = search.trim().toLowerCase();
	const found = q ? list.filter( ( [ c, n ] ) => n.toLowerCase().includes( q ) || c.toLowerCase() === q ) : list;
	return (
		<details className="lbf-a-more lbf-a-countries">
			<summary>{ label }: { value.length ? value.map( name ).slice( 0, 3 ).join( ', ' ) + ( value.length > 3 ? ' +' + ( value.length - 3 ) : '' ) : __( 'all countries', 'liberonda-forms' ) }</summary>
			<div className="lbf-a-stack">
				{ help && <p className="lbf-a-field__help">{ help }</p> }
				<input type="search" className="lbf-a-input" value={ search } onChange={ ( e ) => setSearch( e.target.value ) } aria-label={ sprintf( __( 'Search in %s', 'liberonda-forms' ), label ) } placeholder={ __( 'Search countries', 'liberonda-forms' ) } />
				<div className="lbf-a-countries__list">
					{ found.map( ( [ c, n ] ) => <Check key={ c } label={ n } checked={ value.includes( c ) } onChange={ ( on ) => onChange( on ? [ ...value, c ] : value.filter( ( v ) => v !== c ) ) } /> ) }
				</div>
				{ value.length > 0 && <Button small onClick={ () => onChange( [] ) }>{ __( 'Allow all countries', 'liberonda-forms' ) }</Button> }
			</div>
		</details>
	);
}
