<?php
/**
 * The working copy of a form inside the theme, for those who manage forms.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Address: /?opf_preview={id}&_wpnonce=… with the nonce action "opf_preview_{id}".
 */
class Preview {

	/** Add hooks. */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'show' ), 20 );
	}

	/**
	 * Address of the preview of a form.
	 *
	 * @param int $id Form id.
	 * @return string
	 */
	public static function url( $id ) {
		return add_query_arg(
			array(
				'opf_preview' => (int) $id,
				'_wpnonce'    => wp_create_nonce( 'opf_preview_' . (int) $id ),
			),
			home_url( '/' )
		);
	}

	/** What a theme prints in <title>. WordPress prints the answer of this filter as it is. */
	public static function document_title( $title ): \Closure {
		return static function () use ( $title ) {
			return esc_html( $title );
		};
	}

	/** Print the preview instead of the page. */
	public static function show() {
		if ( ! isset( $_GET['opf_preview'] ) ) {
			return;
		}
		$id    = absint( $_GET['opf_preview'] );
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		// The panel asks with the nonce of the REST API too, which it already has.
		if ( ! current_user_can( 'opf_manage_forms' ) || ! ( wp_verify_nonce( $nonce, 'opf_preview_' . $id ) || wp_verify_nonce( $nonce, 'opf_preview' ) || wp_verify_nonce( $nonce, 'wp_rest' ) ) ) {
			wp_die( esc_html__( 'You cannot see this preview.', 'openforms' ), '', array( 'response' => 403 ) );
		}
		$form = Forms::get( $id );
		if ( ! $form ) {
			wp_die( esc_html__( 'This form does not exist.', 'openforms' ), '', array( 'response' => 404 ) );
		}

		nocache_headers();
		status_header( 200 );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		add_filter( 'show_admin_bar', '__return_false' );
		$title = $form['title'];
		add_filter( 'pre_get_document_title', self::document_title( $title ) );
		// A submission must never be saved from here, script or not: the renderer says so to both.
		$html = '<h1 class="wp-block-post-title entry-title">' . esc_html( $title ) . '</h1>'
			. Renderer::form( $id, array( 'preview' => $form['doc'] ) );

		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			// Built before the head, so that the styles of the blocks are queued in time.
			$page = do_blocks(
				'<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
				. '<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} --><main class="wp-block-group"></main><!-- /wp:group -->'
				. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->'
			);
			$page = preg_replace( '#(<main\b[^>]*>)#', '$1<div>' . str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $html ) . '</div>', $page, 1 );
			?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'opf-preview' ); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks"><?php echo $page; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Blocks of the theme and the renderer. ?></div>
<?php wp_footer(); ?>
</body>
</html>
			<?php
		} else {
			get_header();
			echo '<main class="site-main" id="primary"><article class="hentry"><div class="entry-content">' . $html . '</div></article></main>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			get_footer();
		}
		exit;
	}
}
