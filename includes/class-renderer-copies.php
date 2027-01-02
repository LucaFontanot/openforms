<?php
/**
 * Which copy of a form each thing printed on a page belongs to, when any part of the page may be
 * rendered several times and only some of the results reach it (contents read for a description,
 * tables of contents, excerpts).
 *
 * Nothing is taken back and nobody has to say that a result was thrown away:
 *
 * - A copy number is given once in a request. Every whole form takes a new one.
 * - The parts of a form make one copy for each group: the page (its own content and everything
 *   outside content) or one other post that is listed. When something of a group comes again after
 *   its button was printed, a new copy starts there.
 * - What a browser without JavaScript posts, to get its errors back beside the same form, is not
 *   the number: it is made from where the form is asked for (the lines of code, the post, the text
 *   being filtered) and from how many came before it there, in that run.
 * - $pending: the groups that printed parts, for the end of the page.
 *
 * A new page (the template or the head) forgets all of it.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Part of the renderer.
 */
trait Renderer_Copies {

	private static $numbers = array();
	private static $groups  = array();
	private static $pending = array();
	// Copies that another one of their group followed.
	private static $closed  = array();
	private static $results = array();
	// The runs of content filters under way, and one for what is printed outside them.
	private static $runs    = array();
	private static $outside = array();

	/** Forget what was printed; for tests and for renders that are not the page. */
	public static function reset() {
		self::$numbers = array();
		self::$groups  = array();
		self::$pending = array();
		self::$closed  = array();
		self::$results = array();
		self::$outside = array();
	}

	/**
	 * A content filter starts.
	 *
	 * @param string $content Content, passed on.
	 * @return string
	 */
	public static function content_run( $content ) {
		self::$runs[] = array(
			'text'   => md5( (string) $content ),
			'copies' => array(),
		);
		return $content;
	}

	/**
	 * A content filter ended.
	 *
	 * @param string $content Content, passed on.
	 * @return string
	 */
	public static function content_ran( $content ) {
		array_pop( self::$runs );
		return $content;
	}

	private static function dom( $id ) {
		self::$numbers[ $id ] = isset( self::$numbers[ $id ] ) ? self::$numbers[ $id ] + 1 : 1;
		return 1 === self::$numbers[ $id ] ? 'lbf-' . $id : 'lbf-' . $id . '-' . self::$numbers[ $id ];
	}

	/** What the copy printed here posts: the same when the page is made again for the answer. */
	private static function instance( $id ) {
		$run  = count( self::$runs ) - 1;
		// The line of code that asked for it, and the lines that asked that one: a run that is thrown
		// away asks from somewhere else.
		$here = (int) get_the_ID() . '|' . ( $run < 0 ? '' : self::$runs[ $run ]['text'] );
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- tells one place of the page from another.
			$here .= '|' . ( isset( $frame['file'] ) ? $frame['file'] . ':' . $frame['line'] : '' );
		}
		if ( $run < 0 ) {
			$count = &self::$outside[ $id ][ $here ];
		} else {
			$count = &self::$runs[ $run ]['copies'][ $id ][ $here ];
		}
		$count = (int) $count + 1;
		// Three digits, as the receiving side expects; from 100, apart from the numbers of copies.
		return 'lbf-' . $id . '-' . ( 100 + crc32( $here . '|' . $count ) % 900 );
	}

	/**
	 * Names the code that makes the pages. What a copy posts is made of lines of code: after an
	 * update, a page kept in a cache names copies that nobody prints any more.
	 */
	public static function code(): string {
		$theme = wp_get_theme();
		return hash( 'crc32b', LIBERONDA_FORMS_VERSION . '|' . filemtime( __FILE__ ) . '|' . get_bloginfo( 'version' ) . '|' . $theme->get_stylesheet() . '|' . $theme->get( 'Version' ) );
	}

	/** The group of parts printed here. */
	private static function group() {
		$place = doing_filter( 'the_content' ) && get_the_ID() ? (int) get_the_ID() : 0;
		return $place && ! ( is_singular() && get_queried_object_id() === $place ) ? $place : 0;
	}

	/**
	 * The copy the parts printed here belong to, by reference.
	 *
	 * @param int      $id   Form.
	 * @param string[] $once What this part prints that a copy holds once.
	 */
	private static function &copy_of( $id, array $once ) {
		$group = self::group();
		if ( isset( self::$groups[ $id ][ $group ] ) ) {
			$seen = self::$groups[ $id ][ $group ];
			if ( ! $seen['done'] || ! array_intersect_key( array_flip( $once ), $seen['printed'] ) ) {
				return self::$groups[ $id ][ $group ];
			}
			self::$closed[ $seen['dom'] ] = $seen;
		}
		self::$groups[ $id ][ $group ] = array(
			'dom'      => self::dom( $id ),
			'instance' => self::instance( $id ),
			'printed'  => array(),
			'done'     => false,
			'messages' => false,
			'extras'   => false,
			'tagged'   => false,
			'nested'   => false,
			'replaced' => false,
		);
		return self::$groups[ $id ][ $group ];
	}

	/** The outcome of a post without JavaScript, for the copy of the form that was sent. */
	private static function result_for( $id, array $form ) {
		if ( ! array_key_exists( $id, self::$results ) ) {
			self::$results[ $id ] = class_exists( Submission::class ) ? Submission::result( $id ) : null;
		}
		$result = self::$results[ $id ];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only chooses where a message shows.
		$sent = isset( $_POST['liberonda_forms_instance'] ) ? sanitize_key( wp_unslash( $_POST['liberonda_forms_instance'] ) ) : '';
		// After the redirect the signed link says which copy was sent.
		if ( '' === $sent ) {
			$sent = empty( $result['instance'] ) ? 'lbf-' . $id : $result['instance'];
		}
		if ( $sent !== $form['instance'] ) {
			return $sent === $form['dom'] ? $result : null;
		}
		// Other plugins build the ids of their errors from what was posted, and the ids of their
		// boxes from the id of the copy: here both are known.
		if ( ! empty( $result['extra'] ) ) {
			$extra = array();
			foreach ( (array) $result['extra'] as $key => $message ) {
				$key           = (string) $key;
				$ours          = 0 === strpos( $key, $sent . '-' );
				$extra[ $ours ? $form['dom'] . substr( $key, strlen( $sent ) ) : $key ] = $message;
			}
			$result['extra'] = $extra;
		}
		return $result;
	}

	/** Whether the parts stand inside a form written in the content, with an end of page to come. */
	private static function inside_a_form() {
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || did_action( 'wp_footer' ) ) {
			return false;
		}
		$post = get_post();
		if ( ! $post || ! preg_match_all( '~<form\b.*?(?:</form\s*>|\z)~is', $post->post_content, $forms ) ) {
			return false;
		}
		// A form of the content that is closed before them, or holds nothing of ours, is another matter.
		foreach ( $forms[0] as $form ) {
			// Our blocks and shortcodes, or blocks that may bring them from elsewhere.
			if ( preg_match( '~\[liberonda_forms|<!-- wp:(liberonda-forms/|block |pattern |template-part )~i', $form ) ) {
				return true;
			}
		}
		return false;
	}
}
