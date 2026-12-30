<?php
/**
 * Ready forms: school and courses.
 *
 * @package OpenForms
 */

use OpenForms\Ready_Parts as Kit;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing -- one line for each field, in the order of the form.
return array(
	'course'          => array(
		'name'        => __( 'Course enrolment', 'openforms' ),
		'description' => __( 'Course, days, level and price, with a discount for early birds.', 'openforms' ),
		'words'       => __( 'course, class, training, enrolment, lessons, language, students', 'openforms' ),
		'preset'      => 'material',
		'fields'      => array(
			Kit::pick( 'course', 'radio', __( 'Course', 'openforms' ), array( 'english' => Kit::choice( __( 'English', 'openforms' ), 'languages', '240', __( '20 lessons, 240 euros', 'openforms' ) ), 'photo' => Kit::choice( __( 'Photography', 'openforms' ), 'camera', '180', __( '10 lessons, 180 euros', 'openforms' ) ), 'cooking' => Kit::choice( __( 'Cooking', 'openforms' ), 'chef-hat', '150', __( '8 lessons, 150 euros', 'openforms' ) ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::pick( 'level', 'select', __( 'Your level', 'openforms' ), array( 'start' => __( 'I am starting', 'openforms' ), 'basic' => __( 'I know the basics', 'openforms' ), 'good' => __( 'I am good at it', 'openforms' ) ), array( 'required' => true, 'width' => 'half' ) ),
			Kit::pick( 'evening', 'select', __( 'Best evening', 'openforms' ), array( 'monday' => __( 'Monday', 'openforms' ), 'wednesday' => __( 'Wednesday', 'openforms' ), 'thursday' => __( 'Thursday', 'openforms' ) ), array( 'required' => true, 'width' => 'half', 'icon' => 'calendar' ) ),
			Kit::field( 'friend', 'toggle', __( 'I come with a friend', 'openforms' ), array( 'help' => __( 'You both pay 10% less.', 'openforms' ) ) ),
			Kit::field( 'price', 'calculation', __( 'Your price', 'openforms' ), array( 'formula' => '{course} * if( {friend}, 0.9, 1 )', 'format' => 'currency', 'currency' => 'EUR', 'total' => true, 'total_look' => 'bar' ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
		),
		'submit'      => __( 'Enrol', 'openforms' ),
		'subject'     => __( '{field:course}: {field:name}', 'openforms' ),
		'thanks'      => __( 'Thank you. We will confirm your place and tell you how to pay.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your course', 'openforms' ),
			'title'   => __( 'You are almost in class', 'openforms' ),
			'lines'   => array( __( 'thank you for enrolling. We will confirm your place and tell you how to pay. This is what you chose:', 'openforms' ) ),
			'answers' => array( 'course', 'level', 'evening', 'price' ),
			'theme'   => 'studio',
		),
	),
	'school'          => array(
		'name'        => __( 'School enrolment', 'openforms' ),
		'description' => __( 'In steps: the pupil, the family, services such as canteen and bus.', 'openforms' ),
		'words'       => __( 'school, kindergarten, nursery, pupil, parents, enrolment, canteen, bus', 'openforms' ),
		'examples'    => true,
		'preset'      => 'filled',
		'fields'      => array(
			Kit::field( 'step_pupil', 'page', __( 'The pupil', 'openforms' ) ),
			Kit::field( 'pupil', 'name', __( 'Name of the pupil', 'openforms' ), array( 'required' => true, 'label_position' => '' ) ),
			Kit::field( 'born', 'date', __( 'Date of birth', 'openforms' ), array( 'required' => true, 'width' => 'half', 'max' => 'today', 'date_look' => 'native' ) ),
			Kit::pick( 'year', 'select', __( 'School year', 'openforms' ), array( '1' => __( 'First', 'openforms' ), '2' => __( 'Second', 'openforms' ), '3' => __( 'Third', 'openforms' ), '4' => __( 'Fourth', 'openforms' ), '5' => __( 'Fifth', 'openforms' ) ), array( 'required' => true, 'width' => 'half', 'icon' => 'graduation-cap' ) ),
			Kit::field( 'last_school', 'text', __( 'School until now', 'openforms' ), array( 'icon' => 'school' ) ),
			Kit::field( 'step_family', 'page', __( 'The family', 'openforms' ) ),
			Kit::name( array( 'label' => __( 'Parent or guardian', 'openforms' ), 'label_position' => '' ) ),
			Kit::email(),
			Kit::phone( array( 'required' => true ) ),
			Kit::field( 'address', 'address', __( 'Address', 'openforms' ), array( 'required' => true, 'country_mode' => 'none', 'ask_state' => 'optional' ) ),
			Kit::field( 'second_parent', 'text', __( 'Another parent or guardian, and phone', 'openforms' ) ),
			Kit::field( 'step_services', 'page', __( 'Services', 'openforms' ) ),
			Kit::pick( 'services', 'checkboxes', __( 'You need', 'openforms' ), array( 'canteen' => Kit::choice( __( 'Canteen', 'openforms' ), 'utensils' ), 'bus' => Kit::choice( __( 'School bus', 'openforms' ), 'bus' ), 'early' => Kit::choice( __( 'Early entry', 'openforms' ), 'sunrise' ), 'afternoon' => Kit::choice( __( 'Afternoon care', 'openforms' ), 'book-open' ) ), array( 'display' => 'cards', 'layout' => '2', 'check_mark' => 'corner' ) ),
			Kit::field( 'stop', 'text', __( 'Bus stop nearest to you', 'openforms' ), array( 'required' => true, 'icon' => 'map-pin', 'logic' => array( Kit::action( 'show', Kit::rule( 'services', 'bus', 'contains' ) ) ) ) ),
			...Kit::health( __( 'My child has an allergy or needs help in class', 'openforms' ), __( 'What must the school know?', 'openforms' ), __( 'I agree that this information about health is used to keep my child safe, as the [privacy policy](privacy) says.', 'openforms' ) ),
		),
		'submit'      => __( 'Send the enrolment', 'openforms' ),
		'subject'     => __( 'Enrolment of {field:pupil}', 'openforms' ),
		'thanks'      => __( 'Thank you. The office will write to you about the documents to bring.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Enrolment of {field:pupil}', 'openforms' ),
			'title'   => __( 'We received the enrolment', 'openforms' ),
			'lines'   => array( __( 'we received the enrolment of {field:pupil}. The office will write to you about the documents to bring.', 'openforms' ) ),
			'answers' => array( 'pupil', 'year', 'services' ),
			'theme'   => 'letter',
		),
		'settings'    => array( 'progress' => 'steps' ),
	),
	'trip_permission' => array(
		'name'        => __( 'Permission for a school trip', 'openforms' ),
		'description' => __( 'A parent says yes or no and signs. A copy goes home as a PDF.', 'openforms' ),
		'words'       => __( 'trip, permission, consent, parents, school, signature, excursion', 'openforms' ),
		'examples'    => true,
		'preset'      => 'nature',
		'fields'      => array(
			Kit::field( 'pupil', 'name', __( 'Name of the pupil', 'openforms' ), array( 'required' => true, 'label_position' => '' ) ),
			Kit::field( 'class', 'text', __( 'Class', 'openforms' ), array( 'required' => true, 'width' => 'third' ) ),
			Kit::field( 'trip', 'text', __( 'Trip', 'openforms' ), array( 'required' => true, 'width' => 'two-thirds', 'prefill' => 'trip', 'icon' => 'bus', 'placeholder' => __( 'Science museum, 14 May', 'openforms' ) ) ),
			Kit::field( 'allowed', 'yesno', __( 'May your child take part?', 'openforms' ), array( 'required' => true, 'display' => 'buttons', 'layout' => 'row' ) ),
			...Kit::health( __( 'My child has an allergy or takes medicines', 'openforms' ), __( 'What must the teachers know that day?', 'openforms' ), __( 'I agree that this information about health is used to keep my child safe, as the [privacy policy](privacy) says.', 'openforms' ), Kit::rule( 'allowed', '1' ) ),
			Kit::name( array( 'label' => __( 'Parent or guardian', 'openforms' ), 'label_position' => '' ) ),
			Kit::email(),
			Kit::phone( array( 'required' => true, 'help' => __( 'Where we reach you that day.', 'openforms' ) ) ),
			Kit::field( 'signature', 'signature', __( 'Signature', 'openforms' ), array( 'required' => true ) ),
		),
		'submit'      => __( 'Sign and send', 'openforms' ),
		'subject'     => __( '{field:trip}: {field:pupil}, {field:allowed}', 'openforms' ),
		'thanks'      => __( 'Thank you. The teachers have your answer.', 'openforms' ),
		'letter'      => array(
			'subject' => __( '{field:trip}: your answer', 'openforms' ),
			'title'   => __( 'Thank you for your answer', 'openforms' ),
			'lines'   => array( __( 'the teachers have your answer for {field:pupil}. A signed copy is attached.', 'openforms' ) ),
			'answers' => array( 'trip', 'allowed' ),
			'theme'   => 'plain',
		),
		'settings'    => array(
			'pdf' => array( 'enabled' => true, 'template' => 'summary', 'title' => __( 'Permission for a school trip', 'openforms' ), 'attach' => array( 'n00000b' ), 'on_screen' => true ),
		),
	),
	'tutoring'        => array(
		'name'        => __( 'Private lessons', 'openforms' ),
		'description' => __( 'Subject, class, place and free afternoons, to find the right teacher.', 'openforms' ),
		'words'       => __( 'tutor, lessons, homework, teacher, maths, language, music', 'openforms' ),
		'preset'      => 'pastel',
		'fields'      => array(
			Kit::pick( 'subject', 'multiselect', __( 'Which subject?', 'openforms' ), array( 'maths' => __( 'Maths', 'openforms' ), 'english' => __( 'English', 'openforms' ), 'science' => __( 'Science', 'openforms' ), 'history' => __( 'World history', 'openforms' ), 'music' => __( 'Music', 'openforms' ) ), array( 'required' => true ) ),
			Kit::pick( 'school', 'radio', __( 'School', 'openforms' ), array( 'primary' => __( 'Primary school', 'openforms' ), 'middle' => __( 'Middle school', 'openforms' ), 'high' => __( 'High school', 'openforms' ), 'adult' => __( 'I am an adult', 'openforms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::pick( 'place', 'radio', __( 'Where?', 'openforms' ), array( 'home' => Kit::choice( __( 'At my place', 'openforms' ), 'house' ), 'teacher' => Kit::choice( __( 'At the teacher\'s', 'openforms' ), 'book-open' ), 'online' => Kit::choice( __( 'Online', 'openforms' ), 'laptop' ) ), array( 'required' => true, 'display' => 'cards', 'layout' => '3', 'check_mark' => 'corner' ) ),
			Kit::table( 'free', __( 'When are you free?', 'openforms' ), array( 'monday' => __( 'Monday', 'openforms' ), 'tuesday' => __( 'Tuesday', 'openforms' ), 'wednesday' => __( 'Wednesday', 'openforms' ), 'thursday' => __( 'Thursday', 'openforms' ), 'friday' => __( 'Friday', 'openforms' ) ), array( 'afternoon' => __( 'Afternoon', 'openforms' ), 'evening' => __( 'Evening', 'openforms' ) ), array( 'row_answer' => 'many' ) ),
			Kit::words( 'goal', __( 'What would you like to achieve?', 'openforms' ), array( 'rows' => 3 ) ),
			Kit::name(),
			Kit::email(),
			Kit::phone(),
		),
		'submit'      => __( 'Find a teacher', 'openforms' ),
		'subject'     => __( 'Lessons of {field:subject} for {field:name}', 'openforms' ),
		'thanks'      => __( 'Thank you. We will suggest a teacher and a first lesson.', 'openforms' ),
		'letter'      => array(
			'subject' => __( 'Your lessons', 'openforms' ),
			'title'   => __( 'We are looking for the right teacher', 'openforms' ),
			'lines'   => array( __( 'thank you for writing to us. We will suggest a teacher and a first lesson.', 'openforms' ) ),
			'answers' => array( 'subject', 'school', 'place' ),
			'theme'   => 'studio',
		),
	),
	'course_opinion'  => array(
		'name'        => __( 'Opinion on a course', 'openforms' ),
		'description' => __( 'What learners think of content, teacher and pace. Without names.', 'openforms' ),
		'words'       => __( 'course, evaluation, teacher, lesson, feedback, training, anonymous', 'openforms' ),
		'preset'      => 'underline',
		'fields'      => array(
			Kit::field( 'course', 'text', __( 'Course', 'openforms' ), array( 'required' => true, 'prefill' => 'course', 'icon' => 'book' ) ),
			Kit::table( 'marks', __( 'How was it?', 'openforms' ), array( 'content' => __( 'Course content', 'openforms' ), 'teacher' => __( 'Teacher', 'openforms' ), 'material' => __( 'Course material', 'openforms' ), 'exercises' => __( 'Exercises', 'openforms' ) ), array(), array( 'required' => true, 'row_answer' => 'rating', 'points' => 5 ) ),
			Kit::pick( 'pace', 'radio', __( 'The pace was', 'openforms' ), array( 'slow' => __( 'Too slow', 'openforms' ), 'right' => __( 'Just right', 'openforms' ), 'fast' => __( 'Too fast', 'openforms' ) ), array( 'required' => true, 'display' => 'pills', 'layout' => 'row' ) ),
			Kit::field( 'use', 'scale', __( 'Will you use what you learned?', 'openforms' ), array( 'required' => true, 'min' => 1, 'max' => 5, 'low_label' => __( 'I do not think so', 'openforms' ), 'high_label' => __( 'From tomorrow', 'openforms' ) ) ),
			Kit::words( 'better', __( 'What would make it better?', 'openforms' ), array( 'rows' => 3 ) ),
		),
		'submit'      => __( 'Send', 'openforms' ),
		'subject'     => __( 'Opinion on {field:course}', 'openforms' ),
		// Nothing here says who answers.
		'consent'     => false,
		'thanks'      => __( 'Thank you. The next class will be better because of you.', 'openforms' ),
	),
);
