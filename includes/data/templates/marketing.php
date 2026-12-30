<?php
/**
 * Ready forms: marketing.
 *
 * @package OpenForms
 */

use OpenForms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'newsletter' => array(
		'name'        => __( 'Newsletter signup', 'openforms' ),
		'description' => __( 'E-mail address and, if wanted, a name. The address is confirmed by e-mail.', 'openforms' ),
		'words'       => __( 'newsletter, subscribe, mailing list, news, e-mail, double opt-in', 'openforms' ),
		'preset'      => 'minimal',
		'fields'      => array(
			Kit::email( array( 'width' => 'full', 'suggest_domain' => true ) ),
			Kit::field( 'first_name', 'text', __( 'First name', 'openforms' ), array( 'autocomplete' => 'given-name', 'icon' => 'user' ) ),
		),
		'submit'      => __( 'Subscribe', 'openforms' ),
		'subject'     => __( 'New newsletter signup: {field:email}', 'openforms' ),
		'thanks'      => __( 'Almost done: open the e-mail we sent you and confirm your address.', 'openforms' ),
		'letter'      => array(
			'subject'   => __( 'Welcome', 'openforms' ),
			'title'     => __( 'You are on the list', 'openforms' ),
			'lines'     => array( __( 'thank you for confirming your address. The next issue will reach you here. To leave the list, answer any of our messages.', 'openforms' ) ),
			'theme'     => 'bulletin',
			'confirmed' => true,
		),
		'settings'    => array( 'optin' => array( 'enabled' => true, 'field' => 'email' ) ),
	),
	'guide'      => array(
		'name'        => __( 'Guide in exchange for a contact', 'openforms' ),
		'description' => __( 'A file to download for who leaves an address. Choose your file in After sending, then publish.', 'openforms' ),
		'words'       => __( 'download, ebook, guide, pdf, lead magnet, white paper, gift', 'openforms' ),
		'preset'      => 'sunset',
		'fields'      => array(
			Kit::note( 'promise', __( 'Ten pages, no small talk: what to check before you start, and the mistakes to avoid.', 'openforms' ) ),
			Kit::field( 'first_name', 'text', __( 'First name', 'openforms' ), array( 'required' => true, 'autocomplete' => 'given-name', 'icon' => 'user' ) ),
			Kit::email( array( 'width' => 'full', 'suggest_domain' => true ) ),
			Kit::field( 'news', 'toggle', __( 'Send me news from time to time', 'openforms' ), array( 'help' => __( 'The guide is yours either way.', 'openforms' ) ) ),
		),
		'submit'      => __( 'Send me the guide', 'openforms' ),
		'subject'     => __( '{field:first_name} asked for the guide', 'openforms' ),
		'thanks'      => __( 'Thank you, {field:first_name}!', 'openforms' ),
		// The guide goes in one e-mail, that of "Give files": it waits for a confirmation or a yes by itself.
		'settings'    => array(
			'mail'     => array( 'theme' => 'ribbon' ),
			'download' => array(
				'enabled'      => true,
				'email_field'  => 'email',
				'title'        => __( 'Your guide', 'openforms' ),
				'button'       => __( 'Download the guide', 'openforms' ),
				'subject'      => __( '{field:first_name}, here is your guide', 'openforms' ),
				'mail_message' => __( "Hello {field:first_name},\n\nthank you for your interest. Here is the guide you asked for:\n\n{download}\n\nHave a question after reading it? Answer this e-mail.\n\n{site:name}", 'openforms' ),
			),
		),
	),
	'waitlist'   => array(
		'name'        => __( 'Waiting list', 'openforms' ),
		'description' => __( 'For a product or a place that is not there yet.', 'openforms' ),
		'words'       => __( 'waiting list, launch, coming soon, early access, notify', 'openforms' ),
		'preset'      => 'terminal',
		'fields'      => array(
			Kit::email( array( 'width' => 'full', 'suggest_domain' => true ) ),
			Kit::pick( 'use', 'radio', __( 'What will you use it for?', 'openforms' ), array( 'work' => Kit::choice( __( 'Work', 'openforms' ), 'briefcase' ), 'home' => Kit::choice( __( 'At home', 'openforms' ), 'house' ), 'look' => Kit::choice( __( 'I am just curious', 'openforms' ), 'eye' ) ), array( 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::field( 'wish', 'text', __( 'What should it do for you?', 'openforms' ), array( 'maxlength' => 200 ) ),
		),
		'submit'      => __( 'Put me on the list', 'openforms' ),
		'subject'     => __( 'Waiting list: {field:email}', 'openforms' ),
		'thanks'      => __( 'You are on the list. We will write once, when it is ready.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'You are on the list', 'openforms' ),
			'title'   => __( 'You are on the list', 'openforms' ),
			'lines'   => array( __( 'thank you for your interest. We will write to you once, when it is ready.', 'openforms' ) ),
			'theme'   => 'night',
		),
	),
	'giveaway'   => array(
		'name'        => __( 'Prize draw', 'openforms' ),
		'description' => __( 'A question to answer, age check and one entry for each address.', 'openforms' ),
		'words'       => __( 'contest, giveaway, prize, competition, win, draw', 'openforms' ),
		'preset'      => 'neon',
		'fields'      => array(
			Kit::pick( 'answer', 'radio', __( 'In which year did we open?', 'openforms' ), array( '1998' => '1998', '2004' => '2004', '2012' => '2012' ), array( 'required' => true, 'display' => 'buttons', 'layout' => '3' ) ),
			Kit::name(),
			Kit::email( array( 'width' => 'full', 'unique' => true, 'help' => __( 'One entry for each address.', 'openforms' ) ) ),
			Kit::field( 'adult', 'yesno', __( 'Are you 18 or older?', 'openforms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row' ) ),
			Kit::note( 'too_young', __( 'The prize goes to adults only. Ask a parent to take part for you.', 'openforms' ), 'warning' ) + array( 'logic' => Kit::show( 'adult', '0' ) ),
		),
		'submit'      => __( 'Take part', 'openforms' ),
		'subject'     => __( 'Prize draw: {field:name}', 'openforms' ),
		'thanks'      => __( 'You are in! We will write to the winner by e-mail.', 'openforms' ),
		'screen'      => array( 'confetti' => true ),
		'letter'      => array(
			'subject' => __( 'You are in the draw', 'openforms' ),
			'title'   => __( 'Fingers crossed', 'openforms' ),
			'lines'   => array( __( 'your entry is in. If you win, we will write to this address.', 'openforms' ) ),
			'theme'   => 'banner',
		),
	),
	'demo'       => array(
		'name'        => __( 'Product demo', 'openforms' ),
		'description' => __( 'For software and services: company, size, needs and a day for the demo.', 'openforms' ),
		'words'       => __( 'demo, trial, software, saas, sales, lead, business', 'openforms' ),
		'preset'      => 'glass',
		'fields'      => array(
			Kit::name(),
			Kit::email( array( 'label' => __( 'Work e-mail', 'openforms' ) ) ),
			Kit::phone(),
			Kit::field( 'company', 'text', __( 'Company', 'openforms' ), array( 'required' => true, 'width' => 'half', 'autocomplete' => 'organization', 'icon' => 'building-2' ) ),
			Kit::pick( 'size', 'select', __( 'People in the company', 'openforms' ), array( '1-10' => __( '1 to 10', 'openforms' ), '11-50' => __( '11 to 50', 'openforms' ), '51-250' => __( '51 to 250', 'openforms' ), 'more' => __( 'More than 250', 'openforms' ) ), array( 'required' => true, 'width' => 'half', 'icon' => 'users' ) ),
			Kit::pick( 'interest', 'checkboxes', __( 'What would you like to see?', 'openforms' ), array( 'start' => __( 'How to start', 'openforms' ), 'team' => __( 'Working as a team', 'openforms' ), 'reports' => __( 'Reports', 'openforms' ), 'connect' => __( 'Connections with other tools', 'openforms' ) ), array( 'layout' => '2' ) ),
			Kit::field( 'day', 'date', __( 'A good day for you', 'openforms' ), array( 'min' => '+1 day', 'max' => '+45 days', 'blocked_days' => array( 'd6', 'd0' ), 'icon' => 'calendar' ) ),
		),
		'submit'      => __( 'Book a demo', 'openforms' ),
		'subject'     => __( 'Demo for {field:company}', 'openforms' ),
		'thanks'      => __( 'Thank you. We will send you an invitation with the link.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your demo', 'openforms' ),
			'title'   => __( 'Let us show you around', 'openforms' ),
			'lines'   => array( __( 'thank you for your interest. We will send you an invitation with the link and prepare what you want to see.', 'openforms' ) ),
			'theme'   => 'studio',
		),
	),
);
