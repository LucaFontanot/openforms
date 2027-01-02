<?php
/**
 * The JSON schemas of the abilities.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing is accepted that would be dropped without a word.
 *
 * @internal
 */
class Abilities_Schema {

	/** The input of an ability. */
	public static function input( array $properties, array $required ) {
		$schema = self::object( $properties, $required );
		if ( ! $required ) {
			// So that the ability can be called with no input at all.
			$schema['default'] = array();
		}
		return $schema;
	}

	/** An object that takes exactly these properties. */
	public static function object( array $properties, array $required = array() ) {
		$schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
		);
		if ( $properties ) {
			$schema['properties'] = $properties;
		}
		if ( $required ) {
			$schema['required'] = $required;
		}
		return $schema;
	}

	public static function text( $description = '', $max = 0 ) {
		$schema = array( 'type' => 'string' );
		if ( $description ) {
			$schema['description'] = $description;
		}
		if ( $max ) {
			$schema['maxLength'] = $max;
		}
		return $schema;
	}

	public static function number( $description = '', $min = null, $max = null ) {
		$schema = array( 'type' => 'integer' );
		if ( $description ) {
			$schema['description'] = $description;
		}
		if ( null !== $min ) {
			$schema['minimum'] = $min;
		}
		if ( null !== $max ) {
			$schema['maximum'] = $max;
		}
		return $schema;
	}

	public static function flag( $description = '' ) {
		return array_filter(
			array(
				'type'        => 'boolean',
				'description' => $description,
			)
		);
	}

	public static function choice( array $values, $description = '' ) {
		return array_filter(
			array(
				'type'        => 'string',
				'enum'        => $values,
				'description' => $description,
			)
		);
	}

	public static function items( array $items, $description = '' ) {
		return array_filter(
			array(
				'type'        => 'array',
				'items'       => $items,
				'description' => $description,
			)
		);
	}

	/** An object with names that are not known in advance. */
	public static function map( array $values, $description = '' ) {
		return array_filter(
			array(
				'type'                 => 'object',
				'additionalProperties' => $values,
				'description'          => $description,
			)
		);
	}

	/** The id of a form. */
	public static function form_id() {
		return self::number( 'Number of the form, as list-forms gives it.', 1 );
	}

	/** A condition group. */
	public static function when( $description = 'Condition, or null for always. Example: {"match":"all","rules":[{"field":"reason","op":"is","value":"other"}]}' ) {
		$rule = self::object(
			array(
				'field' => self::text( 'Key of the field whose answer is looked at.' ),
				'part'  => self::text( 'Part of a field with parts, such as "city" of an address.' ),
				'op'    => self::choice( Logic::OPERATORS ),
				'value' => array(
					'type'        => array( 'string', 'number', 'boolean', 'array' ),
					'items'       => array( 'type' => 'string' ),
					'description' => 'What to compare with; a list for "in" and "not_in".',
				),
				'match' => self::choice( array( 'all', 'any' ), 'Of a nested group.' ),
				'rules' => self::items( array( 'type' => 'object' ), 'Rules of a nested group, written as these.' ),
			)
		);
		return array(
			'type'                 => array( 'object', 'null' ),
			'additionalProperties' => false,
			'properties'           => array(
				'match' => self::choice( array( 'all', 'any' ), '"all" (every rule) or "any" (one rule).' ),
				'rules' => self::items( $rule ),
			),
			'description'          => $description,
		);
	}

	/** A field. The settings of its type are further properties, checked when they arrive. */
	public static function field( array $required = array() ) {
		$text = array( 'type' => array( 'string', 'number', 'boolean', 'array', 'object' ) );
		return array_filter(
			array(
				'type'                 => 'object',
				'description'          => 'A field. Besides these, it takes the settings of its type that list-field-types shows in "defaults", for example {"type":"textarea","label":"Message","rows":8}. Anything else is refused.',
				'additionalProperties' => true,
				'required'             => $required,
				'properties'           => array(
					'id'             => self::text( 'Given by the plugin. Send it back unchanged for a field that exists.' ),
					'key'            => array(
						'type'        => 'string',
						'pattern'     => '^[a-z][a-z0-9_]{0,39}$',
						'description' => 'Short name of the answer, used by rules, e-mails and exports. Made from the label when left out.',
					),
					'type'           => self::text( 'A type of list-field-types, such as "text", "email", "select".' ),
					'label'          => self::text( 'The question, as visitors read it.' ),
					'help'           => self::text( 'A sentence under the field.' ),
					'placeholder'    => self::text(),
					'default'        => $text,
					'prefill'        => self::text( 'Name of a parameter of the page address that fills the field. Only for some types, never for sensitive fields.' ),
					'required'       => self::flag(),
					'width'          => self::choice( Schema::WIDTHS ),
					'label_position' => self::choice( array( '', 'top', 'side', 'inside', 'hidden' ) ),
					'icon'           => self::text( 'Name of an icon of the library, such as "mail". Shown in the box or beside the label.' ),
					'icon_position'  => self::choice( array( 'start', 'end', 'label' ) ),
					'tooltip'        => self::text( 'A hint behind a small "?" beside the label.' ),
					'help_position'  => self::choice( array( 'below', 'above' ) ),
					'part_labels'    => self::map( self::text(), 'Own labels for the parts of a composed field, such as {"first":"Your first name"}.' ),
					'part_placeholders' => self::map( self::text(), 'Placeholders for the parts of a composed field.' ),
					'style'          => array( 'type' => 'object', 'description' => 'Design keys that differ from the form for this field only.' ),
					'class'          => self::text( 'CSS classes.' ),
					'sensitive'      => self::flag( 'Mask the answer in e-mails and for assistants.' ),
					'errors'         => self::map( self::text(), 'Own error messages, by code such as "required".' ),
					'logic'          => self::items(
						self::object(
							array(
								'action' => self::choice( Schema::ACTIONS, 'What happens when the condition is met.' ),
								'when'   => self::when(),
								'value'  => $text,
							),
							array( 'action' )
						),
						'Rules of the field, for example [{"action":"show","when":{"match":"all","rules":[{"field":"reason","op":"is","value":"other"}]}}].'
					),
					'options'        => self::items(
						self::object(
							array(
								'value' => self::text( 'Stored answer.' ),
								'label' => self::text( 'What visitors read.' ),
								'when'  => self::when( 'When the option is offered.' ),
								'icon'        => self::text( 'Name of an icon of the library.' ),
								'image'       => array( 'type' => 'integer', 'description' => 'Id of a picture in the media library.' ),
								'description' => self::text( 'A small line under the label.' ),
								'amount'      => self::text( 'Number used by calculations, such as "49.90".' ),
							),
							array( 'label' )
						),
						'Choices of select, radio, checkboxes and multiselect.'
					),
					'fields'         => self::items( array( 'type' => 'object' ), 'Only of a "repeater": the fields of one row, written as these. Their keys differ from every other key of the form.' ),
				),
			)
		);
	}

	private static function notification() {
		$list = self::items( self::text( 'An e-mail address, or {field:key} of an e-mail field.' ) );
		return self::object(
			array(
				'id'       => self::text(),
				'name'     => self::text( 'For the owner.' ),
				'enabled'  => self::flag(),
				'to'       => $list,
				'routes'   => self::items(
					self::object(
						array(
							'to'   => self::text(),
							'when' => self::when(),
						)
					),
					'Extra recipients under a condition.'
				),
				'cc'       => $list,
				'bcc'      => $list,
				'reply_to' => self::text(),
				'subject'  => self::text(),
				'message'  => self::text( 'HTML. {all_fields} lists the answers, {field:key} one of them.' ),
				'when'     => self::when(),
				'preheader' => self::text( 'Words an inbox shows after the subject.' ),
			) + self::kept_by_a_person()
		);
	}

	/** Keys of the e-mail designer: sent back as they were read, changed by a person. */
	private static function kept_by_a_person() {
		$out = array();
		foreach ( Mail_Design::options( array() ) as $key => $value ) {
			if ( 'preheader' !== $key ) {
				$type        = 'blocks' === $key ? 'array' : ( is_array( $value ) ? 'object' : ( is_bool( $value ) ? 'boolean' : 'string' ) );
				$out[ $key ] = array(
					'type'        => $type,
					'description' => 'Set by a person in the panel. Send it back as it is.',
				);
			}
		}
		return $out;
	}

	private static function confirmation() {
		return self::object(
			array(
				'id'      => self::text(),
				'type'    => self::choice( array( 'message', 'page', 'url' ) ),
				'message' => self::text( 'HTML shown after sending.' ),
				'page_id' => self::number( 'Page to go to.', 0 ),
				'url'     => self::text( 'Address to go to.' ),
				'when'    => self::when( 'The first confirmation whose condition is met is used; the last has none.' ),
				// Set by a person; here so that a confirmation can be sent back as it was read.
				'summary'  => self::flag( 'Show the answers. Set by a person.' ),
				'buttons'  => self::items( array( 'type' => 'object' ), 'Set by a person.' ),
				'keep'     => self::flag( 'Set by a person.' ),
				'still'    => self::flag( 'Set by a person.' ),
				'confetti' => self::flag( 'Set by a person.' ),
				'delay'    => self::number( 'Set by a person.', 0, 120 ),
				'pass'     => self::items( self::text(), 'Set by a person.' ),
			)
		);
	}

	private static function settings() {
		return self::object(
			array(
				'submit'         => self::text( 'Text of the send button.' ),
				'next'           => self::text(),
				'back'           => self::text(),
				'progress'       => self::choice( array( 'none', 'bar', 'percent', 'steps', 'dots', 'tabs' ) ),
				'label_position' => self::choice( array( 'top', 'side', 'inside', 'hidden' ) ),
				'required_mark'  => self::flag(),
				'limit'          => self::object(
					array(
						'entries' => self::number( 'Most entries, 0 for no limit.', 0 ),
						'from'    => self::text( 'Y-m-d or Y-m-d H:i.' ),
						'until'   => self::text( 'Y-m-d or Y-m-d H:i.' ),
						'message' => self::text( 'Shown when the form is closed.' ),
					)
				),
				'copy'           => self::object(
					array(
						'mode'        => self::choice( array( 'off', 'ask', 'always' ), 'Copy to the sender.' ),
						'delivery'    => self::choice( array( 'text', 'link' ) ),
						'email_field' => self::text( 'Key of the e-mail field.' ),
						'fields'      => self::items( self::text() ),
						'days'        => self::number( 'Life of the link.', 1, 365 ),
					)
				),
				'privacy'        => self::object(
					array(
						'retention_days' => self::number( 'Delete entries after this many days, 0 to keep them.', 0 ),
						'store_ip'       => self::flag(),
					)
				),
				'spam'           => self::object( array( 'enabled' => self::flag( 'The anti-bot.' ) ) ),
			)
		);
	}

	/** The parts of a form document that can be written. */
	public static function document() {
		$design = array();
		foreach ( array_merge( array( 'preset' ), array_keys( Design_Tokens::types() ) ) as $key ) {
			$design[ $key ] = array( 'type' => array( 'string', 'number' ) );
		}
		return array(
			'title'         => self::text( 'Title of the form.', 200 ),
			'language'      => self::text( 'Locale the texts are written in, such as "en_US".' ),
			'languages'     => self::items( self::text(), 'Every locale of the form, such as ["en_US","it_IT"].' ),
			'fields'        => self::items( self::field( array( 'type' ) ), 'The fields in order. It replaces the whole list: to change one field use update-field.' ),
			'settings'      => self::settings(),
			'notifications' => self::items( self::notification(), 'E-mails sent for each entry. The list replaces the one there.' ),
			'confirmations' => self::items( self::confirmation(), 'What the visitor sees after sending. The list replaces the one there.' ),
			'design'        => self::object( $design ),
			'translations'  => self::map(
				self::map( self::text() ),
				'Locale => path => text, for example {"it_IT":{"title":"Contatti","field.name.label":"Nome","field.reason.option.other":"Altro","settings.submit":"Invia"}}. The locale must be in "languages". An empty text removes one.'
			),
			'integrations'  => self::map(
				self::object(
					array(
						'enabled'  => self::flag(),
						'settings' => array( 'type' => 'object' ),
						'feeds'    => self::items( array( 'type' => 'object' ) ),
					)
				),
				'By the id of an integration of list-field-types.'
			),
		);
	}

	/** A stored form. */
	public static function form( array $extra = array() ) {
		$any        = array( 'type' => array( 'object', 'array' ) );
		$properties = array(
			'id'         => self::number(),
			'title'      => self::text(),
			'status'     => self::choice( array( 'draft', 'published', 'closed' ) ),
			'version'    => self::number( '0 when it was never published.' ),
			'revision'   => self::text( 'Send it back with update-form.' ),
			'changed'    => self::flag( 'The working copy differs from what visitors see.' ),
			'entries'    => self::number( 'How many entries it has.' ),
			'updated_at' => self::text(),
			'recipients' => self::items( self::text(), 'Everybody the form sends e-mails to.' ),
			'issues'     => self::issues(),
			'needs_person' => self::text( 'Why only a person can publish the working copy, or empty.' ),
			'not_saved'    => self::items( self::object( array( 'language' => self::text(), 'path' => self::text(), 'reason' => self::text() ) ), 'Translations only a person writes.' ),
			'doc'        => self::object(
				array(
					'schema'        => self::number(),
					'title'         => self::text(),
					'language'      => self::text(),
					'languages'     => self::items( self::text() ),
					'fields'        => self::items( array( 'type' => 'object' ) ),
					'settings'      => array( 'type' => 'object' ),
					'notifications' => self::items( array( 'type' => 'object' ) ),
					'confirmations' => self::items( array( 'type' => 'object' ) ),
					'design'        => $any,
					'translations'  => $any,
					'integrations'  => $any,
				)
			),
		);
		return self::object( $properties + $extra, array( 'id', 'title', 'status' ) );
	}

	/** Problems of a form. */
	public static function issues() {
		return self::items(
			self::object(
				array(
					'level'   => self::choice( array( 'error', 'warning', 'advice' ) ),
					'code'    => self::text(),
					'message' => self::text(),
					'field'   => self::text(),
					// What some codes add.
					'setting' => self::text(),
					'where'   => self::text(),
					'value'   => self::text(),
					'plugin'  => self::text( 'The plugin that wrote an advice.' ),
					'url'     => self::text( 'A screen of the panel about an advice.' ),
				)
			),
			'Errors stop publishing; warnings and advice of other plugins do not.'
		);
	}
}
