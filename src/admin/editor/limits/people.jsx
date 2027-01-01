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
		<div className="of-stack">
			<div className="of-grid">
				<Num label={ __( 'Entries in a day', 'openforms' ) } value={ counts.day } onChange={ ( day ) => count( { day }, 'limday' ) } />
				<Num label={ __( 'Entries in a week', 'openforms' ) } value={ counts.week } onChange={ ( v ) => count( { week: v }, 'limweek' ) } />
				<Num label={ __( 'Entries in a month', 'openforms' ) } value={ counts.month } onChange={ ( month ) => count( { month }, 'limmonth' ) } />
			</div>
			<p className="of-field__help">{ __( '0 means no limit. Spam and entries in the bin do not count.', 'openforms' ) }</p>
			<Select label={ __( 'Limit for each person', 'openforms' ) } value={ person.by } onChange={ ( by ) => put( { by } ) } options={ [
				{ value: 'none', label: __( 'No limit', 'openforms' ) },
				{ value: 'field', label: __( 'By what they write in a field, such as the e-mail', 'openforms' ) },
				{ value: 'account', label: __( 'By their account: they have to log in', 'openforms' ) },
				{ value: 'browser', label: __( 'By their browser', 'openforms' ) },
			] } />
			{ person.by === 'browser' && <Notice>{ __( 'Good against sending twice by mistake. Who wants to can use another browser or clear this one.', 'openforms' ) }</Notice> }
			{ person.by === 'field' && <FieldSelect label={ __( 'Field that tells people apart', 'openforms' ) } value={ person.field } onChange={ ( field ) => put( { field } ) } fields={ inputs( doc ).filter( ( f ) => f.type !== 'password' && f.type !== 'file' ) } /> }
			{ person.by !== 'none' && (
				<div className="of-grid">
					<Num label={ __( 'How many times', 'openforms' ) } value={ person.times } onChange={ ( times ) => put( { times }, 'limtimes' ) } />
					<Select label={ __( 'In how long', 'openforms' ) } value={ person.every } onChange={ ( every ) => put( { every } ) } options={ [
						{ value: 'ever', label: __( 'For ever', 'openforms' ) },
						{ value: 'day', label: __( 'In a day', 'openforms' ) },
						{ value: 'week', label: __( 'In a week', 'openforms' ) },
						{ value: 'month', label: __( 'In a month', 'openforms' ) },
						{ value: 'year', label: __( 'In a year', 'openforms' ) },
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
			toast( __( 'Password set. Save the form to use it.', 'openforms' ) );
		} catch ( e ) {
			setError( errorText( e ) );
		}
		setBusy( false );
	};
	return (
		<div className="of-stack">
			<Switch label={ __( 'Ask for a password', 'openforms' ) } help={ __( 'One password for everybody. The form shows only after it.', 'openforms' ) } checked={ password.enabled } onChange={ ( enabled ) => put( { enabled } ) } />
			{ password.enabled && (
				<div className="of-moment">
					<Text label={ password.hash ? __( 'New password', 'openforms' ) : __( 'Password', 'openforms' ) } help={ password.hash ? __( 'A password is set. It cannot be read again, only changed.', 'openforms' ) : __( 'No password is set yet.', 'openforms' ) } autoComplete="off" error={ error } value={ word } onChange={ setWord } />
					<Button small busy={ busy } disabled={ ! word.trim() || busy } onClick={ save }>{ __( 'Set the password', 'openforms' ) }</Button>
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
		<div className="of-stack">
			<Select label={ __( 'Who may send the form', 'openforms' ) } value={ access.who } onChange={ ( who ) => put( 'access' )( { who } ) } options={ [
				{ value: 'all', label: __( 'Everybody', 'openforms' ) },
				{ value: 'in', label: __( 'Only who is logged in', 'openforms' ) },
				{ value: 'roles', label: __( 'Only some roles', 'openforms' ) },
				{ value: 'out', label: __( 'Only who is not logged in', 'openforms' ) },
			] } />
			{ access.who === 'roles' && (
				<fieldset className="of-ticks">
					<legend>{ __( 'Roles', 'openforms' ) }</legend>
					<div>{ kit().roles.map( ( [ role, name ] ) => <Check key={ role } label={ name } checked={ access.roles.includes( role ) } onChange={ ( on ) => put( 'access' )( { roles: on ? [ ...access.roles, role ] : access.roles.filter( ( r ) => r !== role ) } ) } /> ) }</div>
				</fieldset>
			) }
			<Password password={ password } set={ set } />
			<div className="of-grid">
				<Num label={ __( 'Lowest age', 'openforms' ) } help={ __( '0 means no limit.', 'openforms' ) } value={ age.min } onChange={ ( min ) => put( 'age' )( { min }, 'limmin' ) } />
				<Num label={ __( 'Highest age', 'openforms' ) } help={ __( '0 means no limit.', 'openforms' ) } value={ age.max } onChange={ ( max ) => put( 'age' )( { max }, 'limmax' ) } />
			</div>
			{ ( Number( age.min ) > 0 || Number( age.max ) > 0 ) && <FieldSelect label={ __( 'Field with the date of birth', 'openforms' ) } value={ age.field } onChange={ ( field ) => put( 'age' )( { field } ) } fields={ ofType( doc, 'date' ) } /> }
			<Choice label={ __( 'E-mail addresses', 'openforms' ) } value={ emails.mode } onChange={ ( mode ) => put( 'emails' )( { mode } ) } options={ [
				{ value: 'none', label: __( 'Any', 'openforms' ) },
				{ value: 'only', label: __( 'Only these', 'openforms' ) },
				{ value: 'not', label: __( 'Not these', 'openforms' ) },
			] } />
			{ emails.mode !== 'none' && <Area label={ __( 'Addresses or domains, one per line', 'openforms' ) } help={ __( 'For example example.com for everybody of a company. Visitors never see this list.', 'openforms' ) } rows={ 4 } dir="ltr" value={ emails.list.join( '\n' ) } onChange={ ( v ) => put( 'emails' )( { list: list( v ) }, 'limmails' ) } /> }
			{ emails.mode !== 'none' && <FieldSelect label={ __( 'In which field', 'openforms' ) } none={ __( 'Every e-mail field', 'openforms' ) } value={ emails.field } onChange={ ( field ) => put( 'emails' )( { field } ) } fields={ ofType( doc, 'email' ) } /> }
			{ ( kit().countries || countries.mode !== 'none' ) && <Choice label={ __( 'Countries', 'openforms' ) } value={ countries.mode } onChange={ ( mode ) => put( 'countries' )( { mode } ) } options={ [
				{ value: 'none', label: __( 'Any', 'openforms' ) },
				{ value: 'only', label: __( 'Only these', 'openforms' ) },
				{ value: 'not', label: __( 'Not these', 'openforms' ) },
			] } /> }
			{ countries.mode !== 'none' && <Area label={ __( 'Country codes, one per line', 'openforms' ) } help={ __( 'Two letters, such as IT or FR. Who comes from a country the site cannot tell may enter.', 'openforms' ) } dir="ltr" value={ countries.list.join( '\n' ) } onChange={ ( v ) => put( 'countries' )( { list: list( v ) }, 'limlands' ) } /> }
		</div>
	);
}
