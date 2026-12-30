// What the integrations did with one entry, with a way to try a failed one again.
import { h, useState, useEffect, __, sprintf, speak } from '../wp';
import { get, post } from '../api';
import { errorText } from '../hooks';
import { Said } from '../integrations/kit';
import { Section, Button, Badge, Notice, formatDate } from '../ui';

const STATUS = () => ( {
	queued: { tone: 'info', label: __( 'Waiting', 'openforms' ) },
	running: { tone: 'info', label: __( 'Running', 'openforms' ) },
	done: { tone: 'ok', label: __( 'Done', 'openforms' ) },
	failed: { tone: 'warn', label: __( 'Failed', 'openforms' ) },
	skipped: { tone: 'neutral', label: __( 'Not sent', 'openforms' ) },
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
			speak( sprintf( __( '%s will be tried again', 'openforms' ), run.name ) );
		} catch ( e ) {
			setError( errorText( e ) );
		} finally {
			setBusy( '' );
		}
	};
	return (
		<Section title={ __( 'Connected services', 'openforms' ) }>
			{ error && <Notice tone="fail">{ error }</Notice> }
			<ul className="of-maillist">
				{ runs.map( ( r ) => {
					const status = STATUS()[ r.status ] || { tone: 'neutral', label: r.status };
					return (
						<li key={ r.integration } data-of-integration={ r.integration }>
							<p>{ r.name }</p>
							<Badge tone={ status.tone }>{ status.label }</Badge>
							{ r.last_error && r.status !== 'done' && <small dir="auto"><Said text={ r.last_error } /></small> }
							{ r.status === 'queued' && r.next_at && <small>{ sprintf( __( 'Next try: %s', 'openforms' ), formatDate( r.next_at, true ) ) }</small> }
							{ r.status === 'failed' && <Button small busy={ busy === r.integration } onClick={ () => again( r ) }>{ __( 'Try again', 'openforms' ) }<span className="screen-reader-text">: { r.name }</span></Button> }
						</li>
					);
				} ) }
			</ul>
		</Section>
	);
}
