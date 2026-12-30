// Ready e-mails to start from.
import { h, __ } from '../../wp';
import { Modal } from '../../ui';
import { Thumb, resolve } from './look';
import { formLook } from './editor';
import { emailFields, fromStarter, kit, whole, newBlock } from './helpers';
import { uid } from '../model';

const blank = () => whole( { id: uid( 'n' ), name: __( 'New e-mail', 'openforms' ), enabled: true, to: [ '{site:email}' ], reply_to: '', subject: __( 'New entry: {form:title}', 'openforms' ), message: '', when: null, format: 'blocks', blocks: [ newBlock( 'text' ), newBlock( 'answers' ) ] } );

export function Starters( { doc, onPick, onClose } ) {
	const canWrite = emailFields( doc.fields ).length > 0;
	const card = ( id, name, about, theme, off, pick ) => (
		<button key={ id } type="button" className="of-starter" disabled={ off } onClick={ pick }>
			<Thumb look={ resolve( kit().brand, formLook( doc ), { theme } ) } />
			<strong>{ name }</strong>
			<span>{ off ? __( 'Needs an e-mail field in the form.', 'openforms' ) : about }</span>
		</button>
	);
	const group = ( to, title ) => (
		<section>
			<h3>{ title }</h3>
			<div className="of-starters">
				{ kit().starters.filter( ( s ) => s.to === to ).map( ( s ) => card( s.id, s.name, s.about, s.theme, to === 'person' && ! canWrite, () => onPick( fromStarter( s, doc.fields ), s.optin ) ) ) }
				{ to === 'owner' && card( 'blank', __( 'Start from nothing', 'openforms' ), __( 'A text and the answers.', 'openforms' ), '', false, () => onPick( blank() ) ) }
			</div>
		</section>
	);
	return (
		<Modal title={ __( 'Add an e-mail', 'openforms' ) } size="large" onClose={ onClose }>
			<div className="of-stack">
				{ group( 'person', __( 'To the person who fills in the form', 'openforms' ) ) }
				{ group( 'owner', __( 'To you', 'openforms' ) ) }
			</div>
		</Modal>
	);
}
