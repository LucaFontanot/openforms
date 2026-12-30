<?php
/**
 * The public API, proved with the three sample plugins of tests/fixtures.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';

use OpenForms\Api\Entries;
use OpenForms\Api\Fields;
use OpenForms\Api\Forms;
use OpenForms\Api\Integrations;
use OpenForms\Api\Mail;
use OpenForms\Api\Spam;

$fixtures = dirname( __DIR__ ) . '/fixtures/';
$before   = get_option( 'opf_job_retry' );
add_filter( 'openforms_send_after_response', '__return_false' );
wp_set_current_user( 0 );

$heard = array();
foreach ( array( 'form_created', 'form_saved', 'form_published', 'form_status_changed', 'form_closed', 'form_deleted', 'before_validate', 'entry_created', 'entry_status_changed', 'entry_updated', 'entry_released', 'entry_deleted', 'mail_queued', 'integration_finished' ) as $name ) {
	add_action(
		'openforms_' . $name,
		static function () use ( $name, &$heard ) {
			$heard[ $name ] = func_get_args();
		},
		10,
		5
	);
}
// A listener that fails changes nothing.
add_action(
	'openforms_form_created',
	static function () {
		throw new RuntimeException( 'listener' );
	}
);

opf_eq( '1.0', OPENFORMS_API_VERSION, 'API version' );

// --- The signup plugin ---
require_once $fixtures . 'opf-sample-signup/opf-sample-signup.php';
$run = opf_sample_signup_run();
opf_ok( ! is_wp_error( $run ), 'signup plugin works: ' . ( is_wp_error( $run ) ? $run->get_error_message() : '' ) );
$form  = $run['form'];
$id    = $form['id'];
$entry = $run['entry'];
$GLOBALS['opf_test']['forms'][] = $id;
opf_eq( 'published', $form['status'], 'published' );
opf_eq( 'new', $run['sent']['status'], 'accepted' );
opf_eq( 'message', $run['sent']['confirmation']['type'], 'confirmation returned' );
opf_eq( 'ada@example.com', $entry['data']['email'], 'read back' );
opf_eq( '3', (string) $entry['data']['seats'], 'number read back' );
opf_ok( ! isset( $entry['email_hash'] ) && ! isset( $entry['submission_key'] ), 'internal columns are not public' );
opf_ok( isset( $heard['form_created'], $heard['form_published'], $heard['before_validate'], $heard['entry_created'] ), 'hooks of the signup' );
$again = Entries::submit( $id, array( 'email' => 'ada@example.com' ), array( 'key' => 'signup-ada', 'spam_check' => false ) );
opf_eq( $entry['id'], $again['id'], 'the same key stores one entry' );
$twice = Entries::submit( $id, array( 'email' => 'ada@example.com', 'seats' => 3 ), array( 'spam_check' => false ) );
opf_ok( $twice['id'] !== $entry['id'], 'without a key, code is not a double click' );

$bad = Entries::submit( $id, array( 'email' => 'nobody' ) );
opf_eq( 'opf_invalid', $bad->get_error_code(), 'validation as for a visitor' );
opf_eq( 422, $bad->get_error_data()['status'], 'status 422' );
opf_ok( isset( $bad->get_error_data()['errors']['email'] ) && false !== strpos( $bad->get_error_message(), 'email:' ), 'says which field' );
opf_eq( 'opf_unknown_field', Entries::submit( $id, array( 'nope' => '1' ) )->get_error_code(), 'unknown field refused' );
opf_eq( 'opf_not_found', Entries::submit( 999999, array() )->get_error_code(), 'unknown form' );

// --- Forms ---
opf_eq( 'opf_not_found', Forms::get( 999999 )->get_error_code(), 'get: not found' );
opf_eq( 'opf_unknown_key', Forms::create( array( 'title' => 'x', 'colour' => 'red' ) )->get_error_code(), 'create: unknown key' );
opf_eq( 'opf_field_type', Forms::create( array( 'title' => 'x', 'fields' => array( array( 'type' => 'nope' ) ) ) )->get_error_code(), 'create: unknown type' );
opf_eq( 'opf_unknown_setting', Forms::create( array( 'title' => 'x', 'fields' => array( array( 'type' => 'text', 'colour' => 1 ) ) ) )->get_error_code(), 'create: unknown setting' );
opf_eq( 'opf_duplicate_key', Forms::create( array( 'title' => 'x', 'fields' => array( array( 'type' => 'text', 'key' => 'a' ), array( 'type' => 'text', 'key' => 'a' ) ) ) )->get_error_code(), 'create: a key twice' );
$found = Forms::query( array( 'search' => 'Sample signup' ) );
opf_ok( $found['total'] >= 1 && $found['items'][0]['title'] === 'Sample signup', 'query by title' );
$added = Forms::add_field( $id, array( 'type' => 'text', 'key' => 'note', 'label' => 'Note' ), 0 );
opf_eq( 'note', $added['field']['key'], 'field added' );
opf_eq( 'note', $added['doc']['fields'][0]['key'], 'at position 0' );
opf_ok( $added['changed'], 'the working copy differs' );
opf_eq( 'opf_duplicate_key', Forms::add_field( $id, array( 'type' => 'text', 'key' => 'note' ) )->get_error_code(), 'add: key taken' );
opf_eq( 'Your note', Forms::update_field( $id, 'note', array( 'label' => 'Your note' ) )['field']['label'], 'field changed' );
opf_eq( 'opf_invalid', Forms::update_field( $id, 'note', array( 'key' => 'other' ) )->get_error_code(), 'key stays' );
opf_eq( 'opf_unknown_setting', Forms::update_field( $id, 'note', array( 'colour' => 1 ) )->get_error_code(), 'update_field: unknown setting' );
opf_eq( 'opf_unknown_field', Forms::remove_field( $id, 'nope' )->get_error_code(), 'remove: unknown' );
opf_ok( ! in_array( 'note', array_column( Forms::remove_field( $id, 'note' )['doc']['fields'], 'key' ), true ), 'field removed' );
$old = Forms::get( $id )['revision'];
Forms::update( $id, array( 'settings' => array( 'limit' => array( 'entries' => 50 ) ) ) );
$merged = Forms::get( $id )['doc']['settings'];
opf_ok( 50 === $merged['limit']['entries'] && 'Send' === $merged['submit'], 'settings are merged' );
$conflict = Forms::update( $id, array( 'title' => 'Late' ), $old );
opf_eq( 'opf_conflict', $conflict->get_error_code(), 'an old revision is refused' );
opf_eq( 409, $conflict->get_error_data()['status'], 'conflict status' );
Forms::update( $id, array( 'languages' => array( $merged ? Forms::get( $id )['doc']['language'] : 'en_US', 'it_IT' ), 'translations' => array( 'it_IT' => array( 'title' => 'Iscrizione', 'field.email.label' => 'Posta' ) ) ) );
Forms::update( $id, array( 'translations' => array( 'it_IT' => array( 'title' => 'Adesione', 'field.email.label' => '' ) ) ) );
opf_eq( array( 'title' => 'Adesione' ), Forms::get( $id )['doc']['translations']['it_IT'], 'translations are merged, empty removes' );
$broken = Forms::create( array( 'title' => 'Broken', 'fields' => array() ) );
$GLOBALS['opf_test']['forms'][] = $broken['id'];
$refused = Forms::publish( $broken['id'] );
opf_eq( 'opf_invalid_form', $refused->get_error_code(), 'errors stop publishing' );
opf_ok( (bool) $refused->get_error_data()['issues'], 'with the issues' );
opf_ok( is_array( Forms::check( $broken['id'] ) ) && is_array( Forms::check( array( 'title' => 'x' ) ) ), 'check an id or a document' );
opf_eq( 'opf_status', Forms::set_status( $broken['id'], 'published' )->get_error_code(), 'never published' );
opf_eq( 'closed', Forms::set_status( $id, 'closed' )['status'], 'closed' );
opf_ok( isset( $heard['form_closed'], $heard['form_status_changed'], $heard['form_saved'] ), 'hooks of the forms' );
opf_eq( 'opf_closed', Entries::submit( $id, array( 'email' => 'bo@example.com' ) )->get_error_code(), 'closed form' );
Forms::set_status( $id, 'published' );
$embed = Forms::embed( $id );
opf_eq( "[openforms id=\"$id\"]", $embed['shortcode'], 'shortcode' );
opf_ok( has_block( 'openforms/form', $embed['block'] ), 'block markup' );
opf_ok( false !== strpos( Forms::render( $id ), '<form' ), 'render' );
opf_eq( 'opf_not_found', Forms::render( $broken['id'] )->get_error_code(), 'a draft is not rendered' );
$copy = Forms::duplicate( $id );
opf_eq( 'draft', $copy['status'], 'duplicate is a draft' );
opf_eq( true, Forms::delete( $copy['id'] ), 'delete' );
opf_ok( isset( $heard['form_deleted'] ), 'deleted hook' );

// --- Entries ---
opf_eq( 2, Entries::count( array( 'form' => $id ) ), 'count' );
opf_eq( 2, Entries::query( array( 'form' => $id, 'field' => 'email', 'value' => 'ada@example.com' ) )['total'], 'query by field value' );
opf_eq( 5, (int) Entries::update( $entry['id'], array( 'seats' => '5' ) )['data']['seats'], 'update' );
opf_eq( 'opf_invalid', Entries::update( $entry['id'], array( 'email' => 'x' ) )->get_error_code(), 'update is validated' );
opf_eq( 'opf_unknown_field', Entries::update( $entry['id'], array( 'x' => '' ) )->get_error_code(), 'update: unknown field' );
opf_eq( 'archived', Entries::set_status( $entry['id'], 'archived' )['status'], 'status' );
opf_eq( 'opf_status', Entries::set_status( $entry['id'], 'gone' )->get_error_code(), 'unknown status' );
opf_ok( isset( $heard['entry_status_changed'], $heard['entry_updated'] ) && 'archived' === $heard['entry_status_changed'][1], 'hooks of the entries' );
opf_ok( is_int( Entries::add_note( $entry['id'], 'Called her.' ) ), 'note' );
$csv = Entries::export( array( 'form' => $id ) );
opf_ok( false !== strpos( $csv, 'ada@example.com' ), 'export CSV' );
$filter = static function ( $row ) {
	$row['fields']['email'] = 'redacted';
	return $row;
};
add_filter( 'openforms_export_row', $filter );
$json = json_decode( Entries::export( array( 'form' => $id, 'format' => 'json' ) ), true );
opf_eq( 'redacted', $json[0]['fields']['email'], 'export row filter' );
remove_filter( 'openforms_export_row', $filter );
opf_eq( true, Entries::delete( $twice['id'] ), 'delete moves to trash' );
opf_eq( 'trash', Entries::get( $twice['id'] )['status'], 'in the trash' );
opf_eq( true, Entries::delete( $twice['id'], true ), 'delete for good' );
opf_eq( 'opf_not_found', Entries::get( $twice['id'] )->get_error_code(), 'gone' );
opf_ok( isset( $heard['entry_deleted'] ), 'entry deleted hook' );

// --- Mail ---
opf_eq( 'opf_address', Mail::queue( array( 'to' => 'x', 'subject' => 's', 'message' => 'm' ) )->get_error_code(), 'bad address' );
opf_eq( 'opf_invalid', Mail::queue( array( 'to' => 'a@example.com' ) )->get_error_code(), 'no subject' );
$ids = Mail::queue( array( 'to' => array( 'a@example.com' ), 'subject' => 'Hello', 'message' => 'Text', 'entry_id' => $entry['id'], 'form_id' => $id ) );
opf_ok( 1 === count( $ids ) && $ids[0] > 0, 'queued' );
$log = Mail::log( array( 'entry' => $entry['id'] ) );
opf_ok( 1 === $log['total'] && 'custom' === $log['items'][0]['kind'] && ! isset( $log['items'][0]['body_html'] ), 'log without bodies' );
opf_eq( true, Mail::resend( $ids[0] ), 'resend' );
opf_eq( 'opf_not_found', Mail::resend( 999999 )->get_error_code(), 'resend: unknown' );
opf_eq( 'a@example.com', $heard['mail_queued'][1]['recipient'], 'mail hook' );

// --- Spam ---
$score = Spam::check( $id, array( 'email' => 'ada@example.com' ) );
opf_ok( isset( $score['score'], $score['reasons'], $score['action'] ), 'spam check' );
opf_eq( 2, Entries::count( array( 'form' => $id, 'status' => 'all' ) ) + 1, 'a check stores nothing' );
opf_eq( true, Spam::learn( $entry['id'], 'spam' ), 'learn spam' );
opf_eq( 'spam', Entries::get( $entry['id'] )['status'], 'moved to spam' );
opf_eq( true, Spam::learn( $entry['id'], 'good' ), 'learn good' );
opf_eq( 'read', Entries::get( $entry['id'] )['status'], 'out of spam' );
opf_eq( 'opf_invalid', Spam::learn( $entry['id'], 'maybe' )->get_error_code(), 'verdict' );

// --- The field plugin ---
opf_eq( 'opf_field_class', Fields::register( 'stdClass' )->get_error_code(), 'not a field' );
require_once $fixtures . 'opf-sample-rating/opf-sample-rating.php';
opf_sample_rating_register();
opf_eq( 'Sample rating', Fields::get( 'sample_rating' )['name'], 'type registered' );
opf_eq( 'opf_registered', Fields::register( 'Opf_Sample_Rating' )->get_error_code(), 'twice' );
opf_ok( isset( Fields::types()['text'], Fields::types()['sample_rating'] ), 'types' );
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
$GLOBALS['opf_test']['forms'][] = $rid;
Forms::publish( $rid );
opf_eq( 7, $rated['doc']['fields'][0]['max'], 'its setting is stored' );
opf_ok( false !== strpos( Forms::render( $rid ), 'max="7"' ), 'it prints its control' );
opf_eq( 'sette il massimo', OpenForms\Schema::localize( $rated['doc'], 'it_IT' )['fields'][0]['hint'], 'translation' );
opf_eq( 'opf_invalid', Entries::submit( $rid, array( 'stars' => '9' ) )->get_error_code(), 'its validation' );
$high = Entries::submit( $rid, array( 'stars' => '6', 'why' => 'hidden by the rule' ), array( 'spam_check' => false ) );
$low  = Entries::submit( $rid, array( 'stars' => '2', 'why' => 'slow' ), array( 'spam_check' => false ) );
opf_ok( ! isset( Entries::get( $high['id'] )['data']['why'] ) || '' === Entries::get( $high['id'] )['data']['why'], 'logic hides' );
opf_eq( 'slow', Entries::get( $low['id'] )['data']['why'], 'logic shows' );
opf_ok( false !== strpos( Entries::export( array( 'form' => $rid ) ), '6/7' ), 'its export' );

// The plugin is switched off: in this process, take the type out of the registry.
$registry = new ReflectionProperty( 'OpenForms\Fields', 'types' );
$registry->setAccessible( true );
$all = $registry->getValue();
$off = $all;
unset( $off['sample_rating'] );
$registry->setValue( null, $off );
opf_eq( 6, (int) Entries::get( $high['id'] )['data']['stars'], 'off: answers stay' );
opf_ok( false !== strpos( Entries::export( array( 'form' => $rid ) ), 'Stars' ), 'off: still exported' );
$saved = Forms::update( $rid, array( 'title' => 'Rate us again' ) );
opf_ok( 'sample_rating' === $saved['doc']['fields'][0]['type'] && 7 === $saved['doc']['fields'][0]['max'] && 'seven is best' === $saved['doc']['fields'][0]['hint'], 'off: a save keeps the field and its settings' );
wp_set_current_user( 1 );
$panel = opf_rest( 'GET', "/admin/forms/$rid" );
opf_eq( 'sample_rating', $panel[1]['doc']['fields'][0]['type'], 'off: the editor gets the unknown field' );
opf_ok( in_array( 'unknown_type', array_column( $panel[1]['issues'], 'code' ), true ), 'off: and is warned' );
$put = opf_rest( 'PUT', "/admin/forms/$rid", array( 'doc' => $panel[1]['doc'], 'revision' => $panel[1]['revision'] ) );
opf_eq( 7, $put[1]['doc']['fields'][0]['max'], 'off: saving from the editor keeps it' );
wp_set_current_user( 0 );
opf_ok( false !== strpos( Forms::render( $rid ), 'opf' ), 'off: the form still prints' );
$registry->setValue( null, $all );

// A type that throws never costs a message.
require_once $fixtures . 'opf-sample-rating/class-opf-sample-rating.php';
class Opf_Test_Broken extends OpenForms\Api\Field {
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
Fields::register( 'Opf_Test_Broken' );
$frail = Forms::create( array( 'title' => 'Frail', 'fields' => array( array( 'type' => 'broken', 'key' => 'b', 'label' => 'B' ) ) ) );
$GLOBALS['opf_test']['forms'][] = $frail['id'];
Forms::publish( $frail['id'] );
opf_ok( false !== strpos( Forms::render( $frail['id'] ), '<input' ), 'broken type: printed as text' );
$kept = Entries::submit( $frail['id'], array( 'b' => 'still here' ), array( 'spam_check' => false ) );
opf_eq( 'still here', Entries::get( $kept['id'] )['data']['b'], 'broken type: the message is kept' );
$registry->setValue( null, array_diff_key( $registry->getValue(), array( 'broken' => 1 ) ) );

// --- The integration plugin ---
require_once $fixtures . 'opf-sample-crm/opf-sample-crm.php';
opf_sample_crm_register();
opf_eq( 'opf_integration_class', Integrations::register( 'stdClass' )->get_error_code(), 'not an integration' );
opf_eq( 'Sample CRM', Integrations::all()['sample-crm']['name'], 'registered' );
opf_eq( array( 'list' ), array_column( Integrations::all()['sample-crm']['settings'], 'key' ), 'a form setting is never a secret' );
opf_eq( false, Integrations::all()['sample-crm']['configured'], 'not configured' );
opf_eq( 'opf_unknown_key', Integrations::save_settings( 'sample-crm', array( 'zzz' => 1 ) )->get_error_code(), 'unknown site setting' );
opf_eq( true, Integrations::save_settings( 'sample-crm', array( 'api_key' => 'sk-very-secret', 'account' => 'acme' ) ), 'site settings saved' );
opf_eq( 'sk-very-secret', Integrations::settings( 'sample-crm' )['api_key'], 'read by code' );
opf_eq( 'opf_not_found', Integrations::settings( 'nope' )->get_error_code(), 'unknown integration' );

$evil = Forms::update( $id, array( 'integrations' => array( 'sample-crm' => array( 'enabled' => true, 'settings' => array( 'list' => 'customers', 'evil' => 'x' ) ) ) ) );
opf_eq( 'opf_unknown_setting', $evil->get_error_code(), 'an unknown setting is said' );
$crm = Forms::update( $id, array( 'integrations' => array( 'sample-crm' => array( 'enabled' => true, 'settings' => array( 'list' => 'customers' ) ) ) ) );
opf_eq( array( 'list' => 'customers' ), $crm['doc']['integrations']['sample-crm']['settings'], 'form settings are cleaned' );
Forms::publish( $id );
$sent  = Entries::submit( $id, array( 'email' => 'eve@example.com' ), array( 'spam_check' => false ) );
$state = Integrations::status( $sent['id'] );
opf_ok( 1 === count( $state ) && 'queued' === $state[0]['status'] && ! Opf_Sample_Crm::$calls, 'queued, not run in the request of the visitor' );

global $wpdb;
$due = static function () use ( $wpdb, $sent ) {
	$wpdb->update( OpenForms\Install::table( 'jobs' ), array( 'next_at' => '2000-01-01 00:00:00' ), array( 'entry_id' => $sent['id'] ) );
	OpenForms\Integrations::run();
	return Integrations::status( $sent['id'] )[0];
};
$first = $due();
opf_ok( 'queued' === $first['status'] && 1 === $first['attempts'] && 'Connection refused' === $first['last_error'], 'first failure: an exception' );
opf_ok( strtotime( $first['next_at'] . ' UTC' ) > time() + 200, 'tried again later' );
$second = $due();
opf_ok( 'queued' === $second['status'] && false === strpos( $second['last_error'], 'sk-very-secret' ), 'second failure, the key is not written down' );
$third = $due();
opf_ok( 'done' === $third['status'] && 3 === $third['attempts'] && $third['done_at'], 'third time it works' );
$due();
opf_eq( 3, count( Opf_Sample_Crm::$calls ), 'a finished run is never repeated' );
$call = Opf_Sample_Crm::$calls[2];
opf_ok( 'eve@example.com' === $call['entry']['data']['email'] && $id === $call['form']['id'] && 'customers' === $call['settings']['list'] && 'sk-very-secret' === $call['settings']['api_key'], 'what run() gets' );
$notes = implode( "\n", array_column( OpenForms\Entries::notes( $sent['id'] ), 'text' ) );
opf_ok( 2 === substr_count( $notes, 'Not sent to Sample CRM' ) && false !== strpos( $notes, 'Contact created.' ) && false === strpos( $notes, 'sk-very-secret' ), 'history of the entry' );
opf_eq( 'done', $heard['integration_finished'][2], 'finished hook' );
opf_eq( 'opf_not_found', Integrations::retry( $sent['id'], 'sample-crm' )->get_error_code(), 'only a failed run is retried' );
$wpdb->update( OpenForms\Install::table( 'jobs' ), array( 'status' => 'failed' ), array( 'entry_id' => $sent['id'] ) );
opf_eq( true, Integrations::retry( $sent['id'], 'sample-crm' ), 'retry' );
opf_eq( 'done', $due()['status'], 'and it runs' );

// "Try again" of the entry screen.
$again = static function ( $who, $integration = 'sample-crm' ) use ( $sent ) {
	wp_set_current_user( $who );
	$out = rest_do_request( new WP_REST_Request( 'POST', '/openforms/v1/admin/entries/' . $sent['id'] . '/integrations/' . $integration . '/retry' ) );
	wp_set_current_user( 0 );
	return array( $out->get_status(), $out->get_data() );
};
$wpdb->update( OpenForms\Install::table( 'jobs' ), array( 'status' => 'failed' ), array( 'entry_id' => $sent['id'] ) );
$subscriber = wp_insert_user( array( 'user_login' => 'opf-retry-' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
opf_eq( 401, $again( 0 )[0], 'retry: logged out' );
opf_eq( 403, $again( $subscriber )[0], 'retry: without opf_read_entries' );
opf_eq( 'failed', Integrations::status( $sent['id'] )[0]['status'], 'nothing changed' );
opf_eq( 404, $again( 1, 'nope' )[0], 'retry: no such run' );
wp_set_current_user( 1 );
$shown = rest_do_request( new WP_REST_Request( 'GET', '/openforms/v1/admin/entries/' . $sent['id'] . '/integrations' ) )->get_data();
wp_set_current_user( 0 );
opf_ok( 'Sample CRM' === $shown['runs'][0]['name'] && 'failed' === $shown['runs'][0]['status'], 'the runs of an entry, with names' );
opf_eq( 401, rest_do_request( new WP_REST_Request( 'GET', '/openforms/v1/admin/entries/' . $sent['id'] . '/integrations' ) )->get_status(), 'runs: logged out' );
$answer = $again( 1 );
opf_ok( 200 === $answer[0] && 'queued' === $answer[1]['runs'][0]['status'] && 'sample-crm' === $answer[1]['runs'][0]['integration'], 'retry: the runs as they are now' );
opf_eq( 404, $again( 1 )[0], 'retry: only a failed run' );
opf_eq( 'done', $due()['status'], 'and it runs again' );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $subscriber );
$everything = wp_json_encode( Forms::get( $id ) ) . Entries::export( array( 'form' => $id, 'format' => 'json' ) ) . Forms::render( $id ) . wp_json_encode( OpenForms\Forms::published( $id ) );
opf_ok( false === strpos( $everything, 'sk-very-secret' ), 'the key is in no form, export or page' );
$private = OpenForms\Privacy::export( 'eve@example.com' );
opf_ok( false !== strpos( wp_json_encode( $private ), 'Sent to Sample CRM' ), 'export of personal data says where it went' );
Entries::delete( $sent['id'], true );
opf_eq( array(), Integrations::status( $sent['id'] ), 'erased with the entry' );

// Without a WP-Cron that runs, the request makes the run itself after the answer.
Opf_Sample_Crm::$calls = array( 1, 2 );
Integrations::save_settings( 'sample-crm', array( 'api_key' => 'sk-very-secret' ) );
$inline = Entries::submit( $id, array( 'email' => 'fay@example.com' ), array( 'spam_check' => false ) );
add_filter( 'openforms_mail_in_background', '__return_false' );
OpenForms\Integrations::on_shutdown();
opf_eq( 'done', Integrations::status( $inline['id'] )[0]['status'], 'run at the end of the request' );
remove_filter( 'openforms_mail_in_background', '__return_false' );

// The plugin of the integration is off: the run waits, without using up its attempts.
$waits  = Entries::submit( $id, array( 'email' => 'gil@example.com' ), array( 'spam_check' => false ) );
$types  = new ReflectionProperty( 'OpenForms\Integrations', 'types' );
$types->setAccessible( true );
$known  = $types->getValue();
$types->setValue( null, array() );
$wpdb->update( OpenForms\Install::table( 'jobs' ), array( 'next_at' => '2000-01-01 00:00:00' ), array( 'entry_id' => $waits['id'] ) );
OpenForms\Integrations::run();
$state = Integrations::status( $waits['id'] )[0];
opf_ok( 'queued' === $state['status'] && 0 === $state['attempts'], 'plugin off: the run waits' );
$types->setValue( null, $known );

// The panel.
opf_eq( 401, opf_rest( 'GET', '/admin/integrations' )[0], 'logged out' );
wp_set_current_user( 1 );
opf_eq( 'sample-crm', opf_rest( 'GET', '/admin/integrations' )[1][0]['id'], 'panel list' );
$shown = opf_rest( 'GET', '/admin/integrations/sample-crm/settings' )[1];
opf_ok( '' === $shown['values']['api_key'] && true === $shown['secret_set']['api_key'], 'the panel never gets the secret' );
opf_rest( 'PUT', '/admin/integrations/sample-crm/settings', array( 'values' => array( 'api_key' => '', 'account' => 'new' ) ) );
opf_eq( 'sk-very-secret', Integrations::settings( 'sample-crm' )['api_key'], 'an empty box keeps the secret' );
opf_rest( 'PUT', '/admin/integrations/sample-crm/settings', array( 'values' => array( 'api_key' => null ) ) );
opf_eq( '', Integrations::settings( 'sample-crm' )['api_key'], 'null clears it' );
opf_eq( 400, opf_rest( 'PUT', '/admin/integrations/sample-crm/settings', array( 'values' => array( 'zzz' => 1 ) ) )[0], 'unknown key' );
opf_eq( 404, opf_rest( 'GET', '/admin/integrations/nope/settings' )[0], 'unknown integration' );
wp_set_current_user( 0 );

delete_option( 'opf_integration_sample-crm' );

// --- The examples of docs/API.md ---
preg_match_all( '/<!-- example: (\w+) -->\s*```php\n(.*?)```/s', file_get_contents( dirname( __DIR__, 2 ) . '/docs/API.md' ), $blocks );
opf_eq( array( 'forms', 'submit', 'field', 'integration', 'mail_spam' ), $blocks[1], 'examples of docs/API.md' );
$examples = array_combine( $blocks[1], $blocks[2] );
// One scope, as a reader would paste them one after the other.
eval( $examples['forms'] . $examples['submit'] ); // phpcs:ignore Squiz.PHP.Eval -- our own document.
$GLOBALS['opf_test']['forms'][] = $form['id'];
opf_ok( 'published' === $form['status'] && '[openforms id="' . $form['id'] . '"]' === $embed['shortcode'], 'docs: forms' );
opf_ok( 'ada@example.com' === $entry['data']['email'] && 1 === $found['total'], 'docs: submit' );
eval( $examples['mail_spam'] ); // phpcs:ignore Squiz.PHP.Eval
opf_ok( $ids[0] > 0 && isset( $score['score'] ), 'docs: mail and spam' );
// Both class examples wait for openforms_loaded, which is past here: fire it again alone.
remove_all_actions( 'openforms_loaded' );
eval( $examples['field'] ); // phpcs:ignore Squiz.PHP.Eval
do_action( 'openforms_loaded' );
opf_eq( 'Stars', Fields::get( 'acme_stars' )['name'], 'docs: field' );
remove_all_actions( 'openforms_loaded' );
eval( $examples['integration'] ); // phpcs:ignore Squiz.PHP.Eval
do_action( 'openforms_loaded' );
opf_eq( 'from-the-service', Integrations::settings( 'acme-log' )['token'], 'docs: integration' );
Forms::update( $form['id'], array( 'integrations' => array( 'acme-log' => array( 'enabled' => true ) ) ) );
Forms::publish( $form['id'] );
$logged = Entries::submit( $form['id'], array( 'email' => 'docs@example.com' ), array( 'spam_check' => false ) );
OpenForms\Integrations::run();
opf_eq( (string) $logged['id'], (string) get_option( 'acme_last_sent' ), 'docs: it runs' );
delete_option( 'acme_last_sent' );
delete_option( 'opf_integration_acme-log' );
opf_eq( $before, get_option( 'opf_job_retry' ), 'nothing left waiting' );
opf_done();
