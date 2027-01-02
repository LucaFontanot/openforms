<?php
/**
 * Ready forms: homes and property.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'viewing'            => array(
		'name'        => __( 'Visit a property', 'liberonda-forms' ),
		'description' => __( 'Which home, when, and what the person is looking for.', 'liberonda-forms' ),
		'words'       => __( 'real estate, house, flat, viewing, visit, buy, rent, agency', 'liberonda-forms' ),
		'preset'      => 'estate',
		'fields'      => array(
			Kit::field( 'reference', 'text', __( 'Reference or address of the property', 'liberonda-forms' ), array( 'required' => true, 'prefill' => 'reference', 'icon' => 'house' ) ),
			Kit::pick( 'purpose', 'radio', __( 'You want to', 'liberonda-forms' ), array( 'buy' => __( 'Buy', 'liberonda-forms' ), 'rent' => __( 'Rent', 'liberonda-forms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::field( 'loan', 'yesno', __( 'Will you need a loan?', 'liberonda-forms' ), array( 'display' => 'buttons', 'layout' => 'row', 'logic' => Kit::show( 'purpose', 'buy' ) ) ),
			Kit::field( 'move_in', 'date', __( 'When would you move in?', 'liberonda-forms' ), array( 'min' => 'today', 'icon' => 'calendar', 'logic' => Kit::show( 'purpose', 'rent' ) ) ),
			Kit::field( 'day', 'date', __( 'Day of the visit', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => '+1 day', 'max' => '+30 days', 'blocked_days' => array( 'd0' ), 'icon' => 'calendar' ) ),
			Kit::field( 'time', 'time', __( 'Time', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => '09:00', 'max' => '19:00', 'step' => 30, 'time_look' => 'menu', 'icon' => 'clock' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
			Kit::words( 'notes', __( 'Questions', 'liberonda-forms' ), array( 'rows' => 3 ) ),
		),
		'submit'      => __( 'Ask for a visit', 'liberonda-forms' ),
		'subject'     => __( 'Visit to {field:reference} on {field:day}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. The agent will call you to confirm the visit.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your visit to {field:reference}', 'liberonda-forms' ),
			'title'   => __( 'We will show you around', 'liberonda-forms' ),
			'lines'   => array( __( 'you asked to visit {field:reference} on {field:day} at {field:time}. The agent will call you to confirm.', 'liberonda-forms' ) ),
			'theme'   => 'lobby',
		),
		'settings'    => array(
			'calendar' => array( 'enabled' => true, 'source' => 'field', 'date_field' => 'day', 'time_field' => 'time', 'minutes' => 45, 'title' => __( 'To be confirmed: visit to {field:reference}', 'liberonda-forms' ) ),
		),
	),
	'valuation'          => array(
		'name'        => __( 'What is my home worth?', 'liberonda-forms' ),
		'description' => __( 'Kind, size and state of a home, for a free valuation.', 'liberonda-forms' ),
		'words'       => __( 'valuation, sell, house, flat, estimate, real estate, price', 'liberonda-forms' ),
		'preset'      => 'glass',
		'fields'      => array(
			Kit::pick( 'kind', 'radio', __( 'Your property', 'liberonda-forms' ), array( 'flat' => Kit::choice( __( 'Flat', 'liberonda-forms' ), 'building-2' ), 'house' => Kit::choice( __( 'House', 'liberonda-forms' ), 'house' ), 'land' => Kit::choice( __( 'Land', 'liberonda-forms' ), 'trees' ), 'shop' => Kit::choice( __( 'Shop or office', 'liberonda-forms' ), 'store' ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' ) ),
			Kit::field( 'address', 'address', __( 'Where is it?', 'liberonda-forms' ), array( 'required' => true, 'country_mode' => 'none', 'ask_state' => 'optional', 'ask_line2' => 'off' ) ),
			Kit::field( 'size', 'number', __( 'Floor area', 'liberonda-forms' ), array( 'required' => true, 'min' => '10', 'max' => '100000', 'after_text' => 'm²' ) ),
			Kit::field( 'rooms', 'number', __( 'Rooms', 'liberonda-forms' ), array( 'min' => '1', 'max' => '50', 'stepper' => true, 'logic' => Kit::show( 'kind', array( 'flat', 'house' ) ) ) ),
			Kit::pick( 'state', 'radio', __( 'State', 'liberonda-forms' ), array( 'new' => __( 'Like new', 'liberonda-forms' ), 'good' => __( 'In good condition', 'liberonda-forms' ), 'work' => __( 'Needs work', 'liberonda-forms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row', 'logic' => Kit::show( 'kind', array( 'flat', 'house', 'shop' ) ) ) ),
			Kit::pick( 'plus', 'checkboxes', __( 'It has', 'liberonda-forms' ), array( 'garden' => __( 'A garden', 'liberonda-forms' ), 'garage' => __( 'A garage', 'liberonda-forms' ), 'lift' => __( 'A lift', 'liberonda-forms' ), 'terrace' => __( 'A terrace', 'liberonda-forms' ) ), array( 'layout' => '2', 'logic' => Kit::show( 'kind', array( 'flat', 'house' ) ) ) ),
			Kit::field( 'pictures', 'file', __( 'Pictures', 'liberonda-forms' ), array( 'kinds' => array( 'image' ), 'max_files' => 10, 'max_size' => '10' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
		),
		'submit'      => __( 'Get my valuation', 'liberonda-forms' ),
		'subject'     => __( 'Valuation: {field:kind}, {field:size} m², {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. An agent will call you with a first idea of the price.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your valuation', 'liberonda-forms' ),
			'title'   => __( 'What is it worth?', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for your trust. An agent will study prices in your area and call you with a first idea, free and without obligation.', 'liberonda-forms' ) ),
			'answers' => array( 'kind', 'address', 'size' ),
			'theme'   => 'lobby',
		),
	),
	'tenant'             => array(
		'name'        => __( 'Rental application', 'liberonda-forms' ),
		'description' => __( 'Who wants to rent, from when, with whom and with what income. No papers yet.', 'liberonda-forms' ),
		'words'       => __( 'tenant, rent, flat, application, landlord, lease', 'liberonda-forms' ),
		'preset'      => 'underline',
		'fields'      => array(
			Kit::field( 'property', 'text', __( 'Which home?', 'liberonda-forms' ), array( 'required' => true, 'prefill' => 'property', 'icon' => 'house' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
			Kit::field( 'from', 'date', __( 'Move in on', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => 'today', 'icon' => 'calendar' ) ),
			Kit::field( 'people', 'number', __( 'People who will live there', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => '1', 'max' => '12', 'default' => '1', 'stepper' => true ) ),
			Kit::field( 'pets', 'text', __( 'Pets', 'liberonda-forms' ), array( 'icon' => 'paw-print', 'placeholder' => __( 'None, or one cat', 'liberonda-forms' ) ) ),
			Kit::pick( 'work', 'select', __( 'You are', 'liberonda-forms' ), array( 'employee' => __( 'Employed', 'liberonda-forms' ), 'self' => __( 'Self-employed', 'liberonda-forms' ), 'student' => __( 'A student', 'liberonda-forms' ), 'retired' => __( 'Retired', 'liberonda-forms' ), 'other' => __( 'Other', 'liberonda-forms' ) ), array( 'required' => true, 'width' => 'half' ) ),
			Kit::pick( 'income', 'select', __( 'Income of the household each month', 'liberonda-forms' ), array( 'low' => __( 'Up to 1,500', 'liberonda-forms' ), 'middle' => __( '1,500 to 3,000', 'liberonda-forms' ), 'high' => __( 'Over 3,000', 'liberonda-forms' ) ), array( 'required' => true, 'width' => 'half' ) ),
			Kit::note( 'papers', __( 'Do not send payslips or identity papers now. We ask for them only if the home may be yours.', 'liberonda-forms' ), 'info' ),
			Kit::words( 'about', __( 'A few words about you', 'liberonda-forms' ), array( 'rows' => 3 ) ),
		),
		'submit'      => __( 'Apply for this home', 'liberonda-forms' ),
		'subject'     => __( '{field:property}: application of {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We will tell you in any case, also if the home goes to somebody else.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your application for {field:property}', 'liberonda-forms' ),
			'title'   => __( 'We received your application', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for your interest in {field:property}. We will tell you in any case, also if it goes to somebody else.', 'liberonda-forms' ) ),
			'theme'   => 'letter',
		),
	),
	'tenant_maintenance' => array(
		'name'        => __( 'Fault in a rented home', 'liberonda-forms' ),
		'description' => __( 'Tenants report what is broken, where, with pictures and when they are in.', 'liberonda-forms' ),
		'words'       => __( 'maintenance, tenant, repair, building, condominium, leak, fault', 'liberonda-forms' ),
		'preset'      => 'compact',
		'fields'      => array(
			Kit::field( 'building', 'text', __( 'Building and flat', 'liberonda-forms' ), array( 'required' => true, 'icon' => 'building-2', 'placeholder' => __( '12 Garden Street, flat 4', 'liberonda-forms' ) ) ),
			Kit::pick( 'fault', 'select', __( 'What is it about?', 'liberonda-forms' ), array( 'water' => __( 'Water or drains', 'liberonda-forms' ), 'heating' => __( 'Heating', 'liberonda-forms' ), 'electric' => __( 'Electricity', 'liberonda-forms' ), 'doors' => __( 'Doors and windows', 'liberonda-forms' ), 'shared' => __( 'Stairs, lift, garden', 'liberonda-forms' ), 'other' => __( 'Something else', 'liberonda-forms' ) ), array( 'required' => true, 'width' => 'half' ) ),
			Kit::pick( 'urgency', 'select', __( 'How urgent is it?', 'liberonda-forms' ), array( 'now' => __( 'Water is running or it is dangerous', 'liberonda-forms' ), 'soon' => __( 'In a few days', 'liberonda-forms' ), 'later' => __( 'When you can', 'liberonda-forms' ) ), array( 'required' => true, 'width' => 'half' ) ),
			Kit::note( 'close_water', __( 'Close the main water tap or switch off the electricity, then call us. Do not wait for an e-mail.', 'liberonda-forms' ), 'danger' ) + array( 'logic' => Kit::show( 'urgency', 'now' ) ),
			Kit::words( 'details', __( 'What happens?', 'liberonda-forms' ), array( 'required' => true ) ),
			Kit::field( 'pictures', 'file', __( 'Pictures', 'liberonda-forms' ), array( 'kinds' => array( 'image', 'video' ), 'max_files' => 5, 'max_size' => '30', 'camera' => 'environment' ) ),
			Kit::field( 'enter', 'yesno', __( 'May we come in if you are out?', 'liberonda-forms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row' ) ),
			Kit::field( 'at_home', 'text', __( 'When are you at home?', 'liberonda-forms' ), array( 'required' => true, 'icon' => 'clock', 'logic' => Kit::show( 'enter', '0' ) ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
		),
		'submit'      => __( 'Report the fault', 'liberonda-forms' ),
		'subject'     => __( '{field:building}: {field:fault}, {field:urgency}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We will tell you who comes and when.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'We received your report', 'liberonda-forms' ),
			'title'   => __( 'We are on it', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for telling us. We will let you know who comes and when.', 'liberonda-forms' ) ),
			'answers' => array( 'building', 'fault', 'details' ),
			'theme'   => 'plain',
		),
	),
);
