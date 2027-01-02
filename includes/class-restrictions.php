<?php
/**
 * Who may send a form, when, how many times and for which places.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

use Liberonda\Forms\Restrictions\Addresses;
use Liberonda\Forms\Restrictions\Checks;
use Liberonda\Forms\Restrictions\Clock;
use Liberonda\Forms\Restrictions\Group;
use Liberonda\Forms\Restrictions\Live;
use Liberonda\Forms\Restrictions\Password;
use Liberonda\Forms\Restrictions\Places;
use Liberonda\Forms\Restrictions\Rules;
use Liberonda\Forms\Restrictions\Screen;
use Liberonda\Forms\Restrictions\Waiting;

defined( 'ABSPATH' ) || exit;

/**
 * Everything is decided on the server, and again under the lock of the form just before an entry is
 * stored. What the page shows is a courtesy.
 */
class Restrictions {

	/** Add hooks. */
	public static function init() {
		Form_Parts::add( 'limits', array( Group::class, 'clean' ), array( Group::class, 'texts' ) );
		Password::init();
		Waiting::init();
		add_action( 'rest_api_init', array( Live::class, 'routes' ) );
		add_filter( 'liberonda_forms_field_html', array( self::class, 'numbers' ), 5, 3 );
	}

	/** Who sends, as the rules want to know it. */
	private static function who( array $post, array $meta ): array {
		return array(
			'user_id' => isset( $meta['user_id'] ) ? (int) $meta['user_id'] : 0,
			'browser' => isset( $post['liberonda_forms_browser'] ) ? $post['liberonda_forms_browser'] : '',
			'ip'      => isset( $meta['ip'] ) ? (string) $meta['ip'] : '',
			'trusted' => ! empty( $meta['trusted'] ),
		);
	}

	/**
	 * Why this person may not send the form now: plain text, empty when they may.
	 *
	 * @param int   $form_id Form.
	 * @param array $local   Form in the language of the visitor.
	 * @param array $data    Answers.
	 * @param array $post    The request, untrusted.
	 * @param array $meta    As in Submission::process().
	 */
	public static function refusal( $form_id, array $local, array $data, array $post, array $meta ): string {
		$group = Group::of( $local );
		$who   = self::who( $post, $meta );
		$state = Rules::look( (int) $form_id, $group, $who, Clock::now() );
		if ( '' !== $state['reason'] ) {
			return Screen::plain( $local, $state['reason'], $state['at'] );
		}
		if ( $group['password']['enabled'] && ! $who['trusted'] && ! Password::good( $form_id, $group['password']['hash'], isset( $post['liberonda_forms_pass'] ) ? $post['liberonda_forms_pass'] : '' ) ) {
			return __( 'The password has to be written again. Copy what you need, reload the page and write the password.', 'liberonda-forms' );
		}

		return '';
	}

	/**
	 * Answers that are not accepted.
	 *
	 * @param int   $form_id Form.
	 * @param array $local   Form in the language of the visitor.
	 * @param array $data    Answers.
	 * @param array $post    The request, untrusted.
	 * @param array $meta    As in Submission::process().
	 * @return array Field key => array( message ).
	 */
	public static function errors( $form_id, array $local, array $data, array $post, array $meta ): array {
		$group = Group::of( $local );
		$now   = Clock::now();
		$out   = array();
		$say   = static function ( $key, $reason ) use ( &$out, $local ) {
			$out += array( $key => array( 'message' => Screen::plain( $local, $reason ) ) );
		};
		if ( Rules::answered( (int) $form_id, $group['person'], $data, $now ) ) {
			$say( $group['person']['field'], 'person' );
		}
		if ( Rules::wrong_age( $group['age'], $data, $now ) ) {
			$say( $group['age']['field'], 'age' );
		}
		foreach ( Addresses::refused( $group, $local, $data ) as $key ) {
			$say( $key, 'email' );
		}
		foreach ( Places::missing( (int) $form_id, $local, $data ) as list( $key, $value, $list ) ) {
			if ( ! $list ) {
				$say( $key, 'places' );
			}
		}

		return $out;
	}

	/**
	 * Whether the messages of a form are stored one at a time: wherever something is counted.
	 *
	 * @param array $doc Document.
	 */
	public static function one_by_one( array $doc ): bool {
		$group = Group::of( $doc );
		return (bool) array_filter( $group['counts'] ) || 'none' !== $group['person']['by'] || (bool) Places::sets( $doc );
	}

	/**
	 * An entry was stored, and the lock is still held.
	 *
	 * @param array $entry Entry.
	 * @param array $doc   Document.
	 * @param array $post  The request, untrusted.
	 * @param array $meta  As in Submission::process().
	 */
	public static function stored( array $entry, array $doc, array $post, array $meta ) {
		$browser = isset( $post['liberonda_forms_browser'] ) ? $post['liberonda_forms_browser'] : '';
		if ( 'browser' === Group::of( $doc )['person']['by'] && Rules::is_browser( $browser ) ) {
			Waiting::mark( $entry, 'browser', Rules::browser_mark( $entry['form_id'], $browser ) );
		}
		if ( Places::sets( $doc ) ) {
			Waiting::stored( $entry, $doc );
		}
	}

	/** Whether the e-mails of an entry wait for a place. */
	public static function waits( array $entry, array $doc ): bool {
		return Waiting::waits( $entry, $doc );
	}

	/**
	 * Whether an entry is on the waiting list.
	 *
	 * @param int $entry_id Entry.
	 */
	public static function waiting( $entry_id ): bool {
		return Waiting::has( (int) $entry_id );
	}

	/**
	 * What the visitor is told: that they are on the list, when they are.
	 *
	 * @param array $out   Answer so far.
	 * @param array $local Form in the language of the visitor.
	 * @param array $entry Entry.
	 */
	public static function answer( array $out, array $local, array $entry ): array {
		if ( empty( $entry['id'] ) || ! Waiting::has( $entry['id'] ) ) {
			return $out;
		}
		$out['confirmation'] = array(
			'type' => 'message',
			'html' => wp_kses_post( wpautop( Screen::message( $local, 'waiting' ) ) ),
		);
		// The copy leaves with the other e-mails, when there is a place.
		$out['copy'] = '';

		return $out;
	}

	/**
	 * What takes the place of a form that is closed to who looks at it, or null.
	 *
	 * @param array $form As built by the renderer.
	 */
	public static function replace( array $form ) {
		return Screen::replace( $form );
	}

	/**
	 * The countdown to the closing, for the top of the form.
	 *
	 * @param array $form As built by the renderer.
	 */
	public static function above( array $form ): string {
		return Screen::above( $form );
	}

	/**
	 * Hidden inputs of the form.
	 *
	 * @param array $form As built by the renderer.
	 * @return array Name => value.
	 */
	public static function inputs( array $form ): array {
		$lock = Group::of( $form['doc'] )['password'];
		return $lock['enabled'] && ! $form['preview'] ? array( 'liberonda_forms_pass' => Password::given( $form['id'], $lock['hash'] ) ) : array();
	}

	/** Whether the page of a form may be out of date, or differ from one person to the next. */
	private static function moves( array $doc ): bool {
		$group = Group::of( $doc );
		$limit = isset( $doc['settings']['limit'] ) ? $doc['settings']['limit'] : array();
		return $group['hours']['enabled'] || self::one_by_one( $doc ) || 'all' !== $group['access']['who']
			|| ! empty( $limit['from'] ) || ! empty( $limit['until'] ) || ! empty( $limit['entries'] );
	}

	/**
	 * Names in Style_Parts of what a form needs.
	 *
	 * @param array $doc Document.
	 */
	public static function styles( array $doc ): array {
		$group = Group::of( $doc );
		return self::moves( $doc ) || $group['password']['enabled'] || 'none' !== $group['countries']['mode'] || array_filter( array_column( $group['links'], 'url' ) ) ? array( 'limits' ) : array();
	}

	/**
	 * Loads the script with a form that needs it.
	 *
	 * @param array $doc     Form.
	 * @param bool  $preview A preview shows the form as it is, whoever looks.
	 */
	public static function enqueue( array $doc, $preview ) {
		if ( ! $preview && self::moves( $doc ) ) {
			wp_enqueue_script( 'liberonda_forms_limits' );
		}
	}

	/**
	 * What the script of an open form starts with. It asks for the rest.
	 *
	 * @param array $form As built by the renderer.
	 * @return array Empty when there is nothing to do.
	 */
	public static function page_data( array $form ): array {
		if ( $form['preview'] || ! self::moves( $form['doc'] ) ) {
			return array();
		}
		return array(
			'page'    => is_singular() ? (int) get_queried_object_id() : 0,
			'browser' => 'browser' === Group::of( $form['doc'] )['person']['by'],
			'places'  => (object) Live::places( (int) $form['id'], $form['doc'] ),
		);
	}

	/**
	 * The places of the choices for who has no JavaScript. With it, they stand next to each choice.
	 *
	 * @param string $html    Field.
	 * @param array  $field   Its settings, in the language of the page.
	 * @param int    $form_id Form.
	 * @return string
	 */
	public static function numbers( $html, $field, $form_id ) {
		static $known = array();
		if ( ! is_string( $html ) || '' === $html || ! is_array( $field ) || ! isset( $field['key'] ) ) {
			return $html;
		}
		$form_id = (int) $form_id;
		if ( ! isset( $known[ $form_id ] ) ) {
			$doc               = Forms::published( $form_id );
			$known[ $form_id ] = $doc && Places::sets( $doc ) ? Places::shown( $form_id, $doc ) : array();
		}
		if ( empty( $known[ $form_id ][ $field['key'] ] ) ) {
			return $html;
		}
		$lines = array();
		foreach ( $known[ $form_id ][ $field['key'] ] as $value => $one ) {
			$words = Places::words( $one );
			if ( '' !== $words ) {
				$lines[] = esc_html( Places::label( array( 'fields' => array( $field ) ), $field['key'], $value ) . ': ' . $words );
			}
		}

		return $lines ? $html . '<noscript><p class="lbf-help lbf-places-list">' . implode( '<br>', $lines ) . '</p></noscript>' : $html;
	}

	/**
	 * A document that leaves this form, as a copy or a file: without the password, whose hash is
	 * nobody else's, and when it leaves the site without the numbers of other forms.
	 *
	 * @param array  $doc  Document.
	 * @param string $way  "copy" on this site, "export" to a file or "import" from one.
	 * @param array  $left Gets what was left out: "password", "links", "emails".
	 */
	public static function portable( array $doc, $way, array &$left = array() ): array {
		if ( empty( $doc['settings']['limits'] ) ) {
			return $doc;
		}
		$group = Group::clean( (array) $doc['settings']['limits'] );
		if ( $group['password']['enabled'] ) {
			$left['password'] = true;
		}
		$group['password']['hash'] = '';
		foreach ( $group['links'] as $reason => $link ) {
			if ( 'copy' !== $way && $link['form'] ) {
				$left['links']                     = true;
				$group['links'][ $reason ]['form'] = 0;
				$group['links'][ $reason ]['to']   = 'form' === $link['to'] ? 'none' : $link['to'];
			}
		}
		if ( 'export' === $way ) {
			// Domains may travel, the addresses of people stay here.
			$kept                    = preg_grep( '/@/', $group['emails']['list'], PREG_GREP_INVERT );
			$left                   += count( $kept ) < count( $group['emails']['list'] ) ? array( 'emails' => true ) : array();
			$group['emails']['list'] = array_values( $kept );
		}
		$doc['settings']['limits'] = $group;

		return $doc;
	}

	/**
	 * What may be wrong with the limits of a form.
	 *
	 * @param array    $doc Clean document.
	 * @param callable $add Gets level, code, message, field.
	 */
	public static function issues( array $doc, callable $add ) {
		Checks::issues( $doc, $add );
	}

	/** What the screen of the panel offers to choose from. */
	public static function panel_data(): array {
		$roles = array();
		foreach ( wp_roles()->get_names() as $role => $name ) {
			$roles[] = array( (string) $role, translate_user_role( $name ) );
		}
		return array(
			'roles'     => $roles,
			'zone'      => wp_timezone_string(),
			// Days of the week in the order of the site.
			'start'     => (int) get_option( 'start_of_week', 1 ),
			'countries' => (bool) has_filter( 'liberonda_forms_visitor_country' ),
		);
	}
}
