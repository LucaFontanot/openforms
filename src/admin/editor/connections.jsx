// What other plugins do with the entries of this form, and what assistants changed in it.
import { h, useState, useEffect, __ } from '../wp';
import { boot, get, screen } from '../api';
import { errorText } from '../hooks';
import { Section, Switch, Notice, formatDate } from '../ui';
import { IntegrationSetting } from './integration-setting';

export function Connections( { doc, change } ) {
	const [ list, setList ] = useState( [] );
	useEffect( () => {
		get( '/integrations' ).then( ( all ) => setList( all.filter( ( i ) => ! i.kind ) ), () => {} );
	}, [] );
	if ( ! list.length ) {
		return null;
	}
	const all = doc.integrations || {};
	const set = ( id, patch, tag ) => change( { ...doc, integrations: { ...all, [ id ]: { enabled: false, settings: {}, ...all[ id ], ...patch } } }, tag );
	return (
		<Section title={ __( 'Other plugins', 'liberonda-forms' ) } intro={ __( 'Other plugins can do something with each entry of this form. They run after the visitor has the answer.', 'liberonda-forms' ) }>
			<div className="lbf-a-stack">
				{ list.map( ( i ) => {
					const own = all[ i.id ] || {};
					const values = own.settings || {};
					return (
						<div key={ i.id } className="lbf-a-connection" data-lbf-a-integration={ i.id }>
							<Switch label={ i.name } help={ i.description } checked={ !! own.enabled } onChange={ ( v ) => set( i.id, { enabled: v } ) } />
							{ own.enabled && (
								<div className="lbf-a-connection__body">
									{ ! i.configured && (
										<Notice tone="warn">
											{ __( 'This service is not set up yet: it cannot run.', 'liberonda-forms' ) }{ ' ' }
											{ boot().can.manage_settings ? <a href={ screen( 'liberonda-forms-integrations', { service: i.id } ) }>{ __( 'Set it up', 'liberonda-forms' ) }</a> : __( 'Ask an administrator of the site.', 'liberonda-forms' ) }
										</Notice>
									) }
									{ i.settings.map( ( item ) => <IntegrationSetting key={ item.key } item={ item } value={ values[ item.key ] } onChange={ ( v ) => set( i.id, { settings: { ...values, [ item.key ]: v } }, 'int' + i.id + item.key ) } /> ) }
								</div>
							) }
						</div>
					);
				} ) }
			</div>
		</Section>
	);
}

export function History( { formId } ) {
	const [ lines, setLines ] = useState( null );
	const [ error, setError ] = useState( '' );
	const load = ( e ) => e.target.open && get( `/forms/${ formId }/history` ).then( ( out ) => {
		setLines( out );
		setError( '' );
	}, ( x ) => setError( errorText( x ) ) );
	return (
		<details className="lbf-a-section lbf-a-history-box" onToggle={ load }>
			<summary>{ __( 'Changes made by AI assistants', 'liberonda-forms' ) }</summary>
			{ error && <Notice tone="fail">{ error }</Notice> }
			{ lines && ( lines.length ? (
				<ol className="lbf-a-history">
					{ lines.map( ( l, i ) => (
						<li key={ i }>
							<p dir="auto">{ l.text }</p>
							<small>{ [ l.user, formatDate( l.created_at, true ) ].filter( Boolean ).join( ' · ' ) }</small>
						</li>
					) ) }
				</ol>
			) : <p className="lbf-a-muted">{ __( 'Nothing yet.', 'liberonda-forms' ) }</p> ) }
		</details>
	);
}
