<?php
/**
 * Something to look at between the fields.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Texts, pictures and the like: they collect nothing and are in no message.
 */
abstract class Display extends Structure {

	/** Group in the panel. */
	public function group(): string {
		return 'display';
	}

	/** A web address, or nothing. */
	protected static function address( $url, array $kinds = array( 'http', 'https' ) ): string {
		return esc_url_raw( Schema::line( $url ), $kinds );
	}

	/** Where a text or picture stands. */
	protected static function side(): array {
		return array(
			'key'     => 'text_align',
			'type'    => 'select',
			'label'   => __( 'Position', 'liberonda-forms' ),
			'choices' => array(
				'start'  => __( 'Start', 'liberonda-forms' ),
				'center' => __( 'Centre', 'liberonda-forms' ),
				'end'    => __( 'End', 'liberonda-forms' ),
			),
			'default' => 'start',
			'group'   => 'look',
		);
	}

	/** A picture of the library. */
	protected static function picture( $id, $size, array $attributes ): string {
		return $id ? (string) wp_get_attachment_image( (int) $id, $size, false, $attributes + array( 'loading' => 'lazy' ) ) : '';
	}

	/** Cleans the pictures of the type. */
	protected static function ids( array $field, array $keys ): array {
		foreach ( $keys as $key ) {
			$field[ $key ] = isset( $field[ $key ] ) && is_scalar( $field[ $key ] ) ? absint( $field[ $key ] ) : 0;
		}

		return $field;
	}
}
