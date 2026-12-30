<?php
/**
 * Translations of forms: texts, states, saving, the translator's routes and the sibling plugin.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';

use OpenForms\Compat\Opentranslate;
use OpenForms\Forms;
use OpenForms\Languages;
use OpenForms\Schema;
use OpenForms\Translations;

global $wpdb;
$run    = strtolower( wp_generate_password( 6, false ) );
$users  = array();
$user   = function ( $role, $cap = '' ) use ( $run, &$users ) {
	$id = wp_insert_user(
		array(
			'user_login' => 'opftr' . $run . count( $users ),
			'user_pass'  => wp_generate_password(),
			'role'       => $role,
		)
	);
	if ( $cap ) {
		get_user_by( 'id', $id )->add_cap( $cap );
	}
	$users[] = $id;
	return $id;
};
$admin  = $user( 'administrator' );
$trans  = $user( 'subscriber', 'opf_translate_forms' );
$nobody = $user( 'subscriber' );

$form = function () {
	return opf_form(
		array(
			'title'    => 'opftr Contact',
			'language' => 'en_US',
			'fields'   => array(
				array(
					'key'     => 'name',
					'type'    => 'text',
					'label'   => 'Your name',
					'help'    => '<p>As on your card.</p>',
					'options' => array(),
				),
				array(
					'key'     => 'topic',
					'type'    => 'select',
					'label'   => 'Topic',
					'options' => array(
						array(
							'value' => 'a.b',
							'label' => 'Sales',
						),
					),
				),
			),
		),
		true
	);
};
$id     = $form();
$locale = 'it_IT';
$read   = function ( $form_id ) {
	$request = new WP_REST_Request( 'GET', "/openforms/v1/forms/$form_id/translations" );
	$request->set_query_params( array( 'lang' => 'it_IT' ) );
	$response = rest_do_request( $request );
	return array( $response->get_status(), json_decode( wp_json_encode( $response->get_data() ), true ) );
};

// Texts with a mark and a label for people.
$texts = Translations::texts( $id );
opf_eq( array( 'Your name', Schema::source_hash( 'Your name' ), false ), array( $texts['field.name.label']['text'], $texts['field.name.label']['hash'], $texts['field.name.label']['html'] ), 'source text and mark' );
opf_ok( $texts['field.name.help']['html'], 'help holds markup' );
opf_ok( false !== strpos( $texts['field.name.label']['label'], 'Your name' ) && false !== strpos( $texts['field.topic.option.a.b']['label'], 'Topic' ), 'labelled by the field' );
opf_eq( array(), Translations::texts( 999999999 ), 'no such form' );

// Who may save.
$pairs = array( 'field.name.label' => 'Il tuo nome' );
$marks = array( 'field.name.label' => $texts['field.name.label']['hash'] );
wp_set_current_user( $nobody );
$r = Translations::save( $id, $locale, $pairs, $marks );
opf_eq( 'opf_forbidden', is_wp_error( $r ) ? $r->get_error_code() : $r, 'not without the capability' );
wp_set_current_user( $trans );
$before = Forms::get( $id );
opf_eq( true, Translations::save( $id, $locale, $pairs, $marks ), 'the translator saves' );
$after = Forms::get( $id );
$left  = $after['doc'];
$was   = $before['doc'];
unset( $left['translations'], $left['translation_sources'], $was['translations'], $was['translation_sources'] );
opf_eq( $was, $left, 'nothing else changes' );
opf_eq( 'Il tuo nome', Schema::localize( Forms::published( $id ), $locale )['fields'][0]['label'], 'visitors see it: nothing else waited to be published' );
opf_eq( $locale, Languages::pick( Forms::published( $id ), $locale ), 'a translated language is picked' );
opf_eq( array( 'text' => 'Il tuo nome', 'pending' => false ), Translations::get( $id, $locale )['field.name.label'], 'read back' );

// States.
$status = Translations::status( $id, array( $locale, 'fr_FR' ) );
opf_eq( array( 1, 0 ), array( $status[ $locale ]['done'], $status[ $locale ]['pending'] ), 'one done' );
opf_eq( array( count( $texts ) - 1, count( $texts ) ), array( $status[ $locale ]['missing'], $status['fr_FR']['missing'] ), 'the rest missing' );

// The original changes: pending, kept for the translator, not shown to visitors.
$doc                       = Forms::get( $id )['doc'];
$doc['fields'][0]['label'] = 'Full name';
Forms::save( $id, $doc );
opf_eq( array( 'text' => 'Il tuo nome', 'pending' => true ), Translations::get( $id, $locale )['field.name.label'], 'pending, old words still there' );
opf_eq( 1, Translations::status( $id, array( $locale ) )[ $locale ]['pending'], 'counted as pending' );
$r = Translations::save( $id, $locale, array( 'field.name.label' => 'Nome' ), $marks );
opf_eq( 'opf_source_changed', is_wp_error( $r ) ? $r->get_error_code() : $r, 'a sentence made from the old original is refused' );
opf_eq( 'Il tuo nome', Translations::get( $id, $locale )['field.name.label']['text'], 'and nothing is written' );

// A draft waits: the translation is kept and not published with it.
$live  = Forms::published( $id )['version'];
$marks = array( 'field.name.label' => Schema::source_hash( 'Full name' ) );
opf_eq( true, Translations::save( $id, $locale, array( 'field.name.label' => 'Nome completo' ), $marks ), 'saved on the draft' );
opf_eq( $live, Forms::published( $id )['version'], 'a draft of somebody is not published by a translator' );

// An editor saves unfinished changes right after the translation is written: they stay a draft.
$busy   = $form();
$editor = function ( $saved ) use ( $busy, &$editor ) {
	if ( (int) $saved === (int) $busy ) {
		remove_action( 'openforms_form_saved', $editor );
		$doc                       = Forms::get( $busy )['doc'];
		$doc['fields'][0]['label'] = 'Unfinished';
		Forms::save( $busy, $doc );
	}
};
add_action( 'openforms_form_saved', $editor );
opf_eq( true, Translations::save( $busy, $locale, array( 'field.name.label' => 'Il tuo nome' ), array() ), 'saved' );
$seen = Forms::published( $busy );
opf_eq( 'Your name', $seen['fields'][0]['label'], 'the unfinished change is not published' );
opf_eq( 'Il tuo nome', $seen['translations'][ $locale ]['field.name.label'], 'the translation is' );
opf_eq( 'Unfinished', Forms::get( $busy )['doc']['fields'][0]['label'], 'and the draft keeps the change' );

// A form that was closed meanwhile is not opened again.
$shut  = $form();
$close = function ( $query ) use ( $shut, &$close ) {
	global $wpdb;
	if ( false !== strpos( $query, 'FOR UPDATE' ) ) {
		remove_filter( 'query', $close );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'closed' WHERE id = %d", $wpdb->prefix . 'opf_forms', $shut ) );
		wp_cache_delete( 'form_' . $shut, Forms::GROUP );
	}
	return $query;
};
add_filter( 'query', $close );
Translations::save( $shut, $locale, array( 'field.name.label' => 'Il tuo nome' ), array() );
remove_filter( 'query', $close );
opf_eq( 'closed', Forms::get( $shut )['status'], 'stays closed' );

// Unknown paths, revisions, removal.
$r = Translations::save( $id, $locale, array( 'settings.redirect' => 'x' ), array() );
opf_eq( 'opf_unknown_text', is_wp_error( $r ) ? $r->get_error_code() : $r, 'only texts of the form' );
$r = Translations::save( $id, $locale, $pairs, array(), 'old-revision' );
opf_eq( 'opf_conflict', is_wp_error( $r ) ? $r->get_error_code() : $r, 'another revision' );
opf_eq( true, Translations::save( $id, $locale, array( 'field.name.label' => '' ), array() ), 'empty removes' );
opf_ok( ! isset( Translations::get( $id, $locale )['field.name.label'] ), 'removed' );
$r = Translations::save( $id, 'en_US', $pairs, array() );
opf_eq( 'opf_bad_language', is_wp_error( $r ) ? $r->get_error_code() : $r, 'not the main language' );
$r = Translations::save( $id, 'x"y', $pairs, array() );
opf_eq( 'opf_bad_language', is_wp_error( $r ) ? $r->get_error_code() : $r, 'nor junk' );

// Routes for a translator.
$other = $form();
list( $code, $list ) = opf_rest( 'GET', '/translations' );
$ids = array_column( isset( $list['forms'] ) ? $list['forms'] : array(), 'id' );
opf_ok( 200 === $code && in_array( $other, $ids, true ), 'the translator lists forms' );
list( $code, $one ) = $read( $other );
opf_eq( array( 200, 'Your name', '' ), array( $code, $one['texts']['field.name.label']['source'] ?? null, $one['texts']['field.name.label']['text'] ?? null ), 'reads sources and translations' );
list( $code, $one ) = opf_rest(
	'PUT',
	"/forms/$other/translations",
	array(
		'lang'     => 'it_IT',
		'texts'    => array( 'field.topic.option.a.b' => 'Vendite' ),
		'sources'  => array( 'field.topic.option.a.b' => Schema::source_hash( 'Sales' ) ),
		'revision' => $one['revision'] ?? '',
	)
);
opf_eq( array( 200, 'Vendite' ), array( $code, $one['texts']['field.topic.option.a.b']['text'] ?? null ), 'writes them' );
opf_eq( 403, opf_rest( 'GET', "/admin/forms/$other" )[0], 'but no form' );
opf_eq( 403, opf_rest( 'GET', '/admin/entries' )[0], 'and no answers' );
wp_set_current_user( $nobody );
opf_eq( 403, $read( $other )[0], 'closed to others' );
opf_eq( 403, opf_rest( 'PUT', "/forms/$other/translations", array( 'lang' => 'it_IT', 'texts' => array() ) )[0], 'for writing too' );
wp_set_current_user( $trans );

// Proposals: only with a translator that can, and nothing is saved.
if ( ! is_callable( array( 'OpenTranslate\\API', 'translate_texts' ) ) ) {
	list( $code ) = opf_rest( 'POST', "/forms/$other/translations/propose", array( 'lang' => 'it_IT' ) );
	opf_eq( 501, $code, 'no translator on this site' );
}
add_filter(
	'openforms_translate_texts',
	function ( $result, $code, array $strings ) {
		return array_map(
			function ( $text ) use ( $code ) {
				return "[$code] $text";
			},
			$strings
		);
	},
	10,
	3
);
$stored = Forms::get( $other )['doc'];
list( $code, $made ) = opf_rest( 'POST', "/forms/$other/translations/propose", array( 'lang' => 'it_IT' ) );
opf_eq( array( 200, '[it] Your name' ), array( $code, $made['texts']['field.name.label'] ?? null ), 'proposes what is missing' );
opf_ok( ! isset( $made['texts']['field.topic.option.a.b'] ), 'not what is done' );
opf_eq( $stored, Forms::get( $other )['doc'], 'saves nothing' );
list( $code, $made ) = opf_rest( 'POST', "/forms/$other/translations/propose", array( 'lang' => 'it_IT', 'texts' => array( 'field.x.label' => 'Unsaved words' ) ) );
opf_eq( '[it] Unsaved words', $made['texts']['field.x.label'] ?? null, 'or the texts the editor sends' );
remove_all_filters( 'openforms_translate_texts' );

// The source given to OpenTranslate, in its language codes.
opf_eq( array( 'it', 'en' ), array( Languages::code( 'it_IT' ), Languages::code( 'en_US' ) ), 'locale to code' );
wp_set_current_user( $trans );
$args  = Opentranslate::args();
$items = $args['items'](
	array(
		'search'   => 'opftr',
		'page'     => 1,
		'per_page' => 50,
		'ids'      => array( $other ),
	)
);
opf_eq( array( 1, $other ), array( $items['total'], $items['items'][0]['id'] ?? 0 ), 'the form is an item' );
opf_ok( false !== strpos( $items['items'][0]['edit_url'], (string) $other ), 'with a way to edit it' );
opf_eq( 'Your name', $args['texts']( $other )['field.name.label']['text'], 'its texts' );
opf_eq( 'en', $args['language']( $other ), 'its main language' );
wp_set_current_user( $trans );
opf_ok( $args['can']( $other ), 'the translator may' );
$locale_of_it = 'it_IT';
opf_eq( true, $args['save']( $other, 'it', array( 'field.name.label' => 'Nome' ), array( 'field.name.label' => 'Your name' ) ), 'saves' );
opf_eq( array( 'text' => 'Nome', 'pending' => false ), Translations::get( $other, $locale_of_it )['field.name.label'], 'under the locale of the code' );
opf_eq( 'Nome', $args['get']( $other, 'it' )['field.name.label']['text'] ?? null, 'and reads' );
$r = $args['save']( $other, 'it', array( 'field.name.label' => 'x' ), array( 'field.name.label' => 'Another sentence' ) );
opf_ok( is_wp_error( $r ), 'a sentence that changed meanwhile is refused' );
wp_set_current_user( $nobody );
opf_ok( ! $args['can']( $other ), 'others may not' );

// The plugin's own words: shown in both languages, never missing, and one form may say them otherwise.
wp_set_current_user( $trans );
$own   = opf_form(
	array(
		'title'    => 'opftr Standard',
		'language' => 'en_US',
		'fields'   => array(
			array( 'key' => 'name', 'type' => 'name', 'label' => 'Name', 'required' => true, 'part_labels' => array( 'first' => 'Given name' ) ),
			array( 'key' => 'email', 'type' => 'email', 'label' => 'E-mail', 'required' => false ),
		),
	),
	true
);
$last  = 'field.name.part_labels.last';
$left  = Translations::status( $own, array( $locale ) )[ $locale ]['missing'];
$words = $read( $own )[1]['standard'];
opf_eq( array( 'Last name', '' ), array( $words[ $last ]['source'] ?? null, $words[ $last ]['text'] ?? null ), 'the name of a box is shown' );
opf_ok( ! isset( $words['field.name.part_labels.first'] ), 'not where the owner wrote one' );
opf_ok( ! isset( $words['field.name.part_labels.middle'] ), 'nor for a box that is not in the form' );
opf_ok( ! empty( $words['field.name.error.required']['source'] ) && ! isset( $words['field.email.error.required'] ), 'the messages a visitor can meet' );
opf_ok( ! empty( $words['field.email.error.invalid']['source'] ), 'those of the type too' );
if ( in_array( $locale, Languages::built_in(), true ) ) {
	opf_eq( 'Cognome', $words[ $last ]['standard'], 'with the translation of the plugin' );
}
opf_eq( true, Translations::save( $own, $locale, array( $last => 'Casato', 'field.name.error.required' => 'Come ti chiami?' ), array( $last => $words[ $last ]['hash'] ) ), 'written for this form' );
$local = Schema::localize( Forms::published( $own ), $locale )['fields'][0];
opf_eq( array( 'Casato', 'Come ti chiami?' ), array( $local['part_labels']['last'] ?? null, $local['errors']['required'] ?? null ), 'and visitors read it' );
opf_eq( $left, Translations::status( $own, array( $locale ) )[ $locale ]['missing'], 'the count of what is missing stays' );
$doc = Forms::get( $own )['doc'];
$doc['fields'][0]['part_labels']['last'] = 'Family name';
Forms::save( $own, $doc );
opf_ok( Translations::get( $own, $locale )[ $last ]['pending'], 'to check once the owner writes the original' );
opf_eq( 'Family name', Schema::localize( Forms::get( $own )['doc'], $locale )['fields'][0]['part_labels']['last'], 'which is shown meanwhile' );
$r = Translations::save( $own, $locale, array( 'field.name.error.required' => '<a href="https://example.com">x</a>' ), array() );
opf_eq( 'opf_refused', is_wp_error( $r ) ? $r->get_error_code() : $r, 'nothing but words' );

require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( $users as $u ) {
	wp_delete_user( $u );
}
wp_set_current_user( $admin );
// What is switched off keeps its translations and their marks, whichever module it belongs to.
$parts  = new ReflectionProperty( OpenForms\Form_Parts::class, 'parts' );
$parts->setAccessible( true );
$before = $parts->getValue();
OpenForms\Form_Parts::add(
	'opftest',
	static function ( array $raw ) {
		return $raw + array( 'enabled' => false, 'mode' => 'a', 'hello' => '', 'other' => '', 'rows' => array() );
	},
	static function ( array $group ) {
		return $group['enabled'] ? array( 'hello' => $group['hello'], 'row_1' => implode( '', $group['rows'] ) ) + ( 'a' === $group['mode'] ? array( 'other' => $group['other'] ) : array() ) : array();
	}
);
$groups = array(
	'opftest'  => array( 'enabled' => true, 'mode' => 'a', 'hello' => 'Hello', 'other' => 'Other', 'rows' => array( 'Row' ) ),
	'optin'    => array( 'enabled' => true, 'subject' => 'S', 'message' => '<p>M</p>', 'button' => 'B', 'done_message' => '<p>D</p>' ),
	'approval' => array( 'enabled' => true, 'yes_subject' => 'Y', 'yes_message' => '<p>Y</p>', 'no_subject' => 'N', 'no_message' => '<p>N</p>' ),
	'account'  => array( 'enabled' => true, 'mode' => 'register', 'subject' => 'S', 'mail_message' => '<p>M</p>' ),
	'download' => array( 'enabled' => true, 'title' => 'T', 'button' => 'B', 'subject' => 'S', 'files' => array( array( 'kind' => 'link', 'name' => 'Guide', 'url' => 'https://example.com/a.pdf' ) ) ),
	'calendar' => array( 'enabled' => true, 'title' => 'T', 'place' => 'P', 'details' => 'D' ),
	'pdf'      => array( 'enabled' => true, 'title' => 'T', 'footer' => 'F', 'blocks' => array( array( 'type' => 'text', 'html' => '<p>H</p>' ) ) ),
	'front'    => array( 'enabled' => true, 'empty' => 'Nothing' ),
);
$ends   = array( array( 'type' => 'message', 'message' => 'Thanks', 'buttons' => array( array( 'label' => 'Home', 'type' => 'url', 'url' => 'https://example.com' ) ) ) );
$on     = Schema::sanitize( array( 'language' => 'en_US', 'languages' => array( 'it_IT' ), 'settings' => $groups, 'confirmations' => $ends ) );
$texts  = Schema::texts( $on );
foreach ( array_keys( $groups ) as $name ) {
	opf_ok( (bool) preg_grep( "/^settings\\.$name\\./", array_keys( $texts ) ), "$name has texts" );
}
$on['translations']['it_IT'] = array_fill_keys( array_keys( $texts ), 'Tradotto' );
$on    = Schema::sanitize( $on );
$off   = $on;
foreach ( array_keys( $groups ) as $name ) {
	$off['settings'][ $name ]['enabled'] = false;
}
$off['confirmations'][0]['type'] = 'url';
$off['confirmations'][0]['url']  = 'https://example.com';
$off  = Schema::sanitize( Schema::sanitize( $off ) );
opf_eq( array(), preg_grep( '/^settings\.(' . implode( '|', array_keys( $groups ) ) . ')\./', array_keys( Schema::texts( $off ) ) ), 'nothing to translate in what is off' );
opf_eq( array(), array_diff_key( $on['translations']['it_IT'], $off['translations']['it_IT'] ), 'switching off deletes no translation' );
opf_eq( array(), array_diff_assoc( $on['translation_sources']['it_IT'], $off['translation_sources']['it_IT'] ), 'nor the mark of its original' );
$mode = $on;
$mode['settings']['opftest']['mode']  = 'b';
$mode['settings']['account']['mode']  = 'update';
$mode = Schema::sanitize( $mode )['translations']['it_IT'];
opf_ok( isset( $mode['settings.opftest.other'], $mode['settings.account.subject'], $mode['settings.account.mail_message'] ), 'nor does another choice of the group' );
$gone = $off;
$gone['settings']['pdf']['blocks'] = array();
opf_eq( array(), preg_grep( '/^settings\.pdf\.block_/', array_keys( Schema::sanitize( $gone )['translations']['it_IT'] ) ), 'a text that is gone takes its translation with it' );
$parts->setValue( null, $before );

opf_done();
