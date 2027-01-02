<?php
/**
 * What the final audit of the panel found: unfinished rules, consents without a link,
 * names of languages, languages the plugin itself is translated into.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Form_Check;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Schema;

function liberonda_forms_said( array $doc, $code ) {
	$found = wp_list_filter( Form_Check::issues( Schema::sanitize( $doc ) ), array( 'code' => $code ) );
	return array_values( wp_list_pluck( $found, 'message' ) );
}

$text = array( 'id' => 'f1', 'type' => 'text', 'key' => 'name', 'label' => 'Name' );

$said = liberonda_forms_said( array( 'fields' => array( $text, array( 'id' => 'f2', 'type' => 'text', 'key' => 'why', 'label' => 'Why', 'logic' => array( array( 'action' => 'show', 'when' => array( 'match' => 'all', 'rules' => array( array( 'field' => '', 'op' => 'is', 'value' => '' ) ) ) ) ) ) ) ), 'missing_field' );
liberonda_forms_eq( 1, count( $said ), 'an unfinished rule is reported' );
liberonda_forms_ok( $said && false !== strpos( $said[0], 'not finished' ) && false === strpos( $said[0], '""' ), 'in words that say so' );

$page    = (int) get_option( 'wp_page_for_privacy_policy' );
$consent = static function ( $type, array $more = array() ) use ( $text ) {
	return array( 'fields' => array( $text, $more + array( 'id' => 'f2', 'type' => $type, 'key' => 'agree', 'label' => '' ) ) );
};
$none = static function () {
	return 0;
};
add_filter( 'pre_option_wp_page_for_privacy_policy', $none );
$said = liberonda_forms_said( $consent( 'privacy' ), 'consent_no_link' );
liberonda_forms_ok( 1 === count( $said ) && false !== strpos( $said[0], '(agree)' ), 'no privacy page: warned, the field named' );
liberonda_forms_eq( array(), liberonda_forms_said( $consent( 'privacy', array( 'privacy_url' => 'https://example.org/p' ) ), 'consent_no_link' ), 'own address: no warning' );
liberonda_forms_eq( array(), liberonda_forms_said( $consent( 'privacy', array( 'label' => 'I agree.' ) ), 'consent_no_link' ), 'no link asked: no warning' );
liberonda_forms_eq( 1, count( liberonda_forms_said( $consent( 'terms' ), 'consent_no_link' ) ), 'terms without an address' );
liberonda_forms_eq( array(), liberonda_forms_said( $consent( 'terms', array( 'terms_url' => 'https://example.org/t' ) ), 'consent_no_link' ), 'terms with one' );
$issues = wp_list_filter( Form_Check::issues( Schema::sanitize( $consent( 'privacy', array( 'label' => 'I read the [policy](privacy).' ) ) ) ), array( 'code' => 'consent_no_link' ) );
liberonda_forms_eq( 'advice', reset( $issues )['level'] ?? '', 'a missing privacy page is a hint' );
liberonda_forms_ok( false !== strpos( reset( $issues )['message'] ?? '', '"I read the policy."' ), 'the field by its label, without the marks of the link' );
$issues = wp_list_filter( Form_Check::issues( Schema::sanitize( $consent( 'terms' ) ) ), array( 'code' => 'consent_no_link' ) );
liberonda_forms_eq( 'warning', reset( $issues )['level'] ?? '', 'a warning, not a block' );
remove_filter( 'pre_option_wp_page_for_privacy_policy', $none );

$said = Form_Check::missing_translations( 2, 'it_IT' );
liberonda_forms_ok( false === strpos( $said, 'it_IT' ) && false !== stripos( $said, 'ital' ), 'the language by its name: ' . $said );

$built = Languages::built_in();
liberonda_forms_ok( in_array( 'en_US', $built, true ), 'English needs no file' );
liberonda_forms_ok( ! in_array( 'ar', $built, true ) && ! in_array( 'xx_XX', $built, true ), 'no file, not built in' );
if ( in_array( 'it_IT', get_available_languages(), true ) || 'it_IT' === get_locale() ) {
	liberonda_forms_ok( in_array( 'it_IT', $built, true ), 'the shipped Italian' );
}
liberonda_forms_done();
