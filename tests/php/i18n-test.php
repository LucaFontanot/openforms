<?php
/**
 * The shipped translations are loaded: PHP texts and those of the panel and block editor scripts.
 *
 * @package OpenForms
 */

require __DIR__ . '/helpers.php';

use OpenForms\Admin;
use OpenForms\Blocks;

$languages = OPENFORMS_PATH . 'languages/';
$locales   = array();
foreach ( glob( $languages . '*.po' ) as $po ) {
	$locales[] = substr( basename( $po, '.po' ), strlen( 'openforms-' ) );
}
opf_ok( in_array( 'it_IT', $locales, true ), 'Italian is shipped' );

// The handles as the plugin registers them, not as this test would write them.
Blocks::register();
$screen = new ReflectionProperty( Admin::class, 'hooks' );
$screen->setAccessible( true );
$screen->setValue( null, array( 'opf-i18n' ) );
Admin::assets( 'opf-i18n' );

foreach ( $locales as $locale ) {
	$as = static function () use ( $locale ) {
		return $locale;
	};
	add_filter( 'pre_determine_locale', $as );
	foreach ( array( 'openforms-admin', 'openforms-blocks' ) as $handle ) {
		$script = wp_scripts()->query( $handle );
		opf_ok( $script && 'openforms' === $script->textdomain && untrailingslashit( $languages ) === untrailingslashit( (string) $script->translations_path ), "$handle asks for the texts in languages/" );
		$found = load_script_textdomain( $handle, 'openforms', $script ? (string) $script->translations_path : '' );
		$file  = $languages . "openforms-$locale-$handle.json";
		opf_ok( is_string( $found ) && is_readable( $file ) && file_get_contents( $file ) === $found, "$locale: WordPress finds the texts of $handle" );
		$data = json_decode( (string) $found, true );
		opf_ok( ! empty( $data['locale_data']['messages'] ) && count( $data['locale_data']['messages'] ) > 1, "$locale: $handle has texts" );
	}
	remove_filter( 'pre_determine_locale', $as );
	foreach ( array( "openforms-$locale.l10n.php", "openforms-$locale.mo" ) as $file ) {
		opf_ok( is_readable( $languages . $file ), "$file is there" );
	}
	$mo = new MO();
	$mo->import_from_file( $languages . "openforms-$locale.mo" );
	$php = include $languages . "openforms-$locale.l10n.php";
	opf_eq( count( $mo->entries ), count( $php['messages'] ) - ( isset( $php['messages'][''] ) ? 1 : 0 ), "$locale: .mo and .l10n.php hold the same number of texts" );
}

// What visitors read.
load_textdomain( 'openforms', $languages . 'openforms-it_IT.mo', 'it_IT' );
opf_eq( 'Controllare i campi segnalati qui sotto.', __( 'Please check the fields marked below.', 'openforms' ), 'PHP texts are translated' );
unload_textdomain( 'openforms' );

opf_done();
