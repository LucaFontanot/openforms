<?php
/**
 * Forms storage and panel routes.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Forms;
use Liberonda\Forms\Install;

global $wpdb;

$doc = array(
	'title'         => 'Core test',
	'fields'        => array( array( 'key' => 'a', 'type' => 'text', 'label' => 'A' ) ),
	'notifications' => array( array( 'to' => array( '{site:email}' ) ) ),
);

// Storage.
$id = liberonda_forms_make( $doc );
liberonda_forms_ok( $id > 0, 'created' );
$form = Forms::get( $id );
liberonda_forms_eq( array( 'id', 'title', 'status', 'doc', 'version', 'revision', 'created_at', 'updated_at', 'entries' ), array_keys( $form ), 'shape' );
liberonda_forms_eq( array( 'draft', 0, 0 ), array( $form['status'], $form['version'], $form['entries'] ), 'new draft' );
liberonda_forms_eq( null, Forms::published( $id ), 'draft not published' );
liberonda_forms_ok( ! Forms::set_status( $id, 'published' ), 'never published' );
liberonda_forms_eq( 1, Forms::publish( $id ), 'version 1' );
liberonda_forms_eq( 'A', Forms::published( $id )['fields'][0]['label'], 'published' );
$changed                       = $form['doc'];
$changed['fields'][0]['label'] = 'B';
liberonda_forms_ok( Forms::save( $id, $changed ), 'saved' );
liberonda_forms_eq( 'A', Forms::published( $id )['fields'][0]['label'], 'visitors keep the version' );
liberonda_forms_eq( 'B', Forms::get( $id )['doc']['fields'][0]['label'], 'working copy' );
liberonda_forms_eq( 2, Forms::publish( $id ), 'version 2' );
liberonda_forms_eq( 2, Forms::published( $id )['version'], 'version in the doc' );
liberonda_forms_eq( 'A', Forms::version( $id, 1 )['fields'][0]['label'], 'old version' );
liberonda_forms_eq( null, Forms::version( $id, 9 ), 'no such version' );
liberonda_forms_ok( ! Forms::save( 999999999, $doc ), 'missing form' );
liberonda_forms_ok( count( Forms::all( array( 'search' => 'Core test' ) ) ) >= 1, 'all' );

// Availability.
$live = Forms::published( $id );
liberonda_forms_eq( array( 'open' => true, 'reason' => '', 'left' => null ), Forms::availability( $id, $live ), 'open' );
$live['settings']['limit']['from'] = '2999-01-01';
liberonda_forms_eq( 'early', Forms::availability( $id, $live )['reason'], 'early' );
$live['settings']['limit']['from']  = '';
$live['settings']['limit']['until'] = '2000-01-01';
liberonda_forms_eq( 'late', Forms::availability( $id, $live )['reason'], 'late' );
$live['settings']['limit']['until'] = current_time( 'Y-m-d' );
liberonda_forms_ok( Forms::availability( $id, $live )['open'], 'the last day counts' );
$live['settings']['limit']['entries'] = 2;
liberonda_forms_eq( 2, Forms::availability( $id, $live )['left'], 'left' );
$entry = static function ( $status ) use ( $wpdb, $id ) {
	$now = gmdate( 'Y-m-d H:i:s' );
	$wpdb->insert(
		Install::table( 'entries' ),
		array(
			'form_id'      => $id,
			'status'       => $status,
			'data'         => '{}',
			'source_url'   => '',
			'spam_reasons' => '[]',
			'created_at'   => $now,
			'updated_at'   => $now,
		)
	);
	return $wpdb->insert_id;
};
$one   = $entry( 'new' );
$entry( 'read' );
$entry( 'quarantine' );
liberonda_forms_eq( array( 'open' => false, 'reason' => 'full', 'left' => 0 ), Forms::availability( $id, $live ), 'full' );
liberonda_forms_eq( 2, Forms::get( $id )['entries'], 'entries counted' );
liberonda_forms_ok( Forms::set_status( $id, 'closed' ), 'close' );
liberonda_forms_eq( 'closed', Forms::availability( $id, $live )['reason'], 'closed' );
liberonda_forms_ok( null !== Forms::published( $id ), 'a closed form keeps its document' );

// Delete takes everything.
$now = gmdate( 'Y-m-d H:i:s' );
$wpdb->insert( Install::table( 'values' ), array( 'entry_id' => $one, 'form_id' => $id, 'field_key' => 'a', 'value' => 'x', 'text_value' => 'x' ) );
$wpdb->insert( Install::table( 'notes' ), array( 'entry_id' => $one, 'text' => 'x', 'created_at' => $now ) );
$wpdb->insert( Install::table( 'mail' ), array( 'entry_id' => $one, 'form_id' => $id, 'recipient' => 'a@example.test', 'subject' => 's', 'body_html' => '', 'body_text' => '', 'headers' => '[]', 'last_error' => '', 'created_at' => $now ) );
liberonda_forms_eq( '', $wpdb->last_error, 'rows inserted' );
liberonda_forms_ok( Forms::delete( $id ), 'deleted' );
liberonda_forms_eq( null, Forms::get( $id ), 'gone' );
foreach ( array( 'versions', 'entries', 'values', 'mail' ) as $table ) {
	liberonda_forms_eq( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d', Install::table( $table ), $id ) ), "no $table left" );
}
liberonda_forms_eq( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id = %d', Install::table( 'notes' ), $one ) ), 'no notes left' );

// Check.
$codes = static function ( array $doc ) {
	$codes = array();
	foreach ( Forms::check( Liberonda\Forms\Schema::sanitize( $doc ) ) as $issue ) {
		$codes[ $issue['code'] ] = $issue['level'];
	}
	return $codes;
};
$rule  = static function ( $key ) {
	return array(
		array(
			'action' => 'show',
			'when'   => array( 'rules' => array( array( 'field' => $key, 'op' => 'filled' ) ) ),
		),
	);
};
$two   = static function ( $first, $second ) {
	return array( 'fields' => array( $first, $second ) );
};
liberonda_forms_eq( array(), $codes( $doc ), 'clean' );
liberonda_forms_eq( array( 'no_input' => 'error', 'no_notification' => 'warning' ), $codes( array() ), 'empty form' );
liberonda_forms_eq( 'error', $codes( array( 'fields' => array( array( 'key' => 'a', 'logic' => $rule( 'zz' ) ) ) ) )['missing_field'], 'missing field' );
liberonda_forms_eq( 'error', $codes( $two( array( 'key' => 'a', 'logic' => $rule( 'b' ) ), array( 'key' => 'b', 'logic' => $rule( 'a' ) ) ) )['circular'], 'two fields' );
liberonda_forms_eq( 'error', $codes( $two( array( 'key' => 's', 'type' => 'section', 'logic' => $rule( 'a' ) ), array( 'key' => 'a' ) ) )['circular'], 'section on its own content' );
liberonda_forms_ok( ! isset( $codes( $two( array( 'key' => 'a' ), array( 'key' => 'b', 'logic' => $rule( 'a' ) ) ) )['circular'] ), 'a chain is fine' );
$warn = $codes( array( 'languages' => array( 'xx_XX' ), 'fields' => $doc['fields'], 'notifications' => array( array( 'name' => 'n' ) ) ) );
liberonda_forms_eq( 'warning', $warn['missing_translations'], 'translations' );
liberonda_forms_eq( 'warning', $warn['no_recipient'], 'recipient' );
$bad = liberonda_forms_make( array() );
liberonda_forms_eq( 0, Forms::publish( $bad ), 'errors stop publishing' );

// A leftover version row does not stop publishing, and the row is read afresh.
$stuck = liberonda_forms_make( $doc, true );
$row   = array( 'form_id' => $stuck, 'version' => 2, 'doc' => '{}', 'created_at' => gmdate( 'Y-m-d H:i:s' ) );
$wpdb->insert( Install::table( 'versions' ), $row );
liberonda_forms_eq( 3, Forms::publish( $stuck ), 'publishes after the highest version' );
liberonda_forms_eq( 3, Forms::published( $stuck )['version'], 'and shows it' );
Forms::get( $stuck );
$fresh                       = Forms::get( $stuck )['doc'];
$fresh['fields'][0]['label'] = 'Fresh';
$wpdb->update( Install::table( 'forms' ), array( 'doc' => wp_json_encode( $fresh ) ), array( 'id' => $stuck ) );
liberonda_forms_eq( 4, Forms::publish( $stuck ), 'publish again' );
liberonda_forms_eq( 'Fresh', Forms::published( $stuck )['fields'][0]['label'], 'not the cached copy' );

// A write that fails leaves nothing half done.
$broken = static function ( $query ) {
	return 0 === strpos( $query, 'UPDATE `' . Install::table( 'forms' ) . '`' ) ? 'UPDATE liberonda_forms_no_such_table SET a = 1' : $query;
};
add_filter( 'query', $broken );
$hide = $wpdb->suppress_errors( true );
liberonda_forms_eq( 0, Forms::publish( $stuck ), 'failed update' );
wp_set_current_user( 1 );
list( $status, $error ) = liberonda_forms_rest( 'POST', "/admin/forms/$stuck/publish" );
liberonda_forms_eq( array( 500, 'liberonda_forms_save' ), array( $status, $error['code'] ), 'its own error' );
wp_set_current_user( 0 );
remove_filter( 'query', $broken );
$wpdb->suppress_errors( $hide );
liberonda_forms_eq( 4, Forms::published( $stuck )['version'], 'still the old version' );
liberonda_forms_eq( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d AND version > 4', Install::table( 'versions' ), $stuck ) ), 'rolled back' );

// A document that cannot be written as JSON is refused, never stored empty.
$huge = array( 'fields' => array( array( 'key' => 'a', 'type' => 'addon_x', 'max' => INF ) ) );
liberonda_forms_eq( 0, Forms::create( $huge ), 'create refuses' );
liberonda_forms_ok( ! Forms::save( $stuck, $huge ), 'save refuses' );
liberonda_forms_eq( 'Fresh', Forms::get( $stuck )['doc']['fields'][0]['label'], 'the old document stays' );
$wpdb->update( Install::table( 'forms' ), array( 'doc' => '{"fields":[{"key":"a","type":"text"},{"key":"b","type":"addon_x","max":1e999}]}' ), array( 'id' => $stuck ) );
wp_cache_delete( 'form_' . $stuck, Forms::GROUP );
liberonda_forms_eq( 0, Forms::publish( $stuck ), 'publish refuses' );
liberonda_forms_eq( 4, Forms::published( $stuck )['version'], 'version unchanged' );

// A title longer than its column is whole in the document.
$title        = str_repeat( 'Titolo lungo è ', 6000 );
$long         = $doc;
$long['title'] = $title;
$id           = liberonda_forms_make( $long );
liberonda_forms_ok( $id > 0, 'long title stored' );
liberonda_forms_eq( trim( $title ), Forms::get( $id )['doc']['title'], 'whole in the document' );
liberonda_forms_ok( mb_strlen( Forms::get( $id )['title'] ) <= 200, 'short in the column' );
$long['title'] = $title . 'x';
liberonda_forms_ok( Forms::save( $id, $long ), 'long title saved' );
liberonda_forms_eq( 1, Forms::publish( $id ), 'and published' );

// Routes.
wp_set_current_user( 0 );
liberonda_forms_eq( 401, liberonda_forms_rest( 'GET', '/admin/forms' )[0], 'visitors are refused' );
liberonda_forms_eq( 401, liberonda_forms_rest( 'PUT', '/admin/settings', array( 'css' => false ) )[0], 'settings refused' );
wp_set_current_user( 1 );
list( $status, $made ) = liberonda_forms_rest( 'POST', '/admin/forms', array( 'doc' => $doc ) );
liberonda_forms_eq( 200, $status, 'create' );
$GLOBALS['liberonda_forms_test']['forms'][] = $made['id'];
list( , $from )                 = liberonda_forms_rest( 'POST', '/admin/forms', array( 'template' => 'contact' ) );
$GLOBALS['liberonda_forms_test']['forms'][] = $from['id'];
liberonda_forms_eq( 'name', $from['doc']['fields'][0]['key'], 'from template' );
liberonda_forms_eq( 400, liberonda_forms_rest( 'POST', '/admin/forms', array( 'template' => 'none' ) )[0], 'unknown template' );
liberonda_forms_eq( 400, liberonda_forms_rest( 'POST', '/admin/forms', array() )[0], 'nothing to create' );
$route = '/admin/forms/' . $made['id'];
liberonda_forms_eq( 200, liberonda_forms_rest( 'GET', $route )[0], 'read' );
$made['doc']['title'] = 'Renamed';
list( , $put )        = liberonda_forms_rest( 'PUT', $route, array( 'doc' => $made['doc'] ) );
liberonda_forms_eq( array( 'Renamed', 'Renamed', array() ), array( $put['title'], $put['doc']['title'], $put['issues'] ), 'update returns doc and issues' );
liberonda_forms_eq( 1, liberonda_forms_rest( 'POST', "$route/publish" )[1]['version'], 'publish' );
list( $status, $error ) = liberonda_forms_rest( 'POST', "/admin/forms/$bad/publish" );
liberonda_forms_eq( array( 422, 'no_input' ), array( $status, $error['data']['issues'][0]['code'] ), 'publish with errors' );
liberonda_forms_eq( 'closed', liberonda_forms_rest( 'POST', "$route/status", array( 'status' => 'closed' ) )[1]['status'], 'status' );
liberonda_forms_eq( 400, liberonda_forms_rest( 'POST', "$route/status", array( 'status' => 'x' ) )[0], 'bad status' );
list( , $copy )                 = liberonda_forms_rest( 'POST', "$route/duplicate" );
$GLOBALS['liberonda_forms_test']['forms'][] = $copy['id'];
liberonda_forms_ok( $copy['id'] !== $made['id'] && 'draft' === $copy['status'], 'duplicate' );
list( , $list ) = liberonda_forms_rest( 'GET', '/admin/forms' );
liberonda_forms_ok( count( $list ) >= 3 && ! isset( $list[0]['doc'] ), 'list without documents' );
list( , $state ) = liberonda_forms_rest( 'POST', '/admin/logic', array( 'doc' => $doc, 'values' => array( 'a' => 'x' ) ) );
liberonda_forms_eq( 'x', $state['a']['value'], 'logic' );
$before = get_option( 'liberonda_forms_settings' );
liberonda_forms_eq( 4, liberonda_forms_rest( 'PUT', '/admin/settings', array( 'spam' => array( 'min_seconds' => 4 ) ) )[1]['spam']['min_seconds'], 'save settings' );
liberonda_forms_eq( 4, liberonda_forms_rest( 'GET', '/admin/settings' )[1]['spam']['min_seconds'], 'read settings' );
update_option( 'liberonda_forms_settings', $before );
liberonda_forms_eq( true, liberonda_forms_rest( 'DELETE', $route )[1]['deleted'], 'delete' );
liberonda_forms_eq( 404, liberonda_forms_rest( 'GET', $route )[0], 'gone' );

// Missing tags, in every place where a tag can stand.
$tagged = static function ( array $doc ) {
	$doc  += array( 'fields' => array( array( 'key' => 'mail', 'type' => 'email', 'label' => 'M' ), array( 'key' => 'who', 'type' => 'name', 'label' => 'N' ) ) );
	$where = array();
	foreach ( Forms::check( Liberonda\Forms\Schema::sanitize( $doc ) ) as $issue ) {
		if ( 'missing_tag' === $issue['code'] ) {
			$where[] = $issue['level'] . ' ' . $issue['where'];
		}
	}
	return $where;
};
$note = array( 'id' => 'n000001', 'to' => array( '{field:mail}', '{site:email}' ), 'reply_to' => 'mail', 'subject' => '{field:who.first} {form:title} {all_fields}', 'message' => '{field:mail} {entry:id}' );
liberonda_forms_eq( array(), $tagged( array( 'notifications' => array( $note ) ) ), 'nothing missing' );
foreach ( array(
	'subject'  => 'x {field:gone}',
	'message'  => '<p>{field:gone.city}</p>',
	'to'       => array( '{field:gone}' ),
	'cc'       => array( '{field:gone}' ),
	'bcc'      => array( '{field:gone}' ),
	'routes'   => array( array( 'to' => '{field:gone}' ) ),
	'reply_to' => 'gone',
) as $place => $value ) {
	liberonda_forms_eq( array( 'warning notification.n000001' ), $tagged( array( 'notifications' => array( array_merge( $note, array( $place => $value ) ) ) ) ), "missing in $place" );
}
liberonda_forms_eq( array( 'warning confirmation.c000001' ), $tagged( array( 'confirmations' => array( array( 'id' => 'c000001', 'message' => 'Hi {field:gone}' ) ) ) ), 'missing in a confirmation' );
liberonda_forms_eq( array( 'warning confirmation.c000001' ), $tagged( array( 'confirmations' => array( array( 'id' => 'c000001', 'type' => 'url', 'url' => 'https://example.test/?a={field:gone}' ) ) ) ), 'missing in an address' );
liberonda_forms_eq( array(), $tagged( array( 'confirmations' => array( array( 'type' => 'page', 'message' => '{field:gone}' ) ) ) ), 'a message that is not shown' );
liberonda_forms_eq( array( 'warning settings.copy' ), $tagged( array( 'settings' => array( 'copy' => array( 'email_field' => 'gone' ) ) ) ), 'missing copy field' );
liberonda_forms_eq( array( 'warning notification.n000001' ), $tagged( array( 'language' => 'en_US', 'languages' => array( 'it_IT' ), 'notifications' => array( $note ), 'translations' => array( 'it_IT' => array( 'notification.n000001.message' => '{field:gone}' ) ) ) ), 'missing in a translation' );

// A choice compared with a value that is not offered, wherever a condition can stand.
$chosen = static function ( array $doc ) {
	$doc += array( 'fields' => array() );
	$doc['fields'] = array_merge(
		array(
			array( 'key' => 'plan', 'type' => 'radio', 'label' => 'P', 'options' => array( array( 'value' => 'Basic', 'label' => 'Basic' ), array( 'value' => 'pro', 'label' => 'Pro' ) ) ),
			array( 'key' => 'extras', 'type' => 'checkboxes', 'label' => 'E', 'options' => array( array( 'value' => 'a', 'label' => 'A' ) ) ),
			array( 'key' => 'ok', 'type' => 'yesno', 'label' => 'Y' ),
			array( 'key' => 'land', 'type' => 'country', 'label' => 'C' ),
			array( 'key' => 'free', 'type' => 'select', 'label' => 'F', 'other' => true, 'options' => array( array( 'value' => 'a', 'label' => 'A' ) ) ),
			array( 'key' => 'word', 'type' => 'text', 'label' => 'W' ),
		),
		$doc['fields']
	);
	$found = array();
	foreach ( Forms::check( Liberonda\Forms\Schema::sanitize( $doc ) ) as $issue ) {
		if ( 'missing_option' === $issue['code'] ) {
			$found[] = implode( ' ', array( $issue['level'], $issue['where'], $issue['field'], $issue['value'] ) );
		}
	}
	return $found;
};
$when   = static function ( $field, $op, $value ) {
	return array( 'match' => 'all', 'rules' => array( array( 'field' => $field, 'op' => $op, 'value' => $value ) ) );
};
$bad    = $when( 'plan', 'is', 'gone' );
$extra  = static function ( array $field ) {
	return array( 'fields' => array( $field + array( 'key' => 'x', 'label' => 'X' ) ) );
};
liberonda_forms_eq( array( 'warning field.x plan gone' ), $chosen( $extra( array( 'type' => 'text', 'logic' => array( array( 'action' => 'show', 'when' => $bad ) ) ) ) ), 'a field rule' );
liberonda_forms_eq( array( 'warning field.x plan gone' ), $chosen( $extra( array( 'type' => 'select', 'options' => array( array( 'value' => '1', 'label' => '1', 'when' => $bad ) ) ) ) ), 'an option rule' );
liberonda_forms_eq( array( 'warning field.x plan gone' ), $chosen( $extra( array( 'type' => 'page', 'logic' => array( array( 'action' => 'show', 'when' => $bad ) ) ) ) ), 'a page condition' );
$note = array( 'id' => 'n000001', 'to' => array( '{site:email}' ) );
liberonda_forms_eq( array( 'warning notification.n000001 plan gone' ), $chosen( array( 'notifications' => array( $note + array( 'when' => $bad ) ) ) ), 'a notification' );
liberonda_forms_eq( array( 'warning notification.n000001 plan gone' ), $chosen( array( 'notifications' => array( $note + array( 'routes' => array( array( 'to' => '{site:email}', 'when' => $bad ) ) ) ) ) ), 'a route' );
$last = array( 'id' => 'c000002', 'message' => 'x' );
liberonda_forms_eq( array( 'warning confirmation.c000001 plan gone' ), $chosen( array( 'confirmations' => array( array( 'id' => 'c000001', 'message' => 'y', 'when' => $bad ), $last ) ) ), 'a confirmation' );
$of = static function ( $group ) use ( $chosen, $extra ) {
	return $chosen( $extra( array( 'type' => 'text', 'logic' => array( array( 'action' => 'show', 'when' => $group ) ) ) ) );
};
liberonda_forms_eq( array( 'warning field.x plan deep' ), $of( array( 'match' => 'any', 'rules' => array( array( 'match' => 'all', 'rules' => array( $when( 'plan', 'not', 'deep' ) ) ) ) ) ), 'nested groups, "not"' );
foreach ( array( 'in', 'not_in' ) as $op ) {
	liberonda_forms_eq( array( 'warning field.x plan old', 'warning field.x plan older' ), $of( $when( 'plan', $op, array( 'pro', 'old', 'basic', 'older' ) ) ), "a list, $op" );
}
liberonda_forms_eq( array( 'warning field.x extras b' ), $of( $when( 'extras', 'is', 'b' ) ), 'checkboxes' );
liberonda_forms_eq( array( 'warning field.x ok yes' ), $of( $when( 'ok', 'is', 'yes' ) ), 'yes or no' );
liberonda_forms_eq( array( 'warning field.x land XX' ), $of( $when( 'land', 'is', 'XX' ) ), 'country' );
foreach ( array( array( 'ok', '1' ), array( 'ok', '0' ), array( 'land', 'IT' ), array( 'land', 'it' ), array( 'plan', ' BASIC ' ), array( 'plan', '' ), array( 'free', 'anything' ), array( 'word', 'anything' ), array( 'nobody', 'x' ) ) as $case ) {
	liberonda_forms_eq( array(), $of( $when( $case[0], 'is', $case[1] ) ), "valid: $case[0] '$case[1]'" );
}
foreach ( array( 'contains', 'not_contains', 'starts', 'ends', 'gt', 'gte', 'lt', 'lte', 'empty', 'filled' ) as $op ) {
	liberonda_forms_eq( array(), $of( $when( 'plan', $op, 'gone' ) ), "not for $op" );
}

// Revision, changed, check and names.
wp_set_current_user( 1 );
list( , $made )                 = liberonda_forms_rest( 'POST', '/admin/forms', array( 'doc' => $doc ) );
$GLOBALS['liberonda_forms_test']['forms'][] = $made['id'];
$route                          = '/admin/forms/' . $made['id'];
liberonda_forms_eq( array( true, true ), array( 1 === preg_match( '/^[0-9a-f]{16}$/', $made['revision'] ), $made['changed'] ), 'a new form' );
list( , $published ) = liberonda_forms_rest( 'POST', "$route/publish", array( 'revision' => $made['revision'] ) );
liberonda_forms_eq( array( 1, false, $made['revision'] ), array( $published['version'], $published['changed'], $published['revision'] ), 'published' );
$edit          = Forms::get( $made['id'] )['doc'];
$edit['title'] = 'Mine';
list( $status, $mine ) = liberonda_forms_rest( 'PUT', $route, array( 'doc' => $edit, 'revision' => $made['revision'] ) );
liberonda_forms_eq( array( 200, true ), array( $status, $mine['changed'] ), 'saved with the right revision' );
liberonda_forms_ok( $mine['revision'] !== $made['revision'], 'a new revision' );
$edit['title']          = 'Theirs';
list( $status, $error ) = liberonda_forms_rest( 'PUT', $route, array( 'doc' => $edit, 'revision' => $made['revision'] ) );
liberonda_forms_eq( array( 409, 'liberonda_forms_conflict', $mine['revision'] ), array( $status, $error['code'], $error['data']['revision'] ), 'stale save' );
liberonda_forms_ok( ! empty( $error['data']['updated_at'] ), 'says when' );
liberonda_forms_eq( 'Mine', Forms::get( $made['id'] )['title'], 'nothing written' );
list( $status, $error ) = liberonda_forms_rest( 'POST', "$route/publish", array( 'revision' => $made['revision'] ) );
liberonda_forms_eq( array( 409, 'liberonda_forms_conflict' ), array( $status, $error['code'] ), 'stale publish' );
liberonda_forms_eq( 1, Forms::get( $made['id'] )['version'], 'not published' );
liberonda_forms_eq( 200, liberonda_forms_rest( 'PUT', $route, array( 'doc' => $edit, 'revision' => $made['revision'], 'force' => true ) )[0], 'forced' );
$edit['title'] = 'No revision';
liberonda_forms_eq( 200, liberonda_forms_rest( 'PUT', $route, array( 'doc' => $edit ) )[0], 'without a revision' );
list( , $again ) = liberonda_forms_rest( 'POST', "$route/publish" );
liberonda_forms_eq( array( 2, false ), array( $again['version'], $again['changed'] ), 'publish without a revision' );
liberonda_forms_eq( false, liberonda_forms_rest( 'GET', $route )[1]['changed'], 'unchanged when read' );

$count                    = count( Forms::all( array( 'per_page' => 1000 ) ) );
list( $status, $checked ) = liberonda_forms_rest( 'POST', '/admin/forms/check', array( 'doc' => array() ) );
liberonda_forms_eq( array( 200, array( 'issues' ), 'no_input' ), array( $status, array_keys( $checked ), $checked['issues'][0]['code'] ), 'check' );
liberonda_forms_eq( $count, count( Forms::all( array( 'per_page' => 1000 ) ) ), 'check saves nothing' );
list( $status, $names ) = liberonda_forms_rest( 'GET', '/admin/forms/names' );
liberonda_forms_ok( 200 === $status && in_array( array( 'id' => $made['id'], 'title' => 'No revision' ), $names, true ), 'names' );
wp_set_current_user( 0 );
liberonda_forms_eq( 401, liberonda_forms_rest( 'GET', '/admin/forms/names' )[0], 'names need a capability' );
liberonda_forms_eq( 401, liberonda_forms_rest( 'POST', '/admin/forms/check', array( 'doc' => array() ) )[0], 'check needs a capability' );
$reader = wp_insert_user( array( 'user_login' => 'lbf-reader-' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
get_user_by( 'id', $reader )->add_cap( 'liberonda_forms_read_entries' );
wp_set_current_user( $reader );
liberonda_forms_eq( 200, liberonda_forms_rest( 'GET', '/admin/forms/names' )[0], 'who reads entries gets the names' );
liberonda_forms_eq( 403, liberonda_forms_rest( 'GET', '/admin/forms' )[0], 'but not the forms' );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $reader );
wp_set_current_user( 1 );

// Real parallel requests with the same revision: one wins, the others are told, nothing is lost.
global $wpdb;
list( $password, $item ) = WP_Application_Passwords::create_new_application_password( 1, array( 'name' => 'lbf-test-' . wp_rand() ) );
$home                    = wp_parse_url( home_url() );
$host                    = $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
for ( $round = 1; $round <= 4; $round++ ) {
	wp_cache_delete( 'form_' . $made['id'], Forms::GROUP );
	$revision = Forms::get( $made['id'] )['revision'];
	$multi    = curl_multi_init();
	$handles  = array();
	for ( $i = 0; $i < 6; $i++ ) {
		$body          = $edit;
		$body['title'] = "Round $round writer $i";
		$curl          = curl_init( 'http://wordpress/?rest_route=/liberonda-forms/v1' . $route );
		curl_setopt_array(
			$curl,
			array(
				CURLOPT_CUSTOMREQUEST  => 'PUT',
				CURLOPT_POSTFIELDS     => wp_json_encode( array( 'doc' => $body, 'revision' => $revision ) ),
				CURLOPT_HTTPHEADER     => array( "Host: $host", 'Content-Type: application/json', 'Authorization: Basic ' . base64_encode( 'admin:' . $password ) ),
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT        => 60,
			)
		);
		curl_multi_add_handle( $multi, $curl );
		$handles[] = $curl;
	}
	do {
		curl_multi_exec( $multi, $running );
		curl_multi_select( $multi );
	} while ( $running );
	$codes  = array();
	$winner = '';
	foreach ( $handles as $curl ) {
		$code    = curl_getinfo( $curl, CURLINFO_HTTP_CODE );
		$codes[] = $code;
		if ( 200 === $code ) {
			$winner = json_decode( curl_multi_getcontent( $curl ), true )['title'];
		}
		curl_multi_remove_handle( $multi, $curl );
	}
	sort( $codes );
	liberonda_forms_eq( array( 200, 409, 409, 409, 409, 409 ), $codes, "round $round: one wins" );
	$stored = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT doc FROM %i WHERE id = %d', Liberonda\Forms\Install::table( 'forms' ), $made['id'] ) ), true );
	liberonda_forms_eq( $winner, $stored['title'], "round $round: the winner is stored" );
}
WP_Application_Passwords::delete_application_password( 1, $item['uuid'] );

// The panel is told when visitors seem to come through an undeclared proxy; nothing stores it.
wp_set_current_user( 1 );
$kept = get_option( 'liberonda_forms_settings' );
list( , $got ) = liberonda_forms_rest( 'GET', '/admin/settings' );
liberonda_forms_eq( Liberonda\Forms\Spam\Counter::proxy_suspected(), $got['proxy_suspected'], 'proxy_suspected' );
list( $status, $got ) = liberonda_forms_rest( 'PUT', '/admin/settings', array( 'proxy_suspected' => 'x' ) );
liberonda_forms_ok( 200 === $status && is_bool( $got['proxy_suspected'] ), 'also after saving' );
liberonda_forms_ok( ! array_key_exists( 'proxy_suspected', get_option( 'liberonda_forms_settings' ) ), 'never saved' );
update_option( 'liberonda_forms_settings', $kept );

// Messages waiting outside the queue leave with their form. A list of its own: the site has one too.
$gone                          = liberonda_forms_make( array( 'title' => 'Spill ' . wp_generate_password( 6, false ) ) );
$real_option                   = Liberonda\Forms\Mail_Spill::$option;
Liberonda\Forms\Mail_Spill::$option = 'lbftest_spill';
update_option( 'lbftest_spill', array( array( 'uid' => 'a', 'form_id' => $gone ), array( 'uid' => 'b', 'form_id' => $gone + 1 ) ), false );
Liberonda\Forms\Forms::delete( $gone );
liberonda_forms_eq( array( 'b' ), array_column( Liberonda\Forms\Mail_Spill::items(), 'uid' ), 'a deleted form takes its waiting messages' );
delete_option( 'lbftest_spill' );
Liberonda\Forms\Mail_Spill::$option = $real_option;

// What goes with a form, the count of a filter and a field whose plugin is off.
$word   = 'Total ' . wp_generate_password( 8, false );
$first  = liberonda_forms_make( array( 'title' => "$word a", 'fields' => array( array( 'key' => 'x', 'type' => 'addon_gone', 'label' => 'Stars' ) ) ) );
$second = liberonda_forms_make( array( 'title' => "$word b" ) );
liberonda_forms_eq( 2, Liberonda\Forms\Forms::total( array( 'search' => $word ) ), 'total by title' );
liberonda_forms_eq( 0, Liberonda\Forms\Forms::total( array( 'search' => $word, 'status' => 'published' ) ), 'total by status' );
$found = array_column( Liberonda\Forms\Forms::check( Liberonda\Forms\Forms::get( $first )['doc'] ), 'field', 'code' );
liberonda_forms_eq( 'x', isset( $found['unknown_type'] ) ? $found['unknown_type'] : null, 'a type of a plugin that is off' );

global $wpdb;
$jobs = Liberonda\Forms\Install::table( 'jobs' );
$now  = current_time( 'mysql', true );
$wpdb->insert( $jobs, array( 'entry_id' => 2000000000 + $second, 'form_id' => $second, 'integration' => 'lbftest', 'last_error' => '', 'next_at' => '2099-01-01 00:00:00', 'created_at' => $now ) );
update_option( 'liberonda_forms_form_log_' . $second, array( 'a line' ), false );
Liberonda\Forms\Forms::delete( $second );
liberonda_forms_eq( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d', $jobs, $second ) ), 'waiting runs go with the form' );
liberonda_forms_eq( false, get_option( 'liberonda_forms_form_log_' . $second ), 'its history too' );

// A translation follows its original: rewritten originals are shown until the translation is redone.
$said = liberonda_forms_make(
	array(
		'language'     => 'en_US',
		'languages'    => array( 'en_US', 'it_IT' ),
		'title'        => 'Marks ' . wp_generate_password( 6, false ),
		'fields'       => array( array( 'key' => 'x', 'type' => 'text', 'label' => 'Name' ) ),
		'translations' => array( 'it_IT' => array( 'field.x.label' => 'Nome' ) ),
	)
);
$read = static function () use ( $said ) {
	return Liberonda\Forms\Forms::get( $said )['doc'];
};
$show = static function () use ( $read ) {
	return Liberonda\Forms\Schema::localize( $read(), 'it_IT' )['fields'][0]['label'];
};
liberonda_forms_eq( 'Nome', $show(), 'a new translation is shown' );
$early                       = $read();
$early['fields'][0]['label'] = 'Surname';
Liberonda\Forms\Forms::save( $said, $early );
liberonda_forms_eq( 'Surname', $show(), 'the original once it has changed' );
liberonda_forms_eq( 'Nome', $read()['translations']['it_IT']['field.x.label'], 'the old translation is kept' );
$dropped = $read();
unset( $dropped['translation_sources'] );
Liberonda\Forms\Forms::save( $said, $dropped );
liberonda_forms_eq( 'Surname', $show(), 'a save without the marks does not revive it' );
$again = $read();

$again['translations']['it_IT']['field.x.label'] = 'Cognome';
Liberonda\Forms\Forms::save( $said, $again );
liberonda_forms_eq( 'Cognome', $show(), 'rewritten in the editor, which sends the old mark' );
Liberonda\Forms\Forms::save( $said, $again );
liberonda_forms_eq( 'Cognome', $show(), 'and again, by an editor that did not read the form again' );
$early                       = $read();
$early['fields'][0]['label'] = 'Family name';
Liberonda\Forms\Forms::save( $said, $early );
$sure = $read();

$sure['translation_sources']['it_IT']['field.x.label'] = Liberonda\Forms\Schema::source_hash( 'Family name' );
Liberonda\Forms\Forms::save( $said, $sure );
liberonda_forms_eq( 'Cognome', $show(), 'confirmed as still right' );
liberonda_forms_ok( get_role( 'administrator' )->has_cap( 'liberonda_forms_translate_forms' ), 'administrators may translate' );

// Files of the media library: only those a person may read get into a form.
$tag    = strtolower( wp_generate_password( 6, false ) );
$secret = wp_insert_post( array( 'post_title' => "lbfmedia $tag", 'post_status' => 'private', 'post_author' => 1 ) );
$media  = static function ( $parent ) use ( $tag ) {
	return wp_insert_attachment( array( 'post_title' => "lbfmedia $tag", 'post_mime_type' => 'image/png', 'post_author' => 1 ), false, $parent );
};
$closed = $media( $secret );
$open   = $media( 0 );
$sent   = $media( 0 );
$wpdb->insert( Install::table( 'files' ), array( 'uid' => md5( $tag ), 'form_id' => 0, 'entry_id' => 0, 'field_key' => 'cv', 'name' => 'cv.png', 'path' => '', 'mime' => 'image/png', 'size' => 1, 'status' => 'kept', 'created_at' => gmdate( 'Y-m-d H:i:s' ), 'media_id' => $sent ) );
liberonda_forms_eq( '', $wpdb->last_error, 'a file of a visitor' );
$who   = get_current_user_id();
$maker = wp_insert_user( array( 'user_login' => "lbfmedia$tag", 'user_pass' => wp_generate_password(), 'user_email' => "lbfmedia-$tag@example.test", 'role' => 'subscriber' ) );
get_user_by( 'id', $maker )->add_cap( 'liberonda_forms_manage_forms' );
wp_set_current_user( $maker );
// One document for every place that holds a file.
$places = static function ( $id ) {
	$fields = array( array( 'key' => 'a', 'type' => 'text', 'label' => 'A' ) );
	return array(
		'attachment' => array( 'fields' => $fields, 'notifications' => array( array( 'id' => 'n00000a', 'subject' => 'S', 'attach' => array( 'files' => array( $id ) ) ) ) ),
		'block'      => array( 'fields' => $fields, 'notifications' => array( array( 'id' => 'n00000a', 'subject' => 'S', 'format' => 'blocks', 'blocks' => array( array( 'type' => 'columns', 'columns' => array( array( array( 'type' => 'image', 'image' => $id ) ), array() ) ) ) ) ) ),
		'mail logo'  => array( 'fields' => $fields, 'settings' => array( 'mail' => array( 'logo' => $id ) ) ),
		'download'   => array( 'fields' => $fields, 'settings' => array( 'download' => array( 'files' => array( array( 'kind' => 'media', 'name' => 'F', 'ref' => (string) $id ) ) ) ) ),
		'pdf'        => array( 'fields' => $fields, 'settings' => array( 'pdf' => array( 'logo' => $id ) ) ),
		'picture'    => array( 'fields' => array( array( 'key' => 'p', 'type' => 'image', 'image' => $id ) ) ),
		'option'     => array( 'fields' => array( array( 'key' => 'o', 'type' => 'radio', 'label' => 'O', 'options' => array( array( 'value' => 'x', 'label' => 'X', 'image' => $id ) ) ) ) ),
		'design'     => array( 'fields' => $fields, 'design' => array( 'background_image' => $id ) ),
	);
};
foreach ( $places( $closed ) as $name => $with ) {
	list( $status, $said ) = liberonda_forms_rest( 'POST', '/admin/forms', array( 'doc' => $with ) );
	liberonda_forms_eq( array( 403, 'liberonda_forms_media' ), array( $status, isset( $said['code'] ) ? $said['code'] : '' ), "$name: not the file of a private post" );
}
liberonda_forms_eq( 403, liberonda_forms_rest( 'POST', '/admin/forms', array( 'doc' => $places( $sent )['attachment'] ) )[0], 'nor one that a visitor sent' );
liberonda_forms_eq( 403, liberonda_forms_rest( 'POST', '/admin/forms', array( 'doc' => $places( $secret )['attachment'] ) )[0], 'nor something that is no file' );
list( $status, $made ) = liberonda_forms_rest( 'POST', '/admin/forms', array( 'doc' => $places( $open )['attachment'] ) );
liberonda_forms_ok( 200 === $status && array( $open ) === $made['doc']['notifications'][0]['attach']['files'], 'a file anybody may read' );
$GLOBALS['liberonda_forms_test']['forms'][] = $made['id'];
liberonda_forms_eq( 403, liberonda_forms_rest( 'PUT', '/admin/forms/' . $made['id'], array( 'doc' => $places( $closed )['download'] ) )[0], 'nor by saving again' );
$old = liberonda_forms_make( $places( $closed )['attachment'] );
liberonda_forms_eq( 200, liberonda_forms_rest( 'PUT', "/admin/forms/$old", array( 'doc' => array( 'title' => 'New name' ) + $places( $closed )['attachment'] ) )[0], 'a form that has the file already keeps working' );
// Another site has other files under the same numbers: also what may be read is left out, by name.
foreach ( array( 'attachment', 'block', 'mail logo', 'picture', 'option', 'design' ) as $name ) {
	$in  = Liberonda\Forms\Transfer::import( wp_json_encode( array( 'liberonda_forms' => Liberonda\Forms\Transfer::FORMAT, 'form' => $places( $open )[ $name ] ) ) );
	$got = is_wp_error( $in ) ? array() : Forms::get( $in['id'] )['doc'];
	liberonda_forms_ok( $got && in_array( 'media', array_column( $in['left_out'], 'code' ), true ) && array() === Liberonda\Forms\Media_Check::ids( $got ), "$name: an import leaves the file out and says so" );
	$GLOBALS['liberonda_forms_test']['forms'][] = $got ? $in['id'] : 0;
}
$got = array();
Liberonda\Forms\Media_Check::portable( Liberonda\Forms\Schema::sanitize( $places( $open )['picture'] ), $got );
liberonda_forms_ok( 1 === count( $got ) && false !== strpos( $got[0], '"p"' ), 'the field is named' );
// Drawing a draft: the picture of a private post shows only where the stored form has it.
$file = static function ( $url, $id ) use ( $closed ) {
	return $id === $closed ? 'https://example.test/lbf-closed.png' : $url;
};
add_filter( 'wp_get_attachment_url', $file, 10, 2 );
update_post_meta( $closed, '_wp_attached_file', 'lbf-closed.png' );
$draws = static function ( array $body ) {
	list( $status, $out ) = liberonda_forms_rest( 'POST', '/admin/render', $body );
	return 200 === $status ? false !== strpos( $out['html'], 'lbf-closed.png' ) : $status;
};
$drawn = liberonda_forms_make( $places( $closed )['picture'] );
$draft = $places( $closed )['picture'];
liberonda_forms_eq( array( false, false, true, true ), array( $draws( array( 'doc' => $draft ) ), $draws( array( 'doc' => $draft, 'id' => $made['id'] ) ), $draws( array( 'doc' => $draft, 'id' => $drawn ) ), $draws( array( 'form' => $drawn ) ) ), 'a drawing gives away no other picture' );
add_filter( 'image_downsize', $large = static function ( $out, $id ) {
	return array( "https://example.test/lbf-look-$id.png", 10, 10, false );
}, 10, 2 );
$looks = wp_json_encode( liberonda_forms_rest( 'POST', '/admin/render/looks', array( 'designs' => array( array( 'background_image' => $closed ), array( 'background_image' => $open ) ) ) )[1] );
liberonda_forms_eq( array( false, true ), array( false !== strpos( $looks, "lbf-look-$closed.png" ), false !== strpos( $looks, "lbf-look-$open.png" ) ), 'nor does the look of a design' );
remove_filter( 'image_downsize', $large, 10 );
remove_filter( 'wp_get_attachment_url', $file, 10 );
$left = array();
Liberonda\Forms\Media_Check::without( Liberonda\Forms\Schema::sanitize( $places( $closed )['block'] ), null, $left );
liberonda_forms_eq( array( $closed ), $left, 'a preview goes without it' );
get_user_by( 'id', $maker )->add_cap( 'liberonda_forms_read_entries' );
clean_user_cache( $maker );
wp_set_current_user( 0 );
wp_set_current_user( $maker );
liberonda_forms_eq( null, Liberonda\Forms\Media_Check::refused( Liberonda\Forms\Schema::sanitize( $places( $sent )['attachment'] ) ), 'who reads entries may use what a visitor sent' );
wp_set_current_user( $who );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $maker );
$wpdb->delete( Install::table( 'files' ), array( 'uid' => md5( $tag ) ) );
foreach ( array( $closed, $open, $sent, $secret ) as $gone ) {
	wp_delete_post( $gone, true );
}

liberonda_forms_done();
