<?php
/**
 * On which pages a form opens.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Display;

defined( 'ABSPATH' ) || exit;

/**
 * Asked while the page is made: the answer is the same for everybody who sees that address, so a
 * cached page stays right. What differs from one visitor to another is left to the script.
 */
class Places {

	/**
	 * Whether this page is one of them.
	 *
	 * @param array $where Clean group "where".
	 */
	public static function here( array $where ): bool {
		if ( 'links' === $where['pages'] || is_feed() || is_embed() || is_customize_preview() ) {
			return false;
		}
		if ( self::any( $where['not'] ) ) {
			return false;
		}
		return 'all' === $where['pages'] || self::any( $where['only'] );
	}

	/** Whether a row at least names something. */
	public static function complete( array $rows ): bool {
		foreach ( $rows as $row ) {
			if ( 'front' === $row['kind'] || '' !== $row['value'] ) {
				return true;
			}
		}
		return false;
	}

	private static function any( array $rows ) {
		foreach ( $rows as $row ) {
			if ( self::matches( $row['kind'], $row['value'] ) ) {
				return true;
			}
		}
		return false;
	}

	private static function matches( $kind, $value ) {
		if ( 'front' === $kind ) {
			return is_front_page();
		}
		if ( '' === $value ) {
			return false;
		}
		switch ( $kind ) {
			case 'post':
				return ( is_singular() || is_home() ) && (int) get_queried_object_id() === (int) $value;
			case 'type':
				return is_singular( $value ) || is_post_type_archive( $value ) || ( 'post' === $value && is_home() );
			case 'term':
				return self::term( (int) $value );
			default:
				return self::address( $value, isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
		}
	}

	/** The page of a category, tag or other term, and the posts that have it. */
	private static function term( $id ) {
		$term = get_term( $id );
		if ( ! $term instanceof \WP_Term ) {
			return false;
		}
		if ( is_singular() ) {
			return has_term( $id, $term->taxonomy, get_queried_object_id() );
		}
		return ( is_category() || is_tag() || is_tax() ) && get_queried_object_id() === $id;
	}

	/**
	 * Whether an address has a shape, in which * stands for anything. Only the path counts: what
	 * comes after "?" is not part of the address for a page cache.
	 *
	 * @param string $shape   "/shop/*", or a whole address of the site.
	 * @param string $address Address asked for.
	 */
	public static function address( $shape, $address ): bool {
		$path  = static function ( $text ) {
			$text = (string) wp_parse_url( $text, PHP_URL_PATH );
			return '/' . trim( rawurldecode( $text ), '/' );
		};
		$shape = $path( preg_match( '#^https?://#i', $shape ) ? $shape : '/' . ltrim( $shape, '/' ) );
		$rule  = str_replace( '\*', '.*', preg_quote( $shape, '#' ) );
		// "/shop/*" is the shop too.
		$rule = preg_replace( '#/\.\*$#D', '(/.*)?', $rule );
		return 1 === preg_match( '#^' . $rule . '$#iuD', $path( $address ) );
	}
}
