<?php
/**
 * Tries a formula while it is written.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The panel sends the form as it is on the screen and some answers; the same code that counts
 * the messages answers. Nothing is stored.
 */
class Rest_Calculations {

	/** Add hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** Register the route. */
	public static function routes() {
		Rest::route( '/admin/formula', 'POST', array( self::class, 'attempt' ), 'liberonda_forms_manage_forms' );
	}

	/** POST admin/formula: { fields, key, values } => { error, at, issues, result, shown }. */
	public static function attempt( \WP_REST_Request $request ) {
		$fields = $request->get_param( 'fields' );
		$given  = $request->get_param( 'values' );
		$key    = $request->get_param( 'key' );
		$doc    = Schema::sanitize( array( 'fields' => is_array( $fields ) ? $fields : array() ) );
		$field  = null;
		$values = array();
		foreach ( $doc['fields'] as $i => $item ) {
			// Every answer counts here, also of a field that is shown only sometimes.
			$doc['fields'][ $i ]['logic'] = array();
			foreach ( array_keys( Repeater\Rows::fields( $item ) ) as $n ) {
				$doc['fields'][ $i ]['fields'][ $n ]['logic'] = array();
			}
			$type                         = Fields::get( $item['type'] );
			$name                         = $item['key'];
			$values[ $name ]              = '';
			if ( $name === $key && 'calculation' === $item['type'] ) {
				$field = $item;
			}
			if ( $type && $type->is_input() && ! Uploads::holds_files( $item ) && 'password' !== $item['type'] && is_array( $given ) && isset( $given[ $name ] ) ) {
				$item['lang']    = get_user_locale();
				$values[ $name ] = 'repeater' === $item['type'] && is_scalar( $given[ $name ] ) ? Repeater\Rows::sample( $given[ $name ] ) : $type->parse( $given[ $name ], $item );
			}
		}
		if ( ! $field ) {
			return Rest::error( 'liberonda_forms_not_found', __( 'Not found.', 'liberonda-forms' ), 404 );
		}
		$read   = Formula_Parser::read( $field['formula'] );
		$issues = array();
		foreach ( Calculations::issues( $doc ) as $issue ) {
			if ( $issue['field'] === $key && 'bad_formula' !== $issue['code'] ) {
				$issues[] = $issue['message'];
			}
		}
		$result = $read['error'] ? '' : (string) Calculations::resolve( $doc, $values )[0][ $key ];
		return array(
			'error'  => $read['error'] ? Formula_Parser::message( $read['error'] ) : '',
			'at'     => $read['error'] ? (int) $read['error']['at'] : -1,
			'issues' => $issues,
			'result' => $result,
			'shown'  => '' === $result ? '' : Fields::get( 'calculation' )->format( $result, $field, get_user_locale() ),
		);
	}
}
