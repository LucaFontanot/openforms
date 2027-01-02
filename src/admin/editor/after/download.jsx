// Files in exchange for the contact.
import { h, Fragment, useState, useRef, useEffect, __, _n, sprintf } from '../../wp';
import { boot, get } from '../../api';
import { errorText } from '../../hooks';
import { Button, Notice, Num, Switch, Text } from '../../ui';
import { uid } from '../model';
import { When } from '../conditions';
import { Rich } from '../mail/rich';
import { FieldSelect, kit, ofType } from './kit';
import { Waits } from './waits';

export const sizeText = ( bytes ) => ( ! bytes ? '' : bytes < 1048576 ? sprintf( __( '%s KB', 'liberonda-forms' ), Math.max( 1, Math.round( bytes / 1024 ) ) ) : sprintf( __( '%s MB', 'liberonda-forms' ), ( bytes / 1048576 ).toLocaleString( undefined, { maximumFractionDigits: 1 } ) ) );
const plainName = ( name ) => {
	const words = String( name || '' ).replace( /\.[a-z0-9]{1,5}$/i, '' ).replace( /[-_]+/g, ' ' ).trim();
	return words.charAt( 0 ).toLocaleUpperCase() + words.slice( 1 );
};

function fromLibrary( onPick ) {
	const frame = window.wp.media( { title: __( 'Choose the files to give', 'liberonda-forms' ), multiple: true, button: { text: __( 'Give these files', 'liberonda-forms' ) } } );
	frame.on( 'select', () => onPick( frame.state().get( 'selection' ).toJSON().map( ( m ) => ( { kind: 'media', ref: String( m.id ), file: m.filename || '', name: m.title || plainName( m.filename ), size: m.filesizeInBytes || 0, url: '' } ) ) ) );
	frame.open();
}

async function send( file ) {
	const body = new window.FormData();
	body.append( 'file', file );
	const done = await window.wp.apiFetch( { path: '/liberonda-forms/v1/admin/after/file', method: 'POST', body } );
	return { kind: 'private', ref: done.ref, file: done.file, size: done.size, name: plainName( done.file ), url: '' };
}

const KIND = () => ( { media: __( 'Media library', 'liberonda-forms' ), private: __( 'Private file', 'liberonda-forms' ), link: __( 'Outside link', 'liberonda-forms' ) } );

function File( { file, fields, update, remove } ) {
	const [ open, setOpen ] = useState( !! file.when );
	return (
		<li className="lbf-a-gift">
			<div className="lbf-a-gift__row">
				<Text label={ __( 'Name the person reads', 'liberonda-forms' ) } value={ file.name } onChange={ ( name ) => update( { name }, 'name' ) } />
				<Button small kind="ghost" icon="trash" onClick={ remove } aria-label={ sprintf( __( 'Remove the file %s', 'liberonda-forms' ), file.name ) } />
			</div>
			{ file.kind === 'link' && <Text label={ __( 'Address of the file', 'liberonda-forms' ) } type="url" dir="ltr" placeholder="https://" value={ file.url } onChange={ ( url ) => update( { url }, 'url' ) } /> }
			<p className="lbf-a-gift__about">
				{ [ KIND()[ file.kind ], file.file, sizeText( file.size ) ].filter( Boolean ).join( ', ' ) }
				{ ! open && <Button small kind="ghost" icon="logic" onClick={ () => setOpen( true ) }>{ __( 'Only for some answers', 'liberonda-forms' ) }</Button> }
			</p>
			{ file.kind !== 'link' && ! file.ref && <Notice tone="warn">{ __( 'This file did not come along from the other site. Remove it and choose it again.', 'liberonda-forms' ) }</Notice> }
			{ open && <When value={ file.when } fields={ fields } label={ __( 'Give this file when', 'liberonda-forms' ) } always={ __( 'Everybody gets this file.', 'liberonda-forms' ) } onChange={ ( when ) => update( { when } ) } /> }
		</li>
	);
}

// Whether the web server keeps the folder closed: asked when there is a private file or a PDF.
export function Closed( { answers } ) {
	const [ state, setState ] = useState( null );
	useEffect( () => {
		let here = true;
		get( '/after/vault' + ( answers ? '?of=answers' : '' ) ).then( ( out ) => here && setState( out ), () => {} );
		return () => {
			here = false;
		};
	}, [ answers ] );
	return state && state.exposed ? (
		<Notice tone="warn">
			<p>{ answers ? __( 'Your web server hands out the files people send to whoever knows their address. The addresses are long and secret, but it is better to close the folder. On nginx, add this line to the server block of the site and reload nginx:', 'liberonda-forms' ) : __( 'Your web server hands out files of the private folder to whoever knows their address. The address is long and secret, but it is better to close it. On nginx, add this line to the server block of the site and reload nginx:', 'liberonda-forms' ) }</p>
			<code dir="ltr">{ `location ^~ ${ state.folder } { deny all; }` }</code>
		</Notice>
	) : null;
}

export function Download( { doc, part, set, setTab, openOptin } ) {
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ over, setOver ] = useState( false );
	const input = useRef();
	const files = part.files;
	const latest = useRef( files );
	latest.current = files;
	const add = ( list ) => set( { files: [ ...latest.current, ...list.map( ( f ) => ( { id: uid( 'd' ), when: null, ...f } ) ) ].slice( 0, 20 ) } );
	const words = kit().defaults.download;
	const upload = async ( list ) => {
		setError( '' );
		setBusy( true );
		try {
			const done = [];
			for ( const file of list ) {
				if ( kit().max_file && file.size > kit().max_file ) {
					throw new Error( sprintf( __( '"%1$s" is larger than this server accepts (%2$s). Ask your hosting for more, make the file smaller, or give it as an outside link.', 'liberonda-forms' ), file.name, sizeText( kit().max_file ) ) );
				}
				done.push( await send( file ) );
			}
			add( done );
		} catch ( e ) {
			setError( errorText( e ) );
		} finally {
			setBusy( false );
		}
	};
	return (
		<Fragment>
			<div className={ `lbf-a-gifts${ over ? ' is-over' : '' }` } onDragOver={ ( e ) => {
				if ( [ ...e.dataTransfer.types ].includes( 'Files' ) ) {
					e.preventDefault();
					setOver( true );
				}
			} } onDragLeave={ () => setOver( false ) } onDrop={ ( e ) => {
				e.preventDefault();
				setOver( false );
				if ( kit().can_upload && e.dataTransfer.files.length ) {
					upload( [ ...e.dataTransfer.files ] );
				}
			} }>
				{ files.length > 0 && <ul>{ files.map( ( f ) => <File key={ f.id } file={ f } fields={ doc.fields } update={ ( patch, tag ) => set( { files: files.map( ( x ) => ( x.id === f.id ? { ...x, ...patch } : x ) ) }, tag && f.id + tag ) } remove={ () => set( { files: files.filter( ( x ) => x.id !== f.id ) } ) } /> ) }</ul> }
				{ ! files.length && <p>{ kit().can_upload ? __( 'Drop here what you give in exchange: a guide, a price list, a discount. Or choose it.', 'liberonda-forms' ) : __( 'Choose what you give in exchange.', 'liberonda-forms' ) }</p> }
				<div className="lbf-a-row">
					{ kit().can_upload && <Button small icon="upload" busy={ busy } onClick={ () => input.current.click() }>{ __( 'Upload a private file', 'liberonda-forms' ) }</Button> }
					{ window.wp.media && <Button small icon="image" onClick={ () => fromLibrary( add ) }>{ __( 'Media library', 'liberonda-forms' ) }</Button> }
					<Button small icon="link" onClick={ () => add( [ { kind: 'link', name: '', ref: '', file: '', size: 0, url: '' } ] ) }>{ __( 'Outside link', 'liberonda-forms' ) }</Button>
					<input ref={ input } type="file" multiple hidden onChange={ ( e ) => {
						upload( [ ...e.target.files ] );
						e.target.value = '';
					} } />
				</div>
				{ error && <Notice tone="fail">{ error }</Notice> }
			</div>
			<p className="lbf-a-muted">{ __( 'A private file has no public address: only the link of each person opens it. A file of the media library can also be found by its own address.', 'liberonda-forms' ) }</p>
			{ files.some( ( f ) => f.kind === 'private' ) && boot().can.manage_settings && <Closed /> }
			<div className="lbf-a-after__pair">
				<Switch label={ __( 'Show it on the thank-you screen', 'liberonda-forms' ) } checked={ part.on_screen } onChange={ ( on_screen ) => set( { on_screen } ) } />
				<Switch label={ __( 'Send it by e-mail', 'liberonda-forms' ) } checked={ part.by_mail } onChange={ ( by_mail ) => set( { by_mail } ) } />
			</div>
			<Waits value={ part.wait } onChange={ ( wait ) => set( { wait } ) } doc={ doc } openOptin={ openOptin || ( () => setTab( 'messages' ) ) } label={ __( 'When does the person get it?', 'liberonda-forms' ) } />
			<div className="lbf-a-grid">
				<Num label={ __( 'Days the link works', 'liberonda-forms' ) } help={ __( '0 for no end.', 'liberonda-forms' ) } min="0" max="3650" value={ part.days } onChange={ ( days ) => set( { days }, 'days' ) } />
				<Num label={ __( 'Downloads of each file', 'liberonda-forms' ) } help={ __( '0 for no limit.', 'liberonda-forms' ) } min="0" max="1000" value={ part.limit } onChange={ ( limit ) => set( { limit }, 'limit' ) } />
			</div>
			{ part.on_screen && (
				<div className="lbf-a-grid">
					<Text label={ __( 'Title on the screen', 'liberonda-forms' ) } placeholder={ words.title } value={ part.title } onChange={ ( title ) => set( { title }, 'title' ) } />
					<Text label={ __( 'Words on the button', 'liberonda-forms' ) } placeholder={ words.button } value={ part.button } onChange={ ( button ) => set( { button }, 'button' ) } />
				</div>
			) }
			{ part.wait !== 'none' && part.on_screen && <Rich label={ __( 'What the screen says while the person waits', 'liberonda-forms' ) } placeholder={ words[ 'wait_' + part.wait ] } value={ part.wait_message } fields={ doc.fields } onChange={ ( wait_message ) => set( { wait_message }, 'waitm' ) } /> }
			{ part.by_mail && (
				<Fragment>
					{ ofType( doc, 'email' ).length > 1 && <FieldSelect label={ __( 'Send it to', 'liberonda-forms' ) } value={ part.email_field } fields={ ofType( doc, 'email' ) } none={ __( 'The first address filled in', 'liberonda-forms' ) } onChange={ ( email_field ) => set( { email_field } ) } /> }
					<Rich line label={ __( 'Subject of the e-mail', 'liberonda-forms' ) } placeholder={ words.subject } value={ part.subject } fields={ doc.fields } onChange={ ( subject ) => set( { subject }, 'subject' ) } />
					<Rich label={ __( 'E-mail', 'liberonda-forms' ) } help={ __( 'The links go where you put “Files to download”, or at the end.', 'liberonda-forms' ) } placeholder={ words.mail_message } value={ part.mail_message } fields={ doc.fields } onChange={ ( mail_message ) => set( { mail_message }, 'mailm' ) } />
				</Fragment>
			) }
		</Fragment>
	);
}

// Whether what the server said of the files is no longer true of what is on the screen.
export const downloadMended = ( part, message ) => {
	if ( message.endsWith( __( 'choose the file to give.', 'liberonda-forms' ) ) ) {
		return part.files.length > 0;
	}
	if ( message.endsWith( __( 'write the address of the file.', 'liberonda-forms' ) ) ) {
		return part.files.every( ( f ) => f.kind !== 'link' || f.url );
	}
	const gone = sprintf( __( 'the file "%s" is not there any more. Choose it again, or remove it.', 'liberonda-forms' ), '\n' ).split( '\n' );
	return message.includes( gone[ 0 ] ) && message.endsWith( gone[ 1 ] ) && ! part.files.some( ( f ) => message.endsWith( gone[ 0 ] + ( f.name || f.file ) + gone[ 1 ] ) );
};

export const downloadSays = ( part ) => {
	const names = part.files.map( ( f ) => f.name || f.file ).filter( Boolean );
	if ( ! part.files.length ) {
		return __( 'No file yet', 'liberonda-forms' );
	}
	const what = names.length === 1 ? names[ 0 ] : sprintf( _n( '%d file', '%d files', part.files.length, 'liberonda-forms' ), part.files.length );
	const how = part.on_screen && part.by_mail ? __( '%s, on the screen and by e-mail', 'liberonda-forms' ) : part.by_mail ? __( '%s, by e-mail', 'liberonda-forms' ) : __( '%s, on the screen', 'liberonda-forms' );
	const later = { confirmed: __( '%s, after the address is confirmed', 'liberonda-forms' ), approved: __( '%s, after your approval', 'liberonda-forms' ) }[ part.wait ];
	return later ? sprintf( later, sprintf( how, what ) ) : sprintf( how, what );
};
