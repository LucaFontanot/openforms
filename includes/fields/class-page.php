<?php
/**
 * Start of a new page.
 *
 * @package OpenForms
 */

namespace OpenForms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Only a title, which is the label.
 */
class Page extends Structure {

	/** Type key. */
	public function type(): string {
		return 'page';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'New page', 'openforms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'page';
	}
}
