<?php
/**
 * A number of its own for each message.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * "ORD-2026-00042": given once, when the message is saved. Visitors read it in the
 * confirmation and in their copy.
 */
class Serial extends Input {

	/** Type key. */
	public function type(): string {
		return 'serial';
	}

	/** Name shown in the panel. */
	public function name(): string {
		return __( 'Progressive number', 'liberonda-forms' );
	}

	/** Group in the panel. */
	public function group(): string {
		return 'data';
	}

	/** The site gives it. */
	public function prefillable(): bool {
		return false;
	}

	/**
	 * It is not there before the message is saved.
	 *
	 * @param array $field Field.
	 */
	public function silent( array $field ): bool {
		return true;
	}

	/** Extra settings. */
	public function settings(): array {
		return array(
			array( 'key' => 'prefix', 'type' => 'text', 'label' => __( 'Before the number', 'liberonda-forms' ), 'help' => __( '{year} and {month} are replaced: ORD-{year}- gives ORD-2026-00042.', 'liberonda-forms' ), 'default' => '', 'group' => 'format' ),
			array( 'key' => 'suffix', 'type' => 'text', 'label' => __( 'After the number', 'liberonda-forms' ), 'default' => '', 'group' => 'format' ),
			array( 'key' => 'padding', 'type' => 'number', 'label' => __( 'At least this many figures', 'liberonda-forms' ), 'default' => 5, 'min' => 1, 'max' => 12, 'group' => 'format' ),
			array( 'key' => 'start_at', 'type' => 'number', 'label' => __( 'First number', 'liberonda-forms' ), 'help' => __( 'Raise it to go on from a larger number. A number already given is never used again.', 'liberonda-forms' ), 'default' => 1, 'min' => 1, 'group' => 'format' ),
		);
	}

	/**
	 * Nobody writes it by hand.
	 *
	 * @param mixed $value New value.
	 * @param mixed $old   Stored value.
	 */
	public function revised( $value, $old ) {
		return $old;
	}

	/**
	 * What is posted for it counts for nothing.
	 *
	 * @param mixed $raw   Raw POST value.
	 * @param array $field Field.
	 */
	public function parse( $raw, array $field ) {
		return '';
	}

	/**
	 * Nothing to check.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @param array $ctx   Context.
	 */
	public function validate( $value, array $field, array $ctx ): array {
		return array();
	}

	/**
	 * Nothing on the page.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @param array $ctx   Context.
	 */
	public function control( array $field, $value, array $ctx ): string {
		return '';
	}

	/**
	 * The next number of a field. The database counts, so two messages at once get two numbers.
	 *
	 * @param int   $form_id Form.
	 * @param array $field   Field.
	 * @return string
	 */
	public function next( $form_id, array $field ): string {
		global $wpdb;
		$name  = 'liberonda_forms_serial_' . (int) $form_id . '_' . $field['id'];
		$start = max( 1, (int) $this->number_setting( $field, 'start_at', 1 ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a cached counter would give a number twice.
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, '0', 'no')", $wpdb->options, $name ) );
		$done = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = LAST_INSERT_ID( GREATEST( CAST( option_value AS UNSIGNED ) + 1, %d ) ) WHERE option_name = %s', $wpdb->options, $start, $name ) );
		$n    = $done ? (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ) : 0;
		// phpcs:enable
		if ( ! $n ) {
			throw new \RuntimeException( 'Liberonda Forms: no progressive number' );
		}
		$fill = array(
			'{year}'  => wp_date( 'Y' ),
			'{month}' => wp_date( 'm' ),
		);

		return strtr( $field['prefix'], $fill ) . str_pad( (string) $n, max( 1, min( 12, (int) $this->number_setting( $field, 'padding', 5 ) ) ), '0', STR_PAD_LEFT ) . strtr( $field['suffix'], $fill );
	}
}
