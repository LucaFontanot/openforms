<?php
/**
 * A formula that cannot be read.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Carries where and why.
 */
class Formula_Error extends \Exception {

	/** @var array { code, at, what }. */
	public $details = array();
}
