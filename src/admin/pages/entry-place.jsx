// An entry on the waiting list: where it is, and the button that gives it a place.
import { h, useState, __, sprintf } from '../wp';
import { post } from '../api';
import { errorText } from '../hooks';
import { Button, Section, toast } from '../ui';

export function EntryPlace( { entry, reload } ) {
	const [ busy, setBusy ] = useState( false );
	const place = entry.place;
	if ( ! place ) {
		return null;
	}
	const held = [ 'quarantine', 'spam', 'trash' ].includes( entry.status );
	const give = async () => {
		setBusy( true );
		try {
			await post( `/entries/${ entry.id }/place` );
			toast( __( 'The place is given, and the e-mails are on their way', 'openforms' ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		await reload();
		setBusy( false );
	};
	return (
		<Section title={ __( 'Waiting list', 'openforms' ) }>
			<div className="of-stack">
				{ place.choices.length > 0 && <p dir="auto"><strong>{ place.choices.join( ', ' ) }</strong></p> }
				{ held ? <p>{ __( 'It waits for a place once it is back among the entries.', 'openforms' ) }</p> : (
					<div className="of-decide">
						<p>{ place.place > 0 && sprintf( __( 'Number %d in the list.', 'openforms' ), place.place ) } { place.free ? __( 'There is a free place.', 'openforms' ) : __( 'All places are taken: this one would be one more.', 'openforms' ) }</p>
						<div className="of-row"><Button small kind="primary" icon="check" busy={ busy } disabled={ busy } onClick={ give }>{ __( 'Give a place', 'openforms' ) }</Button></div>
					</div>
				) }
				<p className="of-muted">{ __( 'The e-mails and services of this entry wait until then.', 'openforms' ) }</p>
			</div>
		</Section>
	);
}
