// What a field is, for the panel of its settings: which questions make sense for it.
import { fieldType } from './model';

// Settings of a type that the panel already shows in its own way.
const OWN = [ 'label', 'help', 'required', 'width', 'placeholder', 'default', 'key', 'sensitive', 'class', 'label_position', 'icon', 'icon_position', 'tooltip', 'help_position' ];
const BOX = [ 'text', 'textarea', 'email', 'url', 'phone', 'username', 'password', 'mask', 'number', 'currency', 'select', 'date', 'time', 'postcode', 'country', 'state', 'quantity' ];
const CHOICES = [ 'radio', 'checkboxes', 'yesno', 'toggle', 'privacy', 'terms', 'matrix', 'ranking', 'multiselect' ];

export function traits( field ) {
	const t = fieldType( field.type );
	const all = t.settings || [];
	const page = field.type === 'page';
	const section = field.type === 'section';
	const hidden = field.type === 'hidden';
	const consent = t.group === 'consent';
	const asks = t.is_input && ! hidden;
	const declares = ( key ) => all.some( ( s ) => s.key === key );
	// More boxes for one answer; an e-mail address asked twice is not that.
	const boxed = Object.keys( t.parts || {} ).length > 0;
	const inside = BOX.includes( field.type );
	const mark = CHOICES.includes( field.type );
	return {
		name: t.name,
		all,
		settings: all.filter( ( s ) => ! OWN.includes( s.key ) && s.type !== 'options' && ! ( hidden && s.key === 'param' && ( field.source || 'default' ) !== 'param' ) ),
		page, section, hidden, consent, asks, boxed, inside,
		named: Object.keys( t.boxes || {} ).length > 0,
		input: t.is_input,
		options: t.has_options,
		// Kinds of content that have no label of their own.
		wordless: [ 'html', 'paragraph', 'spacer', 'divider', 'image', 'video', 'map' ].includes( field.type ),
		typed: asks && ! consent && ! boxed && ( inside || declares( 'placeholder' ) ) && ! [ 'date', 'time' ].includes( field.type ),
		iconic: ( asks && ! consent ) || [ 'heading', 'alert', 'button' ].includes( field.type ),
		starts: asks && ! consent && ! [ 'password', 'address', 'name', 'daterange', 'matrix', 'calculation', 'serial', 'payment', 'repeater' ].includes( field.type ),
		prefill: t.prefill && ! consent && ! field.sensitive && ! hidden,
		sized: ! page && ! section && ! hidden,
		// Groups of the design that reach something of this field.
		looks: ! asks ? ( section || page || hidden ? [] : [ 'form', 'label' ] ) : [ 'form', 'label', 'help', ...( inside || boxed || ! mark ? [ 'box', 'focus' ] : [] ), ...( mark ? [ 'choice' ] : [] ), ...( consent ? [] : [ 'icon' ] ), 'error' ],
	};
}
