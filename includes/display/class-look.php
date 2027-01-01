<?php
/**
 * The colours of a layer, from the design of its form.
 *
 * @package OpenForms
 */

namespace OpenForms\Display;

use OpenForms\Design;
use OpenForms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A form with a background of its own fills the layer. Any other one takes the colours of the
 * page, which the script reads when it opens.
 */
class Look {

	/**
	 * Class and style of the layer and of its buttons.
	 *
	 * @param array $doc Document.
	 * @return array class, style.
	 */
	public static function of( array $doc ): array {
		$design = Design::expand( Design::merge( (array) Settings::get( 'design' ), (array) $doc['design'] ) );
		$own    = false;
		foreach ( array( 'background', 'background_gradient', 'background_image' ) as $key ) {
			$own = $own || ! empty( $design[ $key ] );
		}
		$own   = $own || ( isset( $design['scheme'] ) && in_array( $design['scheme'], array( 'light', 'dark' ), true ) );
		$style = '';
		foreach ( array(
			'button' => array( 'button_background', 'accent' ),
			'words'  => array( 'button_text' ),
		) as $name => $keys ) {
			foreach ( $keys as $key ) {
				// The table of the design let the value in: a colour or a name of the palette.
				if ( ! empty( $design[ $key ] ) && is_string( $design[ $key ] ) ) {
					$style .= '--opf-l-' . $name . ':' . $design[ $key ] . ';';
					break;
				}
			}
		}
		if ( false !== strpos( $style, '--opf-l-button:#' ) && false === strpos( $style, '--opf-l-words' ) ) {
			preg_match( '/--opf-l-button:(#[0-9a-f]{6})/i', $style, $color );
			$style .= $color ? '--opf-l-words:' . Design::readable( $color[1] ) . ';' : '';
		}
		return array(
			'class' => $own ? 'opf-layer-own' : '',
			'style' => $style,
		);
	}
}
