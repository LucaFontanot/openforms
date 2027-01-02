<?php
/**
 * The HTML an assistant writes.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * HTML of a form is shown beside its consents. With a style, a class of the theme or a tag left
 * open it can lie over them or turn their words into a link, so an assistant writes plain tags,
 * each one closed. A text that was there before stays as it is.
 *
 * @internal
 */
class Abilities_Markup {

	const TAGS = array( 'A', 'ABBR', 'B', 'BLOCKQUOTE', 'BR', 'CAPTION', 'CITE', 'CODE', 'COL', 'COLGROUP', 'DD', 'DEL', 'DIV', 'DL', 'DT', 'EM', 'FIGCAPTION', 'FIGURE', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'HR', 'I', 'IMG', 'INS', 'LI', 'MARK', 'OL', 'P', 'PRE', 'Q', 'S', 'SMALL', 'SPAN', 'STRONG', 'SUB', 'SUP', 'TABLE', 'TBODY', 'TD', 'TFOOT', 'TH', 'THEAD', 'TR', 'U', 'UL' );

	const ATTRIBUTES = array( 'href', 'title', 'alt', 'src', 'width', 'height', 'target', 'rel', 'lang', 'dir', 'colspan', 'rowspan', 'scope', 'start', 'value', 'cite', 'datetime', 'reversed', 'type' );

	/** Tags that have no end. */
	const ALONE = array( 'BR', 'COL', 'HR', 'IMG' );

	/**
	 * @param array $base  What the change starts from.
	 * @param array $after What would be saved.
	 * @return \WP_Error|null
	 */
	public static function refuse( array $base, array $after ) {
		$had = self::texts( $base );
		foreach ( array_diff( self::texts( $after ), $had ) as $path => $text ) {
			$wrong = self::wrong( $text );
			if ( '' !== $wrong ) {
				/* translators: %s: what was found in the HTML. */
				return Abilities_Guard::no( $path, sprintf( __( 'its HTML has %s: an assistant writes plain tags, each one closed, without style, class, id, data or aria attributes (the look is set by the design settings)', 'liberonda-forms' ), $wrong ) );
			}
		}
		return null;
	}

	/** Every text of a document, by the place it is in. */
	private static function texts( array $doc ) {
		foreach ( array( 'fields' => 'key', 'notifications' => 'id', 'confirmations' => 'id' ) as $part => $name ) {
			if ( isset( $doc[ $part ] ) ) {
				$doc[ $part ] = array_column( $doc[ $part ], null, $name );
			}
		}
		unset( $doc['translation_sources'] );
		// A formula writes "<" for "less than", and is never printed.
		foreach ( isset( $doc['fields'] ) ? $doc['fields'] : array() as $key => $field ) {
			unset( $doc['fields'][ $key ]['formula'] );
		}
		$out  = array();
		$walk = static function ( $value, $path ) use ( &$walk, &$out ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				foreach ( (array) $value as $key => $item ) {
					$walk( $item, '' === $path ? (string) $key : "$path.$key" );
				}
			} elseif ( is_string( $value ) && false !== strpos( $value, '<' ) ) {
				$out[ $path ] = $value;
			}
		};
		$walk( $doc, '' );
		return $out;
	}

	/** What makes a text more than plain HTML, or ''. */
	private static function wrong( $text ) {
		// As a visitor gets it: what is no tag is escaped, what is never allowed is gone.
		$tags = new \WP_HTML_Tag_Processor( Cleaner::rich( $text ) );
		$open = array();
		while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag = $tags->get_tag();
			if ( ! in_array( $tag, self::TAGS, true ) ) {
				return '<' . strtolower( $tag ) . '>';
			}
			if ( $tags->is_tag_closer() ) {
				if ( array_pop( $open ) !== $tag ) {
					return '</' . strtolower( $tag ) . '>';
				}
				continue;
			}
			$other = array_diff( (array) $tags->get_attribute_names_with_prefix( '' ), self::ATTRIBUTES );
			if ( $other ) {
				return '"' . reset( $other ) . '"';
			}
			if ( ! in_array( $tag, self::ALONE, true ) ) {
				$open[] = $tag;
			}
		}
		return $open ? '<' . strtolower( end( $open ) ) . '>' : '';
	}
}
