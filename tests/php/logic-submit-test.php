<?php
/**
 * Rules on numbers, through a real submission: stored answers carry the decimals of the field.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Submission;

add_filter( 'liberonda_forms_send_after_response', '__return_false' );

/** A text field that is kept only when the rule matches. */
function ls_probe( $key, $field, $op, $value ) {
	return array(
		'key'   => $key,
		'type'  => 'text',
		'label' => $key,
		'logic' => array(
			array(
				'action' => 'show',
				'when'   => array(
					'match' => 'all',
					'rules' => array( array( 'field' => $field, 'op' => $op, 'value' => $value ) ),
				),
			),
		),
	);
}

// Key => [ field, operator, wanted, whether it must match ].
$probes = array(
	'whole_is'       => array( 'whole', 'is', '1000', true ),
	'whole_exp'      => array( 'whole', 'is', '1e3', true ),
	'whole_not'      => array( 'whole', 'not', '1000', false ),
	'whole_in'       => array( 'whole', 'in', array( '5', '1000.0' ), true ),
	'cents_is'       => array( 'cents', 'is', '1000.5', true ),
	'cents_not_in'   => array( 'cents', 'not_in', array( '1000.5' ), false ),
	'cents_other'    => array( 'cents', 'is', '1000.51', false ),
	'cents_gte'      => array( 'cents', 'gte', '1000.5', true ),
	'money_is'       => array( 'money', 'is', '2000', true ),
	'money_ends'     => array( 'money', 'ends', '000', true ),
	'money_contains' => array( 'money', 'contains', '.00', false ),
	'zero_is'        => array( 'zero', 'is', '-0', true ),
	'filled_in'      => array( 'filled', 'is', '1000.00', true ),
	'hidden_text'    => array( 'secret', 'is', '10', false ),
	'hidden_same'    => array( 'secret', 'is', '0010', true ),
	'code_text'      => array( 'code', 'is', '1', false ),
);

$fields = array(
	array( 'key' => 'whole', 'type' => 'number', 'label' => 'Whole' ),
	array( 'key' => 'cents', 'type' => 'number', 'label' => 'Cents', 'decimals' => 2 ),
	array( 'key' => 'money', 'type' => 'currency', 'label' => 'Money' ),
	array( 'key' => 'zero', 'type' => 'number', 'label' => 'Zero', 'decimals' => 2 ),
	array(
		'key'   => 'filled',
		'type'  => 'number',
		'label' => 'Filled',
		'logic' => array( array( 'action' => 'set', 'when' => null, 'value' => '1000' ) ),
	),
	array( 'key' => 'secret', 'type' => 'hidden', 'label' => 'Secret' ),
	array( 'key' => 'code', 'type' => 'text', 'label' => 'Code' ),
);
foreach ( $probes as $key => $probe ) {
	$fields[] = ls_probe( $key, $probe[0], $probe[1], $probe[2] );
}

$id = liberonda_forms_make(
	array(
		'title'         => 'Logic numbers ' . wp_generate_password( 6, false ),
		'fields'        => $fields,
		'confirmations' => array(
			array(
				'id'      => 'rich',
				'type'    => 'message',
				'message' => 'Big budget',
				'when'    => array(
					'match' => 'all',
					'rules' => array( array( 'field' => 'money', 'op' => 'is', 'value' => '2000' ) ),
				),
			),
			array( 'id' => 'plain', 'type' => 'message', 'message' => 'Thanks' ),
		),
	),
	true
);

$sent = array(
	'whole'  => '1000',
	'cents'  => '1000.5',
	'money'  => '2000',
	'zero'   => '0',
	'filled' => '',
	'secret' => '0010',
	'code'   => '1.0',
);
foreach ( $probes as $key => $probe ) {
	$sent[ $key ] = 'kept';
}

$answer = Submission::process(
	$id,
	array(
		'liberonda_forms_form'    => (string) $id,
		'liberonda_forms'         => $sent,
		'liberonda_forms_token'   => Submission::token( $id ),
		'liberonda_forms_signals' => wp_json_encode( array( 'webdriver' => false, 'keys' => 20, 'pointer' => 3, 'paste' => 0, 'ms' => 9000 ) ),
	),
	array(
		'js'         => true,
		'ip'         => wp_rand( 11, 99 ) . '.' . wp_rand( 1, 250 ) . '.' . wp_rand( 1, 250 ) . '.9',
		'user_agent' => 'test',
		'source_url' => home_url( '/' ),
	)
);

$list  = Entries::query( array( 'form' => $id, 'status' => 'all', 'per_page' => 1 ) );
$entry = $list['items'] ? $list['items'][0] : null;
liberonda_forms_ok( (bool) $entry, 'stored: ' . wp_json_encode( $answer ) );
$data = $entry ? Entries::get( $entry['id'] )['data'] : array();

liberonda_forms_eq( '1000.50', isset( $data['cents'] ) ? $data['cents'] : null, 'stored with the decimals of the field' );
foreach ( $probes as $key => $probe ) {
	liberonda_forms_eq( $probe[3], isset( $data[ $key ] ) && 'kept' === $data[ $key ], "$key: {$probe[0]} {$probe[1]} " . wp_json_encode( $probe[2] ) );
}
liberonda_forms_ok( false !== strpos( (string) wp_json_encode( $answer ), 'Big budget' ), 'the confirmation follows the same rule' );

liberonda_forms_done();
