<?php
/**
 * Plugin Name: Sample signup using OpenForms
 * Description: Test fixture: creates a form, publishes it, sends an entry and reads it back. Never shipped.
 */

defined( 'ABSPATH' ) || exit;

/**
 * @return array|WP_Error form, sent (the answer of submit) and entry.
 */
function opf_sample_signup_run() {
	$form = OpenForms\Api\Forms::create(
		array(
			'title'  => 'Sample signup',
			'fields' => array(
				array(
					'type'     => 'email',
					'key'      => 'email',
					'label'    => 'E-mail',
					'required' => true,
				),
				array(
					'type'  => 'number',
					'key'   => 'seats',
					'label' => 'Seats',
				),
			),
		)
	);
	if ( is_wp_error( $form ) ) {
		return $form;
	}
	$form = OpenForms\Api\Forms::publish( $form['id'] );
	if ( is_wp_error( $form ) ) {
		return $form;
	}
	$sent = OpenForms\Api\Entries::submit(
		$form['id'],
		array(
			'email' => 'ada@example.com',
			'seats' => 3,
		),
		array(
			'spam_check' => false,
			'key'        => 'signup-ada',
		)
	);
	if ( is_wp_error( $sent ) ) {
		return $sent;
	}
	return array(
		'form'  => $form,
		'sent'  => $sent,
		'entry' => OpenForms\Api\Entries::get( $sent['id'] ),
	);
}
