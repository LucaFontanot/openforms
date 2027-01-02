<?php
/**
 * Entries on the pages of the site.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Abilities_Guard;
use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Fields;
use Liberonda\Forms\Forms;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Seal;

defined( 'ABSPATH' ) || exit;

/**
 * What a page may show is said in the form, not in the block: somebody who writes pages cannot
 * open the answers of a form whose owner did not allow it. The public sees only what an
 * administrator approved; a person sees their own. Sensitive answers are never shown.
 */
class Front_Entries {

	const FIELDS = 60;

	/** Add hooks. */
	public static function init() {
		add_shortcode( 'liberonda_forms_entries', array( self::class, 'shortcode' ) );
		add_action( 'init', array( self::class, 'block' ), 11 );
		add_action( 'template_redirect', array( Front_Actions::class, 'handle' ), 2 );
		add_action( 'template_redirect', array( self::class, 'private_page' ), 1 );
	}

	/** The part as stored. */
	public static function clean( array $part ) {
		return array(
			'enabled'     => Clean::flag( $part, 'enabled' ),
			'when'        => Cleaner::group( Cleaner::at( $part, 'when', null ) ),
			'public'      => Clean::flag( $part, 'public' ),
			'own'         => Clean::flag( $part, 'own', true ),
			'fields'      => array_slice( Clean::keys( $part, 'fields' ), 0, self::FIELDS ),
			'layout'      => Cleaner::choice( Cleaner::at( $part, 'layout' ), array( 'table', 'cards' ) ),
			'per_page'    => Clean::number( $part, 'per_page', 10, 1, 100 ),
			'search'      => Clean::flag( $part, 'search', true ),
			'date'        => Clean::flag( $part, 'date', true ),
			'edit'        => Clean::flag( $part, 'edit' ),
			'edit_fields' => array_slice( Clean::keys( $part, 'edit_fields' ), 0, self::FIELDS ),
			'withdraw'    => Clean::flag( $part, 'withdraw' ),
			'empty'       => Clean::line( $part, 'empty', 300 ),
		);
	}

	/** What translators see. */
	public static function texts( array $part ) {
		return $part['enabled'] ? array( 'empty' => $part['empty'] ) : array();
	}

	/** Register the block. */
	public static function block() {
		register_block_type( LIBERONDA_FORMS_PATH . 'blocks/entries', array( 'render_callback' => array( self::class, 'render_block' ) ) );
	}

	/** The block. */
	public static function render_block( $atts ) {
		$html = self::render( (array) $atts );
		return $html ? '<div ' . get_block_wrapper_attributes() . '>' . Seal::html( $html ) . '</div>' : '';
	}

	/**
	 * [liberonda_forms_entries form="1" view="own"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'form'     => 0,
				'view'     => 'own',
				'layout'   => '',
				'per_page' => 0,
				'search'   => '',
			),
			$atts,
			'liberonda_forms_entries'
		);
		$html = self::render(
			array(
				'formId'  => absint( $atts['form'] ),
				'view'    => $atts['view'],
				'layout'  => $atts['layout'],
				'perPage' => absint( $atts['per_page'] ),
				'search'  => ! in_array( strtolower( (string) $atts['search'] ), array( 'no', '0', 'false' ), true ),
			)
		);
		return Seal::html( $html );
	}

	/** What a published form allows: { part, doc, fields: key => field }, or null. */
	public static function allowed( $form_id ) {
		$form = Forms::get( (int) $form_id );
		$doc  = $form ? Forms::published( (int) $form_id ) : null;
		$doc  = isset( $doc['doc'] ) ? $doc['doc'] : $doc;
		if ( ! $doc || empty( $doc['settings']['front']['enabled'] ) ) {
			return null;
		}
		$doc    = Schema::localize( $doc, get_locale() );
		$part   = $doc['settings']['front'];
		$closed = array_flip( Abilities_Guard::sensitive_keys( array_merge( Abilities_Guard::versions( (int) $form_id ), array( $form['doc'], $doc ) ) ) );
		$fields = array();
		foreach ( $doc['fields'] as $field ) {
			$type = Fields::get( $field['type'] );
			if ( $type && $type->is_input() && ! isset( $closed[ $field['key'] ] ) && 'hidden' !== $field['type'] ) {
				$fields[ $field['key'] ] = $field;
			}
		}
		return compact( 'part', 'doc', 'fields' );
	}

	/** Pages with the entries of one person are of nobody else, whatever cache there is. */
	public static function private_page() {
		$post = is_singular() ? get_post() : null;
		if ( $post && is_user_logged_in() && ( has_shortcode( $post->post_content, 'liberonda_forms_entries' ) || has_block( 'liberonda-forms/entries', $post ) ) ) {
			self::no_cache();
		}
	}

	private static function no_cache() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- the name caches know.
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}
	}

	/** Only who can repair it reads what is wrong. */
	private static function advice( $text ) {
		return current_user_can( 'liberonda_forms_manage_forms' ) ? '<p class="lbf-entries-advice">' . esc_html( $text ) . '</p>' : '';
	}

	/**
	 * The table or the cards.
	 *
	 * @param array $atts { formId, view, layout, perPage, search }.
	 * @return string
	 */
	public static function render( array $atts ) {
		$form_id = isset( $atts['formId'] ) ? absint( $atts['formId'] ) : 0;
		$public  = isset( $atts['view'] ) && 'public' === $atts['view'];
		$set     = $form_id ? self::allowed( $form_id ) : null;
		if ( ! $set || ( $public ? ! $set['part']['public'] : ! $set['part']['own'] ) ) {
			return self::advice( __( 'This form shows no entries on pages. Turn it on in its tab "After sending".', 'liberonda-forms' ) );
		}
		$part = $set['part'];
		$keys = $part['fields'] ? array_values( array_intersect( $part['fields'], array_keys( $set['fields'] ) ) ) : ( $public ? array() : array_keys( $set['fields'] ) );
		if ( ! $keys ) {
			return self::advice( __( 'Choose in the form which answers everybody may read.', 'liberonda-forms' ) );
		}
		\Liberonda\Forms\Style_Parts::enqueue( array( 'after' ) );
		$user = get_current_user_id();
		if ( ! $public ) {
			self::no_cache();
			if ( ! $user ) {
				return '<div class="lbf-entries"><p>' . esc_html__( 'Log in to see what you sent.', 'liberonda-forms' ) . ' <a href="' . esc_url( wp_login_url( home_url( add_query_arg( array() ) ) ) ) . '">' . esc_html__( 'Log in', 'liberonda-forms' ) . '</a></p></div>';
			}
			$edit = Front_Actions::form( $form_id, $set );
			if ( '' !== $edit ) {
				return $edit;
			}
		}
		$arg    = 'liberonda_forms_e' . $form_id . ( $public ? 'p' : 'o' );
		$per    = ! empty( $atts['perPage'] ) ? min( 100, absint( $atts['perPage'] ) ) : $part['per_page'];
		$search = $part['search'] && ( ! isset( $atts['search'] ) || $atts['search'] );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads only.
		$page  = isset( $_GET[ $arg ] ) ? max( 1, absint( $_GET[ $arg ] ) ) : 1;
		$words = $search && isset( $_GET[ $arg . 'q' ] ) && is_string( $_GET[ $arg . 'q' ] ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET[ $arg . 'q' ] ) ), 0, 100 ) : '';
		// phpcs:enable
		$list = Front_Query::find( $form_id, $public ? 0 : $user, $keys, $words, $page, $per );
		$out  = $search ? self::search( $arg, $words ) : '';
		if ( ! $list['items'] ) {
			$out .= '<p class="lbf-entries-none">' . esc_html( '' !== $words ? __( 'Nothing found.', 'liberonda-forms' ) : ( '' !== $part['empty'] ? $part['empty'] : __( 'Nothing here yet.', 'liberonda-forms' ) ) ) . '</p>';
		} else {
			$layout = isset( $atts['layout'] ) && in_array( $atts['layout'], array( 'table', 'cards' ), true ) ? $atts['layout'] : $part['layout'];
			$shown  = self::rows( $list['items'], $set, $keys, $public );
			$out   .= 'cards' === $layout ? self::cards( $shown ) : self::table( $shown, $set, $keys, $part['date'], ! $public && ( $part['edit'] || $part['withdraw'] ) );
			$out   .= self::pages( $arg, $page, (int) ceil( $list['total'] / $per ), $words );
		}
		$dir = Languages::is_rtl( get_locale() ) ? 'rtl' : 'ltr';
		return '<div class="lbf-entries" id="' . esc_attr( $arg ) . '" dir="' . $dir . '">' . ( $public ? '' : Front_Actions::message() ) . $out . '</div>';
	}

	/** What is printed of each entry. */
	private static function rows( array $entries, array $set, array $keys, $public ) {
		$out = array();
		foreach ( $entries as $entry ) {
			$cells = array();
			foreach ( $keys as $key ) {
				$field = $set['fields'][ $key ];
				$value = isset( $entry['data'][ $key ] ) ? $entry['data'][ $key ] : '';
				$text  = in_array( $value, array( '', array(), null ), true ) ? '' : Merge_Tags::format( $value, $field, get_locale() );
				$html  = nl2br( Merge_Tags::safe( $text ) );
				if ( 'url' === $field['type'] && preg_match( '~^https?://~i', $text ) ) {
					$html = '<a href="' . esc_url( $text ) . '" rel="nofollow ugc noopener">' . $html . '</a>';
				}
				$cells[ $key ] = array( Merge_Tags::label( $field['label'] ), $html );
			}
			$state = $public ? '' : Approval::state( $entry['id'] );
			$names = array(
				'pending'  => __( 'Being checked', 'liberonda-forms' ),
				'approved' => __( 'Accepted', 'liberonda-forms' ),
				'rejected' => __( 'Not accepted', 'liberonda-forms' ),
			);
			$out[] = array(
				'cells'   => $cells,
				'date'    => $set['part']['date'] ? wp_date( get_option( 'date_format' ), strtotime( $entry['created_at'] . ' UTC' ) ) : '',
				'state'   => isset( $names[ $state ] ) ? $names[ $state ] : '',
				'actions' => $public ? '' : Front_Actions::buttons( $entry, $set['part'] ),
			);
		}
		return $out;
	}

	private static function table( array $rows, array $set, array $keys, $date, $actions ) {
		$head = '';
		foreach ( $keys as $key ) {
			$head .= '<th scope="col">' . Merge_Tags::safe( Merge_Tags::label( $set['fields'][ $key ]['label'] ) ) . '</th>';
		}
		$head .= $date ? '<th scope="col">' . esc_html__( 'Date', 'liberonda-forms' ) . '</th>' : '';
		$head .= $actions ? '<th scope="col"><span class="lbf-sr">' . esc_html__( 'Actions', 'liberonda-forms' ) . '</span></th>' : '';
		$body  = '';
		foreach ( $rows as $row ) {
			$body .= '<tr>';
			foreach ( $row['cells'] as $cell ) {
				$body .= '<td data-label="' . esc_attr( $cell[0] ) . '">' . $cell[1] . '</td>';
			}
			$body .= $date ? '<td data-label="' . esc_attr__( 'Date', 'liberonda-forms' ) . '">' . esc_html( $row['date'] ) . ( $row['state'] ? '<br><small>' . esc_html( $row['state'] ) . '</small>' : '' ) . '</td>' : '';
			$body .= $actions ? '<td class="lbf-entries-actions">' . $row['actions'] . '</td>' : '';
			$body .= '</tr>';
		}
		return '<table class="lbf-entries-table"><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table>';
	}

	private static function cards( array $rows ) {
		$out = '';
		foreach ( $rows as $row ) {
			$cells = array_values( $row['cells'] );
			$first = array_shift( $cells );
			$out  .= '<li><h3>' . $first[1] . '</h3><dl>';
			foreach ( $cells as $cell ) {
				$out .= '' === $cell[1] ? '' : '<div><dt>' . Merge_Tags::safe( $cell[0] ) . '</dt><dd>' . $cell[1] . '</dd></div>';
			}
			$foot = implode( ', ', array_filter( array( $row['date'], $row['state'] ) ) );
			$out .= '</dl>' . ( $foot ? '<p><small>' . esc_html( $foot ) . '</small></p>' : '' ) . $row['actions'] . '</li>';
		}
		return '<ul class="lbf-entries-cards">' . $out . '</ul>';
	}

	private static function search( $arg, $words ) {
		$keep = '';
		foreach ( wp_parse_args( (string) wp_parse_url( add_query_arg( array() ), PHP_URL_QUERY ) ) as $name => $value ) {
			// Sites without readable addresses find the page by its number.
			if ( is_scalar( $value ) && in_array( $name, array( 'p', 'page_id', 'lang' ), true ) ) {
				$keep .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
			}
		}
		return '<form class="lbf-entries-search" role="search" method="get" action="' . esc_url( strtok( home_url( add_query_arg( array() ) ), '?' ) . '#' . $arg ) . '">' . $keep
			. '<label class="lbf-sr" for="' . $arg . 'q">' . esc_html__( 'Search', 'liberonda-forms' ) . '</label>'
			. '<input class="lbf-control" type="search" id="' . $arg . 'q" name="' . $arg . 'q" value="' . esc_attr( $words ) . '"> '
			. '<button class="lbf-after-button wp-element-button">' . esc_html__( 'Search', 'liberonda-forms' ) . '</button></form>';
	}

	private static function pages( $arg, $page, $last, $words ) {
		if ( $last < 2 ) {
			return '';
		}
		$link = static function ( $to, $label ) use ( $arg, $words ) {
			return '<a href="' . esc_url( add_query_arg( array_filter( array( $arg => $to, $arg . 'q' => rawurlencode( $words ) ) ) ) . '#' . $arg ) . '">' . esc_html( $label ) . '</a>'; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		};
		return '<nav class="lbf-entries-pages" aria-label="' . esc_attr__( 'Pages of the list', 'liberonda-forms' ) . '">'
			. ( $page > 1 ? $link( $page - 1, __( 'Previous', 'liberonda-forms' ) ) : '' )
			/* translators: 1: page, 2: number of pages. */
			. '<span>' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'liberonda-forms' ), min( $page, $last ), $last ) ) . '</span>'
			. ( $page < $last ? $link( $page + 1, __( 'Next', 'liberonda-forms' ) ) : '' ) . '</nav>';
	}
}
