// The calendar, and the entries on pages.
import { h, Fragment, useState, __, sprintf } from '../../wp';
import { Button, Choice, Field, Notice, Num, Switch, Text } from '../../ui';
import { Rich } from '../mail/rich';
import { fieldLabel } from '../model';
import { FieldSelect, FieldTicks, inputs, ofType } from './kit';

export function Calendar( { doc, part, set } ) {
	const dates = ofType( doc, 'date', 'daterange' );
	const whole = part.source === 'fixed' ? part.date.length === 10 : ! part.time_field;
	return (
		<Fragment>
			<Choice label={ __( 'The day', 'liberonda-forms' ) } value={ part.source } onChange={ ( source ) => set( { source } ) } options={ [ { value: 'field', label: __( 'Is an answer', 'liberonda-forms' ) }, { value: 'fixed', label: __( 'Is the same for everybody', 'liberonda-forms' ) } ] } />
			{ part.source === 'field' ? (
				<Fragment>
					{ ! dates.length && <Notice tone="warn">{ __( 'Add a date field to the form first.', 'liberonda-forms' ) }</Notice> }
					<div className="lbf-a-grid">
						<FieldSelect label={ __( 'Date', 'liberonda-forms' ) } value={ part.date_field } fields={ dates } none={ __( 'Choose a field', 'liberonda-forms' ) } onChange={ ( date_field ) => set( { date_field } ) } />
						<FieldSelect label={ __( 'Time', 'liberonda-forms' ) } value={ part.time_field } fields={ ofType( doc, 'time' ) } none={ __( 'The whole day', 'liberonda-forms' ) } onChange={ ( time_field ) => set( { time_field } ) } />
					</div>
				</Fragment>
			) : <Field label={ __( 'Day and time', 'liberonda-forms' ) }>{ ( p ) => <input { ...p } className="lbf-a-input" type="datetime-local" value={ part.date.replace( ' ', 'T' ) } onChange={ ( e ) => set( { date: e.target.value.replace( 'T', ' ' ) }, 'date' ) } /> }</Field> }
			{ ! whole && <Num label={ __( 'How long, in minutes', 'liberonda-forms' ) } min="5" max="43200" value={ part.minutes } onChange={ ( minutes ) => set( { minutes }, 'minutes' ) } /> }
			<Rich line label={ __( 'Title of the appointment', 'liberonda-forms' ) } placeholder={ __( 'The name of the form', 'liberonda-forms' ) } value={ part.title } fields={ doc.fields } onChange={ ( title ) => set( { title }, 'title' ) } />
			<Rich line optional label={ __( 'Place', 'liberonda-forms' ) } value={ part.place } fields={ doc.fields } onChange={ ( place ) => set( { place }, 'place' ) } />
			<Rich line optional label={ __( 'Details', 'liberonda-forms' ) } value={ part.details } fields={ doc.fields } onChange={ ( details ) => set( { details }, 'details' ) } />
			<Switch label={ __( 'Also links for Google and Outlook', 'liberonda-forms' ) } help={ __( 'These services get the details only when the person follows the link. The file works with every calendar and tells nobody.', 'liberonda-forms' ) } checked={ part.web } onChange={ ( web ) => set( { web } ) } />
		</Fragment>
	);
}

export const calendarSays = ( part, doc ) => {
	if ( part.source === 'fixed' ) {
		return part.date ? sprintf( __( 'On %s', 'liberonda-forms' ), new Date( part.date.replace( ' ', 'T' ) ).toLocaleString( document.documentElement.lang || undefined, { dateStyle: 'long', ...( part.date.length > 10 && { timeStyle: 'short' } ) } ) ) : __( 'Choose the day.', 'liberonda-forms' );
	}
	const field = doc.fields.find( ( f ) => f.key === part.date_field );
	return field ? sprintf( __( 'On the day of “%s”', 'liberonda-forms' ), fieldLabel( field ) ) : __( 'Choose the day.', 'liberonda-forms' );
};

const EDITABLE = [ 'text', 'textarea', 'number', 'url', 'phone', 'date', 'time', 'select', 'radio', 'checkboxes', 'multiselect' ];

export function Front( { doc, part, set, formId } ) {
	const [ copied, setCopied ] = useState( '' );
	const fields = inputs( doc ).filter( ( f ) => ! f.sensitive && f.type !== 'password' && f.type !== 'hidden' );
	const hidden = inputs( doc ).length - fields.length;
	const codes = [ part.own && [ 'own', __( 'For each person their own', 'liberonda-forms' ) ], part.public && [ 'public', __( 'For everybody the approved ones', 'liberonda-forms' ) ] ].filter( Boolean );
	const copy = async ( code ) => {
		await window.navigator.clipboard.writeText( code );
		setCopied( code );
	};
	return (
		<Fragment>
			<div className="lbf-a-after__pair">
				<Switch label={ __( 'People see their own entries', 'liberonda-forms' ) } help={ __( 'What they sent while logged in.', 'liberonda-forms' ) } checked={ part.own } onChange={ ( own ) => set( { own } ) } />
				<Switch label={ __( 'Everybody sees the approved entries', 'liberonda-forms' ) } help={ __( 'Nothing is public until you press “Approve” on it.', 'liberonda-forms' ) } checked={ part.public } onChange={ ( v ) => set( { public: v } ) } />
			</div>
			<FieldTicks label={ __( 'Answers that are shown', 'liberonda-forms' ) } help={ part.public ? __( 'Tick only what everybody may read.', 'liberonda-forms' ) : __( 'With no tick, all of them.', 'liberonda-forms' ) } value={ part.fields } fields={ fields } onChange={ ( v ) => set( { fields: v } ) } />
			{ hidden > 0 && <p className="lbf-a-muted">{ __( 'Sensitive, hidden and password fields are never shown on pages.', 'liberonda-forms' ) }</p> }
			<Choice label={ __( 'Look', 'liberonda-forms' ) } value={ part.layout } onChange={ ( layout ) => set( { layout } ) } options={ [ { value: 'table', label: __( 'Table', 'liberonda-forms' ) }, { value: 'cards', label: __( 'Cards', 'liberonda-forms' ) } ] } />
			<div className="lbf-a-after__pair">
				<Switch label={ __( 'Search', 'liberonda-forms' ) } checked={ part.search } onChange={ ( search ) => set( { search } ) } />
				<Switch label={ __( 'Date', 'liberonda-forms' ) } checked={ part.date } onChange={ ( date ) => set( { date } ) } />
			</div>
			<div className="lbf-a-grid">
				<Num label={ __( 'Entries on a page', 'liberonda-forms' ) } min="1" max="100" value={ part.per_page } onChange={ ( per_page ) => set( { per_page }, 'per' ) } />
				<Text label={ __( 'Words when there is nothing', 'liberonda-forms' ) } placeholder={ __( 'Nothing here yet.', 'liberonda-forms' ) } value={ part.empty } onChange={ ( empty ) => set( { empty }, 'empty' ) } />
			</div>
			{ part.own && (
				<Fragment>
					<Switch label={ __( 'People can withdraw their entry', 'liberonda-forms' ) } help={ __( 'It goes to the bin, where you can still find it.', 'liberonda-forms' ) } checked={ part.withdraw } onChange={ ( withdraw ) => set( { withdraw } ) } />
					<Switch label={ __( 'People can change their answers', 'liberonda-forms' ) } help={ __( 'An entry you approved or refused waits for your approval again once it is changed.', 'liberonda-forms' ) } checked={ part.edit } onChange={ ( edit ) => set( { edit } ) } />
					{ part.edit && <FieldTicks label={ __( 'Answers that can be changed', 'liberonda-forms' ) } value={ part.edit_fields } fields={ fields.filter( ( f ) => EDITABLE.includes( f.type ) ) } onChange={ ( edit_fields ) => set( { edit_fields } ) } /> }
				</Fragment>
			) }
			{ codes.length > 0 && (
				<div className="lbf-a-stack">
					<p>{ __( 'Put it on a page with the block “Form entries”, or with this text. The page shows it once the form is published.', 'liberonda-forms' ) }</p>
					{ codes.map( ( [ view, label ] ) => {
						const code = `[liberonda_forms_entries form="${ formId }" view="${ view }"]`;
						return <div className="lbf-a-after__code" key={ view }><span>{ label }</span><code dir="ltr">{ code }</code><Button small onClick={ () => copy( code ) }>{ copied === code ? __( 'Copied', 'liberonda-forms' ) : __( 'Copy', 'liberonda-forms' ) }<span className="screen-reader-text"> { label }</span></Button></div>;
					} ) }
				</div>
			) }
		</Fragment>
	);
}

export const frontSays = ( part ) => ( part.own && part.public ? __( 'People see their own, everybody the approved ones', 'liberonda-forms' ) : part.public ? __( 'Everybody sees the approved entries', 'liberonda-forms' ) : part.own ? __( 'People see their own entries', 'liberonda-forms' ) : __( 'Choose who sees them.', 'liberonda-forms' ) );
