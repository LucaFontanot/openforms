<?php
/**
 * The public API, proved with the three sample plugins of tests/fixtures.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Api\Entries;
use Liberonda\Forms\Api\Fields;
use Liberonda\Forms\Api\Forms;
use Liberonda\Forms\Api\Integrations;
use Liberonda\Forms\Api\Mail;
use Liberonda\Forms\Api\Spam;

$fixtures = dirname( __DIR__ ) . '/fixtures/';
$before   = get_option( 'liberonda_forms_job_retry' );
add_filter( 'liberonda_forms_send_after_response', '__return_false' );
wp_set_current_user( 0 );

$heard = array();
foreach ( array( 'form_created', 'form_saved', 'form_published', 'form_status_changed', 'form_closed', 'form_deleted', 'before_validate', 'entry_created', 'entry_status_changed', 'entry_updated', 'entry_released', 'entry_deleted', 'mail_queued', 'integration_finished' ) as $name ) {
	add_action(
		'liberonda_forms_' . $name,
		static function () use ( $name, &$heard ) {
			$heard[ $name ] = func_get_args();
		},
		10,
		5
	);
}
// A listener that fails changes nothing.
add_action(
	'liberonda_forms_form_created',
	static function () {
		throw new RuntimeException( 'listener' );
	}
);

liberonda_forms_eq( '1.0', LIBERONDA_FORMS_API_VERSION, 'API version' );

// --- The signup plugin ---
require_once $fixtures . 'liberonda-forms-sample-signup/liberonda-forms-sample-signup.php';
$run = liberonda_forms_sample_signup_run();
liberonda_forms_ok( ! is_wp_error( $run ), 'signup plugin works: ' . ( is_wp_error( $run ) ? $run->get_error_message() : '' ) );
$form  = $run['form'];
$id    = $form['id'];
$entry = $run['entry'];
$GLOBALS['liberonda_forms_test']['forms'][] = $id;
liberonda_forms_eq( 'published', $form['status'], 'published' );
liberonda_forms_eq( 'new', $run['sent']['status'], 'accepted' );
liberonda_forms_eq( 'message', $run['sent']['confirmation']['type'], 'confirmation returned' );
liberonda_forms_eq( 'ada@example.com', $entry['data']['email'], 'read back' );
liberonda_forms_eq( '3', (string) $entry['data']['seats'], 'number read back' );
liberonda_forms_ok( ! isset( $entry['email_hash'] ) && ! isset( $entry['submission_key'] ), 'internal columns are not public' );
liberonda_forms_ok( isset( $heard['form_created'], $heard['form_published'], $heard['before_validate'], $heard['entry_created'] ), 'hooks of the signup' );
$again = Entries::submit( $id, array( 'email' => 'ada@example.com' ), array( 'key' => 'signup-ada', 'spam_check' => false ) );
liberonda_forms_eq( $entry['id'], $again['id'], 'the same key stores one entry' );
$twice = Entries::submit( $id, array( 'email' => 'ada@example.com', 'seats' => 3 ), array( 'spam_check' => false ) );
liberonda_forms_ok( $twice['id'] !== $entry['id'], 'without a key, code is not a double click' );

$bad = Entries::submit( $id, array( 'email' => 'nobody' ) );
liberonda_forms_eq( 'liberonda_forms_invalid', $bad->get_error_code(), 'validation as for a visitor' );
liberonda_forms_eq( 422, $bad->get_error_data()['status'], 'status 422' );
liberonda_forms_ok( isset( $bad->get_error_data()['errors']['email'] ) && false !== strpos( $bad->get_error_message(), 'email:' ), 'says which field' );
liberonda_forms_eq( 'liberonda_forms_unknown_field', Entries::submit( $id, array( 'nope' => '1' ) )->get_error_code(), 'unknown field refused' );
liberonda_forms_eq( 'liberonda_forms_not_found', Entries::submit( 999999, array() )->get_error_code(), 'unknown form' );

// --- Forms ---
liberonda_forms_eq( 'liberonda_forms_not_found', Forms::get( 999999 )->get_error_code(), 'get: not found' );
liberonda_forms_eq( 'liberonda_forms_unknown_key', Forms::create( array( 'title' => 'x', 'colour' => 'red' ) )->get_error_code(), 'create: unknown key' );
liberonda_forms_eq( 'liberonda_forms_field_type', Forms::create( array( 'title' => 'x', 'fields' => array( array( 'type' => 'nope' ) ) ) )->get_error_code(), 'create: unknown type' );
liberonda_forms_eq( 'liberonda_forms_unknown_setting', Forms::create( array( 'title' => 'x', 'fields' => array( array( 'type' => 'text', 'colour' => 1 ) ) ) )->get_error_code(), 'create: unknown setting' );
liberonda_forms_eq( 'liberonda_forms_duplicate_key', Forms::create( array( 'title' => 'x', 'fields' => array( array( 'type' => 'text', 'key' => 'a' ), array( 'type' => 'text', 'key' => 'a' ) ) ) )->get_error_code(), 'create: a key twice' );
$found = Forms::query( array( 'search' => 'Sample signup' ) );
liberonda_forms_ok( $found['total'] >= 1 && $found['items'][0]['title'] === 'Sample signup', 'query by title' );
$added = Forms::add_field( $id, array( 'type' => 'text', 'key' => 'note', 'label' => 'Note' ), 0 );
liberonda_forms_eq( 'note', $added['field']['key'], 'field added' );
liberonda_forms_eq( 'note', $added['doc']['fields'][0]['key'], 'at position 0' );
liberonda_forms_ok( $added['changed'], 'the working copy differs' );
liberonda_forms_eq( 'liberonda_forms_duplicate_key', Forms::add_field( $id, array( 'type' => 'text', 'key' => 'note' ) )->get_error_code(), 'add: key taken' );
liberonda_forms_eq( 'Your note', Forms::update_field( $id, 'note', array( 'label' => 'Your note' ) )['field']['label'], 'field changed' );
liberonda_forms_eq( 'liberonda_forms_invalid', Forms::update_field( $id, 'note', array( 'key' => 'other' ) )->get_error_code(), 'key stays' );
liberonda_forms_eq( 'liberonda_forms_unknown_setting', Forms::update_field( $id, 'note', array( 'colour' => 1 ) )->get_error_code(), 'update_field: unknown setting' );
liberonda_forms_eq( 'liberonda_forms_unknown_field', Forms::remove_field( $id, 'nope' )->get_error_code(), 'remove: unknown' );
liberonda_forms_ok( ! in_array( 'note', array_column( Forms::remove_field( $id, 'note' )['doc']['fields'], 'key' ), true ), 'field removed' );
$old = Forms::get( $id )['revision'];
Forms::update( $id, array( 'settings' => array( 'limit' => array( 'entries' => 50 ) ) ) );
$merged = Forms::get( $id )['doc']['settings'];
liberonda_forms_ok( 50 === $merged['limit']['entries'] && 'Send' === $merged['submit'], 'settings are merged' );
$conflict = Forms::update( $id, array( 'title' => 'Late' ), $old );
liberonda_forms_eq( 'liberonda_forms_conflict', $conflict->get_error_code(), 'an old revision is refused' );
liberonda_forms_eq( 409, $conflict->get_error_data()['status'], 'conflict status' );
Forms::update( $id, array( 'languages' => array( $merged ? Forms::get( $id )['doc']['language'] : 'en_US', 'it_IT' ), 'translations' => array( 'it_IT' => array( 'title' => 'Iscrizione', 'field.email.label' => 'Posta' ) ) ) );
Forms::update( $id, array( 'translations' => array( 'it_IT' => array( 'title' => 'Adesione', 'field.email.label' => '' ) ) ) );
liberonda_forms_eq( array( 'title' => 'Adesione' ), Forms::get( $id )['doc']['translations']['it_IT'], 'translations are merged, empty removes' );
$broken = Forms::create( array( 'title' => 'Broken', 'fields' => array() ) );
$GLOBALS['liberonda_forms_test']['forms'][] = $broken['id'];
$refused = Forms::publish( $broken['id'] );
liberonda_forms_eq( 'liberonda_forms_invalid_form', $refused->get_error_code(), 'errors stop publishing' );
liberonda_forms_ok( (bool) $refused->get_error_data()['issues'], 'with the issues' );
liberonda_forms_ok( is_array( Forms::check( $broken['id'] ) ) && is_array( Forms::check( array( 'title' => 'x' ) ) ), 'check an id or a document' );
liberonda_forms_eq( 'liberonda_forms_status', Forms::set_status( $broken['id'], 'published' )->get_error_code(), 'never published' );
liberonda_forms_eq( 'closed', Forms::set_status( $id, 'closed' )['status'], 'closed' );
liberonda_forms_ok( isset( $heard['form_closed'], $heard['form_status_changed'], $heard['form_saved'] ), 'hooks of the forms' );
liberonda_forms_eq( 'liberonda_forms_closed', Entries::submit( $id, array( 'email' => 'bo@example.com' ) )->get_error_code(), 'closed form' );
Forms::set_status( $id, 'published' );
$embed = Forms::embed( $id );
liberonda_forms_eq( "[liberonda_forms id=\"$id\"]", $embed['shortcode'], 'shortcode' );
liberonda_forms_ok( has_block( 'liberonda-forms/form', $embed['block'] ), 'block markup' );
liberonda_forms_ok( false !== strpos( Forms::render( $id ), '<form' ), 'render' );
liberonda_forms_eq( 'liberonda_forms_not_found', Forms::render( $broken['id'] )->get_error_code(), 'a draft is not rendered' );
$copy = Forms::duplicate( $id );
liberonda_forms_eq( 'draft', $copy['status'], 'duplicate is a draft' );
liberonda_forms_eq( true, Forms::delete( $copy['id'] ), 'delete' );
liberonda_forms_ok( isset( $heard['form_deleted'] ), 'deleted hook' );

// --- Entries ---
liberonda_forms_eq( 2, Entries::count( array( 'form' => $id ) ), 'count' );
liberonda_forms_eq( 2, Entries::query( array( 'form' => $id, 'field' => 'email', 'value' => 'ada@example.com' ) )['total'], 'query by field value' );
liberonda_forms_eq( 5, (int) Entries::update( $entry['id'], array( 'seats' => '5' ) )['data']['seats'], 'update' );
liberonda_forms_eq( 'liberonda_forms_invalid', Entries::update( $entry['id'], array( 'email' => 'x' ) )->get_error_code(), 'update is validated' );
liberonda_forms_eq( 'liberonda_forms_unknown_field', Entries::update( $entry['id'], array( 'x' => '' ) )->get_error_code(), 'update: unknown field' );
liberonda_forms_eq( 'archived', Entries::set_status( $entry['id'], 'archived' )['status'], 'status' );
liberonda_forms_eq( 'liberonda_forms_status', Entries::set_status( $entry['id'], 'gone' )->get_error_code(), 'unknown status' );
liberonda_forms_ok( isset( $heard['entry_status_changed'], $heard['entry_updated'] ) && 'archived' === $heard['entry_status_changed'][1], 'hooks of the entries' );
liberonda_forms_ok( is_int( Entries::add_note( $entry['id'], 'Called her.' ) ), 'note' );
$csv = Entries::export( array( 'form' => $id ) );
liberonda_forms_ok( false !== strpos( $csv, 'ada@example.com' ), 'export CSV' );
$filter = static function ( $row ) {
	$row['fields']['email'] = 'redacted';
	return $row;
};
add_filter( 'liberonda_forms_export_row', $filter );
$json = json_decode( Entries::export( array( 'form' => $id, 'format' => 'json' ) ), true );
liberonda_forms_eq( 'redacted', $json[0]['fields']['email'], 'export row filter' );
remove_filter( 'liberonda_forms_export_row', $filter );
liberonda_forms_eq( true, Entries::delete( $twice['id'] ), 'delete moves to trash' );
liberonda_forms_eq( 'trash', Entries::get( $twice['id'] )['status'], 'in the trash' );
liberonda_forms_eq( true, Entries::delete( $twice['id'], true ), 'delete for good' );
liberonda_forms_eq( 'liberonda_forms_not_found', Entries::get( $twice['id'] )->get_error_code(), 'gone' );
liberonda_forms_ok( isset( $heard['entry_deleted'] ), 'entry deleted hook' );

// --- Mail ---
liberonda_forms_eq( 'liberonda_forms_address', Mail::queue( array( 'to' => 'x', 'subject' => 's', 'message' => 'm' ) )->get_error_code(), 'bad address' );
liberonda_forms_eq( 'liberonda_forms_invalid', Mail::queue( array( 'to' => 'a@example.com' ) )->get_error_code(), 'no subject' );
$ids = Mail::queue( array( 'to' => array( 'a@example.com' ), 'subject' => 'Hello', 'message' => 'Text', 'entry_id' => $entry['id'], 'form_id' => $id ) );
liberonda_forms_ok( 1 === count( $ids ) && $ids[0] > 0, 'queued' );
$log = Mail::log( array( 'entry' => $entry['id'] ) );
liberonda_forms_ok( 1 === $log['total'] && 'custom' === $log['items'][0]['kind'] && ! isset( $log['items'][0]['body_html'] ), 'log without bodies' );
liberonda_forms_eq( true, Mail::resend( $ids[0] ), 'resend' );
liberonda_forms_eq( 'liberonda_forms_not_found', Mail::resend( 999999 )->get_error_code(), 'resend: unknown' );
liberonda_forms_eq( 'a@example.com', $heard['mail_queued'][1]['recipient'], 'mail hook' );

// --- Spam ---
$score = Spam::check( $id, array( 'email' => 'ada@example.com' ) );
liberonda_forms_ok( isset( $score['score'], $score['reasons'], $score['action'] ), 'spam check' );
liberonda_forms_eq( 2, Entries::count( array( 'form' => $id, 'status' => 'all' ) ) + 1, 'a check stores nothing' );
liberonda_forms_eq( true, Spam::learn( $entry['id'], 'spam' ), 'learn spam' );
liberonda_forms_eq( 'spam', Entries::get( $entry['id'] )['status'], 'moved to spam' );
liberonda_forms_eq( true, Spam::learn( $entry['id'], 'good' ), 'learn good' );
liberonda_forms_eq( 'read', Entries::get( $entry['id'] )['status'], 'out of spam' );
liberonda_forms_eq( 'liberonda_forms_invalid', Spam::learn( $entry['id'], 'maybe' )->get_error_code(), 'verdict' );

// --- The field plugin ---
liberonda_forms_eq( 'liberonda_forms_field_class', Fields::register( 'stdClass' )->get_error_code(), 'not a field' );
require_once $fixtures . 'liberonda-forms-sample-rating/liberonda-forms-sample-rating.php';
liberonda_forms_sample_rating_register();
liberonda_forms_eq( 'Sample rating', Fields::get( 'sample_rating' )['name'], 'type registered' );
add_filter( 'doing_it_wrong_trigger_error', '__return_false' );
liberonda_forms_eq( 'liberonda_forms_registered', Fields::register( 'Liberonda_Forms_Sample_Rating' )->get_error_code(), 'twice' );
remove_filter( 'doing_it_wrong_trigger_error', '__return_false' );
liberonda_forms_ok( isset( Fields::types()['text'], Fields::types()['sample_rating'] ), 'types' );
$rated = Forms::create(
	array(
		'title'        => 'Rate us',
		'languages'    => array( get_locale(), 'it_IT' ),
		'fields'       => array(
			array( 'type' => 'sample_rating', 'key' => 'stars', 'label' => 'Stars', 'max' => 7, 'hint' => 'seven is best', 'required' => true ),
			array( 'type' => 'textarea', 'key' => 'why', 'label' => 'Why', 'logic' => array( array( 'action' => 'show', 'when' => array( 'match' => 'all', 'rules' => array( array( 'field' => 'stars', 'op' => 'lt', 'value' => '3' ) ) ) ) ) ),
		),
		'translations' => array( 'it_IT' => array( 'field.stars.hint' => 'sette il massimo' ) ),
	)
);
$rid   = $rated['id'];
$GLOBALS['liberonda_forms_test']['forms'][] = $rid;
Forms::publish( $rid );
liberonda_forms_eq( 7, $rated['doc']['fields'][0]['max'], 'its setting is stored' );
liberonda_forms_ok( false !== strpos( Forms::render( $rid ), 'max="7"' ), 'it prints its control' );
liberonda_forms_eq( 'sette il massimo', Liberonda\Forms\Schema::localize( $rated['doc'], 'it_IT' )['fields'][0]['hint'], 'translation' );
liberonda_forms_eq( 'liberonda_forms_invalid', Entries::submit( $rid, array( 'stars' => '9' ) )->get_error_code(), 'its validation' );
$high = Entries::submit( $rid, array( 'stars' => '6', 'why' => 'hidden by the rule' ), array( 'spam_check' => false ) );
$low  = Entries::submit( $rid, array( 'stars' => '2', 'why' => 'slow' ), array( 'spam_check' => false ) );
liberonda_forms_ok( ! isset( Entries::get( $high['id'] )['data']['why'] ) || '' === Entries::get( $high['id'] )['data']['why'], 'logic hides' );
liberonda_forms_eq( 'slow', Entries::get( $low['id'] )['data']['why'], 'logic shows' );
liberonda_forms_ok( false !== strpos( Entries::export( array( 'form' => $rid ) ), '6/7' ), 'its export' );

// The plugin is switched off: in this process, take the type out of the registry.
$registry = new ReflectionProperty( 'Liberonda\Forms\Fields', 'types' );
$registry->setAccessible( true );
$all = $registry->getValue();
$off = $all;
unset( $off['sample_rating'] );
$registry->setValue( null, $off );
liberonda_forms_eq( 6, (int) Entries::get( $high['id'] )['data']['stars'], 'off: answers stay' );
liberonda_forms_ok( false !== strpos( Entries::export( array( 'form' => $rid ) ), 'Stars' ), 'off: still exported' );
$saved = Forms::update( $rid, array( 'title' => 'Rate us again' ) );
liberonda_forms_ok( 'sample_rating' === $saved['doc']['fields'][0]['type'] && 7 === $saved['doc']['fields'][0]['max'] && 'seven is best' === $saved['doc']['fields'][0]['hint'], 'off: a save keeps the field and its settings' );
wp_set_current_user( 1 );
$panel = liberonda_forms_rest( 'GET', "/admin/forms/$rid" );
liberonda_forms_eq( 'sample_rating', $panel[1]['doc']['fields'][0]['type'], 'off: the editor gets the unknown field' );
liberonda_forms_ok( in_array( 'unknown_type', array_column( $panel[1]['issues'], 'code' ), true ), 'off: and is warned' );
$put = liberonda_forms_rest( 'PUT', "/admin/forms/$rid", array( 'doc' => $panel[1]['doc'], 'revision' => $panel[1]['revision'] ) );
liberonda_forms_eq( 7, $put[1]['doc']['fields'][0]['max'], 'off: saving from the editor keeps it' );
wp_set_current_user( 0 );
liberonda_forms_ok( false !== strpos( Forms::render( $rid ), 'liberonda_forms' ), 'off: the form still prints' );
$registry->setValue( null, $all );

// A type that throws never costs a message.
require_once $fixtures . 'liberonda-forms-sample-rating/class-liberonda-forms-sample-rating.php';
class Liberonda_Forms_Test_Broken extends Liberonda\Forms\Api\Field {
	public function type(): string {
		return 'broken';
	}
	public function name(): string {
		return 'Broken';
	}
	public function parse( $raw, array $field ) {
		throw new Error( 'parse' );
	}
	public function validate( $value, array $field, array $ctx ): array {
		throw new Error( 'validate' );
	}
	public function control( array $field, $value, array $ctx ): string {
		throw new Error( 'control' );
	}
}
Fields::register( 'Liberonda_Forms_Test_Broken' );
$frail = Forms::create( array( 'title' => 'Frail', 'fields' => array( array( 'type' => 'broken', 'key' => 'b', 'label' => 'B' ) ) ) );
$GLOBALS['liberonda_forms_test']['forms'][] = $frail['id'];
Forms::publish( $frail['id'] );
liberonda_forms_ok( false !== strpos( Forms::render( $frail['id'] ), '<input' ), 'broken type: printed as text' );
$kept = Entries::submit( $frail['id'], array( 'b' => 'still here' ), array( 'spam_check' => false ) );
liberonda_forms_eq( 'still here', Entries::get( $kept['id'] )['data']['b'], 'broken type: the message is kept' );
$registry->setValue( null, array_diff_key( $registry->getValue(), array( 'broken' => 1 ) ) );

// --- The integration plugin ---
require_once $fixtures . 'liberonda-forms-sample-crm/liberonda-forms-sample-crm.php';
liberonda_forms_sample_crm_register();
liberonda_forms_eq( 'liberonda_forms_integration_class', Integrations::register( 'stdClass' )->get_error_code(), 'not an integration' );
liberonda_forms_eq( 'Sample CRM', Integrations::all()['sample-crm']['name'], 'registered' );
liberonda_forms_eq( array( 'list' ), array_column( Integrations::all()['sample-crm']['settings'], 'key' ), 'a form setting is never a secret' );
liberonda_forms_eq( false, Integrations::all()['sample-crm']['configured'], 'not configured' );
liberonda_forms_eq( 'liberonda_forms_unknown_key', Integrations::save_settings( 'sample-crm', array( 'zzz' => 1 ) )->get_error_code(), 'unknown site setting' );
liberonda_forms_eq( true, Integrations::save_settings( 'sample-crm', array( 'api_key' => 'sk-very-secret', 'account' => 'acme' ) ), 'site settings saved' );
liberonda_forms_eq( 'sk-very-secret', Integrations::settings( 'sample-crm' )['api_key'], 'read by code' );
liberonda_forms_eq( 'liberonda_forms_not_found', Integrations::settings( 'nope' )->get_error_code(), 'unknown integration' );

$evil = Forms::update( $id, array( 'integrations' => array( 'sample-crm' => array( 'enabled' => true, 'settings' => array( 'list' => 'customers', 'evil' => 'x' ) ) ) ) );
liberonda_forms_eq( 'liberonda_forms_unknown_setting', $evil->get_error_code(), 'an unknown setting is said' );
$crm = Forms::update( $id, array( 'integrations' => array( 'sample-crm' => array( 'enabled' => true, 'settings' => array( 'list' => 'customers' ) ) ) ) );
liberonda_forms_eq( array( 'list' => 'customers' ), $crm['doc']['integrations']['sample-crm']['settings'], 'form settings are cleaned' );
Forms::publish( $id );
$sent  = Entries::submit( $id, array( 'email' => 'eve@example.com' ), array( 'spam_check' => false ) );
$state = Integrations::status( $sent['id'] );
liberonda_forms_ok( 1 === count( $state ) && 'queued' === $state[0]['status'] && ! Liberonda_Forms_Sample_Crm::$calls, 'queued, not run in the request of the visitor' );

global $wpdb;
$due = static function () use ( $wpdb, $sent ) {
	$wpdb->update( Liberonda\Forms\Install::table( 'jobs' ), array( 'next_at' => '2000-01-01 00:00:00' ), array( 'entry_id' => $sent['id'] ) );
	Liberonda\Forms\Integrations::run();
	return Integrations::status( $sent['id'] )[0];
};
$first = $due();
liberonda_forms_ok( 'queued' === $first['status'] && 1 === $first['attempts'] && 'Connection refused' === $first['last_error'], 'first failure: an exception' );
liberonda_forms_ok( strtotime( $first['next_at'] . ' UTC' ) > time() + 200, 'tried again later' );
$second = $due();
liberonda_forms_ok( 'queued' === $second['status'] && false === strpos( $second['last_error'], 'sk-very-secret' ), 'second failure, the key is not written down' );
$third = $due();
liberonda_forms_ok( 'done' === $third['status'] && 3 === $third['attempts'] && $third['done_at'], 'third time it works' );
$due();
liberonda_forms_eq( 3, count( Liberonda_Forms_Sample_Crm::$calls ), 'a finished run is never repeated' );
$call = Liberonda_Forms_Sample_Crm::$calls[2];
liberonda_forms_ok( 'eve@example.com' === $call['entry']['data']['email'] && $id === $call['form']['id'] && 'customers' === $call['settings']['list'] && 'sk-very-secret' === $call['settings']['api_key'], 'what run() gets' );
$notes = implode( "\n", array_column( Liberonda\Forms\Entries::notes( $sent['id'] ), 'text' ) );
liberonda_forms_ok( 2 === substr_count( $notes, 'Not sent to Sample CRM' ) && false !== strpos( $notes, 'Contact created.' ) && false === strpos( $notes, 'sk-very-secret' ), 'history of the entry' );
liberonda_forms_eq( 'done', $heard['integration_finished'][2], 'finished hook' );
liberonda_forms_eq( 'liberonda_forms_not_found', Integrations::retry( $sent['id'], 'sample-crm' )->get_error_code(), 'only a failed run is retried' );
$wpdb->update( Liberonda\Forms\Install::table( 'jobs' ), array( 'status' => 'failed' ), array( 'entry_id' => $sent['id'] ) );
liberonda_forms_eq( true, Integrations::retry( $sent['id'], 'sample-crm' ), 'retry' );
liberonda_forms_eq( 'done', $due()['status'], 'and it runs' );

// "Try again" of the entry screen.
$again = static function ( $who, $integration = 'sample-crm' ) use ( $sent ) {
	wp_set_current_user( $who );
	$out = rest_do_request( new WP_REST_Request( 'POST', '/liberonda-forms/v1/admin/entries/' . $sent['id'] . '/integrations/' . $integration . '/retry' ) );
	wp_set_current_user( 0 );
	return array( $out->get_status(), $out->get_data() );
};
$wpdb->update( Liberonda\Forms\Install::table( 'jobs' ), array( 'status' => 'failed' ), array( 'entry_id' => $sent['id'] ) );
$subscriber = wp_insert_user( array( 'user_login' => 'lbf-retry-' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
liberonda_forms_eq( 401, $again( 0 )[0], 'retry: logged out' );
liberonda_forms_eq( 403, $again( $subscriber )[0], 'retry: without liberonda_forms_read_entries' );
liberonda_forms_eq( 'failed', Integrations::status( $sent['id'] )[0]['status'], 'nothing changed' );
liberonda_forms_eq( 404, $again( 1, 'nope' )[0], 'retry: no such run' );
wp_set_current_user( 1 );
$shown = rest_do_request( new WP_REST_Request( 'GET', '/liberonda-forms/v1/admin/entries/' . $sent['id'] . '/integrations' ) )->get_data();
wp_set_current_user( 0 );
liberonda_forms_ok( 'Sample CRM' === $shown['runs'][0]['name'] && 'failed' === $shown['runs'][0]['status'], 'the runs of an entry, with names' );
liberonda_forms_eq( 401, rest_do_request( new WP_REST_Request( 'GET', '/liberonda-forms/v1/admin/entries/' . $sent['id'] . '/integrations' ) )->get_status(), 'runs: logged out' );
$answer = $again( 1 );
liberonda_forms_ok( 200 === $answer[0] && 'queued' === $answer[1]['runs'][0]['status'] && 'sample-crm' === $answer[1]['runs'][0]['integration'], 'retry: the runs as they are now' );
liberonda_forms_eq( 404, $again( 1 )[0], 'retry: only a failed run' );
liberonda_forms_eq( 'done', $due()['status'], 'and it runs again' );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $subscriber );
$everything = wp_json_encode( Forms::get( $id ) ) . Entries::export( array( 'form' => $id, 'format' => 'json' ) ) . Forms::render( $id ) . wp_json_encode( Liberonda\Forms\Forms::published( $id ) );
liberonda_forms_ok( false === strpos( $everything, 'sk-very-secret' ), 'the key is in no form, export or page' );
$private = Liberonda\Forms\Privacy::export( 'eve@example.com' );
liberonda_forms_ok( false !== strpos( wp_json_encode( $private ), 'Sent to Sample CRM' ), 'export of personal data says where it went' );
Entries::delete( $sent['id'], true );
liberonda_forms_eq( array(), Integrations::status( $sent['id'] ), 'erased with the entry' );

// Without a WP-Cron that runs, the request makes the run itself after the answer.
Liberonda_Forms_Sample_Crm::$calls = array( 1, 2 );
Integrations::save_settings( 'sample-crm', array( 'api_key' => 'sk-very-secret' ) );
$inline = Entries::submit( $id, array( 'email' => 'fay@example.com' ), array( 'spam_check' => false ) );
add_filter( 'liberonda_forms_mail_in_background', '__return_false' );
Liberonda\Forms\Integrations::on_shutdown();
liberonda_forms_eq( 'done', Integrations::status( $inline['id'] )[0]['status'], 'run at the end of the request' );
remove_filter( 'liberonda_forms_mail_in_background', '__return_false' );

// The plugin of the integration is off: the run waits, without using up its attempts.
$waits  = Entries::submit( $id, array( 'email' => 'gil@example.com' ), array( 'spam_check' => false ) );
$types  = new ReflectionProperty( 'Liberonda\Forms\Integrations', 'types' );
$types->setAccessible( true );
$known  = $types->getValue();
$types->setValue( null, array() );
$wpdb->update( Liberonda\Forms\Install::table( 'jobs' ), array( 'next_at' => '2000-01-01 00:00:00' ), array( 'entry_id' => $waits['id'] ) );
Liberonda\Forms\Integrations::run();
$state = Integrations::status( $waits['id'] )[0];
liberonda_forms_ok( 'queued' === $state['status'] && 0 === $state['attempts'], 'plugin off: the run waits' );
$types->setValue( null, $known );

// The panel.
liberonda_forms_eq( 401, liberonda_forms_rest( 'GET', '/admin/integrations' )[0], 'logged out' );
wp_set_current_user( 1 );
liberonda_forms_eq( 'sample-crm', liberonda_forms_rest( 'GET', '/admin/integrations' )[1][0]['id'], 'panel list' );
$shown = liberonda_forms_rest( 'GET', '/admin/integrations/sample-crm/settings' )[1];
liberonda_forms_ok( '' === $shown['values']['api_key'] && true === $shown['secret_set']['api_key'], 'the panel never gets the secret' );
liberonda_forms_rest( 'PUT', '/admin/integrations/sample-crm/settings', array( 'values' => array( 'api_key' => '', 'account' => 'new' ) ) );
liberonda_forms_eq( 'sk-very-secret', Integrations::settings( 'sample-crm' )['api_key'], 'an empty box keeps the secret' );
liberonda_forms_rest( 'PUT', '/admin/integrations/sample-crm/settings', array( 'values' => array( 'api_key' => null ) ) );
liberonda_forms_eq( '', Integrations::settings( 'sample-crm' )['api_key'], 'null clears it' );
liberonda_forms_eq( 400, liberonda_forms_rest( 'PUT', '/admin/integrations/sample-crm/settings', array( 'values' => array( 'zzz' => 1 ) ) )[0], 'unknown key' );
liberonda_forms_eq( 404, liberonda_forms_rest( 'GET', '/admin/integrations/nope/settings' )[0], 'unknown integration' );
wp_set_current_user( 0 );

delete_option( 'liberonda_forms_integration_sample-crm' );

// --- The examples of docs/API.md ---
preg_match_all( '/<!-- example: (\w+) -->\s*```php\n(.*?)```/s', file_get_contents( dirname( __DIR__, 2 ) . '/docs/API.md' ), $blocks );
liberonda_forms_eq( array( 'forms', 'submit', 'field', 'integration', 'mail_spam' ), $blocks[1], 'examples of docs/API.md' );
$examples = array_combine( $blocks[1], $blocks[2] );
// One scope, as a reader would paste them one after the other.
eval( $examples['forms'] . $examples['submit'] ); // phpcs:ignore Squiz.PHP.Eval -- our own document.
$GLOBALS['liberonda_forms_test']['forms'][] = $form['id'];
liberonda_forms_ok( 'published' === $form['status'] && '[liberonda_forms id="' . $form['id'] . '"]' === $embed['shortcode'], 'docs: forms' );
liberonda_forms_ok( 'ada@example.com' === $entry['data']['email'] && 1 === $found['total'], 'docs: submit' );
eval( $examples['mail_spam'] ); // phpcs:ignore Squiz.PHP.Eval
liberonda_forms_ok( $ids[0] > 0 && isset( $score['score'] ), 'docs: mail and spam' );
// Both class examples wait for liberonda_forms_loaded, which is past here: fire it again alone.
remove_all_actions( 'liberonda_forms_loaded' );
eval( $examples['field'] ); // phpcs:ignore Squiz.PHP.Eval
do_action( 'liberonda_forms_loaded' );
liberonda_forms_eq( 'Stars', Fields::get( 'acme_stars' )['name'], 'docs: field' );
remove_all_actions( 'liberonda_forms_loaded' );
eval( $examples['integration'] ); // phpcs:ignore Squiz.PHP.Eval
do_action( 'liberonda_forms_loaded' );
liberonda_forms_eq( 'from-the-service', Integrations::settings( 'acme-log' )['token'], 'docs: integration' );
Forms::update( $form['id'], array( 'integrations' => array( 'acme-log' => array( 'enabled' => true ) ) ) );
Forms::publish( $form['id'] );
$logged = Entries::submit( $form['id'], array( 'email' => 'docs@example.com' ), array( 'spam_check' => false ) );
Liberonda\Forms\Integrations::run();
liberonda_forms_eq( (string) $logged['id'], (string) get_option( 'acme_last_sent' ), 'docs: it runs' );
delete_option( 'acme_last_sent' );
delete_option( 'liberonda_forms_integration_acme-log' );
liberonda_forms_eq( $before, get_option( 'liberonda_forms_job_retry' ), 'nothing left waiting' );
liberonda_forms_done();
