<?php
/**
 * The words Liberonda Forms puts in a form by itself, and their translations written by the owner.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Names of the boxes of a field and error messages for which the owner wrote nothing. They are
 * translated by the plugin, so they are never missing; one form may still say them in its own way.
 * Such a translation has the mark of an empty original: once the owner writes that text, it is
 * to be checked, as any translation whose original changed.
 */
class Standard_Texts {

	/** Name given to the boxes, only to find their labels. */
	const PROBE = 'lbf-probe';

	/**
	 * Paths that may have a translation without an original in the document.
	 *
	 * @param array $doc Clean document.
	 * @return array Path => ''.
	 */
	public static function paths( array $doc ): array {
		$out = array();
		foreach ( Repeater\Rows::placed( $doc['fields'] ) as $prefix => $field ) {
			$type = Fields::get( $field['type'] );
			if ( ! $type || ! $type->is_input() || $type->silent( $field ) ) {
				continue;
			}
			foreach ( array_keys( $type->boxes() ) as $box ) {
				if ( empty( $field['part_labels'][ $box ] ) ) {
					$out[ $prefix . 'part_labels.' . $box ] = '';
				}
			}
			foreach ( array_merge( array( 'required' ), array_keys( $type->error_codes() ) ) as $code ) {
				if ( empty( $field['errors'][ $code ] ) ) {
					$out[ $prefix . 'error.' . $code ] = '';
				}
			}
		}
		return $out;
	}

	/**
	 * The standard words a visitor can meet in a form, in its language and in another.
	 *
	 * @param array  $doc    Clean document.
	 * @param string $locale Other language.
	 * @return array Path => { group, what, source, standard }.
	 */
	public static function of( array $doc, $locale ): array {
		$from  = self::words( $doc, $doc['language'] );
		$to    = self::words( $doc, $locale );
		$names = array();
		foreach ( Repeater\Rows::flat( $doc['fields'] ) as $field ) {
			$type = Fields::get( $field['type'] );
			if ( $type ) {
				$names[ $field['key'] ] = array( '' !== $field['label'] ? wp_strip_all_tags( $field['label'] ) : $type->name(), $type->error_codes() );
			}
		}
		$out = array();
		foreach ( array_intersect_key( $from, self::paths( $doc ) ) as $path => $source ) {
			// Of a field in the rows of a group the path names the group first.
			list( , $key, $kind, $code ) = explode( '.', preg_replace( '/^field\.[a-z0-9_]+\.fields\./', 'field.', $path ), 4 );
			if ( 'part_labels' === $kind ) {
				$what = __( 'Name of a box', 'liberonda-forms' );
			} else {
				$what = isset( $names[ $key ][1][ $code ] ) ? $names[ $key ][1][ $code ] : __( 'Message when left empty', 'liberonda-forms' );
			}
			$out[ $path ] = array(
				'group'    => $names[ $key ][0],
				'what'     => $what,
				'source'   => $source,
				'standard' => isset( $to[ $path ] ) ? $to[ $path ] : $source,
			);
		}
		return $out;
	}

	/** The words in one language: English where the plugin does not speak it. */
	private static function words( array $doc, $locale ) {
		$locale = in_array( $locale, Languages::built_in(), true ) ? $locale : 'en_US';
		return Languages::in(
			$locale,
			static function () use ( $doc, $locale ) {
				$out = array();
				foreach ( Repeater\Rows::placed( $doc['fields'] ) as $prefix => $field ) {
					$type = Fields::get( $field['type'] );
					if ( ! $type || ! $type->is_input() || $type->silent( $field ) ) {
						continue;
					}
					foreach ( self::boxes( $type, $field, $locale ) as $box => $name ) {
						$out[ $prefix . 'part_labels.' . $box ] = $name;
					}
					$asked    = $field['required'] || $field['logic'];
					$messages = Page_Data::messages( $type, array_merge( $field, array( 'errors' => array() ) ), $locale );
					foreach ( $messages as $code => $texts ) {
						if ( 'required' !== $code || $asked ) {
							$out[ $prefix . 'error.' . $code ] = implode( ' / ', $texts );
						}
					}
				}
				return $out;
			}
		);
	}

	/** The boxes a field shows with its settings, read from its own HTML: box => name. */
	private static function boxes( $type, array $field, $locale ) {
		if ( ! $type->boxes() ) {
			return array();
		}
		$field['part_labels'] = array();
		try {
			$html = $type->control(
				$field,
				'',
				array(
					'part_marks'    => false,
					'name'          => self::PROBE,
					'id'            => self::PROBE,
					'form'          => self::PROBE,
					'lang'          => $locale,
					'describedby'   => '',
					'invalid'       => false,
					'invalid_parts' => array(),
					'part_errors'   => array(),
					'required'      => false,
					'label'         => $field['label'],
				)
			);
		} catch ( \Throwable $e ) {
			return array();
		}
		preg_match_all( '/<label for="' . self::PROBE . '-([a-z0-9_]+)"[^>]*>([^<]*)</', $html, $found, PREG_SET_ORDER );
		$out = array();
		foreach ( $found as $one ) {
			$out[ $one[1] ] = html_entity_decode( $one[2], ENT_QUOTES, 'UTF-8' );
		}
		return array_intersect_key( $out, $type->boxes() );
	}
}
