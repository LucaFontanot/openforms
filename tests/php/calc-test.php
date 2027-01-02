<?php
/**
 * Calculations: the vectors shared with the script, mistakes, order, totals, numbers, storing.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Calculations;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Formula;
use Liberonda\Forms\Formula_Parser;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Submission;

add_filter( 'liberonda_forms_send_after_response', '__return_false' );

$vectors = json_decode( file_get_contents( __DIR__ . '/../vectors/calc.json' ), true );
liberonda_forms_ok( is_array( $vectors ) && count( $vectors ) >= 60, 'at least 60 vectors' );
foreach ( (array) $vectors as $v ) {
	$read = Formula_Parser::read( $v['formula'] );
	if ( isset( $v['error'] ) ) {
		liberonda_forms_eq( $v['error'], $read['error'] ? $read['error']['code'] : '', 'mistake: ' . $v['name'] );
		liberonda_forms_ok( $read['error'] && '' !== Formula_Parser::message( $read['error'] ), 'said in words: ' . $v['name'] );
		continue;
	}
	liberonda_forms_eq( wp_json_encode( $v['tree'] ), wp_json_encode( $read['tree'] ), 'tree: ' . $v['name'] );
	$look = static function ( $key, $part ) use ( $v ) {
		return Calculations::operand( isset( $v['fields'][ $key ] ) ? $v['fields'][ $key ] : array( 'type' => 'text' ), isset( $v['values'][ $key ] ) ? $v['values'][ $key ] : '', $part );
	};
	liberonda_forms_eq( $v['expected'], Formula::result( $read['tree'], $look, $v['today'], $v['decimals'] ), $v['name'] );
}

// Nothing of a formula is ever run.
foreach ( array( 'phpinfo()', 'system( "id" )', '{a}; exit', '$x', '`id`', '__halt_compiler()' ) as $evil ) {
	liberonda_forms_ok( null !== Formula_Parser::read( $evil )['error'], 'refused: ' . $evil );
}
liberonda_forms_eq( 'deep', Formula_Parser::read( str_repeat( '(', 200 ) . '1' . str_repeat( ')', 200 ) )['error']['code'], 'too many brackets' );
liberonda_forms_eq( 'long', Formula_Parser::read( str_repeat( '1+', 4000 ) . '1' )['error']['code'], 'too long' );

/** A form that sells. */
function calc_doc( array $more = array() ) {
	return array(
		'title'    => 'Calc test',
		'language' => 'en_US',
		'fields'   => array_merge(
			array(
				array( 'key' => 'chair', 'type' => 'product', 'label' => 'Chair', 'price' => '49.90', 'currency' => 'EUR', 'sold' => 'many' ),
				array(
					'key'     => 'extras',
					'type'    => 'checkboxes',
					'label'   => 'Extras',
					'options' => array(
						array( 'label' => 'Cushion', 'value' => 'cushion', 'amount' => '10' ),
						array( 'label' => 'Paint', 'value' => 'paint', 'amount' => '5.5' ),
					),
				),
				// Written before what it needs: the order is found, not given.
				array( 'key' => 'total', 'type' => 'calculation', 'label' => 'Total', 'formula' => '{net} * 1.22', 'format' => 'currency', 'currency' => 'EUR', 'total' => true ),
				array( 'key' => 'net', 'type' => 'calculation', 'label' => 'Net', 'formula' => '{chair} + {extras}', 'hide' => true ),
			),
			$more
		),
	);
}

$doc    = Schema::sanitize( calc_doc() );
$values = array( 'chair' => '2', 'extras' => array( 'cushion', 'paint' ), 'total' => '1', 'net' => '1' );
$found  = Calculations::resolve( $doc, $values )[0];
liberonda_forms_eq( '115.30', $found['net'], 'net' );
liberonda_forms_eq( '140.67', $found['total'], 'total of another total' );
liberonda_forms_eq( array( 'net', 'total' ), Calculations::order( $doc )['order'], 'in the order they need' );
$bill = Calculations::totals( $doc, $found );
liberonda_forms_eq( 'EUR', $bill['currency'], 'currency' );
liberonda_forms_eq( '140.67', $bill['total'], 'the field marked as total' );
liberonda_forms_eq( array( '99.80', '10.00', '5.50' ), array_column( $bill['items'], 'amount' ), 'a line for each thing' );
liberonda_forms_eq( array( '2', '1', '1' ), array_column( $bill['items'], 'quantity' ), 'quantities' );
liberonda_forms_eq( array(), Calculations::issues( $doc ), 'nothing wrong' );

// Mistakes the panel tells before publishing.
$codes = static function ( array $more ) {
	return array_values( array_unique( array_column( Calculations::issues( Schema::sanitize( calc_doc( $more ) ) ), 'code' ) ) );
};
$calc  = static function ( $key, $formula, array $more = array() ) {
	return array( 'key' => $key, 'type' => 'calculation', 'formula' => $formula ) + $more;
};
liberonda_forms_eq( array( 'circular_formula' ), $codes( array( $calc( 'a', '{b} + 1' ), $calc( 'b', '{a} + 1' ) ) ), 'a circle' );
liberonda_forms_eq( array( 'circular_formula' ), $codes( array( $calc( 'a', '{a} + 1' ) ) ), 'itself' );
liberonda_forms_eq( array( 'missing_field' ), $codes( array( $calc( 'a', '{ghost}' ) ) ), 'a field that is not there' );
liberonda_forms_eq( array( 'bad_formula' ), $codes( array( $calc( 'a', '2 +' ) ) ), 'half a formula' );
liberonda_forms_eq( array( 'two_totals' ), $codes( array( $calc( 'a', '1', array( 'total' => true ) ) ) ), 'two totals' );
liberonda_forms_eq( array( 'reads_sensitive' ), $codes( array( array( 'key' => 's', 'type' => 'number', 'sensitive' => true ), $calc( 'a', '{s} * 2' ) ) ), 'tells of a sensitive answer' );
liberonda_forms_ok( in_array( 'missing_field', array_column( Forms::check( Schema::sanitize( calc_doc( array( $calc( 'a', '{ghost}' ) ) ) ) ), 'code' ), true ), 'the check of a form has them' );

// The server keeps its own number, and gives the progressive one.
$id   = liberonda_forms_make( calc_doc( array( array( 'key' => 'number', 'type' => 'serial', 'label' => 'Order', 'prefix' => 'ORD-', 'padding' => 4, 'start_at' => 7 ) ) ), true );
$send = static function ( $chairs ) use ( $id ) {
	$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE '%transient%liberonda_forms\\_r\\_%'" ); // phpcs:ignore
	wp_cache_flush();
	$post = array(
		'liberonda_forms_form'    => (string) $id,
		'liberonda_forms_token'   => Submission::token( $id ),
		'liberonda_forms_signals' => wp_json_encode( array( 'webdriver' => false, 'keys' => 20, 'pointer' => 3, 'paste' => 0, 'ms' => 9000 ) ),
		'liberonda_forms'         => array( 'chair' => $chairs, 'extras' => array( 'paint' ), 'total' => '0.01', 'net' => '0.01', 'number' => 'ORD-9999' ),
	);
	$done = Submission::process( $id, $post, array( 'js' => true, 'ip' => wp_rand( 11, 99 ) . '.4.5.' . wp_rand( 1, 250 ), 'user_agent' => 'test', 'source_url' => home_url( '/' ), 'user_id' => 0 ) );
	$list = Entries::query( array( 'form' => $id, 'status' => 'all', 'per_page' => 1 ) );
	return array( $done, $list['items'] ? $list['items'][0] : null );
};
list( $done, $entry ) = $send( '1' );
liberonda_forms_eq( 'ok', $done['status'], 'sent' );
liberonda_forms_eq( '55.40', $entry['data']['net'], 'the number of the visitor is not kept' );
liberonda_forms_eq( '67.59', $entry['data']['total'], 'nor the total' );
liberonda_forms_eq( 'ORD-0007', $entry['data']['number'], 'first number' );
list( , $entry ) = $send( '3' );
liberonda_forms_eq( 'ORD-0008', $entry['data']['number'], 'next number' );
Entries::update_values( $entry['id'], array( 'chair' => '4', 'number' => 'ORD-1' ) );
$entry = Entries::get( $entry['id'] );
liberonda_forms_eq( '205.10', $entry['data']['net'], 'worked out again after a correction' );
liberonda_forms_eq( 'ORD-0008', $entry['data']['number'], 'the number stays' );

// The panel tries a formula.
wp_set_current_user( 0 );
liberonda_forms_eq( 401, liberonda_forms_rest( 'POST', '/admin/formula', array( 'key' => 'net' ) )[0], 'not for visitors' );
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
list( $status, $tried ) = liberonda_forms_rest( 'POST', '/admin/formula', array( 'fields' => $doc['fields'], 'key' => 'total', 'values' => array( 'chair' => '1' ) ) );
liberonda_forms_eq( 200, $status, 'tried' );
liberonda_forms_eq( '60.88', $tried['result'], 'result' );
liberonda_forms_ok( false !== strpos( $tried['shown'], '60' ) && '60.88' !== $tried['shown'], 'shown as money' );
$wrong                 = $doc['fields'];
$wrong[2]['formula']   = '2 + )';
list( , $tried )       = liberonda_forms_rest( 'POST', '/admin/formula', array( 'fields' => $wrong, 'key' => 'total' ) );
liberonda_forms_ok( '' !== $tried['error'] && 4 === $tried['at'], 'the mistake and where it is' );

Forms::delete( $id );
liberonda_forms_eq( '0', $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE %s", 'liberonda_forms\_serial\_' . $id . '\_%' ) ), 'counters go with the form' ); // phpcs:ignore
liberonda_forms_done();
