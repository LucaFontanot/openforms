<?php
/**
 * Country data: names, addresses, postcodes and telephone numbers.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Countries;
use Liberonda\Forms\Fields\Phone;

// Every country.
$codes = array_keys( Countries::index() );
liberonda_forms_ok( count( $codes ) >= 249, 'at least 249 territories' );
foreach ( $codes as $code ) {
	$data = Countries::get( $code );
	$bad  = array();

	if ( array_diff( $data['required'], $data['format'] ) ) {
		$bad[] = 'required outside format';
	}
	if ( 'country' !== $data['format'][0] ) {
		$bad[] = 'country not first';
	}
	$example = $data['postcode']['example'];
	if ( '' !== $example && '' === Countries::postcode( $code, $example ) ) {
		$bad[] = "postcode $example";
	}
	$e164 = Phone::e164( $data['phone_example'], $code );
	if ( ! in_array( $code, Phone::countries_of( $e164 ), true ) ) {
		$bad[] = "phone {$data['phone_example']} => $e164";
	}
	if ( Phone::e164( '+' . $data['phone'] . ' ' . $data['phone_example'], '' ) !== $e164 ) {
		$bad[] = 'phone with prefix differs';
	}
	if ( $data['phone_max'] + strlen( $data['phone'] ) > 15 || $data['phone_min'] > $data['phone_max'] ) {
		$bad[] = 'phone lengths';
	}
	if ( Countries::name( $code, 'en_US' ) === $code ) {
		$bad[] = 'no name';
	}
	liberonda_forms_eq( array(), $bad, "data of $code" );
}

// Names and fallback.
liberonda_forms_eq( 'Italia', Countries::name( 'IT', 'it_IT' ), 'Italian name' );
liberonda_forms_eq( 'Germania', Countries::name( 'DE', 'it_CH' ), 'base language' );
liberonda_forms_eq( 'Deutschland', Countries::name( 'DE', 'de_DE_formal' ), 'formal locale' );
liberonda_forms_eq( 'Germany', Countries::name( 'DE', 'xx_XX' ), 'English fallback' );
liberonda_forms_eq( 'Germany', Countries::name( 'DE', '../../x' ), 'hostile locale' );
liberonda_forms_eq( 'ZZ', Countries::name( 'ZZ', 'en_US' ), 'unknown code' );
$all = Countries::all( 'it_IT' );
liberonda_forms_eq( count( $codes ), count( $all ), 'all countries' );
$names = array_values( $all );
liberonda_forms_ok( array_search( 'Albania', $names, true ) < array_search( 'Zimbabwe', $names, true ), 'sorted' );
liberonda_forms_ok( array_search( 'Åland', Countries::all( 'en_US' ), true ) !== false || in_array( 'Åland Islands', Countries::all( 'en_US' ), true ), 'Aland there' );
liberonda_forms_eq( array(), Countries::get( 'ZZ' ), 'unknown is empty' );
liberonda_forms_eq( array(), Countries::get( '../x' ), 'path is empty' );
liberonda_forms_ok( ! Countries::exists( array( 'IT' ) ), 'array is no country' );

// States.
liberonda_forms_eq( 'MI', Countries::find_state( 'IT', 'milano' ), 'province by name' );
liberonda_forms_eq( 'CA', Countries::find_state( 'US', ' ca ' ), 'state by code' );
liberonda_forms_eq( 'CA', Countries::find_state( 'US', 'California' ), 'state by name' );
liberonda_forms_eq( '', Countries::find_state( 'US', 'Narnia' ), 'unknown state' );
// I1: states as people say them.
foreach ( array(
	array( 'EG', 'Cairo', 'القاهرة' ),
	array( 'EG', 'cairo governorate', 'القاهرة' ),
	array( 'CN', 'Beijing', '北京市' ),
	array( 'CN', '北京', '北京市' ),
	array( 'CN', '广东', '广东省' ),
	array( 'CN', 'Guangdong Province', '广东省' ),
	array( 'JP', '東京', '東京都' ),
	array( 'IT', 'Provincia di Milano', 'MI' ),
	array( 'IT', 'forli cesena', 'FC' ),
	array( 'US', 'State of New York', 'NY' ),
	array( 'US', 'Washington', 'WA' ),
) as $row ) {
	liberonda_forms_eq( $row[2], Countries::find_state( $row[0], $row[1] ), "{$row[0]} knows {$row[1]}" );
}
liberonda_forms_eq( '東京都', Countries::find_state( 'JP', 'Tokyo' ), 'Latin name' );
liberonda_forms_eq( 'Tokyo', Countries::states( 'JP', 'it_IT' )['東京都'], 'Latin for others' );
liberonda_forms_eq( '東京都', Countries::states( 'JP', 'ja' )['東京都'], 'local for locals' );

// Postcodes: valid, invalid.
$postcodes = array(
	'IT' => array( '20121', '2012' ),
	'DE' => array( '10115', '1011' ),
	'FR' => array( '75008', '7500A' ),
	'ES' => array( '28013', '280' ),
	'PT' => array( '1100-148', '11001' ),
	'GB' => array( 'SW1A 1AA', '12345' ),
	'IE' => array( 'D02 X285', '1' ),
	'NL' => array( '1012 JS', '1012' ),
	'BE' => array( '1000', '10000' ),
	'CH' => array( '8001', '800' ),
	'AT' => array( '1010', '10100' ),
	'PL' => array( '00-950', '0095' ),
	'SE' => array( '114 55', '1145' ),
	'NO' => array( '0150', '150' ),
	'DK' => array( '2100', '21000' ),
	'FI' => array( '00100', '0010' ),
	'GR' => array( '105 57', '1055' ),
	'CZ' => array( '110 00', '1100' ),
	'RO' => array( '010011', '01001' ),
	'RU' => array( '101000', '10100' ),
	'TR' => array( '34000', '3400' ),
	'US' => array( '94103', '9410' ),
	'CA' => array( 'K1A 0B1', '12345' ),
	'MX' => array( '06000', '600' ),
	'BR' => array( '01310-100', '1310' ),
	'AR' => array( 'C1425CLA', 'AB' ),
	'CL' => array( '8320000', '832' ),
	'CO' => array( '110111', '11011' ),
	'PE' => array( '15001', '150' ),
	'UY' => array( '11000', '110' ),
	'ZA' => array( '0001', '001' ),
	'EG' => array( '11511', '115' ),
	'MA' => array( '10000', '1000' ),
	'NG' => array( '100001', '1000' ),
	'KE' => array( '00100', '001' ),
	'TN' => array( '1000', '100' ),
	'IN' => array( '110034', '1100' ),
	'CN' => array( '100000', '10000' ),
	'JP' => array( '100-0001', '1000' ),
	'KR' => array( '06236', '0623' ),
	'IL' => array( '9614303', '96' ),
	'SA' => array( '11564', '11' ),
	'TH' => array( '10110', '1011' ),
	'VN' => array( '700000', '7000' ),
	'ID' => array( '10110', '1011' ),
	'PH' => array( '1000', '100' ),
	'SG' => array( '238801', '2388' ),
	'AU' => array( '2000', '200' ),
	'NZ' => array( '6011', '601' ),
	'PG' => array( '111', '11' ),
);
liberonda_forms_ok( count( $postcodes ) >= 40, '40 countries of postcodes' );
foreach ( $postcodes as $code => $pair ) {
	liberonda_forms_ok( '' !== Countries::postcode( $code, $pair[0] ), "$code accepts {$pair[0]}" );
	liberonda_forms_eq( '', Countries::postcode( $code, $pair[1] ), "$code refuses {$pair[1]}" );
}
liberonda_forms_eq( 'K1A 0B1', Countries::postcode( 'CA', 'k1a0b1' ), 'space and case forgiven' );
// C4, C5, ZIP+4.
foreach ( array(
	array( 'LV', '1050', 'LV-1050' ),
	array( 'LV', 'lv 1050', 'LV-1050' ),
	array( 'LV', 'LV-1050', 'LV-1050' ),
	array( 'AD', '500', 'AD500' ),
	array( 'BB', '23026', 'BB23026' ),
	array( 'KY', '1-1100', 'KY1-1100' ),
	array( 'KY', '11100', 'KY1-1100' ),
	array( 'VC', '0100', 'VC0100' ),
	array( 'VG', '1110', 'VG1110' ),
	array( 'AR', '5000', '5000' ),
	array( 'AR', 'c1425', 'C1425' ),
	array( 'AR', 'C1425CLA', 'C1425CLA' ),
	array( 'US', '941031234', '94103-1234' ),
	array( 'US', '94103 1234', '94103 1234' ),
) as $row ) {
	liberonda_forms_eq( $row[2], Countries::postcode( $row[0], $row[1] ), "{$row[0]} writes {$row[1]}" );
}
liberonda_forms_eq( '', Countries::postcode( 'LV', '105' ), 'still refuses a short one' );
liberonda_forms_eq( '00-950', Countries::postcode( 'PL', '00950' ), 'dash added' );
liberonda_forms_eq( '1100-148', Countries::postcode( 'PT', '1100 148' ), 'space for dash' );
liberonda_forms_eq( '', Countries::postcode( 'IT', str_repeat( '1', 100 ) ), 'huge postcode' );

// Telephones: country, as typed, E.164, a wrong one.
$phones = array(
	array( 'IT', '333 123 4567', '+393331234567', '33' ),
	array( 'IT', '06 6982', '+39066982', '06' ),
	array( 'VA', '06 698 12345', '+390669812345', '1' ),
	array( 'SM', '0549 882555', '+3780549882555', '12' ),
	array( 'DE', '0151 23456789', '+4915123456789', '01' ),
	array( 'FR', '06.12.34.56.78', '+33612345678', '06 12' ),
	array( 'ES', '612-345-678', '+34612345678', '6123' ),
	array( 'PT', '912 345 678', '+351912345678', '9123' ),
	array( 'GB', '(020) 7946 0958', '+442079460958', '0207' ),
	array( 'IE', '085 012 3456', '+353850123456', '085' ),
	array( 'NL', '06 12345678', '+31612345678', '0612' ),
	array( 'BE', '0470 12 34 56', '+32470123456', '047' ),
	array( 'CH', '078 123 45 67', '+41781234567', '078' ),
	array( 'AT', '0664 1234567', '+436641234567', '01' ),
	array( 'PL', '512 345 678', '+48512345678', '5123' ),
	array( 'SE', '070-123 45 67', '+46701234567', '070' ),
	array( 'NO', '406 12 345', '+4740612345', '4061' ),
	array( 'DK', '32 12 34 56', '+4532123456', '3212' ),
	array( 'GR', '691 234 5678', '+306912345678', '691' ),
	array( 'HU', '06 20 123 4567', '+36201234567', '0620' ),
	array( 'LT', '8 612 34567', '+37061234567', '861' ),
	array( 'RU', '8 (912) 345-67-89', '+79123456789', '8912' ),
	array( 'RU', '800 555 35 35', '+78005553535', '800' ),
	array( 'KZ', '8 771 234 5678', '+77712345678', '877' ),
	array( 'UA', '050 123 4567', '+380501234567', '050' ),
	array( 'TR', '0501 234 56 78', '+905012345678', '050' ),
	array( 'US', '1 (201) 555-0123', '+12015550123', '555-0123' ),
	array( 'CA', '506 234 5678', '+15062345678', '506' ),
	array( 'DO', '809-234-5678', '+18092345678', '809' ),
	array( 'MX', '222 123 4567', '+522221234567', '222' ),
	array( 'BR', '(11) 96123-4567', '+5511961234567', '961' ),
	array( 'AR', '011 2345-6789', '+541123456789', '234' ),
	array( 'CL', '9 6123 4567', '+56961234567', '961' ),
	array( 'CO', '321 1234567', '+573211234567', '321' ),
	array( 'PE', '912 345 678', '+51912345678', '912' ),
	array( 'EG', '0100 123 4567', '+201001234567', '010' ),
	array( 'MA', '0650-123456', '+212650123456', '065' ),
	array( 'NG', '0802 123 4567', '+2348021234567', '080' ),
	array( 'KE', '0712 123456', '+254712123456', '071' ),
	array( 'ZA', '071 123 4567', '+27711234567', '071' ),
	array( 'CI', '01 23 45 67 89', '+2250123456789', '0123' ),
	array( 'SN', '70 123 45 67', '+221701234567', '7012' ),
	array( 'ET', '091 123 4567', '+251911234567', '091' ),
	array( 'IN', '081234 56789', '+918123456789', '812' ),
	array( 'CN', '131 2345 6789', '+8613123456789', '131' ),
	array( 'JP', '090-1234-5678', '+819012345678', '090' ),
	array( 'KR', '010-2345-6789', '+821023456789', '010' ),
	array( 'IL', '050-234-5678', '+972502345678', '050' ),
	array( 'SA', '051 234 5678', '+966512345678', '051' ),
	array( 'AE', '050 123 4567', '+971501234567', '05' ),
	array( 'TH', '081 234 5678', '+66812345678', '081' ),
	array( 'SG', '8123 4567', '+6581234567', '8123' ),
	array( 'AU', '0412 345 678', '+61412345678', '041' ),
	array( 'NZ', '021 123 4567', '+64211234567', '021' ),
	array( 'FJ', '701 2345', '+6797012345', '701' ),
);
liberonda_forms_ok( count( array_unique( array_column( $phones, 0 ) ) ) >= 40, '40 countries of telephones' );
foreach ( $phones as $row ) {
	list( $code, $typed, $e164, $wrong ) = $row;
	liberonda_forms_eq( $e164, Phone::e164( $typed, $code ), "$code reads $typed" );
	liberonda_forms_ok( in_array( $code, Phone::countries_of( $e164 ), true ), "$code accepts $e164" );
	liberonda_forms_ok( ! in_array( $code, Phone::countries_of( Phone::e164( $wrong, $code ) ), true ), "$code refuses $wrong" );
}
// The same cases hold the script of the field: tests/e2e/phone.test.mjs.
$vectors = json_decode( file_get_contents( __DIR__ . '/../vectors/phone.json' ), true );
liberonda_forms_eq( array(), array_diff( array_keys( Countries::index() ), array_keys( $vectors ) ), 'every country has cases' );
foreach ( $vectors as $code => $cases ) {
	$bad = array();
	foreach ( $cases as $typed => $expected ) {
		if ( Phone::e164( (string) $typed, $code ) !== $expected ) {
			$bad[] = $typed;
		}
	}
	liberonda_forms_eq( array(), $bad, "shared cases of $code" );
}
// The script carries the rules of its own: the table and the usual numbers are those of the server.
$script = file_get_contents( LIBERONDA_FORMS_PATH . 'assets/public/phone.js' );
$table  = array();
foreach ( array_keys( Countries::index() ) as $code ) {
	$rule    = Countries::get( $code );
	$table[] = $code . implode( ',', array( $rule['phone'], $rule['phone_min'], $rule['phone_max'], $rule['phone_usual'], $rule['phone_trunk'], strlen( $rule['phone_example'] ) ) );
}
liberonda_forms_ok( false !== strpos( $script, "const COUNTRIES = '" . implode( ' ', $table ) . "';" ), 'the table of the script is current' );
liberonda_forms_ok( false !== strpos( $script, "const MAIN = [ '" . implode( "', '", Phone::MAIN ) . "' ];" ), 'so are the main countries' );
foreach ( Phone::USUAL as $code => $pattern ) {
	liberonda_forms_ok( false !== strpos( $script, "\t\t$code: '" . str_replace( '\\', '\\\\', $pattern ) . "',\n" ), "and the usual numbers of $code" );
}
liberonda_forms_eq( '+442079460958', Phone::e164( '+44 (0) 20 7946 0958', '' ), 'bracketed zero' );
liberonda_forms_eq( '+390669812345', Phone::e164( '+39 (0)6 698 12345', '' ), 'bracketed zero kept in Italy' );
liberonda_forms_eq( '+393331234567', Phone::e164( '0039 333 1234567', '' ), '00 prefix' );
liberonda_forms_eq( '+12015550123', Phone::e164( '+1 201.555.0123', 'IT' ), 'prefix wins over the country' );
liberonda_forms_eq( 'call me', Phone::e164( 'call me', 'IT' ), 'words stay' );
liberonda_forms_eq( '333', Phone::e164( '333', '' ), 'no country stays' );
liberonda_forms_eq( 'US', Phone::countries_of( '+12015550123' )[0], 'main country of a shared code' );
liberonda_forms_eq( 'IT', Phone::countries_of( '+393331234567' )[0], 'Italy before the Vatican' );
liberonda_forms_eq( array(), Phone::countries_of( '+999999999' ), 'no such prefix' );
liberonda_forms_eq( array(), Phone::countries_of( '+4912345678901234567' ), 'too long' );

// C3: a real number is never refused. Fixed and mobile numbers of every length.
$real = array(
	'DE' => array( '030 1234', '030 12345678', '0151 23456789', '0151 234567890' ),
	'IL' => array( '02-234-5678', '050-234-5678', '077-234-5678' ),
	'IR' => array( '021 2345 6789', '0912 345 6789', '021 23456' ),
	'IT' => array( '06 1234', '333 123 4567', '333123456789' ),
	'KR' => array( '02-234-5678', '010-2345-6789', '070-2345-6789' ),
	'PH' => array( '02 8234 5678', '0905 234 5678', '032 234 5678' ),
	'PL' => array( '22 234 56 78', '512 345 678', '800 234 567' ),
	'RO' => array( '021 234 5678', '0712 345 678', '0800 234 567' ),
	'SK' => array( '02/2345 6789', '0912 345 678', '041 234 567' ),
	'SO' => array( '5 234567', '61 2345678', '90 7234567' ),
	'WS' => array( '22345', '72 34567', '7234567' ),
	'XK' => array( '038 234 567', '044 234 567', '0290 234 567' ),
	'ZA' => array( '011 234 5678', '071 234 5678', '0860 234 567' ),
	'ZW' => array( '024 2234567', '071 234 5678', '020 23456' ),
	'TW' => array( '02 2345 6789', '0912 345 678', '037 234567' ),
	'RW' => array( '06 234567', '078 234 5678', '0252 234 567' ),
	'KI' => array( '0 72345', '73012345' ),
	'LI' => array( '234 56 78', '660 234 567' ),
	'MH' => array( '1 235 4567', '235 4567' ),
);
foreach ( $real as $code => $numbers ) {
	foreach ( $numbers as $typed ) {
		$e164 = Phone::e164( $typed, $code );
		liberonda_forms_ok( in_array( $code, Phone::countries_of( $e164 ), true ), "$code accepts $typed ($e164)" );
	}
}
foreach ( array(
	array( 'AR', '011 15-2345-6789', '+5491123456789' ),
	array( 'AR', '0351 15-234-5678', '+5493512345678' ),
	array( 'AR', '02944 15-23-4567', '+5492944234567' ),
	array( 'AR', '+54 11 15 2345 6789', '+5491123456789' ),
	array( 'AR', '+54 9 11 2345 6789', '+5491123456789' ),
	array( 'AR', '011 2345-6789', '+541123456789' ),
	array( 'BY', '8 029 234-56-78', '+375292345678' ),
	array( 'BY', '+375 8 029 234 56 78', '+375292345678' ),
	array( 'BY', '+375 29 234 56 78', '+375292345678' ),
	array( 'BY', '8 0162 23 45 67', '+375162234567' ),
	array( 'BY', '8 800 234 5678', '+3758002345678' ),
	array( 'GA', '074 23 45 67', '+24174234567' ),
	array( 'GA', '074 59 60 00', '+24174596000' ),
	array( 'GA', '06 03 12 34', '+24106031234' ),
	array( 'GA', '+241 06 03 12 34', '+24106031234' ),
	array( 'GA', '+241 074 59 60 00', '+24174596000' ),
	array( 'RW', '06 234567', '+25006234567' ),
	array( 'RW', '+250 06 234567', '+25006234567' ),
	array( 'RW', '078 234 5678', '+250782345678' ),
	array( 'KI', '072345', '+68672345' ),
	array( 'LI', '0 660 234 567', '+423660234567' ),
	array( 'MH', '1 235 4567', '+6922354567' ),
	array( 'LT', '0 612 34567', '+37061234567' ),
	array( 'LT', '8 612 34567', '+37061234567' ),
	array( 'LT', '+370 8 612 34567', '+37061234567' ),
	array( 'MX', '+52 1 55 2345 6789', '+525523456789' ),
	array( 'MX', '044 55 2345 6789', '+525523456789' ),
	array( 'MX', '045 55 2345 6789', '+525523456789' ),
	array( 'MX', '01 55 2345 6789', '+525523456789' ),
	array( 'RU', '+7 8 912 345 67 89', '+79123456789' ),
	array( 'RU', '+7 800 234 56 78', '+78002345678' ),
	array( 'HU', '+36 06 20 234 5678', '+36202345678' ),
	array( 'GB', '+44 (0)20 7946 0958', '+442079460958' ),
	array( 'US', '011 44 20 7946 0958', '+442079460958' ),
	array( 'CA', '011-39-06-1234-5678', '+390612345678' ),
	array( 'IT', '(+39) 06 1234 5678', '+390612345678' ),
	array( 'IT', '(0039) 06 1234 5678', '+390612345678' ),
	array( 'IT', "06\xe2\x80\x931234.56/78", '+390612345678' ),
) as $row ) {
	liberonda_forms_eq( $row[2], Phone::e164( $row[1], $row[0] ), "{$row[0]} reads {$row[1]}" );
}

// The filter corrects a country.
$fix = static function ( $data, $code ) {
	if ( 'DK' === $code ) {
		$data['phone_max'] = 13;
	}
	return $data;
};
add_filter( 'liberonda_forms_country', $fix, 10, 2 );
liberonda_forms_eq( 13, Countries::get( 'DK' )['phone_max'], 'filtered' );
liberonda_forms_ok( in_array( 'DK', Phone::countries_of( '+451234567890123' ), true ), 'filter used by the check' );
remove_filter( 'liberonda_forms_country', $fix, 10 );

// What the browser gets, and the route.
Countries::init();
$browser = Countries::for_browser( array( 'IT', 'ZZ' ), 'it_IT' );
liberonda_forms_eq( array( 'IT' ), array_keys( $browser ), 'known only' );
liberonda_forms_eq( 'Italia', $browser['IT']['name'], 'name for browser' );
liberonda_forms_eq( array( 'AG', 'Agrigento' ), $browser['IT']['states'][0], 'state pairs' );
do_action( 'rest_api_init', rest_get_server() );
list( $status, $data ) = liberonda_forms_rest( 'GET', '/country/de' );
liberonda_forms_eq( 200, $status, 'route answers' );
liberonda_forms_eq( 'DE', isset( $data['code'] ) ? $data['code'] : '', 'route code' );
$response = rest_do_request( new WP_REST_Request( 'GET', '/liberonda-forms/v1/country/IT' ) );
liberonda_forms_eq( 'public, max-age=86400', $response->get_headers()['Cache-Control'], 'cacheable' );
list( $status ) = liberonda_forms_rest( 'GET', '/country/ZZ' );
liberonda_forms_eq( 404, $status, 'unknown country' );

$size = 0;
foreach ( array_merge( glob( WP_PLUGIN_DIR . '/liberonda-forms/includes/data/countries/*.php' ), glob( WP_PLUGIN_DIR . '/liberonda-forms/includes/data/countries/names/*.php' ) ) as $file ) {
	$size += filesize( $file );
}
liberonda_forms_ok( $size > 0 && $size < 2 * MB_IN_BYTES, "data under 2 MB ($size)" );

/* N8: names, short forms, apostrophes and country prefixes. */
foreach ( array(
	'IT' => array( "Valle d'Aosta" => 'AO', 'Vallée d’Aoste' => 'AO', 'Aoste' => 'AO', 'Bozen' => 'BZ', 'Südtirol' => 'BZ', 'Alto Adige' => 'BZ', 'Trient' => 'TN', 'Monza e della Brianza' => 'MB', 'Reggio nell’Emilia' => 'RE', 'Reggio di Calabria' => 'RC', 'Massa e Carrara' => 'MS', 'L’Aquila' => 'AQ', 'l`aquila' => 'AQ', 'Verbania' => 'VB' ),
	'ES' => array( 'Bizkaia' => 'BI', 'Gipuzkoa' => 'SS', 'A Coruña' => 'C', 'Coruña' => 'C', 'Araba' => 'VI', 'Alacant' => 'A', 'Castelló' => 'CS', 'València' => 'V', 'Illes Balears' => 'PM', 'Baleares' => 'PM', 'Nafarroa' => 'NA', 'Lleida' => 'L', 'Gerona' => 'GI', 'Orense' => 'OR', 'Asturies' => 'O' ),
	'US' => array( 'Washington DC' => 'DC', 'Washington, D.C.' => 'DC', 'D.C.' => 'DC', 'N.Y.' => 'NY', 'Washington' => 'WA', 'Calif.' => 'CA', 'Mass' => 'MA', 'Penn.' => 'PA' ),
	'CA' => array( 'PEI' => 'PE', 'P.E.I.' => 'PE', 'B.C.' => 'BC', 'Colombie-Britannique' => 'BC', 'Nouveau-Brunswick' => 'NB', 'Nouvelle-Écosse' => 'NS', 'Terre-Neuve-et-Labrador' => 'NL', 'Newfoundland' => 'NL', 'Île-du-Prince-Édouard' => 'PE', 'Territoires du Nord-Ouest' => 'NT', 'NWT' => 'NT', 'Ont.' => 'ON', 'Sask' => 'SK' ),
	'MX' => array( 'DF' => 'CDMX', 'Distrito Federal' => 'CDMX', 'Mexico City' => 'CDMX', 'Edomex' => 'Méx.', 'Coahuila' => 'Coah.' ),
	'IE' => array( 'Cork' => 'Co. Cork', 'County Cork' => 'Co. Cork' ),
	'IN' => array( 'Orissa' => 'Odisha', 'Pondicherry' => 'Puducherry', 'New Delhi' => 'Delhi' ),
	'CL' => array( 'O’Higgins' => "O'Higgins" ),
) as $code => $cases ) {
	foreach ( $cases as $typed => $want ) {
		liberonda_forms_eq( $want, Liberonda\Forms\Countries::find_state( $code, $typed ), "$code $typed" );
	}
}
foreach ( Liberonda\Forms\Countries::ALIASES as $code => $list ) {
	foreach ( $list as $alias => $key ) {
		liberonda_forms_eq( (string) $key, Liberonda\Forms\Countries::find_state( $code, $alias ), "alias $code $alias" );
	}
}
foreach ( array(
	array( 'DE', 'D-10115', '10115' ),
	array( 'DE', 'DE 10115', '10115' ),
	array( 'CH', 'CH-8001', '8001' ),
	array( 'FR', 'F-75008', '75008' ),
	array( 'IT', 'I-00100', '00100' ),
	array( 'IT', 'it00100', '00100' ),
	array( 'AT', 'A-1010', '1010' ),
	array( 'NL', 'NL-1234AB', '1234 AB' ),
	array( 'JP', "154\u{2212}0023", '154-0023' ),
	array( 'JP', "〒１５４ー００２３", '154-0023' ),
	array( 'LV', 'LV-1073', 'LV-1073' ),
	array( 'DE', 'F-10115', '' ),
) as $case ) {
	liberonda_forms_eq( $case[2], Liberonda\Forms\Countries::postcode( $case[0], $case[1] ), $case[0] . ' ' . $case[1] );
}

liberonda_forms_done();
