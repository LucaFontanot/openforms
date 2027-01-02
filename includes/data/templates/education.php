<?php
/**
 * Ready forms: school and courses.
 *
 * @package Liberonda\Forms
 */

use Liberonda\Forms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'course'          => array(
		'name'        => __( 'Course enrolment', 'liberonda-forms' ),
		'description' => __( 'Course, days, level and price, with a discount for early birds.', 'liberonda-forms' ),
		'words'       => __( 'course, class, training, enrolment, lessons, language, students', 'liberonda-forms' ),
		'preset'      => 'material',
		'fields'      => array(
			Kit::pick( 'course', 'radio', __( 'Course', 'liberonda-forms' ), array( 'english' => Kit::choice( __( 'English', 'liberonda-forms' ), 'languages', '240', __( '20 lessons, 240 euros', 'liberonda-forms' ) ), 'photo' => Kit::choice( __( 'Photography', 'liberonda-forms' ), 'camera', '180', __( '10 lessons, 180 euros', 'liberonda-forms' ) ), 'cooking' => Kit::choice( __( 'Cooking', 'liberonda-forms' ), 'chef-hat', '150', __( '8 lessons, 150 euros', 'liberonda-forms' ) ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::pick( 'level', 'select', __( 'Your level', 'liberonda-forms' ), array( 'start' => __( 'I am starting', 'liberonda-forms' ), 'basic' => __( 'I know the basics', 'liberonda-forms' ), 'good' => __( 'I am good at it', 'liberonda-forms' ) ), array( 'required' => true, 'width' => 'half' ) ),
			Kit::pick( 'evening', 'select', __( 'Best evening', 'liberonda-forms' ), array( 'monday' => __( 'Monday', 'liberonda-forms' ), 'wednesday' => __( 'Wednesday', 'liberonda-forms' ), 'thursday' => __( 'Thursday', 'liberonda-forms' ) ), array( 'required' => true, 'width' => 'half', 'icon' => 'calendar' ) ),
			Kit::field( 'friend', 'toggle', __( 'I come with a friend', 'liberonda-forms' ), array( 'help' => __( 'You both pay 10% less.', 'liberonda-forms' ) ) ),
			Kit::field( 'price', 'calculation', __( 'Your price', 'liberonda-forms' ), array( 'formula' => '{course} * if( {friend}, 0.9, 1 )', 'format' => 'currency', 'currency' => 'EUR', 'total' => true, 'total_look' => 'bar' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
		),
		'submit'      => __( 'Enrol', 'liberonda-forms' ),
		'subject'     => __( '{field:course}: {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We will confirm your place and tell you how to pay.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your course', 'liberonda-forms' ),
			'title'   => __( 'You are almost in class', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for enrolling. We will confirm your place and tell you how to pay. This is what you chose:', 'liberonda-forms' ) ),
			'answers' => array( 'course', 'level', 'evening', 'price' ),
			'theme'   => 'studio',
		),
	),
	'school'          => array(
		'name'        => __( 'School enrolment', 'liberonda-forms' ),
		'description' => __( 'In steps: the pupil, the family, services such as canteen and bus.', 'liberonda-forms' ),
		'words'       => __( 'school, kindergarten, nursery, pupil, parents, enrolment, canteen, bus', 'liberonda-forms' ),
		'examples'    => true,
		'preset'      => 'filled',
		'fields'      => array(
			Kit::field( 'step_pupil', 'page', __( 'The pupil', 'liberonda-forms' ) ),
			Kit::field( 'pupil', 'name', __( 'Name of the pupil', 'liberonda-forms' ), array( 'required' => true, 'label_position' => '' ) ),
			Kit::field( 'born', 'date', __( 'Date of birth', 'liberonda-forms' ), array( 'required' => true, 'width' => 'half', 'max' => 'today', 'date_look' => 'native' ) ),
			Kit::pick( 'year', 'select', __( 'School year', 'liberonda-forms' ), array( '1' => __( 'First', 'liberonda-forms' ), '2' => __( 'Second', 'liberonda-forms' ), '3' => __( 'Third', 'liberonda-forms' ), '4' => __( 'Fourth', 'liberonda-forms' ), '5' => __( 'Fifth', 'liberonda-forms' ) ), array( 'required' => true, 'width' => 'half', 'icon' => 'graduation-cap' ) ),
			Kit::field( 'last_school', 'text', __( 'School until now', 'liberonda-forms' ), array( 'icon' => 'school' ) ),
			Kit::field( 'step_family', 'page', __( 'The family', 'liberonda-forms' ) ),
			Kit::name( array( 'label' => __( 'Parent or guardian', 'liberonda-forms' ), 'label_position' => '' ) ),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
			Kit::field( 'address', 'address', __( 'Address', 'liberonda-forms' ), array( 'required' => true, 'country_mode' => 'none', 'ask_state' => 'optional' ) ),
			Kit::field( 'second_parent', 'text', __( 'Another parent or guardian, and phone', 'liberonda-forms' ) ),
			Kit::field( 'step_services', 'page', __( 'Services', 'liberonda-forms' ) ),
			Kit::pick( 'services', 'checkboxes', __( 'You need', 'liberonda-forms' ), array( 'canteen' => Kit::choice( __( 'Canteen', 'liberonda-forms' ), 'utensils' ), 'bus' => Kit::choice( __( 'School bus', 'liberonda-forms' ), 'bus' ), 'early' => Kit::choice( __( 'Early entry', 'liberonda-forms' ), 'sunrise' ), 'afternoon' => Kit::choice( __( 'Afternoon care', 'liberonda-forms' ), 'book-open' ) ), array( 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' ) ),
			Kit::field( 'stop', 'text', __( 'Bus stop nearest to you', 'liberonda-forms' ), array( 'required' => true, 'icon' => 'map-pin', 'logic' => array( Kit::action( 'show', Kit::rule( 'services', 'bus', 'contains' ) ) ) ) ),
			...Kit::health( __( 'My child has an allergy or needs help in class', 'liberonda-forms' ), __( 'What must the school know?', 'liberonda-forms' ), __( 'I agree that this information about health is used to keep my child safe, as the [privacy policy](privacy) says.', 'liberonda-forms' ) ),
		),
		'submit'      => __( 'Send the enrolment', 'liberonda-forms' ),
		'subject'     => __( 'Enrolment of {field:pupil}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. The office will write to you about the documents to bring.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Enrolment of {field:pupil}', 'liberonda-forms' ),
			'title'   => __( 'We received the enrolment', 'liberonda-forms' ),
			'lines'   => array( __( 'we received the enrolment of {field:pupil}. The office will write to you about the documents to bring.', 'liberonda-forms' ) ),
			'answers' => array( 'pupil', 'year', 'services' ),
			'theme'   => 'letter',
		),
		'settings'    => array( 'progress' => 'steps' ),
	),
	'trip_permission' => array(
		'name'        => __( 'Permission for a school trip', 'liberonda-forms' ),
		'description' => __( 'A parent says yes or no and signs. A copy goes home as a PDF.', 'liberonda-forms' ),
		'words'       => __( 'trip, permission, consent, parents, school, signature, excursion', 'liberonda-forms' ),
		'examples'    => true,
		'preset'      => 'nature',
		'fields'      => array(
			Kit::field( 'pupil', 'name', __( 'Name of the pupil', 'liberonda-forms' ), array( 'required' => true, 'label_position' => '' ) ),
			Kit::field( 'class', 'text', __( 'Class', 'liberonda-forms' ), array( 'required' => true, 'width' => 'third' ) ),
			Kit::field( 'trip', 'text', __( 'Trip', 'liberonda-forms' ), array( 'required' => true, 'width' => 'two-thirds', 'prefill' => 'trip', 'icon' => 'bus', 'placeholder' => __( 'Science museum, 14 May', 'liberonda-forms' ) ) ),
			Kit::field( 'allowed', 'yesno', __( 'May your child take part?', 'liberonda-forms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row' ) ),
			...Kit::health( __( 'My child has an allergy or takes medicines', 'liberonda-forms' ), __( 'What must the teachers know that day?', 'liberonda-forms' ), __( 'I agree that this information about health is used to keep my child safe, as the [privacy policy](privacy) says.', 'liberonda-forms' ), Kit::rule( 'allowed', '1' ) ),
			Kit::name( array( 'label' => __( 'Parent or guardian', 'liberonda-forms' ), 'label_position' => '' ) ),
			Kit::email(),
			Kit::phone( array( 'required' => true, 'help' => __( 'Where we reach you that day.', 'liberonda-forms' ) ) ),
			Kit::field( 'signature', 'signature', __( 'Signature', 'liberonda-forms' ), array( 'required' => true ) ),
		),
		'submit'      => __( 'Sign and send', 'liberonda-forms' ),
		'subject'     => __( '{field:trip}: {field:pupil}, {field:allowed}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. The teachers have your answer.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( '{field:trip}: your answer', 'liberonda-forms' ),
			'title'   => __( 'Thank you for your answer', 'liberonda-forms' ),
			'lines'   => array( __( 'the teachers have your answer for {field:pupil}. A signed copy is attached.', 'liberonda-forms' ) ),
			'answers' => array( 'trip', 'allowed' ),
			'theme'   => 'plain',
		),
		'settings'    => array(
			'pdf' => array( 'enabled' => true, 'template' => 'summary', 'title' => __( 'Permission for a school trip', 'liberonda-forms' ), 'attach' => array( 'n00000b' ), 'on_screen' => true ),
		),
	),
	'tutoring'        => array(
		'name'        => __( 'Private lessons', 'liberonda-forms' ),
		'description' => __( 'Subject, class, place and free afternoons, to find the right teacher.', 'liberonda-forms' ),
		'words'       => __( 'tutor, lessons, homework, teacher, maths, language, music', 'liberonda-forms' ),
		'preset'      => 'pastel',
		'fields'      => array(
			Kit::pick( 'subject', 'multiselect', __( 'Which subject?', 'liberonda-forms' ), array( 'maths' => __( 'Maths', 'liberonda-forms' ), 'english' => __( 'English', 'liberonda-forms' ), 'science' => __( 'Science', 'liberonda-forms' ), 'history' => __( 'World history', 'liberonda-forms' ), 'music' => __( 'Music', 'liberonda-forms' ) ), array( 'required' => true ) ),
			Kit::pick( 'school', 'radio', __( 'School', 'liberonda-forms' ), array( 'primary' => __( 'Primary school', 'liberonda-forms' ), 'middle' => __( 'Middle school', 'liberonda-forms' ), 'high' => __( 'High school', 'liberonda-forms' ), 'adult' => __( 'I am an adult', 'liberonda-forms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::pick( 'place', 'radio', __( 'Where?', 'liberonda-forms' ), array( 'home' => Kit::choice( __( 'At my place', 'liberonda-forms' ), 'house' ), 'teacher' => Kit::choice( __( 'At the teacher\'s', 'liberonda-forms' ), 'book-open' ), 'online' => Kit::choice( __( 'Online', 'liberonda-forms' ), 'laptop' ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::table( 'free', __( 'When are you free?', 'liberonda-forms' ), array( 'monday' => __( 'Monday', 'liberonda-forms' ), 'tuesday' => __( 'Tuesday', 'liberonda-forms' ), 'wednesday' => __( 'Wednesday', 'liberonda-forms' ), 'thursday' => __( 'Thursday', 'liberonda-forms' ), 'friday' => __( 'Friday', 'liberonda-forms' ) ), array( 'afternoon' => __( 'Afternoon', 'liberonda-forms' ), 'evening' => __( 'Evening', 'liberonda-forms' ) ), array( 'row_answer' => 'many' ) ),
			Kit::words( 'goal', __( 'What would you like to achieve?', 'liberonda-forms' ), array( 'rows' => 3 ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
		),
		'submit'      => __( 'Find a teacher', 'liberonda-forms' ),
		'subject'     => __( 'Lessons of {field:subject} for {field:name}', 'liberonda-forms' ),
		'thanks'      => __( 'Thank you. We will suggest a teacher and a first lesson.', 'liberonda-forms' ),
		'letter'      => array(
			'subject' => __( 'Your lessons', 'liberonda-forms' ),
			'title'   => __( 'We are looking for the right teacher', 'liberonda-forms' ),
			'lines'   => array( __( 'thank you for writing to us. We will suggest a teacher and a first lesson.', 'liberonda-forms' ) ),
			'answers' => array( 'subject', 'school', 'place' ),
			'theme'   => 'studio',
		),
	),
	'course_opinion'  => array(
		'name'        => __( 'Opinion on a course', 'liberonda-forms' ),
		'description' => __( 'What learners think of content, teacher and pace. Without names.', 'liberonda-forms' ),
		'words'       => __( 'course, evaluation, teacher, lesson, feedback, training, anonymous', 'liberonda-forms' ),
		'preset'      => 'underline',
		'fields'      => array(
			Kit::field( 'course', 'text', __( 'Course', 'liberonda-forms' ), array( 'required' => true, 'prefill' => 'course', 'icon' => 'book' ) ),
			Kit::table( 'marks', __( 'How was it?', 'liberonda-forms' ), array( 'content' => __( 'Course content', 'liberonda-forms' ), 'teacher' => __( 'Teacher', 'liberonda-forms' ), 'material' => __( 'Course material', 'liberonda-forms' ), 'exercises' => __( 'Exercises', 'liberonda-forms' ) ), array(), array( 'required' => true, 'row_answer' => 'rating', 'points' => 5 ) ),
			Kit::pick( 'pace', 'radio', __( 'The pace was', 'liberonda-forms' ), array( 'slow' => __( 'Too slow', 'liberonda-forms' ), 'right' => __( 'Just right', 'liberonda-forms' ), 'fast' => __( 'Too fast', 'liberonda-forms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::field( 'use', 'scale', __( 'Will you use what you learned?', 'liberonda-forms' ), array( 'required' => true, 'min' => 1, 'max' => 5, 'low_label' => __( 'I do not think so', 'liberonda-forms' ), 'high_label' => __( 'From tomorrow', 'liberonda-forms' ) ) ),
			Kit::words( 'better', __( 'What would make it better?', 'liberonda-forms' ), array( 'rows' => 3 ) ),
		),
		'submit'      => __( 'Send', 'liberonda-forms' ),
		'subject'     => __( 'Opinion on {field:course}', 'liberonda-forms' ),
		// Nothing here says who answers.
		'consent'     => false,
		'thanks'      => __( 'Thank you. The next class will be better because of you.', 'liberonda-forms' ),
	),
);
