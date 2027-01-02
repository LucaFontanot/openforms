import { h, useRef, __, _n, sprintf, _x } from '../wp';
import { Icon, cx } from '../ui';
import { Popover } from '../ui/popover';
import { boot } from '../api';

// Only an address inside this wp-admin is offered as a link.
const inAdmin = ( url ) => {
	try {
		const out = new URL( url, boot().urls.admin );
		return out.href.startsWith( boot().urls.admin ) ? out.href : '';
	} catch ( e ) {
		return '';
	}
};

function Other( { issue } ) {
	const link = issue.url && inAdmin( issue.url );
	return (
		<li>
			<span className="lbf-a-issues__level">{ issue.plugin || issue.source || __( 'Advice', 'liberonda-forms' ) }</span>
			<span dir="auto">{ issue.message }</span>
			{ link && <a className="lbf-a-link" href={ link } target="_blank" rel="noopener">{ issue.link_text || _x( 'Open', 'link to a page of another plugin', 'liberonda-forms' ) }<span className="screen-reader-text">: { issue.message } { __( '(opens in a new tab)', 'liberonda-forms' ) }</span></a> }
		</li>
	);
}

// A count in the bar that opens the list over the page: nothing below it ever moves.
export function Issues( { issues, open, setOpen, onGo } ) {
	const button = useRef();
	if ( ! issues.length ) {
		return null;
	}
	const errors = issues.filter( ( i ) => i.level === 'error' ).length;
	const hints = issues.every( ( i ) => i.level === 'advice' );
	const summary = errors
		? sprintf( _n( '%d problem to fix before publishing', '%d problems to fix before publishing', errors, 'liberonda-forms' ), errors )
		: hints
			? sprintf( _n( '%d hint', '%d hints', issues.length, 'liberonda-forms' ), issues.length )
			: sprintf( _n( '%d thing to check', '%d things to check', issues.length, 'liberonda-forms' ), issues.length );
	const levels = { error: __( 'Problem', 'liberonda-forms' ), warning: __( 'To check', 'liberonda-forms' ), advice: __( 'Hint', 'liberonda-forms' ) };
	return (
		<div className={ cx( 'lbf-a-issues', errors > 0 && 'lbf-a-issues--error', hints && 'lbf-a-issues--hint' ) }>
			<button type="button" ref={ button } className="lbf-a-issues__head" aria-expanded={ open } aria-haspopup="dialog" title={ summary } onClick={ () => setOpen( ! open ) }>
				<Icon name={ hints ? 'info' : 'warning' } size={ 16 } />
				<b aria-hidden="true">{ errors || issues.length }</b>
				<span>{ summary }</span>
			</button>
			{ open && button.current && (
				<Popover anchor={ button.current } label={ __( 'Problems in this form', 'liberonda-forms' ) } width={ 440 } className="lbf-a-issuelist" onClose={ () => setOpen( false ) }>
					<ul>
						{ [ ...issues ].sort( ( a, b ) => ( b.level === 'error' ) - ( a.level === 'error' ) ).map( ( i, n ) => ( i.code === 'plugin' ? <Other key={ n } issue={ i } /> :
							<li key={ n } className={ `is-${ i.level }` }>
								<span className="lbf-a-issues__level">{ levels[ i.level ] || levels.warning }</span>
								<span dir="auto">{ i.message }</span>
								<div>
									{ i.code === 'consent_no_link' && i.url && inAdmin( i.url ) && <a className="lbf-a-link" href={ inAdmin( i.url ) } target="_blank" rel="noopener">{ __( 'Choose or make the page', 'liberonda-forms' ) }<span className="screen-reader-text"> { __( '(opens in a new tab)', 'liberonda-forms' ) }</span></a> }
									<button type="button" className="lbf-a-link" onClick={ () => {
										setOpen( false );
										onGo( i );
									} }>{ __( 'Show me', 'liberonda-forms' ) }<span className="screen-reader-text">: { i.message }</span></button>
								</div>
							</li>
						) ) }
					</ul>
				</Popover>
			) }
		</div>
	);
}
