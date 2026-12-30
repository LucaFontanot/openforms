import { h, Fragment, useState, __, sprintf, speak } from '../wp';
import { boot } from '../api';
import { Section, Button, Text, Select, Switch, Check, Choice, Notice, Area } from '../ui';
import { fieldType, fieldLabel, uid } from './model';
import { When } from './conditions';
import { TagText, messagePage } from './tags';
import { sentence } from './rules';
import { CopySettings } from './copy';

const list = ( text ) => text.split( /[,;\n]/ ).map( ( v ) => v.trim() ).filter( Boolean );

// Addresses separated by commas; the text is kept as typed until the field is left.
function Addresses( { label, help, value, onChange, extra } ) {
	const [ typed, setTyped ] = useState( null );
	return (
		<div>
			<Text label={ label } help={ help } value={ typed === null ? ( value || [] ).join( ', ' ) : typed } onChange={ ( v ) => {
				setTyped( v );
				onChange( list( v ) );
			} } onBlur={ () => setTyped( null ) } />
			{ extra }
		</div>
	);
}

function Notification( { item, doc, update, remove, open, index } ) {
	const [ preview, setPreview ] = useState( false );
	const fields = doc.fields;
	const emails = fields.filter( ( f ) => f.type === 'email' );
	const routes = item.routes || [];
	const [ unfolded, setUnfolded ] = useState( open );
	const to = item.to || [];
	const setRoute = ( i, patch ) => update( { routes: routes.map( ( r, n ) => ( n === i ? { ...r, ...patch } : r ) ) }, 'route' + i );
	const addTo = ( v ) => v && ! to.includes( v ) && update( { to: [ ...to, v ] } );
	const nobody = item.enabled && ! to.length && ! routes.some( ( r ) => r.to );

	return (
		<details className="of-section of-message" open={ unfolded } onToggle={ ( e ) => setUnfolded( e.target.open ) }>
			<summary>
				<span className="of-message__name">{ item.name || sprintf( __( 'E-mail %d', 'openforms' ), index + 1 ) }</span>
				<span className="of-message__sum">{ ! item.enabled ? __( 'Off', 'openforms' ) : nobody ? __( 'No recipient yet', 'openforms' ) : sprintf( __( 'To %s', 'openforms' ), [ ...to, ...routes.map( ( r ) => r.to ) ].filter( Boolean ).join( ', ' ) ) }</span>
			</summary>
			<div className="of-stack">
				<Switch label={ __( 'Send this e-mail', 'openforms' ) } checked={ item.enabled } onChange={ ( v ) => update( { enabled: v } ) } />
				<Text label={ __( 'Name for you', 'openforms' ) } value={ item.name } onChange={ ( v ) => update( { name: v }, 'name' ) } />
				{ nobody && <Notice tone="warn">{ __( 'Add at least one recipient, or this e-mail is never sent.', 'openforms' ) }</Notice> }
				<Addresses
					label={ __( 'Send to', 'openforms' ) }
					help={ __( 'One or more addresses, separated by commas. {site:email} is the address of the site.', 'openforms' ) }
					value={ to }
					onChange={ ( v ) => update( { to: v }, 'to' ) }
					extra={ emails.length > 0 && (
						<div className="of-row of-chips">
							{ emails.map( ( f ) => <button key={ f.id } type="button" onClick={ () => addTo( `{field:${ f.key }}` ) }>{ sprintf( __( 'Add the person who fills in “%s”', 'openforms' ), fieldLabel( f ) ) }</button> ) }
						</div>
					) }
				/>
				<fieldset className="of-routes">
					<legend>{ __( 'Also send to, depending on the answers', 'openforms' ) }</legend>
					{ routes.map( ( r, i ) => (
						<div key={ i } className="of-routes__one">
							<div className="of-row">
								<Text label={ __( 'Address', 'openforms' ) } type="email" value={ r.to } onChange={ ( v ) => setRoute( i, { to: v } ) } />
								<Button small kind="ghost" icon="trash" onClick={ () => update( { routes: routes.filter( ( x, n ) => n !== i ) } ) } aria-label={ sprintf( __( 'Remove extra address %d', 'openforms' ), i + 1 ) } />
							</div>
							<When value={ r.when } fields={ fields } label={ __( 'Also send here when', 'openforms' ) } always={ __( 'Always sent to this address too.', 'openforms' ) } onChange={ ( when ) => setRoute( i, { when } ) } />
						</div>
					) ) }
					<Button small icon="plus" onClick={ () => update( { routes: [ ...routes, { to: '', when: null } ] } ) }>{ __( 'Add an address', 'openforms' ) }</Button>
				</fieldset>
				<Select label={ __( 'Replies go to', 'openforms' ) } help={ __( 'When you press Reply, the message goes to this address.', 'openforms' ) } value={ item.reply_to } onChange={ ( v ) => update( { reply_to: v } ) } options={ [ { value: '', label: __( 'The site', 'openforms' ) }, ...emails.map( ( f ) => ( { value: f.key, label: sprintf( __( 'The person who fills in “%s”', 'openforms' ), fieldLabel( f ) ) } ) ) ] } />
				<TagText label={ __( 'Subject', 'openforms' ) } value={ item.subject } fields={ fields } onChange={ ( v ) => update( { subject: v }, 'subject' ) } />
				<TagText label={ __( 'Message', 'openforms' ) } multiline value={ item.message } fields={ fields } onChange={ ( v ) => update( { message: v }, 'message' ) } />
				<div>
					<Button small icon="preview" aria-expanded={ preview } onClick={ () => setPreview( ! preview ) }>{ preview ? __( 'Hide the example', 'openforms' ) : __( 'See an example', 'openforms' ) }</Button>
					{ preview && <iframe className="of-mailframe" sandbox="" title={ __( 'Example of the e-mail', 'openforms' ) } srcDoc={ messagePage( item.subject, item.message, fields, doc.title ) } /> }
				</div>
				<When value={ item.when } fields={ fields } label={ __( 'Send this e-mail only when', 'openforms' ) } always={ __( 'Sent for every entry.', 'openforms' ) } onChange={ ( when ) => update( { when } ) } />
				<details className="of-more">
					<summary>{ __( 'Copies', 'openforms' ) }</summary>
					<div className="of-stack">
						<Addresses label={ __( 'Copy to (CC)', 'openforms' ) } value={ item.cc } onChange={ ( v ) => update( { cc: v }, 'cc' ) } />
						<Addresses label={ __( 'Hidden copy to (BCC)', 'openforms' ) } value={ item.bcc } onChange={ ( v ) => update( { bcc: v }, 'bcc' ) } />
					</div>
				</details>
				<div><Button small kind="ghost" icon="trash" onClick={ remove }>{ __( 'Delete this e-mail', 'openforms' ) }</Button></div>
			</div>
		</details>
	);
}

function Confirmation( { item, index, last, total, doc, update, remove, move } ) {
	const types = [
		{ value: 'message', label: __( 'Show a message', 'openforms' ) },
		{ value: 'page', label: __( 'Go to a page', 'openforms' ) },
		{ value: 'url', label: __( 'Go to an address', 'openforms' ) },
	];
	return (
		<div className="of-confirm" role="group" aria-label={ sprintf( __( 'Confirmation %d', 'openforms' ), index + 1 ) }>
			{ total > 1 && (
				<p className="of-confirm__title">
					<strong>{ last ? __( 'In every other case', 'openforms' ) : sprintf( __( 'Case %d', 'openforms' ), index + 1 ) }</strong>
					{ ! last && item.when && <span> { sentence( item.when, doc.fields ) }</span> }
				</p>
			) }
			<Choice label={ __( 'After sending', 'openforms' ) } value={ item.type } onChange={ ( v ) => update( { type: v } ) } options={ types } />
			{ item.type === 'message' && <TagText label={ __( 'Thank-you message', 'openforms' ) } multiline rows={ 3 } value={ item.message } fields={ doc.fields } onChange={ ( v ) => update( { message: v }, 'msg' ) } /> }
			{ item.type === 'page' && <Select label={ __( 'Page', 'openforms' ) } value={ item.page_id } onChange={ ( v ) => update( { page_id: Number( v ) } ) } options={ [ { value: 0, label: __( 'Choose a page', 'openforms' ) }, ...( boot().pages || [] ).map( ( p ) => ( { value: p.id, label: p.title } ) ) ] } /> }
			{ item.type === 'url' && <Text label={ __( 'Address', 'openforms' ) } type="url" placeholder="https://" value={ item.url } onChange={ ( v ) => update( { url: v }, 'url' ) } /> }
			{ ! last && (
				<Fragment>
					<When value={ item.when } fields={ doc.fields } label={ __( 'Use this one when', 'openforms' ) } always={ __( 'Without a condition, this one always wins.', 'openforms' ) } onChange={ ( when ) => update( { when } ) } />
					<div className="of-row">
						<Button small kind="ghost" icon="up" aria-disabled={ index === 0 } onClick={ () => move( index - 1 ) } aria-label={ __( 'Move this case up', 'openforms' ) } />
						<Button small kind="ghost" icon="down" aria-disabled={ index >= total - 2 } onClick={ () => move( index + 1 ) } aria-label={ __( 'Move this case down', 'openforms' ) } />
						<Button small kind="ghost" icon="trash" onClick={ remove }>{ __( 'Remove', 'openforms' ) }</Button>
					</div>
				</Fragment>
			) }
		</div>
	);
}

export function Messages( { doc, change } ) {
	const notes = doc.notifications;
	const confirms = doc.confirmations;
	const [ added, setAdded ] = useState( '' );
	const setList = ( key, next, tag ) => change( { ...doc, [ key ]: next }, tag );
	const patch = ( key, id ) => ( data, tag ) => setList( key, doc[ key ].map( ( x ) => ( x.id === id ? { ...x, ...data } : x ) ), tag && id + tag );

	const addNotification = () => {
		const id = uid( 'n' );
		setList( 'notifications', [ ...notes, { id, name: __( 'New e-mail', 'openforms' ), enabled: true, to: [ '{site:email}' ], routes: [], cc: [], bcc: [], reply_to: '', subject: __( 'New entry: {form:title}', 'openforms' ), message: '{all_fields}', when: null } ] );
		setAdded( id );
		speak( __( 'E-mail added', 'openforms' ) );
	};

	return (
		<div className="of-page of-messages">
			<div className="of-section__head of-messages__head">
				<div>
					<h2>{ __( 'E-mails', 'openforms' ) }</h2>
					<p>{ __( 'Who gets an e-mail when the form is sent. Entries are saved even if an e-mail fails.', 'openforms' ) }</p>
				</div>
				<Button icon="plus" onClick={ addNotification }>{ __( 'Add an e-mail', 'openforms' ) }</Button>
			</div>
			{ ! notes.length && <Notice tone="warn">{ __( 'No e-mail is sent for this form. Entries are still saved in the list.', 'openforms' ) }</Notice> }
			{ notes.map( ( n, i ) => <Notification key={ n.id } index={ i } item={ n } doc={ doc } open={ n.id === added || notes.length === 1 } update={ patch( 'notifications', n.id ) } remove={ () => setList( 'notifications', notes.filter( ( x ) => x.id !== n.id ) ) } /> ) }

			<Section title={ __( 'What the visitor sees after sending', 'openforms' ) }>
				<div className="of-stack">
					{ confirms.map( ( c, i ) => (
						<Confirmation
							key={ c.id }
							item={ c }
							index={ i }
							total={ confirms.length }
							last={ i === confirms.length - 1 }
							doc={ doc }
							update={ patch( 'confirmations', c.id ) }
							remove={ () => setList( 'confirmations', confirms.filter( ( x ) => x.id !== c.id ) ) }
							move={ ( to ) => {
								if ( to < 0 || to >= confirms.length - 1 ) {
									return;
								}
								const next = confirms.slice();
								next.splice( to, 0, next.splice( i, 1 )[ 0 ] );
								setList( 'confirmations', next );
							} }
						/>
					) ) }
					<div><Button small icon="plus" onClick={ () => setList( 'confirmations', [ { id: uid( 'c' ), type: 'message', message: __( 'Thank you.', 'openforms' ), page_id: 0, url: '', when: { match: 'all', rules: [ { field: '', part: '', op: 'is', value: '' } ] } }, ...confirms ] ) }>{ __( 'A different one for some answers', 'openforms' ) }</Button></div>
				</div>
			</Section>

			<CopySettings doc={ doc } change={ change } />
		</div>
	);
}
