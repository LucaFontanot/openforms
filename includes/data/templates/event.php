<?php
/**
 * Ready forms: events.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'event'      => array(
		'name'        => __( 'Event registration', 'liberonda-forms' ),
		'description' => __( 'Sign-up with the names of everybody who comes and food needs.', 'liberonda-forms' ),
		'words'       => __( 'event, registration, sign up, tickets, party, participants', 'liberonda-forms' ),
		'preset'      => 'sunset',
		'fields'      => array(
			Kit::name(),
			Kit::email(),
			Kit::phone(),
			Kit::group( 'guests', __( 'Who comes with you', 'liberonda-forms' ), array(
				Kit::field( 'guest_name', 'name', __( 'Name', 'liberonda-forms' ), array( 'required' => true ) ),
				Kit::pick( 'guest_food', 'select', __( 'Food needs', 'liberonda-forms' ), array( 'vegetarian' => __( 'Vegetarian', 'liberonda-forms' ), 'vegan' => __( 'Vegan', 'liberonda-forms' ), 'gluten' => __( 'No gluten', 'liberonda-forms' ) ) ),
			), array( 'start_rows' => 0, 'max_rows' => 9, 'row_title' => __( 'Guest {n}', 'liberonda-forms' ), 'add_text' => __( 'Add a guest', 'liberonda-forms' ) ) ),
			Kit::field( 'people', 'calculation', __( 'Number of people', 'liberonda-forms' ), array( 'formula' => '{guests} + 1', 'decimals' => 0, 'help' => __( 'You included.', 'liberonda-forms' ) ) ),
			Kit::pick( 'food', 'checkboxes', __( 'Your food needs', 'liberonda-forms' ), array( 'vegetarian' => __( 'Vegetarian', 'liberonda-forms' ), 'vegan' => __( 'Vegan', 'liberonda-forms' ), 'gluten' => __( 'No gluten', 'liberonda-forms' ) ), array( 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::words( 'notes', __( 'Notes', 'liberonda-forms' ), array( 'rows' => 2 ) ),
		),
		'submit'      => __( 'Register', 'liberonda-forms' ),
		'subject'     => __( 'New registration: {field:name}, {field:people} people', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. Your registration has been received.', 'liberonda-forms' ),
		'screen'      => array( 'confetti' => true ),
		'letter'      => array(
			'subject' => __( 'You are registered', 'liberonda-forms' ),
			'title'   => __( 'See you there', 'liberonda-forms' ),
			'lines'   => array( __( 'your registration has been received. The ticket is attached: show it at the entrance, on paper or on your phone.', 'liberonda-forms' ) ),
			'answers' => array( 'people', 'guests', 'food' ),
			'theme'   => 'banner',
		),
		'settings'    => array(
			'pdf' => array( 'enabled' => true, 'template' => 'ticket', 'title' => __( 'Ticket {entry:id}', 'liberonda-forms' ), 'attach' => array( 'n00000b' ), 'on_screen' => true, 'blocks' => array(
				array( 'id' => 'p000001', 'type' => 'answers', 'keys' => array( 'name', 'people' ) ),
				array( 'id' => 'p000002', 'type' => 'qr', 'text' => '{site:url} {entry:id}', 'align' => 'center' ),
			) ),
		),
	),
	'webinar'    => array(
		'name'        => __( 'Webinar', 'liberonda-forms' ),
		'description' => __( 'Short sign-up for an online meeting, with a question to answer live.', 'liberonda-forms' ),
		'words'       => __( 'webinar, online, live, video, course, lead', 'liberonda-forms' ),
		'preset'      => 'midnight',
		'fields'      => array(
			Kit::name(),
			Kit::email( array( 'width' => 'full', 'suggest_domain' => true ) ),
			Kit::field( 'company', 'text', __( 'Company', 'liberonda-forms' ), array( 'width' => 'half', 'autocomplete' => 'organization', 'icon' => 'building-2' ) ),
			Kit::field( 'role', 'text', __( 'What you do', 'liberonda-forms' ), array( 'width' => 'half', 'autocomplete' => 'organization-title', 'icon' => 'briefcase' ) ),
			Kit::words( 'question', __( 'A question for the speaker', 'liberonda-forms' ), array( 'rows' => 3, 'maxlength' => 300 ) ),
			Kit::field( 'recording', 'toggle', __( 'Send me the recording afterwards', 'liberonda-forms' ) ),
		),
		'submit'      => __( 'Save my place', 'liberonda-forms' ),
		'subject'     => __( 'Webinar: {field:name} is coming', 'liberonda-forms' ),
		'thanks'      => __( 'Your place is saved. You will get the link by e-mail before we start.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your place is saved', 'liberonda-forms' ),
			'title'   => __( 'Your place is saved', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for signing up. We will send you the link to join before we start.', 'liberonda-forms' ) ),
			'theme'   => 'night',
		),
	),
	'conference' => array(
		'name'        => __( 'Conference', 'liberonda-forms' ),
		'description' => __( 'Kind of ticket, sessions and workshops, badge and total.', 'liberonda-forms' ),
		'words'       => __( 'conference, congress, sessions, workshop, badge, ticket, speaker', 'liberonda-forms' ),
		'preset'      => 'floating',
		'fields'      => array(
			Kit::pick( 'ticket', 'radio', __( 'Ticket', 'liberonda-forms' ), array( 'standard' => Kit::choice( __( 'Standard', 'liberonda-forms' ), 'ticket', '180', __( '180 euros', 'liberonda-forms' ) ), 'student' => Kit::choice( __( 'Student', 'liberonda-forms' ), 'graduation-cap', '60', __( '60 euros', 'liberonda-forms' ) ), 'online' => Kit::choice( __( 'Online', 'liberonda-forms' ), 'monitor', '45', __( '45 euros', 'liberonda-forms' ) ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::pick( 'sessions', 'checkboxes', __( 'Sessions you want to follow', 'liberonda-forms' ), array( 'opening' => __( '9:30, Opening talk', 'liberonda-forms' ), 'design' => __( '11:00, Design for everybody', 'liberonda-forms' ), 'data' => __( '14:00, Data that helps', 'liberonda-forms' ), 'panel' => __( '16:00, Round table', 'liberonda-forms' ) ), array( 'required' => true, 'select_all' => true ) ),
			Kit::field( 'dinner', 'toggle', __( 'Dinner with the speakers', 'liberonda-forms' ), array( 'amount' => '40', 'on_text' => __( 'Yes, 40 euros', 'liberonda-forms' ), 'logic' => Kit::show( 'ticket', array( 'standard', 'student' ) ) ) ),
			Kit::field( 'total', 'calculation', __( 'Total', 'liberonda-forms' ), array( 'formula' => '{ticket} + {dinner}', 'format' => 'currency', 'currency' => 'EUR', 'total' => true, 'total_look' => 'bar' ) ),
			Kit::name( array( 'help' => __( 'As it should be on the badge.', 'liberonda-forms' ) ) ),
			Kit::email(),
			Kit::field( 'company', 'text', __( 'Company or school', 'liberonda-forms' ), array( 'width' => 'half', 'autocomplete' => 'organization', 'icon' => 'building-2' ) ),
			Kit::pick( 'access', 'checkboxes', __( 'For an easier day', 'liberonda-forms' ), array( 'steps' => __( 'A way without steps', 'liberonda-forms' ), 'front' => __( 'A seat at the front', 'liberonda-forms' ), 'signs' => __( 'Sign language', 'liberonda-forms' ), 'call' => __( 'Call me, I would like to explain', 'liberonda-forms' ) ), array( 'layout' => '2', 'help' => __( 'No need to say why.', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Register', 'liberonda-forms' ),
		'subject'     => __( 'Conference: {field:ticket} for {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We will send you the details for the payment and your badge.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your registration', 'liberonda-forms' ),
			'title'   => __( 'We are glad you are coming', 'liberonda-forms' ),
			'lines'   => array( __( 'your registration has been received. We will send you the details for the payment, and then your badge.', 'liberonda-forms' ) ),
			'answers' => array( 'ticket', 'sessions', 'dinner', 'total' ),
			'theme'   => 'banner',
		),
	),
	'wedding'    => array(
		'name'        => __( 'Wedding reply', 'liberonda-forms' ),
		'description' => __( 'Guests say whether they come, with whom, what they eat and which song they want.', 'liberonda-forms' ),
		'words'       => __( 'wedding, rsvp, invitation, guests, marriage, party, answer', 'liberonda-forms' ),
		'preset'      => 'wedding',
		'fields'      => array(
			Kit::name(),
			Kit::field( 'coming', 'yesno', __( 'Will you be there?', 'liberonda-forms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row', 'yes_label' => __( 'With joy', 'liberonda-forms' ), 'no_label' => __( 'Sadly not', 'liberonda-forms' ) ) ),
			Kit::field( 'guests', 'number', __( 'How many of you?', 'liberonda-forms' ), array( 'required' => true, 'min' => '1', 'max' => '8', 'default' => '2', 'stepper' => true, 'logic' => Kit::show( 'coming', '1' ) ) ),
			Kit::group( 'party', __( 'Who comes and what they eat', 'liberonda-forms' ), array(
				Kit::field( 'guest', 'text', __( 'Name', 'liberonda-forms' ), array( 'required' => true ) ),
				Kit::pick( 'menu', 'radio', __( 'Dish', 'liberonda-forms' ), array( 'fish' => Kit::choice( __( 'Fish', 'liberonda-forms' ), 'fish' ), 'meat' => Kit::choice( __( 'Meat', 'liberonda-forms' ), 'beef' ), 'green' => Kit::choice( __( 'Vegetarian', 'liberonda-forms' ), 'leaf' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			), array( 'rows_from' => 'guests', 'max_rows' => 8, 'row_title' => __( 'Guest {n}', 'liberonda-forms' ), 'logic' => Kit::show( 'coming', '1' ) ) ),
			Kit::field( 'food_notes', 'text', __( 'Something you cannot eat?', 'liberonda-forms' ), array( 'sensitive' => true, 'logic' => Kit::show( 'coming', '1' ) ) ),
			Kit::field( 'song', 'text', __( 'A song that makes you dance', 'liberonda-forms' ), array( 'icon' => 'music', 'logic' => Kit::show( 'coming', '1' ) ) ),
			Kit::words( 'wish', __( 'A few words for the couple', 'liberonda-forms' ), array( 'rows' => 3 ) ),
			Kit::email( array( 'width' => 'full', 'required' => false, 'help' => __( 'For news about the day.', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Send the answer', 'liberonda-forms' ),
		'subject'     => __( '{field:name}: {field:coming}', 'liberonda-forms' ),
		'confirmations' => array(
			array( 'message' => '<p>' . __( 'What a pity. We will think of you and raise a glass.', 'liberonda-forms' ) . '</p>', 'when' => Kit::all( Kit::rule( 'coming', '0' ) ) ),
		),
		'thanks'      => __( 'How lovely! We cannot wait to see you.', 'liberonda-forms' ),
		'screen'      => array( 'confetti' => true ),
		'letter'      => array(
			'subject' => __( 'Thank you for your answer', 'liberonda-forms' ),
			'title'   => __( 'Thank you for your answer', 'liberonda-forms' ),
			'lines'   => array( __( 'this is what you told us. If something changes, answer this e-mail.', 'liberonda-forms' ) ),
			'answers' => array( 'coming', 'guests', 'party', 'song' ),
			'theme'   => 'garden',
		),
	),
	'speakers'   => array(
		'name'        => __( 'Call for speakers', 'liberonda-forms' ),
		'description' => __( 'Title, summary and level of a talk, and a few words about the speaker.', 'liberonda-forms' ),
		'words'       => __( 'speaker, talk, proposal, conference, call for papers, abstract', 'liberonda-forms' ),
		'preset'      => 'brutalist',
		'fields'      => array(
			Kit::field( 'talk', 'text', __( 'Title of the talk', 'liberonda-forms' ), array( 'required' => true, 'maxlength' => 100, 'icon' => 'mic' ) ),
			Kit::words( 'summary', __( 'Summary of the talk', 'liberonda-forms' ), array( 'required' => true, 'rows' => 6, 'maxlength' => 1500, 'help' => __( 'What will people know when they go home?', 'liberonda-forms' ) ) ),
			Kit::pick( 'length', 'radio', __( 'Length', 'liberonda-forms' ), array( 'short' => __( '10 minutes', 'liberonda-forms' ), 'talk' => __( '30 minutes', 'liberonda-forms' ), 'workshop' => __( 'Workshop of two hours', 'liberonda-forms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::pick( 'level', 'select', __( 'For whom', 'liberonda-forms' ), array( 'all' => __( 'Everybody', 'liberonda-forms' ), 'some' => __( 'Some experience', 'liberonda-forms' ), 'expert' => __( 'Experts', 'liberonda-forms' ) ), array( 'required' => true, 'width' => 'half' ) ),
			Kit::field( 'example', 'url', __( 'A talk you gave before', 'liberonda-forms' ), array( 'width' => 'half', 'icon' => 'video', 'placeholder' => 'https://…' ) ),
			Kit::name(),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::words( 'about', __( 'About you, in a few lines', 'liberonda-forms' ), array( 'required' => true, 'maxlength' => 600 ) ),
		),
		'submit'      => __( 'Propose the talk', 'liberonda-forms' ),
		'subject'     => __( 'Talk: {field:talk}, by {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We read every proposal and will tell you what we decided.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'We received your proposal', 'liberonda-forms' ),
			'title'   => __( 'Thank you for your proposal', 'liberonda-forms' ),
			'lines'   => array( __( '"{field:talk}" is with us. We read every proposal and will tell you what we decided.', 'liberonda-forms' ) ),
			'theme'   => 'studio',
		),
		'settings'    => array(
			'approval' => array( 'enabled' => true, 'email_field' => 'email', 'mail_yes' => true, 'yes_subject' => __( 'We would love to hear your talk', 'liberonda-forms' ), 'yes_message' => '<p>' . __( 'Good news: "{field:talk}" is in the programme. We will write to you about day and time.', 'liberonda-forms' ) . '</p>', 'mail_no' => true, 'no_subject' => __( 'About your talk', 'liberonda-forms' ), 'no_message' => '<p>' . __( 'Thank you for "{field:talk}". We had more proposals than places, and this time it is not in the programme. We hope to hear from you again.', 'liberonda-forms' ) . '</p>' ),
		),
	),
);
