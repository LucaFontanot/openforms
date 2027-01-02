<?php
/**
 * Prints forms, whole or in parts.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * The HTML is the same for every visitor: no nonce, no cookie, nothing personal,
 * except right after that visitor sent the form.
 */
class Renderer {

	use Renderer_Frame;
	use Renderer_Fields;
	use Renderer_Rows;
	use Renderer_Looks;
	use Renderer_Extras;
	use Renderer_Copies;

	const PARTS = array( 'form', 'field', 'step', 'section', 'condition', 'summary', 'progress', 'messages', 'submit', 'extras' );

	/** Types whose label can sit inside the box. */
	const INSIDE = array( 'text', 'textarea', 'email', 'url', 'username', 'password', 'mask', 'number', 'select', 'date', 'time', 'country', 'state', 'postcode' );

	/**
	 * A whole form.
	 *
	 * @param int   $id   Form id.
	 * @param array $args design, preview (working document), class.
	 * @return string
	 */
	public static function form( int $id, array $args = array() ): string {
		$html = self::with(
			$id,
			$args + array( 'whole' => true ),
			static function ( array $form ) use ( $id ) {
				$dom              = self::dom( $id );
				$form['dom']      = $dom;
				$form['instance'] = self::instance( $id );
				$form['result']   = self::result_for( $id, $form );

				$replace = self::replacement( $form );
				$data    = array(
					'class'      => esc_attr( 'lbf lbf-whole ' . $form['class'] ),
					'wrapper'    => $form['wrapper'],
					'id'         => esc_attr( $dom ),
					'attributes' => self::attributes( $form ),
					'hidden'     => '',
					'messages'   => '',
					'progress'   => '',
					'body'       => '',
					'actions'    => '',
					'json'       => '',
				);
				if ( null !== $replace ) {
					if ( ! self::was_sent( $form ) ) {
						// Closed: no form element, since a box for a password is a form of its own.
						return '<div class="' . $data['class'] . '"' . $form['wrapper'] . '>' . $replace . '</div>';
					}
					$data['messages'] = $replace;
				} else {
					$data['hidden']   = self::hidden( $form ) . self::no_script();
					$data['messages'] = self::messages( $form );
					$data['progress'] = self::progress( $form );
					$data['body']     = self::body( $form );
					$data['actions']  = self::extras( $form ) . self::submit( $form );
					$data['json']     = self::json( $form );
				}
				return Templates::render( 'form', $data );
			}
		);
		$html = Seal::html( $html );
		if ( '' === $html ) {
			return '';
		}
		/**
		 * The HTML of a whole form. A result that is not a string is ignored.
		 *
		 * @param string $html    Form, ready for the page.
		 * @param int    $form_id Form.
		 * @param array  $args    Arguments of Renderer::form().
		 */
		$filtered = Submission::filtered( 'liberonda_forms_form_html', $html, $id, $args );
		return is_string( $filtered ) ? $filtered : $html;
	}

	/**
	 * One part of a form.
	 *
	 * @param int    $id   Form id.
	 * @param string $part One of self::PARTS.
	 * @param array  $args design, class, field (id or key), show_label, when, content, preview.
	 * @return string
	 */
	public static function part( int $id, string $part, array $args = array() ): string {
		if ( ! in_array( $part, self::PARTS, true ) ) {
			return '';
		}
		$content = isset( $args['content'] ) ? (string) $args['content'] : '';
		if ( 'condition' === $part ) {
			// Blocks around which there is a condition stay, whatever happens to the form.
			$when = isset( $args['when'] ) ? $args['when'] : null;
			$when = Schema::group( is_string( $when ) ? json_decode( $when, true ) : $when );
			if ( ! $when || ! Forms::published( $id ) ) {
				return $content;
			}
		}
		// The author's blocks keep their place with a mark, so that only what is ours is sealed.
		$inner = $content;
		if ( '' !== $inner ) {
			$content = '<!--lbf-content-' . wp_generate_password( 12, false ) . '-->';
		}
		$html = self::with(
			$id,
			$args,
			static function ( array $form ) use ( $id, $part, $args, $content ) {
				$once = self::once( $form, $part, $args );
				$seen = &self::copy_of( $id, $once );

				$form['dom']                    = $seen['dom'];
				$form['instance']               = $seen['instance'];
				$form['result']                 = self::result_for( $id, $form );
				self::$pending[ $seen['dom'] ] = $form;
				$seen['done']                  = $seen['done'] || 'submit' === $part;

				if ( 'condition' === $part ) {
					$when = is_string( $args['when'] ) ? json_decode( $args['when'], true ) : $args['when'];
					$when = self::by_key( Schema::group( $when ), $form['doc']['fields'] );
					return '<div class="lbf-when" data-lbf-form="' . esc_attr( $form['dom'] ) . '" data-lbf-when="' . esc_attr( wp_json_encode( $when ) ) . '">' . $content . '</div>';
				}

				$replace = self::replacement( $form );
				if ( null !== $replace ) {
					$shows = in_array( $part, array( 'form', 'messages', 'submit' ), true ) && ! $seen['replaced'];
					if ( $shows ) {
						$seen['replaced'] = true;
					}
					$seen['printed'] += array_flip( $once );
					return ( $shows ? self::piece( $form, $replace ) : '' ) . ( 'form' === $part ? $content : '' );
				}

				switch ( $part ) {
					case 'form':
						return $content;
					case 'field':
					case 'step':
					case 'section':
						$inner = self::one( $form, $part, $args, $seen );
						return '' === $inner ? '' : self::piece( $form, $inner );
					case 'messages':
						$seen['messages']          = true;
						$seen['printed'][':messages'] = 0;
						return self::piece( $form, self::messages( $form ) );
					case 'extras':
						// Once: where this part stands, or above the button.
						$inner = $seen['extras'] ? '' : self::extras( $form );
						if ( '' !== $inner ) {
							$seen['extras']              = true;
							$seen['printed'][':extras'] = 0;
						}
						return '' === $inner ? '' : self::piece( $form, $inner );
					case 'progress':
						$seen['printed'][':progress'] = 0;
						$inner = self::progress( $form );
						return '' === $inner ? '' : self::piece( $form, $inner );
					case 'summary':
						$seen['printed'][':summary'] = 0;
						return self::piece(
							$form,
							Templates::render(
								'summary',
								array(
									'id'    => esc_attr( $form['dom'] ),
									'label' => esc_attr__( 'Your answers', 'liberonda-forms' ),
								)
							)
						);
					default:
						// Without a place for messages, errors come above the button.
						$before = '';
						if ( ! $seen['messages'] ) {
							$before           = self::messages( $form, true );
							$seen['messages'] = true;
						}
						if ( ! $seen['extras'] ) {
							$before        .= self::extras( $form );
							$seen['extras'] = true;
						}
						// The button brings the form element and its data, so that it works wherever it
						// is put: a cached fragment, a page without wp_footer, one fetched later.
						return self::piece( $form, $before . self::opening( $form, $seen ) . self::submit( $form ) );
				}
			}
		);
		if ( '' === $html && 'condition' === $part ) {
			return $inner;
		}
		$html = Seal::html( $html );
		return '' === $inner ? $html : str_replace( $content, $inner, $html );
	}

	/**
	 * A plain text of the owner or of the visitor, shown exactly as typed: "&amp;" stays "&amp;".
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function text( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/**
	 * Form element, hidden inputs and data of the parts, once. Inside a form of the content the
	 * browser would drop the element, so there it is left to the end of the page.
	 */
	private static function opening( array $form, array &$seen ) {
		if ( $seen['tagged'] ) {
			return '';
		}
		$seen['tagged'] = true;
		$seen['nested'] = self::inside_a_form();
		return ( $seen['nested'] ? self::hidden( $form ) : self::form_tag( $form ) ) . self::json( $form );
	}

	/** What the parts still need: what a button did not bring, or what takes the place of the form. */
	public static function footer() {
		$pending       = self::$pending;
		self::$pending = array();
		foreach ( $pending as $dom => $form ) {
			$seen = null;
			foreach ( self::$groups[ $form['id'] ] as $copy ) {
				$seen = $copy['dom'] === $dom ? $copy : $seen;
			}
			// A copy that another one followed had its button, and with it all it needs, unless it
			// stands inside a form.
			$seen = $seen ? $seen : ( isset( self::$closed[ $dom ] ) ? self::$closed[ $dom ] : null );
			if ( ! $seen ) {
				continue;
			}
			Languages::in(
				$form['lang'],
				static function () use ( $seen, $form ) {
					$replace = self::replacement( $form );
					if ( null !== $replace ) {
						if ( ! $seen['replaced'] ) {
							echo Seal::html( self::piece( $form, $replace ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
						return;
					}
					if ( ! $seen['tagged'] ) {
						echo Seal::html( self::piece( $form, self::form_tag( $form ) ) . self::json( $form ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped, JSON with tags encoded.
					} elseif ( $seen['nested'] ) {
						echo Seal::html( self::piece( $form, '<form id="' . esc_attr( $form['dom'] ) . '"' . self::attributes( $form ) . '></form>' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped.
					}
				}
			);
		}
	}

	/**
	 * The page starts printing now. What was rendered before, by a plugin reading the content for
	 * a description or an excerpt, was not shown: it leaves nothing behind.
	 */
	public static function rewind() {
		self::reset();
	}

	/**
	 * A block theme renders its template before the head, a classic theme after it: the first
	 * starts here, the second when the head is done.
	 *
	 * @param string $template Template file, passed on.
	 * @return string
	 */
	public static function at_template( $template ) {
		self::rewind();
		return $template;
	}

	/** End of the head of a classic theme. */
	public static function after_head() {
		if ( ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
			self::rewind();
		}
	}

	/** Rules of a condition block name fields by id; the script and the logic know keys. */
	private static function by_key( array $group, array $fields ) {
		$keys = wp_list_pluck( $fields, 'key', 'id' );
		foreach ( $group['rules'] as $i => $rule ) {
			if ( isset( $rule['rules'] ) ) {
				$group['rules'][ $i ] = self::by_key( $rule, $fields );
			} elseif ( isset( $keys[ $rule['field'] ] ) ) {
				$group['rules'][ $i ]['field'] = $keys[ $rule['field'] ];
			}
		}
		return $group;
	}

	/** Loads the form and runs the callback in its language. */
	private static function with( $id, array $args, callable $render ) {
		// Excerpts and feeds run the blocks too; a form has no place there.
		if ( doing_filter( 'get_the_excerpt' ) || is_feed() ) {
			return '';
		}
		$preview = isset( $args['preview'] ) && is_array( $args['preview'] ) ? $args['preview'] : null;
		$around  = determine_locale();
		$doc     = $preview ? $preview : Forms::published( $id );
		if ( ! $doc ) {
			return self::unavailable( $id );
		}
		$lang = Languages::pick( $doc, Languages::current() );
		return Languages::in(
			$lang,
			static function () use ( $id, $args, $doc, $lang, $preview, $around, $render ) {
				$local = Schema::localize( $doc, $lang );
				if ( ! empty( $args['whole'] ) && class_exists( Display::class ) ) {
					$local = Display::prepare( $id, $local );
				}
				$design = Design::merge(
					(array) Settings::get( 'design' ),
					isset( $local['design'] ) ? (array) $local['design'] : array(),
					isset( $args['design'] ) ? (array) $args['design'] : array()
				);
				$look   = Design::attributes( $design );
				$class  = 'lbf-f-' . $id . ' ' . $look['class'];
				foreach ( preg_split( '/\s+/', isset( $args['class'] ) ? (string) $args['class'] : '', -1, PREG_SPLIT_NO_EMPTY ) as $name ) {
					$class .= ' ' . sanitize_html_class( $name );
				}
				$wrapper = '' === $look['style'] ? '' : ' style="' . esc_attr( $look['style'] ) . '"';
				// The language and direction of the form, when the page has others.
				if ( $lang !== $around ) {
					$wrapper .= ' lang="' . esc_attr( str_replace( '_', '-', $lang ) ) . '" dir="' . ( Languages::is_rtl( $lang ) ? 'rtl' : 'ltr' ) . '"';
				}
				$fields = array();
				foreach ( $local['fields'] as $field ) {
					$fields[ $field['key'] ] = $field;
				}
				Assets::need( $local['fields'] );
				if ( After\Screen::needs_script( $local ) ) {
					wp_enqueue_script( 'liberonda_forms_after' );
				}
				if ( Drafts::active( $local ) ) {
					wp_enqueue_script( 'liberonda_forms_drafts' );
				}
				if ( class_exists( Stats::class ) ) {
					Stats::enqueue( $local, $preview );
				}
				Restrictions::enqueue( $local, $preview );
				// Before the form, so that it is never seen without its styles.
				return self::sheets( $id, $local, $design ) . $render(
					array(
						'id'      => $id,
						'doc'     => $local,
						'lang'    => $lang,
						'fields'  => $fields,
						'class'   => $class,
						'wrapper' => $wrapper,
						'preview' => (bool) $preview,
						'pages'   => self::pages( $local['fields'] ),
						'design'  => Design::expand( $design ),
					)
				) . Assets::inline();
			}
		);
	}

	private static function unavailable( $id ) {
		if ( ! current_user_can( 'liberonda_forms_manage_forms' ) ) {
			return '';
		}
		$said = Forms::get( $id )
			/* translators: %d: form number. */
			? __( 'Form %d is not published, so visitors do not see it here.', 'liberonda-forms' )
			/* translators: %d: form number. */
			: __( 'Form %d was deleted. Visitors see nothing here.', 'liberonda-forms' );
		return '<p class="lbf-notice">' . esc_html( sprintf( $said, $id ) ) . '</p>';
	}
}
