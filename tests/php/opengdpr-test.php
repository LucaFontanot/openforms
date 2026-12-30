<?php
/**
 * The adapter of OpenGDPR, with a stand-in for its register.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';
require __DIR__ . '/isolate.php';

use OpenForms\Compat\Opengdpr;
use OpenForms\Entries;

add_filter( 'openforms_send_after_response', '__return_false' );
opf_isolate( 'opfgdpr ' );
if ( ! class_exists( 'WPOG_Records' ) ) {
	eval( 'class WPOG_Records { public static $calls = array(); public static function log( $items, $values, $ctx ) { self::$calls[] = array( $items, $values, $ctx ); } }' ); // phpcs:ignore
}

$id    = opf_form(
	array(
		'title'    => 'opfgdpr Newsletter <club>',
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

if ( property_exists( 'WPOG_Records', 'calls' ) ) {
	Opengdpr::record( $entry, Entries::doc( $entry ) );
	$call = end( WPOG_Records::$calls );
	opf_eq( '2026-01-02 03:04:05', $call[2]['given_at'] ?? null, 'the time of the submission, not of the release' );
	opf_eq( array(), $call[0][0]['connect'] ?? null, 'connect is a list' );
}

// The section of the privacy policy of OpenGDPR.
$before   = array( array( 'id' => 'intro' ) );
opf_eq( $before, Opengdpr::section( $before, 'cookie', 'it_IT' ), 'only the privacy policy' );
$sections = Opengdpr::section( $before, 'privacy', 'it_IT' );
$own      = end( $sections );
opf_eq( array( 'openforms', true, true ), array( $own['id'], $own['enabled'] ?? null, $own['required'] ?? null ), 'one section of its own' );
opf_ok( '' !== $own['title'], 'with a title' );
foreach ( array( 'opfgdpr Newsletter &lt;club&gt;', 'La tua e-mail', '30' ) as $part ) {
	opf_ok( false !== strpos( $own['body'], $part ), "says: $part" );
}
opf_ok( false === strpos( $own['body'], '<club>' ), 'escaped' );
OpenForms\Forms::set_status( $id, 'draft' );
opf_ok( false === strpos( wp_json_encode( Opengdpr::section( array(), 'privacy', 'it_IT' ) ), 'opfgdpr' ), 'a form that is not published is not listed' );
opf_done();
