<?php
/**
 * Routes for a translator: translations and nothing else of a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Open to liberonda_forms_translate_forms and liberonda_forms_manage_forms.
 */
class Rest_Translations {

	/** Most sentences and bytes of one request for proposals. */
	const MAX_TEXTS = 300;
	const MAX_BYTES = 100000;

	/** Register the routes. */
	public static function routes() {
		$may = array( Translations::class, 'can' );
		$one = '/forms/(?P<id>\d{1,10})/translations';
		Rest::route( '/translations', 'GET', array( self::class, 'index' ), $may );
		Rest::route( $one, 'GET', array( self::class, 'show' ), $may );
		Rest::route( $one, 'PUT', array( self::class, 'update' ), $may );
		Rest::route( $one . '/propose', 'POST', array( self::class, 'propose' ), $may );
	}

	/** GET translations: the forms there are to translate. */
	public static function index() {
		$out = array();
		foreach ( Forms::all() as $form ) {
			$out[] = array(
				'id'        => $form['id'],
				'title'     => $form['title'],
				'language'  => $form['doc']['language'],
				'languages' => Translations::count( $form['doc'], Translations::targets( $form['doc'] ) ),
			);
		}
		return array( 'forms' => $out );
	}

	/** GET forms/{id}/translations?lang=: the sentences with their translation in one language. */
	public static function show( \WP_REST_Request $request ) {
		$form = Forms::get( (int) $request['id'] );
		if ( ! $form ) {
			return Rest::error( 'liberonda_forms_not_found', __( 'This form does not exist.', 'liberonda-forms' ), 404 );
		}
		$targets = Translations::targets( $form['doc'] );
		$locale  = is_string( $request['lang'] ) && '' !== $request['lang'] ? $request['lang'] : (string) reset( $targets );
		$done    = Translations::get( $form['id'], $locale );
		$texts   = array();
		foreach ( Translations::describe( $form['doc'] ) as $path => $row ) {
			$texts[ $path ] = array(
				'label'   => $row['label'],
				'source'  => $row['text'],
				'hash'    => $row['hash'],
				'html'    => $row['html'],
				'text'    => isset( $done[ $path ] ) ? $done[ $path ]['text'] : '',
				'pending' => ! empty( $done[ $path ]['pending'] ),
			);
		}
		$names = Languages::site();
		return array(
			'id'          => $form['id'],
			'title'       => $form['title'],
			'revision'    => $form['revision'],
			'language'    => $form['doc']['language'],
			'lang'        => $locale,
			'names'       => (object) array_intersect_key( $names, array_flip( $targets ) ),
			'languages'   => (object) Translations::count( $form['doc'], $targets ),
			'can_propose' => self::proposes(),
			'texts'       => (object) $texts,
			'standard'    => (object) ( '' !== Cleaner::locale( $locale ) && $locale !== $form['doc']['language'] ? Translations::standard( $form['doc'], $locale ) : array() ),
		);
	}

	/** PUT forms/{id}/translations: { lang, texts: path => translation, sources: path => hash, revision }. */
	public static function update( \WP_REST_Request $request ) {
		$lang  = $request['lang'];
		$texts = $request['texts'];
		if ( ! is_string( $lang ) || ! is_array( $texts ) ) {
			return Rest::error( 'liberonda_forms_bad_request', __( 'Language and texts are needed.', 'liberonda-forms' ), 400 );
		}
		$done = Translations::save( (int) $request['id'], $lang, $texts, array_filter( (array) $request['sources'], 'is_string' ), (string) $request['revision'] );
		return is_wp_error( $done ) ? $done : self::show( $request );
	}

	/**
	 * POST forms/{id}/translations/propose: { lang, texts?: key => original }. Saves nothing.
	 * Without texts, proposes for what is missing or pending in the stored form.
	 */
	public static function propose( \WP_REST_Request $request ) {
		$form = Forms::get( (int) $request['id'] );
		$lang = $request['lang'];
		if ( ! $form || ! is_string( $lang ) || '' === Cleaner::locale( $lang ) || $lang === $form['doc']['language'] ) {
			return Rest::error( 'liberonda_forms_bad_request', __( 'This is not a language to translate into.', 'liberonda-forms' ), 400 );
		}
		$texts = $request['texts'];
		if ( ! is_array( $texts ) ) {
			$done  = Translations::get( $form['id'], $lang );
			$texts = array();
			foreach ( Schema::texts( $form['doc'] ) as $path => $source ) {
				if ( ! isset( $done[ $path ] ) || $done[ $path ]['pending'] ) {
					$texts[ $path ] = $source;
				}
			}
		}
		$texts = array_filter( $texts, 'is_string' );
		if ( count( $texts ) > self::MAX_TEXTS || strlen( implode( '', $texts ) ) > self::MAX_BYTES ) {
			return Rest::error( 'liberonda_forms_too_much', __( 'Too many texts at once. Translate fewer of them.', 'liberonda-forms' ), 400 );
		}
		if ( ! self::proposes() ) {
			return Rest::error( 'liberonda_forms_no_translator', __( 'This site has no plugin that can propose translations.', 'liberonda-forms' ), 501 );
		}
		$code = Languages::code( $lang );
		$from = Languages::code( $form['doc']['language'] );
		$made = $texts ? self::translate( $code, $texts, $from ) : array();
		if ( is_wp_error( $made ) ) {
			return Rest::error( 'liberonda_forms_translation_failed', $made->get_error_message(), 502 );
		}
		return array(
			'lang'  => $lang,
			'texts' => (object) array_filter( array_intersect_key( (array) $made, $texts ), 'is_string' ),
		);
	}

	private static function proposes() {
		// Liberonda Translate asks its own capability: a service can cost money.
		return has_filter( 'liberonda_forms_translate_texts' ) || ( is_callable( array( 'Liberonda\\Translate\\API', 'translate_texts' ) ) && current_user_can( 'liberonda_translate_translate' ) );
	}

	/** By the filter liberonda_forms_translate_texts, else by Liberonda Translate. */
	private static function translate( $code, array $texts, $from ) {
		$made = apply_filters( 'liberonda_forms_translate_texts', null, $code, $texts, $from );
		if ( null !== $made ) {
			return $made;
		}
		return is_callable( array( 'Liberonda\\Translate\\API', 'translate_texts' ) ) ? \Liberonda\Translate\API::translate_texts( $code, $texts, $from ) : array();
	}
}
