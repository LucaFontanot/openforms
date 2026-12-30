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
			<Choice label={ __( 'The day', 'openforms' ) } value={ part.source } onChange={ ( source ) => set( { source } ) } options={ [ { value: 'field', label: __( 'Is an answer', 'openforms' ) }, { value: 'fixed', label: __( 'Is the same for everybody', 'openforms' ) } ] } />
			{ part.source === 'field' ? (
				<Fragment>
					{ ! dates.length && <Notice tone="warn">{ __( 'Add a date field to the form first.', 'openforms' ) }</Notice> }
					<div className="of-grid">
						<FieldSelect label={ __( 'Date', 'openforms' ) } value={ part.date_field } fields={ dates } none={ __( 'Choose a field', 'openforms' ) } onChange={ ( date_field ) => set( { date_field } ) } />
						<FieldSelect label={ __( 'Time', 'openforms' ) } value={ part.time_field } fields={ ofType( doc, 'time' ) } none={ __( 'The whole day', 'openforms' ) } onChange={ ( time_field ) => set( { time_field } ) } />
					</div>
				</Fragment>
			) : <Field label={ __( 'Day and time', 'openforms' ) }>{ ( p ) => <input { ...p } className="of-input" type="datetime-local" value={ part.date.replace( ' ', 'T' ) } onChange={ ( e ) => set( { date: e.target.value.replace( 'T', ' ' ) }, 'date' ) } /> }</Field> }
			{ ! whole && <Num label={ __( 'How long, in minutes', 'openforms' ) } min="5" max="43200" value={ part.minutes } onChange={ ( minutes ) => set( { minutes }, 'minutes' ) } /> }
			<Rich line label={ __( 'Title of the appointment', 'openforms' ) } placeholder={ __( 'The name of the form', 'openforms' ) } value={ part.title } fields={ doc.fields } onChange={ ( title ) => set( { title }, 'title' ) } />
			<Rich line optional label={ __( 'Place', 'openforms' ) } value={ part.place } fields={ doc.fields } onChange={ ( place ) => set( { place }, 'place' ) } />
			<Rich line optional label={ __( 'Details', 'openforms' ) } value={ part.details } fields={ doc.fields } onChange={ ( details ) => set( { details }, 'details' ) } />
			<Switch label={ __( 'Also links for Google and Outlook', 'openforms' ) } help={ __( 'These services get the details only when the person follows the link. The file works with every calendar and tells nobody.', 'openforms' ) } checked={ part.web } onChange={ ( web ) => set( { web } ) } />
		</Fragment>
	);
}

export const calendarSays = ( part, doc ) => {
	if ( part.source === 'fixed' ) {
		return part.date ? sprintf( __( 'On %s', 'openforms' ), new Date( part.date.replace( ' ', 'T' ) ).toLocaleString( document.documentElement.lang || undefined, { dateStyle: 'long', ...( part.date.length > 10 && { timeStyle: 'short' } ) } ) ) : __( 'Choose the day.', 'openforms' );
	}
	const field = doc.fields.find( ( f ) => f.key === part.date_field );
	return field ? sprintf( __( 'On the day of “%s”', 'openforms' ), fieldLabel( field ) ) : __( 'Choose the day.', 'openforms' );
};

const EDITABLE = [ 'text', 'textarea', 'number', 'url', 'phone', 'date', 'time', 'select', 'radio', 'checkboxes', 'multiselect' ];

export function Front( { doc, part, set, formId } ) {
	const [ copied, setCopied ] = useState( '' );
	const fields = inputs( doc ).filter( ( f ) => ! f.sensitive && f.type !== 'password' && f.type !== 'hidden' );
	const hidden = inputs( doc ).length - fields.length;
	const codes = [ part.own && [ 'own', __( 'For each person their own', 'openforms' ) ], part.public && [ 'public', __( 'For everybody the approved ones', 'openforms' ) ] ].filter( Boolean );
	const copy = async ( code ) => {
		await window.navigator.clipboard.writeText( code );
		setCopied( code );
	};
	return (
		<Fragment>
			<div className="of-after__pair">
				<Switch label={ __( 'People see their own entries', 'openforms' ) } help={ __( 'What they sent while logged in.', 'openforms' ) } checked={ part.own } onChange={ ( own ) => set( { own } ) } />
				<Switch label={ __( 'Everybody sees the approved entries', 'openforms' ) } help={ __( 'Nothing is public until you press “Approve” on it.', 'openforms' ) } checked={ part.public } onChange={ ( v ) => set( { public: v } ) } />
			</div>
			<FieldTicks label={ __( 'Answers that are shown', 'openforms' ) } help={ part.public ? __( 'Tick only what everybody may read.', 'openforms' ) : __( 'With no tick, all of them.', 'openforms' ) } value={ part.fields } fields={ fields } onChange={ ( v ) => set( { fields: v } ) } />
			{ hidden > 0 && <p className="of-muted">{ __( 'Sensitive, hidden and password fields are never shown on pages.', 'openforms' ) }</p> }
			<Choice label={ __( 'Look', 'openforms' ) } value={ part.layout } onChange={ ( layout ) => set( { layout } ) } options={ [ { value: 'table', label: __( 'Table', 'openforms' ) }, { value: 'cards', label: __( 'Cards', 'openforms' ) } ] } />
			<div className="of-after__pair">
				<Switch label={ __( 'Search', 'openforms' ) } checked={ part.search } onChange={ ( search ) => set( { search } ) } />
				<Switch label={ __( 'Date', 'openforms' ) } checked={ part.date } onChange={ ( date ) => set( { date } ) } />
			</div>
			<div className="of-grid">
				<Num label={ __( 'Entries on a page', 'openforms' ) } min="1" max="100" value={ part.per_page } onChange={ ( per_page ) => set( { per_page }, 'per' ) } />
				<Text label={ __( 'Words when there is nothing', 'openforms' ) } placeholder={ __( 'Nothing here yet.', 'openforms' ) } value={ part.empty } onChange={ ( empty ) => set( { empty }, 'empty' ) } />
			</div>
			{ part.own && (
				<Fragment>
					<Switch label={ __( 'People can withdraw their entry', 'openforms' ) } help={ __( 'It goes to the bin, where you can still find it.', 'openforms' ) } checked={ part.withdraw } onChange={ ( withdraw ) => set( { withdraw } ) } />
					<Switch label={ __( 'People can change their answers', 'openforms' ) } help={ __( 'An entry you approved or refused waits for your approval again once it is changed.', 'openforms' ) } checked={ part.edit } onChange={ ( edit ) => set( { edit } ) } />
					{ part.edit && <FieldTicks label={ __( 'Answers that can be changed', 'openforms' ) } value={ part.edit_fields } fields={ fields.filter( ( f ) => EDITABLE.includes( f.type ) ) } onChange={ ( edit_fields ) => set( { edit_fields } ) } /> }
				</Fragment>
			) }
			{ codes.length > 0 && (
				<div className="of-stack">
					<p>{ __( 'Put it on a page with the block “Form entries”, or with this text. The page shows it once the form is published.', 'openforms' ) }</p>
					{ codes.map( ( [ view, label ] ) => {
						const code = `[openforms_entries form="${ formId }" view="${ view }"]`;
						return <div className="of-after__code" key={ view }><span>{ label }</span><code dir="ltr">{ code }</code><Button small onClick={ () => copy( code ) }>{ copied === code ? __( 'Copied', 'openforms' ) : __( 'Copy', 'openforms' ) }<span className="screen-reader-text"> { label }</span></Button></div>;
					} ) }
				</div>
			) }
		</Fragment>
	);
}

export const frontSays = ( part ) => ( part.own && part.public ? __( 'People see their own, everybody the approved ones', 'openforms' ) : part.public ? __( 'Everybody sees the approved entries', 'openforms' ) : part.own ? __( 'People see their own entries', 'openforms' ) : __( 'Choose who sees them.', 'openforms' ) );
