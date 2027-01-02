<?php
/**
 * Fonts: those every device has, and families of Google Fonts kept on the site.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * A visitor never contacts Google. When the owner chooses a family, the server asks for its files
 * once and serves them from uploads/liberonda-forms/fonts. Until then, or when that fails, the letters
 * of the device are used.
 */
class Fonts {

	const OPTION = 'liberonda_forms_fonts';
	const EVENT  = 'liberonda_forms_fonts_event';

	/** Alphabets that are kept. */
	const SUBSETS = array( 'latin', 'latin-ext', 'cyrillic', 'greek' );

	/** Weights that are kept, of those a family has. */
	const WEIGHTS = array( '300', '400', '500', '600', '700', '800', '900' );

	const MAX_FILE  = 1500000;
	const MAX_FILES = 40;

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'liberonda_forms_form_created', array( self::class, 'form_saved' ), 10, 2 );
		add_action( 'liberonda_forms_form_saved', array( self::class, 'form_saved' ), 10, 2 );
		add_action( 'update_option_liberonda_forms_settings', array( self::class, 'settings_saved' ), 10, 2 );
		add_action( self::EVENT, array( self::class, 'install_all' ) );
	}

	/** Routes of the panel. */
	public static function routes() {
		Rest::route( '/admin/fonts', 'GET', array( self::class, 'panel_data' ), 'liberonda_forms_manage_forms' );
		Rest::route( '/admin/fonts', 'POST', array( self::class, 'rest_install' ), 'liberonda_forms_manage_forms' );
		Rest::route( '/admin/fonts', 'DELETE', array( self::class, 'rest_remove' ), 'liberonda_forms_manage_forms' );
	}

	/** Family => kind, weights. */
	public static function catalogue(): array {
		static $list = null;
		if ( null === $list ) {
			$list = require LIBERONDA_FORMS_PATH . 'includes/data/fonts.php';
		}
		return $list;
	}

	/**
	 * Fonts that need no file: each list ends with one that is always there.
	 *
	 * @return array[] value (what the design stores), label, category.
	 */
	public static function system(): array {
		$rows = array(
			array( 'system-ui, sans-serif', __( 'Of the device', 'liberonda-forms' ), 'sans' ),
			array( "Roboto, 'Helvetica Neue', 'Arial Nova', 'Nimbus Sans', Arial, sans-serif", __( 'Plain', 'liberonda-forms' ), 'sans' ),
			array( "Seravek, 'Gill Sans Nova', Ubuntu, Calibri, 'DejaVu Sans', sans-serif", __( 'Humanist', 'liberonda-forms' ), 'sans' ),
			array( "Avenir, Montserrat, Corbel, 'URW Gothic', sans-serif", __( 'Geometric', 'liberonda-forms' ), 'sans' ),
			array( "Verdana, 'DejaVu Sans', sans-serif", __( 'Wide and clear', 'liberonda-forms' ), 'sans' ),
			array( "ui-rounded, 'Hiragino Maru Gothic ProN', Quicksand, 'Arial Rounded MT Bold', Calibri, sans-serif", __( 'Rounded', 'liberonda-forms' ), 'sans' ),
			array( "Charter, 'Bitstream Charter', 'Sitka Text', Cambria, serif", __( 'Book', 'liberonda-forms' ), 'serif' ),
			array( "'Iowan Old Style', 'Palatino Linotype', 'URW Palladio L', P052, serif", __( 'Old style', 'liberonda-forms' ), 'serif' ),
			array( "Didot, 'Bodoni MT', 'Noto Serif Display', 'URW Palladio L', P052, serif", __( 'Fashion', 'liberonda-forms' ), 'serif' ),
			array( "Rockwell, 'Rockwell Nova', 'Roboto Slab', 'DejaVu Serif', 'Sitka Small', serif", __( 'Slab', 'liberonda-forms' ), 'serif' ),
			array( "Georgia, 'Times New Roman', serif", __( 'Classic', 'liberonda-forms' ), 'serif' ),
			array( "ui-monospace, 'Cascadia Code', Menlo, Consolas, 'DejaVu Sans Mono', monospace", __( 'Fixed width', 'liberonda-forms' ), 'mono' ),
		);
		$out  = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'value'    => $row[0],
				'label'    => $row[1],
				'category' => $row[2],
			);
		}
		return $out;
	}

	/**
	 * What the panel offers.
	 *
	 * @return array system, google (family, category, weights, installed), failed (family => why).
	 */
	public static function panel_data(): array {
		$here   = self::installed();
		$google = array();
		foreach ( self::catalogue() as $family => $row ) {
			$google[] = array(
				'family'    => $family,
				'category'  => $row[0],
				'weights'   => explode( ' ', $row[1] ),
				'installed' => isset( $here[ $family ] ),
			);
		}
		$sheets = array();
		foreach ( array_keys( $here ) as $family ) {
			$sheets[ $family ] = self::sheet( $family );
		}
		return array(
			'system' => self::system(),
			'google' => $google,
			'sheets' => (object) $sheets,
			'failed' => (object) self::option( 'failed' ),
		);
	}

	private static function option( $part ) {
		$all = get_option( self::OPTION, array() );
		return isset( $all[ $part ] ) && is_array( $all[ $part ] ) ? $all[ $part ] : array();
	}

	private static function store( $family, $row, $failure ) {
		// Read again: another request may have added a family while this one was downloading.
		wp_cache_delete( self::OPTION, 'options' );
		$here   = self::option( 'installed' );
		$failed = self::option( 'failed' );
		unset( $here[ $family ], $failed[ $family ] );
		if ( $row ) {
			$here[ $family ] = $row;
		}
		if ( $failure ) {
			$failed[ $family ] = $failure;
		}
		update_option(
			self::OPTION,
			array(
				'installed' => $here,
				'failed'    => $failed,
			)
		);
	}

	/**
	 * Families kept on the site.
	 *
	 * @return array[] Family => slug, files, size, time.
	 */
	public static function installed(): array {
		return self::option( 'installed' );
	}

	/** Where the files are. */
	private static function folder() {
		$uploads = wp_upload_dir( null, false );
		return array(
			'path' => $uploads['basedir'] . '/liberonda-forms/fonts/',
			'url'  => set_url_scheme( $uploads['baseurl'] ) . '/liberonda-forms/fonts/',
		);
	}

	/** Address of the style sheet of a family that is here. */
	private static function sheet( $family ) {
		$here = self::installed();
		return isset( $here[ $family ] ) ? add_query_arg( 'ver', $here[ $family ]['time'], self::folder()['url'] . $here[ $family ]['slug'] . '.css' ) : '';
	}

	/** Names in a list of fonts, without quotes. */
	private static function names( $value ) {
		return array_map(
			static function ( $name ) {
				return trim( $name, " \t'\"" );
			},
			explode( ',', (string) $value )
		);
	}

	/** Values of a design that are fonts. */
	private static function values( array $design ) {
		$types = Design_Tokens::types();
		$out   = array();
		foreach ( $design as $key => $value ) {
			if ( isset( $types[ $key ] ) && 'font' === $types[ $key ] ) {
				$out[] = (string) $value;
			}
		}
		return array_unique( $out );
	}

	/**
	 * The families of the catalogue a design prefers.
	 *
	 * @param array $design Expanded design.
	 * @return string[]
	 */
	public static function named_in( array $design ): array {
		$out = array();
		foreach ( self::values( $design ) as $value ) {
			$first = self::names( $value )[0];
			if ( isset( self::catalogue()[ $first ] ) ) {
				$out[] = $first;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * A stored font as the value of font-family.
	 *
	 * @param string $value A family of the catalogue, a list of fonts or a variable.
	 * @return string
	 */
	public static function family( $value ): string {
		$list = self::catalogue();
		$name = trim( (string) $value, " '\"" );
		if ( ! isset( $list[ $name ] ) ) {
			return (string) $value;
		}
		$ends = array(
			'serif' => 'Georgia, serif',
			'mono'  => 'ui-monospace, monospace',
			'hand'  => 'cursive',
		);
		return "'" . $name . "', " . ( isset( $ends[ $list[ $name ][0] ] ) ? $ends[ $list[ $name ][0] ] : 'system-ui, sans-serif' );
	}

	/**
	 * Style sheets of the installed families that designs use.
	 *
	 * @param array ...$designs Expanded designs.
	 * @return string[] Slug => address.
	 */
	public static function sheets( array ...$designs ): array {
		$here = self::installed();
		$out  = array();
		foreach ( $here ? $designs : array() as $design ) {
			foreach ( self::values( $design ) as $value ) {
				// The first of a list that is here is the one that will show.
				$found = array_values( array_intersect( self::names( $value ), array_keys( $here ) ) );
				if ( $found ) {
					$out[ $here[ $found[0] ]['slug'] ] = self::sheet( $found[0] );
				}
			}
		}
		return $out;
	}

	/** A form was saved. */
	public static function form_saved( $id, $doc ) {
		$designs = array( isset( $doc['design'] ) ? (array) $doc['design'] : array() );
		foreach ( Repeater\Rows::flat( isset( $doc['fields'] ) ? (array) $doc['fields'] : array() ) as $field ) {
			$designs[] = isset( $field['style'] ) ? (array) $field['style'] : array();
		}
		self::ask( $designs );
	}

	/** The settings were saved. */
	public static function settings_saved( $old, $settings ) {
		self::ask( array( isset( $settings['design'] ) ? (array) $settings['design'] : array() ) );
	}

	/**
	 * Has the chosen families fetched in the background: only those chosen by name, never the
	 * suggestions of a ready look.
	 */
	private static function ask( array $designs ) {
		$want = array();
		foreach ( $designs as $design ) {
			foreach ( self::values( $design ) as $value ) {
				$name = trim( $value, " '\"" );
				if ( isset( self::catalogue()[ $name ] ) ) {
					$want[] = $name;
				}
			}
		}
		$want = array_values( array_diff( array_unique( $want ), array_keys( self::installed() ), self::failing() ) );
		if ( $want && ! wp_next_scheduled( self::EVENT, array( $want ) ) ) {
			wp_schedule_single_event( time(), self::EVENT, array( $want ) );
		}
	}

	/** Families that could not be fetched in the last hour: not asked again at every save. */
	private static function failing() {
		$out = array();
		foreach ( self::option( 'failed' ) as $family => $row ) {
			if ( $row['time'] > time() - HOUR_IN_SECONDS ) {
				$out[] = $family;
			}
		}
		return $out;
	}

	/**
	 * Fetches several families.
	 *
	 * @param string[] $families Names.
	 */
	public static function install_all( $families ) {
		foreach ( array_slice( (array) $families, 0, 5 ) as $family ) {
			self::install( (string) $family );
		}
	}

	/** POST admin/fonts. */
	public static function rest_install( $request ) {
		$family = $request->get_param( 'family' );
		$done   = self::install( is_string( $family ) ? $family : '' );
		return is_wp_error( $done ) ? $done : array(
			'family'    => $family,
			'installed' => true,
			'sheet'     => self::sheet( $family ),
		);
	}

	/** DELETE admin/fonts: one family, or with unused every one that nothing uses. */
	public static function rest_remove( $request ) {
		$family = $request->get_param( 'family' );
		$here   = array_keys( self::installed() );
		$list   = is_string( $family ) && '' !== $family ? array_intersect( $here, array( $family ) ) : ( $request->get_param( 'unused' ) ? $here : array() );
		$gone   = array();
		foreach ( $list as $name ) {
			if ( ! self::is_used( $name ) ) {
				self::remove( $name );
				$gone[] = $name;
			} elseif ( is_string( $family ) && '' !== $family ) {
				/* translators: %s: name of a font. */
				return Rest::error( 'liberonda_forms_in_use', sprintf( __( 'The font %s is used by a form or by the settings.', 'liberonda-forms' ), $name ), 409 );
			}
		}
		return array( 'removed' => $gone ) + self::panel_data();
	}

	/**
	 * Fetches a family and keeps it on the site.
	 *
	 * @param string $family Name in the catalogue.
	 * @return true|\WP_Error
	 */
	public static function install( $family ) {
		if ( ! isset( self::catalogue()[ $family ] ) ) {
			return Rest::error( 'liberonda_forms_unknown_font', __( 'This font is not in the list.', 'liberonda-forms' ), 404 );
		}
		if ( isset( self::installed()[ $family ] ) && is_readable( self::folder()['path'] . self::installed()[ $family ]['slug'] . '.css' ) ) {
			return true;
		}
		$done = Font_Files::fetch( $family, explode( ' ', self::catalogue()[ $family ][1] ), self::folder()['path'] );
		if ( is_wp_error( $done ) ) {
			self::store( $family, null, array( 'message' => $done->get_error_message(), 'time' => time() ) );
			return $done;
		}
		self::store( $family, $done + array( 'time' => time() ), null );
		return true;
	}

	/**
	 * Removes a family.
	 *
	 * @param string $family Name.
	 */
	public static function remove( $family ) {
		$here = self::installed();
		if ( isset( $here[ $family ] ) ) {
			$slug = $here[ $family ]['slug'];
			foreach ( array_merge( array( $slug . '.css' ), (array) $here[ $family ]['files'] ) as $file ) {
				// Only what this class wrote.
				if ( preg_match( '/^' . preg_quote( $slug, '/' ) . '[a-z0-9-]*\.(css|woff2)$/D', $file ) ) {
					wp_delete_file( self::folder()['path'] . $file );
				}
			}
			self::store( $family, null, null );
		}
	}

	/**
	 * Whether a form, a published version, a block or the settings name a family, or a ready look
	 * that prefers it.
	 *
	 * @param string $family Name.
	 * @return bool
	 */
	public static function is_used( $family ): bool {
		global $wpdb;
		$needles = array( $family );
		foreach ( Design_Presets::all() as $preset ) {
			if ( in_array( $family, $preset['fonts'], true ) ) {
				$needles[] = '"preset":"' . $preset['id'] . '"';
			}
		}
		$settings = (string) wp_json_encode( Settings::get( 'design' ) );
		foreach ( $needles as $needle ) {
			$like = '%' . $wpdb->esc_like( $needle ) . '%';
			if ( false !== strpos( $settings, $needle )
				|| $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE doc LIKE %s LIMIT 1', Install::table( 'forms' ), $like ) ) // phpcs:ignore WordPress.DB
				|| $wpdb->get_var( $wpdb->prepare( 'SELECT v.form_id FROM %i v JOIN %i f ON f.id = v.form_id AND f.version = v.version WHERE v.doc LIKE %s LIMIT 1', Install::table( 'versions' ), Install::table( 'forms' ), $like ) ) // phpcs:ignore WordPress.DB
				|| $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM %i WHERE post_type <> 'revision' AND post_content LIKE %s AND post_content LIKE %s LIMIT 1", $wpdb->posts, '%liberonda-forms%', $like ) ) // phpcs:ignore WordPress.DB
			) {
				return true;
			}
		}
		return false;
	}
}
