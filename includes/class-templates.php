<?php
/**
 * HTML templates, which a theme can replace.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Looks in the theme's "openforms" folder first, child theme before parent.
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
		$file = (string) Submission::filtered( 'openforms_template', $file, $name, $data );
		if ( ! is_readable( $file ) ) {
			return '';
		}
		ob_start();
		// A template sees $data only.
		( static function ( $data, $opf_file ) {
			include $opf_file;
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
		foreach ( (array) glob( OPENFORMS_PATH . 'templates/*.php' ) as $own ) {
			$name = basename( $own, '.php' );
			$copy = locate_template( 'openforms/' . $name . '.php' );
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
		$theme = locate_template( 'openforms/' . $name . '.php' );
		return $theme ? $theme : OPENFORMS_PATH . 'templates/' . $name . '.php';
	}

	private static function version( $file ) {
		$data = get_file_data( $file, array( 'version' => '@version' ) );
		return trim( $data['version'] );
	}
}
