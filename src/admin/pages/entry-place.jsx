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
			toast( __( 'The place is given, and the e-mails are on their way', 'liberonda-forms' ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		await reload();
		setBusy( false );
	};
	return (
		<Section title={ __( 'Waiting list', 'liberonda-forms' ) }>
			<div className="lbf-a-stack">
				{ place.choices.length > 0 && <p dir="auto"><strong>{ place.choices.join( ', ' ) }</strong></p> }
				{ held ? <p>{ __( 'It waits for a place once it is back among the entries.', 'liberonda-forms' ) }</p> : (
					<div className="lbf-a-decide">
						<p>{ place.place > 0 && sprintf( __( 'Number %d in the list.', 'liberonda-forms' ), place.place ) } { place.free ? __( 'There is a free place.', 'liberonda-forms' ) : __( 'All places are taken: this one would be one more.', 'liberonda-forms' ) }</p>
						<div className="lbf-a-row"><Button small kind="primary" icon="check" busy={ busy } disabled={ busy } onClick={ give }>{ __( 'Give a place', 'liberonda-forms' ) }</Button></div>
					</div>
				) }
				<p className="lbf-a-muted">{ __( 'The e-mails and services of this entry wait until then.', 'liberonda-forms' ) }</p>
			</div>
		</Section>
	);
}
