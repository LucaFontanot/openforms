<?php
/**
 * Mail against a server that says nothing, where nobody waits. Alone in its suite: it takes a minute.
 *
 * @package OpenForms
 */

require __DIR__ . '/smtp-server.php';

try {
	list( $id, $time ) = $send( 'silent', 0 );
	opf_eq( array( 'queued', 1 ), $row( $id ), 'where nobody waits it is tried too' );
	opf_ok( $time > 30 && $time < 75, 'and bounded: ' . round( $time, 1 ) . ' s' );
} finally {
	$clean();
}
opf_done();
