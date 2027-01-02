<?php
/**
 * HTML templates, which a theme can replace.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Looks in the theme's "liberonda-forms" folder first, child theme before parent.
 */
class Templates {

	/**
	 * Fills a template and returns the HTML.
	 *
	 * @param string $name Template name without ".php".
	 * @param array  $data Values, available in the template as $data.
	 * @return string
	 */
	public static function render( string $name, array $data ): string {
		$file = self::locate( $name );
		/** Filters the file used for a template. */
		$file = (string) Submission::filtered( 'liberonda_forms_template', $file, $name, $data );
		if ( ! is_readable( $file ) ) {
			return '';
		}
		ob_start();
		// A template sees $data only.
		( static function ( $data, $liberonda_forms_file ) {
			include $liberonda_forms_file;
		} )( $data, $file );
		return trim( (string) ob_get_clean() );
	}

	/**
	 * Copies in the theme that are older than the plugin's template.
	 *
	 * @return array[] Each with name, file, version and current.
	 */
	public static function outdated(): array {
		$old = array();
		foreach ( (array) glob( LIBERONDA_FORMS_PATH . 'templates/*.php' ) as $own ) {
			$name = basename( $own, '.php' );
			$copy = locate_template( 'liberonda-forms/' . $name . '.php' );
			if ( ! $copy ) {
				continue;
			}
			$current = self::version( $own );
			$version = self::version( $copy );
			if ( $current && version_compare( $version ? $version : '0', $current, '<' ) ) {
				$old[] = array(
					'name'    => $name,
					'file'    => $copy,
					'version' => $version,
					'current' => $current,
				);
			}
		}
		return $old;
	}

	private static function locate( $name ) {
		$name  = sanitize_file_name( $name );
		$theme = locate_template( 'liberonda-forms/' . $name . '.php' );
		return $theme ? $theme : LIBERONDA_FORMS_PATH . 'templates/' . $name . '.php';
	}

	private static function version( $file ) {
		$data = get_file_data( $file, array( 'version' => '@version' ) );
		return trim( $data['version'] );
	}
}
