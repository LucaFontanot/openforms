<?php
/**
 * Mail against servers that misbehave: how long a visitor waits and how often a message leaves.
 *
 * @package OpenForms
 */

require __DIR__ . '/smtp-server.php';

use OpenForms\Mailer;

try {
	list( $id, $time ) = $send( 'ok', 4 );
	opf_eq( array( 'sent', 1 ), $row( $id ), 'a good server takes it' );
	opf_eq( 'PHPMailer\\PHPMailer\\SMTP', get_class( $GLOBALS['phpmailer']->getSMTPInstance() ), 'the site gets its own connection object back' );

	list( $id, $time ) = $send( 'silent', 4 );
	opf_ok( $time < 7, 'a server that says nothing: the visitor waited ' . round( $time, 1 ) . ' s' );
	opf_eq( array( 'queued', 1 ), $row( $id ), 'and it is tried again later' );

	list( $id, $time ) = $send( 'drip', 4 );
	opf_ok( $time < 14, 'a server that answers bit by bit: the visitor waited ' . round( $time, 1 ) . ' s' );
	opf_eq( array( 'queued', 1 ), $row( $id ), 'tried again later' );
	opf_eq( 0, $count( 'drip' ), 'nothing was handed over' );

	list( $id, $time ) = $send( 'late', 4 );
	opf_eq( array( 'sent', 1 ), $row( $id ), 'a slow yes after the message is waited for' );
	opf_eq( 1, $count( 'late' ), 'one copy' );

	list( $id, $time ) = $send( 'mute', 4 );
	opf_ok( $time < 15, 'no answer after the message: the visitor waited ' . round( $time, 1 ) . ' s' );
	opf_eq( array( 'failed', 1 ), $row( $id ), 'what may have arrived is not sent again by itself' );
	opf_ok( false !== strpos( (string) Mailer::get( $id )['last_error'], 'may have been delivered' ), 'and says why' );
	opf_ok( in_array( $id, $given_up, true ), 'the hook hears that it is given up' );
	$set( $id, array(), 60 );
	$mode = 'ok';
	$had  = $count( 'ok' );
	Mailer::run( 1 );
	opf_eq( array( 1, $had ), array( $count( 'mute' ), $count( 'ok' ) ), 'one copy, also after another run' );

	list( $id, $time ) = $send( 'reject', 4 );
	opf_eq( array( 'queued', 1 ), $row( $id ), 'a clear no after the message is tried again' );
} finally {
	$clean();
}
opf_done();
