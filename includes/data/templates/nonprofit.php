<?php
/**
 * Ready forms: associations and charity.
 *
 * @package OpenForms
 */

use OpenForms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'volunteer'       => array(
		'name'        => __( 'Volunteers', 'openforms' ),
		'description' => __( 'What people can do, when they are free and why they want to help.', 'openforms' ),
		'words'       => __( 'volunteer, help, charity, association, time, community', 'openforms' ),
		'preset'      => 'nature',
		'fields'      => array(
			Kit::pick( 'help', 'checkboxes', __( 'How would you like to help?', 'openforms' ), array( 'people' => Kit::choice( __( 'With people', 'openforms' ), 'hand-heart' ), 'events' => Kit::choice( __( 'At events', 'openforms' ), 'party-popper' ), 'driving' => Kit::choice( __( 'Driving', 'openforms' ), 'car' ), 'office' => Kit::choice( __( 'In the office', 'openforms' ), 'laptop' ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner', 'other' => true ) ),
			Kit::table( 'free', __( 'When are you free?', 'openforms' ), array( 'week' => __( 'During the week', 'openforms' ), 'weekend' => __( 'At the weekend', 'openforms' ) ), array( 'morning' => __( 'Morning', 'openforms' ), 'afternoon' => __( 'Afternoon', 'openforms' ), 'evening' => __( 'Evening', 'openforms' ) ), array( 'row_answer' => 'many' ) ),
			Kit::field( 'hours', 'slider', __( 'Hours a month', 'openforms' ), array( 'min' => '2', 'max' => '40', 'step' => '2', 'default' => '8', 'bubble' => 'bubble' ) ),
			Kit::field( 'adult', 'yesno', __( 'Are you 18 or older?', 'openforms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row' ) ),
			Kit::note( 'minors', __( 'Great that you want to help. We will also need the permission of a parent.', 'openforms' ), 'info' ) + array( 'logic' => Kit::show( 'adult', '0' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
			Kit::words( 'why', __( 'Why do you want to help?', 'openforms' ), array( 'rows' => 3 ) ),
		),
		'submit'      => __( 'Count me in', 'openforms' ),
		'subject'     => __( 'New volunteer: {field:name}', 'openforms' ),
		'thanks'      => __( 'Thank you! We will invite you to meet us.', 'openforms' ),
		'screen'      => array( 'confetti' => true ),
		'letter'      => array(
			'subject' => __( 'Thank you for helping', 'openforms' ),
			'title'   => __( 'It is good to have you', 'openforms' ),
			'lines'   => array( __( 'thank you for giving your time. We will invite you to meet us and find the right place for you.', 'openforms' ) ),
			'theme'   => 'garden',
		),
	),
	'donation_pledge' => array(
		'name'        => __( 'Promise of a donation', 'openforms' ),
		'description' => __( 'Amount, once or every month. You send the bank details afterwards.', 'openforms' ),
		'words'       => __( 'donation, donate, charity, pledge, gift, support, fundraising', 'openforms' ),
		'preset'      => 'sunset',
		'fields'      => array(
			Kit::pick( 'amount', 'radio', __( 'I would like to give', 'openforms' ), array( '20' => Kit::choice( __( '20 euros', 'openforms' ), '', '20' ), '50' => Kit::choice( __( '50 euros', 'openforms' ), '', '50' ), '100' => Kit::choice( __( '100 euros', 'openforms' ), '', '100' ), 'own' => Kit::choice( __( 'Another amount', 'openforms' ), '', '0' ) ), array( 'required' => true, 'display' => 'buttons', 'layout' => '4' ) ),
			Kit::field( 'own_amount', 'currency', __( 'Amount', 'openforms' ), array( 'required' => true, 'min' => '1', 'currency' => 'EUR', 'logic' => Kit::show( 'amount', 'own' ) ) ),
			Kit::pick( 'often', 'radio', __( 'How often?', 'openforms' ), array( 'once' => Kit::choice( __( 'Once', 'openforms' ), '', '1' ), 'month' => Kit::choice( __( 'Every month', 'openforms' ), '', '12' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row', 'default' => 'once' ) ),
			Kit::field( 'year', 'calculation', __( 'Your help in a year', 'openforms' ), array( 'formula' => '( {amount} + {own_amount} ) * {often}', 'format' => 'currency', 'currency' => 'EUR', 'total' => true, 'total_look' => 'bar' ) ),
			Kit::name(),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::field( 'receipt', 'toggle', __( 'I need a receipt for my taxes', 'openforms' ) ),
			Kit::field( 'tax_number', 'text', __( 'Your tax code', 'openforms' ), array( 'required' => true, 'text_kind' => 'tax', 'logic' => Kit::show( 'receipt', '1' ) ) ),
			Kit::field( 'dedication', 'text', __( 'In the name of somebody?', 'openforms' ), array( 'icon' => 'heart' ) ),
		),
		'submit'      => __( 'I want to help', 'openforms' ),
		'subject'     => __( '{field:name} promises {field:year}', 'openforms' ),
		'thanks'      => __( 'Thank you from the heart. We will send you an e-mail with our bank details.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Thank you from the heart', 'openforms' ),
			'title'   => __( 'Thank you from the heart', 'openforms' ),
			'lines'   => array( __( 'your promise means a lot to us. The next message has our bank details. Nothing was charged.', 'openforms' ) ),
			'answers' => array( 'amount', 'own_amount', 'often', 'dedication' ),
			'theme'   => 'garden',
		),
	),
	'help_request'    => array(
		'name'        => __( 'Request for help', 'openforms' ),
		'description' => __( 'For people who need food, a lift or company. Few questions, kind words.', 'openforms' ),
		'words'       => __( 'help, community, food, elderly, assistance, charity, neighbour', 'openforms' ),
		'preset'      => 'accessible',
		'fields'      => array(
			Kit::pick( 'need', 'checkboxes', __( 'What do you need?', 'openforms' ), array( 'food' => __( 'Food', 'openforms' ), 'lift' => __( 'A lift to a visit', 'openforms' ), 'company' => __( 'Some company', 'openforms' ), 'papers' => __( 'Help with papers', 'openforms' ) ), array( 'required' => true, 'other' => true ) ),
			Kit::name(),
			Kit::phone( array( 'required' => true, 'width' => 'full' ) ),
			Kit::field( 'area', 'text', __( 'Town or area', 'openforms' ), array( 'required' => true, 'icon' => 'map-pin' ) ),
			Kit::words( 'details', __( 'Tell us what you feel like telling', 'openforms' ), array( 'sensitive' => true, 'help' => __( 'No need to write about your health: we will talk about it on the phone.', 'openforms' ) ) ),
			Kit::email( array( 'width' => 'full', 'required' => false, 'help' => __( 'If you have one.', 'openforms' ) ) ),
		),
		'submit'      => __( 'Ask for help', 'openforms' ),
		'subject'     => __( 'Somebody needs help in {field:area}', 'openforms' ),
		'thanks'      => __( 'Thank you for telling us. A volunteer will call you.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'We will call you', 'openforms' ),
			'title'   => __( 'You are not alone', 'openforms' ),
			'lines'   => array( __( 'thank you for telling us. A volunteer will call you on the number you gave.', 'openforms' ) ),
			'theme'   => 'plain',
		),
	),
	'sponsor'         => array(
		'name'        => __( 'Become a sponsor', 'openforms' ),
		'description' => __( 'Companies choose how to support an event or a team.', 'openforms' ),
		'words'       => __( 'sponsor, company, event, team, support, partner', 'openforms' ),
		'preset'      => 'luxury',
		'fields'      => array(
			Kit::pick( 'level', 'radio', __( 'How would you like to support us?', 'openforms' ), array( 'gold' => Kit::choice( __( 'Gold', 'openforms' ), 'award', '', __( 'Logo on everything, ten tickets', 'openforms' ) ), 'silver' => Kit::choice( __( 'Silver', 'openforms' ), 'medal', '', __( 'Logo on the site, four tickets', 'openforms' ) ), 'goods' => Kit::choice( __( 'With goods', 'openforms' ), 'gift', '', __( 'Food, prizes, material', 'openforms' ) ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::field( 'goods', 'text', __( 'What would you give?', 'openforms' ), array( 'required' => true, 'logic' => Kit::show( 'level', 'goods' ) ) ),
			Kit::field( 'company', 'text', __( 'Company', 'openforms' ), array( 'required' => true, 'width' => 'half', 'autocomplete' => 'organization', 'icon' => 'building-2' ) ),
			Kit::field( 'website', 'url', __( 'Website', 'openforms' ), array( 'width' => 'half', 'icon' => 'globe', 'placeholder' => 'https://…' ) ),
			Kit::name( array( 'label' => __( 'Contact person', 'openforms' ) ) ),
			Kit::email(),
			Kit::phone(),
			Kit::field( 'logo', 'file', __( 'Your logo', 'openforms' ), array( 'kinds' => array( 'image', 'document' ), 'max_size' => '10' ) ),
		),
		'submit'      => __( 'Support us', 'openforms' ),
		'subject'     => __( 'Sponsor: {field:company}, {field:level}', 'openforms' ),
		'thanks'      => __( 'Thank you! We will call you to agree on the details.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your support', 'openforms' ),
			'title'   => __( 'Thank you for your support', 'openforms' ),
			'lines'   => array( __( 'we are proud to have {field:company} with us. We will call you to agree on the details.', 'openforms' ) ),
			'theme'   => 'banner',
		),
	),
	'petition'        => array(
		'name'        => __( 'Petition', 'openforms' ),
		'description' => __( 'Name, town and signature under a request. One for each address.', 'openforms' ),
		'words'       => __( 'petition, sign, signature, campaign, support, citizens', 'openforms' ),
		'preset'      => 'brutalist',
		'fields'      => array(
			Kit::note( 'request', __( '<strong>We ask the town for a safe bicycle path to the school.</strong> Every signature counts.', 'openforms' ) ),
			Kit::name(),
			Kit::field( 'town', 'text', __( 'Town', 'openforms' ), array( 'required' => true, 'width' => 'half', 'autocomplete' => 'address-level2', 'icon' => 'map-pin' ) ),
			Kit::email( array( 'unique' => true, 'help' => __( 'It is not published.', 'openforms' ) ) ),
			Kit::words( 'why', __( 'Why does it matter to you?', 'openforms' ), array( 'rows' => 3, 'maxlength' => 300 ) ),
			Kit::field( 'show_name', 'yesno', __( 'May we show your name in the list?', 'openforms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row' ) ),
		),
		'submit'      => __( 'Sign', 'openforms' ),
		'subject'     => __( '{field:name} from {field:town} signed', 'openforms' ),
		'thanks'      => __( 'Thank you for signing. Tell a neighbour: together we are louder.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for signing', 'openforms' ),
			'title'   => __( 'Thank you for signing', 'openforms' ),
			'lines'   => array( __( 'your signature is on the list. If you did not sign, answer this e-mail and we will take it off.', 'openforms' ) ),
			'theme'   => 'studio',
		),
	),
);
