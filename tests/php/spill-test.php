<?php
/**
 * Runs of integrations that the table does not accept: none is lost, also with several requests at once.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Install;
use Liberonda\Forms\Integration_Spill as Spill;

$option = Spill::OPTION;
$before = get_option( $option );
delete_option( $option );

global $wpdb;
$table  = Install::table( 'jobs' );
$entry  = 990000001;
$job    = static function ( $n, $form = 990000001 ) use ( $entry ) {
	return array( $entry + $n, $form, 'spill:test', false, '' );
};
$broken = true;
$locked = array();
$lock   = new ReflectionMethod( 'Liberonda\Forms\Spam\Counter', 'lock_name' );
$lock->setAccessible( true );
$lock = $lock->invoke( null, 'jobspill' );
// The table refuses only the runs of this test.
$refuse = static function ( $sql ) use ( &$broken, $table ) {
	return $broken && 0 === strpos( $sql, 'INSERT IGNORE INTO' ) && false !== strpos( $sql, $table ) && false !== strpos( $sql, 'spill:test' ) ? 'SELECT refused FROM nowhere' : $sql;
};
$watch  = static function () use ( &$locked, $lock ) {
	global $wpdb;
	$locked[] = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', $lock ) );
};
add_filter( 'query', $refuse );
foreach ( array( "add_option_$option", "update_option_$option", "delete_option_$option" ) as $hook ) {
	add_action( $hook, $watch );
}
$rows = static function () use ( $wpdb, $table ) {
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT entry_id FROM %i WHERE integration = 'spill:test' ORDER BY entry_id", $table ) ) ); // phpcs:ignore WordPress.DB
};

Spill::keep( $job( 1 ) );
liberonda_forms_eq( array( $job( 1 ) ), Spill::waiting(), 'a run the table refuses waits' );

// Another request writes between the reading and the writing of this one.
get_option( $option );
$wpdb->update( $wpdb->options, array( 'option_value' => serialize( array( $job( 1 ), $job( 2 ) ) ) ), array( 'option_name' => $option ) ); // phpcs:ignore
Spill::keep( $job( 3, 990000002 ) );
liberonda_forms_eq( array( $entry + 1, $entry + 2, $entry + 3 ), array_column( Spill::waiting(), 0 ), 'the run of the other request is still there' );

Spill::forget( 0, $entry + 2 );
liberonda_forms_eq( array( $entry + 1, $entry + 3 ), array_column( Spill::waiting(), 0 ), 'a deleted entry leaves alone' );
Spill::forget( 1, 990000002 );
liberonda_forms_eq( array( $entry + 1 ), array_column( Spill::waiting(), 0 ), 'and a deleted form' );

Spill::retry();
liberonda_forms_eq( array( array( $entry + 1 ), array() ), array( array_column( Spill::waiting(), 0 ), $rows() ), 'still refused: it goes on waiting' );

// More than one batch, in the form that 0.1.0 wrote.
$many = array_map( $job, range( 1, Spill::BATCH * 2 + 5 ) );
update_option( $option, $many, false );
$broken = false;
$locked = array();
Spill::retry();
liberonda_forms_eq( array_column( $many, 0 ), $rows(), 'all are in the table, once' );
liberonda_forms_eq( false, get_option( $option ), 'and none waits' );
liberonda_forms_eq( array( '1' ), array_values( array_unique( $locked ) ), 'every change is made under the lock' );
liberonda_forms_eq( '1', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK(%s)', $lock ) ), 'which is given back' ); // phpcs:ignore WordPress.DB

remove_filter( 'query', $refuse );
foreach ( array( "add_option_$option", "update_option_$option", "delete_option_$option" ) as $hook ) {
	remove_action( $hook, $watch );
}
$wpdb->delete( $table, array( 'integration' => 'spill:test' ) ); // phpcs:ignore WordPress.DB
if ( false === $before ) {
	delete_option( $option );
} else {
	update_option( $option, $before, false );
}
liberonda_forms_done();
