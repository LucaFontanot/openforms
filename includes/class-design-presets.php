<?php
/**
 * The ready looks.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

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
			'theme'      => array( __( 'Theme', 'liberonda-forms' ), __( 'Follows your theme', 'liberonda-forms' ), 'basic' ),
			'clean'      => array( __( 'Clean', 'liberonda-forms' ), __( 'Your theme, light and airy', 'liberonda-forms' ), 'basic' ),
			'soft'       => array( __( 'Soft', 'liberonda-forms' ), __( 'Your theme, round and filled', 'liberonda-forms' ), 'basic' ),
			'contrast'   => array( __( 'High contrast', 'liberonda-forms' ), __( 'Your theme, with stronger lines', 'liberonda-forms' ), 'basic' ),
			'minimal'    => array( __( 'Minimal', 'liberonda-forms' ), __( 'Black, white and quiet', 'liberonda-forms' ), 'simple' ),
			'underline'  => array( __( 'Underline', 'liberonda-forms' ), __( 'Only a line under each answer', 'liberonda-forms' ), 'simple' ),
			'filled'     => array( __( 'Filled', 'liberonda-forms' ), __( 'Grey boxes without borders', 'liberonda-forms' ), 'simple' ),
			'compact'    => array( __( 'Compact', 'liberonda-forms' ), __( 'Dense, for long forms', 'liberonda-forms' ), 'simple' ),
			'accessible' => array( __( 'Maximum contrast', 'liberonda-forms' ), __( 'Large, black on white, easiest to read', 'liberonda-forms' ), 'simple' ),
			'material'   => array( __( 'Material', 'liberonda-forms' ), __( 'Labels that move up, violet', 'liberonda-forms' ), 'modern' ),
			'floating'   => array( __( 'Floating', 'liberonda-forms' ), __( 'Labels that settle on the border', 'liberonda-forms' ), 'modern' ),
			'cloud'      => array( __( 'Cloud', 'liberonda-forms' ), __( 'White card, soft blue shadow', 'liberonda-forms' ), 'modern' ),
			'glass'      => array( __( 'Glass', 'liberonda-forms' ), __( 'Frosted boxes on a gradient', 'liberonda-forms' ), 'modern' ),
			'sunset'     => array( __( 'Sunset', 'liberonda-forms' ), __( 'Warm gradient button', 'liberonda-forms' ), 'modern' ),
			'corporate'  => array( __( 'Corporate', 'liberonda-forms' ), __( 'Navy, orderly and serious', 'liberonda-forms' ), 'business' ),
			'finance'    => array( __( 'Finance', 'liberonda-forms' ), __( 'Deep green and thin lines', 'liberonda-forms' ), 'business' ),
			'medical'    => array( __( 'Medical', 'liberonda-forms' ), __( 'Clear teal, calm and clean', 'liberonda-forms' ), 'business' ),
			'shop'       => array( __( 'Shop', 'liberonda-forms' ), __( 'Checkout style, strong button', 'liberonda-forms' ), 'business' ),
			'estate'     => array( __( 'Architect', 'liberonda-forms' ), __( 'Stone colours, square and spaced', 'liberonda-forms' ), 'business' ),
			'editorial'  => array( __( 'Editorial', 'liberonda-forms' ), __( 'Serif, like a printed page', 'liberonda-forms' ), 'elegant' ),
			'luxury'     => array( __( 'Luxury', 'liberonda-forms' ), __( 'Gold on black', 'liberonda-forms' ), 'elegant' ),
			'wedding'    => array( __( 'Invitation', 'liberonda-forms' ), __( 'Powder pink and thin serif', 'liberonda-forms' ), 'elegant' ),
			'nature'     => array( __( 'Nature', 'liberonda-forms' ), __( 'Sage, moss and cream', 'liberonda-forms' ), 'elegant' ),
			'playful'    => array( __( 'Playful', 'liberonda-forms' ), __( 'Round, bright and cheerful', 'liberonda-forms' ), 'bold' ),
			'brutalist'  => array( __( 'Brutalist', 'liberonda-forms' ), __( 'Thick lines and hard shadows', 'liberonda-forms' ), 'bold' ),
			'pastel'     => array( __( 'Pastel', 'liberonda-forms' ), __( 'Lavender and peach', 'liberonda-forms' ), 'bold' ),
			'retro'      => array( __( 'Retro', 'liberonda-forms' ), __( 'Cream, rust and slab letters', 'liberonda-forms' ), 'bold' ),
			'dark'       => array( __( 'Dark', 'liberonda-forms' ), __( 'Graphite with a blue accent', 'liberonda-forms' ), 'dark' ),
			'midnight'   => array( __( 'Midnight', 'liberonda-forms' ), __( 'Deep blue gradient', 'liberonda-forms' ), 'dark' ),
			'neon'       => array( __( 'Neon', 'liberonda-forms' ), __( 'Glowing lines on black', 'liberonda-forms' ), 'dark' ),
			'terminal'   => array( __( 'Terminal', 'liberonda-forms' ), __( 'Green on black, fixed-width letters', 'liberonda-forms' ), 'dark' ),
		);
	}

	/**
	 * Names of the categories, in the order of the gallery.
	 *
	 * @return array Id => name.
	 */
	public static function categories(): array {
		return array(
			'basic'    => __( 'From your theme', 'liberonda-forms' ),
			'simple'   => __( 'Simple', 'liberonda-forms' ),
			'modern'   => __( 'Modern', 'liberonda-forms' ),
			'business' => __( 'Business', 'liberonda-forms' ),
			'elegant'  => __( 'Elegant', 'liberonda-forms' ),
			'bold'     => _x( 'Bold', 'group of ready designs', 'liberonda-forms' ),
			'dark'     => __( 'Dark', 'liberonda-forms' ),
		);
	}

	/** Id => choices, from the file. */
	private static function data() {
		static $data = null;
		if ( null === $data ) {
			$data = require LIBERONDA_FORMS_PATH . 'includes/data/presets.php';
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
