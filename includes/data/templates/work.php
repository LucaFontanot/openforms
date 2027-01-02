<?php
/**
 * Ready forms: work.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'application'   => array(
		'name'        => __( 'Job application', 'liberonda-forms' ),
		'description' => __( 'Contact details, position, CV and a short introduction.', 'liberonda-forms' ),
		'words'       => __( 'job, application, cv, resume, career, hiring, position', 'liberonda-forms' ),
		'preset'      => 'corporate',
		'fields'      => array(
			Kit::name(),
			Kit::email(),
			Kit::phone(),
			Kit::field( 'position', 'text', __( 'Position', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'prefill' => 'position', 'icon' => 'briefcase' ) ),
			Kit::field( 'start', 'date', __( 'You can start from', 'liberonda-forms' ), array( 'width' => 'half', 'min' => 'today', 'icon' => 'calendar' ) ),
			Kit::field( 'cv', 'file', __( 'Your CV', 'liberonda-forms' ), array( 'required' => true, 'kinds' => array( 'document' ), 'max_size' => '10', 'help' => __( 'A PDF or a document, up to 10 MB. No picture and no date of birth needed.', 'liberonda-forms' ) ) ),
			Kit::field( 'profile', 'url', __( 'Link to your profile or work', 'liberonda-forms' ), array( 'icon' => 'link', 'placeholder' => 'https://…' ) ),
			Kit::words( 'about', __( 'About you', 'liberonda-forms' ), array( 'required' => true, 'rows' => 5, 'placeholder' => __( 'Why this job, and what are you proud of?', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Send my application', 'liberonda-forms' ),
		'subject'     => __( 'Application of {field:name}: {field:position}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We have received your application.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'We received your application', 'liberonda-forms' ),
			'title'   => __( 'Thank you for your application', 'liberonda-forms' ),
			'lines'   => array( __( 'we received your application for "{field:position}". We read all of them with care and will answer you in any case.', 'liberonda-forms' ) ),
			'theme'   => 'letter',
		),
	),
	'referral'      => array(
		'name'        => __( 'Recommend a colleague', 'liberonda-forms' ),
		'description' => __( 'Staff suggest somebody for a job, with that person\'s agreement.', 'liberonda-forms' ),
		'words'       => __( 'referral, recommend, friend, hiring, staff, candidate', 'liberonda-forms' ),
		'preset'      => 'compact',
		'fields'      => array(
			Kit::title( 'you_title', __( 'You', 'liberonda-forms' ) ),
			Kit::name(),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::title( 'person_title', __( 'The person you recommend', 'liberonda-forms' ) ),
			Kit::field( 'agrees', 'terms', __( 'I asked this person, who agrees that I give you these details.', 'liberonda-forms' ), array( 'required' => true, 'help' => __( 'Please ask first: we may only write to people who agree.', 'liberonda-forms' ) ) ),
			Kit::field( 'candidate', 'name', __( 'Name', 'liberonda-forms' ), array( 'required' => true ) ),
			Kit::field( 'candidate_email', 'email', __( 'E-mail', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'icon' => 'mail' ) ),
			Kit::field( 'position', 'text', __( 'For which job?', 'liberonda-forms' ), array( 'width' => 'half', 'icon' => 'briefcase' ) ),
			Kit::words( 'why', __( 'Why this person?', 'liberonda-forms' ), array( 'required' => true ) ),
		),
		'submit'      => __( 'Recommend', 'liberonda-forms' ),
		'subject'     => __( '{field:name} recommends {field:candidate}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. Good people know good people.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Thank you for your recommendation', 'liberonda-forms' ),
			'title'   => __( 'Good people know good people', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for recommending {field:candidate}. We will tell you how it goes.', 'liberonda-forms' ) ),
			'theme'   => 'ribbon',
		),
	),
	'leave_request' => array(
		'name'        => __( 'Holiday request', 'liberonda-forms' ),
		'description' => __( 'Days off that a manager accepts or refuses from the entry.', 'liberonda-forms' ),
		'words'       => __( 'leave, holiday, vacation, days off, absence, staff, hr', 'liberonda-forms' ),
		'preset'      => 'material',
		'fields'      => array(
			Kit::name( array( 'from_user' => true ) ),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::pick( 'kind', 'radio', __( 'Kind of leave', 'liberonda-forms' ), array( 'holiday' => Kit::choice( __( 'Holiday', 'liberonda-forms' ), 'umbrella' ), 'unpaid' => Kit::choice( __( 'Unpaid leave', 'liberonda-forms' ), 'calendar' ), 'other' => Kit::choice( __( 'Other', 'liberonda-forms' ), 'circle' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row', 'help' => __( 'Do not write health reasons here: talk to the office.', 'liberonda-forms' ) ) ),
			Kit::field( 'days', 'daterange', __( 'First and last day', 'liberonda-forms' ), array( 'required' => true, 'min' => 'today' ) ),
			Kit::field( 'count', 'calculation', __( 'Days, weekends included', 'liberonda-forms' ), array( 'formula' => 'if( {days.to} != "", days_between( {days.from}, {days.to} ) + 1, 0 )', 'decimals' => 0, 'total_look' => 'bar' ) ),
			Kit::field( 'stand_in', 'text', __( 'Who takes over your work?', 'liberonda-forms' ), array( 'icon' => 'users' ) ),
			Kit::words( 'notes', __( 'Notes', 'liberonda-forms' ), array( 'rows' => 2 ) ),
		),
		'submit'      => __( 'Ask for the days', 'liberonda-forms' ),
		'subject'     => __( 'Leave {field:days}: {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Your request is in. You will get an e-mail when it is decided.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your request for {field:days}', 'liberonda-forms' ),
			'title'   => __( 'Your request is in', 'liberonda-forms' ),
			'lines'   => array( __( 'you asked for these days. We will write to you when it is decided.', 'liberonda-forms' ) ),
			'answers' => array( 'kind', 'days', 'count' ),
			'theme'   => 'plain',
		),
		'settings'    => array(
			'approval' => array( 'enabled' => true, 'email_field' => 'email', 'mail_yes' => true, 'yes_subject' => __( 'Your days off are approved', 'liberonda-forms' ), 'yes_message' => '<p>' . __( 'Your leave, {field:days}, is approved. Enjoy it!', 'liberonda-forms' ) . '</p>', 'mail_no' => true, 'no_subject' => __( 'About your days off', 'liberonda-forms' ), 'no_message' => '<p>' . __( 'We cannot approve your leave, {field:days}. Please talk to us, and we will look for other days.', 'liberonda-forms' ) . '</p>' ),
		),
	),
	'expenses'      => array(
		'name'        => __( 'Expense claim', 'liberonda-forms' ),
		'description' => __( 'Travel, meals and distance added up, with receipts and a PDF for the books.', 'liberonda-forms' ),
		'words'       => __( 'expenses, refund, travel, receipts, mileage, staff, accounting', 'liberonda-forms' ),
		'preset'      => 'finance',
		'fields'      => array(
			Kit::name( array( 'from_user' => true ) ),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::field( 'reason', 'text', __( 'Reason for the trip', 'liberonda-forms' ), array( 'required' => true, 'icon' => 'briefcase' ) ),
			Kit::field( 'days', 'daterange', __( 'From and to', 'liberonda-forms' ), array( 'required' => true, 'max' => 'today' ) ),
			Kit::group( 'costs', __( 'What you paid', 'liberonda-forms' ), array(
				Kit::pick( 'kind', 'select', __( 'Kind', 'liberonda-forms' ), array( 'tickets' => __( 'Tickets', 'liberonda-forms' ), 'meals' => __( 'Meals', 'liberonda-forms' ), 'hotel' => __( 'Hotel', 'liberonda-forms' ), 'other' => __( 'Other', 'liberonda-forms' ) ), array( 'required' => true, 'width' => 'half' ) ),
				Kit::field( 'paid', 'currency', __( 'Amount', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => '0', 'currency' => 'EUR' ) ),
			), array( 'layout' => 'table', 'row_title' => __( 'Receipt {n}', 'liberonda-forms' ), 'add_text' => __( 'Add a receipt', 'liberonda-forms' ), 'max_rows' => 40 ) ),
			Kit::field( 'distance', 'number', __( 'Kilometres with your car', 'liberonda-forms' ), array( 'min' => '0', 'max' => '20000', 'after_text' => 'km', 'help' => __( '0.30 euros for each kilometre.', 'liberonda-forms' ) ) ),
			Kit::field( 'total', 'calculation', __( 'To pay back', 'liberonda-forms' ), array( 'formula' => 'sum({costs.paid}) + {distance} * 0.3', 'format' => 'currency', 'currency' => 'EUR', 'total' => true, 'total_look' => 'bar' ) ),
			Kit::field( 'receipts', 'file', __( 'Receipts', 'liberonda-forms' ), array( 'required' => true, 'kinds' => array( 'image', 'document' ), 'max_files' => 20, 'max_size' => '10', 'camera' => 'environment' ) ),
		),
		'submit'      => __( 'Send the claim', 'liberonda-forms' ),
		'subject'     => __( 'Expenses of {field:name}: {field:total}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We will check the receipts and pay you back.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your expenses: {field:total}', 'liberonda-forms' ),
			'title'   => __( 'We received your expenses', 'liberonda-forms' ),
			'lines'   => array( __( 'we will check the receipts and pay you back. A summary is attached for your records.', 'liberonda-forms' ) ),
			'answers' => array( 'reason', 'days', 'costs', 'total' ),
			'theme'   => 'ledger',
		),
		'settings'    => array(
			'pdf' => array( 'enabled' => true, 'template' => 'summary', 'title' => __( 'Expense claim {entry:id}', 'liberonda-forms' ), 'attach' => array( 'n00000a', 'n00000b' ), 'on_screen' => false ),
		),
	),
	'new_colleague' => array(
		'name'        => __( 'New colleague', 'liberonda-forms' ),
		'description' => __( 'What the office must prepare before the first day.', 'liberonda-forms' ),
		'words'       => __( 'onboarding, new employee, first day, equipment, access, hr', 'liberonda-forms' ),
		'preset'      => 'nature',
		'fields'      => array(
			Kit::field( 'colleague', 'name', __( 'Name of the new colleague', 'liberonda-forms' ), array( 'required' => true ) ),
			Kit::field( 'job', 'text', __( 'Job', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'icon' => 'briefcase' ) ),
			Kit::field( 'first_day', 'date', __( 'First day', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => 'today', 'icon' => 'calendar' ) ),
			Kit::pick( 'place', 'radio', __( 'Works', 'liberonda-forms' ), array( 'office' => __( 'In the office', 'liberonda-forms' ), 'home' => __( 'From home', 'liberonda-forms' ), 'both' => __( 'Both', 'liberonda-forms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::pick( 'equipment', 'checkboxes', __( 'To prepare', 'liberonda-forms' ), array( 'laptop' => Kit::choice( __( 'Laptop', 'liberonda-forms' ), 'laptop' ), 'phone' => Kit::choice( __( 'Phone', 'liberonda-forms' ), 'smartphone' ), 'keys' => Kit::choice( __( 'Keys or badge', 'liberonda-forms' ), 'key' ), 'car' => Kit::choice( __( 'Company car', 'liberonda-forms' ), 'car' ) ), array( 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' ) ),
			Kit::field( 'access', 'text', __( 'Programs and folders to open', 'liberonda-forms' ), array( 'icon' => 'folder' ) ),
			Kit::field( 'buddy', 'text', __( 'Who shows them around?', 'liberonda-forms' ), array( 'icon' => 'users' ) ),
			Kit::title( 'you_title', __( 'You', 'liberonda-forms' ) ),
			Kit::name( array( 'from_user' => true ) ),
			Kit::email( array( 'width' => 'full' ) ),
		),
		'submit'      => __( 'Send to the office', 'liberonda-forms' ),
		'subject'     => __( '{field:colleague} starts on {field:first_day}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We will have everything ready.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Everything for {field:colleague}', 'liberonda-forms' ),
			'title'   => __( 'We are preparing the first day', 'liberonda-forms' ),
			'lines'   => array( __( 'this is what we will have ready on {field:first_day}:', 'liberonda-forms' ) ),
			'answers' => array( 'job', 'place', 'equipment', 'access' ),
			'theme'   => 'plain',
		),
	),
);
