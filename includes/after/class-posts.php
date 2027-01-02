<?php
/**
 * Posts written by a form.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\After;

use Liberonda\Forms\Cleaner;
use Liberonda\Forms\Entries;
use Liberonda\Forms\Hooks;
use Liberonda\Forms\Languages;
use Liberonda\Forms\Merge_Tags;
use Liberonda\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * What a stranger writes is text: it becomes HTML only where the owner's template says, and goes
 * through the filter of WordPress for people it does not trust. A post waits for a review unless
 * the owner chose otherwise.
 */
class Posts {

	const MOST = 40;

	/** Nothing to hook. */
	public static function init() {}

	/** The part as stored. */
	public static function clean( array $part ) {
		$type  = Cleaner::at( $part, 'type' );
		$terms = array();
		$meta  = array();
		foreach ( Clean::rows( $part, 'terms', self::MOST ) as $row ) {
			$name    = Cleaner::at( $row, 'taxonomy' );
			$terms[] = array(
				'taxonomy' => is_string( $name ) && preg_match( '/^[a-z0-9_-]{1,32}$/D', $name ) ? $name : '',
				'field'    => Clean::key( $row, 'field' ),
				'create'   => Clean::flag( $row, 'create' ),
			);
		}
		foreach ( Clean::rows( $part, 'meta', self::MOST ) as $row ) {
			$to = Clean::line( $row, 'to', 100 );
			if ( '' === $to || Meta_Names::safe( $to ) ) {
				$meta[] = array(
					'field' => Clean::key( $row, 'field' ),
					'to'    => $to,
				);
			}
		}
		return Clean::base( $part ) + array(
			'type'         => is_string( $type ) && preg_match( '/^[a-z0-9_-]{1,20}$/D', $type ) ? $type : 'post',
			'status'       => Cleaner::choice( Cleaner::at( $part, 'status' ), array( 'pending', 'draft', 'private', 'publish' ) ),
			// 0: whoever sent the form, when logged in.
			'author'       => Clean::number( $part, 'author', 0, 0, 999999999 ),
			'title'        => Clean::line( $part, 'title', 300 ),
			'content_html' => Cleaner::rich( Cleaner::at( $part, 'content_html' ) ),
			'excerpt'      => Clean::line( $part, 'excerpt', 1000 ),
			'image_field'  => Clean::key( $part, 'image_field' ),
			'terms'        => $terms,
			'meta'         => $meta,
			'approve'      => Clean::flag( $part, 'approve' ),
		);
	}

	/** Nothing a visitor reads. */
	public static function texts() {
		return array();
	}

	/** Types a form may write: public ones that the panel lists. */
	public static function types() {
		$out = array();
		foreach ( get_post_types(
			array(
				'public'  => true,
				'show_ui' => true,
			),
			'objects'
		) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			$taxonomies = array();
			foreach ( get_object_taxonomies( $type->name, 'objects' ) as $taxonomy ) {
				if ( $taxonomy->public && $taxonomy->show_ui ) {
					$taxonomies[ $taxonomy->name ] = $taxonomy->labels->name;
				}
			}
			$out[] = array(
				'name'       => $type->name,
				'label'      => $type->labels->singular_name,
				'image'      => post_type_supports( $type->name, 'thumbnail' ),
				'excerpt'    => post_type_supports( $type->name, 'excerpt' ),
				'taxonomies' => (object) $taxonomies,
			);
		}
		return $out;
	}

	/** People a post can be of, for the editor. */
	public static function authors() {
		$out = array();
		foreach ( get_users(
			array(
				'capability' => 'edit_posts',
				'number'     => 100,
				'orderby'    => 'display_name',
				'fields'     => array( 'ID', 'display_name' ),
			)
		) as $user ) {
			$out[] = array(
				'id'   => (int) $user->ID,
				'name' => $user->display_name,
			);
		}
		return $out;
	}

	/** Writes the post at once; one that waits for the yes is there already, to be read. */
	public static function run( array $entry, array $doc ) {
		$part = $doc['settings']['post'];
		if ( ! in_array( $part['type'], array_column( self::types(), 'name' ), true ) ) {
			/* translators: %s: name of a type of content. */
			Entries::note( $entry['id'], sprintf( __( 'No post was written: the type "%s" is not there.', 'liberonda-forms' ), $part['type'] ), 'event', 0 );
			State::failed( $entry['id'], 'post' );
			return;
		}
		if ( ! State::once( $entry['id'], 'post_done' ) ) {
			return;
		}
		$lang = $entry['lang'] ? $entry['lang'] : get_locale();
		$ctx  = array(
			'doc'   => Schema::localize( $doc, $lang ),
			'entry' => $entry,
			'lang'  => $lang,
		);
		$post = Languages::in(
			$lang,
			static function () use ( $part, $ctx ) {
				return array(
					'post_title'   => sanitize_text_field( Merge_Tags::replace( '' !== $part['title'] ? $part['title'] : '{form:title}', $ctx, 'line' ) ),
					'post_content' => wp_kses_post( Merge_Tags::html( '' !== $part['content_html'] ? $part['content_html'] : '{all_fields}', $ctx ) ),
					'post_excerpt' => sanitize_textarea_field( Merge_Tags::replace( $part['excerpt'], $ctx, 'text' ) ),
				);
			}
		);
		$user  = $part['author'] ? $part['author'] : (int) $entry['user_id'];
		$post += array(
			'post_type'   => $part['type'],
			'post_status' => $part['approve'] && 'publish' === $part['status'] ? 'pending' : $part['status'],
			'post_author' => $user && get_userdata( $user ) ? $user : 0,
		);
		$id    = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) ) {
			/* translators: %s: reason. */
			Entries::note( $entry['id'], sprintf( __( 'WordPress did not write the post: %s', 'liberonda-forms' ), wp_strip_all_tags( $id->get_error_message() ) ), 'event', 0 );
			State::failed( $entry['id'], 'post' );
			return;
		}
		State::set( $entry['id'], 'post', $id );
		self::terms( $id, $entry, $doc, $part );
		foreach ( $part['meta'] as $row ) {
			$value = Clean::answer( $doc, $entry, $row['field'] );
			if ( '' !== $value && Meta_Names::safe( $row['to'] ) ) {
				update_post_meta( $id, $row['to'], wp_slash( sanitize_textarea_field( $value ) ) );
			}
		}
		self::image( $id, $entry, $part['image_field'] );
		/* translators: 1: title, 2: number of the post. */
		Entries::note( $entry['id'], sprintf( __( 'Post "%1$s" written (number %2$d).', 'liberonda-forms' ), $post['post_title'], $id ), 'event', 0 );
		/**
		 * Fires when a form wrote a post.
		 *
		 * @param int   $id    Post.
		 * @param array $entry Entry.
		 * @param array $doc   Form.
		 */
		Hooks::action( 'liberonda_forms_post_created', $id, Entries::shared( $entry ), $doc );
	}

	/**
	 * The yes of an administrator publishes what was waiting for it, if nobody touched its status.
	 * A post that could not be written when the entry came is written now.
	 */
	public static function released( array $entry, array $doc ) {
		$part = $doc['settings']['post'];
		$id   = (int) State::read( $entry['id'], 'post', 0 );
		if ( ! $id ) {
			self::run( $entry, $doc );
			$id = (int) State::read( $entry['id'], 'post', 0 );
		}
		if ( $part['approve'] && $id && 'approved' === Approval::state( $entry['id'] ) && in_array( get_post_status( $id ), array( 'pending', 'draft' ), true ) && 'publish' === $part['status'] ) {
			wp_publish_post( $id );
			Entries::note( $entry['id'], __( 'Post published.', 'liberonda-forms' ), 'event', 0 );
		}
	}

	/** Categories and the like, by their name or short name. */
	private static function terms( $id, array $entry, array $doc, array $part ) {
		foreach ( $part['terms'] as $row ) {
			if ( ! $row['field'] || ! is_object_in_taxonomy( $part['type'], $row['taxonomy'] ) ) {
				continue;
			}
			$raw   = isset( $entry['data'][ $row['field'] ] ) ? $entry['data'][ $row['field'] ] : '';
			$names = is_array( $raw ) ? array_filter( $raw, 'is_scalar' ) : explode( ',', (string) $raw );
			$found = array();
			foreach ( array_slice( $names, 0, 20 ) as $name ) {
				$name  = mb_substr( trim( sanitize_text_field( self::label( $doc, $row['field'], (string) $name ) ) ), 0, 100 );
				$term  = '' === $name ? false : get_term_by( 'name', $name, $row['taxonomy'] );
				$term  = $term || '' === $name ? $term : get_term_by( 'slug', sanitize_title( $name ), $row['taxonomy'] );
				if ( ! $term && $row['create'] && '' !== $name ) {
					$made = wp_insert_term( $name, $row['taxonomy'] );
					$term = is_wp_error( $made ) ? false : get_term( $made['term_id'] );
				}
				if ( $term ) {
					$found[] = (int) $term->term_id;
				}
			}
			if ( $found ) {
				wp_set_object_terms( $id, $found, $row['taxonomy'] );
			}
		}
	}

	/** The words of a choice; anything else as written. */
	private static function label( array $doc, $key, $value ) {
		foreach ( $doc['fields'] as $field ) {
			foreach ( $field['key'] === $key ? $field['options'] : array() as $option ) {
				if ( (string) $option['value'] === $value ) {
					return $option['label'];
				}
			}
		}
		return $value;
	}

	/** The first picture of an upload field becomes the featured image, as a copy in the library. */
	private static function image( $post_id, array $entry, $key ) {
		$files = $key ? Uploaded::files( $entry, $key ) : array();
		foreach ( $files as $file ) {
			$size = @getimagesize( $file['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- false when it is no picture.
			if ( ! $size || ! in_array( $size[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP ), true ) ) {
				continue;
			}
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$name  = sanitize_file_name( pathinfo( $file['name'], PATHINFO_FILENAME ) ) . image_type_to_extension( $size[2] );
			$saved = wp_upload_bits( $name, null, (string) file_get_contents( $file['path'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( ! empty( $saved['error'] ) ) {
				return;
			}
			$id = wp_insert_attachment(
				array(
					'post_mime_type' => $size['mime'],
					'post_title'     => sanitize_text_field( pathinfo( $name, PATHINFO_FILENAME ) ),
					'post_status'    => 'inherit',
				),
				$saved['file'],
				$post_id
			);
			wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $saved['file'] ) );
			set_post_thumbnail( $post_id, $id );
			return;
		}
	}
}
