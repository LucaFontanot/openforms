// One e-mail: what it says, who gets it, how it looks, when it leaves.
import { h, Fragment, useState, __, _n, sprintf, speak } from '../../wp';
import { Button, Choice, Confirm, Notice, Switch, Tabs, Text } from '../../ui';
import { TagText } from '../tags';
import { Rich } from './rich';
import { BlockList } from './blocks';
import { LookControls, resolve } from './look';
import { WhoGetsIt, WhenItLeaves } from './options';
import { kit, toBlocks, hasLook, whole, EMPTY_LOOK } from './helpers';

// What fits beside the subject in most lists of messages.
const PREVIEW = 90;

const solid = ( color ) => ( /^#[0-9a-f]{6}$/i.test( color || '' ) ? color : '' );

export const formLook = ( doc ) => ( { theme: '', accent: '', background: '', card: '', text: '', font: '', button: '', width: 0, logo: 0, logo_width: 0, footer: '', address: '', form_colors: false, ...( doc.settings || {} ).mail } );

// The look of the form as it is drawn: with its own colours when the owner wants them.
const drawn = ( doc ) => {
	const look = formLook( doc );
	const design = doc.design || {};
	const accent = solid( design.button_background ) || solid( design.accent );
	return look.form_colors && accent ? { ...look, accent } : look;
};

function Body( { item, doc, update } ) {
	const look = resolve( kit().brand, drawn( doc ), item.look );
	const toDesigner = () => update( { format: 'blocks', blocks: item.blocks.length ? item.blocks : toBlocks( item.message, doc.fields ) } );
	return (
		<Fragment>
			<Choice label={ __( 'How you write it', 'openforms' ) } value={ item.format } help={ item.format === 'text' && item.blocks.length > 0 ? __( 'Your blocks are kept: you find them again in the designer.', 'openforms' ) : '' } onChange={ ( v ) => ( v === 'blocks' ? toDesigner() : update( { format: 'text', message: item.message || '{all_fields}' } ) ) } options={ [ { value: 'blocks', label: __( 'Designer', 'openforms' ) }, { value: 'text', label: __( 'Text or HTML', 'openforms' ) } ] } />
			{ item.format === 'blocks' ? (
				<BlockList label={ __( 'Message', 'openforms' ) } blocks={ item.blocks } fields={ doc.fields } look={ look } onChange={ ( blocks, tag ) => update( { blocks }, tag ) } />
			) : <TagText label={ __( 'Message', 'openforms' ) } multiline rows={ 12 } value={ item.message } fields={ doc.fields } onChange={ ( v ) => update( { message: v }, 'message' ) } /> }
		</Fragment>
	);
}

export function MailEditor( { item, doc, update, remove, duplicate, openOptin } ) {
	const [ tab, setTab ] = useState( 'message' );
	const [ removing, setRemoving ] = useState( false );
	const nobody = item.enabled && ! item.to.length && ! item.routes.some( ( r ) => r.to );
	const long = item.preheader.length > PREVIEW;
	return (
		<div className="of-maileditor">
			<div className="of-maileditor__head">
				<Text label={ __( 'Name for you', 'openforms' ) } value={ item.name } onChange={ ( v ) => update( { name: v }, 'name' ) } />
				<Switch label={ __( 'Send this e-mail', 'openforms' ) } checked={ item.enabled } onChange={ ( v ) => update( { enabled: v } ) } />
				<div className="of-row">
					<Button small kind="ghost" icon="copy" onClick={ duplicate } aria-label={ __( 'Duplicate this e-mail', 'openforms' ) } title={ __( 'Duplicate this e-mail', 'openforms' ) } />
					<Button small kind="ghost" icon="trash" onClick={ () => setRemoving( true ) } aria-label={ __( 'Delete this e-mail', 'openforms' ) } title={ __( 'Delete this e-mail', 'openforms' ) } />
				</div>
			</div>
			{ nobody && <Notice tone="warn" action={ tab !== 'who' && <Button small onClick={ () => setTab( 'who' ) }>{ __( 'Add a recipient', 'openforms' ) }</Button> }>{ __( 'Add at least one recipient, or this e-mail is never sent.', 'openforms' ) }</Notice> }
			<Tabs label={ __( 'Parts of the e-mail', 'openforms' ) } value={ tab } onChange={ setTab } tabs={ [
				{ id: 'message', label: __( 'Message', 'openforms' ) },
				{ id: 'who', label: __( 'Recipients', 'openforms' ) },
				{ id: 'look', label: __( 'Look', 'openforms' ) },
				{ id: 'when', label: __( 'Sending', 'openforms' ) },
			] } />
			{ tab === 'message' && (
				<div className="of-stack">
					<Rich line label={ __( 'Subject', 'openforms' ) } value={ item.subject } fields={ doc.fields } onChange={ ( v ) => update( { subject: v }, 'subject' ) } />
					<Rich line optional label={ __( 'Preview text', 'openforms' ) } help={ long ? sprintf( __( 'Most mailboxes cut it after about %d letters.', 'openforms' ), PREVIEW ) : __( 'Shown in the list of messages, before the e-mail is opened.', 'openforms' ) } value={ item.preheader } fields={ doc.fields } onChange={ ( v ) => update( { preheader: v }, 'preheader' ) } />
					<Body item={ item } doc={ doc } update={ update } />
				</div>
			) }
			{ tab === 'who' && <WhoGetsIt item={ item } fields={ doc.fields } update={ update } /> }
			{ tab === 'look' && <LookControls value={ item.look } above={ [ kit().brand, drawn( doc ) ] } inherit={ __( 'As the other e-mails', 'openforms' ) } onChange={ ( look, tag ) => update( { look }, tag ) } /> }
			{ tab === 'when' && <WhenItLeaves item={ item } doc={ doc } update={ update } openOptin={ openOptin } /> }
			{ removing && <Confirm title={ sprintf( __( 'Delete “%s”?', 'openforms' ), item.name ) } action={ __( 'Delete', 'openforms' ) } onClose={ () => setRemoving( false ) } onConfirm={ remove }>{ __( 'E-mails already sent stay in the mail log.', 'openforms' ) }</Confirm> }
		</div>
	);
}

// The look of every e-mail of the form.
export function FormLook( { doc, change } ) {
	const mail = formLook( doc );
	const set = ( next, tag ) => change( { ...doc, settings: { ...doc.settings, mail: next } }, tag );
	const apart = doc.notifications.map( whole ).filter( hasLook );
	const join = () => {
		change( { ...doc, notifications: doc.notifications.map( ( n ) => ( { ...n, look: { ...EMPTY_LOOK } } ) ) } );
		speak( __( 'All e-mails use the common look', 'openforms' ) );
	};
	return (
		<div className="of-stack">
			{ apart.length > 0 && (
				<Notice action={ <Button small onClick={ join }>{ __( 'Use the common look', 'openforms' ) }</Button> }>
					<strong>{ sprintf( _n( '%d e-mail has its own look', '%d e-mails have their own look', apart.length, 'openforms' ), apart.length ) }</strong>
					<p>{ sprintf( _n( 'What you choose here does not change it: %s', 'What you choose here does not change them: %s', apart.length, 'openforms' ), apart.map( ( n ) => n.name || __( 'E-mail without a name', 'openforms' ) ).join( ', ' ) ) }</p>
				</Notice>
			) }
			<p className="of-muted">{ __( 'All e-mails of this form look like this. What you leave alone comes from Settings, E-mail.', 'openforms' ) }</p>
			<Switch label={ __( 'Use the colours of the form', 'openforms' ) } help={ __( 'The e-mails follow the colours you chose under Design, also when they change.', 'openforms' ) } checked={ mail.form_colors } onChange={ ( form_colors ) => set( { ...mail, form_colors } ) } />
			<LookControls value={ mail } above={ [ kit().brand ] } inherit={ __( 'As the site', 'openforms' ) } onChange={ set } />
			<Text optional label={ __( 'Text at the bottom', 'openforms' ) } value={ mail.footer } placeholder={ kit().brand.footer } onChange={ ( footer ) => set( { ...mail, footer }, 'mailfooter' ) } />
			<Text optional label={ __( 'Address', 'openforms' ) } value={ mail.address } placeholder={ kit().brand.address } onChange={ ( address ) => set( { ...mail, address }, 'mailaddress' ) } />
		</div>
	);
}
