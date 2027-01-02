// How many entries, and who may send them.
import { h, useState, __ } from '../../wp';
import { post } from '../../api';
import { errorText } from '../../hooks';
import { Area, Button, Check, Choice, Notice, Num, Select, Switch, Text, toast } from '../../ui';
import { FieldSelect, inputs, ofType } from '../after/kit';
import { kit } from './kit';

export function HowMany( { doc, limits, set } ) {
	const { counts, person } = limits;
	const count = ( patch, tag ) => set( ( now ) => ( { counts: { ...now.counts, ...patch } } ), tag );
	const put = ( patch, tag ) => set( ( now ) => ( { person: { ...now.person, ...patch } } ), tag );
	return (
		<div className="lbf-a-stack">
			<div className="lbf-a-grid">
				<Num label={ __( 'Entries in a day', 'liberonda-forms' ) } value={ counts.day } onChange={ ( day ) => count( { day }, 'limday' ) } />
				<Num label={ __( 'Entries in a week', 'liberonda-forms' ) } value={ counts.week } onChange={ ( v ) => count( { week: v }, 'limweek' ) } />
				<Num label={ __( 'Entries in a month', 'liberonda-forms' ) } value={ counts.month } onChange={ ( month ) => count( { month }, 'limmonth' ) } />
			</div>
			<p className="lbf-a-field__help">{ __( '0 means no limit. Spam and entries in the bin do not count.', 'liberonda-forms' ) }</p>
			<Select label={ __( 'Limit for each person', 'liberonda-forms' ) } value={ person.by } onChange={ ( by ) => put( { by } ) } options={ [
				{ value: 'none', label: __( 'No limit', 'liberonda-forms' ) },
				{ value: 'field', label: __( 'By what they write in a field, such as the e-mail', 'liberonda-forms' ) },
				{ value: 'account', label: __( 'By their account: they have to log in', 'liberonda-forms' ) },
				{ value: 'browser', label: __( 'By their browser', 'liberonda-forms' ) },
			] } />
			{ person.by === 'browser' && <Notice>{ __( 'Good against sending twice by mistake. Who wants to can use another browser or clear this one.', 'liberonda-forms' ) }</Notice> }
			{ person.by === 'field' && <FieldSelect label={ __( 'Field that tells people apart', 'liberonda-forms' ) } value={ person.field } onChange={ ( field ) => put( { field } ) } fields={ inputs( doc ).filter( ( f ) => f.type !== 'password' && f.type !== 'file' ) } /> }
			{ person.by !== 'none' && (
				<div className="lbf-a-grid">
					<Num label={ __( 'How many times', 'liberonda-forms' ) } value={ person.times } onChange={ ( times ) => put( { times }, 'limtimes' ) } />
					<Select label={ __( 'In how long', 'liberonda-forms' ) } value={ person.every } onChange={ ( every ) => put( { every } ) } options={ [
						{ value: 'ever', label: __( 'For ever', 'liberonda-forms' ) },
						{ value: 'day', label: __( 'In a day', 'liberonda-forms' ) },
						{ value: 'week', label: __( 'In a week', 'liberonda-forms' ) },
						{ value: 'month', label: __( 'In a month', 'liberonda-forms' ) },
						{ value: 'year', label: __( 'In a year', 'liberonda-forms' ) },
					] } />
				</div>
			) }
		</div>
	);
}

function Password( { password, set } ) {
	const [ word, setWord ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const put = ( patch ) => set( ( now ) => ( { password: { ...now.password, ...patch } } ) );
	const save = async () => {
		setBusy( true );
		setError( '' );
		try {
			const { hash } = await post( '/limits/password', { password: word } );
			put( { hash } );
			setWord( '' );
			toast( __( 'Password set. Save the form to use it.', 'liberonda-forms' ) );
		} catch ( e ) {
			setError( errorText( e ) );
		}
		setBusy( false );
	};
	return (
		<div className="lbf-a-stack">
			<Switch label={ __( 'Ask for a password', 'liberonda-forms' ) } help={ __( 'One password for everybody. The form shows only after it.', 'liberonda-forms' ) } checked={ password.enabled } onChange={ ( enabled ) => put( { enabled } ) } />
			{ password.enabled && (
				<div className="lbf-a-moment">
					<Text label={ password.hash ? __( 'New password', 'liberonda-forms' ) : __( 'Password', 'liberonda-forms' ) } help={ password.hash ? __( 'A password is set. It cannot be read again, only changed.', 'liberonda-forms' ) : __( 'No password is set yet.', 'liberonda-forms' ) } autoComplete="off" error={ error } value={ word } onChange={ setWord } />
					<Button small busy={ busy } disabled={ ! word.trim() || busy } onClick={ save }>{ __( 'Set the password', 'liberonda-forms' ) }</Button>
				</div>
			) }
		</div>
	);
}

export function Who( { doc, limits, set } ) {
	const { access, age, emails, countries, password } = limits;
	const put = ( name ) => ( patch, tag ) => set( ( now ) => ( { [ name ]: { ...now[ name ], ...patch } } ), tag );
	const list = ( text ) => text.split( '\n' );
	return (
		<div className="lbf-a-stack">
			<Select label={ __( 'Who may send the form', 'liberonda-forms' ) } value={ access.who } onChange={ ( who ) => put( 'access' )( { who } ) } options={ [
				{ value: 'all', label: __( 'Everybody', 'liberonda-forms' ) },
				{ value: 'in', label: __( 'Only who is logged in', 'liberonda-forms' ) },
				{ value: 'roles', label: __( 'Only some roles', 'liberonda-forms' ) },
				{ value: 'out', label: __( 'Only who is not logged in', 'liberonda-forms' ) },
			] } />
			{ access.who === 'roles' && (
				<fieldset className="lbf-a-ticks">
					<legend>{ __( 'Roles', 'liberonda-forms' ) }</legend>
					<div>{ kit().roles.map( ( [ role, name ] ) => <Check key={ role } label={ name } checked={ access.roles.includes( role ) } onChange={ ( on ) => put( 'access' )( { roles: on ? [ ...access.roles, role ] : access.roles.filter( ( r ) => r !== role ) } ) } /> ) }</div>
				</fieldset>
			) }
			<Password password={ password } set={ set } />
			<div className="lbf-a-grid">
				<Num label={ __( 'Lowest age', 'liberonda-forms' ) } help={ __( '0 means no limit.', 'liberonda-forms' ) } value={ age.min } onChange={ ( min ) => put( 'age' )( { min }, 'limmin' ) } />
				<Num label={ __( 'Highest age', 'liberonda-forms' ) } help={ __( '0 means no limit.', 'liberonda-forms' ) } value={ age.max } onChange={ ( max ) => put( 'age' )( { max }, 'limmax' ) } />
			</div>
			{ ( Number( age.min ) > 0 || Number( age.max ) > 0 ) && <FieldSelect label={ __( 'Field with the date of birth', 'liberonda-forms' ) } value={ age.field } onChange={ ( field ) => put( 'age' )( { field } ) } fields={ ofType( doc, 'date' ) } /> }
			<Choice label={ __( 'E-mail addresses', 'liberonda-forms' ) } value={ emails.mode } onChange={ ( mode ) => put( 'emails' )( { mode } ) } options={ [
				{ value: 'none', label: __( 'Any', 'liberonda-forms' ) },
				{ value: 'only', label: __( 'Only these', 'liberonda-forms' ) },
				{ value: 'not', label: __( 'Not these', 'liberonda-forms' ) },
			] } />
			{ emails.mode !== 'none' && <Area label={ __( 'Addresses or domains, one per line', 'liberonda-forms' ) } help={ __( 'For example example.com for everybody of a company. Visitors never see this list.', 'liberonda-forms' ) } rows={ 4 } dir="ltr" value={ emails.list.join( '\n' ) } onChange={ ( v ) => put( 'emails' )( { list: list( v ) }, 'limmails' ) } /> }
			{ emails.mode !== 'none' && <FieldSelect label={ __( 'In which field', 'liberonda-forms' ) } none={ __( 'Every e-mail field', 'liberonda-forms' ) } value={ emails.field } onChange={ ( field ) => put( 'emails' )( { field } ) } fields={ ofType( doc, 'email' ) } /> }
			{ ( kit().countries || countries.mode !== 'none' ) && <Choice label={ __( 'Countries', 'liberonda-forms' ) } value={ countries.mode } onChange={ ( mode ) => put( 'countries' )( { mode } ) } options={ [
				{ value: 'none', label: __( 'Any', 'liberonda-forms' ) },
				{ value: 'only', label: __( 'Only these', 'liberonda-forms' ) },
				{ value: 'not', label: __( 'Not these', 'liberonda-forms' ) },
			] } /> }
			{ countries.mode !== 'none' && <Area label={ __( 'Country codes, one per line', 'liberonda-forms' ) } help={ __( 'Two letters, such as IT or FR. Who comes from a country the site cannot tell may enter.', 'liberonda-forms' ) } dir="ltr" value={ countries.list.join( '\n' ) } onChange={ ( v ) => put( 'countries' )( { list: list( v ) }, 'limlands' ) } /> }
		</div>
	);
}
