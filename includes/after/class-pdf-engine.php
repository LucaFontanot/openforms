<?php
/**
 * Makes a PDF of safe HTML.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Languages;

defined( 'ABSPATH' ) || exit;

/**
 * mPDF, under a namespace of ours (includes/lib, built by tools/pdf-lib.mjs), without its ways to
 * open files and addresses.
 *
 * @internal
 */
class Pdf_Engine {

	/** Paper: width and height in millimetres, upright. */
	const PAPER = array(
		'A4'     => array( 210, 297 ),
		'A5'     => array( 148, 210 ),
		'Letter' => array( 215.9, 279.4 ),
		'Legal'  => array( 215.9, 355.6 ),
	);

	/** What the library needs of PHP and is missing. */
	public static function missing() {
		return array_values(
			array_filter(
				array( 'gd', 'mbstring' ),
				static function ( $name ) {
					return ! extension_loaded( $name );
				}
			)
		);
	}

	private static function load() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		spl_autoload_register(
			static function ( $name ) {
				if ( 0 !== strpos( $name, 'LiberondaFormsLib\\' ) ) {
					return;
				}
				$path = str_replace( '\\', '/', substr( $name, 18 ) );
				$path = 0 === strpos( $path, 'Mpdf/' ) ? 'Mpdf/src/' . substr( $path, 5 ) : $path;
				$file = LIBERONDA_FORMS_PATH . 'includes/lib/vendor-prefixed/' . $path . '.php';
				if ( is_file( $file ) ) {
					require $file;
				}
			}
		);
	}

	/** What the library remembers of the fonts is thrown away when the plugin brings new ones. */
	private static function fresh( $temp ) {
		$mark = $temp . '/fonts.txt';
		$now  = LIBERONDA_FORMS_VERSION . ' ' . (int) filemtime( LIBERONDA_FORMS_PATH . 'includes/lib/fonts' );
		// phpcs:disable WordPress.WP.AlternativeFunctions -- a small file of our own folder.
		if ( is_file( $mark ) && file_get_contents( $mark ) === $now ) {
			return;
		}
		foreach ( (array) glob( $temp . '/mpdf/ttfontdata/*' ) as $file ) {
			wp_delete_file( $file );
		}
		file_put_contents( $mark, $now );
		// phpcs:enable
	}

	/**
	 * The document.
	 *
	 * @param array $page { html, header, footer, title, lang, paper, landscape, margin, top, bottom, font, images }.
	 * @return string Bytes. Throws when the library cannot make it.
	 */
	public static function render( array $page ) {
		if ( self::missing() ) {
			throw new \RuntimeException( 'PHP extensions missing: ' . esc_html( implode( ', ', self::missing() ) ) );
		}
		$temp = Vault::dir( 'pdf' );
		if ( '' === $temp ) {
			throw new \RuntimeException( 'The folder for private files cannot be written.' );
		}
		self::fresh( $temp );
		self::load();
		wp_raise_memory_limit( 'admin' );
		// The library reads the whole document with regular expressions.
		$limit = ini_get( 'pcre.backtrack_limit' );
		ini_set( 'pcre.backtrack_limit', '10000000' ); // phpcs:ignore WordPress.PHP.IniSet
		$fonts = Pdf_Fonts::config();
		$size  = self::PAPER[ $page['paper'] ];
		$level = ob_get_level();
		ob_start();
		// The library reads odd fonts and markup with many notices: they say nothing to the owner.
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
		set_error_handler(
			static function ( $code, $message, $file = '' ) {
				return 0 === strpos( wp_normalize_path( $file ), wp_normalize_path( LIBERONDA_FORMS_PATH . 'includes/lib/' ) );
			}
		);
		try {
			$pdf = new \LiberondaFormsLib\Mpdf\Mpdf(
				array(
					'mode'              => 'utf-8',
					'format'            => $size,
					'orientation'       => $page['landscape'] ? 'L' : 'P',
					'margin_left'       => $page['margin'],
					'margin_right'      => $page['margin'],
					'margin_top'        => isset( $page['top'] ) ? $page['top'] : $page['margin'] + 6,
					'margin_bottom'     => isset( $page['bottom'] ) ? $page['bottom'] : $page['margin'] + 6,
					'margin_header'     => max( 5, $page['margin'] / 2 ),
					'margin_footer'     => max( 5, $page['margin'] / 2 ),
					'tempDir'           => $temp,
					'fontDir'           => $fonts['dirs'],
					'fontdata'          => $fonts['fonts'],
					'default_font'      => $page['font'],
					'default_font_size' => 10.5,
					'autoScriptToLang'  => true,
					'autoLangToFont'    => true,
					'autoVietnamese'    => false,
					'baseScript'        => 1,
					'languageToFont'    => new Pdf_Language( $page['lang'], array_keys( $fonts['fonts'] ) ),
					'backupSubsFont'    => array( 'notosans' ),
					'backupSIPFont'     => '',
					'useSubstitutions'  => true,
					'BMPonly'           => array_keys( $fonts['fonts'] ),
				),
				new \LiberondaFormsLib\Mpdf\Container\SimpleContainer(
					array(
						'assetFetcher' => new Pdf_Fetcher(),
						'httpClient'   => new Pdf_Fetcher(),
					)
				)
			);
			$pdf->showImageErrors = false; // phpcs:ignore WordPress.NamingConventions
			$pdf->SetTitle( $page['title'] );
			$pdf->SetCreator( 'Liberonda Forms' );
			if ( Languages::is_rtl( $page['lang'] ) ) {
				$pdf->SetDirectionality( 'rtl' );
			}
			foreach ( $page['images'] as $name => $bytes ) {
				$pdf->imageVars[ $name ] = $bytes; // phpcs:ignore WordPress.NamingConventions
			}
			$pdf->SetHTMLHeader( $page['header'] );
			$pdf->SetHTMLFooter( $page['footer'] );
			$pdf->WriteHTML( $page['html'] );
			return $pdf->Output( '', \LiberondaFormsLib\Mpdf\Output\Destination::STRING_RETURN );
		} finally {
			restore_error_handler();
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			ini_set( 'pcre.backtrack_limit', (string) $limit ); // phpcs:ignore WordPress.PHP.IniSet
		}
	}
}
