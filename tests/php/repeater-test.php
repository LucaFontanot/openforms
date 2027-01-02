<?php
/**
 * Repeating groups: the document, the rows that arrive, their errors, and every place that shows them.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Answers;
use Liberonda\Forms\Calculations;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Exporter;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Renderer;
use Liberonda\Forms\Repeater\Rows;
use Liberonda\Forms\Repeater\View;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Submission;

add_filter( 'liberonda_forms_send_after_response', '__return_false' );
add_filter( 'pre_wp_mail', '__return_true' );

/** A form with participants. */
function rt_doc( array $group = array(), array $more = array() ) {
	return array(
		'title'    => 'Repeater test ' . wp_generate_password( 6, false ),
		'language' => 'en_US',
		'fields'   => array_merge(
			array(
				array( 'key' => 'who', 'type' => 'text', 'label' => 'Who' ),
				$group + array(
					'key'       => 'people',
					'type'      => 'repeater',
					'label'     => 'People',
					'row_title' => 'Person {n}',
					'max_rows'  => 4,
					'fields'    => array(
						array( 'key' => 'name', 'type' => 'text', 'label' => 'Name', 'required' => true ),
						array( 'key' => 'mail', 'type' => 'email', 'label' => 'E-mail' ),
						array( 'key' => 'price', 'type' => 'number', 'label' => 'Price', 'decimals' => 2 ),
						array( 'key' => 'twice', 'type' => 'calculation', 'label' => 'Twice', 'formula' => '{price} * 2', 'decimals' => 2 ),
						array(
							'key'   => 'why',
							'type'  => 'text',
							'label' => 'Why so much',
							'logic' => array(
								array(
									'action' => 'show',
									'when'   => array( 'match' => 'all', 'rules' => array( array( 'field' => 'price', 'op' => 'gt', 'value' => '100' ) ) ),
								),
							),
						),
						array( 'key' => 'illness', 'type' => 'text', 'label' => 'Illness', 'sensitive' => true ),
					),
				),
				array( 'key' => 'total', 'type' => 'calculation', 'label' => 'Total', 'formula' => 'sum( {people.twice} ) + {people}', 'decimals' => 2 ),
			),
			$more
		),
	);
}

/** Answers, and errors by name. */
function rt_read( array $doc, array $rows, array $more = array() ) {
	return Answers::read( Schema::sanitize( $doc ), array( 'liberonda_forms' => array( 'people' => $rows ) + $more ), 'en_US' );
}

// -------------------------------------------------------------------- the document.

$clean = Schema::sanitize( rt_doc() );
$group = $clean['fields'][1];
liberonda_forms_eq( $clean, Schema::sanitize( $clean ), 'clean twice' );
liberonda_forms_eq( array( 'name', 'mail', 'price', 'twice', 'why', 'illness' ), array_column( $group['fields'], 'key' ), 'the fields of the group stay in it' );
liberonda_forms_eq( array( 1, 0, 4, 'cards', '' ), array( $group['start_rows'], $group['min_rows'], $group['max_rows'], $group['layout'], $group['rows_from'] ), 'limits' );
liberonda_forms_eq( count( Rows::flat( $clean['fields'] ) ), count( array_unique( array_column( Rows::flat( $clean['fields'] ), 'id' ) ) ), 'every field has an id of its own' );

$same = Schema::sanitize( rt_doc( array(), array( array( 'key' => 'name', 'type' => 'text', 'label' => 'Another name' ) ) ) );
$keys = array_column( Rows::flat( $same['fields'] ), 'key' );
liberonda_forms_eq( count( $keys ), count( array_unique( $keys ) ), 'keys are unique in the whole document' );

$inside = array();
foreach ( array_merge( Rows::OUTSIDE, array( 'text' ) ) as $i => $type ) {
	$inside[] = array( 'key' => 'in_' . $i, 'type' => $type, 'label' => $type );
}
$moved = Schema::sanitize( rt_doc( array( 'fields' => $inside ) ) );
liberonda_forms_eq( array( 'text' ), array_column( $moved['fields'][1]['fields'], 'type' ), 'what has no place in a row is not in it' );
liberonda_forms_ok( in_array( 'file', array_column( $moved['fields'], 'type' ), true ), 'and is after the group, not lost' );

$wild = Schema::sanitize( rt_doc( array( 'max_rows' => 9999, 'start_rows' => -3, 'layout' => 'circle', 'rows_from' => '<b>' ) ) )['fields'][1];
liberonda_forms_ok( $wild['max_rows'] <= Rows::MOST && 1 === Rows::start( $wild ) && 'cards' === $wild['layout'] && '' === $wild['rows_from'], 'settings are cleaned' );
liberonda_forms_eq( array(), Schema::sanitize( rt_doc( array( 'fields' => 'x' ) ) )['fields'][1]['fields'], 'fields that are no list' );

// Translations of the texts inside.
$spoken                 = rt_doc();
$spoken['languages']    = array( 'en_US', 'it_IT' );
$spoken['translations'] = array( 'it_IT' => array( 'field.people.fields.name.label' => 'Nome', 'field.people.row_title' => 'Persona {n}', 'field.people.fields.gone.label' => 'x' ) );
$spoken                 = Schema::sanitize( $spoken );
liberonda_forms_ok( ! isset( $spoken['translations']['it_IT']['field.people.fields.gone.label'] ), 'a text that is not there is not kept' );
$italian = Schema::localize( $spoken, 'it_IT' )['fields'][1];
liberonda_forms_eq( array( 'Nome', 'Persona 2' ), array( $italian['fields'][0]['label'], View::title( $italian, 2 ) ), 'translated inside too' );

// -------------------------------------------------------------------- rows that arrive.

$ada = array( '_' => '1', 'name' => 'Ada', 'mail' => 'ada@example.com', 'price' => '10' );
$bob = array( '_' => '1', 'name' => 'Bob', 'mail' => '', 'price' => '20.5', 'why' => 'hidden' );
$nil = array( '_' => '1', 'name' => '', 'mail' => '', 'price' => '' );

list( $values, $errors ) = rt_read( rt_doc(), array( $ada, $nil, 7 => $bob ) );
liberonda_forms_eq( array(), $errors, 'no error' );
liberonda_forms_eq( array( 'Ada', 'Bob' ), array_column( $values['people'], 'name' ), 'the empty row is dropped' );
liberonda_forms_eq( array( '20.00', '41.00' ), array_column( $values['people'], 'twice' ), 'a calculation in each row' );
liberonda_forms_eq( '63.00', $values['total'], 'a sum over the rows, and their number' );
liberonda_forms_ok( ! isset( $values['people'][1]['why'] ), 'what a rule of the row hides is not kept' );
liberonda_forms_ok( ! isset( $values['people'][0][ Rows::BLANK ], $values['people'][0][ Rows::SENT ] ), 'no marks are left' );

list( $values, $errors ) = rt_read( rt_doc(), array( 3 => $ada, 5 => array( 'mail' => 'nonsense', 'name' => '' ) + $bob ) );
liberonda_forms_eq( array( 'people.5.name', 'people.5.mail' ), array_keys( $errors ), 'errors name the row and the field' );
liberonda_forms_eq( array( 3, 5 ), array_keys( $values['people'] ), 'the page shows the rows under the same numbers' );

liberonda_forms_eq( array( 'people' ), array_keys( rt_read( rt_doc(), array_fill( 0, 5, $ada ) )[1] ), 'too many rows' );
liberonda_forms_ok( false !== strpos( rt_read( rt_doc(), array_fill( 0, 5, $ada ) )[1]['people']['message'], '4' ), 'the error says how many' );
liberonda_forms_ok( array() !== rt_read( rt_doc( array( 'max_rows' => 100 ) ), array_fill( 0, 400, $ada ) )[1], 'four hundred rows are refused' );
liberonda_forms_eq( array( 'people' ), array_keys( rt_read( rt_doc( array( 'min_rows' => 2 ) ), array( $ada ) )[1] ), 'too few rows' );
liberonda_forms_eq( array( 'people.1.name' ), array_keys( rt_read( rt_doc( array( 'min_rows' => 2 ) ), array( $ada, $nil ) )[1] ), 'an empty row that is needed says what is missing' );
liberonda_forms_ok( array() !== rt_read( rt_doc( array( 'required' => true ) ), array() )[1], 'a required group needs one' );
liberonda_forms_eq( array(), rt_read( rt_doc(), array() )[1], 'one that is not required needs none' );
foreach ( array( 'text', '', array( 'a', 'b' ), array( array( 'name' => array( 'x' => array( 'y' ) ) ) ) ) as $n => $bad ) {
	$read = Answers::read( Schema::sanitize( rt_doc() ), array( 'liberonda_forms' => array( 'people' => $bad ) ), 'en_US' );
	liberonda_forms_ok( is_array( $read[0]['people'] ) && ! $read[0]['people'], "nonsense $n is no row" );
}

// As many as another field says.
$count = array( array( 'key' => 'many', 'type' => 'number', 'label' => 'How many' ) );
$from  = rt_doc( array( 'rows_from' => 'many' ), $count );
liberonda_forms_eq( array(), rt_read( $from, array( $ada, $bob ), array( 'many' => '2' ) )[1], 'two were announced, two came' );
liberonda_forms_eq( array( 'people' ), array_keys( rt_read( $from, array( $ada ), array( 'many' => '2' ) )[1] ), 'one is missing' );
liberonda_forms_eq( array( 'people' ), array_keys( rt_read( $from, array( $ada, $bob ), array( 'many' => '1' ) )[1] ), 'one is too many' );

// -------------------------------------------------------------------- the page.

$id   = liberonda_forms_make( rt_doc( array( 'start_rows' => 2 ) ), true );
$html = Renderer::form( $id );
liberonda_forms_eq( 1, substr_count( $html, '<template data-lbf-row-template>' ), 'one template' );
liberonda_forms_ok( false !== strpos( $html, 'name="liberonda_forms&#091;people&#093;&#091;1&#093;&#091;name&#093;"' ) || false !== strpos( $html, 'name="liberonda_forms[people][1][name]"' ), 'a second row' );
liberonda_forms_ok( false !== strpos( $html, '<noscript>' ) && false !== strpos( $html, 'Person 3' ), 'spare rows without the script' );
liberonda_forms_ok( false !== strpos( $html, 'data-lbf-row-add' ), 'a button to add' );
Renderer::reset();
liberonda_forms_ok( false === strpos( Renderer::form( liberonda_forms_make( $from, true ) ), 'data-lbf-row-add' ), 'no button when a field gives the number' );

// -------------------------------------------------------------------- a stored message.

$sick = array( 'illness' => 'Asthma' ) + $ada;
$sent = Submission::process( $id, array( 'liberonda_forms' => array( 'who' => 'Eve', 'people' => array( $sick, $bob ) ) ), array( 'js' => true, 'trusted' => true, 'skip_spam' => true ) );
liberonda_forms_eq( 'ok', $sent['status'], 'accepted: ' . wp_json_encode( $sent ) );
$list  = Entries::query( array( 'form' => $id, 'status' => 'all', 'per_page' => 1 ) )['items'];
$entry = Entries::get( $list[0]['id'] );
liberonda_forms_eq( 2, count( $entry['data']['people'] ), 'two rows are stored' );

$ctx = array( 'doc' => Entries::doc( $entry ), 'entry' => $entry, 'lang' => 'en_US' );
$say = static function ( $tag ) use ( $ctx ) {
	return Merge_Tags::text( $tag, $ctx );
};
liberonda_forms_eq( '2', $say( '{field:people.count}' ), 'the number of rows' );
liberonda_forms_eq( 'Bob', $say( '{field:people.2.name}' ), 'one answer of one row' );
liberonda_forms_eq( 'Ada, Bob', $say( '{field:people.name}' ), 'one answer of all rows' );
liberonda_forms_eq( '', $say( '{field:people.9.name}' ), 'a row that is not there' );
$text = $say( '{field:people}' );
liberonda_forms_ok( false !== strpos( $text, 'Person 1' ) && false !== strpos( $text, 'Name: Ada' ) && false !== strpos( $text, "\n" ), 'one line for each row' );
liberonda_forms_ok( false === strpos( $text . $say( '{all_fields} {field:people.1} {field:people.illness} {field:people.1.illness}' ), 'Asthma' ), 'what is sensitive stays out of e-mails' );
$table = Merge_Tags::replace( '{all_fields}', $ctx, 'html' );
liberonda_forms_ok( false !== strpos( $table, 'lbf-rows-table' ) || false !== strpos( $table, 'Person 1' ), 'rows in the HTML of an e-mail' );

$evil = $ctx;
$evil['entry']['data']['people'][0]['name'] = '<img src=x onerror=alert(1)> {field:who}';
$evil = Merge_Tags::replace( '{field:people}', $evil, 'html' );
liberonda_forms_ok( false === strpos( $evil, '<img' ) && false === strpos( $evil, 'Eve' ), 'what a visitor types is text' );

// Found by what is in a row.
liberonda_forms_eq( 1, count( Entries::query( array( 'form' => $id, 'status' => 'all', 'search' => 'ada@example.com' ) )['items'] ), 'found by an answer of a row' );

$export = static function ( $format, $lines ) use ( $id ) {
	$out = fopen( 'php://temp', 'w+' );
	Exporter::write( $format, array( 'form' => $id, 'status' => 'all' ), $out, $lines );
	rewind( $out );
	$text = stream_get_contents( $out );
	fclose( $out );
	return $text;
};
$whole = $export( 'csv', false );
$lines = $export( 'csv', true );
liberonda_forms_ok( 1 === substr_count( $whole, 'Eve' ) && false !== strpos( $whole, 'Person 2' ), 'CSV: all rows in one cell' );
liberonda_forms_ok( 2 === substr_count( $lines, 'Eve' ) && false !== strpos( $lines, 'People: Name' ), 'CSV: a line for each row' );
$json = json_decode( $export( 'json', false ), true );
liberonda_forms_ok( is_array( $json ) && false !== strpos( wp_json_encode( $json ), 'Ada' ), 'JSON' );

// Corrections by staff.
$rows = $entry['data']['people'];
$rows[1]['price'] = '5';
liberonda_forms_eq( 1, Answers::edit( $entry, array( 'people' => $rows ) ), 'an entry is corrected' );
$after = Entries::get( $entry['id'] )['data'];
liberonda_forms_eq( array( '5.00', '10.00', '20.00' ), array( $after['people'][1]['price'], $after['people'][1]['twice'], $after['people'][0]['twice'] ), 'the results of the row follow' );
liberonda_forms_eq( '32.00', $after['total'], 'and the total' );
$rows[0]['mail'] = 'nonsense';
$wrong           = Answers::edit( Entries::get( $entry['id'] ), array( 'people' => $rows ) );
liberonda_forms_ok( is_wp_error( $wrong ) && false !== strpos( $wrong->get_error_data()['errors']['people'], 'Person 1' ), 'a mistake names its row' );

// -------------------------------------------------------------------- what the owner is told.

$codes = static function ( array $group ) {
	return array_column( Forms::check( Schema::sanitize( rt_doc( $group ) ) ), 'message' );
};
liberonda_forms_ok( count( $codes( array( 'min_rows' => 5, 'max_rows' => 2 ) ) ) > count( $codes( array() ) ), 'limits that cannot be met' );
liberonda_forms_eq( array( 'twice' ), array_values( array_intersect( array( 'twice' ), Calculations::order( $clean )['order'] ) ), 'calculations in rows are in the order' );

Entries::delete( $entry['id'] );
liberonda_forms_done();
