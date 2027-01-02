<?php
/**
 * Putting a form on a page that exists.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing is written here: a block-editor page is opened with the block added and not saved,
 * for the others the shortcode is given to copy.
 */
class Place {

	const MOST = 50;

	/** Adds the hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		// After the script of the blocks is registered and filled.
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor' ), 20 );
	}

	/** Registers the routes. */
	public static function routes() {
		Rest::route( '/admin/pages', 'GET', array( __CLASS__, 'pages' ), 'liberonda_forms_manage_forms' );
		Rest::route( '/admin/forms/(?P<id>\d+)/place', 'GET', array( __CLASS__, 'place' ), 'liberonda_forms_manage_forms' );
	}

	/**
	 * GET /admin/pages?search=: pages and posts that the user may edit, last changed first.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array { items: [ { id, title, type, status, editor } ] }.
	 */
	public static function pages( $request ) {
		$query = array(
			'post_type'      => array( 'page', 'post' ),
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			's'              => is_string( $request['search'] ) ? $request['search'] : '',
			'posts_per_page' => self::MOST,
			'orderby'        => 'modified',
			'no_found_rows'  => true,
		);
		// Who cannot edit what others wrote is looked for among their own.
		if ( ! current_user_can( 'edit_others_pages' ) && ! current_user_can( 'edit_others_posts' ) ) {
			$query['author'] = get_current_user_id();
		}
		$items = array();
		foreach ( get_posts( $query ) as $post ) {
			if ( current_user_can( 'edit_post', $post->ID ) ) {
				$items[] = array(
					'id'     => $post->ID,
					'title'  => wp_specialchars_decode( '' !== $post->post_title ? $post->post_title : '#' . $post->ID ),
					'type'   => $post->post_type,
					'status' => $post->post_status,
					'editor' => self::editor_of( $post ),
				);
			}
		}
		return array( 'items' => $items );
	}

	/**
	 * GET /admin/forms/{id}/place?post=: how the form gets into that page.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error { editor: block|shortcode, url, shortcode }.
	 */
	public static function place( $request ) {
		$form = (int) $request['id'];
		$post = get_post( (int) $request['post'] );
		if ( ! Forms::get( $form ) || ! $post || ! in_array( $post->post_type, array( 'page', 'post' ), true ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return Rest::error( 'liberonda_forms_not_found', __( 'This page does not exist.', 'liberonda-forms' ), 404 );
		}
		$editor = self::editor_of( $post );
		$url    = (string) get_edit_post_link( $post->ID, 'raw' );
		if ( 'block' === $editor ) {
			$url = add_query_arg(
				array(
					'liberonda_forms_insert' => $form,
					'liberonda_forms_nonce'  => wp_create_nonce( "liberonda_forms_insert_{$post->ID}_$form" ),
				),
				$url
			);
		}
		return array(
			'editor'    => $editor,
			'url'       => $url,
			'shortcode' => sprintf( '[liberonda_forms id="%d"]', $form ),
		);
	}

	/** Tells the block editor which form to add, when it was opened from the panel. */
	public static function editor() {
		$post = get_post();
		$form = isset( $_GET['liberonda_forms_insert'] ) ? absint( $_GET['liberonda_forms_insert'] ) : 0;
		$key  = isset( $_GET['liberonda_forms_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['liberonda_forms_nonce'] ) ) : '';
		// The nonce stops a link written by somebody else from adding things to a page.
		if ( ! $post || ! $form || ! wp_verify_nonce( $key, "liberonda_forms_insert_{$post->ID}_$form" ) || ! current_user_can( 'edit_post', $post->ID ) || ! Forms::get( $form ) ) {
			return;
		}
		wp_add_inline_script( 'liberonda_forms_blocks', 'window.liberondaFormsInsert = ' . wp_json_encode( array( 'form' => $form ) ) . ';', 'before' );
	}

	/**
	 * How a page is written.
	 *
	 * @param \WP_Post $post Post.
	 * @return string block or shortcode.
	 */
	private static function editor_of( $post ) {
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$blocks = use_block_editor_for_post( $post )
			&& ( has_blocks( $post->post_content ) || '' === trim( $post->post_content ) )
			&& 'builder' !== get_post_meta( $post->ID, '_elementor_edit_mode', true );
		return $blocks ? 'block' : 'shortcode';
	}
}
