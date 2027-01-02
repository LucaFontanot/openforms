<?php
/**
 * Elementor widgets, loaded only when Elementor asks for them.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Compat;

use Liberonda\Forms\Assets;

defined( 'ABSPATH' ) || exit;

/**
 * One widget for a whole form, one for a part.
 */
class Elementor {

	/** Add hooks. The hook never runs without Elementor. */
	public static function init() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register' ) );
		add_action( 'elementor/preview/enqueue_styles', array( Assets::class, 'every_style' ) );
	}

	/**
	 * Register the widgets.
	 *
	 * @param \Elementor\Widgets_Manager $widgets Widgets manager.
	 */
	public static function register( $widgets ) {
		$widgets->register( new Elementor_Form() );
		$widgets->register( new Elementor_Part() );
	}
}
