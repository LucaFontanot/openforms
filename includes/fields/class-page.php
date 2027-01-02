<?php
/**
 * Start of a new page.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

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
		return __( 'New page', 'liberonda-forms' );
	}

	/** Icon name. */
	public function icon(): string {
		return 'page';
	}
}
