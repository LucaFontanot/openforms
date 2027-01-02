<?php
/**
 * What an assistant may change.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * A list of what is allowed: a setting that is not named here is refused until somebody adds it
 * on purpose. An assistant builds forms; a person decides where answers go, what is sensitive
 * and what visitors consent to.
 *
 * @internal
 */
class Abilities_Guard {

	/** A new form may be told to the site itself, and nobody else. */
	const OWN_ADDRESS = '{site:email}';

	/** Parts of a document that are free. translation_sources and schema are bookkeeping. */
	const OPEN_PARTS = array( 'schema', 'title', 'language', 'languages', 'translations', 'translation_sources', 'design' );

	/** Settings that are words or looks. Of "limit" only its message. */
	const OPEN_SETTINGS = array( 'submit', 'next', 'back', 'progress', 'label_position', 'required_mark' );

	/** Settings of fields, of every type Liberonda Forms has. */
	const OPEN_FIELD = array(
		// Common to all.
		'id',
		'key',
		'type',
		'label',
		'help',
		'placeholder',
		'default',
		'required',
		'width',
		'label_position',
		'class',
		'sensitive',
		'errors',
		'logic',
		'options',
		'prefill',
		'icon',
		'icon_position',
		'tooltip',
		'help_position',
		'part_labels',
		'part_placeholders',
		'style',
		// Of some types.
		'other',
		'other_label',
		'min_choices',
		'max_choices',
		'layout',
		'privacy_url',
		'terms_url',
		'countries',
		'country',
		'country_mode',
		'country_field',
		'show_line2',
		'min',
		'max',
		'decimals',
		'currency',
		'confirm',
		'source',
		'param',
		'content',
		'show_prefix',
		'show_middle',
		'require_both',
		'mask',
		'minlength',
		'maxlength',
		'rows',
		'step',
		'autocomplete',
		// Not here on purpose: choices taken from the site, answers accepted once, patterns, what is
		// read from the account of the visitor, and which addresses or cards are refused.
		'ask_line1',
		'ask_line2',
		'ask_city',
		'ask_state',
		'ask_postcode',
		'sub_labels',
		'part_layout',
		'name_format',
		'titles',
		'show_suffix',
		'name_required',
		'name_order',
		'none',
		'none_label',
		'select_all',
		'shuffle',
		'display',
		'check_mark',
		'image_ratio',
		'searchable',
		'thousands',
		'stepper',
		'step_by',
		'before_text',
		'after_text',
		'currency_look',
		'currency_side',
		'with_time',
		'time_min',
		'time_max',
		'time_step',
		'blocked_days',
		'blocked_dates',
		'date_look',
		'min_days',
		'max_days',
		'time_look',
		'suggest_domain',
		'must_have',
		'show_button',
		'strength',
		'detect_country',
		'phone_look',
		'auto_grow',
		'min_words',
		'max_words',
		'toolbar',
		'text_kind',
		'code_country',
		'transform',
		'suggestions',
		'yes_label',
		'no_label',
		// Of files, prices, ratings, tables, totals and what stands between the fields. Where files go
		// ("attach", "media") is for a person.
		'product_field',
		'price',
		'image',
		'sold',
		'one_of',
		'prefix',
		'suffix',
		'bubble',
		'show_ends',
		'symbol',
		'symbol_icon',
		'points',
		'half',
		'point_names',
		'symbol_size',
		'symbol_color',
		'low_label',
		'high_label',
		'tones',
		'on_text',
		'off_text',
		'amount',
		'swatches',
		'only_swatches',
		'matrix_rows',
		'row_answer',
		'striped',
		'formula',
		'hide',
		'total',
		'format',
		'total_look',
		'padding',
		'start_at',
		'level',
		'text_align',
		'tone',
		'alt',
		'caption',
		'link_url',
		'image_width',
		'rounded',
		'video_url',
		'ratio',
		'map_source',
		'map_address',
		'map_point',
		'zoom',
		'map_height',
		'line_style',
		'line_width',
		'line_color',
		'space_height',
		'wide_only',
		'new_tab',
		'button_look',
		'kinds',
		'extensions',
		'max_size',
		'max_files',
		'min_files',
		'max_side',
		'camera',
		'drop_text',
		'sign_with',
		'pen_color',
		'pad_height',
		// Of groups that repeat. The fields in them are judged one by one.
		'fields',
		'row_title',
		'add_text',
		'start_rows',
		'min_rows',
		'max_rows',
		'rows_from',
	);

	/** What of a notification is words. */
	const NOTIFICATION_WORDS = array( 'name', 'subject', 'message', 'preheader' );

	/** What of a confirmation an assistant may write. "type" is judged with the redirects. */
	const CONFIRMATION_WORDS = array( 'id', 'type', 'name', 'message', 'when' );

	/** What of a field only changes how it looks, or how its errors read. */
	const LOOKS = array( 'width', 'label_position', 'class', 'placeholder', 'icon', 'icon_position', 'tooltip', 'help_position', 'part_labels', 'part_placeholders', 'style', 'sub_labels', 'part_layout', 'display', 'check_mark', 'image_ratio', 'date_look', 'time_look', 'phone_look', 'searchable' );

	/**
	 * Refuses a change. Documents are sanitised ones.
	 *
	 * @param array|null $base     What the change starts from; null for a form that was never published
	 *                             and is made or first published now.
	 * @param array      $after    What would be saved or published.
	 * @param array[]    $versions Every published version of the form.
	 * @param bool       $publishing True for a publication: what is in a form never published was
	 *                               judged when it was written, or a person wrote it.
	 * @return \WP_Error|null
	 */
	public static function refuse( $base, array $after, array $versions = array(), $publishing = false ) {
		$new = null === $base;
		if ( $new ) {
			$base           = Schema::sanitize( array() );
			$base['fields'] = array();
		}
		// As they are, for what needs the real places; then with the fields of each group beside the others.
		$whole    = array( $base, $after );
		$base     = Repeater\Rows::level( $base );
		$after    = Repeater\Rows::level( $after );
		$versions = array_map( array( Repeater\Rows::class, 'level' ), $versions );
		// The number of a published version is not part of the document.
		unset( $base['version'], $after['version'] );
		foreach ( array_keys( $base + $after ) as $part ) {
			if ( in_array( $part, self::OPEN_PARTS, true ) || in_array( $part, array( 'fields', 'settings', 'notifications', 'confirmations' ), true ) ) {
				continue;
			}
			if ( 'integrations' === $part ) {
				if ( self::differs( (array) self::at( $base, $part ), (array) self::at( $after, $part ) ) ) {
					return self::no( 'integrations', __( 'a person connects a form to other services', 'liberonda-forms' ) );
				}
			} elseif ( self::differs( self::at( $base, $part ), self::at( $after, $part ) ) ) {
				return self::no( $part, __( 'it is not among the things an assistant may change', 'liberonda-forms' ) );
			}
		}
		$error = self::settings( (array) $base['settings'], (array) $after['settings'] );
		$error = $error ? $error : Media_Check::refused( $after, $base );
		$error = $error ? $error : ( $new ? self::first_notifications( $whole[1] ) : self::notifications( $base, $after ) );
		$error = $error ? $error : self::confirmations( $new ? array() : $base['confirmations'], $after['confirmations'] );
		$error = $error ? $error : self::fields( $base, $after );
		$error = $error ? $error : self::sensitive( $base, $after, $versions );
		if ( ! $new || ! $publishing ) {
			$error = $error ? $error : Abilities_Kept::visible_consents( $base, $after );
			$error = $error ? $error : Abilities_Flow::refuse( $base, $after, $versions );
			$error = $error ? $error : self::preset_addresses( $base, $after );
			$error = $error ? $error : Abilities_Markup::refuse( $base, $after );
		}
		if ( ! $new ) {
			$error = $error ? $error : Abilities_Kept::consents( $base, $after, $versions );
			$error = $error ? $error : Abilities_Kept::deciding( $base, $after, $versions );
		}
		if ( ! $error && array_diff( Abilities_Text::tagged( $after ), Abilities_Text::tagged( $base ) ) ) {
			$error = self::no( __( 'a link or address with a {tag}', 'liberonda-forms' ), __( 'it would send answers to whoever owns the address', 'liberonda-forms' ) );
		}
		if ( ! $error && ( ! $new || ! $publishing ) && self::addresses_added( $base, $after ) ) {
			$error = self::no( 'title', __( 'the title is shown in e-mails and pages: a person writes an address in it', 'liberonda-forms' ) );
		}
		return $error ? $error : self::translations( $whole[0], $whole[1] );
	}

	/**
	 * Keys that are sensitive in any of these documents: what was once sensitive stays so. A group
	 * with a sensitive field in its rows is among them.
	 *
	 * @param array[] $docs Documents.
	 * @return string[]
	 */
	public static function sensitive_keys( array $docs ) {
		$keys = array();
		foreach ( $docs as $doc ) {
			$doc = Repeater\Rows::level( $doc );
			foreach ( isset( $doc['fields'] ) ? (array) $doc['fields'] : array() as $field ) {
				if ( self::hidden( $field ) ) {
					$keys[ $field['key'] ] = true;
				}
			}
			foreach ( isset( $doc['fields'] ) ? (array) $doc['fields'] : array() as $field ) {
				if ( 'repeater' === $field['type'] && array_intersect_key( array_flip( explode( ' ', (string) $field['fields'] ) ), $keys ) ) {
					$keys[ $field['key'] ] = true;
				}
			}
		}
		return array_map( 'strval', array_keys( $keys ) );
	}

	/** Every published version of a form. */
	public static function versions( $form_id ) {
		$form = Forms::get( $form_id );
		$out  = array();
		for ( $n = 1; $form && $n <= $form['version']; $n++ ) {
			$doc = Forms::version( $form_id, $n );
			if ( $doc ) {
				$out[] = $doc;
			}
		}
		return $out;
	}

	/** Whether a title, in any language, got an address it did not have. */
	private static function addresses_added( array $base, array $after ) {
		$titles = static function ( array $doc ) {
			$found = Abilities_Text::addresses( $doc['title'] );
			foreach ( (array) self::at( $doc, 'translations' ) as $texts ) {
				$texts = (array) $texts;
				$found = array_merge( $found, isset( $texts['title'] ) ? Abilities_Text::addresses( $texts['title'] ) : array() );
			}
			return $found;
		};
		return (bool) array_diff( $titles( $after ), $titles( $base ) );
	}

	/** What fills a field without the visitor: its start value and its "set" rules. */
	public static function preset( array $field ) {
		$sets = array();
		foreach ( $field['logic'] as $rule ) {
			if ( 'set' === $rule['action'] ) {
				$sets[] = $rule;
			}
		}
		return array( $field['default'], $sets );
	}

	/** A value set in advance on an address would send e-mails to it, now or later. */
	private static function preset_addresses( array $base, array $after ) {
		$old    = array_column( $base['fields'], null, 'id' );
		foreach ( $after['fields'] as $field ) {
			if ( 'email' !== $field['type'] ) {
				continue;
			}
			$had = isset( $old[ $field['id'] ] ) && 'email' === $old[ $field['id'] ]['type'] ? self::preset( $old[ $field['id'] ] ) : array( '', array() );
			if ( self::differs( $had, self::preset( $field ) ) ) {
				return self::no( "field.{$field['key']}", __( 'an assistant sets no initial value and no "set" rule on an e-mail field', 'liberonda-forms' ) );
			}
		}
		return null;
	}

	private static function settings( array $base, array $after ) {
		foreach ( array_keys( $base + $after ) as $key ) {
			$one = self::at( $base, $key );
			$two = self::at( $after, $key );
			if ( 'limit' === $key ) {
				$one = array_diff_key( (array) $one, array( 'message' => 1 ) );
				$two = array_diff_key( (array) $two, array( 'message' => 1 ) );
			}
			if ( ! in_array( $key, self::OPEN_SETTINGS, true ) && self::differs( $one, $two ) ) {
				return self::no( "settings.$key", __( 'it decides where answers go, what is kept or who can send the form', 'liberonda-forms' ) );
			}
		}
		return null;
	}

	/** A new form tells the site itself, always and nobody else. */
	private static function first_notifications( array $after ) {
		$emails = array( '' );
		foreach ( $after['fields'] as $field ) {
			if ( 'email' === $field['type'] ) {
				$emails[] = $field['key'];
			}
		}
		foreach ( $after['notifications'] as $item ) {
			$usual = array( self::OWN_ADDRESS ) === $item['to'] && ! $item['cc'] && ! $item['bcc'] && ! $item['routes'] && null === $item['when'] && $item['enabled']
				&& in_array( $item['reply_to'], $emails, true ) && ! Abilities_Text::addresses( $item['subject'] . ' ' . $item['message'] . ' ' . $item['preheader'] )
				&& ! self::differs( Mail_Design::options( array( 'preheader' => $item['preheader'] ) ), array_intersect_key( $item, Mail_Design::options( array() ) ) );
			if ( ! $usual ) {
				/* translators: %s: {site:email}. */
				return self::no( 'notifications', sprintf( __( 'a new form sends its e-mail to %s, always, with no copies, rules or addresses in the text', 'liberonda-forms' ), self::OWN_ADDRESS ) );
			}
		}
		return null;
	}

	/** The e-mails that are there stay; only their words change, without new tags or addresses. */
	private static function notifications( array $base, array $after ) {
		$words = array_flip( self::NOTIFICATION_WORDS );
		$old   = array_column( $base['notifications'], null, 'id' );
		$new   = array_column( $after['notifications'], null, 'id' );
		$why   = __( 'who gets an e-mail, and when, is set by a person (keep the "id" of the e-mails you send back)', 'liberonda-forms' );
		if ( array_diff_key( $old, $new ) || array_diff_key( $new, $old ) ) {
			return self::no( 'notifications', $why );
		}
		foreach ( $new as $id => $item ) {
			if ( self::differs( array_diff_key( $old[ $id ], $words ), array_diff_key( $item, $words ) ) ) {
				return self::no( "notifications.$id", $why );
			}
			$before = $old[ $id ]['subject'] . ' ' . $old[ $id ]['message'] . ' ' . $old[ $id ]['preheader'];
			$now    = $item['subject'] . ' ' . $item['message'] . ' ' . $item['preheader'];
			// Whoever runs the site reads every answer anyway.
			$own = array( self::OWN_ADDRESS ) === $item['to'] && ! $item['cc'] && ! $item['bcc'] && ! $item['routes'];
			if ( ( ! $own && array_diff( Abilities_Text::tags( $now ), Abilities_Text::tags( $before ) ) ) || array_diff( Abilities_Text::addresses( $now ), Abilities_Text::addresses( $before ) ) ) {
				return self::no( "notifications.$id", __( 'the words of an e-mail can change, but no {tag} or address can be added to them', 'liberonda-forms' ) );
			}
		}
		return null;
	}

	/**
	 * Messages are free. Redirects, and what leads to them, stay. So do the keys that show or pass on
	 * answers or lead away from the page: summary, buttons, keep, still, confetti, delay, pass. The
	 * steps after sending (download, pdf, calendar, account, post, approval, front) are settings
	 * that OPEN_SETTINGS does not name, so they are closed too.
	 */
	private static function confirmations( array $base, array $after ) {
		$why  = __( 'where visitors are sent is set by a person', 'liberonda-forms' );
		$old  = array_column( $base, null, 'id' );
		// A new one starts with nothing switched on.
		$plain = Cleaner::confirmations( array( array( 'message' => '' ) ) )[0];
		$away  = static function ( array $items ) {
			$out = array();
			foreach ( $items as $item ) {
				if ( 'message' !== $item['type'] ) {
					unset( $item['message'], $item['name'] );
					$out[] = $item;
				}
			}
			return $out;
		};
		if ( self::differs( $away( $base ), $away( $after ) ) ) {
			return self::no( 'confirmations', $why );
		}
		if ( $away( $base ) ) {
			$road = static function ( array $items ) {
				return array_map(
					static function ( $item ) {
						return array( $item['id'], $item['type'], $item['when'] );
					},
					$items
				);
			};
			if ( self::differs( $road( $base ), $road( $after ) ) ) {
				return self::no( 'confirmations', $why );
			}
		}
		foreach ( $after as $item ) {
			$key = self::personal( isset( $old[ $item['id'] ] ) ? $old[ $item['id'] ] : $plain, $item );
			if ( '' !== $key ) {
				return self::no( "confirmations.$key", $why );
			}
		}
		// Taking a confirmation away, or giving it another id, would switch the same things off.
		foreach ( array_diff_key( $old, array_column( $after, null, 'id' ) ) as $gone ) {
			$key = 'message' === $gone['type'] ? self::personal( $plain, $gone ) : '';
			if ( '' !== $key ) {
				return self::no( "confirmations.$key", $why );
			}
		}
		return null;
	}

	/** The first key of a confirmation that is for a person and is not the same in both; '' for none. */
	private static function personal( array $one, array $two ) {
		foreach ( array_keys( $one + $two ) as $key ) {
			if ( ! in_array( $key, self::CONFIRMATION_WORDS, true ) && self::differs( self::at( $one, $key ), self::at( $two, $key ) ) ) {
				return (string) $key;
			}
		}
		return '';
	}

	/** Every setting of every field is named above, or stays as the type has it. */
	private static function fields( array $base, array $after ) {
		$old = array_column( $base['fields'], null, 'id' );
		foreach ( $after['fields'] as $field ) {
			$type = Fields::get( $field['type'] );
			$same = isset( $old[ $field['id'] ] ) && $old[ $field['id'] ]['type'] === $field['type'];
			if ( $same ) {
				$had = $old[ $field['id'] ];
			} else {
				$had = $type ? $type->defaults() : array();
			}
			// The settings of another plugin's type are its own, whatever their names.
			$open = $type && 0 === strpos( get_class( $type ), __NAMESPACE__ . '\\Fields\\' ) ? self::OPEN_FIELD : Schema::FIELD_KEYS;
			foreach ( array_keys( $field + $had ) as $key ) {
				if ( ! in_array( $key, $open, true ) && ( $same || isset( $field[ $key ] ) ) && self::differs( self::at( $had, $key ), self::at( $field, $key ) ) ) {
					return self::no( "field.{$field['key']}.$key", __( 'it is a setting an assistant does not know', 'liberonda-forms' ) );
				}
			}
		}
		return null;
	}

	/** A field that was ever sensitive is not opened, removed, renamed or made something else. */
	private static function sensitive( array $base, array $after, array $versions ) {
		$old = array_column( $base['fields'], null, 'key' );
		$new = array_column( $after['fields'], null, 'key' );
		foreach ( self::sensitive_keys( array_merge( $versions, array( $base ) ) ) as $key ) {
			$had = isset( $old[ $key ] ) ? $old[ $key ] : null;
			$now = isset( $new[ $key ] ) ? $new[ $key ] : null;
			$one = $had ? array( $had['id'], $had['type'], self::hidden( $had ) ) : null;
			$two = $now ? array( $now['id'], $now['type'], self::hidden( $now ) ) : null;
			// Marking it, also again, only protects more.
			if ( $one !== $two && ! ( $now && self::hidden( $now ) && ( ! $had || array( $had['id'], $had['type'] ) === array( $now['id'], $now['type'] ) ) ) ) {
				return self::no( "field.$key", __( 'its answers are or were marked as sensitive: it is not opened, removed, renamed or changed in type', 'liberonda-forms' ) );
			}
		}
		return null;
	}

	private static function hidden( array $field ) {
		return ! empty( $field['sensitive'] ) || 'password' === $field['type'];
	}

	public static function at( array $data, $key ) {
		return isset( $data[ $key ] ) ? $data[ $key ] : null;
	}

	public static function differs( $one, $two ) {
		return wp_json_encode( self::ordered( $one ) ) !== wp_json_encode( self::ordered( $two ) );
	}

	/** The order of the names in a map means nothing. */
	private static function ordered( $value ) {
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		ksort( $value );
		return array_map( array( self::class, 'ordered' ), $value );
	}

	/** A translation has the shape of its original, also when it does not come from the translator. */
	private static function translations( array $before, array $after ) {
		$had           = isset( $before['translations'] ) ? (array) $before['translations'] : array();
		$paths         = array();
		$written = isset( $after['translations'] ) ? (array) $after['translations'] : array();
		foreach ( $written as $locale => $texts ) {
			// With the stored translations: what was accepted already is not judged again.
			$paths += Translations::refusals( array( 'translations' => $had ) + $after, $locale, (array) $texts );
		}
		if ( ! $paths ) {
			return null;
		}
		return new \WP_Error(
			'liberonda_forms_translation',
			implode( ' ', array_unique( $paths ) ) . ' (' . implode( ', ', array_keys( $paths ) ) . ')',
			array(
				'status' => 400,
				'paths'  => $paths,
			)
		);
	}

	/**
	 * A refusal says what was refused and why.
	 *
	 * @param string $what Name of the part.
	 * @param string $why  The reason.
	 */
	public static function no( $what, $why ) {
		return new \WP_Error(
			'liberonda_forms_panel_only',
			/* translators: 1: what was to be changed, 2: why not. */
			sprintf( __( '"%1$s" cannot be changed by an assistant: %2$s. Ask a person to do it in the Liberonda Forms panel.', 'liberonda-forms' ), $what, $why ),
			array(
				'status' => 403,
				'what'   => $what,
			)
		);
	}
}
