<?php
/**
 * Ready forms: associations and charity.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'volunteer'       => array(
		'name'        => __( 'Volunteers', 'liberonda-forms' ),
		'description' => __( 'What people can do, when they are free and why they want to help.', 'liberonda-forms' ),
		'words'       => __( 'volunteer, help, charity, association, time, community', 'liberonda-forms' ),
		'preset'      => 'nature',
		'fields'      => array(
			Kit::pick( 'help', 'checkboxes', __( 'How would you like to help?', 'liberonda-forms' ), array( 'people' => Kit::choice( __( 'With people', 'liberonda-forms' ), 'hand-heart' ), 'events' => Kit::choice( __( 'At events', 'liberonda-forms' ), 'party-popper' ), 'driving' => Kit::choice( __( 'Driving', 'liberonda-forms' ), 'car' ), 'office' => Kit::choice( __( 'In the office', 'liberonda-forms' ), 'laptop' ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner', 'other' => true ) ),
			Kit::table( 'free', __( 'When are you free?', 'liberonda-forms' ), array( 'week' => __( 'During the week', 'liberonda-forms' ), 'weekend' => __( 'At the weekend', 'liberonda-forms' ) ), array( 'morning' => __( 'Morning', 'liberonda-forms' ), 'afternoon' => __( 'Afternoon', 'liberonda-forms' ), 'evening' => __( 'Evening', 'liberonda-forms' ) ), array( 'row_answer' => 'many' ) ),
			Kit::field( 'hours', 'slider', __( 'Hours a month', 'liberonda-forms' ), array( 'min' => '2', 'max' => '40', 'step' => '2', 'default' => '8', 'bubble' => 'bubble' ) ),
			Kit::field( 'adult', 'yesno', __( 'Are you 18 or older?', 'liberonda-forms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row' ) ),
			Kit::note( 'minors', __( 'Great that you want to help. We will also need the permission of a parent.', 'liberonda-forms' ), 'info' ) + array( 'logic' => Kit::show( 'adult', '0' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
			Kit::words( 'why', __( 'Why do you want to help?', 'liberonda-forms' ), array( 'rows' => 3 ) ),
		),
		'submit'      => __( 'Count me in', 'liberonda-forms' ),
		'subject'     => __( 'New volunteer: {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you! We will invite you to meet us.', 'liberonda-forms' ),
		'screen'      => array( 'confetti' => true ),
		'letter'      => array(
			'subject' => __( 'Thank you for helping', 'liberonda-forms' ),
			'title'   => __( 'It is good to have you', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for giving your time. We will invite you to meet us and find the right place for you.', 'liberonda-forms' ) ),
			'theme'   => 'garden',
		),
	),
	'donation_pledge' => array(
		'name'        => __( 'Promise of a donation', 'liberonda-forms' ),
		'description' => __( 'Amount, once or every month. You send the bank details afterwards.', 'liberonda-forms' ),
		'words'       => __( 'donation, donate, charity, pledge, gift, support, fundraising', 'liberonda-forms' ),
		'preset'      => 'sunset',
		'fields'      => array(
			Kit::pick( 'amount', 'radio', __( 'I would like to give', 'liberonda-forms' ), array( '20' => Kit::choice( __( '20 euros', 'liberonda-forms' ), '', '20' ), '50' => Kit::choice( __( '50 euros', 'liberonda-forms' ), '', '50' ), '100' => Kit::choice( __( '100 euros', 'liberonda-forms' ), '', '100' ), 'own' => Kit::choice( __( 'Another amount', 'liberonda-forms' ), '', '0' ) ), array( 'required' => true, 'display' => 'buttons', 'layout' => '4' ) ),
			Kit::field( 'own_amount', 'currency', __( 'Amount', 'liberonda-forms' ), array( 'required' => true, 'min' => '1', 'currency' => 'EUR', 'logic' => Kit::show( 'amount', 'own' ) ) ),
			Kit::pick( 'often', 'radio', __( 'How often?', 'liberonda-forms' ), array( 'once' => Kit::choice( __( 'Once', 'liberonda-forms' ), '', '1' ), 'month' => Kit::choice( __( 'Every month', 'liberonda-forms' ), '', '12' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row', 'default' => 'once' ) ),
			Kit::field( 'year', 'calculation', __( 'Your help in a year', 'liberonda-forms' ), array( 'formula' => '( {amount} + {own_amount} ) * {often}', 'format' => 'currency', 'currency' => 'EUR', 'total' => true, 'total_look' => 'bar' ) ),
			Kit::name(),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::field( 'receipt', 'toggle', __( 'I need a receipt for my taxes', 'liberonda-forms' ) ),
			Kit::field( 'tax_number', 'text', __( 'Your tax code', 'liberonda-forms' ), array( 'required' => true, 'text_kind' => 'tax', 'logic' => Kit::show( 'receipt', '1' ) ) ),
			Kit::field( 'dedication', 'text', __( 'In the name of somebody?', 'liberonda-forms' ), array( 'icon' => 'heart' ) ),
		),
		'submit'      => __( 'I want to help', 'liberonda-forms' ),
		'subject'     => __( '{field:name} promises {field:year}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you from the heart. We will send you an e-mail with our bank details.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Thank you from the heart', 'liberonda-forms' ),
			'title'   => __( 'Thank you from the heart', 'liberonda-forms' ),
			'lines'   => array( __( 'your promise means a lot to us. The next message has our bank details. Nothing was charged.', 'liberonda-forms' ) ),
			'answers' => array( 'amount', 'own_amount', 'often', 'dedication' ),
			'theme'   => 'garden',
		),
	),
	'help_request'    => array(
		'name'        => __( 'Request for help', 'liberonda-forms' ),
		'description' => __( 'For people who need food, a lift or company. Few questions, kind words.', 'liberonda-forms' ),
		'words'       => __( 'help, community, food, elderly, assistance, charity, neighbour', 'liberonda-forms' ),
		'preset'      => 'accessible',
		'fields'      => array(
			Kit::pick( 'need', 'checkboxes', __( 'What do you need?', 'liberonda-forms' ), array( 'food' => __( 'Food', 'liberonda-forms' ), 'lift' => __( 'A lift to a visit', 'liberonda-forms' ), 'company' => __( 'Some company', 'liberonda-forms' ), 'papers' => __( 'Help with papers', 'liberonda-forms' ) ), array( 'required' => true, 'other' => true ) ),
			Kit::name(),
			Kit::phone( array( 'required' => true, 'width' => 'full' ) ),
			Kit::field( 'area', 'text', __( 'Town or area', 'liberonda-forms' ), array( 'required' => true, 'icon' => 'map-pin' ) ),
			Kit::words( 'details', __( 'Tell us what you feel like telling', 'liberonda-forms' ), array( 'sensitive' => true, 'help' => __( 'No need to write about your health: we will talk about it on the phone.', 'liberonda-forms' ) ) ),
			Kit::email( array( 'width' => 'full', 'required' => false, 'help' => __( 'If you have one.', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Ask for help', 'liberonda-forms' ),
		'subject'     => __( 'Somebody needs help in {field:area}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you for telling us. A volunteer will call you.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'We will call you', 'liberonda-forms' ),
			'title'   => __( 'You are not alone', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for telling us. A volunteer will call you on the number you gave.', 'liberonda-forms' ) ),
			'theme'   => 'plain',
		),
	),
	'sponsor'         => array(
		'name'        => __( 'Become a sponsor', 'liberonda-forms' ),
		'description' => __( 'Companies choose how to support an event or a team.', 'liberonda-forms' ),
		'words'       => __( 'sponsor, company, event, team, support, partner', 'liberonda-forms' ),
		'preset'      => 'luxury',
		'fields'      => array(
			Kit::pick( 'level', 'radio', __( 'How would you like to support us?', 'liberonda-forms' ), array( 'gold' => Kit::choice( __( 'Gold', 'liberonda-forms' ), 'award', '', __( 'Logo on everything, ten tickets', 'liberonda-forms' ) ), 'silver' => Kit::choice( __( 'Silver', 'liberonda-forms' ), 'medal', '', __( 'Logo on the site, four tickets', 'liberonda-forms' ) ), 'goods' => Kit::choice( __( 'With goods', 'liberonda-forms' ), 'gift', '', __( 'Food, prizes, material', 'liberonda-forms' ) ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::field( 'goods', 'text', __( 'What would you give?', 'liberonda-forms' ), array( 'required' => true, 'logic' => Kit::show( 'level', 'goods' ) ) ),
			Kit::field( 'company', 'text', __( 'Company', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'autocomplete' => 'organization', 'icon' => 'building-2' ) ),
			Kit::field( 'website', 'url', __( 'Website', 'liberonda-forms' ), array( 'width' => 'half', 'icon' => 'globe', 'placeholder' => 'https://…' ) ),
			Kit::name( array( 'label' => __( 'Contact person', 'liberonda-forms' ) ) ),
			Kit::email(),
			Kit::phone(),
			Kit::field( 'logo', 'file', __( 'Your logo', 'liberonda-forms' ), array( 'kinds' => array( 'image', 'document' ), 'max_size' => '10' ) ),
		),
		'submit'      => __( 'Support us', 'liberonda-forms' ),
		'subject'     => __( 'Sponsor: {field:company}, {field:level}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you! We will call you to agree on the details.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your support', 'liberonda-forms' ),
			'title'   => __( 'Thank you for your support', 'liberonda-forms' ),
			'lines'   => array( __( 'we are proud to have {field:company} with us. We will call you to agree on the details.', 'liberonda-forms' ) ),
			'theme'   => 'banner',
		),
	),
	'petition'        => array(
		'name'        => __( 'Petition', 'liberonda-forms' ),
		'description' => __( 'Name, town and signature under a request. One for each address.', 'liberonda-forms' ),
		'words'       => __( 'petition, sign, signature, campaign, support, citizens', 'liberonda-forms' ),
		'preset'      => 'brutalist',
		'fields'      => array(
			Kit::note( 'request', __( '<strong>We ask the town for a safe bicycle path to the school.</strong> Every signature counts.', 'liberonda-forms' ) ),
			Kit::name(),
			Kit::field( 'town', 'text', __( 'Town', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'autocomplete' => 'address-level2', 'icon' => 'map-pin' ) ),
			Kit::email( array( 'unique' => true, 'help' => __( 'It is not published.', 'liberonda-forms' ) ) ),
			Kit::words( 'why', __( 'Why does it matter to you?', 'liberonda-forms' ), array( 'rows' => 3, 'maxlength' => 300 ) ),
			Kit::field( 'show_name', 'yesno', __( 'May we show your name in the list?', 'liberonda-forms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row' ) ),
		),
		'submit'      => __( 'Sign', 'liberonda-forms' ),
		'subject'     => __( '{field:name} from {field:town} signed', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you for signing. Tell a neighbour: together we are louder.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for signing', 'liberonda-forms' ),
			'title'   => __( 'Thank you for signing', 'liberonda-forms' ),
			'lines'   => array( __( 'your signature is on the list. If you did not sign, answer this e-mail and we will take it off.', 'liberonda-forms' ) ),
			'theme'   => 'studio',
		),
	),
);
