<?php
/**
 * Designs saved by the owner, to give other forms the same look.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Kept in one option. A form that uses a saved design holds a copy: changing or deleting it later
 * changes no form.
 */
class Design_Library {

	const OPTION = 'liberonda_forms_saved_designs';
	const MOST   = 60;

	/** Register the routes. */
	public static function routes() {
		$may = array( Preview_Render::class, 'may_design' );
		Rest::route( '/admin/designs', 'POST', array( __CLASS__, 'add' ), $may );
		Rest::route( '/admin/designs/(?P<id>[a-z0-9]{8})', 'DELETE', array( __CLASS__, 'remove' ), $may );
	}

	/**
	 * Saved designs, newest first.
	 *
	 * @return array[] id, name, design.
	 */
	public static function all(): array {
		$out = array();
		foreach ( (array) get_option( self::OPTION, array() ) as $row ) {
			if ( is_array( $row ) && isset( $row['id'], $row['name'], $row['design'] ) ) {
				$out[] = array(
					'id'     => (string) $row['id'],
					'name'   => (string) $row['name'],
					'design' => (object) Design::sanitize( (array) $row['design'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * POST /admin/designs with "name" and "design". A design of the same name is replaced.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error saved: the whole list.
	 */
	public static function add( $request ) {
		$name   = sanitize_text_field( is_scalar( $request['name'] ) ? (string) $request['name'] : '' );
		$name   = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 60 ) : substr( $name, 0, 60 );
		$design = Design::sanitize( (array) $request['design'] );
		if ( '' === $name ) {
			return Rest::error( 'liberonda_forms_name', __( 'Give the design a name.', 'liberonda-forms' ) );
		}
		if ( ! $design ) {
			return Rest::error( 'liberonda_forms_design', __( 'There is nothing to save yet: change a colour or choose a style first.', 'liberonda-forms' ) );
		}
		$rows = array();
		foreach ( self::all() as $row ) {
			if ( $row['name'] !== $name ) {
				$row['design'] = (array) $row['design'];
				$rows[]        = $row;
			}
		}
		if ( count( $rows ) >= self::MOST ) {
			return Rest::error( 'liberonda_forms_full', __( 'There are too many saved designs. Delete one first.', 'liberonda-forms' ) );
		}
		array_unshift(
			$rows,
			array(
				'id'     => strtolower( wp_generate_password( 8, false ) ),
				'name'   => $name,
				'design' => $design,
			)
		);
		update_option( self::OPTION, $rows, false );
		return array( 'saved' => self::all() );
	}

	/**
	 * DELETE /admin/designs/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array saved: the whole list.
	 */
	public static function remove( $request ) {
		$rows = array();
		foreach ( self::all() as $row ) {
			if ( $row['id'] !== $request['id'] ) {
				$row['design'] = (array) $row['design'];
				$rows[]        = $row;
			}
		}
		update_option( self::OPTION, $rows, false );
		return array( 'saved' => self::all() );
	}
}
