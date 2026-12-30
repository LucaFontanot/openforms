// One stored message: as it was composed, and as plain text beside it.
import { h, __, sprintf } from '../wp';
import { useLoad } from '../hooks';
import { Modal, Loaded } from '../ui';

// The frame runs no script and loads nothing but what is written in the message.
const framed = ( html ) => `<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'; img-src data:">` + String( html );

export function MailView( { mail, onClose } ) {
	const state = useLoad( `/mail/${ mail.id }` );
	return (
		<Modal title={ mail.subject || __( '(no subject)', 'openforms' ) } size="large" onClose={ onClose }>
			<p className="of-muted">{ mail.recipient ? sprintf( __( 'To %s', 'openforms' ), mail.recipient ) : mail.last_error }</p>
			<Loaded state={ state }>
				{ ( full ) => (
					<div className="of-mailview">
						{ full.body_html ? <iframe className="of-mailframe" sandbox="" title={ __( 'The e-mail', 'openforms' ) } srcDoc={ framed( full.body_html ) } /> : null }
						<div>
							<h3>{ __( 'Plain text', 'openforms' ) }</h3>
							<pre className="of-mailtext" tabIndex={ 0 } dir="auto">{ full.body_text || __( 'This message has no plain text version.', 'openforms' ) }</pre>
						</div>
					</div>
				) }
			</Loaded>
		</Modal>
	);
}
