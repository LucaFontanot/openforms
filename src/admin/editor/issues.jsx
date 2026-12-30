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
			<span className="of-issues__level">{ issue.plugin || issue.source || __( 'Advice', 'openforms' ) }</span>
			<span dir="auto">{ issue.message }</span>
			{ link && <a className="of-link" href={ link } target="_blank" rel="noopener">{ issue.link_text || _x( 'Open', 'link to a page of another plugin', 'openforms' ) }<span className="screen-reader-text">: { issue.message } { __( '(opens in a new tab)', 'openforms' ) }</span></a> }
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
		? sprintf( _n( '%d problem to fix before publishing', '%d problems to fix before publishing', errors, 'openforms' ), errors )
		: hints
			? sprintf( _n( '%d hint', '%d hints', issues.length, 'openforms' ), issues.length )
			: sprintf( _n( '%d thing to check', '%d things to check', issues.length, 'openforms' ), issues.length );
	const levels = { error: __( 'Problem', 'openforms' ), warning: __( 'To check', 'openforms' ), advice: __( 'Hint', 'openforms' ) };
	return (
		<div className={ cx( 'of-issues', errors > 0 && 'of-issues--error', hints && 'of-issues--hint' ) }>
			<button type="button" ref={ button } className="of-issues__head" aria-expanded={ open } aria-haspopup="dialog" title={ summary } onClick={ () => setOpen( ! open ) }>
				<Icon name={ hints ? 'info' : 'warning' } size={ 16 } />
				<b aria-hidden="true">{ errors || issues.length }</b>
				<span>{ summary }</span>
			</button>
			{ open && button.current && (
				<Popover anchor={ button.current } label={ __( 'Problems in this form', 'openforms' ) } width={ 440 } className="of-issuelist" onClose={ () => setOpen( false ) }>
					<ul>
						{ [ ...issues ].sort( ( a, b ) => ( b.level === 'error' ) - ( a.level === 'error' ) ).map( ( i, n ) => ( i.code === 'plugin' ? <Other key={ n } issue={ i } /> :
							<li key={ n } className={ `is-${ i.level }` }>
								<span className="of-issues__level">{ levels[ i.level ] || levels.warning }</span>
								<span dir="auto">{ i.message }</span>
								<div>
									{ i.code === 'consent_no_link' && i.url && inAdmin( i.url ) && <a className="of-link" href={ inAdmin( i.url ) } target="_blank" rel="noopener">{ __( 'Choose or make the page', 'openforms' ) }<span className="screen-reader-text"> { __( '(opens in a new tab)', 'openforms' ) }</span></a> }
									<button type="button" className="of-link" onClick={ () => {
										setOpen( false );
										onGo( i );
									} }>{ __( 'Show me', 'openforms' ) }<span className="screen-reader-text">: { i.message }</span></button>
								</div>
							</li>
						) ) }
					</ul>
				</Popover>
			) }
		</div>
	);
}
