// Accounts, posts and approval.
import { h, Fragment, __, sprintf } from '../../wp';
import { Button, Choice, Notice, Select, Switch, Text } from '../../ui';
import { Rich } from '../mail/rich';
import { FieldSelect, inputs, kit, ofType } from './kit';

// Rows of "this answer goes there".
function Rows( { label, help, rows, onChange, fields, add, blank, to } ) {
	const put = ( i, patch, tag ) => onChange( rows.map( ( r, j ) => ( j === i ? { ...r, ...patch } : r ) ), tag );
	return (
		<fieldset className="lbf-a-pairs">
			<legend>{ label }</legend>
			{ help && <p className="lbf-a-field__help">{ help }</p> }
			{ rows.map( ( row, i ) => (
				<div className="lbf-a-pairs__row" key={ i }>
					<FieldSelect label={ __( 'Answer', 'liberonda-forms' ) } value={ row.field } fields={ fields } none={ __( 'Choose a field', 'liberonda-forms' ) } onChange={ ( field ) => put( i, { field } ) } />
					{ to( row, ( patch, tag ) => put( i, patch, tag ) ) }
					<Button small kind="ghost" icon="trash" aria-label={ __( 'Remove this row', 'liberonda-forms' ) } onClick={ () => onChange( rows.filter( ( r, j ) => j !== i ) ) } />
				</div>
			) ) }
			<div><Button small icon="plus" onClick={ () => onChange( [ ...rows, blank ] ) }>{ add }</Button></div>
		</fieldset>
	);
}

const DETAILS = () => ( { first_name: __( 'First name', 'liberonda-forms' ), last_name: __( 'Last name', 'liberonda-forms' ), display_name: __( 'Name shown', 'liberonda-forms' ), nickname: __( 'Nickname', 'liberonda-forms' ), description: __( 'About the person', 'liberonda-forms' ), user_url: __( 'Website', 'liberonda-forms' ) } );

function Detail( { row, put } ) {
	const known = DETAILS();
	const own = ! ( row.to in known );
	return (
		<Fragment>
			<Select label={ __( 'Goes to', 'liberonda-forms' ) } value={ own ? '*' : row.to } onChange={ ( v ) => put( { to: v === '*' ? '' : v } ) } options={ [ ...Object.entries( known ).map( ( [ value, label ] ) => ( { value, label } ) ), { value: '*', label: __( 'A detail of my own', 'liberonda-forms' ) } ] } />
			{ own && <Text label={ __( 'Its name', 'liberonda-forms' ) } dir="ltr" placeholder="company" value={ row.to } onChange={ ( to ) => put( { to: to.replace( /[^A-Za-z0-9_-]/g, '_' ).replace( /^[^A-Za-z]+/, '' ) }, 'to' ) } /> }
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
	const confirm = <Button small onClick={ openOptin }>{ __( 'Ask to confirm the address', 'liberonda-forms' ) }</Button>;
	return (
		<Fragment>
			{ ! kit().accounts && <Notice tone="warn">{ __( 'You cannot create users on this site, so you can look at this but not change it.', 'liberonda-forms' ) }</Notice> }
			<Choice label={ __( 'What the form does', 'liberonda-forms' ) } value={ part.mode } onChange={ ( mode ) => set( { mode } ) } options={ [ { value: 'register', label: __( 'Makes a new account', 'liberonda-forms' ) }, { value: 'update', label: __( 'Changes the profile of who is logged in', 'liberonda-forms' ) } ] } />
			{ fresh && (
				<Fragment>
					{ ! ofType( doc, 'email' ).length && <Notice tone="warn">{ __( 'Add an e-mail field to the form first.', 'liberonda-forms' ) }</Notice> }
					<div className="lbf-a-grid">
						<Select label={ __( 'Role of the new account', 'liberonda-forms' ) } help={ __( 'Only roles that cannot change the site or what others wrote.', 'liberonda-forms' ) } value={ part.role } onChange={ ( role ) => set( { role } ) } options={ [ ...( part.role in roles ? [] : [ { value: part.role, label: part.role } ] ), ...Object.entries( roles ).map( ( [ value, label ] ) => ( { value, label } ) ) ] } />
						<FieldSelect label={ __( 'E-mail address', 'liberonda-forms' ) } value={ part.email_field } fields={ ofType( doc, 'email' ) } none={ __( 'The first address filled in', 'liberonda-forms' ) } onChange={ ( email_field ) => set( { email_field } ) } />
						<FieldSelect label={ __( 'User name', 'liberonda-forms' ) } value={ part.username_field } fields={ ofType( doc, 'username', 'text' ) } none={ __( 'Made from the address', 'liberonda-forms' ) } onChange={ ( username_field ) => set( { username_field } ) } />
						<FieldSelect label={ __( 'Password', 'liberonda-forms' ) } value={ part.password_field } fields={ passwords } none={ __( 'Chosen through a link by e-mail', 'liberonda-forms' ) } onChange={ ( password_field ) => set( { password_field } ) } />
					</div>
					{ asks && <Notice>{ __( 'The form asks people to confirm their address, so the account is made only after that.', 'liberonda-forms' ) }</Notice> }
					{ part.password_field && later && <Notice>{ __( 'The password typed in the form is never kept while the account waits: the person gets a link to choose one.', 'liberonda-forms' ) }</Notice> }
					{ part.password_field && ! later && <Choice label={ __( 'Password of the new account', 'liberonda-forms' ) } value={ part.typed_password ? 'typed' : 'link' } onChange={ ( v ) => set( { typed_password: v === 'typed' } ) } options={ [ { value: 'link', label: __( 'Chosen through a link by e-mail', 'liberonda-forms' ) }, { value: 'typed', label: __( 'The one typed in the form', 'liberonda-forms' ) } ] } /> }
					{ part.password_field && ! later && ( part.typed_password
						? <Notice tone="warn" action={ confirm }>{ __( 'Nobody checks that the address belongs to who types it: a stranger could make an account with the address of somebody else and know its password.', 'liberonda-forms' ) }</Notice>
						: <p className="lbf-a-muted">{ __( 'The password typed in the form is not used. You can take that field away.', 'liberonda-forms' ) }</p> ) }
				</Fragment>
			) }
			<Rows label={ __( 'Details of the profile', 'liberonda-forms' ) } rows={ part.map } fields={ fields } add={ __( 'Add a detail', 'liberonda-forms' ) } blank={ { field: '', to: 'first_name' } } onChange={ ( map, tag ) => set( { map }, tag && 'map' ) } to={ ( row, put ) => <Detail row={ row } put={ put } /> } />
			{ fresh && (
				<Fragment>
					<Switch label={ __( 'I approve each account', 'liberonda-forms' ) } help={ __( 'Nothing is made until you press “Approve” on the entry.', 'liberonda-forms' ) } checked={ part.approve } onChange={ ( approve ) => set( { approve } ) } />
					{ ! later && <Switch label={ __( 'Log the person in at once', 'liberonda-forms' ) } help={ __( 'Only for an account just made, never for an address that had one.', 'liberonda-forms' ) } checked={ part.login } onChange={ ( login ) => set( { login } ) } /> }
					{ ! later && part.login && <Notice tone="warn" action={ confirm }>{ __( 'Who is logged in learns that the address was new, and who is not learns that it has an account here. It also lets a stranger in with the address of somebody else.', 'liberonda-forms' ) }</Notice> }
					<Switch label={ __( 'Tell the administrator', 'liberonda-forms' ) } help={ __( 'The usual e-mail of WordPress about a new user.', 'liberonda-forms' ) } checked={ part.tell } onChange={ ( tell ) => set( { tell } ) } />
					<Rich line label={ __( 'Subject of the welcome e-mail', 'liberonda-forms' ) } placeholder={ words.subject } value={ part.subject } fields={ doc.fields } onChange={ ( subject ) => set( { subject }, 'subject' ) } />
					<Rich label={ __( 'Welcome e-mail', 'liberonda-forms' ) } help={ __( 'The user name, and the link to log in or to choose a password, are added.', 'liberonda-forms' ) } placeholder={ words.mail_message } value={ part.mail_message } fields={ doc.fields } onChange={ ( mail_message ) => set( { mail_message }, 'mailm' ) } />
					<p className="lbf-a-muted">{ __( 'Who already has an account reads the same thank-you message as everybody and gets an e-mail that says so. For a login form on a page use [liberonda_forms_login].', 'liberonda-forms' ) }</p>
				</Fragment>
			) }
			{ ! fresh && <p className="lbf-a-muted">{ __( 'Address, password and role are never changed by a form. Who is not logged in changes nothing.', 'liberonda-forms' ) }</p> }
		</Fragment>
	);
}

export const accountSays = ( part, doc ) => ( part.mode === 'update' ? __( 'Changes the profile of who is logged in', 'liberonda-forms' ) : part.approve ? __( 'New account after your approval, as %s', 'liberonda-forms' ) : ( ( doc.settings || {} ).optin || {} ).enabled ? __( 'New account after the address is confirmed, as %s', 'liberonda-forms' ) : __( 'New account at once, as %s', 'liberonda-forms' ) ).replace( '%s', () => kit().roles[ part.role ] || part.role );

export function Post( { doc, part, set } ) {
	const types = kit().types;
	const type = types.find( ( t ) => t.name === part.type );
	const fields = inputs( doc ).filter( ( f ) => f.type !== 'password' );
	const taxonomies = Object.entries( ( type || {} ).taxonomies || {} );
	return (
		<Fragment>
			<div className="lbf-a-grid">
				<Select label={ __( 'Type of content', 'liberonda-forms' ) } value={ part.type } onChange={ ( v ) => set( { type: v, terms: [] } ) } options={ [ ...( type ? [] : [ { value: part.type, label: sprintf( __( '%s (not there)', 'liberonda-forms' ), part.type ) } ] ), ...types.map( ( t ) => ( { value: t.name, label: t.label } ) ) ] } />
				<Select label={ __( 'Author', 'liberonda-forms' ) } value={ part.author } onChange={ ( v ) => set( { author: Number( v ) } ) } options={ [ { value: 0, label: __( 'Who sent it, when logged in', 'liberonda-forms' ) }, ...kit().users.map( ( u ) => ( { value: u.id, label: u.name } ) ) ] } />
			</div>
			<Choice label={ __( 'Status', 'liberonda-forms' ) } value={ part.status } onChange={ ( status ) => set( { status } ) } options={ [
				{ value: 'pending', label: __( 'Waits for a review', 'liberonda-forms' ) },
				{ value: 'draft', label: __( 'Draft', 'liberonda-forms' ) },
				{ value: 'private', label: __( 'Private', 'liberonda-forms' ) },
				{ value: 'publish', label: __( 'Published', 'liberonda-forms' ) },
			] } />
			{ part.status === 'publish' && <Switch label={ __( 'Publish only after my approval', 'liberonda-forms' ) } help={ __( 'Without it, what anybody writes is on your site at once.', 'liberonda-forms' ) } checked={ part.approve } onChange={ ( approve ) => set( { approve } ) } /> }
			<Rich line label={ __( 'Title', 'liberonda-forms' ) } placeholder={ __( 'The name of the form', 'liberonda-forms' ) } value={ part.title } fields={ doc.fields } onChange={ ( title ) => set( { title }, 'title' ) } />
			<Rich label={ __( 'Content', 'liberonda-forms' ) } placeholder={ __( 'All the answers', 'liberonda-forms' ) } value={ part.content_html } fields={ doc.fields } onChange={ ( content_html ) => set( { content_html }, 'content' ) } />
			{ type && type.excerpt && <Rich line optional label={ __( 'Excerpt', 'liberonda-forms' ) } value={ part.excerpt } fields={ doc.fields } onChange={ ( excerpt ) => set( { excerpt }, 'excerpt' ) } /> }
			{ type && type.image && <FieldSelect label={ __( 'Featured image', 'liberonda-forms' ) } value={ part.image_field } fields={ ofType( doc, 'file' ) } onChange={ ( image_field ) => set( { image_field } ) } help={ __( 'The first picture of a field for files.', 'liberonda-forms' ) } /> }
			{ taxonomies.length > 0 && <Rows label={ __( 'Categories and tags', 'liberonda-forms' ) } rows={ part.terms } fields={ fields } add={ __( 'Add a category from an answer', 'liberonda-forms' ) } blank={ { field: '', taxonomy: taxonomies[ 0 ][ 0 ], create: false } } onChange={ ( terms ) => set( { terms } ) } to={ ( row, put ) => (
				<Fragment>
					<Select label={ __( 'Goes to', 'liberonda-forms' ) } value={ row.taxonomy } onChange={ ( taxonomy ) => put( { taxonomy } ) } options={ taxonomies.map( ( [ value, label ] ) => ( { value, label } ) ) } />
					<Switch label={ __( 'Make those that are not there', 'liberonda-forms' ) } checked={ row.create } onChange={ ( create ) => put( { create } ) } />
				</Fragment>
			) } /> }
			<Rows label={ __( 'Custom fields', 'liberonda-forms' ) } rows={ part.meta } fields={ fields } add={ __( 'Add a custom field', 'liberonda-forms' ) } blank={ { field: '', to: '' } } onChange={ ( meta, tag ) => set( { meta }, tag && 'meta' ) } to={ ( row, put ) => <Text label={ __( 'Name of the custom field', 'liberonda-forms' ) } dir="ltr" value={ row.to } onChange={ ( to ) => put( { to: to.replace( /[^A-Za-z0-9_-]/g, '_' ).replace( /^[^A-Za-z]+/, '' ) }, 'to' ) } /> } />
		</Fragment>
	);
}

export const postSays = ( part ) => {
	const type = kit().types.find( ( t ) => t.name === part.type );
	const how = { pending: __( '%s that waits for a review', 'liberonda-forms' ), draft: __( '%s as a draft', 'liberonda-forms' ), private: __( '%s only editors see', 'liberonda-forms' ), publish: part.approve ? __( '%s published after your approval', 'liberonda-forms' ) : __( '%s published at once', 'liberonda-forms' ) }[ part.status ];
	return sprintf( how, ( type || {} ).label || part.type );
};

export function Approval( { doc, part, set } ) {
	const words = kit().defaults.approval;
	return (
		<Fragment>
			<p>{ __( 'Each entry gets the buttons “Approve” and “Refuse”. Files, accounts and posts can wait for your yes.', 'liberonda-forms' ) }</p>
			{ ofType( doc, 'email' ).length > 1 && <FieldSelect label={ __( 'Write to', 'liberonda-forms' ) } value={ part.email_field } fields={ ofType( doc, 'email' ) } none={ __( 'The first address filled in', 'liberonda-forms' ) } onChange={ ( email_field ) => set( { email_field } ) } /> }
			{ [ [ 'yes', __( 'Write to the person when I approve', 'liberonda-forms' ) ], [ 'no', __( 'Write to the person when I refuse', 'liberonda-forms' ) ] ].map( ( [ k, label ] ) => (
				<div className="lbf-a-stack" key={ k }>
					<Switch label={ label } checked={ part[ 'mail_' + k ] } onChange={ ( v ) => set( { [ 'mail_' + k ]: v } ) } />
					{ part[ 'mail_' + k ] && (
						<Fragment>
							<Rich line label={ __( 'Subject', 'liberonda-forms' ) } placeholder={ words[ k + '_subject' ] } value={ part[ k + '_subject' ] } fields={ doc.fields } onChange={ ( v ) => set( { [ k + '_subject' ]: v }, k + 's' ) } />
							<Rich label={ __( 'Message', 'liberonda-forms' ) } placeholder={ words[ k + '_message' ] } value={ part[ k + '_message' ] } fields={ doc.fields } onChange={ ( v ) => set( { [ k + '_message' ]: v }, k + 'm' ) } />
						</Fragment>
					) }
				</div>
			) ) }
		</Fragment>
	);
}

export const approvalSays = ( part ) => ( part.mail_yes && part.mail_no ? __( 'You say yes or no, and the person reads it by e-mail', 'liberonda-forms' ) : part.mail_yes ? __( 'You say yes or no. A yes is sent by e-mail', 'liberonda-forms' ) : part.mail_no ? __( 'You say yes or no. A no is sent by e-mail', 'liberonda-forms' ) : __( 'You say yes or no', 'liberonda-forms' ) );
