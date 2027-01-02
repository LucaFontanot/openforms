<?php
/**
 * Settings of the fields: old and new documents, parts, choices of the site, dates, codes,
 * answers accepted once, starting values.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Fields;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Start_Values;
use Liberonda\Forms\Submission;

add_filter( 'liberonda_forms_send_after_response', '__return_false' );

/** A field as the schema stores it. */
function liberonda_forms_made( $type, array $extra = array() ) {
	$doc = Schema::sanitize( array( 'fields' => array( $extra + array( 'type' => $type, 'key' => 'a', 'label' => 'A' ) ) ) );
	return $doc['fields'][0];
}

/** Error codes for a posted value. */
function liberonda_forms_found( array $field, $raw, array $ctx = array() ) {
	$type = Fields::get( $field['type'] );
	$ctx += array( 'lang' => 'en_US', 'required' => false, 'options' => null, 'values' => array(), 'confirm' => null );
	return array_keys( $type->validate( $type->parse( $raw, $field ), $field, $ctx ) );
}

/** HTML of a control. */
function liberonda_forms_html( array $field, $value = '', array $ctx = array() ) {
	return Fields::get( $field['type'] )->control( $field, $value, $ctx + array( 'name' => 'liberonda_forms[a]', 'id' => 'f-a', 'form' => 'f', 'lang' => 'en_US', 'required' => false ) );
}

/* A document of the first version keeps its look; a new field has the new one. */
$first = array( 'errors' => array(), 'logic' => array(), 'prefill' => '' );
foreach ( array(
	array( 'name', 'label_position', '', 'hidden' ),
	array( 'phone', 'phone_look', 'separate', 'combined' ),
	array( 'date', 'date_look', 'native', 'popup' ),
	array( 'currency', 'currency_look', 'code', 'symbol' ),
	array( 'richtext', 'toolbar', false, true ),
	array( 'textarea', 'auto_grow', false, true ),
	array( 'multiselect', 'searchable', false, true ),
) as $case ) {
	list( $type, $key, $old, $new ) = $case;
	$before = liberonda_forms_made( $type, $first );
	liberonda_forms_eq( $old, $before[ $key ], "$type from before: $key" );
	liberonda_forms_eq( $new, liberonda_forms_made( $type )[ $key ], "$type made now: $key" );
	liberonda_forms_eq( $before, liberonda_forms_made( $type, $before ), "$type: cleaned again it stays the same" );
}
liberonda_forms_eq( 'both', liberonda_forms_made( 'name', $first + array( 'require_both' => true ) )['name_required'], 'both names were asked, and are' );
liberonda_forms_eq( 'off', liberonda_forms_made( 'address', $first + array( 'show_line2' => false ) )['ask_line2'], 'the second line was off, and is' );

/* Limits that no answer can meet are said at publishing, not before, and never by mistake. */
$wrong = static function ( $type, array $extra ) {
	return array_keys( Fields::get( $type )->problems( liberonda_forms_made( $type, $extra ) ) );
};
foreach ( array(
	array( 'number', array( 'min' => '10', 'max' => '5' ), 'max' ),
	array( 'currency', array( 'min' => '10', 'max' => '5' ), 'max' ),
	array( 'quantity', array( 'min' => '3', 'max' => '2' ), 'max' ),
	array( 'quantity', array( 'min' => '2000000' ), 'min' ),
	array( 'product', array( 'min' => '3', 'max' => '2' ), 'max' ),
	array( 'slider', array( 'min' => '10', 'max' => '5' ), 'max' ),
	array( 'date', array( 'min' => '2027-05-01', 'max' => '2027-01-01' ), 'max' ),
	array( 'daterange', array( 'min' => '2027-05-01', 'max' => '2027-01-01' ), 'max' ),
	array( 'date', array( 'min' => '+2 weeks', 'max' => '+7 days' ), 'max' ),
	array( 'date', array( 'min' => 'today', 'max' => '-1 month' ), 'max' ),
	array( 'date', array( 'min' => '+2 years', 'max' => '+6 months' ), 'max' ),
	array( 'date', array( 'min' => '+90 days', 'max' => '+2 months' ), 'max' ),
	array( 'date', array( 'with_time' => true, 'time_min' => '18:00', 'time_max' => '09:00' ), 'time_max' ),
	array( 'time', array( 'min' => '18:00', 'max' => '09:00' ), 'max' ),
	array( 'daterange', array( 'min_days' => 7, 'max_days' => 3 ), 'max_days' ),
	array( 'text', array( 'minlength' => 20, 'maxlength' => 10 ), 'maxlength' ),
	array( 'textarea', array( 'minlength' => 20, 'maxlength' => 10 ), 'maxlength' ),
	array( 'textarea', array( 'min_words' => 20, 'max_words' => 10 ), 'max_words' ),
	array( 'richtext', array( 'min_words' => 20, 'max_words' => 10 ), 'max_words' ),
	array( 'checkboxes', array( 'min_choices' => 3, 'max_choices' => 2 ), 'max_choices' ),
	array( 'checkboxes', array( 'min_choices' => 3, 'options' => array( array( 'value' => 'a', 'label' => 'A' ), array( 'value' => 'b', 'label' => 'B' ) ) ), 'min_choices' ),
) as $case ) {
	liberonda_forms_eq( array( $case[2] ), $wrong( $case[0], $case[1] ), "$case[0]: limits against each other in $case[2]: " . wp_json_encode( $case[1] ) );
}
foreach ( array(
	array( 'number', array( 'min' => '5', 'max' => '5' ) ),
	array( 'number', array( 'min' => '-5', 'max' => '' ) ),
	array( 'product', array( 'sold' => 'once', 'min' => '3', 'max' => '2' ) ),
	array( 'date', array( 'min' => 'today', 'max' => '2020-01-01' ) ),
	array( 'date', array( 'min' => '2090-01-01', 'max' => '+1 year' ) ),
	array( 'date', array( 'min' => 'today', 'max' => '+7 days' ) ),
	array( 'date', array( 'min' => '-100 years', 'max' => '-18 years' ) ),
	array( 'date', array( 'min' => '+30 days', 'max' => '+1 month' ) ),
	array( 'date', array( 'min' => '-1 month', 'max' => '-30 days' ) ),
	array( 'date', array( 'with_time' => false, 'time_min' => '18:00', 'time_max' => '09:00' ) ),
	array( 'daterange', array( 'min_days' => 7, 'max_days' => 0 ) ),
	array( 'text', array( 'minlength' => 20, 'maxlength' => 0 ) ),
	array( 'checkboxes', array( 'min_choices' => 3, 'max_choices' => 0, 'choices_from' => 'countries' ) ),
	array( 'checkboxes', array( 'min_choices' => 2, 'other' => true, 'options' => array( array( 'value' => 'a', 'label' => 'A' ) ) ) ),
) as $case ) {
	liberonda_forms_eq( array(), $wrong( $case[0], $case[1] ), "$case[0]: nothing wrong with " . wp_json_encode( $case[1] ) );
}
$crossed = liberonda_forms_make( array( 'title' => 'Crossed', 'fields' => array( array( 'type' => 'number', 'key' => 'n', 'label' => 'N', 'min' => '10', 'max' => '5' ) ) ), false );
liberonda_forms_ok( $crossed && null === Forms::published( $crossed ), 'the draft is saved' );
liberonda_forms_ok( ! Forms::publish( $crossed ), 'and not published' );

/* Text with nothing in it is no answer. */
foreach ( array( '<!-- x -->', '<p><br></p>', '<b></b>', '<p>&nbsp;</p>', '<ul><li></li></ul>' ) as $nothing ) {
	liberonda_forms_eq( array( 'required' ), liberonda_forms_found( liberonda_forms_made( 'richtext' ), $nothing, array( 'required' => true ) ), "nothing written: $nothing" );
}
liberonda_forms_eq( '<p>a &lt; b</p>', Fields::get( 'richtext' )->parse( '<p>a < b</p>', liberonda_forms_made( 'richtext' ) ), 'what is written stays' );

/* A list of countries left from another choice counts for nothing. */
foreach ( array( 'field', 'none' ) as $mode ) {
	$left = liberonda_forms_made( 'address', array( 'country_mode' => $mode, 'country_field' => 'home', 'countries' => array( 'IT' ) ) );
	liberonda_forms_eq( '', Liberonda\Forms\Fields\Address::fixed( $left ), "$mode: the country is not that of the old list" );
}
liberonda_forms_eq( 'IT', Liberonda\Forms\Fields\Address::fixed( liberonda_forms_made( 'address', array( 'country_mode' => 'choose', 'countries' => array( 'IT' ) ) ) ), 'one country to choose from is fixed' );

/* Parts nobody is asked are not taken. A period with an end that is missing. */
$asked = liberonda_forms_made( 'name', array( 'name_format' => 'first_last' ) );
$given = array( 'prefix' => 'Dr', 'first' => 'Ada', 'middle' => 'K', 'last' => 'Lovelace', 'suffix' => 'Jr' );
liberonda_forms_eq( array( 'prefix' => '', 'first' => 'Ada', 'middle' => '', 'last' => 'Lovelace' ), Fields::get( 'name' )->parse( $given, $asked ), 'parts of the name that are not asked stay empty' );
liberonda_forms_eq( $given, Fields::get( 'name' )->parse( $given, $asked + array( 'stored' => $given ) ), 'an older entry keeps them when it is corrected' );
$range = liberonda_forms_made( 'range' );
liberonda_forms_eq( Fields::get( 'slider' )->format( '5', $range, 'en_US' ), Fields::get( 'range' )->format( array( 'from' => '5' ), $range, 'en_US' ), 'one end alone' );
liberonda_forms_eq( '', Fields::get( 'range' )->format( array( 'from' => array( 'x' ) ), $range, 'en_US' ), 'a list is no end' );
liberonda_forms_ok( false !== strpos( liberonda_forms_html( liberonda_forms_made( 'date' ) ), 'max="9999-12-31"' ) && false === strpos( liberonda_forms_html( liberonda_forms_made( 'date', array( 'max' => '2030-01-01' ) ) ), '9999' ), 'a year has four digits' );

/* Name. */
$name = liberonda_forms_made( 'name', array( 'label' => 'Name' ) );
$html = liberonda_forms_html( $name );
liberonda_forms_ok( false !== strpos( $html, '>First name<' ) && false !== strpos( $html, '>Last name<' ), 'two boxes with their names' );
$id    = liberonda_forms_make( array( 'title' => 'Parts', 'fields' => array( array( 'type' => 'name', 'key' => 'who', 'label' => 'Name' ) ) ), true );
$page  = Renderer::form( $id );
liberonda_forms_ok( false !== strpos( $page, 'lbf-no-label' ), 'the name of the field is only read aloud' );
foreach ( array( 'hidden', 'placeholder' ) as $where ) {
	$html = liberonda_forms_html( liberonda_forms_made( 'name', array( 'sub_labels' => $where ) ) );
	liberonda_forms_eq( 2, preg_match_all( '/<label for="[^"]+" class="lbf-sr">/', $html ), "$where: the names are there for screen readers" );
	liberonda_forms_eq( 'placeholder' === $where, false !== strpos( $html, 'placeholder="First name"' ), "$where: in the box" );
}
$html = liberonda_forms_html( liberonda_forms_made( 'name', array( 'part_labels' => array( 'first' => 'Nome <b>' ), 'part_placeholders' => array( 'last' => 'Rossi"' ) ) ) );
liberonda_forms_ok( false === strpos( $html, '<b>' ) && false !== strpos( $html, 'Nome' ) && false !== strpos( $html, 'placeholder="Rossi&quot;"' ), 'names and examples of the owner, escaped' );
$html = liberonda_forms_html( liberonda_forms_made( 'name', array( 'name_format' => 'full' ) ) );
liberonda_forms_eq( 1, preg_match_all( '/<input/', $html ), 'one box for the full name' );
liberonda_forms_eq( array( 'last:required' ), liberonda_forms_found( liberonda_forms_made( 'name', array( 'name_required' => 'last' ) ), array( 'first' => 'Ada' ), array( 'required' => true ) ), 'only the last name is required' );

/* Address. */
$address = liberonda_forms_made( 'address', array( 'country_mode' => 'none', 'ask_line2' => 'off', 'ask_state' => 'off', 'ask_city' => 'required', 'ask_postcode' => 'optional' ) );
$html    = liberonda_forms_html( $address );
liberonda_forms_ok( false === strpos( $html, '[line2]' ) && false === strpos( $html, '[state]' ) && false === strpos( $html, '[country]' ) && false !== strpos( $html, '[city]' ), 'boxes that are off are not there' );
liberonda_forms_ok( in_array( 'city:required', liberonda_forms_found( $address, array( 'line1' => 'Via Roma 1' ), array( 'required' => true ) ), true ), 'a box can be required by itself' );

/* Choices of the site. */
$list = liberonda_forms_made( 'select', array( 'choices_from' => 'list', 'source_list' => "Red\nGreen\n\nBlue" ) );
liberonda_forms_eq( array(), liberonda_forms_found( $list, 'Green' ), 'one of the list' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_found( $list, 'Pink' ), 'not of the list' );
$post  = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Lbf choice page' ) );
$draft = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Lbf draft page' ) );
$pages = liberonda_forms_made( 'radio', array( 'choices_from' => 'posts', 'source_type' => 'page', 'source_value' => 'id' ) );
$html  = liberonda_forms_html( $pages );
liberonda_forms_ok( false !== strpos( $html, 'Lbf choice page' ) && false === strpos( $html, 'Lbf draft page' ), 'published pages only' );
liberonda_forms_eq( array( array(), array( 'invalid' ) ), array( liberonda_forms_found( $pages, (string) $post ), liberonda_forms_found( $pages, (string) $draft ) ), 'the same on the server' );
wp_delete_post( $post, true );
wp_delete_post( $draft, true );
$none = liberonda_forms_made( 'checkboxes', array( 'none' => true, 'options' => array( array( 'label' => 'x' ), array( 'label' => 'y' ) ) ) );
liberonda_forms_eq( array(), liberonda_forms_found( $none, array( '__none__' ) ), 'none of these' );
liberonda_forms_ok( array() !== liberonda_forms_found( $none, array( '__none__', 'x' ) ) || array( '__none__' ) === Fields::get( 'checkboxes' )->parse( array( '__none__', 'x' ), $none ), 'and nothing beside it' );

/* Text. */
$iban = liberonda_forms_made( 'text', array( 'text_kind' => 'iban' ) );
liberonda_forms_eq( array(), liberonda_forms_found( $iban, 'IT60 X054 2811 1010 0000 0123 456' ), 'an IBAN' );
liberonda_forms_eq( array( 'format' ), liberonda_forms_found( $iban, 'IT61 X054 2811 1010 0000 0123 456' ), 'a wrong one' );
liberonda_forms_eq( array( 'format' ), liberonda_forms_found( liberonda_forms_made( 'text', array( 'text_kind' => 'digits' ) ), '12a' ), 'digits only' );
$pattern = liberonda_forms_made( 'text', array( 'text_kind' => 'pattern', 'pattern' => '[A-Z]{2}\d{3}' ) );
liberonda_forms_eq( array( array(), array( 'format' ) ), array( liberonda_forms_found( $pattern, 'AB123' ), liberonda_forms_found( $pattern, 'xAB123' ) ), 'a pattern covers the whole answer' );
$start = microtime( true );
liberonda_forms_found( liberonda_forms_made( 'text', array( 'text_kind' => 'pattern', 'pattern' => '(a+)+b' ) ), str_repeat( 'a', 5000 ) );
liberonda_forms_ok( microtime( true ) - $start < 2, 'a slow pattern is given up' );
liberonda_forms_eq( array( 'card' ), liberonda_forms_found( liberonda_forms_made( 'text', array( 'refuse_cards' => true ) ), 'my card 4242 4242 4242 4242' ), 'a card number is refused' );
liberonda_forms_eq( 'ADA', Fields::get( 'text' )->parse( 'ada', liberonda_forms_made( 'text', array( 'transform' => 'upper' ) ) ), 'capitals on the server too' );
$words = liberonda_forms_made( 'textarea', array( 'max_words' => 3 ) );
liberonda_forms_eq( array( array(), array( 'max_words' ) ), array( liberonda_forms_found( $words, 'one two three' ), liberonda_forms_found( $words, 'one two three four' ) ), 'words are counted' );

/* E-mail and password. */
liberonda_forms_eq( array( 'domain' ), liberonda_forms_found( liberonda_forms_made( 'email', array( 'block_free' => true ) ), 'a@gmail.com' ), 'a free address' );
$firm = liberonda_forms_made( 'email', array( 'allowed_domains' => 'example.org' ) );
liberonda_forms_eq( array( array(), array( 'domain' ) ), array( liberonda_forms_found( $firm, 'a@example.org' ), liberonda_forms_found( $firm, 'a@example.com' ) ), 'one domain only' );
liberonda_forms_eq( array( 'rules' ), liberonda_forms_found( liberonda_forms_made( 'password', array( 'must_have' => array( 'upper', 'digit' ) ) ), 'lowercase-only' ), 'rules of a password' );

/* Dates. */
$day = liberonda_forms_made( 'date', array( 'blocked_days' => array( 'd0' ), 'blocked_dates' => "2030-12-25\n2030-08-01 - 2030-08-15" ) );
liberonda_forms_eq( array( 'blocked' ), liberonda_forms_found( $day, '2030-01-06' ), 'a Sunday' );
liberonda_forms_eq( array( 'blocked' ), liberonda_forms_found( $day, '2030-12-25' ), 'a blocked day' );
liberonda_forms_eq( array(), liberonda_forms_found( $day, '2030-01-07' ), 'a Monday' );
$timed = liberonda_forms_made( 'date', array( 'with_time' => true, 'time_min' => '09:00', 'time_max' => '12:00', 'time_step' => 30 ) );
liberonda_forms_eq( '2030-01-07 09:30', Fields::get( 'date' )->parse( array( 'date' => '2030-01-07', 'time' => '09:30' ), $timed ), 'day and time' );
liberonda_forms_eq( array( array(), array( 'time' ) ), array( liberonda_forms_found( $timed, array( 'date' => '2030-01-07', 'time' => '09:30' ) ), liberonda_forms_found( $timed, array( 'date' => '2030-01-07', 'time' => '09:40' ) ) ), 'only the times offered' );
$own = static function ( $type, array $more, $value, $code ) {
	$field = liberonda_forms_made( $type, $more + array( 'errors' => array( $code => 'Mine' ) ) );
	return array_values( Fields::get( $type )->validate( Fields::get( $type )->parse( $value, $field ), $field, array( 'lang' => 'en_US', 'required' => false, 'values' => array() ) ) );
};
liberonda_forms_eq( array( 'Mine' ), $own( 'date', array( 'blocked_days' => array( 'd0' ) ), '2030-01-06', 'blocked' ), 'own words for a blocked day' );
liberonda_forms_eq( array( 'Mine' ), $own( 'date', array( 'with_time' => true ), array( 'date' => '2030-01-07', 'time' => '' ), 'time' ), 'own words for a missing time' );
liberonda_forms_eq( array( 'Mine' ), $own( 'daterange', array( 'min_days' => 3 ), array( 'from' => '2030-01-07', 'to' => '2030-01-08' ), 'min_days' ), 'own words for a short period' );
liberonda_forms_eq( array( 'Mine' ), $own( 'text', array( 'refuse_cards' => true ), '4111 1111 1111 1111', 'card' ), 'own words for the number of a card' );
liberonda_forms_eq( array( 'to:max_days' ), liberonda_forms_found( liberonda_forms_made( 'daterange', array( 'max_days' => 3 ) ), array( 'from' => '2030-01-07', 'to' => '2030-01-10' ) ), 'a period that is too long' );

/* Answers accepted once. */
$id   = liberonda_forms_make( array( 'title' => 'Once', 'fields' => array( array( 'type' => 'email', 'key' => 'mail', 'label' => 'Mail', 'unique' => true, 'errors' => array( 'unique' => 'Already here' ) ) ), 'confirmations' => array( array( 'message' => 'ok' ) ) ), true );
$send = static function ( $mail ) use ( $id ) {
	return Submission::process( $id, array( 'liberonda_forms' => array( 'mail' => $mail ) ), array( 'js' => true, 'trusted' => true, 'skip_spam' => true ) );
};
liberonda_forms_eq( 'ok', $send( 'once@example.org' )['status'], 'the first is taken' );
$again = $send( 'Once@example.org' );
liberonda_forms_eq( array( 'invalid', 'Already here' ), array( $again['status'], $again['errors']['mail']['message'] ?? '' ), 'the second is not, whatever its letters' );
global $wpdb;
$entry = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id = %d', Liberonda\Forms\Install::table( 'entries' ), $id ) );
$wpdb->update( Liberonda\Forms\Install::table( 'entries' ), array( 'status' => 'trash' ), array( 'id' => $entry ) );
liberonda_forms_eq( 'ok', $send( 'once@example.org' )['status'], 'what is in the trash does not count' );
$second = $send( 'other@example.org' );
$other  = Liberonda\Forms\Entries::get( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE form_id = %d', Liberonda\Forms\Install::table( 'entries' ), $id ) ) );
liberonda_forms_eq( 'other@example.org', $other['data']['mail'] ?? '', 'the last one' );
$done = Liberonda\Forms\Answers::edit( $other, array( 'mail' => 'once@example.org' ) );
liberonda_forms_eq( array( 'liberonda_forms_invalid', 'Already here' ), is_wp_error( $done ) ? array( $done->get_error_code(), $done->get_error_data()['errors']['mail'] ?? '' ) : $done, 'nor can the panel write an answer another message holds' );
liberonda_forms_eq( 'other@example.org', Liberonda\Forms\Entries::get( $other['id'] )['data']['mail'], 'nothing was written' );
liberonda_forms_eq( 1, Liberonda\Forms\Answers::edit( $other, array( 'mail' => 'other@example.org' ) ), 'its own answer is no obstacle' );
liberonda_forms_eq( 1, Liberonda\Forms\Answers::edit( $other, array( 'mail' => 'third@example.org' ) ), 'a free one is written' );
$told = static function () use ( $entry ) {
	return array_values( preg_grep( '/^Duplicate: .*"Mail"/', array_column( Liberonda\Forms\Entries::notes( $entry ), 'text' ) ) );
};
liberonda_forms_eq( array( true, 'read' ), array( Liberonda\Forms\Entries::set_status( $entry, 'read' ), Liberonda\Forms\Entries::get( $entry )['status'] ), 'an entry comes back although another one has its answer' );
liberonda_forms_eq( 1, count( $told() ), 'a note names the duplicate' );
Liberonda\Forms\Entries::set_status( $entry, 'trash' );
Liberonda\Forms\Entries::set_status( $entry, 'read' );
liberonda_forms_eq( 1, count( $told() ), 'said once' );
Liberonda\Forms\Entries::set_status( $other['id'], 'trash' );
Liberonda\Forms\Entries::set_status( $other['id'], 'read' );
liberonda_forms_eq( array(), preg_grep( '/^Duplicate/', array_column( Liberonda\Forms\Entries::notes( $other['id'] ), 'text' ) ), 'no note where nothing is doubled' );

/* Starting values. */
$user = wp_insert_user( array( 'user_login' => 'liberonda_forms_start', 'user_pass' => wp_generate_password(), 'user_email' => 'start@example.org', 'first_name' => 'Ada', 'last_name' => 'Lovelace' ) );
update_user_meta( $user, 'liberonda_forms_city', 'London' );
update_user_meta( $user, 'liberonda_forms_api_token', 'hush' );
$id = liberonda_forms_make(
	array(
		'title'  => 'Start',
		'fields' => array(
			array( 'type' => 'email', 'key' => 'mail', 'label' => 'Mail', 'default' => '{user:email}' ),
			array( 'type' => 'text', 'key' => 'city', 'label' => 'City', 'default' => '{user:meta.liberonda_forms_city}' ),
			array( 'type' => 'text', 'key' => 'token', 'label' => 'Token', 'default' => '{user:meta.liberonda_forms_api_token}' ),
			array( 'type' => 'text', 'key' => 'form', 'label' => 'Form', 'default' => 'About {form:title}' ),
			array( 'type' => 'hidden', 'key' => 'from', 'default' => '{utm:source}' ),
			array( 'type' => 'name', 'key' => 'who', 'label' => 'Name', 'from_user' => true ),
		),
	),
	true
);
wp_set_current_user( $user );
Renderer::reset();
$page = Renderer::form( $id );
liberonda_forms_ok( false === strpos( $page, 'start@example.org' ) && false === strpos( $page, 'London' ) && false === strpos( $page, 'value="{' ), 'the page, which may be cached, holds nothing of the person' );
liberonda_forms_ok( false !== strpos( $page, 'value="About Start"' ), 'what is the same for everybody is printed' );
liberonda_forms_eq(
	array( 'email' => 'start@example.org', 'meta.liberonda_forms_city' => 'London', 'meta.liberonda_forms_api_token' => '', 'first_name' => 'Ada', 'last_name' => 'Lovelace' ),
	Start_Values::of_user( Forms::published( $id ), $user ),
	'only what the form asks for, and no secrets'
);
$ask = static function ( array $headers ) use ( $id ) {
	$request = new WP_REST_Request( 'GET', "/liberonda-forms/v1/me/$id" );
	foreach ( $headers as $header => $value ) {
		$request->set_header( $header, $value );
	}
	return rest_do_request( $request );
};
$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user, time() + 600, 'logged_in' );
$mine                        = $ask( array( 'X-Liberonda-Forms-Me' => '1', 'Sec-Fetch-Site' => 'same-origin' ) );
liberonda_forms_eq( 'Ada', ( (array) $mine->get_data()['user'] )['first_name'] ?? null, 'the person reads their own' );
liberonda_forms_ok( false !== strpos( $mine->get_headers()['Cache-Control'], 'no-store' ), 'and no cache keeps it' );
liberonda_forms_eq( array(), (array) $ask( array( 'Sec-Fetch-Site' => 'same-origin' ) )->get_data()['user'], 'not without the header' );
liberonda_forms_eq( array(), (array) $ask( array( 'X-Liberonda-Forms-Me' => '1', 'Sec-Fetch-Site' => 'cross-site' ) )->get_data()['user'], 'not for another site' );
unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
liberonda_forms_eq( array(), (array) $ask( array( 'X-Liberonda-Forms-Me' => '1' ) )->get_data()['user'], 'not when logged out' );
wp_set_current_user( 0 );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $user );

liberonda_forms_done();
