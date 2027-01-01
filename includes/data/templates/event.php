<?php
/**
 * Ready forms: events.
 *
 * @package OpenForms
 */

use OpenForms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'event'      => array(
		'name'        => __( 'Event registration', 'openforms' ),
		'description' => __( 'Sign-up with the names of everybody who comes and food needs.', 'openforms' ),
		'words'       => __( 'event, registration, sign up, tickets, party, participants', 'openforms' ),
		'preset'      => 'sunset',
		'fields'      => array(
			Kit::name(),
			Kit::email(),
			Kit::phone(),
			Kit::group( 'guests', __( 'Who comes with you', 'openforms' ), array(
				Kit::field( 'guest_name', 'name', __( 'Name', 'openforms' ), array( 'required' => true ) ),
				Kit::pick( 'guest_food', 'select', __( 'Food needs', 'openforms' ), array( 'vegetarian' => __( 'Vegetarian', 'openforms' ), 'vegan' => __( 'Vegan', 'openforms' ), 'gluten' => __( 'No gluten', 'openforms' ) ) ),
			), array( 'start_rows' => 0, 'max_rows' => 9, 'row_title' => __( 'Guest {n}', 'openforms' ), 'add_text' => __( 'Add a guest', 'openforms' ) ) ),
			Kit::field( 'people', 'calculation', __( 'Number of people', 'openforms' ), array( 'formula' => '{guests} + 1', 'decimals' => 0, 'help' => __( 'You included.', 'openforms' ) ) ),
			Kit::pick( 'food', 'checkboxes', __( 'Your food needs', 'openforms' ), array( 'vegetarian' => __( 'Vegetarian', 'openforms' ), 'vegan' => __( 'Vegan', 'openforms' ), 'gluten' => __( 'No gluten', 'openforms' ) ), array( 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::words( 'notes', __( 'Notes', 'openforms' ), array( 'rows' => 2 ) ),
		),
		'submit'      => __( 'Register', 'openforms' ),
		'subject'     => __( 'New registration: {field:name}, {field:people} people', 'openforms' ),
		'thanks'      => __( 'Thank you. Your registration has been received.', 'openforms' ),
		'screen'      => array( 'confetti' => true ),
		'letter'      => array(
			'subject' => __( 'You are registered', 'openforms' ),
			'title'   => __( 'See you there', 'openforms' ),
			'lines'   => array( __( 'your registration has been received. The ticket is attached: show it at the entrance, on paper or on your phone.', 'openforms' ) ),
			'answers' => array( 'people', 'guests', 'food' ),
			'theme'   => 'banner',
		),
		'settings'    => array(
			'pdf' => array( 'enabled' => true, 'template' => 'ticket', 'title' => __( 'Ticket {entry:id}', 'openforms' ), 'attach' => array( 'n00000b' ), 'on_screen' => true, 'blocks' => array(
				array( 'id' => 'p000001', 'type' => 'answers', 'keys' => array( 'name', 'people' ) ),
				array( 'id' => 'p000002', 'type' => 'qr', 'text' => '{site:url} {entry:id}', 'align' => 'center' ),
			) ),
		),
	),
	'webinar'    => array(
		'name'        => __( 'Webinar', 'openforms' ),
		'description' => __( 'Short sign-up for an online meeting, with a question to answer live.', 'openforms' ),
		'words'       => __( 'webinar, online, live, video, course, lead', 'openforms' ),
		'preset'      => 'midnight',
		'fields'      => array(
			Kit::name(),
			Kit::email( array( 'width' => 'full', 'suggest_domain' => true ) ),
			Kit::field( 'company', 'text', __( 'Company', 'openforms' ), array( 'width' => 'half', 'autocomplete' => 'organization', 'icon' => 'building-2' ) ),
			Kit::field( 'role', 'text', __( 'What you do', 'openforms' ), array( 'width' => 'half', 'autocomplete' => 'organization-title', 'icon' => 'briefcase' ) ),
			Kit::words( 'question', __( 'A question for the speaker', 'openforms' ), array( 'rows' => 3, 'maxlength' => 300 ) ),
			Kit::field( 'recording', 'toggle', __( 'Send me the recording afterwards', 'openforms' ) ),
		),
		'submit'      => __( 'Save my place', 'openforms' ),
		'subject'     => __( 'Webinar: {field:name} is coming', 'openforms' ),
		'thanks'      => __( 'Your place is saved. You will get the link by e-mail before we start.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your place is saved', 'openforms' ),
			'title'   => __( 'Your place is saved', 'openforms' ),
			'lines'   => array( __( 'thank you for signing up. We will send you the link to join before we start.', 'openforms' ) ),
			'theme'   => 'night',
		),
	),
	'conference' => array(
		'name'        => __( 'Conference', 'openforms' ),
		'description' => __( 'Kind of ticket, sessions and workshops, badge and total.', 'openforms' ),
		'words'       => __( 'conference, congress, sessions, workshop, badge, ticket, speaker', 'openforms' ),
		'preset'      => 'floating',
		'fields'      => array(
			Kit::pick( 'ticket', 'radio', __( 'Ticket', 'openforms' ), array( 'standard' => Kit::choice( __( 'Standard', 'openforms' ), 'ticket', '180', __( '180 euros', 'openforms' ) ), 'student' => Kit::choice( __( 'Student', 'openforms' ), 'graduation-cap', '60', __( '60 euros', 'openforms' ) ), 'online' => Kit::choice( __( 'Online', 'openforms' ), 'monitor', '45', __( '45 euros', 'openforms' ) ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::pick( 'sessions', 'checkboxes', __( 'Sessions you want to follow', 'openforms' ), array( 'opening' => __( '9:30, Opening talk', 'openforms' ), 'design' => __( '11:00, Design for everybody', 'openforms' ), 'data' => __( '14:00, Data that helps', 'openforms' ), 'panel' => __( '16:00, Round table', 'openforms' ) ), array( 'required' => true, 'select_all' => true ) ),
			Kit::field( 'dinner', 'toggle', __( 'Dinner with the speakers', 'openforms' ), array( 'amount' => '40', 'on_text' => __( 'Yes, 40 euros', 'openforms' ), 'logic' => Kit::show( 'ticket', array( 'standard', 'student' ) ) ) ),
			Kit::field( 'total', 'calculation', __( 'Total', 'openforms' ), array( 'formula' => '{ticket} + {dinner}', 'format' => 'currency', 'currency' => 'EUR', 'total' => true, 'total_look' => 'bar' ) ),
			Kit::name( array( 'help' => __( 'As it should be on the badge.', 'openforms' ) ) ),
			Kit::email(),
			Kit::field( 'company', 'text', __( 'Company or school', 'openforms' ), array( 'width' => 'half', 'autocomplete' => 'organization', 'icon' => 'building-2' ) ),
			Kit::pick( 'access', 'checkboxes', __( 'For an easier day', 'openforms' ), array( 'steps' => __( 'A way without steps', 'openforms' ), 'front' => __( 'A seat at the front', 'openforms' ), 'signs' => __( 'Sign language', 'openforms' ), 'call' => __( 'Call me, I would like to explain', 'openforms' ) ), array( 'layout' => '2', 'help' => __( 'No need to say why.', 'openforms' ) ) ),
		),
		'submit'      => __( 'Register', 'openforms' ),
		'subject'     => __( 'Conference: {field:ticket} for {field:name}', 'openforms' ),
		'thanks'      => __( 'Thank you. We will send you the details for the payment and your badge.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your registration', 'openforms' ),
			'title'   => __( 'We are glad you are coming', 'openforms' ),
			'lines'   => array( __( 'your registration has been received. We will send you the details for the payment, and then your badge.', 'openforms' ) ),
			'answers' => array( 'ticket', 'sessions', 'dinner', 'total' ),
			'theme'   => 'banner',
		),
	),
	'wedding'    => array(
		'name'        => __( 'Wedding reply', 'openforms' ),
		'description' => __( 'Guests say whether they come, with whom, what they eat and which song they want.', 'openforms' ),
		'words'       => __( 'wedding, rsvp, invitation, guests, marriage, party, answer', 'openforms' ),
		'preset'      => 'wedding',
		'fields'      => array(
			Kit::name(),
			Kit::field( 'coming', 'yesno', __( 'Will you be there?', 'openforms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row', 'yes_label' => __( 'With joy', 'openforms' ), 'no_label' => __( 'Sadly not', 'openforms' ) ) ),
			Kit::field( 'guests', 'number', __( 'How many of you?', 'openforms' ), array( 'required' => true, 'min' => '1', 'max' => '8', 'default' => '2', 'stepper' => true, 'logic' => Kit::show( 'coming', '1' ) ) ),
			Kit::group( 'party', __( 'Who comes and what they eat', 'openforms' ), array(
				Kit::field( 'guest', 'text', __( 'Name', 'openforms' ), array( 'required' => true ) ),
				Kit::pick( 'menu', 'radio', __( 'Dish', 'openforms' ), array( 'fish' => Kit::choice( __( 'Fish', 'openforms' ), 'fish' ), 'meat' => Kit::choice( __( 'Meat', 'openforms' ), 'beef' ), 'green' => Kit::choice( __( 'Vegetarian', 'openforms' ), 'leaf' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			), array( 'rows_from' => 'guests', 'max_rows' => 8, 'row_title' => __( 'Guest {n}', 'openforms' ), 'logic' => Kit::show( 'coming', '1' ) ) ),
			Kit::field( 'food_notes', 'text', __( 'Something you cannot eat?', 'openforms' ), array( 'sensitive' => true, 'logic' => Kit::show( 'coming', '1' ) ) ),
			Kit::field( 'song', 'text', __( 'A song that makes you dance', 'openforms' ), array( 'icon' => 'music', 'logic' => Kit::show( 'coming', '1' ) ) ),
			Kit::words( 'wish', __( 'A few words for the couple', 'openforms' ), array( 'rows' => 3 ) ),
			Kit::email( array( 'width' => 'full', 'required' => false, 'help' => __( 'For news about the day.', 'openforms' ) ) ),
		),
		'submit'      => __( 'Send the answer', 'openforms' ),
		'subject'     => __( '{field:name}: {field:coming}', 'openforms' ),
		'confirmations' => array(
			array( 'message' => '<p>' . __( 'What a pity. We will think of you and raise a glass.', 'openforms' ) . '</p>', 'when' => Kit::all( Kit::rule( 'coming', '0' ) ) ),
		),
		'thanks'      => __( 'How lovely! We cannot wait to see you.', 'openforms' ),
		'screen'      => array( 'confetti' => true ),
		'letter'      => array(
			'subject' => __( 'Thank you for your answer', 'openforms' ),
			'title'   => __( 'Thank you for your answer', 'openforms' ),
			'lines'   => array( __( 'this is what you told us. If something changes, answer this e-mail.', 'openforms' ) ),
			'answers' => array( 'coming', 'guests', 'party', 'song' ),
			'theme'   => 'garden',
		),
	),
	'speakers'   => array(
		'name'        => __( 'Call for speakers', 'openforms' ),
		'description' => __( 'Title, summary and level of a talk, and a few words about the speaker.', 'openforms' ),
		'words'       => __( 'speaker, talk, proposal, conference, call for papers, abstract', 'openforms' ),
		'preset'      => 'brutalist',
		'fields'      => array(
			Kit::field( 'talk', 'text', __( 'Title of the talk', 'openforms' ), array( 'required' => true, 'maxlength' => 100, 'icon' => 'mic' ) ),
			Kit::words( 'summary', __( 'Summary of the talk', 'openforms' ), array( 'required' => true, 'rows' => 6, 'maxlength' => 1500, 'help' => __( 'What will people know when they go home?', 'openforms' ) ) ),
			Kit::pick( 'length', 'radio', __( 'Length', 'openforms' ), array( 'short' => __( '10 minutes', 'openforms' ), 'talk' => __( '30 minutes', 'openforms' ), 'workshop' => __( 'Workshop of two hours', 'openforms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::pick( 'level', 'select', __( 'For whom', 'openforms' ), array( 'all' => __( 'Everybody', 'openforms' ), 'some' => __( 'Some experience', 'openforms' ), 'expert' => __( 'Experts', 'openforms' ) ), array( 'required' => true, 'width' => 'half' ) ),
			Kit::field( 'example', 'url', __( 'A talk you gave before', 'openforms' ), array( 'width' => 'half', 'icon' => 'video', 'placeholder' => 'https://…' ) ),
			Kit::name(),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::words( 'about', __( 'About you, in a few lines', 'openforms' ), array( 'required' => true, 'maxlength' => 600 ) ),
		),
		'submit'      => __( 'Propose the talk', 'openforms' ),
		'subject'     => __( 'Talk: {field:talk}, by {field:name}', 'openforms' ),
		'thanks'      => __( 'Thank you. We read every proposal and will tell you what we decided.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'We received your proposal', 'openforms' ),
			'title'   => __( 'Thank you for your proposal', 'openforms' ),
			'lines'   => array( __( '"{field:talk}" is with us. We read every proposal and will tell you what we decided.', 'openforms' ) ),
			'theme'   => 'studio',
		),
		'settings'    => array(
			'approval' => array( 'enabled' => true, 'email_field' => 'email', 'mail_yes' => true, 'yes_subject' => __( 'We would love to hear your talk', 'openforms' ), 'yes_message' => '<p>' . __( 'Good news: "{field:talk}" is in the programme. We will write to you about day and time.', 'openforms' ) . '</p>', 'mail_no' => true, 'no_subject' => __( 'About your talk', 'openforms' ), 'no_message' => '<p>' . __( 'Thank you for "{field:talk}". We had more proposals than places, and this time it is not in the programme. We hope to hear from you again.', 'openforms' ) . '</p>' ),
		),
	),
);
