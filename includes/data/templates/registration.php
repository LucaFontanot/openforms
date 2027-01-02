<?php
/**
 * Ready forms: sign-up and members.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'sign_up'        => array(
		'name'        => __( 'Account sign-up', 'liberonda-forms' ),
		'description' => __( 'Asks for an account on this site. You approve it, then the person chooses a password.', 'liberonda-forms' ),
		'words'       => __( 'register, account, user, member, sign up, login, password', 'liberonda-forms' ),
		'preset'      => 'floating',
		'fields'      => array(
			Kit::name(),
			Kit::email( array( 'width' => 'full', 'suggest_domain' => true ) ),
			Kit::field( 'username', 'username', __( 'User name', 'liberonda-forms' ), array( 'required' => true, 'icon' => 'at-sign' ) ),
			Kit::words( 'reason', __( 'Why do you want to join?', 'liberonda-forms' ), array( 'rows' => 2, 'maxlength' => 300 ) ),
		),
		'submit'      => __( 'Ask for an account', 'liberonda-forms' ),
		'subject'     => __( '{field:name} asks for an account', 'liberonda-forms' ),
		'lead'        => __( 'Open the entry to approve or refuse the account. Nothing is made until you decide.', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We look at every request. If all is well you will get an e-mail to choose your password.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your request for an account', 'liberonda-forms' ),
			'title'   => __( 'We received your request', 'liberonda-forms' ),
			'lines'   => array( __( 'we look at every request. If all is well you will get an e-mail to choose your password.', 'liberonda-forms' ) ),
			'theme'   => 'letter',
		),
		'settings'    => array(
			'account' => array( 'enabled' => true, 'mode' => 'register', 'role' => 'subscriber', 'email_field' => 'email', 'username_field' => 'username', 'approve' => true ),
		),
	),
	'membership'     => array(
		'name'        => __( 'Membership', 'liberonda-forms' ),
		'description' => __( 'Joining an association: details, kind of member, fee and signature.', 'liberonda-forms' ),
		'words'       => __( 'member, association, club, join, fee, signature, statute', 'liberonda-forms' ),
		'examples'    => true,
		'preset'      => 'corporate',
		'fields'      => array(
			Kit::name(),
			Kit::field( 'born', 'date', __( 'Date of birth', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'max' => 'today', 'date_look' => 'native' ) ),
			Kit::phone(),
			Kit::email( array( 'width' => 'full' ) ),
			Kit::field( 'address', 'address', __( 'Address', 'liberonda-forms' ), array( 'required' => true, 'country_mode' => 'none', 'ask_state' => 'optional' ) ),
			Kit::pick( 'kind', 'radio', __( 'Kind of member', 'liberonda-forms' ), array( 'full' => Kit::choice( __( 'Full member', 'liberonda-forms' ), 'user', '40', __( '40 euros a year', 'liberonda-forms' ) ), 'young' => Kit::choice( __( 'Under 26', 'liberonda-forms' ), 'graduation-cap', '20', __( '20 euros a year', 'liberonda-forms' ) ), 'friend' => Kit::choice( __( 'Supporter', 'liberonda-forms' ), 'heart', '100', __( '100 euros a year', 'liberonda-forms' ) ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::field( 'fee', 'calculation', __( 'Fee for this year', 'liberonda-forms' ), array( 'formula' => '{kind}', 'format' => 'currency', 'currency' => 'EUR', 'total' => true, 'total_look' => 'bar' ) ),
			Kit::field( 'signature', 'signature', __( 'Signature', 'liberonda-forms' ), array( 'required' => true, 'help' => __( 'With it you ask to become a member and accept the rules of the association.', 'liberonda-forms' ) ) ),
		),
		'submit'      => __( 'Become a member', 'liberonda-forms' ),
		'subject'     => __( 'New member: {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Welcome! We will send you the details to pay the fee, and then your card.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your membership', 'liberonda-forms' ),
			'title'   => __( 'Welcome', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for joining. We will send you the details to pay the fee, and then your card. Your form is attached.', 'liberonda-forms' ) ),
			'answers' => array( 'kind', 'fee' ),
			'theme'   => 'letter',
		),
		'settings'    => array(
			'pdf' => array( 'enabled' => true, 'template' => 'summary', 'title' => __( 'Request to become a member', 'liberonda-forms' ), 'attach' => array( 'n00000b' ), 'on_screen' => true ),
		),
	),
	'sports_club'    => array(
		'name'        => __( 'Sports club for children', 'liberonda-forms' ),
		'description' => __( 'A parent signs a child up: group by age, who may collect, emergency number.', 'liberonda-forms' ),
		'words'       => __( 'sport, children, kids, football, swimming, club, parents, camp', 'liberonda-forms' ),
		'examples'    => true,
		'preset'      => 'playful',
		'fields'      => array(
			Kit::title( 'child_title', __( 'The child', 'liberonda-forms' ) ),
			Kit::field( 'child', 'name', __( 'Name', 'liberonda-forms' ), array( 'required' => true ) ),
			Kit::field( 'born', 'date', __( 'Date of birth', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'min' => '-18 years', 'max' => '-3 years', 'date_look' => 'native' ) ),
			Kit::field( 'age', 'calculation', __( 'Age', 'liberonda-forms' ), array( 'formula' => 'age( {born} )', 'decimals' => 0, 'width' => 'half', 'total_look' => 'large', 'logic' => array( Kit::action( 'show', Kit::rule( 'born', '', 'filled' ) ) ) ) ),
			Kit::pick( 'sport', 'radio', __( 'Sport', 'liberonda-forms' ), array( 'football' => Kit::choice( __( 'Football', 'liberonda-forms' ), 'trophy' ), 'swimming' => Kit::choice( __( 'Swimming', 'liberonda-forms' ), 'waves' ), 'gym' => Kit::choice( __( 'Gymnastics', 'liberonda-forms' ), 'person-standing' ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			...Kit::health( __( 'There is something about health that the trainer must know', 'liberonda-forms' ), __( 'What must the trainer know?', 'liberonda-forms' ), __( 'I agree that this information about health is used to keep my child safe, as the [privacy policy](privacy) says.', 'liberonda-forms' ) ),
			Kit::title( 'parent_title', __( 'You', 'liberonda-forms' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone( array( 'required' => true, 'help' => __( 'We call it in an emergency.', 'liberonda-forms' ) ) ),
			Kit::field( 'collects', 'text', __( 'Who else may collect the child?', 'liberonda-forms' ), array( 'icon' => 'users' ) ),
			Kit::field( 'photos', 'yesno', __( 'May we publish pictures of the team with your child?', 'liberonda-forms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row' ) ),
		),
		'submit'      => __( 'Sign up', 'liberonda-forms' ),
		'subject'     => __( '{field:sport}: {field:child}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We will write to you with the group and the first training day.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( '{field:child} is signed up', 'liberonda-forms' ),
			'title'   => __( 'Welcome to the team', 'liberonda-forms' ),
			'lines'   => array( __( 'we signed up {field:child}. We will write to you with the group and the first training day.', 'liberonda-forms' ) ),
			'answers' => array( 'child', 'sport', 'collects', 'photos' ),
			'theme'   => 'banner',
		),
	),
	'details_change' => array(
		'name'        => __( 'Change of details', 'liberonda-forms' ),
		'description' => __( 'New address, phone, e-mail or name of a customer or member. Only what changes.', 'liberonda-forms' ),
		'words'       => __( 'update, change, address, phone, details, customer, member', 'liberonda-forms' ),
		'preset'      => 'compact',
		'fields'      => array(
			Kit::name(),
			Kit::email( array( 'help' => __( 'The one we have now.', 'liberonda-forms' ) ) ),
			Kit::field( 'customer', 'text', __( 'Customer or member number', 'liberonda-forms' ), array( 'width' => 'half', 'icon' => 'hash' ) ),
			Kit::pick( 'changes', 'checkboxes', __( 'What changes?', 'liberonda-forms' ), array( 'address' => __( 'Address', 'liberonda-forms' ), 'phone' => __( 'Phone', 'liberonda-forms' ), 'email' => __( 'E-mail', 'liberonda-forms' ), 'surname' => __( 'Last name', 'liberonda-forms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::field( 'new_address', 'address', __( 'New address', 'liberonda-forms' ), array( 'required' => true, 'country_mode' => 'none', 'ask_state' => 'optional', 'logic' => array( Kit::action( 'show', Kit::rule( 'changes', 'address', 'contains' ) ) ) ) ),
			Kit::phone( array( 'label' => __( 'New phone', 'liberonda-forms' ), 'required' => true, 'width' => 'full', 'logic' => array( Kit::action( 'show', Kit::rule( 'changes', 'phone', 'contains' ) ) ) ) ),
			Kit::field( 'new_email', 'email', __( 'New e-mail', 'liberonda-forms' ), array( 'required' => true, 'icon' => 'mail', 'confirm' => true, 'logic' => array( Kit::action( 'show', Kit::rule( 'changes', 'email', 'contains' ) ) ) ) ),
			Kit::field( 'new_surname', 'text', __( 'New last name', 'liberonda-forms' ), array( 'required' => true, 'autocomplete' => 'family-name', 'logic' => array( Kit::action( 'show', Kit::rule( 'changes', 'surname', 'contains' ) ) ) ) ),
			Kit::field( 'from', 'date', __( 'From which day?', 'liberonda-forms' ), array( 'icon' => 'calendar' ) ),
		),
		'submit'      => __( 'Send the changes', 'liberonda-forms' ),
		'subject'     => __( 'Change of details: {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We will check the changes and confirm them.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your details are about to change', 'liberonda-forms' ),
			'title'   => __( 'Was it you?', 'liberonda-forms' ),
			'lines'   => array( __( 'somebody asked us to change these details. If it was you, there is nothing to do. If not, answer this e-mail at once.', 'liberonda-forms' ) ),
			'answers' => array( 'changes' ),
			'theme'   => 'plain',
		),
	),
);
