import { h, useState, __, _n, sprintf, _x } from '../wp';
import { Icon, cx } from '../ui';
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

export function Issues( { issues, onGo } ) {
	const [ open, setOpen ] = useState( false );
	if ( ! issues.length ) {
		return null;
	}
	const errors = issues.filter( ( i ) => i.level === 'error' ).length;
	const show = open || errors > 0;
	const summary = errors
		? sprintf( _n( '%d problem to fix before publishing', '%d problems to fix before publishing', errors, 'openforms' ), errors )
		: sprintf( _n( '%d thing to check', '%d things to check', issues.length, 'openforms' ), issues.length );
	return (
		<div className={ cx( 'of-issues', errors && 'of-issues--error' ) } role="region" aria-label={ __( 'Problems in this form', 'openforms' ) }>
			<button type="button" className="of-issues__head" aria-expanded={ show } onClick={ () => setOpen( ! show ) }>
				<Icon name="warning" size={ 18 } />
				<span>{ summary }</span>
				<Icon name="chevron" size={ 16 } className="of-issues__chev" />
			</button>
			{ show && (
				<ul>
					{ issues.map( ( i, n ) => ( i.code === 'plugin' ? <Other key={ n } issue={ i } /> :
						<li key={ n }>
							<span className="of-issues__level">{ i.level === 'error' ? __( 'Problem', 'openforms' ) : __( 'Advice', 'openforms' ) }</span>
							<span>{ i.message }</span>
							<button type="button" className="of-link" onClick={ () => onGo( i ) }>{ __( 'Show me', 'openforms' ) }<span className="screen-reader-text">: { i.message }</span></button>
						</li>
					) ) }
				</ul>
			) }
		</div>
	);
}
