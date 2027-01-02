<?php
/**
 * Start value from the address, choices in columns, own error texts, character counter.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Fields;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Schema;

wp_set_current_user( 0 );

/** A field as the schema stores it. */
function liberonda_forms_one( $type, array $extra = array() ) {
	$doc = Schema::sanitize( array( 'fields' => array( $extra + array( 'type' => $type, 'key' => 'a', 'label' => 'A' ) ) ) );
	return $doc['fields'][0];
}

/* Name of the parameter. */
liberonda_forms_eq( 'utm_Source-2', liberonda_forms_one( 'text', array( 'prefill' => 'utm_Source-2' ) )['prefill'], 'name kept, case too' );
liberonda_forms_eq( '', liberonda_forms_one( 'text' )['prefill'], 'empty by default' );
foreach ( array( 'a b', 'x"><script>', 'a[b]', 'a=b', str_repeat( 'a', 61 ), array( 'x' ), "a\n" ) as $bad ) {
	liberonda_forms_eq( '', liberonda_forms_one( 'text', array( 'prefill' => $bad ) )['prefill'], 'refused name ' . wp_json_encode( $bad ) );
}
foreach ( array( 'password', 'privacy', 'terms', 'name', 'address', 'daterange', 'section', 'page', 'html' ) as $type ) {
	liberonda_forms_eq( '', liberonda_forms_one( $type, array( 'prefill' => 'x' ) )['prefill'], "never for $type" );
}
liberonda_forms_eq( '', liberonda_forms_one( 'text', array( 'prefill' => 'x', 'sensitive' => true ) )['prefill'], 'never when sensitive' );
foreach ( array( 'email', 'number', 'select', 'checkboxes', 'textarea', 'date', 'country', 'phone' ) as $type ) {
	liberonda_forms_eq( 'x', liberonda_forms_one( $type, array( 'prefill' => 'x' ) )['prefill'], "allowed for $type" );
	liberonda_forms_ok( Fields::get( $type )->prefillable(), "$type says so" );
}

/* The hidden field reads the address the same way. */
$hidden = liberonda_forms_one( 'hidden', array( 'source' => 'param', 'param' => 'Ref', 'default' => 'none' ) );
liberonda_forms_eq( array( 'Ref', 'Ref' ), array( $hidden['param'], $hidden['prefill'] ), 'hidden: parameter becomes prefill' );
liberonda_forms_eq( '', liberonda_forms_one( 'hidden', array( 'source' => 'page_url', 'prefill' => 'x' ) )['prefill'], 'hidden: other sources are not replaced' );
liberonda_forms_eq( '', liberonda_forms_one( 'hidden', array( 'source' => 'param', 'param' => 'ref', 'sensitive' => true ) )['prefill'], 'hidden sensitive' );
$ctx          = array( 'name' => 'liberonda_forms[a]', 'id' => 'f-a', 'form' => 'f', 'lang' => 'en_US' );
$_GET['Ref']  = 'from-the-address';
$_GET['ref']  = 'from-the-address';
$html         = Fields::get( 'hidden' )->control( $hidden, 'none', $ctx );
liberonda_forms_ok( false !== strpos( $html, 'value="none"' ) && false === strpos( $html, 'from-the-address' ), 'PHP never reads the address' );
unset( $_GET['Ref'], $_GET['ref'] );

/* Names that WordPress reads itself would open another page, or none. */
$issues = static function ( array $field ) {
	$doc = Schema::sanitize( array( 'fields' => array( $field + array( 'key' => 'a', 'label' => 'A' ) ) ) );
	return array_values(
		array_filter(
			Liberonda\Forms\Form_Check::issues( $doc ),
			static function ( $issue ) {
				return 'reserved_parameter' === $issue['code'];
			}
		)
	);
};
foreach ( array( 'name', 's', 'attachment', 'p', 'page', 'year', 'error', 'author', 'category_name', 'rest_route', 'liberonda_forms_done', 'liberonda_forms_preview' ) as $taken ) {
	$found = $issues( array( 'type' => 'text', 'prefill' => $taken ) );
	liberonda_forms_eq( array( 'error', 'a', 'prefill' ), $found ? array( $found[0]['level'], $found[0]['field'], $found[0]['setting'] ) : array(), "$taken refused" );
	liberonda_forms_ok( $found && false !== strpos( $found[0]['message'], '"your_' . $taken . '"' ), "$taken: another name is suggested" );
}
liberonda_forms_eq( 'param', $issues( array( 'type' => 'hidden', 'source' => 'param', 'param' => 'name' ) )[0]['setting'] ?? null, 'hidden too' );
liberonda_forms_eq( array(), $issues( array( 'type' => 'text', 'prefill' => 'who' ) ), 'free name' );
liberonda_forms_eq( array(), $issues( array( 'type' => 'text', 'prefill' => 'Name' ) ), 'case matters, as for WordPress' );
$own = static function ( $vars ) {
	$vars[] = 'shop_only';
	return $vars;
};
add_filter( 'query_vars', $own );
liberonda_forms_eq( 1, count( $issues( array( 'type' => 'text', 'prefill' => 'shop_only' ) ) ), 'variables of the running site too' );
remove_filter( 'query_vars', $own );

/* Columns. */
foreach ( array( 'radio', 'checkboxes' ) as $type ) {
	$options = array( 'options' => array( array( 'value' => 'x', 'label' => 'X' ) ), 'other' => true );
	liberonda_forms_eq( '1', liberonda_forms_one( $type )['layout'], "$type: one column at first" );
	liberonda_forms_eq( '1', liberonda_forms_one( $type, array( 'layout' => '7" onclick="' ) )['layout'], "$type: unknown layout" );
	foreach ( array( '1' => 'lbf-choices"', '2' => 'lbf-choices lbf-cols-2"', '3' => 'lbf-choices lbf-cols-3"', '6' => 'lbf-choices lbf-cols-6"', 'row' => 'lbf-choices lbf-cols-row"' ) as $layout => $class ) {
		$html = Fields::get( $type )->control( liberonda_forms_one( $type, array( 'layout' => (string) $layout ) + $options ), '', $ctx );
		liberonda_forms_ok( false !== strpos( $html, 'class="' . $class ), "$type layout $layout" );
	}
}
liberonda_forms_ok( ! isset( liberonda_forms_one( 'multiselect' )['layout'] ), 'a list has no columns' );

/* Own texts of the other errors. */
$codes = array(
	'text'        => array( 'minlength', 'maxlength', 'format', 'card', 'unique' ),
	'textarea'    => array( 'minlength', 'maxlength', 'min_words', 'max_words' ),
	'richtext'    => array( 'minlength', 'maxlength', 'min_words', 'max_words' ),
	'password'    => array( 'minlength', 'rules' ),
	'email'       => array( 'invalid', 'domain', 'unique' ),
	'number'      => array( 'invalid', 'min', 'max', 'unique' ),
	'currency'    => array( 'invalid', 'min', 'max', 'unique' ),
	'date'        => array( 'invalid', 'min', 'max', 'blocked', 'time' ),
	'time'        => array( 'invalid', 'min', 'max', 'step' ),
	'daterange'   => array( 'invalid', 'min', 'max', 'blocked', 'order', 'min_days', 'max_days' ),
	'checkboxes'  => array( 'invalid', 'min_choices', 'max_choices' ),
	'multiselect' => array( 'invalid', 'min_choices', 'max_choices' ),
	'radio'       => array( 'invalid' ),
);
foreach ( $codes as $type => $wanted ) {
	liberonda_forms_eq( $wanted, array_keys( Fields::get( $type )->error_codes() ), "codes of $type" );
}
foreach ( array( 'hidden', 'section', 'privacy' ) as $type ) {
	liberonda_forms_eq( array(), Fields::get( $type )->error_codes(), "no codes for $type" );
}

/* On the page: data, scripts, translations. */
$id = Forms::create(
	array(
		'title'     => 'Options test',
		'languages' => array( 'it_IT' ),
		'fields'    => array(
			array( 'type' => 'text', 'key' => 'who', 'label' => 'Who', 'prefill' => 'who', 'maxlength' => 20, 'errors' => array( 'maxlength' => 'Too long "<b>' ) ),
			array( 'type' => 'date', 'key' => 'day', 'label' => 'Day', 'errors' => array( 'invalid' => 'Not a day' ) ),
			array( 'type' => 'text', 'key' => 'secret', 'label' => 'Secret', 'prefill' => 'secret', 'sensitive' => true ),
			array( 'type' => 'hidden', 'key' => 'ref', 'source' => 'param', 'param' => 'ref' ),
		),
	)
);
Forms::publish( $id );
$_GET['ref'] = 'leak';
Renderer::reset();
$page        = Renderer::form( $id );
unset( $_GET['ref'] );
liberonda_forms_ok( false === strpos( $page, 'leak' ), 'the page is the same for every address' );
preg_match( '~<script type="application/json"[^>]*data-lbf-data="[^"]*">(.*?)</script>~s', $page, $found );
$data = json_decode( isset( $found[1] ) ? $found[1] : '{}', true );
$item = array_column( isset( $data['fields'] ) ? $data['fields'] : array(), null, 'key' );
liberonda_forms_eq( 'who', isset( $item['who']['prefill'] ) ? $item['who']['prefill'] : null, 'prefill travels' );
liberonda_forms_eq( 'ref', isset( $item['ref']['prefill'] ) ? $item['ref']['prefill'] : null, 'hidden prefill travels' );
liberonda_forms_ok( ! isset( $item['secret']['prefill'] ) && ! isset( $item['day']['prefill'] ), 'only where set' );
liberonda_forms_eq( 'Too long "<b>', $data['texts']['fields']['who']['maxlength'] ?? null, 'own text on the page' );
liberonda_forms_eq( 'Not a day', $data['texts']['fields']['day']['invalid'] ?? null, 'own text of a date that is none' );
liberonda_forms_ok( ! empty( $data['texts']['ui']['left'] ) && ! empty( $data['texts']['ui']['over'] ), 'words of the counter' );
liberonda_forms_eq( 'popup', $item['day']['calendar'] ?? null, 'a new date has a calendar' );
liberonda_forms_ok( wp_script_is( 'liberonda_forms_prefill' ) && wp_script_is( 'liberonda_forms_counter' ), 'scripts asked for' );
$doc = Forms::published( $id );
$key = 'field.who.error.maxlength';
$doc['translations']['it_IT'][ $key ] = 'Troppo lungo';
liberonda_forms_eq( 'Troppo lungo', Schema::localize( Schema::sanitize( $doc ), 'it_IT' )['fields'][0]['errors']['maxlength'], 'error text is translated' );
Forms::delete( $id );

wp_dequeue_script( 'liberonda_forms_prefill' );
wp_dequeue_script( 'liberonda_forms_counter' );
Liberonda\Forms\Assets::need( array( liberonda_forms_one( 'text' ) ) );
liberonda_forms_ok( ! wp_script_is( 'liberonda_forms_prefill' ) && ! wp_script_is( 'liberonda_forms_counter' ), 'nothing for forms that do not ask' );

liberonda_forms_done();
