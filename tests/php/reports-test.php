<?php
/**
 * The summary of the answers, type by type.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Entries;
use Liberonda\Forms\Stats\Download;
use Liberonda\Forms\Stats\Numbers;
use Liberonda\Forms\Stats\Questions;
use Liberonda\Forms\Stats\Reports;
use Liberonda\Forms\Stats\Tally;
use Liberonda\Forms\Stats\Words;

$options = array(
	array( 'value' => 'a', 'label' => 'Apple' ),
	array( 'value' => 'b', 'label' => 'Bread' ),
	array( 'value' => 'c', 'label' => 'Cheese' ),
);
$id      = liberonda_forms_make(
	array(
		'title'  => 'Reports test',
		'fields' => array(
			array( 'type' => 'radio', 'key' => 'one', 'label' => 'One', 'options' => $options, 'other' => true ),
			array( 'type' => 'checkboxes', 'key' => 'many', 'label' => 'Many', 'options' => $options ),
			array( 'type' => 'yesno', 'key' => 'yes', 'label' => 'Yes?' ),
			array( 'type' => 'rating', 'key' => 'stars', 'label' => 'Stars', 'points' => 5 ),
			array( 'type' => 'scale', 'key' => 'nps', 'label' => 'Recommend', 'min' => 0, 'max' => 10 ),
			array( 'type' => 'number', 'key' => 'age', 'label' => 'Age' ),
			array( 'type' => 'ranking', 'key' => 'order', 'label' => 'Order', 'options' => $options ),
			array( 'type' => 'matrix', 'key' => 'grid', 'label' => 'Grid', 'options' => $options, 'row_answer' => 'one', 'matrix_rows' => array( array( 'value' => 'r1', 'label' => 'Row one' ), array( 'value' => 'r2', 'label' => 'Row two' ) ) ),
			array( 'type' => 'date', 'key' => 'day', 'label' => 'Day' ),
			array( 'type' => 'time', 'key' => 'hour', 'label' => 'Hour' ),
			array( 'type' => 'textarea', 'key' => 'why', 'label' => 'Why' ),
			array( 'type' => 'email', 'key' => 'mail', 'label' => 'E-mail' ),
			array( 'type' => 'radio', 'key' => 'health', 'label' => 'Health', 'options' => $options, 'sensitive' => true ),
			array( 'type' => 'password', 'key' => 'pass', 'label' => 'Password' ),
			array( 'type' => 'heading', 'key' => 'head', 'label' => 'Title' ),
		),
	),
	true
);
$rows = array(
	array( 'one' => 'a', 'many' => array( 'a', 'b' ), 'yes' => '1', 'stars' => '5', 'nps' => '10', 'age' => '20', 'order' => array( 'a', 'b', 'c' ), 'grid' => array( 'r1' => 'a', 'r2' => 'b' ), 'day' => '2026-03-01', 'hour' => '09:30', 'why' => 'Great garden tools', 'mail' => 'a@example.com', 'health' => 'a', 'pass' => 'set' ),
	array( 'one' => 'a', 'many' => array( 'b' ), 'yes' => '0', 'stars' => '4', 'nps' => '9', 'age' => '40', 'order' => array( 'b', 'a', 'c' ), 'grid' => array( 'r1' => 'a' ), 'day' => '2026-03-03', 'hour' => '09:45', 'why' => 'The garden', 'health' => 'b' ),
	array( 'one' => 'Something else', 'yes' => '1', 'stars' => '3', 'nps' => '2', 'age' => '60' ),
	array( 'one' => 'b' ),
);
foreach ( $rows as $i => $data ) {
	Entries::create( array( 'form_id' => $id, 'version' => 1, 'status' => 3 === $i ? 'spam' : 'new', 'lang' => 'en_US', 'data' => $data ) );
}

$found = Reports::of( array( 'form' => $id ) );
$cards = array_column( $found['cards'], null, 'key' );
$bars  = static function ( array $card, $part = 'bars' ) {
	return array_column( $card[ $part ], 'n', 'label' );
};
liberonda_forms_eq( array( 3, 3, 1 ), array( $found['total'], $found['read'], $found['hidden'] ), 'the inbox, and one sensitive question' );
liberonda_forms_ok( ! isset( $cards['health'] ) && ! isset( $cards['pass'] ) && ! isset( $cards['head'] ), 'nothing sensitive, no password, no title' );
liberonda_forms_eq( 2, $bars( $cards['one'] )['Apple'], 'a choice' );
liberonda_forms_eq( 'Something else', $cards['one']['latest'][0]['text'], 'what was written under other' );
liberonda_forms_eq( array( 'Bread' => 2, 'Apple' => 1, 'Cheese' => 0 ), $bars( $cards['many'] ), 'the largest first, also the empty ones' );
liberonda_forms_eq( array( 2, 1 ), array_values( $bars( $cards['yes'] ) ), 'no is an answer' );
liberonda_forms_eq( array( 0, 0, 1, 1, 1 ), array_column( $cards['stars']['series'], 'n' ), 'every star has its column' );
liberonda_forms_eq( 33, $cards['nps']['nps']['score'], 'two would recommend, one would not' );
liberonda_forms_eq( '40', $cards['age']['facts'][0][1], 'the average' );
liberonda_forms_eq( array( 1.5, 1.5, 3.0 ), array_map( 'floatval', array_column( $cards['order']['places'], 'average' ) ), 'average places' );
liberonda_forms_eq( array( 2, 0, 0 ), $cards['grid']['table']['rows'][0]['cells'], 'a row of the table' );
liberonda_forms_eq( array( 1, 0, 1 ), array_column( $cards['day']['series'], 'n' ), 'days without an answer are there' );
liberonda_forms_eq( 2, $cards['hour']['series'][9]['n'], 'by hour' );
liberonda_forms_eq( array( array( 'label' => 'garden', 'n' => 2 ) ), $cards['why']['words'], 'words of two answers, no common ones' );
liberonda_forms_eq( 'The garden', $cards['why']['latest'][0]['text'], 'the newest text first' );
liberonda_forms_ok( 1 === $cards['mail']['answered'] && ! isset( $cards['mail']['latest'] ), 'addresses are only counted' );

// Filters.
liberonda_forms_eq( 2, Reports::of( array( 'form' => $id, 'field' => 'one', 'value' => 'a' ) )['total'], 'who chose the first' );
liberonda_forms_eq( 1, Reports::of( array( 'form' => $id, 'field' => 'yes', 'value' => '0' ) )['total'], 'who said no' );
liberonda_forms_eq( 1, Reports::of( array( 'form' => $id, 'status' => 'spam' ) )['total'], 'a status' );
liberonda_forms_eq( 0, Reports::of( array( 'form' => $id, 'to' => '2001-01-01' ) )['total'], 'a period' );
liberonda_forms_eq( 'liberonda_forms_bad_filter', Reports::of( array( 'form' => $id, 'field' => 'health', 'value' => 'a' ) )->get_error_code(), 'a sensitive answer cannot be guessed with a filter' );
liberonda_forms_eq( 'liberonda_forms_not_found', Reports::of( array( 'form' => 999999999 ) )->get_error_code(), 'no such form' );
liberonda_forms_ok( ! in_array( 'health', array_column( $found['filters'], 'key' ), true ), 'and is not offered' );

// A new answer is seen at once.
Entries::create( array( 'form_id' => $id, 'version' => 1, 'status' => 'new', 'lang' => 'en_US', 'data' => array( 'one' => 'c' ) ) );
liberonda_forms_eq( 4, Reports::of( array( 'form' => $id ) )['total'], 'a new entry makes a new report' );

// Rows of a group that repeats.
$field    = array( 'key' => 'age', 'type' => 'number', 'label' => 'Age' );
$question = array( 'key' => 'people.age', 'label' => 'Age', 'group' => 'People', 'kind' => 'number', 'type' => 'number', 'field' => $field, 'older' => array(), 'parent' => 'people', 'gone' => false );
liberonda_forms_eq( array( '3', '5' ), Questions::answers( $question, array( 'people' => array( array( 'age' => '3' ), array( 'age' => '' ), array( 'age' => '5' ) ) ) ), 'an answer for each row' );
$tally = new Tally( $question, 'en_US' );
$tally->take( array( 'id' => 1, 'created_at' => '2026-01-01 00:00:00', 'data' => array( 'people' => array( array( 'age' => '3' ), array( 'age' => '5' ) ) ) ) );
liberonda_forms_eq( array( 1, 2 ), array( $tally->card()['answered'], $tally->card()['rows'] ), 'one entry, two rows' );

// Many different numbers and far dates.
$spread = Numbers::spread( array_map( 'floatval', range( 1, 100 ) ) );
liberonda_forms_ok( count( $spread['series'] ) <= 12 && 100 === array_sum( array_column( $spread['series'], 'n' ) ), 'steps hold every number' );
liberonda_forms_eq( 14, count( Numbers::dates( array( '2025-01-31' => 1, '2026-02-01' => 2 ), array() )['series'] ), 'by month' );
liberonda_forms_eq( 3, count( Numbers::dates( array( '2001-01-31' => 1, '2003-02-01' => 2, '1999-05-05' => 1 ), array() )['series'] ) - 2, 'by year' );
$words = new Words();
$words->add( 'write to ada@example.com' );
$words->add( 'write to ada@example.com' );
liberonda_forms_eq( array( 'write' ), array_column( $words->top(), 'label' ), 'an address is no word' );

// The file.
$csv = wp_json_encode( Download::answer_lines( $found ) );
liberonda_forms_ok( false !== strpos( $csv, 'Apple' ) && false === strpos( $csv, 'Health' ), 'the CSV, without what is sensitive' );

liberonda_forms_done();
