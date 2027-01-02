<?php
/**
 * Liberonda Forms for AI assistants, through the Abilities API of WordPress 6.9 and later.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the abilities. On older versions the two actions never fire.
 *
 * Every text that comes back to an assistant is data. What visitors wrote is only ever in
 * "untrusted_answers", and only when the owner switched ai.entries on.
 *
 * @internal
 */
class Abilities {

	const CATEGORY = 'liberonda-forms';

	/** Add hooks. */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'category' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'register' ) );
	}

	/** Register the category. */
	public static function category() {
		if ( function_exists( 'wp_register_ability_category' ) && Settings::get( 'ai.enabled' ) ) {
			wp_register_ability_category(
				self::CATEGORY,
				array(
					'label'       => __( 'Liberonda Forms', 'liberonda-forms' ),
					'description' => __( 'Build forms and read what was sent through them.', 'liberonda-forms' ),
				)
			);
		}
	}

	/** Register the abilities. */
	public static function register() {
		if ( ! function_exists( 'wp_register_ability' ) || ! Settings::get( 'ai.enabled' ) ) {
			return;
		}
		$all = Abilities_Forms::definitions();
		if ( Settings::get( 'ai.entries' ) ) {
			$all += Abilities_Entries::definitions();
		}
		foreach ( $all as $name => $definition ) {
			self::add( $name, $definition );
		}
	}

	private static function add( $name, array $definition ) {
		$args = array(
			'category'            => self::CATEGORY,
			'label'               => $definition['label'],
			'description'         => $definition['description'],
			'input_schema'        => Abilities_Schema::input( $definition['input'], isset( $definition['required'] ) ? $definition['required'] : array() ),
			'output_schema'       => $definition['output'],
			'execute_callback'    => $definition['run'],
			'permission_callback' => static function () use ( $definition ) {
				// The switches are read again: they may have changed since registration.
				return current_user_can( $definition['capability'] )
					&& Settings::get( 'ai.enabled' )
					&& ( 'liberonda_forms_read_entries' !== $definition['capability'] || Settings::get( 'ai.entries' ) );
			},
			'meta'                => array(
				'show_in_rest' => true,
				'public'       => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => $definition['annotations'],
			),
		);
		// WordPress 7.2 asks for the capabilities beside the callback; older versions complain about them.
		if ( property_exists( 'WP_Ability', 'required_capabilities' ) ) {
			$args['required_capabilities'] = array( $definition['capability'] );
		}
		wp_register_ability( 'liberonda-forms/' . $name, $args );
	}

	/** The annotations of an ability that only reads. */
	public static function reads() {
		return array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		);
	}

	/** The annotations of an ability that writes. */
	public static function writes( $destructive = false, $idempotent = false ) {
		return array(
			'readonly'    => false,
			'destructive' => $destructive,
			'idempotent'  => $idempotent,
		);
	}
}
