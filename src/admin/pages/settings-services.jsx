// Settings that belong to services: AI assistants, and the integrations of other plugins.
import { h, useState, useEffect, __, sprintf } from '../wp';
import { get, put } from '../api';
import { errorText } from '../hooks';
import { Section, Switch, Button, Notice, toast } from '../ui';
import { IntegrationSetting } from '../editor/integration-setting';

export function Assistants( { ai, set } ) {
	return (
		<Section title={ __( 'AI assistants', 'openforms' ) } intro={ __( 'An assistant that you connect, through WordPress 6.9 or later and the MCP Adapter plugin, works with the rights of the user you give it. These switches say what it may ask of OpenForms.', 'openforms' ) }>
			<div className="of-stack">
				<Switch label={ __( 'Assistants can work on forms', 'openforms' ) } help={ __( 'It can read, create, change, translate, check, duplicate and publish forms, and close them. Only you, here, can choose who receives e-mails and when, add redirects or integrations, change spam, limit or privacy settings, published consents or what is sensitive, and put a closed or hidden form back. It cannot delete, export everything or change the settings of the site. Each change is written in the history of the form.', 'openforms' ) } checked={ !! ai.enabled } onChange={ ( v ) => set( 'ai.enabled', v ) } />
				<Switch label={ __( 'Assistants may read the answers of people', 'openforms' ) } help={ __( 'It can list and read entries, change their status and add notes. Answers marked as sensitive are masked; passwords and IP addresses are never given.', 'openforms' ) } checked={ !! ai.entries } onChange={ ( v ) => set( 'ai.entries', v ) } />
				{ ai.entries && <Notice tone="warn">{ __( 'The answers people send then reach the company that runs the assistant you connect. Name it in your privacy policy, among those who receive the data.', 'openforms' ) }</Notice> }
				<p role="status">
					{ ! ai.enabled
						? __( 'With these choices, assistants can do nothing with OpenForms, whatever the second switch says.', 'openforms' )
						: ai.entries
							? __( 'With these choices, an assistant can work on forms and read answers.', 'openforms' )
							: __( 'With these choices, an assistant can work on forms and cannot read any answer.', 'openforms' ) }
				</p>
			</div>
		</Section>
	);
}

function Service( { integration } ) {
	const [ stored, setStored ] = useState( null );
	const [ edits, setEdits ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const path = `/integrations/${ integration.id }/settings`;
	useEffect( () => {
		get( path ).then( setStored, ( e ) => setError( errorText( e ) ) );
	}, [] );
	const save = async ( e ) => {
		e.preventDefault();
		setBusy( true );
		try {
			setStored( await put( path, { values: edits } ) );
			setEdits( {} );
			setError( '' );
			toast( __( 'Settings saved', 'openforms' ) );
		} catch ( x ) {
			setError( errorText( x ) );
		} finally {
			setBusy( false );
		}
	};
	const dirty = Object.keys( edits ).length > 0;
	const edit = ( key, v ) => setEdits( ( now ) => ( { ...now, [ key ]: v } ) );
	return (
		<Section title={ integration.name } intro={ integration.description }>
			<form className="of-stack" data-of-integration={ integration.id } onSubmit={ save }>
				{ error && <Notice tone="fail">{ error }</Notice> }
				{ ! integration.site_settings.length && <p className="of-muted">{ __( 'Nothing to set up here. Switch it on in the settings of each form.', 'openforms' ) }</p> }
				{ stored && integration.site_settings.map( ( item ) => (
					<IntegrationSetting key={ item.key } item={ item } value={ edits[ item.key ] !== undefined ? edits[ item.key ] : stored.values[ item.key ] } stored={ !! stored.secret_set[ item.key ] } onChange={ ( v ) => edit( item.key, v ) } onClear={ () => edit( item.key, null ) } />
				) ) }
				{ integration.site_settings.length > 0 && <div><Button type="submit" kind="primary" busy={ busy } disabled={ ! dirty } onClick={ save }>{ sprintf( __( 'Save “%s”', 'openforms' ), integration.name ) }</Button></div> }
			</form>
		</Section>
	);
}

export const Services = ( { list } ) => list.map( ( i ) => <Service key={ i.id } integration={ i } /> );
