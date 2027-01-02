<?php
/**
 * The translations of a form, for the editor, a translator and other plugins.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Reading needs no capability here: whoever calls it decides. Saving does, and it changes
 * nothing of a form but its translations.
 */
class Translations {

	/** Whether the current user may write translations. */
	public static function can() {
		return current_user_can( 'liberonda_forms_manage_forms' ) || current_user_can( 'liberonda_forms_translate_forms' );
	}

	/**
	 * The sentences of a form in its main language.
	 *
	 * @return array Path => { text, hash, label for people, html }.
	 */
	public static function texts( $form_id ): array {
		$form = Forms::get( $form_id );
		return $form ? self::describe( $form['doc'] ) : array();
	}

	/**
	 * The translations of a form in one language, stale ones included.
	 *
	 * @return array Path => { text, pending: the original changed since it was made }.
	 */
	public static function get( $form_id, $locale ): array {
		$form   = Forms::get( $form_id );
		$locale = is_string( $locale ) ? $locale : '';
		$out    = array();
		foreach ( $form ? Schema::texts( $form['doc'] ) : array() as $path => $source ) {
			$text = isset( $form['doc']['translations'][ $locale ][ $path ] ) ? (string) $form['doc']['translations'][ $locale ][ $path ] : '';
			if ( '' !== $text ) {
				$out[ $path ] = array(
					'text'    => $text,
					'pending' => self::stale( $form['doc'], $locale, $path, $source ),
				);
			}
		}
		return $out;
	}

	/**
	 * The standard words of the plugin in a form, with the translation written for this form, if any.
	 *
	 * @return array Path => { group, what, source, standard, hash, text, pending }.
	 */
	public static function standard( array $doc, $locale ): array {
		$out = array();
		foreach ( Standard_Texts::of( $doc, $locale ) as $path => $row ) {
			$text         = isset( $doc['translations'][ $locale ][ $path ] ) ? (string) $doc['translations'][ $locale ][ $path ] : '';
			$out[ $path ] = $row + array(
				'hash'    => Schema::source_hash( '' ),
				'text'    => $text,
				'pending' => '' !== $text && self::stale( $doc, $locale, $path, '' ),
			);
		}
		return $out;
	}

	/**
	 * How far each language is.
	 *
	 * @param int      $form_id Form.
	 * @param string[] $locales Languages; empty for those of the site and of the form.
	 * @return array Locale => { done, pending, missing }.
	 */
	public static function status( $form_id, array $locales = array() ): array {
		$form = Forms::get( $form_id );
		return $form ? self::count( $form['doc'], $locales ? $locales : self::targets( $form['doc'] ) ) : array();
	}

	/** As status(), for a document that was already read. */
	public static function count( array $doc, array $locales ): array {
		$texts = Schema::texts( $doc );
		$out   = array();
		foreach ( array_filter( $locales, 'is_string' ) as $locale ) {
			$row = array(
				'done'    => 0,
				'pending' => 0,
				'missing' => 0,
			);
			foreach ( $texts as $path => $source ) {
				if ( empty( $doc['translations'][ $locale ][ $path ] ) ) {
					++$row['missing'];
				} else {
					++$row[ self::stale( $doc, $locale, $path, $source ) ? 'pending' : 'done' ];
				}
			}
			$out[ $locale ] = $row;
		}
		return $out;
	}

	/** The languages a form can be translated into: of the site, of the form, already started. */
	public static function targets( array $doc ): array {
		$main = isset( $doc['language'] ) && $doc['language'] ? $doc['language'] : get_locale();
		$all  = array_merge(
			array_keys( Languages::site() ),
			isset( $doc['languages'] ) ? (array) $doc['languages'] : array(),
			isset( $doc['translations'] ) ? array_keys( (array) $doc['translations'] ) : array()
		);
		return array_values( array_diff( array_unique( $all ), array( $main ) ) );
	}

	/**
	 * Which of these translations cannot be kept, and why: see Translation_Shape. save() asks by
	 * itself; other roads that write translations ask here.
	 *
	 * @param array  $doc    Form in its main language.
	 * @param string $locale Language of the texts.
	 * @param array  $pairs  Path => translation. Paths the form has not are left to the caller.
	 * @return array Path => reason; empty when all are fine.
	 */
	public static function refusals( array $doc, $locale, array $pairs ): array {
		$texts = Schema::texts( $doc ) + Standard_Texts::paths( $doc );
		$had   = isset( $doc['translations'][ (string) $locale ] ) ? (array) $doc['translations'][ (string) $locale ] : array();
		$out   = array();
		foreach ( $pairs as $path => $text ) {
			if ( ! isset( $texts[ $path ] ) ) {
				continue;
			}
			if ( ! is_string( $text ) ) {
				$out[ $path ] = __( 'A translation is a text.', 'liberonda-forms' );
				continue;
			}
			// What is stored already was accepted when it was written.
			if ( '' === trim( $text ) || ( isset( $had[ $path ] ) && $had[ $path ] === $text ) ) {
				continue;
			}
			$why = Translation_Shape::problem( $texts[ $path ], $text );
			if ( '' !== $why ) {
				$out[ $path ] = $why;
			}
		}
		return $out;
	}

	/**
	 * Write translations of some sentences. An empty text removes one.
	 *
	 * @param int    $form_id     Form.
	 * @param string $locale      Language, not the main one.
	 * @param array  $pairs       Path => translation.
	 * @param array  $source_hash Path => hash (see texts()) of the original that was translated.
	 *                            A sentence without one is taken as made from the present original.
	 * @param string $revision    The revision that was read, or '' for any.
	 * @return true|\WP_Error liberonda_forms_forbidden, liberonda_forms_not_found, liberonda_forms_bad_language, liberonda_forms_conflict,
	 *                        liberonda_forms_not_saved; liberonda_forms_unknown_text, liberonda_forms_source_changed and liberonda_forms_refused
	 *                        with data "paths" (path => reason). An error means nothing was saved.
	 */
	public static function save( $form_id, $locale, array $pairs, array $source_hash = array(), $revision = '' ) {
		if ( ! self::can() ) {
			return self::error( 'liberonda_forms_forbidden', __( 'You may not translate forms.', 'liberonda-forms' ), 403 );
		}
		// Another save between reading and writing: read again, once or twice.
		for ( $try = 0; $try < 3; $try++ ) {
			$form = Forms::get( $form_id );
			if ( ! $form ) {
				return self::error( 'liberonda_forms_not_found', __( 'This form does not exist.', 'liberonda-forms' ), 404 );
			}
			if ( '' !== (string) $revision && $revision !== $form['revision'] ) {
				return Rest::error( 'liberonda_forms_conflict', __( 'The form was changed in the meantime. Load it again.', 'liberonda-forms' ), 409 );
			}
			$doc = $form['doc'];
			if ( '' === Cleaner::locale( $locale ) || $locale === $doc['language'] ) {
				return self::error( 'liberonda_forms_bad_language', __( 'This is not a language to translate into.', 'liberonda-forms' ), 400 );
			}
			$texts   = Schema::texts( $doc ) + Standard_Texts::paths( $doc );
			$changed = array();
			foreach ( $pairs as $path => $text ) {
				if ( ! isset( $texts[ $path ] ) || ! is_string( $text ) ) {
					return self::refused( 'liberonda_forms_unknown_text', __( 'The form has no such sentence.', 'liberonda-forms' ), 400, array( (string) $path => __( 'The form has no such sentence.', 'liberonda-forms' ) ) );
				}
				if ( isset( $source_hash[ $path ] ) && '' !== $source_hash[ $path ] && Schema::source_hash( $texts[ $path ] ) !== $source_hash[ $path ] ) {
					$changed[ $path ] = __( 'The original text was changed in the meantime.', 'liberonda-forms' );
				}
			}
			if ( $changed ) {
				return self::refused( 'liberonda_forms_source_changed', __( 'The original text was changed in the meantime. Load it again.', 'liberonda-forms' ), 409, $changed );
			}
			$refused = self::refusals( $doc, $locale, $pairs );
			if ( $refused ) {
				return self::refused( 'liberonda_forms_refused', __( 'Some translations hold more than their original and were not saved.', 'liberonda-forms' ), 400, $refused );
			}
			foreach ( $pairs as $path => $text ) {
				if ( '' === trim( $text ) ) {
					unset( $doc['translations'][ $locale ][ $path ], $doc['translation_sources'][ $locale ][ $path ] );
				} else {
					$doc['translations'][ $locale ][ $path ]        = $text;
					$doc['translation_sources'][ $locale ][ $path ] = Schema::source_hash( $texts[ $path ] );
				}
			}
			$replaced = self::replaced_consents( $form, $locale, $pairs );
			// Visitors see the published version. It is renewed only when nothing else waits in the
			// draft: a translator never publishes somebody's unfinished changes.
			if ( Forms::save( $form_id, $doc, $form['revision'], true ) ) {
				/* translators: 1: language, 2: number of texts. */
				Form_Log::add( $form_id, sprintf( __( 'Translation %1$s saved, texts: %2$d.', 'liberonda-forms' ), $locale, count( $pairs ) ) );
				foreach ( $replaced as $path => $old ) {
					/* translators: 1: language, 2: path of a text, 3: the text before. */
					Form_Log::add( $form_id, sprintf( __( 'Published consent, translation %1$s of "%2$s" replaced. It was: %3$s', 'liberonda-forms' ), $locale, $path, $old ) );
				}
				return true;
			}
		}
		return self::error( 'liberonda_forms_not_saved', __( 'The translation could not be saved. Please try again.', 'liberonda-forms' ), 500 );
	}

	/** What visitors agreed to in this language and would not read any more: path => text. */
	private static function replaced_consents( array $form, $locale, array $pairs ) {
		$live = $form['version'] ? Forms::version( $form['id'], $form['version'] ) : null;
		$out  = array();
		foreach ( $live ? Repeater\Rows::placed( $live['fields'] ) : array() as $prefix => $field ) {
			$type = Fields::get( $field['type'] );
			if ( ! $type || 'consent' !== $type->group() ) {
				continue;
			}
			foreach ( $pairs as $path => $text ) {
				$old = isset( $live['translations'][ $locale ][ $path ] ) ? $live['translations'][ $locale ][ $path ] : '';
				if ( 0 === strpos( $path, $prefix ) && '' !== $old && $old !== $text ) {
					$out[ $path ] = $old;
				}
			}
		}
		return $out;
	}

	/** Each sentence with its mark and a name a person understands. */
	public static function describe( array $doc ): array {
		$names = array();
		foreach ( Repeater\Rows::flat( (array) $doc['fields'] ) as $field ) {
			$label                  = isset( $field['label'] ) ? trim( wp_strip_all_tags( (string) $field['label'] ) ) : '';
			$names[ $field['key'] ] = '' !== $label ? $label : $field['key'];
		}
		$out = array();
		foreach ( Schema::texts( $doc ) as $path => $text ) {
			$out[ $path ] = array(
				'text'  => $text,
				'hash'  => Schema::source_hash( $text ),
				'label' => self::label( $path, $names ),
				'html'  => (bool) preg_match( '/^(notification\.[^.]+\.(?:message|blocks\.[^.]+\.html)|confirmation\.[^.]+\.message|settings\.limit\.message|settings\.limits\.[a-z]+_message|field\.[a-z0-9_]+\.(?:fields\.[a-z0-9_]+\.)?(content|help))$/D', $path ),
			);
		}
		return $out;
	}

	private static function label( $path, array $names ) {
		$settings = array(
			'title'                  => __( 'Form title', 'liberonda-forms' ),
			'settings.submit'        => __( 'Send button', 'liberonda-forms' ),
			'settings.next'          => __( 'Next button', 'liberonda-forms' ),
			'settings.back'          => __( 'Back button', 'liberonda-forms' ),
			'settings.limit.message' => __( 'Message when the form is closed', 'liberonda-forms' ),
		);
		if ( isset( $settings[ $path ] ) ) {
			return $settings[ $path ];
		}
		if ( 0 === strpos( $path, 'settings.limits.' ) ) {
			return '_button' === substr( $path, -7 ) ? __( 'Button when the form is closed', 'liberonda-forms' ) : __( 'Message when the form cannot be sent', 'liberonda-forms' );
		}
		$parts = explode( '.', preg_replace( '/^field\.[a-z0-9_]+\.fields\./', 'field.', $path ), 4 );
		if ( 'notification' === $parts[0] ) {
			return 'subject' === end( $parts ) ? __( 'E-mail subject', 'liberonda-forms' ) : __( 'E-mail text', 'liberonda-forms' );
		}
		if ( 'confirmation' === $parts[0] ) {
			return __( 'Message after sending', 'liberonda-forms' );
		}
		$name  = isset( $parts[1], $names[ $parts[1] ] ) ? $names[ $parts[1] ] : $path;
		$kinds = array(
			'label'       => __( 'Label', 'liberonda-forms' ),
			'help'        => __( 'Help text', 'liberonda-forms' ),
			'placeholder' => __( 'Placeholder', 'liberonda-forms' ),
			'content'     => __( 'Content', 'liberonda-forms' ),
			'option'      => __( 'Choice', 'liberonda-forms' ),
			'error'       => __( 'Error message', 'liberonda-forms' ),
			'row_title'   => __( 'Title of each one', 'liberonda-forms' ),
			'add_text'    => __( 'Text of the add button', 'liberonda-forms' ),
		);
		$kind  = isset( $parts[2] ) ? $parts[2] : '';
		return $name . ': ' . ( isset( $kinds[ $kind ] ) ? $kinds[ $kind ] : $kind );
	}

	private static function stale( array $doc, $locale, $path, $source ) {
		return isset( $doc['translation_sources'][ $locale ][ $path ] ) && Schema::source_hash( $source ) !== $doc['translation_sources'][ $locale ][ $path ];
	}

	/** An error that names each text and why: "paths" for other plugins, "refused" for the panel. */
	private static function refused( $code, $message, $status, array $paths ) {
		return self::error(
			$code,
			$message,
			$status,
			array(
				'paths'   => $paths,
				'refused' => $paths,
			)
		);
	}

	private static function error( $code, $message, $status, array $data = array() ) {
		return Rest::error( $code, $message, $status, $data );
	}
}
