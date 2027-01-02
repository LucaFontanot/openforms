<?php
/**
 * Settings that several fields with one box share.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Text attached to the box, such as a unit, and answers that may be given only once.
 */
trait Affixed {

	/** The texts around the box. */
	protected static function affix_settings(): array {
		return array(
			array( 'key' => 'before_text', 'type' => 'text', 'label' => __( 'Text before the box', 'liberonda-forms' ), 'help' => __( 'Such as a unit or the start of an address.', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'look' ),
			array( 'key' => 'after_text', 'type' => 'text', 'label' => __( 'Text after the box', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'look' ),
		);
	}

	/** Whether two messages may hold the same answer. The check itself is in Unique. */
	protected static function unique_setting(): array {
		return array( 'key' => 'unique', 'type' => 'toggle', 'label' => __( 'Accept each answer once', 'liberonda-forms' ), 'help' => __( 'An entry is refused when another one already holds the same answer. Whoever fills in the form can find out that way what others wrote.', 'liberonda-forms' ), 'default' => false, 'group' => 'limits' );
	}

	/** The error a field with that setting can give. */
	protected static function unique_error(): array {
		return array( 'unique' => __( 'Message when the answer was already given', 'liberonda-forms' ) );
	}

	/**
	 * A control between its texts. They describe it to a screen reader too.
	 *
	 * @param string   $before  Text before, not escaped.
	 * @param string   $after   Text after, not escaped.
	 * @param array    $ctx     Context of control().
	 * @param callable $control Given the context, returns the HTML of the control.
	 */
	protected static function between( $before, $after, array $ctx, callable $control ): string {
		$html = array( 'before' => '', 'after' => '' );
		foreach ( array(
			'before' => (string) $before,
			'after'  => (string) $after,
		) as $side => $text ) {
			if ( '' === $text ) {
				continue;
			}
			$id                 = $ctx['id'] . '-' . $side;
			$ctx['describedby'] = trim( ( isset( $ctx['describedby'] ) ? $ctx['describedby'] : '' ) . ' ' . $id );
			$html[ $side ]      = '<span class="lbf-affix lbf-affix-' . $side . '" id="' . esc_attr( $id ) . '">' . esc_html( $text ) . '</span>';
		}

		return array_filter( $html ) ? '<span class="lbf-box lbf-affixed">' . $html['before'] . $control( $ctx ) . $html['after'] . '</span>' : $control( $ctx );
	}

	/**
	 * A control between the texts of its field.
	 *
	 * @param array    $field   Field.
	 * @param array    $ctx     Context.
	 * @param callable $control Given the context, returns the HTML of the control.
	 */
	protected static function affixed( array $field, array $ctx, callable $control ): string {
		return self::between( isset( $field['before_text'] ) ? $field['before_text'] : '', isset( $field['after_text'] ) ? $field['after_text'] : '', $ctx, $control );
	}
}
