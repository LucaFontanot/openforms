<?php
/**
 * Ready forms: complete, clean, and every one of them can be sent.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Fields;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Install;
use Liberonda\Forms\Ready_Forms;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Submission;
use Liberonda\Forms\Upload_Store;
use Liberonda\Forms\Uploads;

require __DIR__ . '/helpers.php';

/** What the cleaning took away or changed of a document. */
function tpl_lost( array $given, array $clean, $path = '' ) {
	$out = array();
	foreach ( $given as $key => $value ) {
		if ( ! array_key_exists( $key, $clean ) ) {
			$out[] = "$path.$key";
		} elseif ( is_array( $value ) && is_array( $clean[ $key ] ) ) {
			$out = array_merge( $out, isset( $value[0] ) && count( $value ) !== count( $clean[ $key ] ) ? array( "$path.$key" ) : tpl_lost( $value, $clean[ $key ], "$path.$key" ) );
		} elseif ( $value !== $clean[ $key ] ) {
			$out[] = "$path.$key";
		}
	}
	return $out;
}

/** A day that a date field takes. */
function tpl_day( array $field, $more = 0 ) {
	$type = Fields::get( 'date' );
	$date = array_merge( $type->defaults(), array_intersect_key( $field, $type->defaults() ), array( 'errors' => array() ) );
	// Soon, or long ago for a date of birth.
	foreach ( array( 10, -10, -10 * 365, -30 * 365 ) as $start ) {
		for ( $i = $more; $i < $more + 7; $i++ ) {
			$day = gmdate( 'Y-m-d', time() + ( $start + $i ) * DAY_IN_SECONDS );
			if ( array() === $type->validate( $day, $field + $date, array( 'lang' => 'en_US', 'values' => array() ) ) ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
				return $day;
			}
		}
	}
	return '';
}

/** A whole file, as the browser leaves it before the form is sent. */
function tpl_file( $form_id, array $field ) {
	$images = in_array( 'image', $field['kinds'], true );
	$bytes  = $images ? base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ) : "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n"; // phpcs:ignore
	$row    = Upload_Store::create( $form_id, $field['key'], $images ? 'sample.png' : 'sample.pdf', strlen( $bytes ) );
	file_put_contents( Upload_Store::path( $row ), $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return array( Uploads::finish( $row, $field ) );
}

/** An answer that a person could give, null for what nobody fills in. */
function tpl_answer( $form_id, array $field ) {
	$first = isset( $field['options'][0]['value'] ) ? $field['options'][0]['value'] : '';
	switch ( $field['type'] ) {
		case 'name':
			return array( 'first' => 'Ada', 'last' => 'Lovelace' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		case 'email':
			// One mailbox gets few messages in an hour.
			$address = "lbf-ready-$form_id@example.com";
			return empty( $field['confirm'] ) ? $address : array( 'main' => $address, 'confirm' => $address ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		case 'phone':
			return '+39 02 1234567';
		case 'url':
			return 'https://example.com/work';
		case 'username':
			return 'ada.lovelace';
		case 'address':
			return array( 'line1' => 'Via Roma 1', 'city' => 'Milano', 'postcode' => '20121', 'country' => 'IT', 'state' => 'MI' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		case 'date':
			return tpl_day( $field );
		case 'daterange':
			return array( 'from' => tpl_day( $field ), 'to' => tpl_day( $field, 2 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		case 'time':
			return $field['min'] ? $field['min'] : '10:00';
		case 'checkboxes':
			return array_slice( array_column( $field['options'], 'value' ), 0, max( 1, (int) $field['min_choices'] ) );
		case 'multiselect':
			return array( $first );
		case 'ranking':
			return array_column( $field['options'], 'value' );
		case 'matrix':
			$answer = 'rating' === $field['row_answer'] ? '4' : $first;
			return array_fill_keys( array_column( $field['matrix_rows'], 'value' ), 'many' === $field['row_answer'] ? array( $answer ) : $answer );
		case 'radio':
		case 'select':
			return $first;
		case 'scale':
			return (string) $field['max'];
		case 'rating':
			return '4';
		case 'slider':
			return (string) $field['default'];
		case 'number':
		case 'quantity':
		case 'product':
		case 'currency':
			return (string) max( 2, (float) $field['min'] );
		case 'yesno':
		case 'toggle':
		case 'privacy':
		case 'terms':
			return '1';
		case 'signature':
			return array( 'typed' => 'Ada Lovelace' );
		case 'file':
			return tpl_file( $form_id, $field );
		case 'text':
			$codes = array( 'vat' => 'IT00743110157', 'tax' => 'RSSMRA85T10A562S' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
			return isset( $codes[ $field['text_kind'] ] ) ? $codes[ $field['text_kind'] ] : 'A sample answer';
		case 'textarea':
			return 'A sample answer';
		case 'repeater':
			$row = array();
			foreach ( $field['fields'] as $inner ) {
				$row[ $inner['key'] ] = tpl_answer( $form_id, $inner );
			}
			// As many as the number of the same form says.
			return array( $row, $row );
	}
	return null;
}

$gallery    = Ready_Forms::gallery();
$categories = array_column( $gallery['categories'], 'id' );
$list       = array_column( $gallery['templates'], null, 'id' );
$all        = Forms::templates();
liberonda_forms_ok( count( $list ) >= 60 && count( $list ) === count( $gallery['templates'] ), 'at least sixty, each with its own id' );
liberonda_forms_eq( array_keys( $list ), array_keys( $all ), 'the gallery shows all of them' );
liberonda_forms_eq( $categories, array_values( array_unique( array_column( $gallery['templates'], 'category' ) ) ), 'no empty category' );
liberonda_forms_ok( ! isset( $gallery['templates'][0]['doc'] ), 'the list is light' );
liberonda_forms_eq( count( $list ), count( array_unique( array_column( $gallery['templates'], 'name' ) ) ), 'names tell them apart' );

// Whoever signs, or agrees to something about health, reads texts that the owner must have checked.
foreach ( $all as $id => $form ) {
	$types = array_column( $form['doc']['fields'], 'type' );
	$keys  = array_column( $form['doc']['fields'], 'key' );
	if ( in_array( 'signature', $types, true ) || in_array( 'health_consent', $keys, true ) ) {
		liberonda_forms_ok( $list[ $id ]['examples'], "$id: the owner is told that the texts are examples" );
	}
	liberonda_forms_ok( ! isset( $form['doc']['examples'] ), "$id: the flag stays out of the document" );
}
liberonda_forms_ok( ! $list['contact']['examples'], 'no such note without such texts' );
liberonda_forms_eq( null, Ready_Forms::doc( 'nobody' ), 'no such form' );
liberonda_forms_eq( null, Ready_Forms::doc( array( 'contact' ) ), 'not a name' );

wp_set_current_user( 0 );
liberonda_forms_eq( 401, liberonda_forms_rest( 'GET', '/admin/templates' )[0], 'visitors do not get the list' );
wp_set_current_user( 1 );
list( $code, $given ) = liberonda_forms_rest( 'GET', '/admin/templates' );
liberonda_forms_ok( 200 === $code && count( $list ) === count( $given['templates'] ), 'the list for the panel' );

$looks   = array_column( Liberonda\Forms\Design_Presets::all(), 'id' );
$privacy = static function () {
	return 'https://example.com/privacy';
};
add_filter( 'privacy_policy_url', $privacy );
// The messages stay in the queue, and nothing leaves the site.
add_filter( 'pre_wp_mail', '__return_true' );

global $wpdb;
foreach ( $all as $id => $form ) {
	$doc   = $form['doc'];
	$clean = Schema::sanitize( $doc );
	liberonda_forms_eq( array(), tpl_lost( $doc, $clean ), "$id: cleaned without a change" );
	liberonda_forms_eq( $clean, Schema::sanitize( $clean ), "$id: clean twice" );
	// The only thing left to the owner: the file of a form that gives one.
	$gives = ! empty( $clean['settings']['download']['enabled'] );
	liberonda_forms_eq( $gives ? array( 'after_download' ) : array(), array_column( Forms::check( $clean ), 'code' ), "$id: nothing to say" );
	liberonda_forms_ok( ! $gives || 1 === count( $clean['notifications'] ), "$id: the file goes in the only e-mail to the person" );
	if ( $gives ) {
		liberonda_forms_ok( in_array( 'error', array_column( Forms::check( $clean ), 'level' ), true ), "$id: not published before its file is chosen" );
		$doc['settings']['download']['files'] = array( array( 'id' => 'd0000f1', 'kind' => 'link', 'name' => 'Guide', 'url' => 'https://example.com/guide.pdf' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$clean                                = Schema::sanitize( $doc );
	}
	liberonda_forms_ok( '' !== $form['description'] && '' !== $form['words'], "$id: described" );
	liberonda_forms_ok( in_array( $clean['design']['preset'], $looks, true ), "$id: a look that exists" );

	$types = array_column( $clean['fields'], 'type', 'key' );
	$mails = $clean['notifications'];
	// A file has an e-mail of its own: a second one would only say that it comes.
	liberonda_forms_eq( isset( $types['email'] ) && ! $gives ? 2 : 1, count( $mails ), "$id: an e-mail for the owner, and one for whoever left an address" );
	foreach ( $clean['fields'] as $field ) {
		if ( in_array( $field['type'], array( 'privacy', 'terms' ), true ) ) {
			liberonda_forms_ok( '' === $field['default'] && $field['required'], "$id: a consent is given, never found" );
		}
		if ( $field['icon'] ) {
			liberonda_forms_ok( Liberonda\Forms\Icons::has( $field['icon'] ), "$id: icon {$field['icon']}" );
		}
		foreach ( $field['options'] as $option ) {
			liberonda_forms_ok( empty( $option['icon'] ) || Liberonda\Forms\Icons::has( $option['icon'] ), "$id: icon {$field['key']} {$option['value']}" );
		}
	}
	// Who leaves a name or an address is told what happens with it.
	liberonda_forms_ok( ! array_intersect( array( 'name', 'email', 'phone', 'address' ), $types ) || in_array( 'privacy', $types, true ) || 'gdpr_request' === $id, "$id: privacy" );

	// Answers about health have a consent of their own, beside or before them.
	if ( isset( $types['health_consent'] ) ) {
		liberonda_forms_ok( array() !== array_filter( array_column( $clean['fields'], 'sensitive' ) ), "$id: health is sensitive" );
	}
	liberonda_forms_ok( ! isset( $types['health'] ) || isset( $types['health_consent'] ), "$id: health needs a consent" );

	$form_id = liberonda_forms_make( $doc, true );
	$drawn   = Liberonda\Forms\Renderer::form( $form_id );
	liberonda_forms_ok( false !== strpos( $drawn, '<form' ) && false !== strpos( $drawn, 'lbf-p-' . $clean['design']['preset'] ), "$id: drawn" );

	$post = array();
	foreach ( Forms::published( $form_id )['fields'] as $field ) {
		$answer = tpl_answer( $form_id, $field );
		if ( null !== $answer ) {
			$post[ $field['key'] ] = $answer;
		}
	}
	$sent = Submission::process( $form_id, array( 'liberonda_forms' => $post ), array( 'js' => true, 'trusted' => true, 'skip_spam' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	liberonda_forms_eq( array( 'ok', array() ), array( $sent['status'], isset( $sent['errors'] ) ? $sent['errors'] : array() ), "$id: sent" );
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT recipient, subject, status FROM %i WHERE form_id = %d', Install::table( 'mail' ), $form_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
	liberonda_forms_eq( count( $mails ) + ( $gives ? 1 : 0 ), count( $rows ), "$id: its e-mails are written" );
	liberonda_forms_ok( ! in_array( 'failed', array_column( $rows, 'status' ), true ), "$id: and have somebody to go to" );
	liberonda_forms_ok( ! preg_grep( '/\{[a-z]+:/', array_column( $rows, 'subject' ) ), "$id: subjects without holes" );
}
// An order holds something.
$form_id = liberonda_forms_make( $all['takeaway']['doc'], true );
$post    = array();
foreach ( Forms::published( $form_id )['fields'] as $field ) {
	$answer = 'product' === $field['type'] ? '0' : tpl_answer( $form_id, $field );
	if ( null !== $answer ) {
		$post[ $field['key'] ] = $answer;
	}
}
$meta = array( 'js' => true, 'trusted' => true, 'skip_spam' => true ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
$sent = Submission::process( $form_id, array( 'liberonda_forms' => $post ), $meta );
liberonda_forms_eq( array( 'margherita' ), array_keys( $sent['errors'] ), 'an empty order is not taken' );
liberonda_forms_ok( ! empty( $sent['errors']['margherita']['line'] ), 'the error belongs to the line above the products' );
$post['lemonade'] = '1';
liberonda_forms_eq( 'ok', Submission::process( $form_id, array( 'liberonda_forms' => $post ), $meta )['status'], 'one lemonade is an order' );
$letters = implode( "\n", $wpdb->get_col( $wpdb->prepare( 'SELECT body_text FROM %i WHERE form_id = %d', Install::table( 'mail' ), $form_id ) ) ); // phpcs:ignore WordPress.DB
liberonda_forms_ok( false !== strpos( $letters, 'lemonade' ) && false === strpos( $letters, 'Margherita' ), 'the e-mails name only what was ordered' );

// Its page: a zero in each box, no star on one product, and one line for all of them.
foreach ( array( 'order', 'takeaway', 'wholesale' ) as $id ) {
	$form_id = liberonda_forms_make( $all[ $id ]['doc'], true );
	Liberonda\Forms\Renderer::reset();
	$html = Liberonda\Forms\Renderer::form( $form_id );
	liberonda_forms_eq( 1, substr_count( $html, 'id="lbf-' . $form_id . '-one-of"' ), "$id: one line" );
	preg_match_all( '/<input[^>]*name="liberonda_forms&#091;(\w+)&#093;"[^>]*aria-describedby="[^"]*-one-of[^"]*"[^>]*>/', $html, $boxes );
	liberonda_forms_eq( count( array_keys( array_column( $all[ $id ]['doc']['fields'], 'type' ), 'product', true ) ), count( $boxes[0] ), "$id: each product points to it" );
	liberonda_forms_eq( array(), preg_grep( '/ value="0"/', $boxes[0], PREG_GREP_INVERT ), "$id: zero is shown" );
	liberonda_forms_eq( array(), preg_grep( '/ required/', $boxes[0] ), "$id: no product is required by itself" );
}

remove_filter( 'privacy_policy_url', $privacy );
remove_filter( 'pre_wp_mail', '__return_true' );

liberonda_forms_done();
