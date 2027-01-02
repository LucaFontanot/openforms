<?php
/**
 * Letters with and without mbstring, and no function of the extension left without a way out.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Fields;
use Liberonda\Forms\Letters;

require __DIR__ . '/helpers.php';

foreach ( array( 'ÀÈÌÒÙ Perché × ÷ ß 12', 'McDonald', 'Ñandú Þór', '' ) as $text ) {
	liberonda_forms_eq( Letters::lower( $text ), Letters::plain( $text, false ), "small without the extension: $text" );
}
liberonda_forms_eq( 'CITTÀ × ÷ ß Σ', Letters::plain( 'città × ÷ ß Σ', true ), 'capitals without the extension' );
$text = 'aè€😀b';
for ( $i = 0; $i <= strlen( $text ) + 1; $i++ ) {
	liberonda_forms_eq( Letters::cut( $text, $i ), Letters::plain_cut( $text, $i ), "cut at $i" );
}

$type = Fields::get( 'text' );
foreach ( array( '' => 'école McDonald', 'upper' => 'ÉCOLE MCDONALD', 'lower' => 'école mcdonald', 'title' => 'École McDonald' ) as $how => $wanted ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
	liberonda_forms_eq( $wanted, $type->parse( 'école McDonald', array( 'transform' => $how ) + $type->defaults() ), "text $how" );
}

// WordPress stands in for mb_substr and mb_strlen only. Constants of the extension stop PHP 8 as well.
$found = array();
$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( LIBERONDA_FORMS_PATH . 'includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $files as $file ) {
	$path = $file->getPathname();
	if ( 'php' !== $file->getExtension() || false !== strpos( $path, '/includes/lib/' ) ) {
		continue;
	}
	$code = php_strip_whitespace( $path );
	preg_match_all( '/\b(?:mb_(?!substr\b|strlen\b)[a-z_]+(?=\s*\()|MB_CASE_[A-Z_]+)/', $code, $all );
	foreach ( array_unique( $all[0] ) as $name ) {
		if ( ! preg_match( "/function_exists\\(\\s*'" . $name . "'/", $code ) ) {
			$found[] = basename( $path ) . " $name";
		}
	}
}
liberonda_forms_eq( array(), $found, 'nothing of mbstring is taken for granted' );
liberonda_forms_eq( 'È vero', Liberonda\Forms\Custom_Css::text( 'È vero' ), 'CSS keeps its letters' );
$long = Liberonda\Forms\Custom_Css::text( str_repeat( 'a', Liberonda\Forms\Custom_Css::MAX - 1 ) . 'è' );
liberonda_forms_eq( Liberonda\Forms\Custom_Css::MAX - 1, strlen( $long ), 'CSS is not cut inside a letter' );

liberonda_forms_done();
