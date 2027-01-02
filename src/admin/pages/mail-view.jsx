// One stored message: as it was composed, and as plain text beside it.
import { h, __, sprintf } from '../wp';
import { useLoad } from '../hooks';
import { Modal, Loaded, formatDate } from '../ui';
import { framed } from '../editor/mail/preview';

export function MailView( { mail, onClose } ) {
	const state = useLoad( `/mail/${ mail.id }` );
	return (
		<Modal title={ mail.subject || __( '(no subject)', 'liberonda-forms' ) } size="large" onClose={ onClose }>
			<p className="lbf-a-muted">{ mail.recipient ? sprintf( __( 'To %s', 'liberonda-forms' ), mail.recipient ) : mail.last_error }</p>
			{ mail.status === 'sent' && <p className="lbf-a-muted">{ sprintf( __( 'Sent %s: your mail server took it over for delivery. Whether it reached the inbox, no site can know.', 'liberonda-forms' ), formatDate( mail.sent_at || mail.created_at, true ) ) }</p> }
			<Loaded state={ state }>
				{ ( full ) => (
					<div className="lbf-a-mailview">
						{ full.body_html ? <iframe className="lbf-a-mailframe" sandbox="" title={ __( 'The e-mail', 'liberonda-forms' ) } srcDoc={ framed( full.body_html ) } /> : null }
						<div>
							<h3>{ __( 'Plain text', 'liberonda-forms' ) }</h3>
							<pre className="lbf-a-mailtext" tabIndex={ 0 } dir="auto">{ full.body_text || __( 'This message has no plain text version.', 'liberonda-forms' ) }</pre>
						</div>
					</div>
				) }
			</Loaded>
		</Modal>
	);
}
