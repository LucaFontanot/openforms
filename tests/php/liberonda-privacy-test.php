<?php
/**
 * The adapter of Liberonda Privacy, with a stand-in for its register.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use Liberonda\Forms\Compat\Liberonda_Privacy;
use Liberonda\Forms\Entries;

add_filter( 'liberonda_forms_send_after_response', '__return_false' );
liberonda_forms_isolate( 'lbfgdpr ' );
if ( ! class_exists( 'Liberonda_Privacy_Records' ) ) {
	eval( 'class Liberonda_Privacy_Records { public static $calls = array(); public static function log( $items, $values, $ctx ) { self::$calls[] = array( $items, $values, $ctx ); } }' ); // phpcs:ignore
}

$id    = liberonda_forms_make(
	array(
		'title'    => 'lbfgdpr Newsletter <club>',
		'language' => 'it_IT',
		'fields'   => array(
			array(
				'key'   => 'email',
				'type'  => 'email',
				'label' => 'La tua e-mail',
			),
			array(
				'key'   => 'ok',
				'type'  => 'privacy',
				'label' => 'Ho letto',
			),
		),
		'settings' => array( 'privacy' => array( 'retention_days' => 30 ) ),
	),
	true
);
$entry = Entries::get(
	Entries::create(
		array(
			'form_id' => $id,
			'version' => 1,
			'lang'    => 'it_IT',
			'data'    => array(
				'email' => 'a@b.test',
				'ok'    => '1',
			),
		)
	)
);
$entry['created_at'] = '2026-01-02 03:04:05';

if ( property_exists( 'Liberonda_Privacy_Records', 'calls' ) ) {
	Liberonda_Privacy::record( $entry, Entries::doc( $entry ) );
	$call = end( Liberonda_Privacy_Records::$calls );
	liberonda_forms_eq( '2026-01-02 03:04:05', $call[2]['given_at'] ?? null, 'the time of the submission, not of the release' );
	liberonda_forms_eq( array(), $call[0][0]['connect'] ?? null, 'connect is a list' );
}

// The section of the privacy policy of Liberonda Privacy.
$before   = array( array( 'id' => 'intro' ) );
liberonda_forms_eq( $before, Liberonda_Privacy::section( $before, 'cookie', 'it_IT' ), 'only the privacy policy' );
$sections = Liberonda_Privacy::section( $before, 'privacy', 'it_IT' );
$own      = end( $sections );
liberonda_forms_eq( array( 'liberonda-forms', true, true ), array( $own['id'], $own['enabled'] ?? null, $own['required'] ?? null ), 'one section of its own' );
liberonda_forms_ok( '' !== $own['title'], 'with a title' );
foreach ( array( 'lbfgdpr Newsletter &lt;club&gt;', 'La tua e-mail', '30' ) as $part ) {
	liberonda_forms_ok( false !== strpos( $own['body'], $part ), "says: $part" );
}
liberonda_forms_ok( false === strpos( $own['body'], '<club>' ), 'escaped' );
Liberonda\Forms\Forms::set_status( $id, 'draft' );
liberonda_forms_ok( false === strpos( wp_json_encode( Liberonda_Privacy::section( array(), 'privacy', 'it_IT' ) ), 'lbfgdpr' ), 'a form that is not published is not listed' );
liberonda_forms_done();
