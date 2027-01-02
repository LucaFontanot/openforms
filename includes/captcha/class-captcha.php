<?php
/**
 * Captchas in the forms.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Captcha;

use Liberonda\Forms\Assets;
use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Form_Parts;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Services\Library;

defined( 'ABSPATH' ) || exit;

/**
 * The anti-bot of the plugin itself always works and asks nobody. A captcha is an addition that
 * the owner switches on, for the site or for one form.
 *
 * What happens to a message:
 *  - the service says yes: nothing changes;
 *  - the visitor has not solved it, or too long ago: asked again beside the box;
 *  - a score under the threshold, solved on another site, or not a valid check: quarantine;
 *  - the service cannot be asked: the calculation of this plugin, or quarantine if the owner prefers;
 *  - the browser says that the service was blocked, or runs no script: quarantine, since any
 *    program could say so.
 * No message is ever thrown away.
 *
 * @internal
 */
class Captcha {

	const PROVIDERS = array(
		'recaptcha'            => Recaptcha::class,
		'recaptcha-invisible'  => Recaptcha_Invisible::class,
		'recaptcha-v3'         => Recaptcha_V3::class,
		'recaptcha-enterprise' => Recaptcha_Enterprise::class,
		'hcaptcha'             => Hcaptcha::class,
		'turnstile'            => Turnstile::class,
		'friendly-captcha'     => Friendly::class,
		'akismet'              => Akismet::class,
	);

	/** Option with the choices for the whole site. */
	const OPTION = 'liberonda_forms_integration_';

	const LOADS = array( 'page', 'interaction', 'consent' );

	/** @var \Liberonda\Forms\Services\Connection[] */
	private static $made = array();

	/** Add hooks. */
	public static function init() {
		Form_Parts::add( 'captcha', array( self::class, 'clean' ), array( self::class, 'texts' ) );
		add_filter( 'liberonda_forms_extra_html', array( self::class, 'html' ), 5, 3 );
		add_filter( 'liberonda_forms_spam_verdict', array( self::class, 'weigh' ), 10, 4 );
	}

	/** One provider, or null. */
	public static function provider( $id ) {
		if ( ! is_string( $id ) || ! isset( self::PROVIDERS[ $id ] ) ) {
			return null;
		}
		if ( ! isset( self::$made[ $id ] ) ) {
			$class             = self::PROVIDERS[ $id ];
			self::$made[ $id ] = new $class();
		}
		return self::$made[ $id ];
	}

	/** @return \Liberonda\Forms\Services\Connection[] By id. */
	public static function all() {
		$out = array();
		foreach ( array_keys( self::PROVIDERS ) as $id ) {
			$out[ $id ] = self::provider( $id );
		}
		return $out;
	}

	/** Captchas by id, without Akismet. */
	private static function captchas() {
		return array_values( array_diff( array_keys( self::PROVIDERS ), array( 'akismet' ) ) );
	}

	/** Choices of the site: provider, load, on_down, akismet. */
	public static function site() {
		return self::clean_site( (array) get_option( self::OPTION . '@captcha', array() ) );
	}

	/** Change the choices of the site. */
	public static function save_site( array $raw ) {
		update_option( self::OPTION . '@captcha', self::clean_site( $raw + self::site() ), true );
		return self::site();
	}

	private static function clean_site( array $raw ) {
		return array(
			'provider' => Cleaner::choice( Cleaner::at( $raw, 'provider' ), array_merge( array( '' ), self::captchas() ) ),
			'load'     => Cleaner::choice( Cleaner::at( $raw, 'load' ), self::LOADS ),
			'on_down'  => Cleaner::choice( Cleaner::at( $raw, 'on_down' ), array( 'challenge', 'quarantine' ) ),
			'akismet'  => rest_sanitize_boolean( is_scalar( Cleaner::at( $raw, 'akismet', false ) ) ? Cleaner::at( $raw, 'akismet', false ) : false ),
		);
	}

	/** The group "captcha" of the settings of a form. */
	public static function clean( array $raw ) {
		$score = Cleaner::at( $raw, 'score', 0.5 );
		$tag   = Cleaner::line( Cleaner::at( $raw, 'language' ) );
		return array(
			'provider' => Cleaner::choice( Cleaner::at( $raw, 'provider' ), array_merge( array( 'site', 'none' ), self::captchas() ) ),
			'theme'    => Cleaner::choice( Cleaner::at( $raw, 'theme' ), array( 'auto', 'light', 'dark' ) ),
			'size'     => Cleaner::choice( Cleaner::at( $raw, 'size' ), array( 'normal', 'compact', 'wide', 'invisible' ) ),
			'position' => Cleaner::choice( Cleaner::at( $raw, 'position' ), array( 'right', 'left', 'inline' ) ),
			'align'    => Cleaner::choice( Cleaner::at( $raw, 'align' ), array( 'start', 'center', 'end' ) ),
			// Empty: the language of the form.
			'language' => preg_match( '/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/D', $tag ) ? $tag : '',
			'load'     => Cleaner::choice( Cleaner::at( $raw, 'load' ), array_merge( array( 'site' ), self::LOADS ) ),
			'score'    => is_numeric( $score ) ? min( 1, max( 0, round( (float) $score, 2 ) ) ) : 0.5,
			'consent'  => Entries::cut( Cleaner::line( Cleaner::at( $raw, 'consent' ) ), 300 ),
			'akismet'  => Cleaner::choice( Cleaner::at( $raw, 'akismet' ), array( 'site', 'on', 'off' ) ),
		);
	}

	/** Its text that can be translated. */
	public static function texts( array $clean ) {
		return '' !== $clean['consent'] ? array( 'consent' => $clean['consent'] ) : array();
	}

	/** The captcha of a form, ready to use, or null. */
	public static function of( array $doc ) {
		$look = isset( $doc['settings']['captcha'] ) ? $doc['settings']['captcha'] : self::clean( array() );
		$id   = 'site' === $look['provider'] ? self::site()['provider'] : $look['provider'];
		$one  = 'akismet' === $id ? null : self::provider( $id );
		return $one && $one->configured() ? $one : null;
	}

	/** Whether Akismet reads the messages of a form. */
	public static function reads( array $doc ) {
		$choice = isset( $doc['settings']['captcha']['akismet'] ) ? $doc['settings']['captcha']['akismet'] : 'site';
		return ( 'on' === $choice || ( 'site' === $choice && self::site()['akismet'] ) ) && self::provider( 'akismet' )->configured();
	}

	/** Name of what the visitor does, signed by some services. */
	private static function action( $form_id ) {
		return 'liberonda_forms_' . (int) $form_id;
	}

	/** Prints the box above the button of a form. */
	public static function html( $html, $form_id, $context ) {
		$form = ! empty( $context['preview'] ) ? Forms::get( (int) $form_id ) : null;
		$doc  = $form ? $form['doc'] : Forms::published( (int) $form_id );
		$one  = $doc ? self::of( $doc ) : null;
		if ( ! $one ) {
			return $html;
		}
		$doc     = \Liberonda\Forms\Schema::localize( $doc, $context['lang'] );
		$look    = $doc['settings']['captcha'];
		$load    = 'site' === $look['load'] ? self::site()['load'] : $look['load'];
		$name    = $one->name();
		$consent = '' !== $look['consent']
			? $look['consent']
			/* translators: %s: name of a service such as reCAPTCHA. */
			: sprintf( __( 'To protect this form from programs we use %s. It loads content from another company, which receives your IP address.', 'liberonda-forms' ), $name );
		$config = $one->front( $look ) + array(
			'theme'    => $look['theme'],
			'size'     => $look['size'],
			'position' => $look['position'],
			'language' => '' !== $look['language'] ? $look['language'] : str_replace( '_', '-', (string) preg_replace( '/^([a-z]{2,3}(?:_[A-Z]{2})?).*$/', '$1', $context['lang'] ) ),
			'action'   => self::action( $form_id ),
			'load'     => $load,
		);
		wp_enqueue_script( 'liberonda_forms_captcha' );
		wp_enqueue_style( 'liberonda_forms_captcha', Assets::url( 'captcha', 'css' ), array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the address carries it.
		$id  = $context['instance'] . '-captcha';
		$out = '<div class="lbf-captcha lbf-captcha-' . esc_attr( $look['align'] ) . '" id="' . esc_attr( $id ) . '" data-lbf-captcha="' . esc_attr( (string) wp_json_encode( $config ) ) . '">';
		if ( 'consent' === $load ) {
			$out .= '<div class="lbf-captcha-ask" hidden><p>' . esc_html( $consent ) . '</p><button type="button" class="lbf-button-plain" data-lbf-captcha-load>' . esc_html__( 'Allow and load the check', 'liberonda-forms' ) . '</button></div>';
		}
		$out .= '<div class="lbf-captcha-box"></div>'
			. '<p class="lbf-captcha-blocked" role="status" hidden>' . esc_html__( 'The check could not be loaded. You can send the form anyway: your message will be looked at by a person first.', 'liberonda-forms' ) . '</p>'
			. '<input type="hidden" name="liberonda_forms_captcha" value=""><input type="hidden" name="liberonda_forms_captcha_state" value="">'
			. '<noscript><p>' . esc_html__( 'This form is protected by a check that needs JavaScript. Without it you can still send the form: your message will be looked at by a person first.', 'liberonda-forms' ) . '</p></noscript>'
			. '</div>';
		return $html . $out;
	}

	/**
	 * What the captcha and Akismet make of the verdict of the plugin.
	 *
	 * @param array $spam { score, reasons, action }; "error" stops the message with a text.
	 * @param array $doc  Document, with its id.
	 * @param array $data Answers.
	 * @param array $ctx  { post, meta }.
	 */
	public static function weigh( $spam, $doc, $data, $ctx ) {
		$post = $ctx['post'];
		$meta = $ctx['meta'];
		if ( ! empty( $meta['trusted'] ) || 'api' === $meta['source'] ) {
			return $spam;
		}
		$one   = self::of( $doc );
		$reads = self::reads( $doc );
		if ( ! $one && ! $reads ) {
			return $spam;
		}
		$token = isset( $post['liberonda_forms_captcha'] ) && is_string( $post['liberonda_forms_captcha'] ) ? $post['liberonda_forms_captcha'] : '';
		// A token is good for one question, but a message may be sent twice before it is stored:
		// first without the calculation, then with it. The same message has the same answer.
		$try   = isset( $post['liberonda_forms_try'] ) && is_string( $post['liberonda_forms_try'] ) ? $post['liberonda_forms_try'] : '';
		$known = 'liberonda_forms_cap_' . md5( wp_json_encode( array( $doc['id'], $try, $token, $data ) ) );
		$found = '' !== $try ? get_transient( $known ) : false;
		if ( ! is_array( $found ) ) {
			$found = $one ? self::judge( $one, $doc, $token, $post, $meta ) : array( 'pass', '' );
			if ( $reads && ! in_array( $found[0], array( 'again', 'quarantine' ), true ) && 'quarantine' !== $spam['action'] && self::provider( 'akismet' )->is_spam( $doc, $data, $meta ) ) {
				$found = array( 'quarantine', __( 'Akismet takes this entry for spam.', 'liberonda-forms' ), 'akismet' );
			}
			if ( '' !== $try && 'again' !== $found[0] ) {
				set_transient( $known, $found, 5 * MINUTE_IN_SECONDS );
			}
		}
		list( $state, $why ) = $found;
		if ( 'pass' === $state ) {
			return $spam;
		}
		if ( 'again' === $state ) {
			$spam['error'] = $why;
			return $spam;
		}
		$held              = 'quarantine' === $state;
		$spam['reasons'][] = array(
			'code'   => isset( $found[2] ) ? $found[2] : 'captcha',
			'points' => $held ? 50 : 0,
			'text'   => $why,
		);
		if ( $held ) {
			$spam['action'] = 'quarantine';
			$spam['score']  = min( 100, $spam['score'] + 50 );
		} elseif ( 'accept' === $spam['action'] ) {
			$spam['action'] = 'challenge';
		}
		return $spam;
	}

	/** Array of pass, again, challenge or quarantine, and why. */
	private static function judge( Provider $one, array $doc, $token, array $post, array $meta ) {
		$name = $one->name();
		if ( '' === $token ) {
			if ( ! $meta['js'] ) {
				/* translators: %s: name of a service. */
				return array( 'quarantine', sprintf( __( 'Sent without JavaScript, so %s could not look at it.', 'liberonda-forms' ), $name ) );
			}
			if ( isset( $post['liberonda_forms_captcha_state'] ) && 'blocked' === $post['liberonda_forms_captcha_state'] ) {
				/* translators: %s: name of a service. */
				return array( 'quarantine', sprintf( __( 'The browser says that it could not load %s.', 'liberonda-forms' ), $name ) );
			}
			return array( 'again', __( 'Please complete the check that you are not a robot.', 'liberonda-forms' ) );
		}
		if ( ! $one::is_token( $token ) ) {
			/* translators: %s: name of a service. */
			return array( 'quarantine', sprintf( __( 'What was sent as the check of %s is not one, so it was not asked.', 'liberonda-forms' ), $name ) );
		}
		$result = Library::guarded(
			static function () use ( $one, $token, $doc ) {
				return $one->verify( $token, self::action( $doc['id'] ) );
			}
		);
		if ( is_wp_error( $result ) ) {
			$result = array(
				'state' => 'down',
				'why'   => $result->get_error_message(),
				'keys'  => false,
			);
		}
		if ( 'again' === $result['state'] ) {
			return $meta['js']
				? array( 'again', __( 'The check has expired or was not accepted. Please complete it again.', 'liberonda-forms' ) )
				/* translators: %s: name of a service. */
				: array( 'quarantine', sprintf( __( '%s did not accept the check.', 'liberonda-forms' ), $name ) );
		}
		if ( 'down' === $result['state'] ) {
			$why = Library::clean_error( $one, $result['why'] );
			if ( ! empty( $result['keys'] ) ) {
				// The owner sees it on the page of the integrations.
				$one->remember( array( 'error' => $why ) );
			}
			/* translators: 1: name of a service, 2: reason. */
			return array( self::site()['on_down'], trim( sprintf( __( '%1$s could not be asked. %2$s', 'liberonda-forms' ), $name, $why ) ) );
		}
		if ( $one->state( 'error' ) ) {
			$one->remember( array( 'error' => null ) );
		}
		if ( 'fail' === $result['state'] ) {
			return array( 'quarantine', $name . ': ' . $result['why'] );
		}
		$least = $doc['settings']['captcha']['score'];
		if ( null !== $result['score'] && $one::SCORED && $result['score'] < $least ) {
			/* translators: 1: name of a service, 2: score, 3: least score. */
			return array( 'quarantine', sprintf( __( '%1$s gave a score of %2$s, and this form asks for %3$s.', 'liberonda-forms' ), $name, number_format_i18n( $result['score'], 1 ), number_format_i18n( $least, 1 ) ) );
		}
		return array( 'pass', '' );
	}

	/** What the panel needs. */
	public static function panel_data() {
		$out = array();
		foreach ( self::captchas() as $id ) {
			$one    = self::provider( $id );
			$out[] = array(
				'id'         => $id,
				'name'       => $one->name(),
				'configured' => $one->configured(),
				'looks'      => $one::LOOKS,
			);
		}
		return array(
			'providers' => $out,
			'site'      => self::site(),
			'akismet'   => self::provider( 'akismet' )->configured(),
		);
	}
}
