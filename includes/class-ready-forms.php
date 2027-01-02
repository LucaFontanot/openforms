<?php
/**
 * Ready forms.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * One file for each category in data/templates/, read when the gallery opens or a form is made
 * from it. data/ready-categories.php has the categories, in the order of the gallery.
 */
class Ready_Forms {

	/** What a file says of its forms, id => description of the form, see Ready_Parts::doc(). */
	private static function read( $category ) {
		return require LIBERONDA_FORMS_PATH . 'includes/data/templates/' . $category . '.php';
	}

	/** Category => name. */
	private static function categories() {
		return require LIBERONDA_FORMS_PATH . 'includes/data/ready-categories.php';
	}

	/**
	 * What the gallery shows. The documents stay here: each is asked for when it is drawn.
	 *
	 * @return array categories { id, name }[] and templates { id, name, description, category, words, examples }[].
	 */
	public static function gallery() {
		$categories = array();
		$templates  = array();
		foreach ( self::categories() as $category => $name ) {
			$categories[] = array(
				'id'   => $category,
				'name' => $name,
			);
			foreach ( self::read( $category ) as $id => $form ) {
				$templates[] = array(
					'id'          => $id,
					'name'        => $form['name'],
					'description' => $form['description'],
					'category'    => $category,
					'words'       => $form['words'],
					// Contract, consent, waiver or health: the panel tells the owner to have the texts checked.
					'examples'    => ! empty( $form['examples'] ),
				);
			}
		}
		return array(
			'categories' => $categories,
			'templates'  => $templates,
		);
	}

	/**
	 * One ready form.
	 *
	 * @param mixed $id Id from anywhere.
	 * @return array|null Document.
	 */
	public static function doc( $id ) {
		foreach ( is_string( $id ) && '' !== $id ? array_keys( self::categories() ) : array() as $category ) {
			$forms = self::read( $category );
			if ( isset( $forms[ $id ] ) ) {
				return Ready_Parts::doc( $forms[ $id ] );
			}
		}
		return null;
	}

	/**
	 * All of them with their documents.
	 *
	 * @return array Id => name, description, category, words, doc.
	 */
	public static function all() {
		$out = array();
		foreach ( array_keys( self::categories() ) as $category ) {
			foreach ( self::read( $category ) as $id => $form ) {
				$out[ $id ] = array(
					'name'        => $form['name'],
					'description' => $form['description'],
					'category'    => $category,
					'words'       => $form['words'],
					'doc'         => Ready_Parts::doc( $form ),
				);
			}
		}
		return $out;
	}
}
