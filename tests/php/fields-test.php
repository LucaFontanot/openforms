<?php
/**
 * Field types: reading, checking, writing and HTML.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';

use OpenForms\Fields;
use OpenForms\Schema;
use OpenForms\Fields\Number;

// A notice or warning is a failure too.
set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
	static function ( $level, $message, $file, $line ) {
		if ( false !== strpos( $file, '/openforms/' ) ) {
			opf_ok( false, "PHP: $message in $file:$line" );
		}
		return false;
	}
);

/** A field as the schema stores it. */
function opf_field( $type, array $extra = array() ) {
	$doc = Schema::sanitize( array( 'fields' => array( $extra + array( 'type' => $type, 'key' => 'a', 'label' => 'A' ) ) ) );
	return $doc['fields'][0];
}

/** Context of control(). */
function opf_ctx( array $extra = array() ) {
	return $extra + array(
		'name'     => 'opf[a]',
		'id'       => 'opf-1-a',
		'form'     => 'opf-1',
		'lang'     => 'en_US',
		'required' => false,
	);
}

/** Error codes for a posted value. */
function opf_codes( array $field, $raw, array $ctx = array() ) {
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
function opf_parse( array $field, $raw ) {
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
	opf_ok( null !== $type, "$name is registered" );
	if ( ! $type ) {
		continue;
	}
	opf_ok( '' !== $type->name() && in_array( $type->group(), array( 'text', 'number', 'choice', 'date', 'place', 'consent', 'structure', 'data' ), true ), "$name name and group" );
	$field = opf_field( $name, $shapes['choices'] + array( 'errors' => array( 'required' => 'Mine' ) ) );
	opf_eq( $field, opf_field( $name, $field ), "$name settings stay the same when saved twice" );

	// Required and empty.
	if ( $type->is_input() ) {
		$empty = $type->parse( null, $field );
		opf_ok( $type->is_empty( $empty ), "$name nothing is empty" );
		opf_eq( array(), $type->validate( $empty, $field, array( 'lang' => 'en_US', 'required' => false ) ), "$name empty and optional" );
		$errors = $type->validate( $empty, $field, array( 'lang' => 'en_US', 'required' => true ) );
		opf_ok( (bool) $errors && in_array( 'Mine', $errors, true ) || ( 'address' === $name && $errors ), "$name empty and required" );
	} else {
		opf_eq( array(), $type->validate( '', $field, array( 'required' => true ) ), "$name is never required" );
	}

	foreach ( $hostile as $label => $raw ) {
		$value = $type->parse( $raw, $field );
		$flat  = wp_json_encode( $value );
		opf_ok( false !== $flat && strlen( $flat ) < 700000, "$name/$label parse gives clean text" );
		opf_ok( false === strpos( (string) $flat, '\u0000' ) || 'password' === $name, "$name/$label no null bytes" );
		$errors = $type->validate( $value, $field, array( 'lang' => 'en_US', 'required' => true, 'values' => array() ) );
		opf_ok( is_array( $errors ), "$name/$label validate" );
		opf_ok( is_string( $type->format( $value, $field, 'en_US' ) ), "$name/$label format" );
		foreach ( array( $value, $raw ) as $shown ) {
			$html = $type->control( $field, $shown, opf_ctx() );
			opf_ok( false === strpos( $html, '<img' ) && false === strpos( $html, '<script' ) && 1 >= substr_count( $html, '</textarea' ), "$name/$label control is escaped" );
		}
	}

	$bad  = array(
		'label'       => $attack,
		'placeholder' => $attack,
		'content'     => $attack,
		'options'     => array( array( 'value' => $attack, 'label' => $attack ) ),
	) + $field;
	$html = $type->control( $bad, null, opf_ctx() );
	opf_ok( false === strpos( $html, '<img src=x onerror' ) || in_array( $name, array( 'html', 'section' ), true ), "$name owner texts are escaped" );
	opf_ok( false === strpos( $html, '<script' ), "$name no script from the document" );

	if ( $type->is_input() ) {
		$html = $type->control( $field, null, opf_ctx( array( 'invalid' => true, 'invalid_parts' => array_keys( $type->parts() ), 'describedby' => 'opf-1-a-error', 'required' => true ) ) );
		preg_match_all( '/<(input|select|textarea)\b[^>]*>/', $html, $controls );
		opf_ok( (bool) $controls[0], "$name has a control" );
		foreach ( $controls[0] as $control ) {
			opf_ok( false !== strpos( $control, ' form="opf-1"' ) && false !== strpos( $control, ' name="opf[a]' ), "$name form and name: $control" );
		}
	}
}

// Text area and formatted text.
$field = opf_field( 'textarea', array( 'maxlength' => 5 ) );
opf_eq( "a\nb", opf_parse( $field, "a\r\nb" ), 'line breaks stay' );
opf_eq( array( 'maxlength' ), opf_codes( $field, 'abcdef' ), 'too long' );
opf_eq( array(), opf_codes( $field, 'ééééé' ), 'characters, not bytes' );
$field = opf_field( 'richtext' );
opf_eq( '<strong>a</strong> b', opf_parse( $field, '<strong onclick="x()">a</strong><script>bad()</script> <div>b</div>' ), 'short list of tags' );
opf_ok( false === strpos( opf_parse( $field, '<a href="javascript:alert(1)">x</a>' ), 'javascript:' ), 'javascript protocol removed' );
opf_eq( "- one\n- two", Fields::get( 'richtext' )->format( '<ul><li>one</li><li>two</li></ul>', $field, 'en_US' ), 'list as text' );

// Name.
$field = opf_field( 'name' );
opf_eq( array(), opf_codes( $field, array( 'first' => 'Ada' ), array( 'required' => true ) ), 'first name alone' );
opf_eq( array(), opf_codes( $field, array( 'last' => 'Sukarno' ), array( 'required' => true ) ), 'last name alone' );
opf_eq( array( 'first:required' ), opf_codes( $field, array(), array( 'required' => true ) ), 'no name at all: the first is asked for' );
opf_ok( false === strpos( Fields::get( 'name' )->control( $field, null, opf_ctx( array( 'required' => true ) ) ), ' required' ), 'browser does not ask for both' );
$both = opf_field( 'name', array( 'require_both' => true ) );
opf_eq( array( 'last:required' ), opf_codes( $both, array( 'first' => 'Ada' ), array( 'required' => true ) ), 'owner asks both' );
opf_ok( false !== strpos( Fields::get( 'name' )->control( $both, null, opf_ctx( array( 'required' => true ) ) ), ' required' ), 'browser asks both' );
opf_eq( 'Ada Lovelace', Fields::get( 'name' )->format( opf_parse( $field, array( 'first' => ' Ada ', 'last' => 'Lovelace' ) ), $field, 'en_US' ), 'full name' );
opf_ok( false === strpos( Fields::get( 'name' )->control( $field, null, opf_ctx() ), '[middle]' ), 'no middle name unless asked' );

// E-mail.
$field = opf_field( 'email' );
opf_eq( array(), opf_codes( $field, ' a.b+c@example.co.uk ' ), 'good address' );
opf_eq( array( 'invalid' ), opf_codes( $field, 'a@b' ), 'bad address' );
opf_eq( array( 'invalid' ), opf_codes( $field, "a@example.com\nBcc: x@example.com" ), 'no header injection' );
$field = opf_field( 'email', array( 'confirm' => true ) );
opf_eq( array( 'confirm' ), opf_codes( $field, 'a@example.com', array( 'confirm' => 'b@example.com' ) ), 'not the same' );
opf_eq( array(), opf_codes( $field, 'a@example.com', array( 'confirm' => 'A@example.com' ) ), 'same, other case' );
$html = Fields::get( 'email' )->control( $field, 'a@example.com', opf_ctx() );
opf_ok( false !== strpos( $html, 'name="opf[a][value]"' ) && false !== strpos( $html, 'name="opf[a][confirm]"' ), 'two names' );
opf_eq( 'a@example.com', opf_parse( $field, array( 'value' => 'a@example.com' ) ), 'reads [value]' );

// Telephone.
$field = opf_field( 'phone', array( 'country' => 'IT' ) );
opf_eq( '+393331234567', opf_parse( $field, '333 1234567' ), 'default country' );
opf_eq( '+33612345678', opf_parse( $field, array( 'country' => 'FR', 'number' => '06 12 34 56 78' ) ), 'chosen country' );
opf_eq( array(), opf_codes( $field, '+44 20 7946 0958' ), 'whole number' );
opf_eq( array( 'invalid' ), opf_codes( $field, '12' ), 'too short' );
opf_eq( array( 'invalid' ), opf_codes( $field, 'no number' ), 'words' );
$field = opf_field( 'phone', array( 'countries' => array( 'IT', 'SM', 'xx' ) ) );
opf_eq( array( 'IT', 'SM' ), $field['countries'], 'unknown countries dropped' );
opf_eq( array( 'invalid' ), opf_codes( $field, '+33612345678' ), 'not an allowed country' );
$html = Fields::get( 'phone' )->control( $field, '+378 66661212', opf_ctx() );
opf_ok( false !== strpos( $html, 'data-code="378"' ) && false === strpos( $html, 'value="FR"' ), 'allowed only' );
$one = Fields::get( 'phone' )->control( opf_field( 'phone', array( 'countries' => array( 'IT' ) ) ), '', opf_ctx() );
opf_ok( false === strpos( $one, '<select' ), 'one country needs no list' );

// Web address and user name.
$field = opf_field( 'url' );
opf_eq( 'https://example.com/a?b=1', opf_parse( $field, 'example.com/a?b=1' ), 'scheme added' );
opf_eq( array(), opf_codes( $field, 'http://sub.example.co.uk:8080/x' ), 'good url' );
foreach ( array( 'javascript:alert(1)', 'ftp://example.com', 'https://exa mple.com', 'nothing' ) as $bad ) {
	opf_eq( array( 'invalid' ), opf_codes( $field, $bad ), "url $bad" );
}
$field = opf_field( 'username' );
opf_eq( array(), opf_codes( $field, 'ada.l_1' ), 'good user name' );
opf_eq( array( 'invalid' ), opf_codes( $field, 'a<b>' ), 'bad user name' );

// Password.
$field = opf_field( 'password' );
opf_eq( ' secret 1 ', opf_parse( $field, ' secret 1 ' ), 'kept as typed' );
opf_eq( array( 'minlength' ), opf_codes( $field, 'short' ), 'short password' );
opf_eq( array(), opf_codes( $field, 'long enough' ), 'long enough' );
$field = opf_field( 'password', array( 'confirm' => true ) );
opf_eq( array( 'confirm' ), opf_codes( $field, 'long enough', array( 'confirm' => 'long enougH' ) ), 'exact copy' );
opf_eq( array(), opf_codes( $field, 'long enough', array( 'confirm' => 'long enough' ) ), 'copy' );
opf_ok( false === strpos( Fields::get( 'password' )->control( $field, 'long enough', opf_ctx() ), 'long enough' ), 'never printed' );
opf_ok( false === strpos( Fields::get( 'password' )->format( 'long enough', $field, 'en_US' ), 'long' ), 'never formatted' );

// Mask.
$field = opf_field( 'mask', array( 'mask' => 'aa-99.*' ) );
opf_eq( array(), opf_codes( $field, 'éb-12.z' ), 'fits' );
opf_eq( array( 'invalid' ), opf_codes( $field, 'ab-12xz' ), 'literal is literal' );
opf_eq( array( 'invalid' ), opf_codes( $field, 'ab-1a.z' ), 'digit wanted' );
opf_eq( array(), opf_codes( opf_field( 'mask', array( 'mask' => '(99)~9' ) ), '(12)~3' ), 'special characters' );
opf_eq( array( 'mask' ), Fields::get( 'mask' )->scripts( $field ), 'mask script' );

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
	opf_eq( $row[2], Number::read( $row[1], $row[0] ), "{$row[0]} reads {$row[1]}" );
}
$field = opf_field( 'number', array( 'min' => '2', 'max' => '1000', 'decimals' => 1 ) ) + array( 'lang' => 'it_IT' );
opf_eq( '12.0', opf_parse( $field, '12' ), 'decimals filled' );
opf_eq( array(), opf_codes( $field, '999,5' ), 'within' );
opf_eq( array( 'min' ), opf_codes( $field, '1,9' ), 'below' );
opf_eq( array( 'max' ), opf_codes( $field, '1.000,1' ), 'above' );
opf_eq( array( 'decimals' ), opf_codes( $field, '3,25' ), 'too precise' );
opf_eq( array( 'invalid' ), opf_codes( $field, '3.5' ), 'ambiguous is an error' );
opf_eq( '!3.5', opf_parse( $field, '3.5' ), 'unreadable never looks like a number' );
$html = Fields::get( 'number' )->control( $field, '!3.5', opf_ctx( array( 'lang' => 'it_IT' ) ) );
opf_ok( false !== strpos( $html, 'value="3.5"' ) && false !== strpos( $html, 'type="text"' ), 'shown as typed' );
opf_ok( false !== strpos( Fields::get( 'number' )->control( $field, '1234.5', opf_ctx( array( 'lang' => 'it_IT' ) ) ), 'value="1234,5"' ), 'comma back in the input' );
opf_eq( '1.234,5', Fields::get( 'number' )->format( '1234.5', $field, 'it_IT' ), 'grouped' );
$field = opf_field( 'currency' ) + array( 'lang' => 'en_US' );
opf_eq( '1234.50', opf_parse( $field, '1,234.5' ), 'two decimals' );
opf_eq( '1,234.50 EUR', Fields::get( 'currency' )->format( '1234.50', $field, 'en_US' ), 'with currency' );
opf_eq( array( 'min' ), opf_codes( $field, '-1' ), 'money not below zero' );
opf_eq( 'USD', opf_field( 'currency', array( 'currency' => 'usd' ) )['currency'], 'currency code' );

// Choices.
foreach ( array( 'select', 'radio' ) as $name ) {
	$field = opf_field( $name, $shapes['choices'] );
	opf_eq( array(), opf_codes( $field, 'a' ), "$name listed" );
	opf_eq( array( 'invalid' ), opf_codes( $field, 'z' ), "$name not listed" );
	opf_eq( array( 'invalid' ), opf_codes( $field, 'a', array( 'options' => array( 'b' ) ) ), "$name not offered now" );
	opf_eq( '', opf_parse( $field, array( 'a', 'b' ) ), "$name takes one value" );
	$other = opf_field( $name, $shapes['choices'] + array( 'other' => true ) );
	opf_eq( 'Gamma', opf_parse( $other, array( 'value' => '__other__', 'other' => 'Gamma' ) ), "$name other" );
	opf_eq( array(), opf_codes( $other, array( 'value' => '__other__', 'other' => 'Gamma' ) ), "$name other accepted" );
	opf_eq( 'a', opf_parse( $other, array( 'value' => 'a', 'other' => 'left over' ) ), "$name listed wins" );
	opf_eq( 'Delta', opf_parse( $other, array( 'other' => 'Delta' ) ), "$name text without the tick" );
	opf_eq( array( 'other' ), opf_codes( $other, array( 'value' => '__other__' ) ), "$name other without text" );
	$html = Fields::get( $name )->control( $other, 'Gamma', opf_ctx() );
	opf_ok( false !== strpos( $html, 'value="Gamma"' ) && preg_match( '/__other__" (selected|checked)|value="__other__" checked/', $html ), "$name other shown again" );
}
foreach ( array( 'multiselect', 'checkboxes' ) as $name ) {
	$field = opf_field( $name, $shapes['choices'] + array( 'min_choices' => 2, 'other' => true ) );
	opf_eq( array(), opf_codes( $field, array( 'a', 'b' ) ), "$name two" );
	opf_eq( array( 'min_choices' ), opf_codes( $field, array( 'a' ) ), "$name too few" );
	opf_eq( array( 'a', 'Gamma' ), opf_parse( $field, array( 'a', '__other__', 'other' => 'Gamma' ) ), "$name other" );
	opf_eq( array( 'invalid' ), opf_codes( $field, array( 'x', 'y' ) ), "$name one free text only" );
	opf_eq( 'Alpha, Gamma', Fields::get( $name )->format( array( 'a', 'Gamma' ), $field, 'en_US' ), "$name labels" );
	$field = opf_field( $name, $shapes['choices'] + array( 'max_choices' => 1 ) );
	opf_eq( array( 'max_choices' ), opf_codes( $field, array( 'a', 'b' ) ), "$name too many" );
	opf_eq( array( 'invalid' ), opf_codes( $field, array( 'z' ) ), "$name not listed" );
	opf_ok( false !== strpos( Fields::get( $name )->control( $field, array( 'b' ), opf_ctx( array( 'required' => true ) ) ), 'name="opf[a][]"' ), "$name list name" );
}
opf_ok( false === strpos( Fields::get( 'checkboxes' )->control( opf_field( 'checkboxes', $shapes['choices'] ), null, opf_ctx( array( 'required' => true ) ) ), ' required' ), 'not every box is required' );
$field = opf_field( 'yesno' );
opf_eq( array(), opf_codes( $field, '0', array( 'required' => true ) ), 'no is an answer' );
opf_eq( array( 'invalid' ), opf_codes( $field, 'maybe' ), 'only 1 and 0' );
opf_eq( 'No', Fields::get( 'yesno' )->format( '0', $field, 'en_US' ), 'no' );

// Dates and times.
$field = opf_field( 'date', array( 'min' => 'today', 'max' => '+30 days' ) );
opf_eq( array(), opf_codes( $field, current_datetime()->modify( '+30 days' )->format( 'Y-m-d' ) ), 'last day' );
opf_eq( array( 'max' ), opf_codes( $field, current_datetime()->modify( '+31 days' )->format( 'Y-m-d' ) ), 'after' );
opf_eq( array( 'min' ), opf_codes( $field, current_datetime()->modify( '-1 day' )->format( 'Y-m-d' ) ), 'before' );
opf_eq( array( 'invalid' ), opf_codes( opf_field( 'date' ), '2027-02-30' ), 'no such day' );
opf_eq( array(), opf_codes( opf_field( 'date' ), '2028-02-29' ), 'leap day' );
opf_eq( array( 'invalid' ), opf_codes( opf_field( 'date' ), '31/01/2027' ), 'other format' );
opf_eq( '', opf_field( 'date', array( 'min' => 'next friday' ) )['min'], 'unknown limit dropped' );
opf_ok( false === strpos( Fields::get( 'date' )->control( $field, '', opf_ctx() ), ' min=' ), 'relative limit left to the server' );
$field = opf_field( 'time', array( 'min' => '09:00', 'max' => '18:00', 'step' => 15 ) );
opf_eq( array(), opf_codes( $field, '9:15' ), 'on the step' );
opf_eq( array( 'step' ), opf_codes( $field, '09:10' ), 'off the step' );
opf_eq( array( 'min' ), opf_codes( $field, '08:45' ), 'early' );
opf_eq( array( 'max' ), opf_codes( $field, '18:15' ), 'late' );
opf_eq( array( 'invalid' ), opf_codes( $field, '25:00' ), 'no such time' );
$field = opf_field( 'daterange' );
opf_eq( array(), opf_codes( $field, array( 'from' => '2027-01-01', 'to' => '2027-01-01' ) ), 'one day' );
opf_eq( array( 'to:order' ), opf_codes( $field, array( 'from' => '2027-01-02', 'to' => '2027-01-01' ) ), 'backwards' );
opf_eq( array( 'to:required' ), opf_codes( $field, array( 'from' => '2027-01-02' ) ), 'half a range' );

// Places.
$field = opf_field( 'address' );
$it    = array( 'country' => 'it', 'line1' => 'Via Roma 1', 'city' => 'Milano', 'state' => 'milano', 'postcode' => '20121' );
$value = opf_parse( $field, $it );
opf_eq( 'IT', $value['country'], 'country code' );
opf_eq( 'MI', $value['state'], 'state code' );
opf_eq( array(), opf_codes( $field, $it ), 'Italian address' );
opf_eq( array( 'postcode:invalid' ), opf_codes( $field, array( 'postcode' => '1' ) + $it ), 'bad postcode' );
opf_eq( array(), opf_codes( $field, array( 'state' => 'New Province' ) + $it ), 'unlisted province accepted' );
$us = array( 'country' => 'US', 'line1' => '1 Main St', 'city' => 'Albany', 'state' => 'Narnia', 'postcode' => '12207' );
opf_eq( array( 'state:invalid' ), opf_codes( $field, $us ), 'unknown state in a stable list' );
opf_eq( array( 'line1:required', 'city:required' ), opf_codes( $field, array( 'country' => 'DE', 'postcode' => '10115' ) ), 'German required parts' );
opf_eq( array(), opf_codes( $field, array( 'country' => 'SG', 'line1' => '1 Raffles Place', 'postcode' => '048616' ) ), 'no city in Singapore' );
opf_eq( array( 'country:required' ), opf_codes( $field, array( 'line1' => 'x' ) ), 'country needed' );
opf_eq( array(), opf_codes( $field, array( 'country' => 'IT' ) ), 'only the country is nothing' );
opf_eq( "Via Roma 1\n20121 Milano Milano\nItaly", Fields::get( 'address' )->format( $value, $field, 'en_US' ), 'as text' );
$neutral = Fields::get( 'address' )->control( $field, null, opf_ctx() );
foreach ( array( 'country', 'line1', 'line2', 'city', 'state', 'postcode' ) as $part ) {
	opf_ok( false !== strpos( $neutral, 'name="opf[a][' . $part . ']"' ) && false !== strpos( $neutral, 'id="opf-1-a-' . $part . '"' ), "neutral $part" );
}
$fixed = opf_field( 'address', array( 'country_mode' => 'fixed', 'country' => 'US', 'show_line2' => false ) );
$html  = Fields::get( 'address' )->control( $fixed, null, opf_ctx() );
opf_ok( false !== strpos( $html, 'ZIP code' ) && false !== strpos( $html, '<option value="CA">California' ) && false === strpos( $html, '[line2]' ), 'fixed country' );
opf_eq( 'US', opf_parse( $fixed, array( 'country' => 'IT' ) )['country'], 'fixed country wins' );
opf_eq( array(), Fields::get( 'address' )->scripts( $fixed ), 'no script for a fixed country' );
$only = opf_field( 'address', array( 'countries' => array( 'IT', 'SM' ) ) );
opf_eq( array( 'country:invalid' ), opf_codes( $only, array( 'country' => 'FR', 'line1' => 'x' ) ), 'country not allowed' );
$from = opf_field( 'address', array( 'country_mode' => 'field', 'country_field' => 'where' ) );
opf_eq( array( 'country:invalid' ), opf_codes( $from, $it, array( 'values' => array( 'where' => 'FR' ) ) ), 'differs from the other field' );
opf_eq( array(), opf_codes( $from, $it, array( 'values' => array( 'where' => 'IT' ) ) ), 'same as the other field' );

$field = opf_field( 'country', array( 'countries' => array( 'IT', 'CH' ) ) );
opf_eq( array(), opf_codes( $field, 'CH' ), 'allowed country' );
opf_eq( array( 'invalid' ), opf_codes( $field, 'DE' ), 'other country' );
opf_eq( 'Switzerland', Fields::get( 'country' )->format( 'CH', $field, 'en_US' ), 'country name' );
$field = opf_field( 'state', array( 'country' => 'US' ) );
opf_eq( 'NY', opf_parse( $field, 'new york' ), 'state code from name' );
opf_eq( array( 'invalid' ), opf_codes( $field, 'Narnia' ), 'unknown state' );
opf_ok( false !== strpos( Fields::get( 'state' )->control( $field, 'NY', opf_ctx() ), '<option value="NY" selected>' ), 'state list' );
$from = opf_field( 'state', array( 'country_field' => 'where' ) );
opf_eq( array(), opf_codes( $from, 'Milano', array( 'values' => array( 'where' => array( 'country' => 'IT' ) ) ) ), 'country of an address' );
opf_eq( array( 'invalid' ), opf_codes( $from, 'Narnia', array( 'values' => array( 'where' => 'US' ) ) ), 'checked there' );
opf_eq( array(), opf_codes( $from, 'Anywhere' ), 'no country, free text' );
$field = opf_field( 'postcode', array( 'country' => 'CA' ) );
opf_eq( 'K1A 0B1', opf_parse( $field, 'k1a0b1' ), 'postcode written properly' );
opf_eq( array( 'invalid' ), opf_codes( $field, '12345' ), 'wrong country' );
$from = opf_field( 'postcode', array( 'country_field' => 'where' ) );
opf_eq( array(), opf_codes( $from, '20121', array( 'values' => array( 'where' => 'IT' ) ) ), 'rule of the other field' );
opf_eq( array( 'invalid' ), opf_codes( $from, '!!', array() ), 'loose rule' );

// Structure, hidden, consents.
$field = opf_field( 'html', array( 'content' => '<p onclick="x()">Hi<script>x</script></p>' ) );
opf_ok( false === strpos( $field['content'], 'onclick' ) && false === strpos( $field['content'], '<script' ), 'html cleaned when saved' );
opf_ok( false !== strpos( Fields::get( 'section' )->control( opf_field( 'section', array( 'content' => 'About you' ) ), null, opf_ctx() ), '<p>About you</p>' ), 'section text' );
$field = opf_field( 'hidden', array( 'source' => 'param', 'param' => 'ref', 'default' => 'none' ) );
opf_eq( 'ref', $field['prefill'], 'the script reads the parameter' );
$_GET['ref'] = 'mail';
opf_ok( false !== strpos( Fields::get( 'hidden' )->control( $field, 'none', opf_ctx() ), 'value="none"' ), 'PHP does not read the address' );
unset( $_GET['ref'] );
opf_ok( false !== strpos( Fields::get( 'hidden' )->control( $field, '<b>mail</b>', opf_ctx() ), 'value="&lt;b&gt;mail&lt;/b&gt;"' ), 'sent value, escaped' );
opf_eq( 'a<b 50%20 %ab', opf_parse( $field, 'a<b 50%20 %ab' ), 'hidden keeps what was sent' );
opf_eq( 500, strlen( opf_parse( $field, str_repeat( 'a', 900 ) ) ), 'hidden is limited' );
foreach ( array( 'privacy', 'terms' ) as $name ) {
	$field = opf_field( $name, array( 'label' => 'I accept [the rules](https://example.com/r) & <b>all</b>' ) );
	opf_eq( true, $field['required'], "$name required by default" );
	opf_eq( false, opf_field( $name, array( 'required' => false ) )['required'], "$name can be optional" );
	opf_eq( '0', opf_parse( $field, null ), "$name not ticked" );
	opf_eq( '1', opf_parse( $field, '1' ), "$name ticked" );
	$html = Fields::get( $name )->control( $field, '1', opf_ctx() );
	opf_ok( false !== strpos( $html, '<a href="https://example.com/r"' ) && false === strpos( $html, '<b>' ) && false !== strpos( $html, ' checked' ), "$name label with link" );
}
$field = opf_field( 'privacy', array( 'label' => '[policy](privacy)', 'privacy_url' => 'https://example.com/p' ) );
opf_ok( false !== strpos( Fields::get( 'privacy' )->control( $field, '0', opf_ctx() ), 'href="https://example.com/p"' ), 'privacy address' );
$field = opf_field( 'privacy', array( 'label' => '[x](javascript:alert(1))' ) );
opf_ok( false === strpos( Fields::get( 'privacy' )->control( $field, '0', opf_ctx() ), 'href' ), 'no script link' );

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
	opf_eq( $row[2], Number::read( $row[1], $row[0] ), "{$row[0]} reads {$row[1]}" );
}
opf_eq( '1234.50', opf_parse( opf_field( 'currency' ) + array( 'lang' => 'it_IT' ), '١٢٣٤,٥' ), 'currency in Arabic digits' );
opf_eq( '+393331234567', opf_parse( opf_field( 'phone', array( 'country' => 'IT' ) ), '۳۳۳ ۱۲۳ ۴۵۶۷' ), 'phone in Persian digits' );
opf_eq( 'K1A 0B1', opf_parse( opf_field( 'postcode', array( 'country' => 'CA' ) ), 'K１A ０B１' ), 'postcode in full width digits' );
opf_eq( '20121', opf_parse( opf_field( 'postcode' ), '२०१२१' ), 'postcode without country' );
opf_eq( 'ab-12', opf_parse( opf_field( 'mask', array( 'mask' => 'aa-99' ) ), 'ab-१२' ), 'mask digits' );
opf_eq( '2027-01-31', opf_parse( opf_field( 'date' ), '٢٠٢٧-٠١-٣١' ), 'date digits' );
opf_eq( '14:30', opf_parse( opf_field( 'time' ), '１４:３０' ), 'time digits' );
opf_eq( array( 'from' => '2027-01-31', 'to' => '' ), opf_parse( opf_field( 'daterange' ), array( 'from' => '۲۰۲۷-۰۱-۳۱' ) ), 'range digits' );
opf_eq( '١', opf_parse( opf_field( 'textarea' ), '١' ), 'plain text is not touched' );

// The message for a number written the other way says how to write it.
$field = opf_field( 'number', array( 'decimals' => 1 ) ) + array( 'lang' => 'it_IT' );
$found = Fields::get( 'number' )->validate( opf_parse( $field, '1.5' ), $field, array( 'lang' => 'it_IT' ) );
opf_ok( isset( $found['invalid'] ) && false !== strpos( $found['invalid'], '1,5' ), 'shows 1,5' );

// I3: extensions are not silently dropped.
$field = opf_field( 'phone', array( 'country' => 'IT' ) );
foreach ( array( '06 1234 5678 ext 4', '06 1234 5678 int. 4', '+39 06 1234 5678 x4', '0612345678 ext.12' ) as $typed ) {
	opf_eq( array( 'extension' ), opf_codes( $field, $typed ), "extension $typed" );
}

// Hidden, richtext, user name, e-mail.
$field = opf_field( 'richtext' );
opf_eq( 'a<b', Fields::get( 'richtext' )->format( opf_parse( $field, 'a<b' ), $field, 'en_US' ), 'less than stays' );
opf_eq( 'if a<b and c', Fields::get( 'richtext' )->format( opf_parse( $field, 'if a<b and c' ), $field, 'en_US' ), 'less than in a sentence' );
opf_eq( '<em>x</em> y', opf_parse( $field, '<em>x</em> <div>y</div>' ), 'tags still cleaned' );
opf_eq( 'ab c', opf_parse( opf_field( 'textarea' ), "ab\xff c" ), 'a bad byte costs only itself' );
$field = opf_field( 'username' );
foreach ( array( 'José', 'Мария', '田中太郎', 'अनिल' ) as $good ) {
	opf_eq( array(), opf_codes( $field, $good ), "user name $good" );
}
if ( function_exists( 'idn_to_ascii' ) ) {
	opf_eq( array(), opf_codes( opf_field( 'email' ), 'info@bücher.example' ), 'international domain' );
}
opf_eq( array( 'invalid' ), opf_codes( opf_field( 'email' ), 'info@bü cher.example' ), 'space in domain' );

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
$id = opf_form( $doc, true );
\OpenForms\Countries::init();
$record = apply_filters(
	'openforms_entry_data',
	array(
		'form_id' => $id,
		'data'    => array(
			'where' => 'CA',
			'st'    => 'ontario',
			'zip'   => 'k1a0b1',
		),
	)
);
opf_eq( array( 'where' => 'CA', 'st' => 'ON', 'zip' => 'K1A 0B1' ), $record['data'], 'normalised before saving' );

// A state missing from an open list never blocks the form, with or without the script.
foreach ( array(
	opf_field( 'state', array( 'country' => 'IT', 'required' => true ) ),
	opf_field( 'address', array( 'country_mode' => 'fixed', 'country' => 'IT' ) ),
) as $field ) {
	$is    = $field['type'];
	$type  = Fields::get( $is );
	$html  = $type->control( $field, null, opf_ctx( array( 'required' => true ) ) );
	opf_ok( false !== strpos( $html, '<option value="__type__">Not in the list</option>' ), "$is offers it in the HTML" );
	$raw   = 'state' === $is ? '__type__' : array( 'line1' => 'Via Roma 1', 'city' => 'Roma', 'state' => '__type__', 'postcode' => '00144' );
	$value = opf_parse( $field, $raw );
	opf_eq( 'Not in the list', 'state' === $is ? $value : $value['state'], "$is stores it as text" );
	opf_eq( array(), opf_codes( $field, $raw, array( 'required' => true ) ), "$is accepts it" );
	$again = $type->control( $field, $value, opf_ctx() );
	opf_eq( 1, substr_count( $again, '>Not in the list</option>' ), "$is shows it once" );
	opf_ok( false !== strpos( $again, 'value="__type__" selected' ), "$is keeps it chosen" );
}
$field = opf_field( 'state', array( 'country' => 'US' ) );
opf_ok( false === strpos( Fields::get( 'state' )->control( $field, null, opf_ctx() ), '__type__' ), 'not offered where the list is stable' );
opf_eq( array( 'invalid' ), opf_codes( $field, '__type__' ), 'nor accepted there' );


/* N1: a setting that cannot be read is kept, reported and ignored. */
$problems = static function ( array $field ) {
	$out = array();
	foreach ( OpenForms\Form_Check::issues( Schema::sanitize( array( 'fields' => array( $field ) ) ) ) as $issue ) {
		if ( 'bad_number' === $issue['code'] ) {
			opf_eq( array( 'error', 'a' ), array( $issue['level'], $issue['field'] ), 'bad_number is an error of the field' );
			$out[] = $issue['setting'];
		}
	}
	return $out;
};
foreach ( array( '1.000', '1,000', '2.000,5', '1 000', 'ten' ) as $typed ) {
	$raw    = array( 'type' => 'number', 'key' => 'a', 'label' => 'A', 'min' => $typed, 'max' => $typed, 'default' => $typed );
	$stored = opf_field( 'number', array( 'min' => $typed, 'max' => $typed ) );
	opf_eq( array( $typed, $typed ), array( $stored['min'], $stored['max'] ), "$typed kept as written" );
	opf_eq( array( 'min', 'max', 'default' ), $problems( $raw ), "$typed reported" );
	opf_eq( array(), opf_codes( $stored, '5000' ), "$typed is no limit" );
	opf_eq( array(), opf_codes( $stored, '0' ), "$typed is no limit from below" );
}
foreach ( array( '1000', '-3', '2000.5', '0', '', 1000, 2000.5 ) as $typed ) {
	opf_eq( array(), $problems( array( 'type' => 'number', 'key' => 'a', 'label' => 'A', 'max' => $typed, 'default' => $typed ) ), 'plain form accepted: ' . $typed );
}
opf_eq( array(), $problems( array( 'type' => 'number', 'key' => 'a', 'label' => 'A', 'decimals' => 3, 'min' => '0.125' ) ), 'three decimals where the field has them' );
opf_eq( array( 'min' ), $problems( array( 'type' => 'number', 'key' => 'a', 'label' => 'A', 'decimals' => 3, 'min' => '1.000' ) ), 'still thousands' );
opf_eq( array(), $problems( array( 'type' => 'number', 'key' => 'a', 'label' => 'A', 'default' => '{user_id}' ) ), 'placeholders are not numbers' );
opf_eq( array( 'max' ), $problems( array( 'type' => 'currency', 'key' => 'a', 'label' => 'A', 'max' => '1,000' ) ), 'money' );
$stored = opf_field( 'number', array( 'decimals' => '2,0' ) );
opf_eq( '2,0', $stored['decimals'], 'decimals kept' );
opf_eq( '5', opf_parse( $stored, '5' ), 'unreadable decimals mean the default' );
opf_eq( array( 'decimals' ), opf_codes( $stored, '5.5' ), 'whole numbers then' );
$html = Fields::get( 'number' )->control( opf_field( 'number', array( 'default' => '1.000' ) ), '1.000', opf_ctx() );
opf_ok( false === strpos( $html, '1.000' ), 'an unreadable default is not shown' );

foreach ( array(
	'textarea'    => array( 'rows', 'minlength', 'maxlength' ),
	'password'    => array( 'minlength' ),
	'multiselect' => array( 'min_choices', 'max_choices' ),
	'checkboxes'  => array( 'min_choices', 'max_choices' ),
	'time'        => array( 'step' ),
) as $name => $keys ) {
	foreach ( array( '1.000', '1,5', '2.5', '-1' ) as $typed ) {
		$raw = array_fill_keys( $keys, $typed ) + array( 'type' => $name, 'key' => 'a', 'label' => 'A', 'options' => array( array( 'value' => 'x', 'label' => 'X' ) ) );
		opf_eq( $keys, $problems( $raw ), "$name $typed reported" );
		$stored = opf_field( $name, array_fill_keys( $keys, $typed ) );
		foreach ( $keys as $key ) {
			opf_eq( $typed, $stored[ $key ], "$name $key kept" );
		}
	}
	opf_eq( array(), $problems( array_fill_keys( $keys, '7' ) + array( 'type' => $name, 'key' => 'a', 'label' => 'A' ) ), "$name plain" );
}
opf_eq( array(), opf_codes( opf_field( 'textarea', array( 'minlength' => '1.000', 'maxlength' => '1,000' ) ), 'ab' ), 'unreadable lengths are no limit' );
opf_eq( array(), opf_codes( opf_field( 'password', array( 'minlength' => '1,000' ) ), 'abcdefgh', array( 'confirm' => 'abcdefgh' ) ), 'password keeps its default' );
opf_eq( array( 'minlength' ), opf_codes( opf_field( 'password', array( 'minlength' => '1,000' ) ), 'abc' ), 'password default applies' );
$html = Fields::get( 'textarea' )->control( opf_field( 'textarea', array( 'rows' => '1.000', 'maxlength' => '1.000' ) ), '', opf_ctx() );
opf_ok( false !== strpos( $html, 'rows="5"' ) && false !== strpos( $html, 'maxlength="10000"' ), 'textarea ignores them' );
opf_eq( array(), opf_codes( opf_field( 'time', array( 'step' => '1,5' ) ), '10:07' ), 'no step' );

/* N1: text lengths follow the same rule. */
foreach ( array( '1.000', '1,000', '2.5', '-1' ) as $typed ) {
	$lengths = array( 'minlength' => $typed, 'maxlength' => $typed );
	$stored  = opf_field( 'text', $lengths );
	opf_eq( array( $typed, $typed ), array( $stored['minlength'], $stored['maxlength'] ), "text $typed kept" );
	opf_eq( array( 'minlength', 'maxlength' ), $problems( $lengths + array( 'type' => 'text', 'key' => 'a', 'label' => 'A' ) ), "text $typed reported" );
	opf_eq( array(), opf_codes( $stored, 'ab' ), "text $typed is no limit" );
	opf_ok( false === strpos( Fields::get( 'text' )->control( $stored, '', opf_ctx() ), 'length=' ), "text $typed not in HTML" );
}
opf_eq( array( 'maxlength' ), opf_codes( opf_field( 'text', array( 'maxlength' => '3' ) ), 'abcd' ), 'readable text limit' );
opf_eq( 0, opf_field( 'text', array( 'maxlength' => '' ) )['maxlength'], 'empty text limit is none' );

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
	opf_eq( $case[2], Fields\Phone::e164( $case[1], $case[0] ), 'own code: ' . $case[0] . ' ' . $case[1] );
}
// Neither reading is clearly a number of the country: ask, never guess.
foreach ( array( array( 'DE', '49 4941 123456' ), array( 'DE', '4941 123456' ), array( 'DE', '49 7031 12345' ), array( 'SE', '46 123456' ) ) as $case ) {
	opf_eq( $case[1], Fields\Phone::e164( $case[1], $case[0] ), 'doubtful ' . $case[1] );
}
$found = Fields::get( 'phone' )->validate( '49 7031 12345', opf_field( 'phone', array( 'country' => 'DE' ) ), array( 'lang' => 'en_US' ) );
opf_ok( isset( $found['invalid'] ) && false !== strpos( $found['invalid'], '+49' ), 'asks about the code' );

/* Full-width letters in a domain. */
if ( class_exists( 'Normalizer' ) ) {
	opf_eq( 'a@xn--mller-kva.de', OpenForms\Email_Address::stored( 'a@ＭÜＬＬＥＲ.de' ), 'full-width letters' );
	opf_eq( 'a@muller.de', OpenForms\Email_Address::stored( 'a@ｍｕｌｌｅｒ.de' ), 'full-width ASCII' );
}
opf_ok( OpenForms\Email_Address::compatibility( 'a@ＭÜＬＬＥＲ.de' ), 'seen' );
opf_ok( ! OpenForms\Email_Address::compatibility( 'a@müller。de' ), 'ordinary letters and dots' );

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
	opf_eq( $case[2], Fields\Phone::e164( $case[1], $case[0] ), $case[0] . ' ' . $case[1] );
}
$found = Fields::get( 'phone' )->validate( '011 39 06 1234 5678', opf_field( 'phone', array( 'country' => 'GB' ) ), array( 'lang' => 'en_US' ) );
opf_ok( isset( $found['invalid'] ) && false !== strpos( $found['invalid'], '011' ), '011 is explained' );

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
	opf_eq( $case[1], OpenForms\Email_Address::stored( $case[0] ), 'stored ' . $case[0] );
}
opf_eq( 'a@bücher.de', OpenForms\Email_Address::readable( 'a@xn--bcher-kva.de' ), 'readable' );
opf_eq( 'a@例え.jp', OpenForms\Email_Address::readable( 'a@XN--R8JZ45G.jp' ), 'readable Japanese' );
opf_eq( 'a@xn--zz.de', OpenForms\Email_Address::readable( 'a@xn--zz.de' ), 'a broken label stays' );
opf_eq( 'a@xn--99999999999.de', OpenForms\Email_Address::readable( 'a@xn--99999999999.de' ), 'no overflow' );
foreach ( array( 'bücher', 'münchen', 'пример', '例え', 'ελληνικά', 'ไทย', 'ab-çd-ef', '💡x' ) as $label ) {
	$stored = OpenForms\Email_Address::stored( "a@$label.com" );
	opf_eq( $stored, OpenForms\Email_Address::stored( OpenForms\Email_Address::readable( $stored ) ), "round trip $label" );
	if ( function_exists( 'idn_to_ascii' ) && '💡x' !== $label ) {
		opf_eq( 'a@' . idn_to_ascii( "$label.com", IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 ), $stored, "same as intl: $label" );
	}
}
opf_eq( 'a@bücher.de', Fields::get( 'email' )->format( 'a@xn--bcher-kva.de', opf_field( 'email' ), 'en_US' ), 'people read it' );

restore_error_handler();
opf_done();
