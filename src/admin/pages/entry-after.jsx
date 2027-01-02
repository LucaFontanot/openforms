// What happened after an entry was sent: approval, files given, PDF, account and post.
import { h, Fragment, useState, __, _n, sprintf } from '../wp';
import { post } from '../api';
import { errorText } from '../hooks';
import { Badge, Button, Notice, Section, formatDate, toast } from '../ui';

const POST = () => ( { publish: __( 'Published', 'liberonda-forms' ), pending: __( 'Waits for a review', 'liberonda-forms' ), draft: __( 'Draft', 'liberonda-forms' ), private: __( 'Private', 'liberonda-forms' ), trash: __( 'In the bin', 'liberonda-forms' ) } );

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
	const decide = ( state ) => act( state, 'decide', { state }, () => ( { text: state === 'approved' ? __( 'Approved', 'liberonda-forms' ) : __( 'Refused', 'liberonda-forms' ) } ) );
	const held = entry.status === 'quarantine' || entry.status === 'spam' || entry.status === 'trash';
	return (
		<Section className="lbf-a-entry__after" title={ __( 'After sending', 'liberonda-forms' ) }>
			<div className="lbf-a-stack">
				{ about.approval && (
					<div className="lbf-a-decide">
						{ about.approval === 'pending' ? (
							<Fragment>
								<p>{ held ? __( 'It waits for your approval, once it is back among the entries.', 'liberonda-forms' ) : __( 'It waits for your approval.', 'liberonda-forms' ) }</p>
								{ ! held && (
									<div className="lbf-a-row">
										<Button small kind="primary" icon="check" busy={ busy === 'approved' } disabled={ !! busy } onClick={ () => decide( 'approved' ) }>{ __( 'Approve', 'liberonda-forms' ) }</Button>
										<Button small icon="close" busy={ busy === 'rejected' } disabled={ !! busy } onClick={ () => decide( 'rejected' ) }>{ __( 'Refuse', 'liberonda-forms' ) }</Button>
									</div>
								) }
							</Fragment>
						) : <div><Badge tone={ about.approval === 'approved' ? 'ok' : 'fail' }>{ about.approval === 'approved' ? __( 'Approved', 'liberonda-forms' ) : __( 'Refused', 'liberonda-forms' ) }</Badge></div> }
					</div>
				) }
				{ about.failed && ! held && about.approval !== 'pending' && about.approval !== 'rejected' && (
					<Notice tone="warn" action={ <Button small icon="reset" busy={ busy === 'again' } disabled={ !! busy } onClick={ () => act( 'again', 'decide', { state: 'approved' }, () => ( { text: __( 'Tried again. The notes say how it went.', 'liberonda-forms' ) } ) ) }>{ __( 'Try again', 'liberonda-forms' ) }</Button> }>{ __( 'A step after sending did not work. The notes of this entry say why.', 'liberonda-forms' ) }</Notice>
				) }
				{ about.files.length > 0 && (
					<Fragment>
						<ul className="lbf-a-given">
							{ about.files.map( ( f, i ) => (
								<li key={ i }>
									<p dir="auto"><strong>{ f.name }</strong></p>
									<small>{ f.count ? sprintf( about.limit ? _n( 'Downloaded %1$d time of %2$d', 'Downloaded %1$d times of %2$d', f.count, 'liberonda-forms' ) : _n( 'Downloaded %d time', 'Downloaded %d times', f.count, 'liberonda-forms' ), f.count, about.limit ) + ( f.last ? ', ' + sprintf( __( 'last %s', 'liberonda-forms' ), formatDate( f.last, true ) ) : '' ) : __( 'Not downloaded yet', 'liberonda-forms' ) }</small>
								</li>
							) ) }
						</ul>
						{ about.waiting ? <p className="lbf-a-muted">{ about.waiting === 'confirmed' ? __( 'The person gets them after confirming the address.', 'liberonda-forms' ) : __( 'The person gets them after your approval.', 'liberonda-forms' ) }</p> : <div><Button small icon="mail" busy={ busy === 'download' } disabled={ !! busy } onClick={ () => act( 'download', 'download', {}, ( out ) => ( out.sent ? { text: __( 'The links are on their way, valid again from today', 'liberonda-forms' ) } : { text: __( 'The links are valid again, but there is no address to send them to', 'liberonda-forms' ), kind: 'error' } ) ) }>{ __( 'Send the links again', 'liberonda-forms' ) }</Button></div> }
					</Fragment>
				) }
				{ about.pdf && <div><Button small icon="download" href={ about.pdf }>{ __( 'Download the PDF', 'liberonda-forms' ) }</Button></div> }
				{ about.account && (
					<div>
						<p>{ __( 'Account:', 'liberonda-forms' ) } { about.account.url ? <a href={ about.account.url }>{ about.account.name }</a> : <strong>{ about.account.name }</strong> }</p>
					</div>
				) }
				{ about.post && <p>{ __( 'Post:', 'liberonda-forms' ) } { about.post.url ? <a href={ about.post.url }>{ about.post.title || __( '(no title)', 'liberonda-forms' ) }</a> : <strong>{ about.post.title }</strong> } <Badge>{ POST()[ about.post.status ] || about.post.status }</Badge></p> }
			</div>
		</Section>
	);
}
