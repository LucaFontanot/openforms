<?php
/**
 * Forms storage and panel routes.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';

use OpenForms\Forms;
use OpenForms\Install;

global $wpdb;

$doc = array(
	'title'         => 'Core test',
	'fields'        => array( array( 'key' => 'a', 'type' => 'text', 'label' => 'A' ) ),
	'notifications' => array( array( 'to' => array( '{site:email}' ) ) ),
);

// Storage.
$id = opf_form( $doc );
opf_ok( $id > 0, 'created' );
$form = Forms::get( $id );
opf_eq( array( 'id', 'title', 'status', 'doc', 'version', 'revision', 'created_at', 'updated_at', 'entries' ), array_keys( $form ), 'shape' );
opf_eq( array( 'draft', 0, 0 ), array( $form['status'], $form['version'], $form['entries'] ), 'new draft' );
opf_eq( null, Forms::published( $id ), 'draft not published' );
opf_ok( ! Forms::set_status( $id, 'published' ), 'never published' );
opf_eq( 1, Forms::publish( $id ), 'version 1' );
opf_eq( 'A', Forms::published( $id )['fields'][0]['label'], 'published' );
$changed                       = $form['doc'];
$changed['fields'][0]['label'] = 'B';
opf_ok( Forms::save( $id, $changed ), 'saved' );
opf_eq( 'A', Forms::published( $id )['fields'][0]['label'], 'visitors keep the version' );
opf_eq( 'B', Forms::get( $id )['doc']['fields'][0]['label'], 'working copy' );
opf_eq( 2, Forms::publish( $id ), 'version 2' );
opf_eq( 2, Forms::published( $id )['version'], 'version in the doc' );
opf_eq( 'A', Forms::version( $id, 1 )['fields'][0]['label'], 'old version' );
opf_eq( null, Forms::version( $id, 9 ), 'no such version' );
opf_ok( ! Forms::save( 999999999, $doc ), 'missing form' );
opf_ok( count( Forms::all( array( 'search' => 'Core test' ) ) ) >= 1, 'all' );

// Availability.
$live = Forms::published( $id );
opf_eq( array( 'open' => true, 'reason' => '', 'left' => null ), Forms::availability( $id, $live ), 'open' );
$live['settings']['limit']['from'] = '2999-01-01';
opf_eq( 'early', Forms::availability( $id, $live )['reason'], 'early' );
$live['settings']['limit']['from']  = '';
$live['settings']['limit']['until'] = '2000-01-01';
opf_eq( 'late', Forms::availability( $id, $live )['reason'], 'late' );
$live['settings']['limit']['until'] = current_time( 'Y-m-d' );
opf_ok( Forms::availability( $id, $live )['open'], 'the last day counts' );
$live['settings']['limit']['entries'] = 2;
opf_eq( 2, Forms::availability( $id, $live )['left'], 'left' );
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
opf_eq( array( 'open' => false, 'reason' => 'full', 'left' => 0 ), Forms::availability( $id, $live ), 'full' );
opf_eq( 2, Forms::get( $id )['entries'], 'entries counted' );
opf_ok( Forms::set_status( $id, 'closed' ), 'close' );
opf_eq( 'closed', Forms::availability( $id, $live )['reason'], 'closed' );
opf_ok( null !== Forms::published( $id ), 'a closed form keeps its document' );

// Delete takes everything.
$now = gmdate( 'Y-m-d H:i:s' );
$wpdb->insert( Install::table( 'values' ), array( 'entry_id' => $one, 'form_id' => $id, 'field_key' => 'a', 'value' => 'x', 'text_value' => 'x' ) );
$wpdb->insert( Install::table( 'notes' ), array( 'entry_id' => $one, 'text' => 'x', 'created_at' => $now ) );
$wpdb->insert( Install::table( 'mail' ), array( 'entry_id' => $one, 'form_id' => $id, 'recipient' => 'a@example.test', 'subject' => 's', 'body_html' => '', 'body_text' => '', 'headers' => '[]', 'last_error' => '', 'created_at' => $now ) );
opf_eq( '', $wpdb->last_error, 'rows inserted' );
opf_ok( Forms::delete( $id ), 'deleted' );
opf_eq( null, Forms::get( $id ), 'gone' );
foreach ( array( 'versions', 'entries', 'values', 'mail' ) as $table ) {
	opf_eq( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d', Install::table( $table ), $id ) ), "no $table left" );
}
opf_eq( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id = %d', Install::table( 'notes' ), $one ) ), 'no notes left' );

// Check.
$codes = static function ( array $doc ) {
	$codes = array();
	foreach ( Forms::check( OpenForms\Schema::sanitize( $doc ) ) as $issue ) {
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
opf_eq( array(), $codes( $doc ), 'clean' );
opf_eq( array( 'no_input' => 'error', 'no_notification' => 'warning' ), $codes( array() ), 'empty form' );
opf_eq( 'error', $codes( array( 'fields' => array( array( 'key' => 'a', 'logic' => $rule( 'zz' ) ) ) ) )['missing_field'], 'missing field' );
opf_eq( 'error', $codes( $two( array( 'key' => 'a', 'logic' => $rule( 'b' ) ), array( 'key' => 'b', 'logic' => $rule( 'a' ) ) ) )['circular'], 'two fields' );
opf_eq( 'error', $codes( $two( array( 'key' => 's', 'type' => 'section', 'logic' => $rule( 'a' ) ), array( 'key' => 'a' ) ) )['circular'], 'section on its own content' );
opf_ok( ! isset( $codes( $two( array( 'key' => 'a' ), array( 'key' => 'b', 'logic' => $rule( 'a' ) ) ) )['circular'] ), 'a chain is fine' );
$warn = $codes( array( 'languages' => array( 'xx_XX' ), 'fields' => $doc['fields'], 'notifications' => array( array( 'name' => 'n' ) ) ) );
opf_eq( 'warning', $warn['missing_translations'], 'translations' );
opf_eq( 'warning', $warn['no_recipient'], 'recipient' );
$bad = opf_form( array() );
opf_eq( 0, Forms::publish( $bad ), 'errors stop publishing' );

// A leftover version row does not stop publishing, and the row is read afresh.
$stuck = opf_form( $doc, true );
$row   = array( 'form_id' => $stuck, 'version' => 2, 'doc' => '{}', 'created_at' => gmdate( 'Y-m-d H:i:s' ) );
$wpdb->insert( Install::table( 'versions' ), $row );
opf_eq( 3, Forms::publish( $stuck ), 'publishes after the highest version' );
opf_eq( 3, Forms::published( $stuck )['version'], 'and shows it' );
Forms::get( $stuck );
$fresh                       = Forms::get( $stuck )['doc'];
$fresh['fields'][0]['label'] = 'Fresh';
$wpdb->update( Install::table( 'forms' ), array( 'doc' => wp_json_encode( $fresh ) ), array( 'id' => $stuck ) );
opf_eq( 4, Forms::publish( $stuck ), 'publish again' );
opf_eq( 'Fresh', Forms::published( $stuck )['fields'][0]['label'], 'not the cached copy' );

// A write that fails leaves nothing half done.
$broken = static function ( $query ) {
	return 0 === strpos( $query, 'UPDATE `' . Install::table( 'forms' ) . '`' ) ? 'UPDATE opf_no_such_table SET a = 1' : $query;
};
add_filter( 'query', $broken );
$hide = $wpdb->suppress_errors( true );
opf_eq( 0, Forms::publish( $stuck ), 'failed update' );
wp_set_current_user( 1 );
list( $status, $error ) = opf_rest( 'POST', "/admin/forms/$stuck/publish" );
opf_eq( array( 500, 'opf_save' ), array( $status, $error['code'] ), 'its own error' );
wp_set_current_user( 0 );
remove_filter( 'query', $broken );
$wpdb->suppress_errors( $hide );
opf_eq( 4, Forms::published( $stuck )['version'], 'still the old version' );
opf_eq( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d AND version > 4', Install::table( 'versions' ), $stuck ) ), 'rolled back' );

// A document that cannot be written as JSON is refused, never stored empty.
$huge = array( 'fields' => array( array( 'key' => 'a', 'type' => 'addon_x', 'max' => INF ) ) );
opf_eq( 0, Forms::create( $huge ), 'create refuses' );
opf_ok( ! Forms::save( $stuck, $huge ), 'save refuses' );
opf_eq( 'Fresh', Forms::get( $stuck )['doc']['fields'][0]['label'], 'the old document stays' );
$wpdb->update( Install::table( 'forms' ), array( 'doc' => '{"fields":[{"key":"a","type":"text"},{"key":"b","type":"addon_x","max":1e999}]}' ), array( 'id' => $stuck ) );
wp_cache_delete( 'form_' . $stuck, Forms::GROUP );
opf_eq( 0, Forms::publish( $stuck ), 'publish refuses' );
opf_eq( 4, Forms::published( $stuck )['version'], 'version unchanged' );

// A title longer than its column is whole in the document.
$title        = str_repeat( 'Titolo lungo è ', 6000 );
$long         = $doc;
$long['title'] = $title;
$id           = opf_form( $long );
opf_ok( $id > 0, 'long title stored' );
opf_eq( trim( $title ), Forms::get( $id )['doc']['title'], 'whole in the document' );
opf_ok( mb_strlen( Forms::get( $id )['title'] ) <= 200, 'short in the column' );
$long['title'] = $title . 'x';
opf_ok( Forms::save( $id, $long ), 'long title saved' );
opf_eq( 1, Forms::publish( $id ), 'and published' );

// Routes.
wp_set_current_user( 0 );
opf_eq( 401, opf_rest( 'GET', '/admin/forms' )[0], 'visitors are refused' );
opf_eq( 401, opf_rest( 'PUT', '/admin/settings', array( 'css' => false ) )[0], 'settings refused' );
wp_set_current_user( 1 );
list( $status, $made ) = opf_rest( 'POST', '/admin/forms', array( 'doc' => $doc ) );
opf_eq( 200, $status, 'create' );
$GLOBALS['opf_test']['forms'][] = $made['id'];
list( , $from )                 = opf_rest( 'POST', '/admin/forms', array( 'template' => 'contact' ) );
$GLOBALS['opf_test']['forms'][] = $from['id'];
opf_eq( 'name', $from['doc']['fields'][0]['key'], 'from template' );
opf_eq( 400, opf_rest( 'POST', '/admin/forms', array( 'template' => 'none' ) )[0], 'unknown template' );
opf_eq( 400, opf_rest( 'POST', '/admin/forms', array() )[0], 'nothing to create' );
$route = '/admin/forms/' . $made['id'];
opf_eq( 200, opf_rest( 'GET', $route )[0], 'read' );
$made['doc']['title'] = 'Renamed';
list( , $put )        = opf_rest( 'PUT', $route, array( 'doc' => $made['doc'] ) );
opf_eq( array( 'Renamed', 'Renamed', array() ), array( $put['title'], $put['doc']['title'], $put['issues'] ), 'update returns doc and issues' );
opf_eq( 1, opf_rest( 'POST', "$route/publish" )[1]['version'], 'publish' );
list( $status, $error ) = opf_rest( 'POST', "/admin/forms/$bad/publish" );
opf_eq( array( 422, 'no_input' ), array( $status, $error['data']['issues'][0]['code'] ), 'publish with errors' );
opf_eq( 'closed', opf_rest( 'POST', "$route/status", array( 'status' => 'closed' ) )[1]['status'], 'status' );
opf_eq( 400, opf_rest( 'POST', "$route/status", array( 'status' => 'x' ) )[0], 'bad status' );
list( , $copy )                 = opf_rest( 'POST', "$route/duplicate" );
$GLOBALS['opf_test']['forms'][] = $copy['id'];
opf_ok( $copy['id'] !== $made['id'] && 'draft' === $copy['status'], 'duplicate' );
list( , $list ) = opf_rest( 'GET', '/admin/forms' );
opf_ok( count( $list ) >= 3 && ! isset( $list[0]['doc'] ), 'list without documents' );
list( , $state ) = opf_rest( 'POST', '/admin/logic', array( 'doc' => $doc, 'values' => array( 'a' => 'x' ) ) );
opf_eq( 'x', $state['a']['value'], 'logic' );
$before = get_option( 'opf_settings' );
opf_eq( 4, opf_rest( 'PUT', '/admin/settings', array( 'spam' => array( 'min_seconds' => 4 ) ) )[1]['spam']['min_seconds'], 'save settings' );
opf_eq( 4, opf_rest( 'GET', '/admin/settings' )[1]['spam']['min_seconds'], 'read settings' );
update_option( 'opf_settings', $before );
opf_eq( true, opf_rest( 'DELETE', $route )[1]['deleted'], 'delete' );
opf_eq( 404, opf_rest( 'GET', $route )[0], 'gone' );

// Missing tags, in every place where a tag can stand.
$tagged = static function ( array $doc ) {
	$doc  += array( 'fields' => array( array( 'key' => 'mail', 'type' => 'email', 'label' => 'M' ), array( 'key' => 'who', 'type' => 'name', 'label' => 'N' ) ) );
	$where = array();
	foreach ( Forms::check( OpenForms\Schema::sanitize( $doc ) ) as $issue ) {
		if ( 'missing_tag' === $issue['code'] ) {
			$where[] = $issue['level'] . ' ' . $issue['where'];
		}
	}
	return $where;
};
$note = array( 'id' => 'n000001', 'to' => array( '{field:mail}', '{site:email}' ), 'reply_to' => 'mail', 'subject' => '{field:who.first} {form:title} {all_fields}', 'message' => '{field:mail} {entry:id}' );
opf_eq( array(), $tagged( array( 'notifications' => array( $note ) ) ), 'nothing missing' );
foreach ( array(
	'subject'  => 'x {field:gone}',
	'message'  => '<p>{field:gone.city}</p>',
	'to'       => array( '{field:gone}' ),
	'cc'       => array( '{field:gone}' ),
	'bcc'      => array( '{field:gone}' ),
	'routes'   => array( array( 'to' => '{field:gone}' ) ),
	'reply_to' => 'gone',
) as $place => $value ) {
	opf_eq( array( 'warning notification.n000001' ), $tagged( array( 'notifications' => array( array_merge( $note, array( $place => $value ) ) ) ) ), "missing in $place" );
}
opf_eq( array( 'warning confirmation.c000001' ), $tagged( array( 'confirmations' => array( array( 'id' => 'c000001', 'message' => 'Hi {field:gone}' ) ) ) ), 'missing in a confirmation' );
opf_eq( array( 'warning confirmation.c000001' ), $tagged( array( 'confirmations' => array( array( 'id' => 'c000001', 'type' => 'url', 'url' => 'https://example.test/?a={field:gone}' ) ) ) ), 'missing in an address' );
opf_eq( array(), $tagged( array( 'confirmations' => array( array( 'type' => 'page', 'message' => '{field:gone}' ) ) ) ), 'a message that is not shown' );
opf_eq( array( 'warning settings.copy' ), $tagged( array( 'settings' => array( 'copy' => array( 'email_field' => 'gone' ) ) ) ), 'missing copy field' );
opf_eq( array( 'warning notification.n000001' ), $tagged( array( 'language' => 'en_US', 'languages' => array( 'it_IT' ), 'notifications' => array( $note ), 'translations' => array( 'it_IT' => array( 'notification.n000001.message' => '{field:gone}' ) ) ) ), 'missing in a translation' );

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
	foreach ( Forms::check( OpenForms\Schema::sanitize( $doc ) ) as $issue ) {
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
opf_eq( array( 'warning field.x plan gone' ), $chosen( $extra( array( 'type' => 'text', 'logic' => array( array( 'action' => 'show', 'when' => $bad ) ) ) ) ), 'a field rule' );
opf_eq( array( 'warning field.x plan gone' ), $chosen( $extra( array( 'type' => 'select', 'options' => array( array( 'value' => '1', 'label' => '1', 'when' => $bad ) ) ) ) ), 'an option rule' );
opf_eq( array( 'warning field.x plan gone' ), $chosen( $extra( array( 'type' => 'page', 'logic' => array( array( 'action' => 'show', 'when' => $bad ) ) ) ) ), 'a page condition' );
$note = array( 'id' => 'n000001', 'to' => array( '{site:email}' ) );
opf_eq( array( 'warning notification.n000001 plan gone' ), $chosen( array( 'notifications' => array( $note + array( 'when' => $bad ) ) ) ), 'a notification' );
opf_eq( array( 'warning notification.n000001 plan gone' ), $chosen( array( 'notifications' => array( $note + array( 'routes' => array( array( 'to' => '{site:email}', 'when' => $bad ) ) ) ) ) ), 'a route' );
$last = array( 'id' => 'c000002', 'message' => 'x' );
opf_eq( array( 'warning confirmation.c000001 plan gone' ), $chosen( array( 'confirmations' => array( array( 'id' => 'c000001', 'message' => 'y', 'when' => $bad ), $last ) ) ), 'a confirmation' );
$of = static function ( $group ) use ( $chosen, $extra ) {
	return $chosen( $extra( array( 'type' => 'text', 'logic' => array( array( 'action' => 'show', 'when' => $group ) ) ) ) );
};
opf_eq( array( 'warning field.x plan deep' ), $of( array( 'match' => 'any', 'rules' => array( array( 'match' => 'all', 'rules' => array( $when( 'plan', 'not', 'deep' ) ) ) ) ) ), 'nested groups, "not"' );
foreach ( array( 'in', 'not_in' ) as $op ) {
	opf_eq( array( 'warning field.x plan old', 'warning field.x plan older' ), $of( $when( 'plan', $op, array( 'pro', 'old', 'basic', 'older' ) ) ), "a list, $op" );
}
opf_eq( array( 'warning field.x extras b' ), $of( $when( 'extras', 'is', 'b' ) ), 'checkboxes' );
opf_eq( array( 'warning field.x ok yes' ), $of( $when( 'ok', 'is', 'yes' ) ), 'yes or no' );
opf_eq( array( 'warning field.x land XX' ), $of( $when( 'land', 'is', 'XX' ) ), 'country' );
foreach ( array( array( 'ok', '1' ), array( 'ok', '0' ), array( 'land', 'IT' ), array( 'land', 'it' ), array( 'plan', ' BASIC ' ), array( 'plan', '' ), array( 'free', 'anything' ), array( 'word', 'anything' ), array( 'nobody', 'x' ) ) as $case ) {
	opf_eq( array(), $of( $when( $case[0], 'is', $case[1] ) ), "valid: $case[0] '$case[1]'" );
}
foreach ( array( 'contains', 'not_contains', 'starts', 'ends', 'gt', 'gte', 'lt', 'lte', 'empty', 'filled' ) as $op ) {
	opf_eq( array(), $of( $when( 'plan', $op, 'gone' ) ), "not for $op" );
}

// Revision, changed, check and names.
wp_set_current_user( 1 );
list( , $made )                 = opf_rest( 'POST', '/admin/forms', array( 'doc' => $doc ) );
$GLOBALS['opf_test']['forms'][] = $made['id'];
$route                          = '/admin/forms/' . $made['id'];
opf_eq( array( true, true ), array( 1 === preg_match( '/^[0-9a-f]{16}$/', $made['revision'] ), $made['changed'] ), 'a new form' );
list( , $published ) = opf_rest( 'POST', "$route/publish", array( 'revision' => $made['revision'] ) );
opf_eq( array( 1, false, $made['revision'] ), array( $published['version'], $published['changed'], $published['revision'] ), 'published' );
$edit          = Forms::get( $made['id'] )['doc'];
$edit['title'] = 'Mine';
list( $status, $mine ) = opf_rest( 'PUT', $route, array( 'doc' => $edit, 'revision' => $made['revision'] ) );
opf_eq( array( 200, true ), array( $status, $mine['changed'] ), 'saved with the right revision' );
opf_ok( $mine['revision'] !== $made['revision'], 'a new revision' );
$edit['title']          = 'Theirs';
list( $status, $error ) = opf_rest( 'PUT', $route, array( 'doc' => $edit, 'revision' => $made['revision'] ) );
opf_eq( array( 409, 'opf_conflict', $mine['revision'] ), array( $status, $error['code'], $error['data']['revision'] ), 'stale save' );
opf_ok( ! empty( $error['data']['updated_at'] ), 'says when' );
opf_eq( 'Mine', Forms::get( $made['id'] )['title'], 'nothing written' );
list( $status, $error ) = opf_rest( 'POST', "$route/publish", array( 'revision' => $made['revision'] ) );
opf_eq( array( 409, 'opf_conflict' ), array( $status, $error['code'] ), 'stale publish' );
opf_eq( 1, Forms::get( $made['id'] )['version'], 'not published' );
opf_eq( 200, opf_rest( 'PUT', $route, array( 'doc' => $edit, 'revision' => $made['revision'], 'force' => true ) )[0], 'forced' );
$edit['title'] = 'No revision';
opf_eq( 200, opf_rest( 'PUT', $route, array( 'doc' => $edit ) )[0], 'without a revision' );
list( , $again ) = opf_rest( 'POST', "$route/publish" );
opf_eq( array( 2, false ), array( $again['version'], $again['changed'] ), 'publish without a revision' );
opf_eq( false, opf_rest( 'GET', $route )[1]['changed'], 'unchanged when read' );

$count                    = count( Forms::all( array( 'per_page' => 1000 ) ) );
list( $status, $checked ) = opf_rest( 'POST', '/admin/forms/check', array( 'doc' => array() ) );
opf_eq( array( 200, array( 'issues' ), 'no_input' ), array( $status, array_keys( $checked ), $checked['issues'][0]['code'] ), 'check' );
opf_eq( $count, count( Forms::all( array( 'per_page' => 1000 ) ) ), 'check saves nothing' );
list( $status, $names ) = opf_rest( 'GET', '/admin/forms/names' );
opf_ok( 200 === $status && in_array( array( 'id' => $made['id'], 'title' => 'No revision' ), $names, true ), 'names' );
wp_set_current_user( 0 );
opf_eq( 401, opf_rest( 'GET', '/admin/forms/names' )[0], 'names need a capability' );
opf_eq( 401, opf_rest( 'POST', '/admin/forms/check', array( 'doc' => array() ) )[0], 'check needs a capability' );
$reader = wp_insert_user( array( 'user_login' => 'opf-reader-' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
get_user_by( 'id', $reader )->add_cap( 'opf_read_entries' );
wp_set_current_user( $reader );
opf_eq( 200, opf_rest( 'GET', '/admin/forms/names' )[0], 'who reads entries gets the names' );
opf_eq( 403, opf_rest( 'GET', '/admin/forms' )[0], 'but not the forms' );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $reader );
wp_set_current_user( 1 );

// Real parallel requests with the same revision: one wins, the others are told, nothing is lost.
global $wpdb;
list( $password, $item ) = WP_Application_Passwords::create_new_application_password( 1, array( 'name' => 'opf-test-' . wp_rand() ) );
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
		$curl          = curl_init( 'http://wordpress/?rest_route=/openforms/v1' . $route );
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
	opf_eq( array( 200, 409, 409, 409, 409, 409 ), $codes, "round $round: one wins" );
	$stored = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT doc FROM %i WHERE id = %d', OpenForms\Install::table( 'forms' ), $made['id'] ) ), true );
	opf_eq( $winner, $stored['title'], "round $round: the winner is stored" );
}
WP_Application_Passwords::delete_application_password( 1, $item['uuid'] );

// The panel is told when visitors seem to come through an undeclared proxy; nothing stores it.
wp_set_current_user( 1 );
$kept = get_option( 'opf_settings' );
list( , $got ) = opf_rest( 'GET', '/admin/settings' );
opf_eq( OpenForms\Spam\Counter::proxy_suspected(), $got['proxy_suspected'], 'proxy_suspected' );
list( $status, $got ) = opf_rest( 'PUT', '/admin/settings', array( 'proxy_suspected' => 'x' ) );
opf_ok( 200 === $status && is_bool( $got['proxy_suspected'] ), 'also after saving' );
opf_ok( ! array_key_exists( 'proxy_suspected', get_option( 'opf_settings' ) ), 'never saved' );
update_option( 'opf_settings', $kept );

// Messages waiting outside the queue leave with their form. A list of its own: the site has one too.
$gone                          = opf_form( array( 'title' => 'Spill ' . wp_generate_password( 6, false ) ) );
$real_option                   = OpenForms\Mail_Spill::$option;
OpenForms\Mail_Spill::$option = 'opftest_spill';
update_option( 'opftest_spill', array( array( 'uid' => 'a', 'form_id' => $gone ), array( 'uid' => 'b', 'form_id' => $gone + 1 ) ), false );
OpenForms\Forms::delete( $gone );
opf_eq( array( 'b' ), array_column( OpenForms\Mail_Spill::items(), 'uid' ), 'a deleted form takes its waiting messages' );
delete_option( 'opftest_spill' );
OpenForms\Mail_Spill::$option = $real_option;

// What goes with a form, the count of a filter and a field whose plugin is off.
$word   = 'Total ' . wp_generate_password( 8, false );
$first  = opf_form( array( 'title' => "$word a", 'fields' => array( array( 'key' => 'x', 'type' => 'addon_gone', 'label' => 'Stars' ) ) ) );
$second = opf_form( array( 'title' => "$word b" ) );
opf_eq( 2, OpenForms\Forms::total( array( 'search' => $word ) ), 'total by title' );
opf_eq( 0, OpenForms\Forms::total( array( 'search' => $word, 'status' => 'published' ) ), 'total by status' );
$found = array_column( OpenForms\Forms::check( OpenForms\Forms::get( $first )['doc'] ), 'field', 'code' );
opf_eq( 'x', isset( $found['unknown_type'] ) ? $found['unknown_type'] : null, 'a type of a plugin that is off' );

global $wpdb;
$jobs = OpenForms\Install::table( 'jobs' );
$now  = current_time( 'mysql', true );
$wpdb->insert( $jobs, array( 'entry_id' => 2000000000 + $second, 'form_id' => $second, 'integration' => 'opftest', 'last_error' => '', 'next_at' => '2099-01-01 00:00:00', 'created_at' => $now ) );
update_option( 'opf_form_log_' . $second, array( 'a line' ), false );
OpenForms\Forms::delete( $second );
opf_eq( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d', $jobs, $second ) ), 'waiting runs go with the form' );
opf_eq( false, get_option( 'opf_form_log_' . $second ), 'its history too' );

// A translation follows its original: rewritten originals are shown until the translation is redone.
$said = opf_form(
	array(
		'language'     => 'en_US',
		'languages'    => array( 'en_US', 'it_IT' ),
		'title'        => 'Marks ' . wp_generate_password( 6, false ),
		'fields'       => array( array( 'key' => 'x', 'type' => 'text', 'label' => 'Name' ) ),
		'translations' => array( 'it_IT' => array( 'field.x.label' => 'Nome' ) ),
	)
);
$read = static function () use ( $said ) {
	return OpenForms\Forms::get( $said )['doc'];
};
$show = static function () use ( $read ) {
	return OpenForms\Schema::localize( $read(), 'it_IT' )['fields'][0]['label'];
};
opf_eq( 'Nome', $show(), 'a new translation is shown' );
$early                       = $read();
$early['fields'][0]['label'] = 'Surname';
OpenForms\Forms::save( $said, $early );
opf_eq( 'Surname', $show(), 'the original once it has changed' );
opf_eq( 'Nome', $read()['translations']['it_IT']['field.x.label'], 'the old translation is kept' );
$dropped = $read();
unset( $dropped['translation_sources'] );
OpenForms\Forms::save( $said, $dropped );
opf_eq( 'Surname', $show(), 'a save without the marks does not revive it' );
$again = $read();

$again['translations']['it_IT']['field.x.label'] = 'Cognome';
OpenForms\Forms::save( $said, $again );
opf_eq( 'Cognome', $show(), 'rewritten in the editor, which sends the old mark' );
OpenForms\Forms::save( $said, $again );
opf_eq( 'Cognome', $show(), 'and again, by an editor that did not read the form again' );
$early                       = $read();
$early['fields'][0]['label'] = 'Family name';
OpenForms\Forms::save( $said, $early );
$sure = $read();

$sure['translation_sources']['it_IT']['field.x.label'] = OpenForms\Schema::source_hash( 'Family name' );
OpenForms\Forms::save( $said, $sure );
opf_eq( 'Cognome', $show(), 'confirmed as still right' );
opf_ok( get_role( 'administrator' )->has_cap( 'opf_translate_forms' ), 'administrators may translate' );

// Files of the media library: only those a person may read get into a form.
$tag    = strtolower( wp_generate_password( 6, false ) );
$secret = wp_insert_post( array( 'post_title' => "opfmedia $tag", 'post_status' => 'private', 'post_author' => 1 ) );
$media  = static function ( $parent ) use ( $tag ) {
	return wp_insert_attachment( array( 'post_title' => "opfmedia $tag", 'post_mime_type' => 'image/png', 'post_author' => 1 ), false, $parent );
};
$closed = $media( $secret );
$open   = $media( 0 );
$sent   = $media( 0 );
$wpdb->insert( Install::table( 'files' ), array( 'uid' => md5( $tag ), 'form_id' => 0, 'entry_id' => 0, 'field_key' => 'cv', 'name' => 'cv.png', 'path' => '', 'mime' => 'image/png', 'size' => 1, 'status' => 'kept', 'created_at' => gmdate( 'Y-m-d H:i:s' ), 'media_id' => $sent ) );
opf_eq( '', $wpdb->last_error, 'a file of a visitor' );
$who   = get_current_user_id();
$maker = wp_insert_user( array( 'user_login' => "opfmedia$tag", 'user_pass' => wp_generate_password(), 'user_email' => "opfmedia-$tag@example.test", 'role' => 'subscriber' ) );
get_user_by( 'id', $maker )->add_cap( 'opf_manage_forms' );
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
	list( $status, $said ) = opf_rest( 'POST', '/admin/forms', array( 'doc' => $with ) );
	opf_eq( array( 403, 'opf_media' ), array( $status, isset( $said['code'] ) ? $said['code'] : '' ), "$name: not the file of a private post" );
}
opf_eq( 403, opf_rest( 'POST', '/admin/forms', array( 'doc' => $places( $sent )['attachment'] ) )[0], 'nor one that a visitor sent' );
opf_eq( 403, opf_rest( 'POST', '/admin/forms', array( 'doc' => $places( $secret )['attachment'] ) )[0], 'nor something that is no file' );
list( $status, $made ) = opf_rest( 'POST', '/admin/forms', array( 'doc' => $places( $open )['attachment'] ) );
opf_ok( 200 === $status && array( $open ) === $made['doc']['notifications'][0]['attach']['files'], 'a file anybody may read' );
$GLOBALS['opf_test']['forms'][] = $made['id'];
opf_eq( 403, opf_rest( 'PUT', '/admin/forms/' . $made['id'], array( 'doc' => $places( $closed )['download'] ) )[0], 'nor by saving again' );
$old = opf_form( $places( $closed )['attachment'] );
opf_eq( 200, opf_rest( 'PUT', "/admin/forms/$old", array( 'doc' => array( 'title' => 'New name' ) + $places( $closed )['attachment'] ) )[0], 'a form that has the file already keeps working' );
// Another site has other files under the same numbers: also what may be read is left out, by name.
foreach ( array( 'attachment', 'block', 'mail logo', 'picture', 'option', 'design' ) as $name ) {
	$in  = OpenForms\Transfer::import( wp_json_encode( array( 'openforms' => OpenForms\Transfer::FORMAT, 'form' => $places( $open )[ $name ] ) ) );
	$got = is_wp_error( $in ) ? array() : Forms::get( $in['id'] )['doc'];
	opf_ok( $got && in_array( 'media', array_column( $in['left_out'], 'code' ), true ) && array() === OpenForms\Media_Check::ids( $got ), "$name: an import leaves the file out and says so" );
	$GLOBALS['opf_test']['forms'][] = $got ? $in['id'] : 0;
}
$got = array();
OpenForms\Media_Check::portable( OpenForms\Schema::sanitize( $places( $open )['picture'] ), $got );
opf_ok( 1 === count( $got ) && false !== strpos( $got[0], '"p"' ), 'the field is named' );
// Drawing a draft: the picture of a private post shows only where the stored form has it.
$file = static function ( $url, $id ) use ( $closed ) {
	return $id === $closed ? 'https://example.test/opf-closed.png' : $url;
};
add_filter( 'wp_get_attachment_url', $file, 10, 2 );
update_post_meta( $closed, '_wp_attached_file', 'opf-closed.png' );
$draws = static function ( array $body ) {
	list( $status, $out ) = opf_rest( 'POST', '/admin/render', $body );
	return 200 === $status ? false !== strpos( $out['html'], 'opf-closed.png' ) : $status;
};
$drawn = opf_form( $places( $closed )['picture'] );
$draft = $places( $closed )['picture'];
opf_eq( array( false, false, true, true ), array( $draws( array( 'doc' => $draft ) ), $draws( array( 'doc' => $draft, 'id' => $made['id'] ) ), $draws( array( 'doc' => $draft, 'id' => $drawn ) ), $draws( array( 'form' => $drawn ) ) ), 'a drawing gives away no other picture' );
add_filter( 'image_downsize', $large = static function ( $out, $id ) {
	return array( "https://example.test/opf-look-$id.png", 10, 10, false );
}, 10, 2 );
$looks = wp_json_encode( opf_rest( 'POST', '/admin/render/looks', array( 'designs' => array( array( 'background_image' => $closed ), array( 'background_image' => $open ) ) ) )[1] );
opf_eq( array( false, true ), array( false !== strpos( $looks, "opf-look-$closed.png" ), false !== strpos( $looks, "opf-look-$open.png" ) ), 'nor does the look of a design' );
remove_filter( 'image_downsize', $large, 10 );
remove_filter( 'wp_get_attachment_url', $file, 10 );
$left = array();
OpenForms\Media_Check::without( OpenForms\Schema::sanitize( $places( $closed )['block'] ), null, $left );
opf_eq( array( $closed ), $left, 'a preview goes without it' );
get_user_by( 'id', $maker )->add_cap( 'opf_read_entries' );
clean_user_cache( $maker );
wp_set_current_user( 0 );
wp_set_current_user( $maker );
opf_eq( null, OpenForms\Media_Check::refused( OpenForms\Schema::sanitize( $places( $sent )['attachment'] ) ), 'who reads entries may use what a visitor sent' );
wp_set_current_user( $who );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $maker );
$wpdb->delete( Install::table( 'files' ), array( 'uid' => md5( $tag ) ) );
foreach ( array( $closed, $open, $sent, $secret ) as $gone ) {
	wp_delete_post( $gone, true );
}

opf_done();
