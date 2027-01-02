<?php
/**
 * The shipped translations are loaded: PHP texts and those of the panel and block editor scripts.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

use Liberonda\Forms\Admin;
use Liberonda\Forms\Blocks;

$languages = LIBERONDA_FORMS_PATH . 'languages/';
$locales   = array();
foreach ( glob( $languages . '*.po' ) as $po ) {
	$locales[] = substr( basename( $po, '.po' ), strlen( 'liberonda-forms-' ) );
}
liberonda_forms_ok( in_array( 'it_IT', $locales, true ), 'Italian is shipped' );

// The handles as the plugin registers them, not as this test would write them.
Blocks::register();
$screen = new ReflectionProperty( Admin::class, 'hooks' );
$screen->setAccessible( true );
$screen->setValue( null, array( 'lbf-i18n' ) );
Admin::assets( 'lbf-i18n' );

foreach ( $locales as $locale ) {
	$as = static function () use ( $locale ) {
		return $locale;
	};
	add_filter( 'pre_determine_locale', $as );
	foreach ( array( 'liberonda_forms_admin', 'liberonda_forms_blocks' ) as $handle ) {
		$script = wp_scripts()->query( $handle );
		liberonda_forms_ok( $script && 'liberonda-forms' === $script->textdomain && untrailingslashit( $languages ) === untrailingslashit( (string) $script->translations_path ), "$handle asks for the texts in languages/" );
		$found = load_script_textdomain( $handle, 'liberonda-forms', $script ? (string) $script->translations_path : '' );
		$file  = $languages . "liberonda-forms-$locale-$handle.json";
		liberonda_forms_ok( is_string( $found ) && is_readable( $file ) && file_get_contents( $file ) === $found, "$locale: WordPress finds the texts of $handle" );
		$data = json_decode( (string) $found, true );
		liberonda_forms_ok( ! empty( $data['locale_data']['messages'] ) && count( $data['locale_data']['messages'] ) > 1, "$locale: $handle has texts" );
	}
	remove_filter( 'pre_determine_locale', $as );
	foreach ( array( "liberonda-forms-$locale.l10n.php", "liberonda-forms-$locale.mo" ) as $file ) {
		liberonda_forms_ok( is_readable( $languages . $file ), "$file is there" );
	}
	$mo = new MO();
	$mo->import_from_file( $languages . "liberonda-forms-$locale.mo" );
	$php = include $languages . "liberonda-forms-$locale.l10n.php";
	liberonda_forms_eq( count( $mo->entries ), count( $php['messages'] ) - ( isset( $php['messages'][''] ) ? 1 : 0 ), "$locale: .mo and .l10n.php hold the same number of texts" );
}

// What visitors read.
load_textdomain( 'liberonda-forms', $languages . 'liberonda-forms-it_IT.mo', 'it_IT' );
liberonda_forms_eq( 'Controllare i campi segnalati qui sotto.', __( 'Please check the fields marked below.', 'liberonda-forms' ), 'PHP texts are translated' );
unload_textdomain( 'liberonda-forms' );

liberonda_forms_done();
