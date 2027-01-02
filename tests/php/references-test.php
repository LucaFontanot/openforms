<?php
/**
 * The document of tests/vectors/references.json holds every setting there is, and names a field
 * wherever one can be named. references.test.mjs then renames and removes that field in the editor.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Form_Check;
use Liberonda\Forms\Schema;

$sample = json_decode( file_get_contents( __DIR__ . '/../vectors/references.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
$clean  = json_decode( wp_json_encode( Schema::sanitize( $sample['doc'] ) ), true );

// Names of the settings, whatever their place in a list. Names a service, a language or a field gives are left out.
$names = static function ( $value, $path = '' ) use ( &$names ) {
	$out = array();
	if ( ! is_array( $value ) || preg_match( '/^\.(design|translations|translation_sources|fields)\b|\.(values|custom)$/', $path ) ) {
		return $out;
	}
	foreach ( $value as $key => $item ) {
		$at         = $path . '.' . ( is_int( $key ) ? '*' : $key );
		$out[ $at ] = true;
		$out       += $names( $item, $at );
	}
	return $out;
};
$new = array_keys( array_diff_key( $names( $clean ), $names( $sample['doc'] ) ) );
liberonda_forms_eq( array(), $new, 'settings that tests/vectors/references.json lacks: add them, with "zz_target" where they name a field' );
liberonda_forms_eq( substr_count( wp_json_encode( $sample['doc'] ), 'zz_target' ), substr_count( wp_json_encode( $clean ), 'zz_target' ), 'the sample is a clean document' );

$settings = array();
foreach ( Liberonda\Forms\Api\Fields::types() as $type ) {
	$doc       = Schema::sanitize( array( 'fields' => array( array( 'type' => $type['type'], 'label' => 'x' ) ) ) );
	$settings += array_fill_keys( array_keys( $doc['fields'][0] ), true );
}
$new = array_values( array_diff( array_keys( $settings ), $sample['field_settings'] ) );
liberonda_forms_eq( array(), $new, 'settings of fields that the list lacks: add them; one that names a field ends in "_field" and goes in the document too' );

// The server warns about what names no field.
$places = static function ( array $doc ) {
	$out = array();
	foreach ( Form_Check::issues( Schema::sanitize( $doc ) ) as $issue ) {
		if ( 'missing_tag' === $issue['code'] ) {
			$out[] = $issue['where'];
		}
	}
	return $out;
};
$form = array(
	'fields'       => array( array( 'type' => 'email', 'key' => 'mail', 'label' => 'E-mail' ) ),
	'settings'     => array(
		'optin'    => array( 'enabled' => true, 'field' => 'gone' ),
		'calendar' => array( 'enabled' => true, 'title' => '{field:gone}' ),
	),
	'integrations' => array( 'mailchimp' => array( 'enabled' => true, 'feeds' => array( array( 'action' => 'subscribe', 'values' => array( 'email' => '{field:gone}' ) ) ) ) ),
);
$found = $places( $form );
foreach ( array( 'settings.optin', 'settings.calendar', 'integration.mailchimp' ) as $where ) {
	liberonda_forms_ok( in_array( $where, $found, true ), "a field that is gone is named in $where" );
}
liberonda_forms_eq( array(), $places( json_decode( str_replace( 'gone', 'mail', wp_json_encode( $form ) ), true ) ), 'nothing to say when the field is there' );
$form['settings']['optin']['enabled'] = false;
liberonda_forms_ok( ! in_array( 'settings.optin', $places( $form ), true ), 'a question that is off is not checked' );

liberonda_forms_done();
