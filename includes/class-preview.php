<?php
/**
 * The working copy of a form inside the theme, for those who manage forms.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Address: /?liberonda_forms_preview={id}&_wpnonce=… with the nonce action "liberonda_forms_preview_{id}".
 */
class Preview {

	/** Add hooks. */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'show' ), 20 );
		Preview_Render::init();
	}

	/**
	 * What the pickers of the panel offer.
	 *
	 * @return array palette of the theme: value (stored, follows the theme), color (as it is now), name;
	 *               saved: designs of the owner.
	 */
	public static function panel_data(): array {
		$out     = array();
		$palette = function_exists( 'wp_get_global_settings' ) ? wp_get_global_settings( array( 'color', 'palette' ) ) : array();
		foreach ( array( 'custom', 'theme' ) as $from ) {
			foreach ( isset( $palette[ $from ] ) ? (array) $palette[ $from ] : array() as $row ) {
				if ( isset( $row['slug'], $row['color'] ) && ! isset( $out[ $row['slug'] ] ) ) {
					$out[ $row['slug'] ] = array(
						'value' => 'var(--wp--preset--color--' . sanitize_key( $row['slug'] ) . ')',
						'color' => (string) $row['color'],
						'name'  => isset( $row['name'] ) ? (string) $row['name'] : (string) $row['slug'],
					);
				}
			}
		}
		return array(
			'palette' => array_slice( array_values( $out ), 0, 20 ),
			'saved'   => Design_Library::all(),
		);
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
				'liberonda_forms_preview' => (int) $id,
				'_wpnonce'    => wp_create_nonce( 'liberonda_forms_preview_' . (int) $id ),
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
		if ( ! isset( $_GET['liberonda_forms_preview'] ) ) {
			return;
		}
		$id    = absint( $_GET['liberonda_forms_preview'] );
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		// The panel asks with the nonce of the REST API too, which it already has.
		if ( ! current_user_can( 'liberonda_forms_manage_forms' ) || ! ( wp_verify_nonce( $nonce, 'liberonda_forms_preview_' . $id ) || wp_verify_nonce( $nonce, 'liberonda_forms_preview' ) || wp_verify_nonce( $nonce, 'wp_rest' ) ) ) {
			wp_die( esc_html__( 'You cannot see this preview.', 'liberonda-forms' ), '', array( 'response' => 403 ) );
		}
		$form = Forms::get( $id );
		if ( ! $form ) {
			wp_die( esc_html__( 'This form does not exist.', 'liberonda-forms' ), '', array( 'response' => 404 ) );
		}

		$doc = $form['doc'];
		// The editor posts the draft on the screen: it is cleaned and shown, never stored.
		if ( isset( $_POST['liberonda_forms_doc'] ) ) {
			$sent = json_decode( wp_unslash( $_POST['liberonda_forms_doc'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Schema::sanitize() cleans it.
			$doc  = is_array( $sent ) ? Media_Check::without( Schema::sanitize( $sent ), $form['doc'] ) : $doc;
		}

		nocache_headers();
		status_header( 200 );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		add_filter( 'show_admin_bar', '__return_false' );
		$title = $doc['title'];
		add_filter( 'pre_get_document_title', self::document_title( $title ) );
		if ( isset( $_GET['liberonda_forms_layer'] ) && class_exists( Display::class ) ) {
			Display::preview( $id, $doc );
			exit;
		}
		// A submission must never be saved from here, script or not: the renderer says so to both.
		$html = Renderer::form( $id, array( 'preview' => $doc ) );
		// The panel tries other designs on this page without loading it again.
		if ( Settings::get( 'css' ) ) {
			Style_Parts::enqueue( array( 'choices', 'design' ) );
		}
		if ( isset( $_GET['liberonda_forms_alone'] ) ) {
			self::alone( $html );
			exit;
		}
		$html = '<h1 class="wp-block-post-title entry-title">' . esc_html( $title ) . '</h1>' . $html;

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
<body <?php body_class( 'lbf-preview' ); ?>>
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

	/** The page around a form shown alone. */
	private static function alone_style() {
		wp_register_style( 'liberonda_forms_alone', false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- No file.
		wp_add_inline_style( 'liberonda_forms_alone', 'body{margin:0;padding:clamp(16px,5vw,48px);font:16px/1.5 system-ui,sans-serif;color:#1e1e1e;background:#fff}body>.lbf{max-width:680px;margin:0 auto}' );
		return 'liberonda_forms_alone';
	}

	/**
	 * The form on an empty page: nothing of the theme, so that its own look stands out.
	 *
	 * @param string $html Form.
	 */
	private static function alone( $html ) {
		$own = static function ( $handles ) {
			return array_values( preg_grep( '/^liberonda_forms/', (array) $handles ) );
		};
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html__( 'Preview', 'liberonda-forms' ); ?></title>
		<?php
		echo Assets::tag( self::alone_style() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress.
		wp_print_styles( $own( wp_styles()->queue ) );
		?>
</head>
<body class="lbf-preview lbf-preview-alone">
		<?php
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The renderer.
		wp_print_scripts( $own( wp_scripts()->queue ) );
		?>
</body>
</html>
		<?php
	}
}
