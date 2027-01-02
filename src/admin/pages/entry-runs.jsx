// What the integrations did with one entry, with a way to try a failed one again.
import { h, useState, useEffect, __, sprintf, speak } from '../wp';
import { get, post } from '../api';
import { errorText } from '../hooks';
import { Said } from '../integrations/kit';
import { Section, Button, Badge, Notice, formatDate } from '../ui';

const STATUS = () => ( {
	queued: { tone: 'info', label: __( 'Waiting', 'liberonda-forms' ) },
	running: { tone: 'info', label: __( 'Running', 'liberonda-forms' ) },
	done: { tone: 'ok', label: __( 'Done', 'liberonda-forms' ) },
	failed: { tone: 'warn', label: __( 'Failed', 'liberonda-forms' ) },
	skipped: { tone: 'neutral', label: __( 'Not sent', 'liberonda-forms' ) },
} );

export function Runs( { id } ) {
	const [ runs, setRuns ] = useState( [] );
	const [ busy, setBusy ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const path = `/entries/${ id }/integrations`;
	useEffect( () => {
		setRuns( [] );
		get( path ).then( ( out ) => setRuns( out.runs ), () => {} );
	}, [ id ] );
	if ( ! runs.length ) {
		return null;
	}
	const again = async ( run ) => {
		setBusy( run.integration );
		setError( '' );
		try {
			setRuns( ( await post( `${ path }/${ run.integration }/retry` ) ).runs );
			speak( sprintf( __( '%s will be tried again', 'liberonda-forms' ), run.name ) );
		} catch ( e ) {
			setError( errorText( e ) );
		} finally {
			setBusy( '' );
		}
	};
	return (
		<Section title={ __( 'Connected services', 'liberonda-forms' ) }>
			{ error && <Notice tone="fail">{ error }</Notice> }
			<ul className="lbf-a-maillist">
				{ runs.map( ( r ) => {
					const status = STATUS()[ r.status ] || { tone: 'neutral', label: r.status };
					return (
						<li key={ r.integration } data-lbf-a-integration={ r.integration }>
							<p>{ r.name }</p>
							<Badge tone={ status.tone }>{ status.label }</Badge>
							{ r.last_error && r.status !== 'done' && <small dir="auto"><Said text={ r.last_error } /></small> }
							{ r.status === 'queued' && r.next_at && <small>{ sprintf( __( 'Next try: %s', 'liberonda-forms' ), formatDate( r.next_at, true ) ) }</small> }
							{ r.status === 'failed' && <Button small busy={ busy === r.integration } onClick={ () => again( r ) }>{ __( 'Try again', 'liberonda-forms' ) }<span className="screen-reader-text">: { r.name }</span></Button> }
						</li>
					);
				} ) }
			</ul>
		</Section>
	);
}
