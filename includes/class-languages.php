<?php
/**
 * Languages of the site, whatever plugin provides them.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Languages.
 */
class Languages {

	const RTL = array( 'ar', 'ary', 'arq', 'azb', 'ckb', 'dv', 'fa', 'haz', 'he', 'ps', 'sd', 'skr', 'ug', 'ur', 'yi' );

	/**
	 * Adds the hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );
		add_action( 'rest_api_init', array( Rest_Translations::class, 'routes' ) );
		add_action( 'liberonda_translate_register_sources', array( Compat\Liberonda_Translate::class, 'register' ) );
	}

	/**
	 * Loads the translations shipped with the plugin.
	 */
	public static function load_textdomain() {
		load_plugin_textdomain( 'liberonda-forms', false, dirname( plugin_basename( LIBERONDA_FORMS_FILE ) ) . '/languages' );
	}

	/**
	 * Locales in which the texts of the plugin itself are not in English only: English, and those
	 * whose file WordPress can switch to. Nothing is asked to outside services.
	 *
	 * @return string[]
	 */
	public static function built_in(): array {
		$found = array();
		$files = array_merge(
			(array) glob( LIBERONDA_FORMS_PATH . 'languages/liberonda-forms-*' ),
			(array) glob( WP_LANG_DIR . '/plugins/liberonda-forms-*' )
		);
		foreach ( $files as $file ) {
			// Not the files of the scripts: liberonda-forms-{locale}-{handle}.json.
			if ( preg_match( '/^liberonda-forms-([A-Za-z0-9_]+)\.(?:mo|l10n\.php)$/D', basename( $file ), $m ) ) {
				$found[] = $m[1];
			}
		}
		// switch_to_locale() takes only the languages WordPress has.
		$found = array_intersect( $found, array_merge( array( get_locale() ), get_available_languages() ) );
		return array_values( array_unique( array_merge( array( 'en_US' ), $found ) ) );
	}

	/**
	 * The name of a language, never its bare code when it can be helped.
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public static function name( $locale ): string {
		$site = self::site();
		if ( isset( $site[ $locale ] ) ) {
			return $site[ $locale ];
		}
		$name = class_exists( 'Locale' ) ? (string) \Locale::getDisplayName( $locale, determine_locale() ) : '';
		return '' !== $name ? $name : (string) $locale;
	}

	/**
	 * Languages of the site.
	 *
	 * @return array Locale => name, the main one first.
	 */
	public static function site(): array {
		$list = array();
		foreach ( self::rows() as $row ) {
			$list[ $row['locale'] ] = $row['name'];
		}
		if ( ! $list ) {
			$locale          = get_locale();
			$name            = class_exists( 'Locale' ) ? (string) \Locale::getDisplayName( $locale, $locale ) : '';
			$list[ $locale ] = '' !== $name ? $name : $locale;
		}
		return $list;
	}

	/**
	 * Locale of the page being shown.
	 *
	 * @return string
	 */
	public static function current(): string {
		$code = '';
		if ( self::liberonda_translate() ) {
			$code = (string) \Liberonda\Translate\API::get_current_language();
		} elseif ( function_exists( 'pll_current_language' ) ) {
			$code = (string) pll_current_language( 'locale' );
		} elseif ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$code = (string) apply_filters( 'wpml_current_language', '' );
		}
		foreach ( self::rows() as $row ) {
			if ( $row['code'] === $code || $row['locale'] === $code ) {
				return $row['locale'];
			}
		}
		return determine_locale();
	}

	/**
	 * Best language of a form for a locale: the same, then the same tongue, then the main one.
	 *
	 * @param array  $doc    Form document.
	 * @param string $locale Wanted locale.
	 * @return string
	 */
	public static function pick( array $doc, $locale ): string {
		$main      = empty( $doc['language'] ) ? get_locale() : (string) $doc['language'];
		$languages = array_merge(
			array( $main ),
			empty( $doc['languages'] ) ? array() : array_values( (array) $doc['languages'] ),
			// A translator adds translations, not languages to the form.
			empty( $doc['translations'] ) ? array() : array_keys( array_filter( (array) $doc['translations'] ) )
		);
		if ( in_array( $locale, $languages, true ) ) {
			return $locale;
		}
		$tongue = strtok( (string) $locale, '_' );
		foreach ( $languages as $language ) {
			if ( strtok( $language, '_' ) === $tongue ) {
				return $language;
			}
		}
		return $main;
	}

	/**
	 * Whether a locale is written from right to left.
	 *
	 * @param string $locale Locale.
	 * @return bool
	 */
	public static function is_rtl( $locale ): bool {
		return in_array( strtok( (string) $locale, '_-' ), self::RTL, true );
	}

	/**
	 * Runs code in a locale and always goes back.
	 *
	 * @param string   $locale   Locale.
	 * @param callable $callback Code.
	 * @return mixed What the code returns.
	 */
	public static function in( $locale, callable $callback ) {
		$switched = $locale && switch_to_locale( $locale );
		try {
			return call_user_func( $callback );
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * The language code of a locale, as the multilingual plugin names it.
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public static function code( $locale ): string {
		foreach ( self::rows() as $row ) {
			if ( $row['locale'] === $locale ) {
				return $row['code'];
			}
		}
		return strtolower( (string) strtok( (string) $locale, '_' ) );
	}

	/**
	 * The locale of a language code.
	 *
	 * @param string $code Code.
	 * @param array  $doc  Form document, to find the locale when the site does not say it.
	 * @return string The code itself when nothing says more.
	 */
	public static function locale( $code, array $doc = array() ): string {
		foreach ( self::rows() as $row ) {
			if ( $row['code'] === $code ) {
				return $row['locale'];
			}
		}
		$known = array_merge( isset( $doc['languages'] ) ? (array) $doc['languages'] : array(), isset( $doc['translations'] ) ? array_keys( (array) $doc['translations'] ) : array() );
		foreach ( $known as $locale ) {
			if ( strtolower( (string) strtok( (string) $locale, '_' ) ) === $code ) {
				return (string) $locale;
			}
		}
		return (string) $code;
	}

	/** Whether Liberonda Translate is there and ready; only its public API is used. */
	private static function liberonda_translate() {
		return did_action( 'liberonda_translate_loaded' ) && is_callable( array( 'Liberonda\\Translate\\API', 'get_languages' ) );
	}

	/**
	 * Languages of the active multilingual plugin.
	 *
	 * @return array[] Each with code, locale and name.
	 */
	private static function rows() {
		$rows = array();
		if ( self::liberonda_translate() ) {
			foreach ( (array) \Liberonda\Translate\API::get_languages() as $code => $row ) {
				$rows[] = array(
					'code'   => (string) $code,
					'locale' => $row['locale'],
					'name'   => $row['name'],
				);
			}
		} elseif ( function_exists( 'pll_languages_list' ) ) {
			$locales = pll_languages_list( array( 'fields' => 'locale' ) );
			$names   = pll_languages_list( array( 'fields' => 'name' ) );
			foreach ( $locales as $i => $locale ) {
				$rows[] = array(
					'code'   => $locale,
					'locale' => $locale,
					'name'   => isset( $names[ $i ] ) ? $names[ $i ] : $locale,
				);
			}
		} elseif ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			foreach ( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) as $code => $row ) {
				if ( ! empty( $row['default_locale'] ) ) {
					$rows[] = array(
						'code'   => (string) $code,
						'locale' => $row['default_locale'],
						'name'   => isset( $row['native_name'] ) ? $row['native_name'] : $row['default_locale'],
					);
				}
			}
		}
		return $rows;
	}
}
