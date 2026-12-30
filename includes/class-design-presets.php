<?php
/**
 * The ready looks.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Names and categories of the looks. What they are made of is in data/presets.php: only the
 * choices that differ, since every key without a value follows another one (see "from" in the
 * table of the tokens). A document keeps the id alone, so a look can be refined later.
 */
class Design_Presets {

	/** Id => name, description, category. */
	private static function names() {
		return array(
			'theme'      => array( __( 'Theme', 'openforms' ), __( 'Follows your theme', 'openforms' ), 'basic' ),
			'clean'      => array( __( 'Clean', 'openforms' ), __( 'Your theme, light and airy', 'openforms' ), 'basic' ),
			'soft'       => array( __( 'Soft', 'openforms' ), __( 'Your theme, round and filled', 'openforms' ), 'basic' ),
			'contrast'   => array( __( 'High contrast', 'openforms' ), __( 'Your theme, with stronger lines', 'openforms' ), 'basic' ),
			'minimal'    => array( __( 'Minimal', 'openforms' ), __( 'Black, white and quiet', 'openforms' ), 'simple' ),
			'underline'  => array( __( 'Underline', 'openforms' ), __( 'Only a line under each answer', 'openforms' ), 'simple' ),
			'filled'     => array( __( 'Filled', 'openforms' ), __( 'Grey boxes without borders', 'openforms' ), 'simple' ),
			'compact'    => array( __( 'Compact', 'openforms' ), __( 'Dense, for long forms', 'openforms' ), 'simple' ),
			'accessible' => array( __( 'Maximum contrast', 'openforms' ), __( 'Large, black on white, easiest to read', 'openforms' ), 'simple' ),
			'material'   => array( __( 'Material', 'openforms' ), __( 'Labels that move up, violet', 'openforms' ), 'modern' ),
			'floating'   => array( __( 'Floating', 'openforms' ), __( 'Labels that settle on the border', 'openforms' ), 'modern' ),
			'cloud'      => array( __( 'Cloud', 'openforms' ), __( 'White card, soft blue shadow', 'openforms' ), 'modern' ),
			'glass'      => array( __( 'Glass', 'openforms' ), __( 'Frosted boxes on a gradient', 'openforms' ), 'modern' ),
			'sunset'     => array( __( 'Sunset', 'openforms' ), __( 'Warm gradient button', 'openforms' ), 'modern' ),
			'corporate'  => array( __( 'Corporate', 'openforms' ), __( 'Navy, orderly and serious', 'openforms' ), 'business' ),
			'finance'    => array( __( 'Finance', 'openforms' ), __( 'Deep green and thin lines', 'openforms' ), 'business' ),
			'medical'    => array( __( 'Medical', 'openforms' ), __( 'Clear teal, calm and clean', 'openforms' ), 'business' ),
			'shop'       => array( __( 'Shop', 'openforms' ), __( 'Checkout style, strong button', 'openforms' ), 'business' ),
			'estate'     => array( __( 'Architect', 'openforms' ), __( 'Stone colours, square and spaced', 'openforms' ), 'business' ),
			'editorial'  => array( __( 'Editorial', 'openforms' ), __( 'Serif, like a printed page', 'openforms' ), 'elegant' ),
			'luxury'     => array( __( 'Luxury', 'openforms' ), __( 'Gold on black', 'openforms' ), 'elegant' ),
			'wedding'    => array( __( 'Invitation', 'openforms' ), __( 'Powder pink and thin serif', 'openforms' ), 'elegant' ),
			'nature'     => array( __( 'Nature', 'openforms' ), __( 'Sage, moss and cream', 'openforms' ), 'elegant' ),
			'playful'    => array( __( 'Playful', 'openforms' ), __( 'Round, bright and cheerful', 'openforms' ), 'bold' ),
			'brutalist'  => array( __( 'Brutalist', 'openforms' ), __( 'Thick lines and hard shadows', 'openforms' ), 'bold' ),
			'pastel'     => array( __( 'Pastel', 'openforms' ), __( 'Lavender and peach', 'openforms' ), 'bold' ),
			'retro'      => array( __( 'Retro', 'openforms' ), __( 'Cream, rust and slab letters', 'openforms' ), 'bold' ),
			'dark'       => array( __( 'Dark', 'openforms' ), __( 'Graphite with a blue accent', 'openforms' ), 'dark' ),
			'midnight'   => array( __( 'Midnight', 'openforms' ), __( 'Deep blue gradient', 'openforms' ), 'dark' ),
			'neon'       => array( __( 'Neon', 'openforms' ), __( 'Glowing lines on black', 'openforms' ), 'dark' ),
			'terminal'   => array( __( 'Terminal', 'openforms' ), __( 'Green on black, fixed-width letters', 'openforms' ), 'dark' ),
		);
	}

	/**
	 * Names of the categories, in the order of the gallery.
	 *
	 * @return array Id => name.
	 */
	public static function categories(): array {
		return array(
			'basic'    => __( 'From your theme', 'openforms' ),
			'simple'   => __( 'Simple', 'openforms' ),
			'modern'   => __( 'Modern', 'openforms' ),
			'business' => __( 'Business', 'openforms' ),
			'elegant'  => __( 'Elegant', 'openforms' ),
			'bold'     => _x( 'Bold', 'group of ready designs', 'openforms' ),
			'dark'     => __( 'Dark', 'openforms' ),
		);
	}

	/** Id => choices, from the file. */
	private static function data() {
		static $data = null;
		if ( null === $data ) {
			$data = require OPENFORMS_PATH . 'includes/data/presets.php';
		}
		return $data;
	}

	/**
	 * Every look for the gallery.
	 *
	 * @return array[] id, label, description, category, category_label, design, scheme (light or dark),
	 *                 other (the design in the other scheme), and fonts: Google
	 *                 families the look uses when they are installed, with its own letters otherwise.
	 */
	public static function all(): array {
		$out        = array();
		$categories = self::categories();
		foreach ( self::names() as $id => $name ) {
			$design = self::design( $id );
			$out[]  = array(
				'id'             => $id,
				'label'          => $name[0],
				'description'    => $name[1],
				'category'       => $name[2],
				'category_label' => $categories[ $name[2] ],
				'design'         => array( 'preset' => $id ) + $design,
				'other'          => $design ? array( 'preset' => $id ) + Design_Scheme::paint( $design, 'dark' === Design_Scheme::of( $design ) ? 'light' : 'dark' ) : array(),
				'scheme'         => $design ? Design_Scheme::of( $design ) : '',
				'fonts'          => class_exists( Fonts::class ) ? Fonts::named_in( $design ) : array(),
			);
		}
		return $out;
	}

	/**
	 * Whether there is a look with this id.
	 *
	 * @param string $id Id.
	 * @return bool
	 */
	public static function exists( $id ): bool {
		return in_array( $id, Design::OPEN_PRESETS, true ) || isset( self::data()[ $id ] );
	}

	/**
	 * The choices of a look; none for those that follow the theme.
	 *
	 * @param string $id Id.
	 * @return array
	 */
	public static function design( $id ): array {
		$data = self::data();
		return isset( $data[ $id ] ) ? $data[ $id ] : array();
	}
}
