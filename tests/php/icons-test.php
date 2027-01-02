<?php
/**
 * The icon library.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Icons;

$library = Icons::library();
$names   = array();
$wordy   = array();
foreach ( $library['groups'] as $group ) {
	liberonda_forms_ok( '' !== $group['label'] && $group['icons'], $group['id'] . ' has a name and icons' );
	foreach ( (array) $group['icons'] as $name => $words ) {
		$names[] = $name;
		if ( '' === trim( $words ) ) {
			$wordy[] = $name;
		}
	}
}
liberonda_forms_ok( count( array_unique( $names ) ) >= 500, 'at least 500 icons' );
liberonda_forms_eq( array(), $wordy, 'words that find each icon' );
$broken = array();
foreach ( array_unique( $names ) as $name ) {
	$svg = Icons::svg( $name );
	if ( ! preg_match( '~^<svg [^>]*aria-hidden="true"[^>]*>(<(path|circle|rect|line|polyline|polygon|ellipse) [^<>]*/?>(</\2>)?)+</svg>$~', $svg ) || preg_match( '/\son\w+=|href|script/i', $svg ) ) {
		$broken[] = $name;
	}
}
liberonda_forms_eq( array(), $broken, 'each icon holds only shapes' );
liberonda_forms_eq( '', Icons::svg( '../secret' ), 'nothing for an unknown name' );
liberonda_forms_ok( ! Icons::has( null ) && Icons::has( 'user' ), 'has()' );
liberonda_forms_ok( false === strpos( Icons::svg( 'user', array( 'class' => '"><b>' ) ), '<b>' ), 'attributes are escaped' );
liberonda_forms_ok( false !== strpos( Icons::svg( 'arrow-right' ), 'lbf-icon-flip' ) && false === strpos( Icons::svg( 'user' ), 'lbf-icon-flip' ), 'arrows turn where the text runs from right to left' );

wp_set_current_user( 0 );
liberonda_forms_ok( liberonda_forms_rest( 'GET', '/admin/icons' )[0] >= 401, 'the route is not for visitors' );
wp_set_current_user( get_user_by( 'login', 'admin' )->ID );
liberonda_forms_eq( 200, liberonda_forms_rest( 'GET', '/admin/icons' )[0], 'the panel reads the library' );

liberonda_forms_done();
