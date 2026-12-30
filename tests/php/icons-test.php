<?php
/**
 * The icon library.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';

use OpenForms\Icons;

$library = Icons::library();
$names   = array();
$wordy   = array();
foreach ( $library['groups'] as $group ) {
	opf_ok( '' !== $group['label'] && $group['icons'], $group['id'] . ' has a name and icons' );
	foreach ( (array) $group['icons'] as $name => $words ) {
		$names[] = $name;
		if ( '' === trim( $words ) ) {
			$wordy[] = $name;
		}
	}
}
opf_ok( count( array_unique( $names ) ) >= 500, 'at least 500 icons' );
opf_eq( array(), $wordy, 'words that find each icon' );
$broken = array();
foreach ( array_unique( $names ) as $name ) {
	$svg = Icons::svg( $name );
	if ( ! preg_match( '~^<svg [^>]*aria-hidden="true"[^>]*>(<(path|circle|rect|line|polyline|polygon|ellipse) [^<>]*/?>(</\2>)?)+</svg>$~', $svg ) || preg_match( '/\son\w+=|href|script/i', $svg ) ) {
		$broken[] = $name;
	}
}
opf_eq( array(), $broken, 'each icon holds only shapes' );
opf_eq( '', Icons::svg( '../secret' ), 'nothing for an unknown name' );
opf_ok( ! Icons::has( null ) && Icons::has( 'user' ), 'has()' );
opf_ok( false === strpos( Icons::svg( 'user', array( 'class' => '"><b>' ) ), '<b>' ), 'attributes are escaped' );
opf_ok( false !== strpos( Icons::svg( 'arrow-right' ), 'opf-icon-flip' ) && false === strpos( Icons::svg( 'user' ), 'opf-icon-flip' ), 'arrows turn where the text runs from right to left' );

wp_set_current_user( 0 );
opf_ok( opf_rest( 'GET', '/admin/icons' )[0] >= 401, 'the route is not for visitors' );
wp_set_current_user( get_user_by( 'login', 'admin' )->ID );
opf_eq( 200, opf_rest( 'GET', '/admin/icons' )[0], 'the panel reads the library' );

opf_done();
