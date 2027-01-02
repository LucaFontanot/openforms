<?php
/**
 * The blocks an e-mail is made of: which there are, and what each may hold.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Kept in the document as notifications[].blocks. Mail_Render draws them.
 */
class Mail_Blocks {

	/** What can also stand in a column. */
	const INNER = array( 'heading', 'text', 'answers', 'button', 'image', 'divider', 'spacer', 'signature' );
	const TYPES = array( 'heading', 'text', 'answers', 'button', 'image', 'divider', 'spacer', 'signature', 'social', 'columns' );

	/** Most blocks of one e-mail, those in columns included. */
	const MAX = 80;

	/** Texts that can be translated; "html" is rich, the others are one line. */
	const TEXTS = array( 'text', 'html', 'label', 'alt', 'name', 'role', 'details' );

	/**
	 * A list of blocks, cleaned.
	 *
	 * @param mixed $items Blocks from anywhere.
	 * @return array[]
	 */
	public static function clean( $items ) {
		$ids  = array();
		$left = self::MAX;
		return self::some( $items, self::TYPES, $ids, $left );
	}

	private static function some( $items, array $types, array &$ids, &$left ) {
		$out = array();
		foreach ( array_filter( (array) $items, 'is_array' ) as $item ) {
			$type = Cleaner::at( $item, 'type' );
			if ( ! in_array( $type, $types, true ) || $left < 1 ) {
				continue;
			}
			--$left;
			$block = array(
				'id'   => Cleaner::id( Cleaner::at( $item, 'id' ), 'b', $ids ),
				'type' => $type,
			) + self::one( $type, $item );
			if ( 'columns' === $type ) {
				$columns         = array_slice( array_values( array_filter( (array) Cleaner::at( $item, 'columns', array() ), 'is_array' ) ), 0, 3 );
				$columns         = array_pad( $columns, 2, array() );
				$block['columns'] = array();
				foreach ( $columns as $column ) {
					$block['columns'][] = self::some( $column, self::INNER, $ids, $left );
				}
			}
			$out[] = $block;
		}
		return $out;
	}

	/**
	 * Rich text whose only style is the colour of its letters. WordPress lets "position" and the like
	 * pass, and a text could then lie over the rest of the page that shows it.
	 *
	 * @param mixed $value Text from anywhere.
	 * @return string
	 */
	public static function rich( $value ) {
		$only = static function () {
			return array( 'color' );
		};
		add_filter( 'safe_style_css', $only, PHP_INT_MAX );
		$text = Cleaner::rich( $value );
		remove_filter( 'safe_style_css', $only, PHP_INT_MAX );
		return $text;
	}

	private static function one( $type, array $item ) {
		$line   = static function ( $key ) use ( $item ) {
			return Cleaner::line( Cleaner::at( $item, $key ) );
		};
		$number = static function ( $key, $default, $min, $max ) use ( $item ) {
			$value = Cleaner::whole( Cleaner::at( $item, $key, $default ) );
			return min( $max, max( $min, null === $value ? $default : $value ) );
		};
		$align  = Cleaner::choice( Cleaner::at( $item, 'align' ), array( 'start', 'center', 'end' ) );
		$color  = Mail_Themes::color( Cleaner::at( $item, 'color' ) );
		switch ( $type ) {
			case 'heading':
				return array(
					'text'  => $line( 'text' ),
					'level' => $number( 'level', 1, 1, 3 ),
					'align' => $align,
					'color' => $color,
				);
			case 'text':
				return array(
					'html'  => self::rich( Cleaner::at( $item, 'html' ) ),
					'align' => $align,
					'size'  => Cleaner::choice( Cleaner::at( $item, 'size' ), array( 'normal', 'small', 'large' ) ),
				);
			case 'answers':
				return array(
					'layout' => Cleaner::choice( Cleaner::at( $item, 'layout' ), array( 'table', 'cards', 'plain' ) ),
					// None means all, in the order of the form.
					'fields' => array_values( array_unique( Cleaner::lines( Cleaner::at( $item, 'fields', array() ) ) ) ),
					'empty'  => rest_sanitize_boolean( Cleaner::at( $item, 'empty', false ) ),
				);
			case 'button':
				return array(
					'label' => $line( 'label' ),
					'url'   => Cleaner::url( Cleaner::at( $item, 'url' ) ),
					'align' => $align,
					'wide'  => rest_sanitize_boolean( Cleaner::at( $item, 'wide', false ) ),
					'style' => Cleaner::choice( Cleaner::at( $item, 'style' ), array( 'filled', 'outline' ) ),
					'color' => $color,
				);
			case 'image':
				return array(
					'image' => absint( Cleaner::at( $item, 'image', 0 ) ),
					'alt'   => $line( 'alt' ),
					'url'   => Cleaner::url( Cleaner::at( $item, 'url' ) ),
					'width' => $number( 'width', 100, 10, 100 ),
					'align' => $align,
				);
			case 'divider':
				return array(
					'style' => Cleaner::choice( Cleaner::at( $item, 'style' ), array( 'solid', 'dashed', 'thick' ) ),
					'color' => $color,
				);
			case 'spacer':
				return array( 'height' => $number( 'height', 24, 4, 120 ) );
			case 'signature':
				return array(
					'image'   => absint( Cleaner::at( $item, 'image', 0 ) ),
					'name'    => $line( 'name' ),
					'role'    => $line( 'role' ),
					'details' => $line( 'details' ),
				);
			case 'social':
				return array( 'align' => $align );
			case 'columns':
				return array( 'split' => Cleaner::choice( Cleaner::at( $item, 'split' ), array( 'equal', 'start', 'end' ) ) );
		}
		return array();
	}

	/**
	 * Every block, those in columns too.
	 *
	 * @param array $blocks Clean blocks.
	 * @return array[]
	 */
	public static function flat( array $blocks ) {
		$out = array();
		foreach ( $blocks as $block ) {
			$out[] = $block;
			foreach ( isset( $block['columns'] ) ? $block['columns'] : array() as $column ) {
				$out = array_merge( $out, self::flat( $column ) );
			}
		}
		return $out;
	}

	/**
	 * Texts to translate.
	 *
	 * @param array $blocks Clean blocks.
	 * @return array "{id}.{key}" => text.
	 */
	public static function texts( array $blocks ) {
		$out = array();
		foreach ( self::flat( $blocks ) as $block ) {
			foreach ( self::TEXTS as $key ) {
				if ( isset( $block[ $key ] ) && '' !== $block[ $key ] ) {
					$out[ $block['id'] . '.' . $key ] = $block[ $key ];
				}
			}
		}
		return $out;
	}

	/**
	 * The blocks with translated texts in place.
	 *
	 * @param array  $blocks Clean blocks.
	 * @param array  $paths  Path => text.
	 * @param string $prefix What comes before "{id}.{key}" in a path.
	 * @return array[]
	 */
	public static function localize( array $blocks, array $paths, $prefix ) {
		foreach ( $blocks as $i => $block ) {
			foreach ( self::TEXTS as $key ) {
				$path = $prefix . $block['id'] . '.' . $key;
				if ( isset( $block[ $key ], $paths[ $path ] ) ) {
					$blocks[ $i ][ $key ] = $paths[ $path ];
				}
			}
			foreach ( isset( $block['columns'] ) ? $block['columns'] : array() as $j => $column ) {
				$blocks[ $i ]['columns'][ $j ] = self::localize( $column, $paths, $prefix );
			}
		}
		return $blocks;
	}

	/**
	 * Every text and address of the blocks, for the checks that look for {tags}.
	 *
	 * @param array $blocks Clean blocks.
	 * @return string[]
	 */
	public static function words( array $blocks ) {
		$out = array_values( self::texts( $blocks ) );
		foreach ( self::flat( $blocks ) as $block ) {
			if ( ! empty( $block['url'] ) ) {
				$out[] = $block['url'];
			}
		}
		return $out;
	}

	/** Field keys the blocks name in their settings. */
	public static function keys( array $blocks ) {
		$out = array();
		foreach ( self::flat( $blocks ) as $block ) {
			$out = array_merge( $out, isset( $block['fields'] ) ? $block['fields'] : array() );
		}
		return $out;
	}
}
