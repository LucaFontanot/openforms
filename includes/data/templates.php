<?php
/**
 * Ready forms. Returns id => name, description, doc.
 *
 * @package OpenForms
 */

defined( 'ABSPATH' ) || exit;

$field = static function ( $key, $type, $label, $more = array() ) {
	return array_merge(
		array(
			'key'   => $key,
			'type'  => $type,
			'label' => $label,
		),
		$more
	);
};

$options = static function ( $labels ) {
	$options = array();
	foreach ( $labels as $value => $label ) {
		$options[] = array(
			'value' => $value,
			'label' => $label,
		);
	}
	return array( 'options' => $options );
};

$required = array( 'required' => true );
$half     = array(
	'required' => true,
	'width'    => 'half',
);

$name    = $field( 'name', 'name', __( 'Name', 'openforms' ), $half );
$email   = $field( 'email', 'email', __( 'Email', 'openforms' ), $half );
$phone   = $field( 'phone', 'phone', __( 'Phone', 'openforms' ) );
$privacy = $field( 'privacy', 'privacy', __( 'I have read the [privacy policy](privacy).', 'openforms' ), $required );

$form = static function ( $title, $fields, $submit, $subject, $thanks ) use ( $privacy ) {
	$fields[] = $privacy;
	return array(
		'title'         => $title,
		'fields'        => $fields,
		'settings'      => array( 'submit' => $submit ),
		'notifications' => array(
			array(
				'name'     => __( 'To me', 'openforms' ),
				'to'       => array( '{site:email}' ),
				'reply_to' => 'email',
				'subject'  => $subject,
				'message'  => '{all_fields}',
			),
		),
		'confirmations' => array( array( 'message' => $thanks ) ),
	);
};

return array(
	'contact'     => array(
		'name'        => __( 'Contact', 'openforms' ),
		'description' => __( 'Name, email and a message.', 'openforms' ),
		'doc'         => $form(
			__( 'Contact', 'openforms' ),
			array( $name, $email, $field( 'message', 'textarea', __( 'Message', 'openforms' ), $required ) ),
			__( 'Send', 'openforms' ),
			/* translators: {field:email} is replaced with the address of the sender. */
			__( 'New message from {field:email}', 'openforms' ),
			__( 'Thank you. We have received your message.', 'openforms' )
		),
	),
	'quote'       => array(
		'name'        => __( 'Quote request', 'openforms' ),
		'description' => __( 'What the person needs, the budget and when.', 'openforms' ),
		'doc'         => $form(
			__( 'Quote request', 'openforms' ),
			array(
				$name,
				$email,
				$phone,
				$field( 'company', 'text', __( 'Company', 'openforms' ), array( 'autocomplete' => 'organization' ) ),
				$field( 'details', 'textarea', __( 'What do you need?', 'openforms' ), $required ),
				$field(
					'budget',
					'select',
					__( 'Budget', 'openforms' ),
					$options(
						array(
							'small'   => __( 'Under 1,000', 'openforms' ),
							'medium'  => __( '1,000 to 5,000', 'openforms' ),
							'large'   => __( 'Over 5,000', 'openforms' ),
							'unknown' => __( 'I do not know yet', 'openforms' ),
						)
					)
				),
				$field( 'deadline', 'date', __( 'Needed by', 'openforms' ) ),
			),
			__( 'Ask for a quote', 'openforms' ),
			/* translators: {field:email} is replaced with the address of the sender. */
			__( 'New quote request from {field:email}', 'openforms' ),
			__( 'Thank you. We will get back to you with a quote.', 'openforms' )
		),
	),
	'event'       => array(
		'name'        => __( 'Event registration', 'openforms' ),
		'description' => __( 'Sign-up with the number of people and food needs.', 'openforms' ),
		'doc'         => $form(
			__( 'Event registration', 'openforms' ),
			array(
				$name,
				$email,
				$phone,
				$field(
					'people',
					'number',
					__( 'Number of people', 'openforms' ),
					array(
						'required' => true,
						'default'  => '1',
					)
				),
				$field(
					'food',
					'checkboxes',
					__( 'Food needs', 'openforms' ),
					$options(
						array(
							'vegetarian' => __( 'Vegetarian', 'openforms' ),
							'vegan'      => __( 'Vegan', 'openforms' ),
							'gluten'     => __( 'No gluten', 'openforms' ),
						)
					)
				),
				$field( 'notes', 'textarea', __( 'Notes', 'openforms' ) ),
			),
			__( 'Register', 'openforms' ),
			/* translators: {field:email} is replaced with the address of the sender. */
			__( 'New registration from {field:email}', 'openforms' ),
			__( 'Thank you. Your registration has been received.', 'openforms' )
		),
	),
	'feedback'    => array(
		'name'        => __( 'Feedback', 'openforms' ),
		'description' => __( 'A rating and a comment.', 'openforms' ),
		'doc'         => $form(
			__( 'Feedback', 'openforms' ),
			array(
				$field(
					'rating',
					'radio',
					__( 'How was your experience?', 'openforms' ),
					$required + $options(
						array(
							'good' => __( 'Good', 'openforms' ),
							'fair' => __( 'So-so', 'openforms' ),
							'poor' => __( 'Poor', 'openforms' ),
						)
					)
				),
				$field( 'comment', 'textarea', __( 'What should we know?', 'openforms' ) ),
				$field( 'email', 'email', __( 'Email, if you want an answer', 'openforms' ) ),
			),
			__( 'Send feedback', 'openforms' ),
			__( 'New feedback', 'openforms' ),
			__( 'Thank you for your feedback.', 'openforms' )
		),
	),
	'application' => array(
		'name'        => __( 'Job application', 'openforms' ),
		'description' => __( 'Contact details, position and a short introduction.', 'openforms' ),
		'doc'         => $form(
			__( 'Job application', 'openforms' ),
			array(
				$name,
				$email,
				$phone,
				$field( 'position', 'text', __( 'Position', 'openforms' ), $required ),
				$field( 'profile', 'url', __( 'Link to your CV or profile', 'openforms' ) ),
				$field( 'about', 'textarea', __( 'About you', 'openforms' ), $required ),
				$field( 'start', 'date', __( 'You can start from', 'openforms' ) ),
			),
			__( 'Apply', 'openforms' ),
			/* translators: {field:email} is replaced with the address of the sender. */
			__( 'New application from {field:email}', 'openforms' ),
			__( 'Thank you. We have received your application.', 'openforms' )
		),
	),
	'newsletter'  => array(
		'name'        => __( 'Newsletter signup', 'openforms' ),
		'description' => __( 'Email address and, if wanted, a name.', 'openforms' ),
		'doc'         => $form(
			__( 'Newsletter signup', 'openforms' ),
			array(
				$field( 'email', 'email', __( 'Email', 'openforms' ), $required ),
				$field( 'first_name', 'text', __( 'First name', 'openforms' ), array( 'autocomplete' => 'given-name' ) ),
			),
			__( 'Subscribe', 'openforms' ),
			/* translators: {field:email} is replaced with the address of the sender. */
			__( 'New newsletter signup: {field:email}', 'openforms' ),
			__( 'Thank you. You are on the list.', 'openforms' )
		),
	),
);
