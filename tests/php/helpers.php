<?php
/**
 * Minimal assertions for the WP-CLI tests. The site is shared: delete what you create.
 *
 * @package Liberonda\Forms
 */

$GLOBALS['liberonda_forms_test'] = array(
	'ok'     => 0,
	'failed' => 0,
	'forms'  => array(),
);

/** Passes when the condition is true. */
function liberonda_forms_ok( $cond, $msg ) {
	$GLOBALS['liberonda_forms_test'][ $cond ? 'ok' : 'failed' ]++;
	if ( ! $cond ) {
		echo "FAIL  $msg\n";
	}
}

/** Passes when both are identical. */
function liberonda_forms_eq( $exp, $act, $msg ) {
	liberonda_forms_ok( $exp === $act, $exp === $act ? $msg : $msg . "\n      expected " . var_export( $exp, true ) . "\n      got      " . var_export( $act, true ) );
}

/** Creates a form that liberonda_forms_done() deletes. */
function liberonda_forms_make( array $doc, $publish = false ) {
	$id                             = Liberonda\Forms\Forms::create( $doc );
	$GLOBALS['liberonda_forms_test']['forms'][] = $id;
	if ( $publish ) {
		Liberonda\Forms\Forms::publish( $id );
	}
	return $id;
}

/** Runs a REST request inside WordPress, as the current user. Returns status and data. */
function liberonda_forms_rest( $method, $route, $body = null ) {
	$request = new WP_REST_Request( $method, '/liberonda-forms/v1' . $route );
	if ( null !== $body ) {
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
	}
	$response = rest_do_request( $request );
	return array( $response->get_status(), json_decode( wp_json_encode( $response->get_data() ), true ) );
}

/** Deletes the forms, prints the result and ends. */
function liberonda_forms_done() {
	foreach ( $GLOBALS['liberonda_forms_test']['forms'] as $id ) {
		Liberonda\Forms\Forms::delete( $id );
	}
	$t = $GLOBALS['liberonda_forms_test'];
	echo "{$t['ok']} passed, {$t['failed']} failed\n";
	exit( $t['failed'] ? 1 : 0 );
}
