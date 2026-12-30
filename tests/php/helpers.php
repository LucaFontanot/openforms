<?php
/**
 * Minimal assertions for the WP-CLI tests. The site is shared: delete what you create.
 *
 * @package OpenForms
 */

$GLOBALS['opf_test'] = array(
	'ok'     => 0,
	'failed' => 0,
	'forms'  => array(),
);

/** Passes when the condition is true. */
function opf_ok( $cond, $msg ) {
	$GLOBALS['opf_test'][ $cond ? 'ok' : 'failed' ]++;
	if ( ! $cond ) {
		echo "FAIL  $msg\n";
	}
}

/** Passes when both are identical. */
function opf_eq( $exp, $act, $msg ) {
	opf_ok( $exp === $act, $exp === $act ? $msg : $msg . "\n      expected " . var_export( $exp, true ) . "\n      got      " . var_export( $act, true ) );
}

/** Creates a form that opf_done() deletes. */
function opf_form( array $doc, $publish = false ) {
	$id                             = OpenForms\Forms::create( $doc );
	$GLOBALS['opf_test']['forms'][] = $id;
	if ( $publish ) {
		OpenForms\Forms::publish( $id );
	}
	return $id;
}

/** Runs a REST request inside WordPress, as the current user. Returns status and data. */
function opf_rest( $method, $route, $body = null ) {
	$request = new WP_REST_Request( $method, '/openforms/v1' . $route );
	if ( null !== $body ) {
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
	}
	$response = rest_do_request( $request );
	return array( $response->get_status(), json_decode( wp_json_encode( $response->get_data() ), true ) );
}

/** Deletes the forms, prints the result and ends. */
function opf_done() {
	foreach ( $GLOBALS['opf_test']['forms'] as $id ) {
		OpenForms\Forms::delete( $id );
	}
	$t = $GLOBALS['opf_test'];
	echo "{$t['ok']} passed, {$t['failed']} failed\n";
	exit( $t['failed'] ? 1 : 0 );
}
