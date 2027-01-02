<?php
/**
 * Field types: reading, checking, writing and HTML.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Fields;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Fields\Number;

// A notice or warning is a failure too.
set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
	static function ( $level, $message, $file, $line ) {
		if ( false !== strpos( $file, '/liberonda-forms/' ) ) {
			liberonda_forms_ok( false, "PHP: $message in $file:$line" );
		}
		return false;
	}
);

/** A field as the schema stores it. */
function liberonda_forms_field( $type, array $extra = array() ) {
	$doc = Schema::sanitize( array( 'fields' => array( $extra + array( 'type' => $type, 'key' => 'a', 'label' => 'A' ) ) ) );
	return $doc['fields'][0];
}

/** Context of control(). */
function liberonda_forms_ctx( array $extra = array() ) {
	return $extra + array(
		'name'     => 'liberonda_forms[a]',
		'id'       => 'lbf-1-a',
		'form'     => 'lbf-1',
		'lang'     => 'en_US',
		'required' => false,
	);
}

/** Error codes for a posted value. */
function liberonda_forms_codes( array $field, $raw, array $ctx = array() ) {
	$type = Fields::get( $field['type'] );
	$ctx += array(
		'lang'     => 'en_US',
		'required' => false,
		'options'  => null,
		'values'   => array(),
		'confirm'  => null,
	);
	return array_keys( $type->validate( $type->parse( $raw, $field ), $field, $ctx ) );
}

/** Parsed value. */
function liberonda_forms_parse( array $field, $raw ) {
	return Fields::get( $field['type'] )->parse( $raw, $field );
}

$types   = array( 'textarea', 'richtext', 'name', 'email', 'phone', 'url', 'username', 'password', 'mask', 'number', 'currency', 'select', 'multiselect', 'radio', 'checkboxes', 'yesno', 'date', 'time', 'daterange', 'address', 'country', 'state', 'postcode', 'section', 'page', 'html', 'hidden', 'privacy', 'terms' );
$shapes  = array(
	'default'  => array(),
	'choices'  => array( 'options' => array( array( 'value' => 'a', 'label' => 'Alpha' ), array( 'value' => 'b', 'label' => 'Beta' ) ) ),
);
$attack  = '"><img src=x onerror=alert(1)>\'<script>alert(2)</script></textarea>';
$parts   = array( 'value', 'confirm', 'other', 'country', 'number', 'first', 'last', 'from', 'to', 'line1', 'city', 'state', 'postcode' );
$hostile = array(
	'null'    => null,
	'array'   => array( array( 'x' ) ),
	'nested'  => array_fill_keys( $parts, array( 'x' => array( 'y' ) ) ),
	'huge'    => str_repeat( 'a', 300000 ),
	'html'    => $attack,
	'parted'  => array_fill_keys( $parts, $attack ),
	'nul'     => "a\0b",
	'utf8'    => "\xff\xfe abc \xc3",
	'number'  => 12,
);

foreach ( $types as $name ) {
	$type = Fields::get( $name );
	liberonda_forms_ok( null !== $type, "$name is registered" );
	if ( ! $type ) {
		continue;
	}
	liberonda_forms_ok( '' !== $type->name() && in_array( $type->group(), array( 'text', 'number', 'choice', 'date', 'place', 'consent', 'structure', 'data' ), true ), "$name name and group" );
	$field = liberonda_forms_field( $name, $shapes['choices'] + array( 'errors' => array( 'required' => 'Mine' ) ) );
	liberonda_forms_eq( $field, liberonda_forms_field( $name, $field ), "$name settings stay the same when saved twice" );

	// Required and empty.
	if ( $type->is_input() ) {
		$empty = $type->parse( null, $field );
		liberonda_forms_ok( $type->is_empty( $empty ), "$name nothing is empty" );
		liberonda_forms_eq( array(), $type->validate( $empty, $field, array( 'lang' => 'en_US', 'required' => false ) ), "$name empty and optional" );
		$errors = $type->validate( $empty, $field, array( 'lang' => 'en_US', 'required' => true ) );
		liberonda_forms_ok( (bool) $errors && in_array( 'Mine', $errors, true ) || ( 'address' === $name && $errors ), "$name empty and required" );
	} else {
		liberonda_forms_eq( array(), $type->validate( '', $field, array( 'required' => true ) ), "$name is never required" );
	}

	foreach ( $hostile as $label => $raw ) {
		$value = $type->parse( $raw, $field );
		$flat  = wp_json_encode( $value );
		liberonda_forms_ok( false !== $flat && strlen( $flat ) < 700000, "$name/$label parse gives clean text" );
		liberonda_forms_ok( false === strpos( (string) $flat, '\u0000' ) || 'password' === $name, "$name/$label no null bytes" );
		$errors = $type->validate( $value, $field, array( 'lang' => 'en_US', 'required' => true, 'values' => array() ) );
		liberonda_forms_ok( is_array( $errors ), "$name/$label validate" );
		liberonda_forms_ok( is_string( $type->format( $value, $field, 'en_US' ) ), "$name/$label format" );
		foreach ( array( $value, $raw ) as $shown ) {
			$html = $type->control( $field, $shown, liberonda_forms_ctx() );
			liberonda_forms_ok( false === strpos( $html, '<img' ) && false === strpos( $html, '<script' ) && 1 >= substr_count( $html, '</textarea' ), "$name/$label control is escaped" );
		}
	}

	$bad  = array(
		'label'       => $attack,
		'placeholder' => $attack,
		'content'     => $attack,
		'options'     => array( array( 'value' => $attack, 'label' => $attack ) ),
	) + $field;
	$html = $type->control( $bad, null, liberonda_forms_ctx() );
	liberonda_forms_ok( false === strpos( $html, '<img src=x onerror' ) || in_array( $name, array( 'html', 'section' ), true ), "$name owner texts are escaped" );
	liberonda_forms_ok( false === strpos( $html, '<script' ), "$name no script from the document" );

	if ( $type->is_input() ) {
		$html = $type->control( $field, null, liberonda_forms_ctx( array( 'invalid' => true, 'invalid_parts' => array_keys( $type->parts() ), 'describedby' => 'lbf-1-a-error', 'required' => true ) ) );
		preg_match_all( '/<(input|select|textarea)\b[^>]*>/', $html, $controls );
		liberonda_forms_ok( (bool) $controls[0], "$name has a control" );
		foreach ( $controls[0] as $control ) {
			liberonda_forms_ok( false !== strpos( $control, ' form="lbf-1"' ) && false !== strpos( $control, ' name="liberonda_forms[a]' ), "$name form and name: $control" );
		}
	}
}

// Text area and formatted text.
$field = liberonda_forms_field( 'textarea', array( 'maxlength' => 5 ) );
liberonda_forms_eq( "a\nb", liberonda_forms_parse( $field, "a\r\nb" ), 'line breaks stay' );
liberonda_forms_eq( array( 'maxlength' ), liberonda_forms_codes( $field, 'abcdef' ), 'too long' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, 'ééééé' ), 'characters, not bytes' );
$field = liberonda_forms_field( 'richtext' );
liberonda_forms_eq( '<strong>a</strong> b', liberonda_forms_parse( $field, '<strong onclick="x()">a</strong><script>bad()</script> <div>b</div>' ), 'short list of tags' );
liberonda_forms_ok( false === strpos( liberonda_forms_parse( $field, '<a href="javascript:alert(1)">x</a>' ), 'javascript:' ), 'javascript protocol removed' );
liberonda_forms_eq( "- one\n- two", Fields::get( 'richtext' )->format( '<ul><li>one</li><li>two</li></ul>', $field, 'en_US' ), 'list as text' );

// Name.
$field = liberonda_forms_field( 'name' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, array( 'first' => 'Ada' ), array( 'required' => true ) ), 'first name alone' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, array( 'last' => 'Sukarno' ), array( 'required' => true ) ), 'last name alone' );
liberonda_forms_eq( array( 'first:required' ), liberonda_forms_codes( $field, array(), array( 'required' => true ) ), 'no name at all: the first is asked for' );
liberonda_forms_ok( false === strpos( Fields::get( 'name' )->control( $field, null, liberonda_forms_ctx( array( 'required' => true ) ) ), ' required' ), 'browser does not ask for both' );
$both = liberonda_forms_field( 'name', array( 'name_required' => 'both' ) );
liberonda_forms_eq( array( 'last:required' ), liberonda_forms_codes( $both, array( 'first' => 'Ada' ), array( 'required' => true ) ), 'owner asks both' );
liberonda_forms_ok( false !== strpos( Fields::get( 'name' )->control( $both, null, liberonda_forms_ctx( array( 'required' => true ) ) ), ' required' ), 'browser asks both' );
liberonda_forms_eq( 'Ada Lovelace', Fields::get( 'name' )->format( liberonda_forms_parse( $field, array( 'first' => ' Ada ', 'last' => 'Lovelace' ) ), $field, 'en_US' ), 'full name' );
liberonda_forms_ok( false === strpos( Fields::get( 'name' )->control( $field, null, liberonda_forms_ctx() ), '[middle]' ), 'no middle name unless asked' );

// E-mail.
$field = liberonda_forms_field( 'email' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, ' a.b+c@example.co.uk ' ), 'good address' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, 'a@b' ), 'bad address' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, "a@example.com\nBcc: x@example.com" ), 'no header injection' );
$field = liberonda_forms_field( 'email', array( 'confirm' => true ) );
liberonda_forms_eq( array( 'confirm' ), liberonda_forms_codes( $field, 'a@example.com', array( 'confirm' => 'b@example.com' ) ), 'not the same' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, 'a@example.com', array( 'confirm' => 'A@example.com' ) ), 'same, other case' );
$html = Fields::get( 'email' )->control( $field, 'a@example.com', liberonda_forms_ctx() );
liberonda_forms_ok( false !== strpos( $html, 'name="liberonda_forms[a][value]"' ) && false !== strpos( $html, 'name="liberonda_forms[a][confirm]"' ), 'two names' );
liberonda_forms_eq( 'a@example.com', liberonda_forms_parse( $field, array( 'value' => 'a@example.com' ) ), 'reads [value]' );

// Telephone.
$field = liberonda_forms_field( 'phone', array( 'country' => 'IT' ) );
liberonda_forms_eq( '+393331234567', liberonda_forms_parse( $field, '333 1234567' ), 'default country' );
liberonda_forms_eq( '+33612345678', liberonda_forms_parse( $field, array( 'country' => 'FR', 'number' => '06 12 34 56 78' ) ), 'chosen country' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, '+44 20 7946 0958' ), 'whole number' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, '12' ), 'too short' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, 'no number' ), 'words' );
$field = liberonda_forms_field( 'phone', array( 'countries' => array( 'IT', 'SM', 'xx' ) ) );
liberonda_forms_eq( array( 'IT', 'SM' ), $field['countries'], 'unknown countries dropped' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, '+33612345678' ), 'not an allowed country' );
$html = Fields::get( 'phone' )->control( $field, '+378 66661212', liberonda_forms_ctx() );
liberonda_forms_ok( false !== strpos( $html, 'data-code="378"' ) && false === strpos( $html, 'value="FR"' ), 'allowed only' );
$one = Fields::get( 'phone' )->control( liberonda_forms_field( 'phone', array( 'countries' => array( 'IT' ) ) ), '', liberonda_forms_ctx() );
liberonda_forms_ok( false === strpos( $one, '<select' ), 'one country needs no list' );

// Web address and user name.
$field = liberonda_forms_field( 'url' );
liberonda_forms_eq( 'https://example.com/a?b=1', liberonda_forms_parse( $field, 'example.com/a?b=1' ), 'scheme added' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, 'http://sub.example.co.uk:8080/x' ), 'good url' );
foreach ( array( 'javascript:alert(1)', 'ftp://example.com', 'https://exa mple.com', 'nothing' ) as $bad ) {
	liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, $bad ), "url $bad" );
}
$field = liberonda_forms_field( 'username' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, 'ada.l_1' ), 'good user name' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, 'a<b>' ), 'bad user name' );

// Password.
$field = liberonda_forms_field( 'password' );
liberonda_forms_eq( ' secret 1 ', liberonda_forms_parse( $field, ' secret 1 ' ), 'kept as typed' );
liberonda_forms_eq( array( 'minlength' ), liberonda_forms_codes( $field, 'short' ), 'short password' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, 'long enough' ), 'long enough' );
$field = liberonda_forms_field( 'password', array( 'confirm' => true ) );
liberonda_forms_eq( array( 'confirm' ), liberonda_forms_codes( $field, 'long enough', array( 'confirm' => 'long enougH' ) ), 'exact copy' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, 'long enough', array( 'confirm' => 'long enough' ) ), 'copy' );
liberonda_forms_ok( false === strpos( Fields::get( 'password' )->control( $field, 'long enough', liberonda_forms_ctx() ), 'long enough' ), 'never printed' );
liberonda_forms_ok( false === strpos( Fields::get( 'password' )->format( 'long enough', $field, 'en_US' ), 'long' ), 'never formatted' );

// Mask.
$field = liberonda_forms_field( 'mask', array( 'mask' => 'aa-99.*' ) );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, 'éb-12.z' ), 'fits' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, 'ab-12xz' ), 'literal is literal' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, 'ab-1a.z' ), 'digit wanted' );
liberonda_forms_eq( array(), liberonda_forms_codes( liberonda_forms_field( 'mask', array( 'mask' => '(99)~9' ) ), '(12)~3' ), 'special characters' );
liberonda_forms_eq( array( 'mask' ), Fields::get( 'mask' )->scripts( $field ), 'mask script' );

// Numbers.
$read = array(
	array( 'it_IT', '1.234,56', '1234.56' ),
	array( 'it_IT', '1234,5', '1234.5' ),
	array( 'it_IT', '1.234', '1234' ),
	array( 'it_IT', '1 234,5', '1234.5' ),
	array( 'it_IT', '-0,5', '-0.5' ),
	array( 'it_IT', '1.5', null ),
	array( 'it_IT', '1,234.56', null ),
	array( 'it_IT', '12.34.567', null ),
	array( 'en_US', '1,234.56', '1234.56' ),
	array( 'en_US', '1.5', '1.5' ),
	array( 'en_US', '1,5', null ),
	array( 'en_US', '1.234,56', null ),
	array( 'en_US', '1,23,456', null ),
	array( 'en_IN', '1,23,456', '123456' ),
	array( 'de_CH', "1'234.5", '1234.5' ),
	array( 'fr_FR', "1\xe2\x80\xaf234,5", '1234.5' ),
	array( 'en_US', '1e5', null ),
	array( 'en_US', '007', '7' ),
	array( 'en_US', '-0', '0' ),
);
foreach ( $read as $row ) {
	liberonda_forms_eq( $row[2], Number::read( $row[1], $row[0] ), "{$row[0]} reads {$row[1]}" );
}
$field = liberonda_forms_field( 'number', array( 'min' => '2', 'max' => '1000', 'decimals' => 1 ) ) + array( 'lang' => 'it_IT' );
liberonda_forms_eq( '12.0', liberonda_forms_parse( $field, '12' ), 'decimals filled' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, '999,5' ), 'within' );
liberonda_forms_eq( array( 'min' ), liberonda_forms_codes( $field, '1,9' ), 'below' );
liberonda_forms_eq( array( 'max' ), liberonda_forms_codes( $field, '1.000,1' ), 'above' );
liberonda_forms_eq( array( 'decimals' ), liberonda_forms_codes( $field, '3,25' ), 'too precise' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, '3.5' ), 'ambiguous is an error' );
liberonda_forms_eq( '!3.5', liberonda_forms_parse( $field, '3.5' ), 'unreadable never looks like a number' );
$html = Fields::get( 'number' )->control( $field, '!3.5', liberonda_forms_ctx( array( 'lang' => 'it_IT' ) ) );
liberonda_forms_ok( false !== strpos( $html, 'value="3.5"' ) && false !== strpos( $html, 'type="text"' ), 'shown as typed' );
liberonda_forms_ok( false !== strpos( Fields::get( 'number' )->control( $field, '1234.5', liberonda_forms_ctx( array( 'lang' => 'it_IT' ) ) ), 'value="1234,5"' ), 'comma back in the input' );
liberonda_forms_eq( '1.234,5', Fields::get( 'number' )->format( '1234.5', $field, 'it_IT' ), 'grouped' );
$field = liberonda_forms_field( 'currency' ) + array( 'lang' => 'en_US' );
liberonda_forms_eq( '1234.50', liberonda_forms_parse( $field, '1,234.5' ), 'two decimals' );
liberonda_forms_eq( '1,234.50 EUR', Fields::get( 'currency' )->format( '1234.50', $field, 'en_US' ), 'with currency' );
liberonda_forms_eq( array( 'min' ), liberonda_forms_codes( $field, '-1' ), 'money not below zero' );
liberonda_forms_eq( 'USD', liberonda_forms_field( 'currency', array( 'currency' => 'usd' ) )['currency'], 'currency code' );

// Choices.
foreach ( array( 'select', 'radio' ) as $name ) {
	$field = liberonda_forms_field( $name, $shapes['choices'] );
	liberonda_forms_eq( array(), liberonda_forms_codes( $field, 'a' ), "$name listed" );
	liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, 'z' ), "$name not listed" );
	liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, 'a', array( 'options' => array( 'b' ) ) ), "$name not offered now" );
	liberonda_forms_eq( '', liberonda_forms_parse( $field, array( 'a', 'b' ) ), "$name takes one value" );
	$other = liberonda_forms_field( $name, $shapes['choices'] + array( 'other' => true ) );
	liberonda_forms_eq( 'Gamma', liberonda_forms_parse( $other, array( 'value' => '__other__', 'other' => 'Gamma' ) ), "$name other" );
	liberonda_forms_eq( array(), liberonda_forms_codes( $other, array( 'value' => '__other__', 'other' => 'Gamma' ) ), "$name other accepted" );
	liberonda_forms_eq( 'a', liberonda_forms_parse( $other, array( 'value' => 'a', 'other' => 'left over' ) ), "$name listed wins" );
	liberonda_forms_eq( 'Delta', liberonda_forms_parse( $other, array( 'other' => 'Delta' ) ), "$name text without the tick" );
	liberonda_forms_eq( array( 'other' ), liberonda_forms_codes( $other, array( 'value' => '__other__' ) ), "$name other without text" );
	$html = Fields::get( $name )->control( $other, 'Gamma', liberonda_forms_ctx() );
	liberonda_forms_ok( false !== strpos( $html, 'value="Gamma"' ) && preg_match( '/__other__" (selected|checked)|value="__other__" checked/', $html ), "$name other shown again" );
}
foreach ( array( 'multiselect', 'checkboxes' ) as $name ) {
	$field = liberonda_forms_field( $name, $shapes['choices'] + array( 'min_choices' => 2, 'other' => true ) );
	liberonda_forms_eq( array(), liberonda_forms_codes( $field, array( 'a', 'b' ) ), "$name two" );
	liberonda_forms_eq( array( 'min_choices' ), liberonda_forms_codes( $field, array( 'a' ) ), "$name too few" );
	liberonda_forms_eq( array( 'a', 'Gamma' ), liberonda_forms_parse( $field, array( 'a', '__other__', 'other' => 'Gamma' ) ), "$name other" );
	liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, array( 'x', 'y' ) ), "$name one free text only" );
	liberonda_forms_eq( 'Alpha, Gamma', Fields::get( $name )->format( array( 'a', 'Gamma' ), $field, 'en_US' ), "$name labels" );
	$field = liberonda_forms_field( $name, $shapes['choices'] + array( 'max_choices' => 1 ) );
	liberonda_forms_eq( array( 'max_choices' ), liberonda_forms_codes( $field, array( 'a', 'b' ) ), "$name too many" );
	liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, array( 'z' ) ), "$name not listed" );
	liberonda_forms_ok( false !== strpos( Fields::get( $name )->control( $field, array( 'b' ), liberonda_forms_ctx( array( 'required' => true ) ) ), 'name="liberonda_forms[a][]"' ), "$name list name" );
}
liberonda_forms_ok( false === strpos( Fields::get( 'checkboxes' )->control( liberonda_forms_field( 'checkboxes', $shapes['choices'] ), null, liberonda_forms_ctx( array( 'required' => true ) ) ), ' required' ), 'not every box is required' );
$field = liberonda_forms_field( 'yesno' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, '0', array( 'required' => true ) ), 'no is an answer' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, 'maybe' ), 'only 1 and 0' );
liberonda_forms_eq( 'No', Fields::get( 'yesno' )->format( '0', $field, 'en_US' ), 'no' );

// Dates and times.
$field = liberonda_forms_field( 'date', array( 'min' => 'today', 'max' => '+30 days' ) );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, current_datetime()->modify( '+30 days' )->format( 'Y-m-d' ) ), 'last day' );
liberonda_forms_eq( array( 'max' ), liberonda_forms_codes( $field, current_datetime()->modify( '+31 days' )->format( 'Y-m-d' ) ), 'after' );
liberonda_forms_eq( array( 'min' ), liberonda_forms_codes( $field, current_datetime()->modify( '-1 day' )->format( 'Y-m-d' ) ), 'before' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( liberonda_forms_field( 'date' ), '2027-02-30' ), 'no such day' );
liberonda_forms_eq( array(), liberonda_forms_codes( liberonda_forms_field( 'date' ), '2028-02-29' ), 'leap day' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( liberonda_forms_field( 'date' ), '31/01/2027' ), 'other format' );
liberonda_forms_eq( '', liberonda_forms_field( 'date', array( 'min' => 'next friday' ) )['min'], 'unknown limit dropped' );
liberonda_forms_ok( false === strpos( Fields::get( 'date' )->control( $field, '', liberonda_forms_ctx() ), ' min=' ), 'relative limit left to the server' );
$field = liberonda_forms_field( 'time', array( 'min' => '09:00', 'max' => '18:00', 'step' => 15 ) );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, '9:15' ), 'on the step' );
liberonda_forms_eq( array( 'step' ), liberonda_forms_codes( $field, '09:10' ), 'off the step' );
liberonda_forms_eq( array( 'min' ), liberonda_forms_codes( $field, '08:45' ), 'early' );
liberonda_forms_eq( array( 'max' ), liberonda_forms_codes( $field, '18:15' ), 'late' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, '25:00' ), 'no such time' );
$field = liberonda_forms_field( 'daterange' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, array( 'from' => '2027-01-01', 'to' => '2027-01-01' ) ), 'one day' );
liberonda_forms_eq( array( 'to:order' ), liberonda_forms_codes( $field, array( 'from' => '2027-01-02', 'to' => '2027-01-01' ) ), 'backwards' );
liberonda_forms_eq( array( 'to:required' ), liberonda_forms_codes( $field, array( 'from' => '2027-01-02' ) ), 'half a range' );

// Places.
$field = liberonda_forms_field( 'address' );
$it    = array( 'country' => 'it', 'line1' => 'Via Roma 1', 'city' => 'Milano', 'state' => 'milano', 'postcode' => '20121' );
$value = liberonda_forms_parse( $field, $it );
liberonda_forms_eq( 'IT', $value['country'], 'country code' );
liberonda_forms_eq( 'MI', $value['state'], 'state code' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, $it ), 'Italian address' );
liberonda_forms_eq( array( 'postcode:invalid' ), liberonda_forms_codes( $field, array( 'postcode' => '1' ) + $it ), 'bad postcode' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, array( 'state' => 'New Province' ) + $it ), 'unlisted province accepted' );
$us = array( 'country' => 'US', 'line1' => '1 Main St', 'city' => 'Albany', 'state' => 'Narnia', 'postcode' => '12207' );
liberonda_forms_eq( array( 'state:invalid' ), liberonda_forms_codes( $field, $us ), 'unknown state in a stable list' );
liberonda_forms_eq( array( 'line1:required', 'city:required' ), liberonda_forms_codes( $field, array( 'country' => 'DE', 'postcode' => '10115' ) ), 'German required parts' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, array( 'country' => 'SG', 'line1' => '1 Raffles Place', 'postcode' => '048616' ) ), 'no city in Singapore' );
liberonda_forms_eq( array( 'country:required' ), liberonda_forms_codes( $field, array( 'line1' => 'x' ) ), 'country needed' );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, array( 'country' => 'IT' ) ), 'only the country is nothing' );
liberonda_forms_eq( "Via Roma 1\n20121 Milano Milano\nItaly", Fields::get( 'address' )->format( $value, $field, 'en_US' ), 'as text' );
$neutral = Fields::get( 'address' )->control( $field, null, liberonda_forms_ctx() );
foreach ( array( 'country', 'line1', 'line2', 'city', 'state', 'postcode' ) as $part ) {
	liberonda_forms_ok( false !== strpos( $neutral, 'name="liberonda_forms[a][' . $part . ']"' ) && false !== strpos( $neutral, 'id="lbf-1-a-' . $part . '"' ), "neutral $part" );
}
$fixed = liberonda_forms_field( 'address', array( 'country_mode' => 'fixed', 'country' => 'US', 'ask_line2' => 'off' ) );
$html  = Fields::get( 'address' )->control( $fixed, null, liberonda_forms_ctx() );
liberonda_forms_ok( false !== strpos( $html, 'ZIP code' ) && false !== strpos( $html, '<option value="CA">California' ) && false === strpos( $html, '[line2]' ), 'fixed country' );
liberonda_forms_eq( 'US', liberonda_forms_parse( $fixed, array( 'country' => 'IT' ) )['country'], 'fixed country wins' );
liberonda_forms_eq( array(), Fields::get( 'address' )->scripts( $fixed ), 'no script for a fixed country' );
$only = liberonda_forms_field( 'address', array( 'countries' => array( 'IT', 'SM' ) ) );
liberonda_forms_eq( array( 'country:invalid' ), liberonda_forms_codes( $only, array( 'country' => 'FR', 'line1' => 'x' ) ), 'country not allowed' );
$from = liberonda_forms_field( 'address', array( 'country_mode' => 'field', 'country_field' => 'where' ) );
liberonda_forms_eq( array( 'country:invalid' ), liberonda_forms_codes( $from, $it, array( 'values' => array( 'where' => 'FR' ) ) ), 'differs from the other field' );
liberonda_forms_eq( array(), liberonda_forms_codes( $from, $it, array( 'values' => array( 'where' => 'IT' ) ) ), 'same as the other field' );

$field = liberonda_forms_field( 'country', array( 'countries' => array( 'IT', 'CH' ) ) );
liberonda_forms_eq( array(), liberonda_forms_codes( $field, 'CH' ), 'allowed country' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, 'DE' ), 'other country' );
liberonda_forms_eq( 'Switzerland', Fields::get( 'country' )->format( 'CH', $field, 'en_US' ), 'country name' );
$field = liberonda_forms_field( 'state', array( 'country' => 'US' ) );
liberonda_forms_eq( 'NY', liberonda_forms_parse( $field, 'new york' ), 'state code from name' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, 'Narnia' ), 'unknown state' );
liberonda_forms_ok( false !== strpos( Fields::get( 'state' )->control( $field, 'NY', liberonda_forms_ctx() ), '<option value="NY" selected>' ), 'state list' );
$from = liberonda_forms_field( 'state', array( 'country_field' => 'where' ) );
liberonda_forms_eq( array(), liberonda_forms_codes( $from, 'Milano', array( 'values' => array( 'where' => array( 'country' => 'IT' ) ) ) ), 'country of an address' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $from, 'Narnia', array( 'values' => array( 'where' => 'US' ) ) ), 'checked there' );
liberonda_forms_eq( array(), liberonda_forms_codes( $from, 'Anywhere' ), 'no country, free text' );
$field = liberonda_forms_field( 'postcode', array( 'country' => 'CA' ) );
liberonda_forms_eq( 'K1A 0B1', liberonda_forms_parse( $field, 'k1a0b1' ), 'postcode written properly' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, '12345' ), 'wrong country' );
$from = liberonda_forms_field( 'postcode', array( 'country_field' => 'where' ) );
liberonda_forms_eq( array(), liberonda_forms_codes( $from, '20121', array( 'values' => array( 'where' => 'IT' ) ) ), 'rule of the other field' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $from, '!!', array() ), 'loose rule' );

// Structure, hidden, consents.
$field = liberonda_forms_field( 'html', array( 'content' => '<p onclick="x()">Hi<script>x</script></p>' ) );
liberonda_forms_ok( false === strpos( $field['content'], 'onclick' ) && false === strpos( $field['content'], '<script' ), 'html cleaned when saved' );
liberonda_forms_ok( false !== strpos( Fields::get( 'section' )->control( liberonda_forms_field( 'section', array( 'content' => 'About you' ) ), null, liberonda_forms_ctx() ), '<p>About you</p>' ), 'section text' );
$field = liberonda_forms_field( 'hidden', array( 'source' => 'param', 'param' => 'ref', 'default' => 'none' ) );
liberonda_forms_eq( 'ref', $field['prefill'], 'the script reads the parameter' );
$_GET['ref'] = 'mail';
liberonda_forms_ok( false !== strpos( Fields::get( 'hidden' )->control( $field, 'none', liberonda_forms_ctx() ), 'value="none"' ), 'PHP does not read the address' );
unset( $_GET['ref'] );
liberonda_forms_ok( false !== strpos( Fields::get( 'hidden' )->control( $field, '<b>mail</b>', liberonda_forms_ctx() ), 'value="&lt;b&gt;mail&lt;/b&gt;"' ), 'sent value, escaped' );
liberonda_forms_eq( 'a<b 50%20 %ab', liberonda_forms_parse( $field, 'a<b 50%20 %ab' ), 'hidden keeps what was sent' );
liberonda_forms_eq( 500, strlen( liberonda_forms_parse( $field, str_repeat( 'a', 900 ) ) ), 'hidden is limited' );
foreach ( array( 'privacy', 'terms' ) as $name ) {
	$field = liberonda_forms_field( $name, array( 'label' => 'I accept [the rules](https://example.com/r) & <b>all</b>' ) );
	liberonda_forms_eq( true, $field['required'], "$name required by default" );
	liberonda_forms_eq( false, liberonda_forms_field( $name, array( 'required' => false ) )['required'], "$name can be optional" );
	liberonda_forms_eq( '0', liberonda_forms_parse( $field, null ), "$name not ticked" );
	liberonda_forms_eq( '1', liberonda_forms_parse( $field, '1' ), "$name ticked" );
	$html = Fields::get( $name )->control( $field, '1', liberonda_forms_ctx() );
	liberonda_forms_ok( false !== strpos( $html, '<a href="https://example.com/r"' ) && false === strpos( $html, '<b>' ) && false !== strpos( $html, ' checked' ), "$name label with link" );
}
$field = liberonda_forms_field( 'privacy', array( 'label' => '[policy](privacy)', 'privacy_url' => 'https://example.com/p' ) );
liberonda_forms_ok( false !== strpos( Fields::get( 'privacy' )->control( $field, '0', liberonda_forms_ctx() ), 'href="https://example.com/p"' ), 'privacy address' );
$field = liberonda_forms_field( 'privacy', array( 'label' => '[x](javascript:alert(1))' ) );
liberonda_forms_ok( false === strpos( Fields::get( 'privacy' )->control( $field, '0', liberonda_forms_ctx() ), 'href' ), 'no script link' );

// C1: more than one thousands separator.
$many = array(
	array( 'it_IT', '1.234.567', '1234567' ),
	array( 'it_IT', '12.345.678,9', '12345678.9' ),
	array( 'en_US', '1,234,567', '1234567' ),
	array( 'fr_FR', "1\xc2\xa0234\xc2\xa0567", '1234567' ),
	array( 'fr_FR', "1\xe2\x80\xaf234\xe2\x80\xaf567,5", '1234567.5' ),
	array( 'de_CH', "1'234'567", '1234567' ),
	array( 'de_CH', "1’234’567.5", '1234567.5' ),
	array( 'en_IN', '12,34,567', '1234567' ),
	array( 'hi_IN', '1,23,45,678', '12345678' ),
	array( 'it_IT', '1.234 567', null ),
	// I2: digits of other scripts.
	array( 'ar', "\xd9\xa1\xd9\xa2\xd9\xac\xd9\xa3\xd9\xa4\xd9\xa5\xd9\xab\xd9\xa6", '12345.6' ),
	array( 'fa_IR', '۱۲۳', '123' ),
	array( 'hi_IN', '१२३', '123' ),
	array( 'ja', '１２３．５', '123.5' ),
	array( 'it_IT', '１２,５', '12.5' ),
);
foreach ( $many as $row ) {
	liberonda_forms_eq( $row[2], Number::read( $row[1], $row[0] ), "{$row[0]} reads {$row[1]}" );
}
liberonda_forms_eq( '1234.50', liberonda_forms_parse( liberonda_forms_field( 'currency' ) + array( 'lang' => 'it_IT' ), '١٢٣٤,٥' ), 'currency in Arabic digits' );
liberonda_forms_eq( '+393331234567', liberonda_forms_parse( liberonda_forms_field( 'phone', array( 'country' => 'IT' ) ), '۳۳۳ ۱۲۳ ۴۵۶۷' ), 'phone in Persian digits' );
liberonda_forms_eq( 'K1A 0B1', liberonda_forms_parse( liberonda_forms_field( 'postcode', array( 'country' => 'CA' ) ), 'K１A ０B１' ), 'postcode in full width digits' );
liberonda_forms_eq( '20121', liberonda_forms_parse( liberonda_forms_field( 'postcode' ), '२०१२१' ), 'postcode without country' );
liberonda_forms_eq( 'ab-12', liberonda_forms_parse( liberonda_forms_field( 'mask', array( 'mask' => 'aa-99' ) ), 'ab-१२' ), 'mask digits' );
liberonda_forms_eq( '2027-01-31', liberonda_forms_parse( liberonda_forms_field( 'date' ), '٢٠٢٧-٠١-٣١' ), 'date digits' );
liberonda_forms_eq( '14:30', liberonda_forms_parse( liberonda_forms_field( 'time' ), '１４:３０' ), 'time digits' );
liberonda_forms_eq( array( 'from' => '2027-01-31', 'to' => '' ), liberonda_forms_parse( liberonda_forms_field( 'daterange' ), array( 'from' => '۲۰۲۷-۰۱-۳۱' ) ), 'range digits' );
liberonda_forms_eq( '١', liberonda_forms_parse( liberonda_forms_field( 'textarea' ), '١' ), 'plain text is not touched' );

// The message for a number written the other way says how to write it.
$field = liberonda_forms_field( 'number', array( 'decimals' => 1 ) ) + array( 'lang' => 'it_IT' );
$found = Fields::get( 'number' )->validate( liberonda_forms_parse( $field, '1.5' ), $field, array( 'lang' => 'it_IT' ) );
liberonda_forms_ok( isset( $found['invalid'] ) && false !== strpos( $found['invalid'], '1,5' ), 'shows 1,5' );

// I3: extensions are not silently dropped.
$field = liberonda_forms_field( 'phone', array( 'country' => 'IT' ) );
foreach ( array( '06 1234 5678 ext 4', '06 1234 5678 int. 4', '+39 06 1234 5678 x4', '0612345678 ext.12' ) as $typed ) {
	liberonda_forms_eq( array( 'extension' ), liberonda_forms_codes( $field, $typed ), "extension $typed" );
}

// Hidden, richtext, user name, e-mail.
$field = liberonda_forms_field( 'richtext' );
liberonda_forms_eq( 'a<b', Fields::get( 'richtext' )->format( liberonda_forms_parse( $field, 'a<b' ), $field, 'en_US' ), 'less than stays' );
liberonda_forms_eq( 'if a<b and c', Fields::get( 'richtext' )->format( liberonda_forms_parse( $field, 'if a<b and c' ), $field, 'en_US' ), 'less than in a sentence' );
liberonda_forms_eq( '<em>x</em> y', liberonda_forms_parse( $field, '<em>x</em> <div>y</div>' ), 'tags still cleaned' );
liberonda_forms_eq( 'ab c', liberonda_forms_parse( liberonda_forms_field( 'textarea' ), "ab\xff c" ), 'a bad byte costs only itself' );
$field = liberonda_forms_field( 'username' );
foreach ( array( 'José', 'Мария', '田中太郎', 'अनिल' ) as $good ) {
	liberonda_forms_eq( array(), liberonda_forms_codes( $field, $good ), "user name $good" );
}
if ( function_exists( 'idn_to_ascii' ) ) {
	liberonda_forms_eq( array(), liberonda_forms_codes( liberonda_forms_field( 'email' ), 'info@bücher.example' ), 'international domain' );
}
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( liberonda_forms_field( 'email' ), 'info@bü cher.example' ), 'space in domain' );

// With the country in another field, state and postcode are written like the others.
$doc = Schema::sanitize(
	array(
		'fields' => array(
			array( 'type' => 'country', 'key' => 'where' ),
			array( 'type' => 'state', 'key' => 'st', 'country_field' => 'where' ),
			array( 'type' => 'postcode', 'key' => 'zip', 'country_field' => 'where' ),
		),
	)
);
$id = liberonda_forms_make( $doc, true );
\Liberonda\Forms\Countries::init();
$record = apply_filters(
	'liberonda_forms_entry_data',
	array(
		'form_id' => $id,
		'data'    => array(
			'where' => 'CA',
			'st'    => 'ontario',
			'zip'   => 'k1a0b1',
		),
	)
);
liberonda_forms_eq( array( 'where' => 'CA', 'st' => 'ON', 'zip' => 'K1A 0B1' ), $record['data'], 'normalised before saving' );

// A state missing from an open list never blocks the form, with or without the script.
foreach ( array(
	liberonda_forms_field( 'state', array( 'country' => 'IT', 'required' => true ) ),
	liberonda_forms_field( 'address', array( 'country_mode' => 'fixed', 'country' => 'IT' ) ),
) as $field ) {
	$is    = $field['type'];
	$type  = Fields::get( $is );
	$html  = $type->control( $field, null, liberonda_forms_ctx( array( 'required' => true ) ) );
	liberonda_forms_ok( false !== strpos( $html, '<option value="__type__">Not in the list</option>' ), "$is offers it in the HTML" );
	$raw   = 'state' === $is ? '__type__' : array( 'line1' => 'Via Roma 1', 'city' => 'Roma', 'state' => '__type__', 'postcode' => '00144' );
	$value = liberonda_forms_parse( $field, $raw );
	liberonda_forms_eq( 'Not in the list', 'state' === $is ? $value : $value['state'], "$is stores it as text" );
	liberonda_forms_eq( array(), liberonda_forms_codes( $field, $raw, array( 'required' => true ) ), "$is accepts it" );
	$again = $type->control( $field, $value, liberonda_forms_ctx() );
	liberonda_forms_eq( 1, substr_count( $again, '>Not in the list</option>' ), "$is shows it once" );
	liberonda_forms_ok( false !== strpos( $again, 'value="__type__" selected' ), "$is keeps it chosen" );
}
$field = liberonda_forms_field( 'state', array( 'country' => 'US' ) );
liberonda_forms_ok( false === strpos( Fields::get( 'state' )->control( $field, null, liberonda_forms_ctx() ), '__type__' ), 'not offered where the list is stable' );
liberonda_forms_eq( array( 'invalid' ), liberonda_forms_codes( $field, '__type__' ), 'nor accepted there' );


/* N1: a setting that cannot be read is kept, reported and ignored. */
$problems = static function ( array $field ) {
	$out = array();
	foreach ( Liberonda\Forms\Form_Check::issues( Schema::sanitize( array( 'fields' => array( $field ) ) ) ) as $issue ) {
		if ( 'bad_number' === $issue['code'] ) {
			liberonda_forms_eq( array( 'error', 'a' ), array( $issue['level'], $issue['field'] ), 'bad_number is an error of the field' );
			$out[] = $issue['setting'];
		}
	}
	return $out;
};
foreach ( array( '1.000', '1,000', '2.000,5', '1 000', 'ten' ) as $typed ) {
	$raw    = array( 'type' => 'number', 'key' => 'a', 'label' => 'A', 'min' => $typed, 'max' => $typed, 'default' => $typed );
	$stored = liberonda_forms_field( 'number', array( 'min' => $typed, 'max' => $typed ) );
	liberonda_forms_eq( array( $typed, $typed ), array( $stored['min'], $stored['max'] ), "$typed kept as written" );
	liberonda_forms_eq( array( 'min', 'max', 'default' ), $problems( $raw ), "$typed reported" );
	liberonda_forms_eq( array(), liberonda_forms_codes( $stored, '5000' ), "$typed is no limit" );
	liberonda_forms_eq( array(), liberonda_forms_codes( $stored, '0' ), "$typed is no limit from below" );
}
foreach ( array( '1000', '-3', '2000.5', '0', '', 1000, 2000.5 ) as $typed ) {
	liberonda_forms_eq( array(), $problems( array( 'type' => 'number', 'key' => 'a', 'label' => 'A', 'max' => $typed, 'default' => $typed ) ), 'plain form accepted: ' . $typed );
}
liberonda_forms_eq( array(), $problems( array( 'type' => 'number', 'key' => 'a', 'label' => 'A', 'decimals' => 3, 'min' => '0.125' ) ), 'three decimals where the field has them' );
liberonda_forms_eq( array( 'min' ), $problems( array( 'type' => 'number', 'key' => 'a', 'label' => 'A', 'decimals' => 3, 'min' => '1.000' ) ), 'still thousands' );
liberonda_forms_eq( array(), $problems( array( 'type' => 'number', 'key' => 'a', 'label' => 'A', 'default' => '{user_id}' ) ), 'placeholders are not numbers' );
liberonda_forms_eq( array( 'max' ), $problems( array( 'type' => 'currency', 'key' => 'a', 'label' => 'A', 'max' => '1,000' ) ), 'money' );
$stored = liberonda_forms_field( 'number', array( 'decimals' => '2,0' ) );
liberonda_forms_eq( '2,0', $stored['decimals'], 'decimals kept' );
liberonda_forms_eq( '5', liberonda_forms_parse( $stored, '5' ), 'unreadable decimals mean the default' );
liberonda_forms_eq( array( 'decimals' ), liberonda_forms_codes( $stored, '5.5' ), 'whole numbers then' );
$html = Fields::get( 'number' )->control( liberonda_forms_field( 'number', array( 'default' => '1.000' ) ), '1.000', liberonda_forms_ctx() );
liberonda_forms_ok( false === strpos( $html, '1.000' ), 'an unreadable default is not shown' );

foreach ( array(
	'textarea'    => array( 'rows', 'minlength', 'maxlength' ),
	'password'    => array( 'minlength' ),
	'multiselect' => array( 'min_choices', 'max_choices' ),
	'checkboxes'  => array( 'min_choices', 'max_choices' ),
	'time'        => array( 'step' ),
) as $name => $keys ) {
	foreach ( array( '1.000', '1,5', '2.5', '-1' ) as $typed ) {
		$raw = array_fill_keys( $keys, $typed ) + array( 'type' => $name, 'key' => 'a', 'label' => 'A', 'options' => array( array( 'value' => 'x', 'label' => 'X' ) ) );
		liberonda_forms_eq( $keys, $problems( $raw ), "$name $typed reported" );
		$stored = liberonda_forms_field( $name, array_fill_keys( $keys, $typed ) );
		foreach ( $keys as $key ) {
			liberonda_forms_eq( $typed, $stored[ $key ], "$name $key kept" );
		}
	}
	liberonda_forms_eq( array(), $problems( array_fill_keys( $keys, '7' ) + array( 'type' => $name, 'key' => 'a', 'label' => 'A' ) ), "$name plain" );
}
liberonda_forms_eq( array(), liberonda_forms_codes( liberonda_forms_field( 'textarea', array( 'minlength' => '1.000', 'maxlength' => '1,000' ) ), 'ab' ), 'unreadable lengths are no limit' );
liberonda_forms_eq( array(), liberonda_forms_codes( liberonda_forms_field( 'password', array( 'minlength' => '1,000' ) ), 'abcdefgh', array( 'confirm' => 'abcdefgh' ) ), 'password keeps its default' );
liberonda_forms_eq( array( 'minlength' ), liberonda_forms_codes( liberonda_forms_field( 'password', array( 'minlength' => '1,000' ) ), 'abc' ), 'password default applies' );
$html = Fields::get( 'textarea' )->control( liberonda_forms_field( 'textarea', array( 'rows' => '1.000', 'maxlength' => '1.000' ) ), '', liberonda_forms_ctx() );
liberonda_forms_ok( false !== strpos( $html, 'rows="5"' ) && false !== strpos( $html, 'maxlength="10000"' ), 'textarea ignores them' );
liberonda_forms_eq( array(), liberonda_forms_codes( liberonda_forms_field( 'time', array( 'step' => '1,5' ) ), '10:07' ), 'no step' );

/* N1: text lengths follow the same rule. */
foreach ( array( '1.000', '1,000', '2.5', '-1' ) as $typed ) {
	$lengths = array( 'minlength' => $typed, 'maxlength' => $typed );
	$stored  = liberonda_forms_field( 'text', $lengths );
	liberonda_forms_eq( array( $typed, $typed ), array( $stored['minlength'], $stored['maxlength'] ), "text $typed kept" );
	liberonda_forms_eq( array( 'minlength', 'maxlength' ), $problems( $lengths + array( 'type' => 'text', 'key' => 'a', 'label' => 'A' ) ), "text $typed reported" );
	liberonda_forms_eq( array(), liberonda_forms_codes( $stored, 'ab' ), "text $typed is no limit" );
	liberonda_forms_ok( false === strpos( Fields::get( 'text' )->control( $stored, '', liberonda_forms_ctx() ), 'length=' ), "text $typed not in HTML" );
}
liberonda_forms_eq( array( 'maxlength' ), liberonda_forms_codes( liberonda_forms_field( 'text', array( 'maxlength' => '3' ) ), 'abcd' ), 'readable text limit' );
liberonda_forms_eq( 0, liberonda_forms_field( 'text', array( 'maxlength' => '' ) )['maxlength'], 'empty text limit is none' );

/* Third review: the code typed twice must not be stored. */
foreach ( array(
	array( 'IT', '39 06 1234567', '+39061234567' ),
	array( 'IT', '39 333 1234567', '+393331234567' ),
	array( 'IT', '391 1234567', '+393911234567' ),
	array( 'IT', '392 123 4567', '+393921234567' ),
	array( 'IT', '393 1234567', '+393931234567' ),
	array( 'IT', '39 3931234567', '+393931234567' ),
	array( 'DE', '49 30 123456', '+4930123456' ),
	array( 'DE', '49 030 123456', '+4930123456' ),
	array( 'DE', '49 171 1234567', '+491711234567' ),
	array( 'GB', '44 7700 900123', '+447700900123' ),
	array( 'FR', '33 1 23 45 67 89', '+33123456789' ),
	array( 'FR', '338 12 34 56', '+33338123456' ),
	array( 'ES', '34 612 345 678', '+34612345678' ),
	array( 'NL', '31 6 12345678', '+31612345678' ),
	array( 'NL', '313 123456', '+31313123456' ),
	array( 'BE', '32 2 123 45 67', '+3221234567' ),
	array( 'CH', '41 79 123 45 67', '+41791234567' ),
	array( 'CH', '41 123 45 67', '+41411234567' ),
	array( 'AT', '43 1 2345678', '+4312345678' ),
	array( 'SE', '46 70 123 45 67', '+46701234567' ),
	array( 'NO', '47 47123456', '+4747123456' ),
	array( 'NO', '47 12 34 56', '+4747123456' ),
	array( 'DK', '45 20 12 34 56', '+4520123456' ),
	array( 'PL', '48 512 345 678', '+48512345678' ),
	array( 'PL', '48 123 45 67', '+48481234567' ),
	array( 'IN', '91 98765 43210', '+919876543210' ),
	array( 'IN', '91234 56789', '+919123456789' ),
	array( 'BR', '55 99999 9999', '+5555999999999' ),
	array( 'BR', '55 11 91234 5678', '+5511912345678' ),
	array( 'MX', '52 55 1234 5678', '+525512345678' ),
	array( 'JP', '81 3 1234 5678', '+81312345678' ),
	array( 'SG', '65 9123 4567', '+6591234567' ),
	array( 'HU', '36 1 234 5678', '+3612345678' ),
	array( 'ZA', '27 123 4567', '+27271234567' ),
) as $case ) {
	liberonda_forms_eq( $case[2], Fields\Phone::e164( $case[1], $case[0] ), 'own code: ' . $case[0] . ' ' . $case[1] );
}
// Neither reading is clearly a number of the country: ask, never guess.
foreach ( array( array( 'DE', '49 4941 123456' ), array( 'DE', '4941 123456' ), array( 'DE', '49 7031 12345' ), array( 'SE', '46 123456' ) ) as $case ) {
	liberonda_forms_eq( $case[1], Fields\Phone::e164( $case[1], $case[0] ), 'doubtful ' . $case[1] );
}
$found = Fields::get( 'phone' )->validate( '49 7031 12345', liberonda_forms_field( 'phone', array( 'country' => 'DE' ) ), array( 'lang' => 'en_US' ) );
liberonda_forms_ok( isset( $found['invalid'] ) && false !== strpos( $found['invalid'], '+49' ), 'asks about the code' );

/* Full-width letters in a domain. */
if ( class_exists( 'Normalizer' ) ) {
	liberonda_forms_eq( 'a@xn--mller-kva.de', Liberonda\Forms\Email_Address::stored( 'a@ＭÜＬＬＥＲ.de' ), 'full-width letters' );
	liberonda_forms_eq( 'a@muller.de', Liberonda\Forms\Email_Address::stored( 'a@ｍｕｌｌｅｒ.de' ), 'full-width ASCII' );
}
liberonda_forms_ok( Liberonda\Forms\Email_Address::compatibility( 'a@ＭÜＬＬＥＲ.de' ), 'seen' );
liberonda_forms_ok( ! Liberonda\Forms\Email_Address::compatibility( 'a@müller。de' ), 'ordinary letters and dots' );

/* N4: the country's own code typed without the plus. */
foreach ( array(
	array( 'IT', '39 333 1234567', '+393331234567' ),
	array( 'IT', '393 1234567', '+393931234567' ),
	array( 'IT', '39 06 6982', '+39066982' ),
	array( 'GB', '44 20 7946 0018', '+442079460018' ),
	array( 'RU', '7 912 345-67-89', '+79123456789' ),
	array( 'FR', '33 6 12 34 56 78', '+33612345678' ),
	array( 'US', '1 201 555 0123', '+12015550123' ),
	array( 'US', '011 39 06 1234 5678', '+390612345678' ),
	array( 'IT', '011 1234567', '+390111234567' ),
	array( 'GB', '0113 496 0000', '+441134960000' ),
	array( 'GB', '011 39 06 1234 5678', '011 39 06 1234 5678' ),
	array( 'GB', '44 12', '44 12' ),
	array( 'FR', '12345678901234', '12345678901234' ),
) as $case ) {
	liberonda_forms_eq( $case[2], Fields\Phone::e164( $case[1], $case[0] ), $case[0] . ' ' . $case[1] );
}
$found = Fields::get( 'phone' )->validate( '011 39 06 1234 5678', liberonda_forms_field( 'phone', array( 'country' => 'GB' ) ), array( 'lang' => 'en_US' ) );
liberonda_forms_ok( isset( $found['invalid'] ) && false !== strpos( $found['invalid'], '011' ), '011 is explained' );

/* N5: one stored and one readable form of an address, without intl. */
foreach ( array(
	array( 'Mario@Città.example', 'Mario@xn--citt-3na.example' ),
	array( 'a@bücher.de', 'a@xn--bcher-kva.de' ),
	array( 'a@MÜNCHEN.de', 'a@xn--mnchen-3ya.de' ),
	array( 'a@пример。рф', 'a@xn--e1afmkfd.xn--p1ai' ),
	array( 'a@例え.jp', 'a@xn--r8jz45g.jp' ),
	array( 'a@Example.com', 'a@Example.com' ),
	array( ' a@xn--bcher-kva.de ', 'a@xn--bcher-kva.de' ),
	array( 'no address', 'no address' ),
) as $case ) {
	liberonda_forms_eq( $case[1], Liberonda\Forms\Email_Address::stored( $case[0] ), 'stored ' . $case[0] );
}
liberonda_forms_eq( 'a@bücher.de', Liberonda\Forms\Email_Address::readable( 'a@xn--bcher-kva.de' ), 'readable' );
liberonda_forms_eq( 'a@例え.jp', Liberonda\Forms\Email_Address::readable( 'a@XN--R8JZ45G.jp' ), 'readable Japanese' );
liberonda_forms_eq( 'a@xn--zz.de', Liberonda\Forms\Email_Address::readable( 'a@xn--zz.de' ), 'a broken label stays' );
liberonda_forms_eq( 'a@xn--99999999999.de', Liberonda\Forms\Email_Address::readable( 'a@xn--99999999999.de' ), 'no overflow' );
foreach ( array( 'bücher', 'münchen', 'пример', '例え', 'ελληνικά', 'ไทย', 'ab-çd-ef', '💡x' ) as $label ) {
	$stored = Liberonda\Forms\Email_Address::stored( "a@$label.com" );
	liberonda_forms_eq( $stored, Liberonda\Forms\Email_Address::stored( Liberonda\Forms\Email_Address::readable( $stored ) ), "round trip $label" );
	if ( function_exists( 'idn_to_ascii' ) && '💡x' !== $label ) {
		liberonda_forms_eq( 'a@' . idn_to_ascii( "$label.com", IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 ), $stored, "same as intl: $label" );
	}
}
liberonda_forms_eq( 'a@bücher.de', Fields::get( 'email' )->format( 'a@xn--bcher-kva.de', liberonda_forms_field( 'email' ), 'en_US' ), 'people read it' );

restore_error_handler();
liberonda_forms_done();
