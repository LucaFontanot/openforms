// Accounts, posts and approval.
import { h, Fragment, __, sprintf } from '../../wp';
import { Button, Choice, Notice, Select, Switch, Text } from '../../ui';
import { Rich } from '../mail/rich';
import { FieldSelect, inputs, kit, ofType } from './kit';

// Rows of "this answer goes there".
function Rows( { label, help, rows, onChange, fields, add, blank, to } ) {
	const put = ( i, patch, tag ) => onChange( rows.map( ( r, j ) => ( j === i ? { ...r, ...patch } : r ) ), tag );
	return (
		<fieldset className="of-pairs">
			<legend>{ label }</legend>
			{ help && <p className="of-field__help">{ help }</p> }
			{ rows.map( ( row, i ) => (
				<div className="of-pairs__row" key={ i }>
					<FieldSelect label={ __( 'Answer', 'openforms' ) } value={ row.field } fields={ fields } none={ __( 'Choose a field', 'openforms' ) } onChange={ ( field ) => put( i, { field } ) } />
					{ to( row, ( patch, tag ) => put( i, patch, tag ) ) }
					<Button small kind="ghost" icon="trash" aria-label={ __( 'Remove this row', 'openforms' ) } onClick={ () => onChange( rows.filter( ( r, j ) => j !== i ) ) } />
				</div>
			) ) }
			<div><Button small icon="plus" onClick={ () => onChange( [ ...rows, blank ] ) }>{ add }</Button></div>
		</fieldset>
	);
}

const DETAILS = () => ( { first_name: __( 'First name', 'openforms' ), last_name: __( 'Last name', 'openforms' ), display_name: __( 'Name shown', 'openforms' ), nickname: __( 'Nickname', 'openforms' ), description: __( 'About the person', 'openforms' ), user_url: __( 'Website', 'openforms' ) } );

function Detail( { row, put } ) {
	const known = DETAILS();
	const own = ! ( row.to in known );
	return (
		<Fragment>
			<Select label={ __( 'Goes to', 'openforms' ) } value={ own ? '*' : row.to } onChange={ ( v ) => put( { to: v === '*' ? '' : v } ) } options={ [ ...Object.entries( known ).map( ( [ value, label ] ) => ( { value, label } ) ), { value: '*', label: __( 'A detail of my own', 'openforms' ) } ] } />
			{ own && <Text label={ __( 'Its name', 'openforms' ) } dir="ltr" placeholder="company" value={ row.to } onChange={ ( to ) => put( { to: to.replace( /[^A-Za-z0-9_-]/g, '_' ).replace( /^[^A-Za-z]+/, '' ) }, 'to' ) } /> }
		</Fragment>
	);
}

export function Account( { doc, part, set, openOptin } ) {
	const words = kit().defaults.account;
	const roles = kit().roles;
	const fields = inputs( doc ).filter( ( f ) => f.type !== 'password' );
	const passwords = ofType( doc, 'password' );
	const fresh = part.mode === 'register';
	const asks = !! ( ( doc.settings || {} ).optin || {} ).enabled;
	const later = part.approve || asks;
	const confirm = <Button small onClick={ openOptin }>{ __( 'Ask to confirm the address', 'openforms' ) }</Button>;
	return (
		<Fragment>
			{ ! kit().accounts && <Notice tone="warn">{ __( 'You cannot create users on this site, so you can look at this but not change it.', 'openforms' ) }</Notice> }
			<Choice label={ __( 'What the form does', 'openforms' ) } value={ part.mode } onChange={ ( mode ) => set( { mode } ) } options={ [ { value: 'register', label: __( 'Makes a new account', 'openforms' ) }, { value: 'update', label: __( 'Changes the profile of who is logged in', 'openforms' ) } ] } />
			{ fresh && (
				<Fragment>
					{ ! ofType( doc, 'email' ).length && <Notice tone="warn">{ __( 'Add an e-mail field to the form first.', 'openforms' ) }</Notice> }
					<div className="of-grid">
						<Select label={ __( 'Role of the new account', 'openforms' ) } help={ __( 'Only roles that cannot change the site or what others wrote.', 'openforms' ) } value={ part.role } onChange={ ( role ) => set( { role } ) } options={ [ ...( part.role in roles ? [] : [ { value: part.role, label: part.role } ] ), ...Object.entries( roles ).map( ( [ value, label ] ) => ( { value, label } ) ) ] } />
						<FieldSelect label={ __( 'E-mail address', 'openforms' ) } value={ part.email_field } fields={ ofType( doc, 'email' ) } none={ __( 'The first address filled in', 'openforms' ) } onChange={ ( email_field ) => set( { email_field } ) } />
						<FieldSelect label={ __( 'User name', 'openforms' ) } value={ part.username_field } fields={ ofType( doc, 'username', 'text' ) } none={ __( 'Made from the address', 'openforms' ) } onChange={ ( username_field ) => set( { username_field } ) } />
						<FieldSelect label={ __( 'Password', 'openforms' ) } value={ part.password_field } fields={ passwords } none={ __( 'Chosen through a link by e-mail', 'openforms' ) } onChange={ ( password_field ) => set( { password_field } ) } />
					</div>
					{ asks && <Notice>{ __( 'The form asks people to confirm their address, so the account is made only after that.', 'openforms' ) }</Notice> }
					{ part.password_field && later && <Notice>{ __( 'The password typed in the form is never kept while the account waits: the person gets a link to choose one.', 'openforms' ) }</Notice> }
					{ part.password_field && ! later && <Choice label={ __( 'Password of the new account', 'openforms' ) } value={ part.typed_password ? 'typed' : 'link' } onChange={ ( v ) => set( { typed_password: v === 'typed' } ) } options={ [ { value: 'link', label: __( 'Chosen through a link by e-mail', 'openforms' ) }, { value: 'typed', label: __( 'The one typed in the form', 'openforms' ) } ] } /> }
					{ part.password_field && ! later && ( part.typed_password
						? <Notice tone="warn" action={ confirm }>{ __( 'Nobody checks that the address belongs to who types it: a stranger could make an account with the address of somebody else and know its password.', 'openforms' ) }</Notice>
						: <p className="of-muted">{ __( 'The password typed in the form is not used. You can take that field away.', 'openforms' ) }</p> ) }
				</Fragment>
			) }
			<Rows label={ __( 'Details of the profile', 'openforms' ) } rows={ part.map } fields={ fields } add={ __( 'Add a detail', 'openforms' ) } blank={ { field: '', to: 'first_name' } } onChange={ ( map, tag ) => set( { map }, tag && 'map' ) } to={ ( row, put ) => <Detail row={ row } put={ put } /> } />
			{ fresh && (
				<Fragment>
					<Switch label={ __( 'I approve each account', 'openforms' ) } help={ __( 'Nothing is made until you press “Approve” on the entry.', 'openforms' ) } checked={ part.approve } onChange={ ( approve ) => set( { approve } ) } />
					{ ! later && <Switch label={ __( 'Log the person in at once', 'openforms' ) } help={ __( 'Only for an account just made, never for an address that had one.', 'openforms' ) } checked={ part.login } onChange={ ( login ) => set( { login } ) } /> }
					{ ! later && part.login && <Notice tone="warn" action={ confirm }>{ __( 'Who is logged in learns that the address was new, and who is not learns that it has an account here. It also lets a stranger in with the address of somebody else.', 'openforms' ) }</Notice> }
					<Switch label={ __( 'Tell the administrator', 'openforms' ) } help={ __( 'The usual e-mail of WordPress about a new user.', 'openforms' ) } checked={ part.tell } onChange={ ( tell ) => set( { tell } ) } />
					<Rich line label={ __( 'Subject of the welcome e-mail', 'openforms' ) } placeholder={ words.subject } value={ part.subject } fields={ doc.fields } onChange={ ( subject ) => set( { subject }, 'subject' ) } />
					<Rich label={ __( 'Welcome e-mail', 'openforms' ) } help={ __( 'The user name, and the link to log in or to choose a password, are added.', 'openforms' ) } placeholder={ words.mail_message } value={ part.mail_message } fields={ doc.fields } onChange={ ( mail_message ) => set( { mail_message }, 'mailm' ) } />
					<p className="of-muted">{ __( 'Who already has an account reads the same thank-you message as everybody and gets an e-mail that says so. For a login form on a page use [openforms_login].', 'openforms' ) }</p>
				</Fragment>
			) }
			{ ! fresh && <p className="of-muted">{ __( 'Address, password and role are never changed by a form. Who is not logged in changes nothing.', 'openforms' ) }</p> }
		</Fragment>
	);
}

export const accountSays = ( part, doc ) => ( part.mode === 'update' ? __( 'Changes the profile of who is logged in', 'openforms' ) : part.approve ? __( 'New account after your approval, as %s', 'openforms' ) : ( ( doc.settings || {} ).optin || {} ).enabled ? __( 'New account after the address is confirmed, as %s', 'openforms' ) : __( 'New account at once, as %s', 'openforms' ) ).replace( '%s', () => kit().roles[ part.role ] || part.role );

export function Post( { doc, part, set } ) {
	const types = kit().types;
	const type = types.find( ( t ) => t.name === part.type );
	const fields = inputs( doc ).filter( ( f ) => f.type !== 'password' );
	const taxonomies = Object.entries( ( type || {} ).taxonomies || {} );
	return (
		<Fragment>
			<div className="of-grid">
				<Select label={ __( 'Type of content', 'openforms' ) } value={ part.type } onChange={ ( v ) => set( { type: v, terms: [] } ) } options={ [ ...( type ? [] : [ { value: part.type, label: sprintf( __( '%s (not there)', 'openforms' ), part.type ) } ] ), ...types.map( ( t ) => ( { value: t.name, label: t.label } ) ) ] } />
				<Select label={ __( 'Author', 'openforms' ) } value={ part.author } onChange={ ( v ) => set( { author: Number( v ) } ) } options={ [ { value: 0, label: __( 'Who sent it, when logged in', 'openforms' ) }, ...kit().users.map( ( u ) => ( { value: u.id, label: u.name } ) ) ] } />
			</div>
			<Choice label={ __( 'Status', 'openforms' ) } value={ part.status } onChange={ ( status ) => set( { status } ) } options={ [
				{ value: 'pending', label: __( 'Waits for a review', 'openforms' ) },
				{ value: 'draft', label: __( 'Draft', 'openforms' ) },
				{ value: 'private', label: __( 'Private', 'openforms' ) },
				{ value: 'publish', label: __( 'Published', 'openforms' ) },
			] } />
			{ part.status === 'publish' && <Switch label={ __( 'Publish only after my approval', 'openforms' ) } help={ __( 'Without it, what anybody writes is on your site at once.', 'openforms' ) } checked={ part.approve } onChange={ ( approve ) => set( { approve } ) } /> }
			<Rich line label={ __( 'Title', 'openforms' ) } placeholder={ __( 'The name of the form', 'openforms' ) } value={ part.title } fields={ doc.fields } onChange={ ( title ) => set( { title }, 'title' ) } />
			<Rich label={ __( 'Content', 'openforms' ) } placeholder={ __( 'All the answers', 'openforms' ) } value={ part.content_html } fields={ doc.fields } onChange={ ( content_html ) => set( { content_html }, 'content' ) } />
			{ type && type.excerpt && <Rich line optional label={ __( 'Excerpt', 'openforms' ) } value={ part.excerpt } fields={ doc.fields } onChange={ ( excerpt ) => set( { excerpt }, 'excerpt' ) } /> }
			{ type && type.image && <FieldSelect label={ __( 'Featured image', 'openforms' ) } value={ part.image_field } fields={ ofType( doc, 'file' ) } onChange={ ( image_field ) => set( { image_field } ) } help={ __( 'The first picture of a field for files.', 'openforms' ) } /> }
			{ taxonomies.length > 0 && <Rows label={ __( 'Categories and tags', 'openforms' ) } rows={ part.terms } fields={ fields } add={ __( 'Add a category from an answer', 'openforms' ) } blank={ { field: '', taxonomy: taxonomies[ 0 ][ 0 ], create: false } } onChange={ ( terms ) => set( { terms } ) } to={ ( row, put ) => (
				<Fragment>
					<Select label={ __( 'Goes to', 'openforms' ) } value={ row.taxonomy } onChange={ ( taxonomy ) => put( { taxonomy } ) } options={ taxonomies.map( ( [ value, label ] ) => ( { value, label } ) ) } />
					<Switch label={ __( 'Make those that are not there', 'openforms' ) } checked={ row.create } onChange={ ( create ) => put( { create } ) } />
				</Fragment>
			) } /> }
			<Rows label={ __( 'Custom fields', 'openforms' ) } rows={ part.meta } fields={ fields } add={ __( 'Add a custom field', 'openforms' ) } blank={ { field: '', to: '' } } onChange={ ( meta, tag ) => set( { meta }, tag && 'meta' ) } to={ ( row, put ) => <Text label={ __( 'Name of the custom field', 'openforms' ) } dir="ltr" value={ row.to } onChange={ ( to ) => put( { to: to.replace( /[^A-Za-z0-9_-]/g, '_' ).replace( /^[^A-Za-z]+/, '' ) }, 'to' ) } /> } />
		</Fragment>
	);
}

export const postSays = ( part ) => {
	const type = kit().types.find( ( t ) => t.name === part.type );
	const how = { pending: __( '%s that waits for a review', 'openforms' ), draft: __( '%s as a draft', 'openforms' ), private: __( '%s only editors see', 'openforms' ), publish: part.approve ? __( '%s published after your approval', 'openforms' ) : __( '%s published at once', 'openforms' ) }[ part.status ];
	return sprintf( how, ( type || {} ).label || part.type );
};

export function Approval( { doc, part, set } ) {
	const words = kit().defaults.approval;
	return (
		<Fragment>
			<p>{ __( 'Each entry gets the buttons “Approve” and “Refuse”. Files, accounts and posts can wait for your yes.', 'openforms' ) }</p>
			{ ofType( doc, 'email' ).length > 1 && <FieldSelect label={ __( 'Write to', 'openforms' ) } value={ part.email_field } fields={ ofType( doc, 'email' ) } none={ __( 'The first address filled in', 'openforms' ) } onChange={ ( email_field ) => set( { email_field } ) } /> }
			{ [ [ 'yes', __( 'Write to the person when I approve', 'openforms' ) ], [ 'no', __( 'Write to the person when I refuse', 'openforms' ) ] ].map( ( [ k, label ] ) => (
				<div className="of-stack" key={ k }>
					<Switch label={ label } checked={ part[ 'mail_' + k ] } onChange={ ( v ) => set( { [ 'mail_' + k ]: v } ) } />
					{ part[ 'mail_' + k ] && (
						<Fragment>
							<Rich line label={ __( 'Subject', 'openforms' ) } placeholder={ words[ k + '_subject' ] } value={ part[ k + '_subject' ] } fields={ doc.fields } onChange={ ( v ) => set( { [ k + '_subject' ]: v }, k + 's' ) } />
							<Rich label={ __( 'Message', 'openforms' ) } placeholder={ words[ k + '_message' ] } value={ part[ k + '_message' ] } fields={ doc.fields } onChange={ ( v ) => set( { [ k + '_message' ]: v }, k + 'm' ) } />
						</Fragment>
					) }
				</div>
			) ) }
		</Fragment>
	);
}

export const approvalSays = ( part ) => ( part.mail_yes && part.mail_no ? __( 'You say yes or no, and the person reads it by e-mail', 'openforms' ) : part.mail_yes ? __( 'You say yes or no. A yes is sent by e-mail', 'openforms' ) : part.mail_no ? __( 'You say yes or no. A no is sent by e-mail', 'openforms' ) : __( 'You say yes or no', 'openforms' ) );
