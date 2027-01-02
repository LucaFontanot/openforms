<?php
/**
 * Conditions: the vectors shared with the script, then what they do not cover.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Logic;

$vectors = json_decode( file_get_contents( __DIR__ . '/../vectors/logic.json' ), true );
liberonda_forms_ok( is_array( $vectors ) && count( $vectors ) >= 40, 'at least 40 vectors' );
foreach ( (array) $vectors as $vector ) {
	$got = array();
	foreach ( Logic::state( $vector['doc'], $vector['values'] ) as $key => $item ) {
		$got[ $key ] = array(
			'visible'  => $item['visible'],
			'required' => $item['required'],
			'disabled' => $item['disabled'],
			'value'    => $item['value'],
		);
	}
	foreach ( $vector['state'] as $key => $expected ) {
		if ( isset( $expected['rows'] ) ) {
			// The fields of each row of a group.
			$got[ $key ]['rows'] = array();
			foreach ( Logic::state( $vector['doc'], $vector['values'] )[ $key ]['rows'] as $row ) {
				$got[ $key ]['rows'][] = array_map(
					static function ( $item ) {
						return array(
							'visible'  => $item['visible'],
							'required' => $item['required'],
							'disabled' => $item['disabled'],
							'value'    => $item['value'],
						);
					},
					$row
				);
			}
		}
	}
	liberonda_forms_eq( $vector['state'], $got, $vector['name'] );
}

liberonda_forms_ok( Logic::test( null, array() ), 'no group' );
liberonda_forms_ok( Logic::test( array( 'match' => 'any', 'rules' => array() ), array() ), 'empty group' );
liberonda_forms_ok( ! Logic::test( array( 'rules' => array( array( 'field' => 'x', 'op' => 'empty' ) ) ), array() ), 'missing key is false' );

// Options that depend on answers, and the reasons for the logic tester.
$when  = array(
	'match' => 'all',
	'rules' => array( array( 'field' => 'country', 'op' => 'is', 'value' => 'it' ) ),
);
$doc   = array(
	'fields' => array(
		array( 'key' => 'country', 'type' => 'text' ),
		array(
			'key'     => 'city',
			'type'    => 'select',
			'options' => array(
				array( 'value' => 'rome', 'when' => $when ),
				array( 'value' => 'other', 'when' => null ),
			),
			'logic'   => array( array( 'action' => 'show', 'when' => $when ) ),
		),
	),
);
$state = Logic::state( $doc, array( 'country' => 'IT' ) );
liberonda_forms_eq( array( 'rome', 'other' ), $state['city']['options'], 'all options' );
liberonda_forms_eq( null, $state['country']['options'], 'no conditional options' );
liberonda_forms_eq(
	array(
		array(
			'action' => 'show',
			'result' => true,
			'rules'  => array( array( 'field' => 'country', 'op' => 'is', 'value' => 'it', 'actual' => 'IT', 'result' => true ) ),
		),
	),
	$state['city']['reasons'],
	'reasons'
);
liberonda_forms_eq( array( 'other' ), Logic::state( $doc, array( 'country' => 'fr' ) )['city']['options'], 'filtered options' );

// A field with choice rules and none of its own: no rule has been read before them.
unset( $doc['fields'][1]['logic'] );
liberonda_forms_eq( array( 'other' ), Logic::state( $doc, array( 'country' => 'fr' ) )['city']['options'], 'choice rules alone' );

liberonda_forms_done();
