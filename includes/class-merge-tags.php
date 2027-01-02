<?php
/**
 * Placeholders such as {field:email} in mails and confirmations.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Only the owner's template is read for tags, once: what a visitor typed stays text.
 */
class Merge_Tags {

	const PATTERN = '/\{(field|form|entry|site|page|user|date|all_fields|download|pdf|calendar|payment)(?::([a-z0-9_.]+))?\}/';
	const HIDDEN  = '••••';

	/** Tags an owner may mean as markup; any other "<" is a character of the text. */
	const TAGS = 'a|abbr|b|blockquote|br|caption|cite|code|col|colgroup|dd|del|div|dl|dt|em|figure|figcaption|h[1-6]|hr|i|img|ins|li|mark|ol|p|pre|q|s|script|small|span|strong|style|sub|sup|table|tbody|td|tfoot|th|thead|tr|u|ul';

	/** Attributes that nothing loads by itself; "href" only of a link. */
	const QUIET = array( 'alt', 'title', 'aria-label' );

	/** Field types that carry no answer. */
	const NO_INPUT = Logic::NO_ANSWER;

	/**
	 * The answers of an entry ready to be read.
	 *
	 * @param array $doc   Form, already in the wanted language.
	 * @param array $entry Entry.
	 * @param array $opts  { mask: hide sensitive values, keys: only these, skip: field types, empty: keep empty ones, lang }.
	 * @return array[] { key, label, type, text, value, sensitive }.
	 */
	public static function rows( array $doc, array $entry, array $opts = array() ) {
		$lang = isset( $opts['lang'] ) ? $opts['lang'] : ( isset( $entry['lang'] ) ? $entry['lang'] : '' );
		$mask = ! isset( $opts['mask'] ) || $opts['mask'];
		$skip = array_merge( self::NO_INPUT, isset( $opts['skip'] ) ? $opts['skip'] : array() );
		$rows = array();
		foreach ( (array) ( isset( $doc['fields'] ) ? $doc['fields'] : array() ) as $field ) {
			$key  = $field['key'];
			$type = $field['type'];
			if ( in_array( $type, $skip, true ) || ( ! empty( $opts['keys'] ) && ! in_array( $key, $opts['keys'], true ) ) ) {
				continue;
			}
			$value = isset( $entry['data'][ $key ] ) ? $entry['data'][ $key ] : null;
			// A product nobody took is no answer.
			if ( null === $value || '' === $value || array() === $value || ( 'product' === $type && '0' === (string) ( is_scalar( $value ) ? $value : '' ) ) ) {
				if ( empty( $opts['empty'] ) ) {
					continue;
				}
				$text = '';
			} elseif ( 'password' === $type ) {
				$value = 'set';
				$text  = self::HIDDEN;
			} elseif ( 'repeater' === $type ) {
				$text = Repeater\View::text( $value, $field, $lang, $mask );
			} else {
				$text = self::format( $value, $field, $lang );
			}
			if ( 'payment' === $type ) {
				// What it came to says more than what was chosen.
				$line = Payments\Tags::line( $entry, $lang );
				$text = '' !== $line ? $line : $text;
				if ( '' === $text && empty( $opts['empty'] ) ) {
					continue;
				}
			}
			// Masked, the rows of a group already hide what is sensitive in them.
			$sensitive = 'password' === $type || ( $mask ? ! empty( $field['sensitive'] ) : Repeater\View::is_sensitive( $field ) );
			if ( $mask && 'repeater' === $type ) {
				$value = Repeater\View::masked( $value, $field );
			}
			$rows[] = array(
				'key'       => $key,
				'label'     => self::label( isset( $field['label'] ) && '' !== $field['label'] ? $field['label'] : self::fallback( $field ) ),
				'type'      => $type,
				'text'      => $mask && $sensitive && '' !== $text ? self::HIDDEN : $text,
				'value'     => $mask && $sensitive ? '' : $value,
				'sensitive' => $sensitive,
			);
			if ( 'repeater' === $type && '' !== $text && ! ( $mask && $sensitive ) ) {
				$rows[ count( $rows ) - 1 ]['table'] = Repeater\View::table( $value, $field, $lang, $mask );
			}
			if ( Uploads::holds_files( $field ) && ! ( $mask && $sensitive ) && Uploads::read( $value ) ) {
				$rows[ count( $rows ) - 1 ]['files'] = Uploads::links( $value, isset( $opts['link_ttl'] ) ? $opts['link_ttl'] : null );
			}
		}
		return $rows;
	}

	/** A label as a heading or before a value: links as their words, no full stop or colon at the end. */
	public static function label( $text ) {
		$plain = self::plain( preg_replace( '/\[([^\]\[]+)\]\([^()\s]+\)/u', '$1', (string) $text ) );
		$short = (string) preg_replace( '/[\s.:\x{FF1A}\x{3002}]+$/u', '', $plain );
		return '' !== $short ? $short : $plain;
	}

	private static function fallback( array $field ) {
		$type = Fields::get( $field['type'] );
		return $type ? $type->name() : $field['key'];
	}

	/** One value as text. */
	public static function format( $value, array $field, $lang ) {
		$type = Fields::get( $field['type'] );
		if ( $type ) {
			try {
				return (string) $type->format( $value, $field, $lang );
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		return trim( implode( ', ', array_filter( (array) $value, 'is_scalar' ) ) );
	}

	/**
	 * Escaped, with the brackets of a value set aside: pages run shortcodes over what they print.
	 * seal() writes them as entities once nothing else will touch the HTML.
	 */
	private static function inert( $text ) {
		return str_replace( array( '[', ']' ), array( "\u{E000}", "\u{E001}" ), esc_html( $text ) );
	}

	private static function seal( $html ) {
		return str_replace( array( "\u{E000}", "\u{E001}" ), array( '&#091;', '&#093;' ), $html );
	}

	/** A text of a visitor as HTML that no page or mail program reads as anything else. */
	public static function safe( $text ) {
		return self::seal( self::inert( $text ) );
	}

	/**
	 * Files as links that work for some days.
	 *
	 * @param array[] $files As Uploads::links() gives them.
	 * @param string  $mode  html or text.
	 */
	public static function linked( array $files, $mode ) {
		$out = array();
		foreach ( $files as $file ) {
			if ( 'html' === $mode ) {
				$out[] = $file['url'] ? '<a href="' . esc_url( $file['url'] ) . '">' . self::safe( $file['name'] ) . '</a>' : self::safe( $file['name'] );
			} else {
				$out[] = $file['name'] . ( $file['url'] ? "\n" . $file['url'] : '' );
			}
		}
		return implode( 'html' === $mode ? '<br>' : "\n", $out );
	}

	/** One answer of rows() as safe HTML: text, links to files, or a table. */
	private static function answer( array $row ) {
		if ( ! empty( $row['files'] ) ) {
			return self::linked( $row['files'], 'html' );
		}
		return empty( $row['table'] ) ? nl2br( self::inert( $row['text'] ) ) : Repeater\View::html( $row['table'] );
	}

	/** Plain table of the answers, for the {all_fields} tag. */
	public static function table( array $rows, $mode ) {
		if ( 'html' !== $mode ) {
			$lines = array();
			foreach ( $rows as $row ) {
				// A question or an exclamation needs no colon after it.
				$lines[] = $row['label'] . ( preg_match( '/[?!\x{FF1F}\x{FF01}]$/u', $row['label'] ) ? ' ' : ': ' ) . ( empty( $row['files'] ) ? ( empty( $row['table'] ) ? '' : "\n" ) . $row['text'] : "\n" . self::linked( $row['files'], 'text' ) );
			}
			return implode( "\n", $lines );
		}
		$out = '';
		foreach ( $rows as $row ) {
			$out .= '<tr><th style="text-align:start;vertical-align:top;padding:6px 12px 6px 0;font-weight:600">' . self::inert( $row['label'] ) . '</th>'
				. '<td style="vertical-align:top;padding:6px 0">' . self::answer( $row ) . '</td></tr>';
		}
		return $out ? self::seal( '<table class="lbf-answers" role="presentation" style="border-collapse:collapse">' . $out . '</table>' ) : '';
	}

	/**
	 * Replace the tags of a template.
	 *
	 * @param string $template The owner's text.
	 * @param array  $ctx      { doc, entry, lang }.
	 * @param string $mode     html (values escaped), text, line (one line) or url (values encoded).
	 */
	public static function replace( $template, array $ctx, $mode = 'text' ) {
		return 'html' === $mode ? self::markup( (string) $template, $ctx, false ) : self::fill( $template, $ctx, $mode );
	}

	/**
	 * Answers, and anything else about the visitor, are put in only after the markup is final:
	 * in an attribute that a browser or a mail program loads by itself they print nothing,
	 * or an address could carry them away.
	 */
	private static function markup( $html, array $ctx, $kses ) {
		$mark = 'lbfm' . strtolower( wp_generate_password( 12, false ) ) . 'x';
		$held = array();
		$html = (string) preg_replace_callback(
			self::PATTERN,
			function ( $m ) use ( $mark, &$held ) {
				// The form and the site are the owner's own words.
				if ( 'form' === $m[1] || 'site' === $m[1] ) {
					return $m[0];
				}
				$key          = $mark . count( $held ) . 'z';
				$held[ $key ] = $m[0];
				return $key;
			},
			$html
		);
		$html = self::fill( $html, $ctx, 'html' );
		$html = $kses ? wp_kses_post( $html ) : $html;
		return self::seal( $held ? self::place( $html, $held, $ctx, $mark ) : $html );
	}

	/** Puts what was held back where it may stand: in text, in links, in words read aloud. */
	private static function place( $html, array $held, array $ctx, $mark ) {
		$raw  = array();
		$text = array();
		foreach ( $held as $key => $tag ) {
			$text[ $key ] = self::fill( $tag, $ctx, 'html' );
			$raw[ $key ]  = 0 === strpos( $tag, '{all_fields' ) ? '' : self::fill( $tag, $ctx, 'address' );
		}
		$none  = array_fill_keys( array_keys( $held ), '' );
		$empty = function ( $m ) use ( $none ) {
			return strtr( $m[0], $none );
		};
		// Some mail programs read what stands in a comment.
		$html = (string) preg_replace_callback( '/<!--.*?(?:-->|$)|<[!?][^>]*>?/s', $empty, $html );
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			foreach ( (array) $tags->get_attribute_names_with_prefix( '' ) as $name ) {
				if ( false !== strpos( $name, $mark ) ) {
					$tags->remove_attribute( $name );
					continue;
				}
				$value = $tags->get_attribute( $name );
				if ( ! is_string( $value ) || false === strpos( $value, $mark ) ) {
					continue;
				}
				if ( 'href' === $name && in_array( $tags->get_tag(), array( 'A', 'AREA' ), true ) ) {
					// An answer must not turn a link into a script.
					// Where the answer is the whole address, only these kinds of it.
					$url = esc_url_raw( strtr( $value, $raw ), 0 === strpos( $value, $mark ) ? array( 'http', 'https', 'mailto', 'tel' ) : null );
					$tags->set_attribute( $name, str_replace( array( '[', ']' ), array( '%5B', '%5D' ), $url ) );
				} elseif ( in_array( $name, self::QUIET, true ) ) {
					$tags->set_attribute( $name, str_replace( array( '[', ']' ), array( "\u{E000}", "\u{E001}" ), strtr( $value, $raw ) ) );
				} else {
					$tags->set_attribute( $name, strtr( $value, $none ) );
				}
			}
		}
		$html = $tags->get_updated_html();
		// Whatever is still inside angle brackets was not understood as an attribute.
		$html = (string) preg_replace_callback( '/<[^<>]*>?/', $empty, $html );
		return strtr( $html, $text );
	}

	private static function fill( $template, array $ctx, $mode ) {
		$out = preg_replace_callback(
			self::PATTERN,
			function ( $m ) use ( $ctx, $mode ) {
				if ( 'all_fields' === $m[1] ) {
					return 'url' === $mode ? '' : self::table( self::rows( $ctx['doc'], $ctx['entry'] ), $mode );
				}
				if ( in_array( $m[1], After\Tags::NAMES, true ) ) {
					return After\Tags::fill( $m[1], $ctx, $mode );
				}
				if ( 'field' === $m[1] && isset( $m[2] ) && ( 'html' === $mode || 'text' === $mode ) ) {
					$files = self::rows( $ctx['doc'], $ctx['entry'], array( 'keys' => array( $m[2] ) ) );
					if ( ! empty( $files[0]['files'] ) ) {
						return self::linked( $files[0]['files'], $mode );
					}
					if ( 'html' === $mode && ! empty( $files[0]['table'] ) ) {
						return Repeater\View::html( $files[0]['table'] );
					}
				}
				$value = self::value( $m[1], isset( $m[2] ) ? $m[2] : '', $ctx );
				if ( null === $value ) {
					return $m[0];
				}
				if ( 'html' === $mode && 'payment:link' === $m[1] . ':' . ( isset( $m[2] ) ? $m[2] : '' ) && '' !== $value ) {
					return '<a href="' . esc_url( $value ) . '">' . esc_html( $value ) . '</a>';
				}
				if ( 'html' === $mode ) {
					return nl2br( self::inert( $value ) );
				}
				return 'url' === $mode ? rawurlencode( $value ) : $value;
			},
			(string) $template
		);
		$out = (string) $out;
		if ( 'line' === $mode ) {
			// Nothing that could start a new mail header.
			$out = trim( preg_replace( '/[\x00-\x1F\x7F\x{85}\x{2028}\x{2029}]+/u', ' ', $out ) );
		}
		return $out;
	}

	private static function value( $group, $name, array $ctx ) {
		$entry = $ctx['entry'];
		if ( 'field' === $group ) {
			$parts = explode( '.', $name, 2 );
			foreach ( (array) $ctx['doc']['fields'] as $field ) {
				if ( $field['key'] !== $parts[0] ) {
					continue;
				}
				$value = isset( $entry['data'][ $parts[0] ] ) ? $entry['data'][ $parts[0] ] : '';
				if ( '' === $value || array() === $value ) {
					return '';
				}
				if ( 'password' === $field['type'] || ! empty( $field['sensitive'] ) ) {
					return self::HIDDEN;
				}
				if ( 'repeater' === $field['type'] ) {
					$lang = isset( $ctx['lang'] ) ? $ctx['lang'] : '';
					return isset( $parts[1] ) ? Repeater\View::part( $value, $field, $parts[1], $lang ) : Repeater\View::text( $value, $field, $lang, true );
				}
				if ( isset( $parts[1] ) ) {
					return is_array( $value ) && isset( $value[ $parts[1] ] ) && is_scalar( $value[ $parts[1] ] ) ? (string) $value[ $parts[1] ] : '';
				}
				return self::format( $value, $field, isset( $ctx['lang'] ) ? $ctx['lang'] : '' );
			}
			return '';
		}
		if ( 'payment' === $group ) {
			return Payments\Tags::value( $name, $ctx );
		}
		$id = isset( $entry['id'] ) ? (int) $entry['id'] : 0;
		switch ( $group . ':' . $name ) {
			case 'form:title':
				return isset( $ctx['doc']['title'] ) ? (string) $ctx['doc']['title'] : '';
			case 'entry:id':
				return (string) $id;
			case 'entry:date':
				return isset( $entry['created_at'] ) ? (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $entry['created_at'] . ' UTC' ) ) : '';
			case 'entry:day':
				return isset( $entry['created_at'] ) ? (string) wp_date( get_option( 'date_format' ), strtotime( $entry['created_at'] . ' UTC' ) ) : '';
			case 'entry:link':
				return admin_url( 'admin.php?page=liberonda-forms-entries&entry=' . $id );
			case 'site:name':
				return wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
			case 'site:url':
				return home_url( '/' );
			case 'site:email':
				return (string) get_option( 'admin_email' );
			case 'page:url':
				return isset( $entry['source_url'] ) ? (string) $entry['source_url'] : '';
		}
		if ( 'user' === $group ) {
			return Start_Values::user( $name, isset( $entry['user_id'] ) ? (int) $entry['user_id'] : 0 );
		}
		if ( 'date:today' === $group . ':' . $name ) {
			return (string) wp_date( get_option( 'date_format' ) );
		}
		if ( 'page:title' === $group . ':' . $name || 'page:id' === $group . ':' . $name ) {
			$page = empty( $entry['source_url'] ) ? 0 : url_to_postid( $entry['source_url'] );
			return ! $page ? '' : ( 'id' === $name ? (string) $page : wp_specialchars_decode( wp_strip_all_tags( get_the_title( $page ) ), ENT_QUOTES ) );
		}
		return null;
	}

	/**
	 * Every tag that is not an answer, for the lists of the panel.
	 *
	 * @return array[] { group, tag, label, message: works in mails and confirmations, start: a field may start with it }.
	 */
	public static function catalog(): array {
		$form = __( 'Form and site', 'liberonda-forms' );
		$page = __( 'Page', 'liberonda-forms' );
		$user = __( 'Who is logged in', 'liberonda-forms' );
		$date = __( 'Date', 'liberonda-forms' );
		$from = __( 'Where the visitor comes from', 'liberonda-forms' );
		$paid = __( 'Payment', 'liberonda-forms' );
		$rows = array(
			array( $form, '{form:title}', __( 'Form name', 'liberonda-forms' ), true, true ),
			array( $form, '{entry:id}', __( 'Entry number', 'liberonda-forms' ), true, false ),
			array( $form, '{entry:date}', __( 'Date sent', 'liberonda-forms' ), true, false ),
			array( $form, '{entry:day}', __( 'Day sent, without the time', 'liberonda-forms' ), true, false ),
			array( $form, '{download}', __( 'Files to download', 'liberonda-forms' ), true, false ),
			array( $form, '{pdf}', __( 'Link to the PDF', 'liberonda-forms' ), true, false ),
			array( $form, '{calendar}', __( 'Links for the calendar', 'liberonda-forms' ), true, false ),
			array( $form, '{entry:link}', __( 'Link to the entry (needs login)', 'liberonda-forms' ), true, false ),
			array( $form, '{site:name}', __( 'Site name', 'liberonda-forms' ), true, true ),
			array( $form, '{site:url}', __( 'Site address', 'liberonda-forms' ), true, true ),
			array( $form, '{site:email}', __( 'Site e-mail address', 'liberonda-forms' ), true, false ),
			array( $paid, '{payment:amount}', __( 'Amount to pay', 'liberonda-forms' ), true, false ),
			array( $paid, '{payment:status}', __( 'Whether it is paid', 'liberonda-forms' ), true, false ),
			array( $paid, '{payment:method}', __( 'How it was paid', 'liberonda-forms' ), true, false ),
			array( $paid, '{payment:reference}', __( 'Payment reference', 'liberonda-forms' ), true, false ),
			array( $paid, '{payment:link}', __( 'Link to the page of the payment', 'liberonda-forms' ), true, false ),
			array( $page, '{page:title}', __( 'Title of the page', 'liberonda-forms' ), true, true ),
			array( $page, '{page:url}', __( 'Address of the page', 'liberonda-forms' ), true, true ),
			array( $page, '{page:id}', __( 'Number (ID) of the page', 'liberonda-forms' ), true, true ),
			array( $user, '{user:name}', __( 'Full name', 'liberonda-forms' ), true, true ),
			array( $user, '{user:first_name}', __( 'First name', 'liberonda-forms' ), true, true ),
			array( $user, '{user:last_name}', __( 'Last name', 'liberonda-forms' ), true, true ),
			array( $user, '{user:email}', __( 'E-mail address', 'liberonda-forms' ), true, true ),
			array( $user, '{user:login}', __( 'User name', 'liberonda-forms' ), true, true ),
			array( $user, '{user:website}', __( 'Website', 'liberonda-forms' ), true, true ),
			array( $user, '{user:id}', __( 'Number (ID) of the user', 'liberonda-forms' ), true, true ),
			array( $user, '{user:meta.billing_phone}', __( 'Another detail of the profile, by its key', 'liberonda-forms' ), true, true ),
			array( $date, '{date:today}', __( 'Today', 'liberonda-forms' ), true, true ),
			array( $date, '{date:+7 days}', __( 'A distance from today', 'liberonda-forms' ), false, true ),
			array( $from, '{query:name}', __( 'Something in the address of the page, by its name', 'liberonda-forms' ), false, true ),
			array( $from, '{utm:source}', __( 'Campaign: source', 'liberonda-forms' ), false, true ),
			array( $from, '{utm:medium}', __( 'Campaign: medium', 'liberonda-forms' ), false, true ),
			array( $from, '{utm:campaign}', __( 'Campaign: name', 'liberonda-forms' ), false, true ),
			array( $from, '{utm:term}', __( 'Campaign: word searched', 'liberonda-forms' ), false, true ),
			array( $from, '{utm:content}', __( 'Campaign: content', 'liberonda-forms' ), false, true ),
			array( $from, '{referrer}', __( 'Page visited before', 'liberonda-forms' ), false, true ),
		);

		return array_map(
			static function ( $row ) {
				return array_combine( array( 'group', 'tag', 'label', 'message', 'start' ), $row );
			},
			$rows
		);
	}

	private static function literal( $text ) {
		return preg_replace( '~<(?!/?(?:' . self::TAGS . ')(?=[\s/>])|!--)~i', '&lt;', (string) $text );
	}

	/** Text without its markup; "Jane <jane@example.test>" stays whole. */
	public static function plain( $text ) {
		$text = preg_replace( '~<(br\s*/?|/p|/h\d|/li|/div|/tr)>~i', "\n", self::literal( $text ) );
		return trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) );
	}

	/** The owner's text with its tags as safe HTML. */
	public static function html( $template, array $ctx ) {
		$html = wpautop( self::literal( $template ) );
		// A table must not sit inside a paragraph.
		$groups = implode( '|', array_column( wp_list_filter( (array) $ctx['doc']['fields'], array( 'type' => 'repeater' ) ), 'key' ) );
		$html   = preg_replace( '~<p>\s*(\{all_fields\}' . ( $groups ? '|\{field:(?:' . $groups . ')\}' : '' ) . ')\s*</p>~', '$1', $html );
		return self::markup( After\File_Card::apart( $html ), $ctx, true );
	}

	/** The same text without markup. */
	public static function text( $template, array $ctx ) {
		return trim( self::replace( self::plain( $template ), $ctx, 'text' ) );
	}
}
