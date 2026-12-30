// What happened after an entry was sent: approval, files given, PDF, account and post.
import { h, Fragment, useState, __, _n, sprintf } from '../wp';
import { post } from '../api';
import { errorText } from '../hooks';
import { Badge, Button, Notice, Section, formatDate, toast } from '../ui';

const POST = () => ( { publish: __( 'Published', 'openforms' ), pending: __( 'Waits for a review', 'openforms' ), draft: __( 'Draft', 'openforms' ), private: __( 'Private', 'openforms' ), trash: __( 'In the bin', 'openforms' ) } );

export function EntryAfter( { entry, reload } ) {
	const [ busy, setBusy ] = useState( '' );
	const about = entry.after;
	if ( ! about || ! ( about.approval || about.files.length || about.pdf || about.account || about.post || about.failed ) ) {
		return null;
	}
	const act = async ( name, path, data, done ) => {
		setBusy( name );
		try {
			const out = await post( `/entries/${ entry.id }/${ path }`, data );
			const said = done( out );
			toast( said.text, said.kind );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
		await reload();
		setBusy( '' );
	};
	const decide = ( state ) => act( state, 'decide', { state }, () => ( { text: state === 'approved' ? __( 'Approved', 'openforms' ) : __( 'Refused', 'openforms' ) } ) );
	const held = entry.status === 'quarantine' || entry.status === 'spam' || entry.status === 'trash';
	return (
		<Section className="of-entry__after" title={ __( 'After sending', 'openforms' ) }>
			<div className="of-stack">
				{ about.approval && (
					<div className="of-decide">
						{ about.approval === 'pending' ? (
							<Fragment>
								<p>{ held ? __( 'It waits for your approval, once it is back among the entries.', 'openforms' ) : __( 'It waits for your approval.', 'openforms' ) }</p>
								{ ! held && (
									<div className="of-row">
										<Button small kind="primary" icon="check" busy={ busy === 'approved' } disabled={ !! busy } onClick={ () => decide( 'approved' ) }>{ __( 'Approve', 'openforms' ) }</Button>
										<Button small icon="close" busy={ busy === 'rejected' } disabled={ !! busy } onClick={ () => decide( 'rejected' ) }>{ __( 'Refuse', 'openforms' ) }</Button>
									</div>
								) }
							</Fragment>
						) : <div><Badge tone={ about.approval === 'approved' ? 'ok' : 'fail' }>{ about.approval === 'approved' ? __( 'Approved', 'openforms' ) : __( 'Refused', 'openforms' ) }</Badge></div> }
					</div>
				) }
				{ about.failed && ! held && about.approval !== 'pending' && about.approval !== 'rejected' && (
					<Notice tone="warn" action={ <Button small icon="reset" busy={ busy === 'again' } disabled={ !! busy } onClick={ () => act( 'again', 'decide', { state: 'approved' }, () => ( { text: __( 'Tried again. The notes say how it went.', 'openforms' ) } ) ) }>{ __( 'Try again', 'openforms' ) }</Button> }>{ __( 'A step after sending did not work. The notes of this entry say why.', 'openforms' ) }</Notice>
				) }
				{ about.files.length > 0 && (
					<Fragment>
						<ul className="of-given">
							{ about.files.map( ( f, i ) => (
								<li key={ i }>
									<p dir="auto"><strong>{ f.name }</strong></p>
									<small>{ f.count ? sprintf( about.limit ? _n( 'Downloaded %1$d time of %2$d', 'Downloaded %1$d times of %2$d', f.count, 'openforms' ) : _n( 'Downloaded %d time', 'Downloaded %d times', f.count, 'openforms' ), f.count, about.limit ) + ( f.last ? ', ' + sprintf( __( 'last %s', 'openforms' ), formatDate( f.last, true ) ) : '' ) : __( 'Not downloaded yet', 'openforms' ) }</small>
								</li>
							) ) }
						</ul>
						{ about.waiting ? <p className="of-muted">{ about.waiting === 'confirmed' ? __( 'The person gets them after confirming the address.', 'openforms' ) : __( 'The person gets them after your approval.', 'openforms' ) }</p> : <div><Button small icon="mail" busy={ busy === 'download' } disabled={ !! busy } onClick={ () => act( 'download', 'download', {}, ( out ) => ( out.sent ? { text: __( 'The links are on their way, valid again from today', 'openforms' ) } : { text: __( 'The links are valid again, but there is no address to send them to', 'openforms' ), kind: 'error' } ) ) }>{ __( 'Send the links again', 'openforms' ) }</Button></div> }
					</Fragment>
				) }
				{ about.pdf && <div><Button small icon="download" href={ about.pdf }>{ __( 'Download the PDF', 'openforms' ) }</Button></div> }
				{ about.account && (
					<div>
						<p>{ __( 'Account:', 'openforms' ) } { about.account.url ? <a href={ about.account.url }>{ about.account.name }</a> : <strong>{ about.account.name }</strong> }</p>
					</div>
				) }
				{ about.post && <p>{ __( 'Post:', 'openforms' ) } { about.post.url ? <a href={ about.post.url }>{ about.post.title || __( '(no title)', 'openforms' ) }</a> : <strong>{ about.post.title }</strong> } <Badge>{ POST()[ about.post.status ] || about.post.status }</Badge></p> }
			</div>
		</Section>
	);
}
