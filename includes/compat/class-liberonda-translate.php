<?php
/**
 * The forms as a source of Liberonda Translate.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Compat;

use Liberonda\Forms\Forms;
use Liberonda\Forms\Install;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Schema;
use Liberonda\Forms\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Liberonda Translate speaks of languages by code, Liberonda Forms by locale: Languages converts.
 */
class Liberonda_Translate {

	/** Type of a form as a source: Liberonda Translate keeps at most 20 characters. */
	const KEY = 'liberonda_form';

	/** On liberonda_translate_register_sources. An older Liberonda Translate never fires it. */
	public static function register() {
		if ( is_callable( array( 'Liberonda\\Translate\\API', 'register_source' ) ) ) {
			\Liberonda\Translate\API::register_source( self::KEY, self::args() );
		}
	}

	/** Label and callbacks of the source. */
	public static function args(): array {
		return array(
			'label'    => __( 'Forms', 'liberonda-forms' ),
			'singular' => __( 'Form', 'liberonda-forms' ),
			'items'    => array( self::class, 'items' ),
			'texts'    => array( self::class, 'texts' ),
			'language' => array( self::class, 'language' ),
			'get'      => array( self::class, 'get' ),
			'save'     => array( self::class, 'save' ),
			'can'      => array( self::class, 'can' ),
		);
	}

	/** { search, page, per_page, ids } to { items: id, title, edit_url, language, status; total }. */
	public static function items( array $query ): array {
		if ( ! Translations::can() ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}
		$search   = isset( $query['search'] ) ? (string) $query['search'] : '';
		$per_page = isset( $query['per_page'] ) ? max( 1, (int) $query['per_page'] ) : 20;
		$page     = isset( $query['page'] ) ? max( 1, (int) $query['page'] ) : 1;
		if ( ! empty( $query['ids'] ) ) {
			$forms = array_values( array_filter( array_map( array( Forms::class, 'get' ), array_map( 'intval', (array) $query['ids'] ) ) ) );
			$total = count( $forms );
			$forms = array_slice( $forms, ( $page - 1 ) * $per_page, $per_page );
		} else {
			$forms = Forms::all(
				array(
					'search'   => $search,
					'page'     => $page,
					'per_page' => $per_page,
				)
			);
			$total = Forms::total( array( 'search' => $search ) );
		}
		$items = array();
		$live  = self::live( array_column( $forms, 'id' ) );
		foreach ( $forms as $form ) {
			$status = array();
			foreach ( Translations::count( $form['doc'], Translations::targets( $form['doc'] ) ) as $locale => $row ) {
				if ( ! $row['done'] && ! $row['pending'] ) {
					$state = 'missing';
				} elseif ( $row['missing'] || $row['pending'] ) {
					$state = 'pending';
				} else {
					// Complete: visitors see it only once it is in the published version.
					$seen  = isset( $live[ $form['id'] ]['translations'][ $locale ] ) ? $live[ $form['id'] ]['translations'][ $locale ] : null;
					$state = $seen === $form['doc']['translations'][ $locale ] ? 'done' : 'draft';
				}
				$status[ Languages::code( $locale ) ] = $state;
			}
			$items[] = array(
				'id'       => $form['id'],
				'title'    => $form['title'],
				'edit_url' => admin_url( 'admin.php?page=liberonda-forms#/forms/' . $form['id'] ),
				'language' => Languages::code( $form['doc']['language'] ? $form['doc']['language'] : get_locale() ),
				'status'   => $status,
			);
		}
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/** The published documents of several forms, in one query: id => document. */
	private static function live( array $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT f.id, v.doc FROM %i f JOIN %i v ON v.form_id = f.id AND v.version = f.version WHERE f.status <> 'draft' AND f.id IN ( $marks )", array_merge( array( Install::table( 'forms' ), Install::table( 'versions' ) ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['id'] ] = (array) json_decode( (string) $row['doc'], true );
		}
		return $out;
	}

	/** Path => { text, label, html }. */
	public static function texts( $id ): array {
		$out = array();
		foreach ( Translations::texts( $id ) as $path => $row ) {
			$out[ $path ] = array(
				'text'  => $row['text'],
				'label' => $row['label'],
				'html'  => $row['html'],
			);
		}
		return $out;
	}

	/** Code of the main language of a form. */
	public static function language( $id ): string {
		$form = Forms::get( $id );
		return Languages::code( $form && $form['doc']['language'] ? $form['doc']['language'] : get_locale() );
	}

	/** Path => { text, pending }. */
	public static function get( $id, $code ): array {
		$form = Forms::get( $id );
		return $form ? Translations::get( $id, Languages::locale( $code, $form['doc'] ) ) : array();
	}

	/**
	 * Save what was translated.
	 *
	 * @param int    $id      Form.
	 * @param string $code    Language code.
	 * @param array  $texts   Path => translation.
	 * @param array  $sources Path => original that was on the screen.
	 * @return true|\WP_Error
	 */
	public static function save( $id, $code, array $texts, array $sources = array() ) {
		$form = Forms::get( $id );
		if ( ! $form ) {
			return new \WP_Error( 'liberonda_forms_not_found', __( 'This form does not exist.', 'liberonda-forms' ), array( 'status' => 404 ) );
		}
		$marks = array();
		foreach ( array_filter( $sources, 'is_string' ) as $path => $source ) {
			$marks[ $path ] = Schema::source_hash( $source );
		}
		return Translations::save( $id, Languages::locale( $code, $form['doc'] ), $texts, $marks );
	}

	/**
	 * Whether the current user may translate. Asked for every row of a list, so the forms are
	 * not loaded: their ids are read once, and again for one that is not among them.
	 */
	public static function can( $id ): bool {
		global $wpdb;
		static $known = array();
		if ( ! Translations::can() ) {
			return false;
		}
		if ( ! isset( $known[ (int) $id ] ) ) {
			$known = array_flip( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i', Install::table( 'forms' ) ) ) ); // phpcs:ignore WordPress.DB
		}
		return isset( $known[ (int) $id ] );
	}
}
