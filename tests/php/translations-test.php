<?php
/**
 * Translations of forms: texts, states, saving, the translator's routes and the sibling plugin.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Compat\Liberonda_Translate;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Translations;

global $wpdb;
$run    = strtolower( wp_generate_password( 6, false ) );
$users  = array();
$user   = function ( $role, $cap = '' ) use ( $run, &$users ) {
	$id = wp_insert_user(
		array(
			'user_login' => 'lbftr' . $run . count( $users ),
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
$trans  = $user( 'subscriber', 'liberonda_forms_translate_forms' );
$nobody = $user( 'subscriber' );

$form = function () {
	return liberonda_forms_make(
		array(
			'title'    => 'lbftr Contact',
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
	$request = new WP_REST_Request( 'GET', "/liberonda-forms/v1/forms/$form_id/translations" );
	$request->set_query_params( array( 'lang' => 'it_IT' ) );
	$response = rest_do_request( $request );
	return array( $response->get_status(), json_decode( wp_json_encode( $response->get_data() ), true ) );
};

// Texts with a mark and a label for people.
$texts = Translations::texts( $id );
liberonda_forms_eq( 'liberonda_form', \Liberonda\Forms\Compat\Liberonda_Translate::KEY, 'the name of the source that the two plugins share' );
liberonda_forms_eq( array( 'Your name', Schema::source_hash( 'Your name' ), false ), array( $texts['field.name.label']['text'], $texts['field.name.label']['hash'], $texts['field.name.label']['html'] ), 'source text and mark' );
liberonda_forms_ok( $texts['field.name.help']['html'], 'help holds markup' );
liberonda_forms_ok( false !== strpos( $texts['field.name.label']['label'], 'Your name' ) && false !== strpos( $texts['field.topic.option.a.b']['label'], 'Topic' ), 'labelled by the field' );
liberonda_forms_eq( array(), Translations::texts( 999999999 ), 'no such form' );

// Who may save.
$pairs = array( 'field.name.label' => 'Il tuo nome' );
$marks = array( 'field.name.label' => $texts['field.name.label']['hash'] );
wp_set_current_user( $nobody );
$r = Translations::save( $id, $locale, $pairs, $marks );
liberonda_forms_eq( 'liberonda_forms_forbidden', is_wp_error( $r ) ? $r->get_error_code() : $r, 'not without the capability' );
wp_set_current_user( $trans );
$before = Forms::get( $id );
liberonda_forms_eq( true, Translations::save( $id, $locale, $pairs, $marks ), 'the translator saves' );
$after = Forms::get( $id );
$left  = $after['doc'];
$was   = $before['doc'];
unset( $left['translations'], $left['translation_sources'], $was['translations'], $was['translation_sources'] );
liberonda_forms_eq( $was, $left, 'nothing else changes' );
liberonda_forms_eq( 'Il tuo nome', Schema::localize( Forms::published( $id ), $locale )['fields'][0]['label'], 'visitors see it: nothing else waited to be published' );
liberonda_forms_eq( $locale, Languages::pick( Forms::published( $id ), $locale ), 'a translated language is picked' );
liberonda_forms_eq( array( 'text' => 'Il tuo nome', 'pending' => false ), Translations::get( $id, $locale )['field.name.label'], 'read back' );

// States.
$status = Translations::status( $id, array( $locale, 'fr_FR' ) );
liberonda_forms_eq( array( 1, 0 ), array( $status[ $locale ]['done'], $status[ $locale ]['pending'] ), 'one done' );
liberonda_forms_eq( array( count( $texts ) - 1, count( $texts ) ), array( $status[ $locale ]['missing'], $status['fr_FR']['missing'] ), 'the rest missing' );

// The original changes: pending, kept for the translator, not shown to visitors.
$doc                       = Forms::get( $id )['doc'];
$doc['fields'][0]['label'] = 'Full name';
Forms::save( $id, $doc );
liberonda_forms_eq( array( 'text' => 'Il tuo nome', 'pending' => true ), Translations::get( $id, $locale )['field.name.label'], 'pending, old words still there' );
liberonda_forms_eq( 1, Translations::status( $id, array( $locale ) )[ $locale ]['pending'], 'counted as pending' );
$r = Translations::save( $id, $locale, array( 'field.name.label' => 'Nome' ), $marks );
liberonda_forms_eq( 'liberonda_forms_source_changed', is_wp_error( $r ) ? $r->get_error_code() : $r, 'a sentence made from the old original is refused' );
liberonda_forms_eq( 'Il tuo nome', Translations::get( $id, $locale )['field.name.label']['text'], 'and nothing is written' );

// A draft waits: the translation is kept and not published with it.
$live  = Forms::published( $id )['version'];
$marks = array( 'field.name.label' => Schema::source_hash( 'Full name' ) );
liberonda_forms_eq( true, Translations::save( $id, $locale, array( 'field.name.label' => 'Nome completo' ), $marks ), 'saved on the draft' );
liberonda_forms_eq( $live, Forms::published( $id )['version'], 'a draft of somebody is not published by a translator' );

// An editor saves unfinished changes right after the translation is written: they stay a draft.
$busy   = $form();
$editor = function ( $saved ) use ( $busy, &$editor ) {
	if ( (int) $saved === (int) $busy ) {
		remove_action( 'liberonda_forms_form_saved', $editor );
		$doc                       = Forms::get( $busy )['doc'];
		$doc['fields'][0]['label'] = 'Unfinished';
		Forms::save( $busy, $doc );
	}
};
add_action( 'liberonda_forms_form_saved', $editor );
liberonda_forms_eq( true, Translations::save( $busy, $locale, array( 'field.name.label' => 'Il tuo nome' ), array() ), 'saved' );
$seen = Forms::published( $busy );
liberonda_forms_eq( 'Your name', $seen['fields'][0]['label'], 'the unfinished change is not published' );
liberonda_forms_eq( 'Il tuo nome', $seen['translations'][ $locale ]['field.name.label'], 'the translation is' );
liberonda_forms_eq( 'Unfinished', Forms::get( $busy )['doc']['fields'][0]['label'], 'and the draft keeps the change' );

// A form that was closed meanwhile is not opened again.
$shut  = $form();
$close = function ( $query ) use ( $shut, &$close ) {
	global $wpdb;
	if ( false !== strpos( $query, 'FOR UPDATE' ) ) {
		remove_filter( 'query', $close );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'closed' WHERE id = %d", $wpdb->prefix . 'liberonda_forms_forms', $shut ) );
		wp_cache_delete( 'form_' . $shut, Forms::GROUP );
	}
	return $query;
};
add_filter( 'query', $close );
Translations::save( $shut, $locale, array( 'field.name.label' => 'Il tuo nome' ), array() );
remove_filter( 'query', $close );
liberonda_forms_eq( 'closed', Forms::get( $shut )['status'], 'stays closed' );

// Unknown paths, revisions, removal.
$r = Translations::save( $id, $locale, array( 'settings.redirect' => 'x' ), array() );
liberonda_forms_eq( 'liberonda_forms_unknown_text', is_wp_error( $r ) ? $r->get_error_code() : $r, 'only texts of the form' );
$r = Translations::save( $id, $locale, $pairs, array(), 'old-revision' );
liberonda_forms_eq( 'liberonda_forms_conflict', is_wp_error( $r ) ? $r->get_error_code() : $r, 'another revision' );
liberonda_forms_eq( true, Translations::save( $id, $locale, array( 'field.name.label' => '' ), array() ), 'empty removes' );
liberonda_forms_ok( ! isset( Translations::get( $id, $locale )['field.name.label'] ), 'removed' );
$r = Translations::save( $id, 'en_US', $pairs, array() );
liberonda_forms_eq( 'liberonda_forms_bad_language', is_wp_error( $r ) ? $r->get_error_code() : $r, 'not the main language' );
$r = Translations::save( $id, 'x"y', $pairs, array() );
liberonda_forms_eq( 'liberonda_forms_bad_language', is_wp_error( $r ) ? $r->get_error_code() : $r, 'nor junk' );

// Routes for a translator.
$other = $form();
list( $code, $list ) = liberonda_forms_rest( 'GET', '/translations' );
$ids = array_column( isset( $list['forms'] ) ? $list['forms'] : array(), 'id' );
liberonda_forms_ok( 200 === $code && in_array( $other, $ids, true ), 'the translator lists forms' );
list( $code, $one ) = $read( $other );
liberonda_forms_eq( array( 200, 'Your name', '' ), array( $code, $one['texts']['field.name.label']['source'] ?? null, $one['texts']['field.name.label']['text'] ?? null ), 'reads sources and translations' );
list( $code, $one ) = liberonda_forms_rest(
	'PUT',
	"/forms/$other/translations",
	array(
		'lang'     => 'it_IT',
		'texts'    => array( 'field.topic.option.a.b' => 'Vendite' ),
		'sources'  => array( 'field.topic.option.a.b' => Schema::source_hash( 'Sales' ) ),
		'revision' => $one['revision'] ?? '',
	)
);
liberonda_forms_eq( array( 200, 'Vendite' ), array( $code, $one['texts']['field.topic.option.a.b']['text'] ?? null ), 'writes them' );
liberonda_forms_eq( 403, liberonda_forms_rest( 'GET', "/admin/forms/$other" )[0], 'but no form' );
liberonda_forms_eq( 403, liberonda_forms_rest( 'GET', '/admin/entries' )[0], 'and no answers' );
wp_set_current_user( $nobody );
liberonda_forms_eq( 403, $read( $other )[0], 'closed to others' );
liberonda_forms_eq( 403, liberonda_forms_rest( 'PUT', "/forms/$other/translations", array( 'lang' => 'it_IT', 'texts' => array() ) )[0], 'for writing too' );
wp_set_current_user( $trans );

// Proposals: only with a translator that can, and nothing is saved.
if ( ! is_callable( array( 'Liberonda\\Translate\\API', 'translate_texts' ) ) ) {
	list( $code ) = liberonda_forms_rest( 'POST', "/forms/$other/translations/propose", array( 'lang' => 'it_IT' ) );
	liberonda_forms_eq( 501, $code, 'no translator on this site' );
}
add_filter(
	'liberonda_forms_translate_texts',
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
list( $code, $made ) = liberonda_forms_rest( 'POST', "/forms/$other/translations/propose", array( 'lang' => 'it_IT' ) );
liberonda_forms_eq( array( 200, '[it] Your name' ), array( $code, $made['texts']['field.name.label'] ?? null ), 'proposes what is missing' );
liberonda_forms_ok( ! isset( $made['texts']['field.topic.option.a.b'] ), 'not what is done' );
liberonda_forms_eq( $stored, Forms::get( $other )['doc'], 'saves nothing' );
list( $code, $made ) = liberonda_forms_rest( 'POST', "/forms/$other/translations/propose", array( 'lang' => 'it_IT', 'texts' => array( 'field.x.label' => 'Unsaved words' ) ) );
liberonda_forms_eq( '[it] Unsaved words', $made['texts']['field.x.label'] ?? null, 'or the texts the editor sends' );
remove_all_filters( 'liberonda_forms_translate_texts' );

// The source given to Liberonda Translate, in its language codes.
liberonda_forms_eq( array( 'it', 'en' ), array( Languages::code( 'it_IT' ), Languages::code( 'en_US' ) ), 'locale to code' );
wp_set_current_user( $trans );
$args  = Liberonda_Translate::args();
$items = $args['items'](
	array(
		'search'   => 'lbftr',
		'page'     => 1,
		'per_page' => 50,
		'ids'      => array( $other ),
	)
);
liberonda_forms_eq( array( 1, $other ), array( $items['total'], $items['items'][0]['id'] ?? 0 ), 'the form is an item' );
liberonda_forms_ok( false !== strpos( $items['items'][0]['edit_url'], (string) $other ), 'with a way to edit it' );
liberonda_forms_eq( 'Your name', $args['texts']( $other )['field.name.label']['text'], 'its texts' );
liberonda_forms_eq( 'en', $args['language']( $other ), 'its main language' );
wp_set_current_user( $trans );
liberonda_forms_ok( $args['can']( $other ), 'the translator may' );
$locale_of_it = 'it_IT';
liberonda_forms_eq( true, $args['save']( $other, 'it', array( 'field.name.label' => 'Nome' ), array( 'field.name.label' => 'Your name' ) ), 'saves' );
liberonda_forms_eq( array( 'text' => 'Nome', 'pending' => false ), Translations::get( $other, $locale_of_it )['field.name.label'], 'under the locale of the code' );
liberonda_forms_eq( 'Nome', $args['get']( $other, 'it' )['field.name.label']['text'] ?? null, 'and reads' );
$r = $args['save']( $other, 'it', array( 'field.name.label' => 'x' ), array( 'field.name.label' => 'Another sentence' ) );
liberonda_forms_ok( is_wp_error( $r ), 'a sentence that changed meanwhile is refused' );
wp_set_current_user( $nobody );
liberonda_forms_ok( ! $args['can']( $other ), 'others may not' );

// The plugin's own words: shown in both languages, never missing, and one form may say them otherwise.
wp_set_current_user( $trans );
$own   = liberonda_forms_make(
	array(
		'title'    => 'lbftr Standard',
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
liberonda_forms_eq( array( 'Last name', '' ), array( $words[ $last ]['source'] ?? null, $words[ $last ]['text'] ?? null ), 'the name of a box is shown' );
liberonda_forms_ok( ! isset( $words['field.name.part_labels.first'] ), 'not where the owner wrote one' );
liberonda_forms_ok( ! isset( $words['field.name.part_labels.middle'] ), 'nor for a box that is not in the form' );
liberonda_forms_ok( ! empty( $words['field.name.error.required']['source'] ) && ! isset( $words['field.email.error.required'] ), 'the messages a visitor can meet' );
liberonda_forms_ok( ! empty( $words['field.email.error.invalid']['source'] ), 'those of the type too' );
if ( in_array( $locale, Languages::built_in(), true ) ) {
	liberonda_forms_eq( 'Cognome', $words[ $last ]['standard'], 'with the translation of the plugin' );
}
liberonda_forms_eq( true, Translations::save( $own, $locale, array( $last => 'Casato', 'field.name.error.required' => 'Come ti chiami?' ), array( $last => $words[ $last ]['hash'] ) ), 'written for this form' );
$local = Schema::localize( Forms::published( $own ), $locale )['fields'][0];
liberonda_forms_eq( array( 'Casato', 'Come ti chiami?' ), array( $local['part_labels']['last'] ?? null, $local['errors']['required'] ?? null ), 'and visitors read it' );
liberonda_forms_eq( $left, Translations::status( $own, array( $locale ) )[ $locale ]['missing'], 'the count of what is missing stays' );
$doc = Forms::get( $own )['doc'];
$doc['fields'][0]['part_labels']['last'] = 'Family name';
Forms::save( $own, $doc );
liberonda_forms_ok( Translations::get( $own, $locale )[ $last ]['pending'], 'to check once the owner writes the original' );
liberonda_forms_eq( 'Family name', Schema::localize( Forms::get( $own )['doc'], $locale )['fields'][0]['part_labels']['last'], 'which is shown meanwhile' );
$r = Translations::save( $own, $locale, array( 'field.name.error.required' => '<a href="https://example.com">x</a>' ), array() );
liberonda_forms_eq( 'liberonda_forms_refused', is_wp_error( $r ) ? $r->get_error_code() : $r, 'nothing but words' );

require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( $users as $u ) {
	wp_delete_user( $u );
}
wp_set_current_user( $admin );
// What is switched off keeps its translations and their marks, whichever module it belongs to.
$parts  = new ReflectionProperty( Liberonda\Forms\Form_Parts::class, 'parts' );
$parts->setAccessible( true );
$before = $parts->getValue();
Liberonda\Forms\Form_Parts::add(
	'lbftest',
	static function ( array $raw ) {
		return $raw + array( 'enabled' => false, 'mode' => 'a', 'hello' => '', 'other' => '', 'rows' => array() );
	},
	static function ( array $group ) {
		return $group['enabled'] ? array( 'hello' => $group['hello'], 'row_1' => implode( '', $group['rows'] ) ) + ( 'a' === $group['mode'] ? array( 'other' => $group['other'] ) : array() ) : array();
	}
);
$groups = array(
	'lbftest'  => array( 'enabled' => true, 'mode' => 'a', 'hello' => 'Hello', 'other' => 'Other', 'rows' => array( 'Row' ) ),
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
	liberonda_forms_ok( (bool) preg_grep( "/^settings\\.$name\\./", array_keys( $texts ) ), "$name has texts" );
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
liberonda_forms_eq( array(), preg_grep( '/^settings\.(' . implode( '|', array_keys( $groups ) ) . ')\./', array_keys( Schema::texts( $off ) ) ), 'nothing to translate in what is off' );
liberonda_forms_eq( array(), array_diff_key( $on['translations']['it_IT'], $off['translations']['it_IT'] ), 'switching off deletes no translation' );
liberonda_forms_eq( array(), array_diff_assoc( $on['translation_sources']['it_IT'], $off['translation_sources']['it_IT'] ), 'nor the mark of its original' );
$mode = $on;
$mode['settings']['lbftest']['mode']  = 'b';
$mode['settings']['account']['mode']  = 'update';
$mode = Schema::sanitize( $mode )['translations']['it_IT'];
liberonda_forms_ok( isset( $mode['settings.lbftest.other'], $mode['settings.account.subject'], $mode['settings.account.mail_message'] ), 'nor does another choice of the group' );
$gone = $off;
$gone['settings']['pdf']['blocks'] = array();
liberonda_forms_eq( array(), preg_grep( '/^settings\.pdf\.block_/', array_keys( Schema::sanitize( $gone )['translations']['it_IT'] ) ), 'a text that is gone takes its translation with it' );
$parts->setValue( null, $before );

liberonda_forms_done();
