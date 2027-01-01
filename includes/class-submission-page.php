<?php
/**
 * The road of a form posted without JavaScript.
 *
 * @package OpenForms
 */

namespace OpenForms;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the posted form, and shows afterwards what happened to it.
 */
class Submission_Page {

	private static $results = array();
	private static $too_big = false;

	/** Handle a form posted by the browser itself. */
	public static function handle_post() {
		// phpcs:disable WordPress.Security.NonceVerification -- pages are cached, so there is no nonce; a post from another site has no user.
		if ( isset( $_GET['opf_done'] ) ) {
			nocache_headers();
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'post' !== $method || isset( $_GET['opf_preview'] ) ) {
			return;
		}
		if ( ! $_POST && ! $_FILES && ! empty( $_SERVER['CONTENT_LENGTH'] ) ) {
			// PHP drops the whole request when it is larger than post_max_size.
			$type          = isset( $_SERVER['CONTENT_TYPE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['CONTENT_TYPE'] ) ) : '';
			$max           = wp_convert_hr_to_bytes( ini_get( 'post_max_size' ) );
			self::$too_big = $max > 0 && (int) $_SERVER['CONTENT_LENGTH'] > $max && false !== strpos( $type, 'form' );
			return;
		}
		if ( ! isset( $_POST['opf_form'] ) || ! is_scalar( $_POST['opf_form'] ) ) {
			return;
		}
		$post    = wp_unslash( $_POST );
		$form_id = absint( $post['opf_form'] );
		if ( ! isset( $post['opf_code'] ) || Renderer::code() !== $post['opf_code'] ) {
			// The page was made before an update: the first copy of the form answers for the one sent,
			// or the visitor would see neither the errors nor the thanks.
			$post['opf_instance']  = 'opf-' . $form_id;
			$_POST['opf_instance'] = $post['opf_instance'];
		}
		// Another site can post here with the cookies of a member. Nothing of it happens in their name,
		// neither here nor in what other plugins do with the message.
		$user = After\Origin::own() ? 0 : get_current_user_id();
		if ( $user ) {
			wp_set_current_user( 0 );
		}
		$post = Uploads::receive( $form_id, $post, $_FILES );
		// phpcs:enable
		nocache_headers();
		$result = Submission::process( $form_id, $post, Submission::meta( false, $post ) );
		if ( 'ok' !== $result['status'] ) {
			if ( $user ) {
				// Nothing was stored: the page is shown to who is really there.
				wp_set_current_user( $user );
			}
			self::$results[ $form_id ] = $result;
			return;
		}
		$confirmation = $result['confirmation'];
		if ( 'redirect' === $confirmation['type'] ) {
			// The address was written by the owner of the form.
			wp_redirect( $confirmation['url'], 303 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
		}
		// Which copy of the form was sent, when the page holds more than one.
		$instance = isset( $post['opf_instance'] ) && is_string( $post['opf_instance'] ) && preg_match( '/^opf-' . $form_id . '(-\d{1,3})?$/D', $post['opf_instance'] ) ? $post['opf_instance'] : 'opf-' . $form_id;
		$done     = Settings::sign(
			'done',
			array(
				'i' => $instance,
				'f' => $form_id,
				'c' => $result['_confirmation'],
				'e' => $result['_entry'],
				'k' => $result['copy'],
			),
			Submission::DONE_TTL
		);
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		// One leading slash only: "//host" would leave the site.
		$uri = '/' . ltrim( str_replace( '\\', '/', $uri ), '/' );
		wp_safe_redirect( add_query_arg( 'opf_done', $done, remove_query_arg( 'opf_done', $uri ) ) . '#' . $instance . '-opf-messages', 303 );
		exit;
	}

	/** Shows a form with what another part of the plugin found, such as the answers of a draft. */
	public static function show( $form_id, array $result ) {
		self::$results[ (int) $form_id ] = $result;
	}

	/** What happened to a form posted without JavaScript, for the page to show; null when nothing did. */
	public static function result( $form_id ) {
		$form_id = (int) $form_id;
		if ( isset( self::$results[ $form_id ] ) ) {
			return self::public_result( self::$results[ $form_id ] );
		}
		if ( self::$too_big ) {
			return array(
				'status'  => 'error',
				'message' => __( 'What you sent is too large and was not saved. Please shorten it and try again.', 'openforms' ),
			);
		}
		$token = isset( $_GET['opf_done'] ) && is_string( $_GET['opf_done'] ) ? sanitize_text_field( wp_unslash( $_GET['opf_done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed.
		$data  = $token && strlen( $token ) < 2000 ? Settings::unsign( 'done', $token ) : null;
		if ( ! $data || (int) $data['f'] !== $form_id ) {
			return null;
		}
		$doc = Forms::published( $form_id );
		if ( ! $doc ) {
			return null;
		}
		$entry = Entries::get( (int) $data['e'] );
		$entry = $entry ? $entry : array(
			'id'      => 0,
			'form_id' => $form_id,
			'data'    => array(),
			'lang'    => Languages::pick( $doc, Languages::current() ),
		);
		$result = array(
			'status'       => 'ok',
			'confirmation' => Confirmation::pick( $doc, $entry, (string) $data['c'] )[1],
			'copy'         => (string) $data['k'],
			'instance'     => isset( $data['i'] ) ? (string) $data['i'] : '',
		);
		// They may be on the waiting list.
		return Restrictions::answer( $result, Schema::localize( $doc, $entry['lang'] ), $entry );
	}

	private static function public_result( array $result ) {
		unset( $result['_entry'], $result['_confirmation'] );
		return $result;
	}
}
