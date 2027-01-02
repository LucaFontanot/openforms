<?php
/**
 * Choices that come from the site instead of being written one by one.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Fields;

use Liberonda\Forms\Countries;
use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Asked again each time a form is shown and each time an answer is checked, so a page that was
 * published or deleted is offered or not. Only what every visitor may see is ever listed.
 */
class Option_Sources {

	/** The most choices of a list. */
	const MOST = 500;

	/** Results of this request. */
	private static $found = array();

	/** Settings of every field with choices. */
	public static function settings(): array {
		$from = array(
			''          => __( 'Written here', 'liberonda-forms' ),
			'list'      => __( 'A pasted list', 'liberonda-forms' ),
			'posts'     => __( 'Pages, posts or other contents', 'liberonda-forms' ),
			'terms'     => __( 'Categories, tags or other terms', 'liberonda-forms' ),
			'users'     => __( 'People of the site, by role', 'liberonda-forms' ),
			'countries' => __( 'Countries', 'liberonda-forms' ),
		);
		if ( self::shop() ) {
			$from['products'] = __( 'Products of WooCommerce', 'liberonda-forms' );
		}

		return array(
			array( 'key' => 'choices_from', 'type' => 'select', 'label' => __( 'Where the choices come from', 'liberonda-forms' ), 'choices' => $from, 'default' => '', 'group' => 'choices' ),
			array( 'key' => 'source_list', 'type' => 'textarea', 'label' => __( 'Choices, one in each line', 'liberonda-forms' ), 'help' => __( 'To store something shorter than the text, write it first: IT | Italy', 'liberonda-forms' ), 'default' => '', 'translate' => true, 'group' => 'choices', 'show_if' => array( 'choices_from' => 'list' ) ),
			array( 'key' => 'source_type', 'type' => 'select', 'label' => __( 'Kind of content', 'liberonda-forms' ), 'choices' => self::types(), 'default' => 'page', 'group' => 'choices', 'show_if' => array( 'choices_from' => 'posts' ) ),
			array( 'key' => 'source_taxonomy', 'type' => 'select', 'label' => __( 'Kind of term', 'liberonda-forms' ), 'choices' => self::taxonomies(), 'default' => 'category', 'group' => 'choices', 'show_if' => array( 'choices_from' => 'terms' ) ),
			array( 'key' => 'source_role', 'type' => 'select', 'label' => __( 'Role', 'liberonda-forms' ), 'help' => __( 'Every visitor of the form reads the public names of these people.', 'liberonda-forms' ), 'choices' => self::roles(), 'default' => '', 'group' => 'choices', 'show_if' => array( 'choices_from' => 'users' ) ),
			array(
				'key'     => 'source_order',
				'type'    => 'select',
				'label'   => __( 'Order of the choices', 'liberonda-forms' ),
				'choices' => array(
					'name'   => __( 'Alphabetical', 'liberonda-forms' ),
					'newest' => __( 'Newest first', 'liberonda-forms' ),
					'menu'   => __( 'As ordered in the site', 'liberonda-forms' ),
				),
				'default' => 'name',
				'group'   => 'choices',
				'show_if' => array( 'choices_from' => array( 'posts', 'terms', 'users', 'products' ) ),
			),
			array(
				'key'     => 'source_value',
				'type'    => 'select',
				'label'   => __( 'What is stored', 'liberonda-forms' ),
				'choices' => array(
					'name' => __( 'The name', 'liberonda-forms' ),
					'id'   => __( 'The number (ID)', 'liberonda-forms' ),
				),
				'default' => 'name',
				'group'   => 'choices',
				'show_if' => array( 'choices_from' => array( 'posts', 'terms', 'users', 'products' ) ),
			),
		);
	}

	/**
	 * Keeps a kind that is not there now: its plugin may be switched off for a moment.
	 *
	 * @param array $field Field, clean.
	 */
	public static function sanitize( array $field ): array {
		if ( isset( $field['source_list'] ) ) {
			$field['source_list'] = implode( "\n", array_slice( array_filter( array_map( array( Schema::class, 'line' ), explode( "\n", (string) $field['source_list'] ) ), 'strlen' ), 0, self::MOST ) );
		}

		return $field;
	}

	private static function shop(): bool {
		return class_exists( 'WooCommerce', false ) && post_type_exists( 'product' );
	}

	/** Kinds of content everybody can see: name => label. */
	private static function types(): array {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $type ) {
			if ( 'attachment' !== $name ) {
				$out[ $name ] = $type->labels->name;
			}
		}

		return $out + array( 'page' => __( 'Pages', 'liberonda-forms' ) );
	}

	private static function taxonomies(): array {
		$out = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $name => $taxonomy ) {
			$out[ $name ] = $taxonomy->labels->name;
		}

		return $out + array( 'category' => __( 'Categories', 'liberonda-forms' ) );
	}

	private static function roles(): array {
		$out = array( '' => __( 'Choose a role', 'liberonda-forms' ) );
		foreach ( wp_roles()->get_names() as $role => $name ) {
			$out[ $role ] = translate_user_role( $name );
		}

		return $out;
	}

	/**
	 * The choices of a field.
	 *
	 * @param array $field Field with "choices_from".
	 * @return array[] value and label.
	 */
	public static function options( array $field ): array {
		$from = isset( $field['choices_from'] ) ? (string) $field['choices_from'] : '';
		$key  = md5( (string) wp_json_encode( array( determine_locale(), array_intersect_key( $field, array_flip( array( 'choices_from', 'source_list', 'source_type', 'source_taxonomy', 'source_role', 'source_order', 'source_value' ) ) ) ) ) );
		if ( ! isset( self::$found[ $key ] ) ) {
			$method                = array( self::class, 'from_' . $from );
			$list                  = in_array( $from, array( 'list', 'posts', 'terms', 'users', 'countries', 'products' ), true ) ? call_user_func( $method, $field ) : array();
			self::$found[ $key ] = array_values( $list );
		}

		/**
		 * The choices that come from the site.
		 *
		 * @param array[] $options Each with value and label, and perhaps description, icon or image.
		 * @param array   $field   Field.
		 */
		$options = \Liberonda\Forms\Submission::filtered( 'liberonda_forms_field_options', self::$found[ $key ], $field );

		return is_array( $options ) ? array_values( array_filter( $options, array( self::class, 'usable' ) ) ) : self::$found[ $key ];
	}

	private static function usable( $option ): bool {
		return is_array( $option ) && isset( $option['value'] ) && is_scalar( $option['value'] );
	}

	/** Forgets what was read, for the tests and for whoever changes contents and shows a form at once. */
	public static function forget() {
		self::$found = array();
	}

	/** One option: two with the same name are told apart by their number. */
	private static function add( array &$out, array $field, $id, $name, array $more = array() ) {
		$name = Schema::line( wp_specialchars_decode( wp_strip_all_tags( (string) $name ), ENT_QUOTES ) );
		if ( '' === $name ) {
			return;
		}
		$value = isset( $field['source_value'] ) && 'id' === $field['source_value'] ? (string) $id : $name;
		if ( isset( $out[ $value ] ) ) {
			$name .= ' (' . $id . ')';
			$value = $name;
		}
		$out[ $value ] = array(
			'value' => (string) $value,
			'label' => $name,
		) + array_filter( $more );
	}

	// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- one shape for all.

	private static function from_list( array $field ): array {
		$out = array();
		foreach ( explode( "\n", isset( $field['source_list'] ) ? (string) $field['source_list'] : '' ) as $line ) {
			$pair  = array_map( 'trim', explode( '|', $line, 2 ) );
			$value = $pair[0];
			$label = isset( $pair[1] ) && '' !== $pair[1] ? $pair[1] : $value;
			if ( '' !== $value ) {
				$out[ $value ] = compact( 'value', 'label' );
			}
		}

		return $out;
	}

	private static function from_countries( array $field ): array {
		$out = array();
		foreach ( Countries::all( determine_locale() ) as $code => $name ) {
			$out[] = array(
				'value' => $code,
				'label' => $name,
			);
		}

		return $out;
	}

	private static function from_posts( array $field, $type = '' ): array {
		$type = '' !== $type ? $type : ( isset( $field['source_type'] ) ? $field['source_type'] : 'page' );
		if ( ! is_post_type_viewable( $type ) ) {
			return array();
		}
		$orders = array(
			'newest' => array( 'date' => 'DESC' ),
			'menu'   => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
		);
		$order  = isset( $field['source_order'], $orders[ $field['source_order'] ] ) ? $orders[ $field['source_order'] ] : array( 'title' => 'ASC' );
		$posts  = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'publish',
				'has_password'     => false,
				'numberposts'      => self::MOST,
				'orderby'          => $order,
				// So that a translation plugin gives those of the language of the page.
				'suppress_filters' => false,
				'no_found_rows'    => true,
			)
		);
		$out = array();
		foreach ( $posts as $post ) {
			self::add( $out, $field, $post->ID, get_the_title( $post ), 'product' === $type ? array( 'image' => (int) get_post_thumbnail_id( $post ) ) : array() );
		}

		return $out;
	}

	private static function from_products( array $field ): array {
		return self::shop() ? self::from_posts( $field, 'product' ) : array();
	}

	private static function from_terms( array $field ): array {
		$taxonomy = isset( $field['source_taxonomy'] ) ? $field['source_taxonomy'] : 'category';
		if ( ! is_taxonomy_viewable( $taxonomy ) ) {
			return array();
		}
		$newest = isset( $field['source_order'] ) && 'newest' === $field['source_order'];
		$terms  = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'number'     => self::MOST,
				'orderby'    => $newest ? 'id' : ( isset( $field['source_order'] ) && 'menu' === $field['source_order'] ? 'term_order' : 'name' ),
				'order'      => $newest ? 'DESC' : 'ASC',
			)
		);
		$out = array();
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			self::add( $out, $field, $term->term_id, $term->name );
		}

		return $out;
	}

	private static function from_users( array $field ): array {
		if ( empty( $field['source_role'] ) ) {
			return array();
		}
		$newest = isset( $field['source_order'] ) && 'newest' === $field['source_order'];
		$users  = get_users(
			array(
				'role'    => $field['source_role'],
				'number'  => self::MOST,
				'orderby' => $newest ? 'registered' : 'display_name',
				'order'   => $newest ? 'DESC' : 'ASC',
				'fields'  => array( 'ID', 'display_name' ),
			)
		);
		$out = array();
		foreach ( $users as $user ) {
			// Many people have their address as their public name: it is not given to everybody.
			if ( ! is_email( $user->display_name ) ) {
				self::add( $out, $field, $user->ID, $user->display_name );
			}
		}

		return $out;
	}
	// phpcs:enable
}
