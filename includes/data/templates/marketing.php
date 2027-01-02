<?php
/**
 * Ready forms: marketing.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'newsletter' => array(
		'name'        => __( 'Newsletter signup', 'liberonda-forms' ),
		'description' => __( 'E-mail address and, if wanted, a name. The address is confirmed by e-mail.', 'liberonda-forms' ),
		'words'       => __( 'newsletter, subscribe, mailing list, news, e-mail, double opt-in', 'liberonda-forms' ),
		'preset'      => 'minimal',
		'fields'      => array(
			Kit::email( array( 'width' => 'full', 'suggest_domain' => true ) ),
			Kit::field( 'first_name', 'text', __( 'First name', 'liberonda-forms' ), array( 'autocomplete' => 'given-name', 'icon' => 'user' ) ),
		),
		'submit'      => __( 'Subscribe', 'liberonda-forms' ),
		'subject'     => __( 'New newsletter signup: {field:email}', 'liberonda-forms' ),
		'thanks'      => __( 'Almost done: open the e-mail we sent you and confirm your address.', 'liberonda-forms' ),
		'letter'      => array(
			'subject'   => __( 'Welcome', 'liberonda-forms' ),
			'title'     => __( 'You are on the list', 'liberonda-forms' ),
			'lines'     => array( __( 'thank you for confirming your address. The next issue will reach you here. To leave the list, answer any of our messages.', 'liberonda-forms' ) ),
			'theme'     => 'bulletin',
			'confirmed' => true,
		),
		'settings'    => array( 'optin' => array( 'enabled' => true, 'field' => 'email' ) ),
	),
	'guide'      => array(
		'name'        => __( 'Guide in exchange for a contact', 'liberonda-forms' ),
		'description' => __( 'A file to download for who leaves an address. Choose your file in After sending, then publish.', 'liberonda-forms' ),
		'words'       => __( 'download, ebook, guide, pdf, lead magnet, white paper, gift', 'liberonda-forms' ),
		'preset'      => 'sunset',
		'fields'      => array(
			Kit::note( 'promise', __( 'Ten pages, no small talk: what to check before you start, and the mistakes to avoid.', 'liberonda-forms' ) ),
			Kit::field( 'first_name', 'text', __( 'First name', 'liberonda-forms' ), array( 'required' => true, 'autocomplete' => 'given-name', 'icon' => 'user' ) ),
			Kit::email( array( 'width' => 'full', 'suggest_domain' => true ) ),
			Kit::field( 'news', 'toggle', __( 'Send me news from time to time', 'liberonda-forms' ), array( 'help' => __( 'The guide is yours either way.', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Send me the guide', 'liberonda-forms' ),
		'subject'     => __( '{field:first_name} asked for the guide', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you, {field:first_name}!', 'liberonda-forms' ),
		// The guide goes in one e-mail, that of "Give files": it waits for a confirmation or a yes by itself.
		'settings'    => array(
			'mail'     => array( 'theme' => 'ribbon' ),
			'download' => array(
				'enabled'      => true,
				'email_field'  => 'email',
				'title'        => __( 'Your guide', 'liberonda-forms' ),
				'button'       => __( 'Download the guide', 'liberonda-forms' ),
				'subject'      => __( '{field:first_name}, here is your guide', 'liberonda-forms' ),
				'mail_message' => __( "Hello {field:first_name},\n\nthank you for your interest. Here is the guide you asked for:\n\n{download}\n\nHave a question after reading it? Answer this e-mail.\n\n{site:name}", 'liberonda-forms' ),
			),
		),
	),
	'waitlist'   => array(
		'name'        => __( 'Waiting list', 'liberonda-forms' ),
		'description' => __( 'For a product or a place that is not there yet.', 'liberonda-forms' ),
		'words'       => __( 'waiting list, launch, coming soon, early access, notify', 'liberonda-forms' ),
		'preset'      => 'terminal',
		'fields'      => array(
			Kit::email( array( 'width' => 'full', 'suggest_domain' => true ) ),
			Kit::pick( 'use', 'radio', __( 'What will you use it for?', 'liberonda-forms' ), array( 'work' => Kit::choice( __( 'Work', 'liberonda-forms' ), 'briefcase' ), 'home' => Kit::choice( __( 'At home', 'liberonda-forms' ), 'house' ), 'look' => Kit::choice( __( 'I am just curious', 'liberonda-forms' ), 'eye' ) ), array( 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::field( 'wish', 'text', __( 'What should it do for you?', 'liberonda-forms' ), array( 'maxlength' => 200 ) ),
		),
		'submit'      => __( 'Put me on the list', 'liberonda-forms' ),
		'subject'     => __( 'Waiting list: {field:email}', 'liberonda-forms' ),
		'thanks'      => __( 'You are on the list. We will write once, when it is ready.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'You are on the list', 'liberonda-forms' ),
			'title'   => __( 'You are on the list', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for your interest. We will write to you once, when it is ready.', 'liberonda-forms' ) ),
			'theme'   => 'night',
		),
	),
	'giveaway'   => array(
		'name'        => __( 'Prize draw', 'liberonda-forms' ),
		'description' => __( 'A question to answer, age check and one entry for each address.', 'liberonda-forms' ),
		'words'       => __( 'contest, giveaway, prize, competition, win, draw', 'liberonda-forms' ),
		'preset'      => 'neon',
		'fields'      => array(
			Kit::pick( 'answer', 'radio', __( 'In which year did we open?', 'liberonda-forms' ), array( '1998' => '1998', '2004' => '2004', '2012' => '2012' ), array( 'required' => true, 'display' => 'buttons', 'layout' => '3' ) ),
			Kit::name(),
			Kit::email( array( 'width' => 'full', 'unique' => true, 'help' => __( 'One entry for each address.', 'liberonda-forms' ) ) ),
			Kit::field( 'adult', 'yesno', __( 'Are you 18 or older?', 'liberonda-forms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row' ) ),
			Kit::note( 'too_young', __( 'The prize goes to adults only. Ask a parent to take part for you.', 'liberonda-forms' ), 'warning' ) + array( 'logic' => Kit::show( 'adult', '0' ) ),
		),
		'submit'      => __( 'Take part', 'liberonda-forms' ),
		'subject'     => __( 'Prize draw: {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'You are in! We will write to the winner by e-mail.', 'liberonda-forms' ),
		'screen'      => array( 'confetti' => true ),
		'letter'      => array(
			'subject' => __( 'You are in the draw', 'liberonda-forms' ),
			'title'   => __( 'Fingers crossed', 'liberonda-forms' ),
			'lines'   => array( __( 'your entry is in. If you win, we will write to this address.', 'liberonda-forms' ) ),
			'theme'   => 'banner',
		),
	),
	'demo'       => array(
		'name'        => __( 'Product demo', 'liberonda-forms' ),
		'description' => __( 'For software and services: company, size, needs and a day for the demo.', 'liberonda-forms' ),
		'words'       => __( 'demo, trial, software, saas, sales, lead, business', 'liberonda-forms' ),
		'preset'      => 'glass',
		'fields'      => array(
			Kit::name(),
			Kit::email( array( 'label' => __( 'Work e-mail', 'liberonda-forms' ) ) ),
			Kit::phone(),
			Kit::field( 'company', 'text', __( 'Company', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'autocomplete' => 'organization', 'icon' => 'building-2' ) ),
			Kit::pick( 'size', 'select', __( 'People in the company', 'liberonda-forms' ), array( '1-10' => __( '1 to 10', 'liberonda-forms' ), '11-50' => __( '11 to 50', 'liberonda-forms' ), '51-250' => __( '51 to 250', 'liberonda-forms' ), 'more' => __( 'More than 250', 'liberonda-forms' ) ), array( 'required' => true, 'width' => 'half', 'icon' => 'users' ) ),
			Kit::pick( 'interest', 'checkboxes', __( 'What would you like to see?', 'liberonda-forms' ), array( 'start' => __( 'How to start', 'liberonda-forms' ), 'team' => __( 'Working as a team', 'liberonda-forms' ), 'reports' => __( 'Reports', 'liberonda-forms' ), 'connect' => __( 'Connections with other tools', 'liberonda-forms' ) ), array( 'layout' => '2' ) ),
			Kit::field( 'day', 'date', __( 'A good day for you', 'liberonda-forms' ), array( 'min' => '+1 day', 'max' => '+45 days', 'blocked_days' => array( 'd6', 'd0' ), 'icon' => 'calendar' ) ),
		),
		'submit'      => __( 'Book a demo', 'liberonda-forms' ),
		'subject'     => __( 'Demo for {field:company}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We will send you an invitation with the link.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your demo', 'liberonda-forms' ),
			'title'   => __( 'Let us show you around', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for your interest. We will send you an invitation with the link and prepare what you want to see.', 'liberonda-forms' ) ),
			'theme'   => 'studio',
		),
	),
);
