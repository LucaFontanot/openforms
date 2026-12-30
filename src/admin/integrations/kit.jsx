// Small parts shared by the page of the integrations and the editor.
import { h, __ } from '../wp';
import marks from '../../../assets/brand/services/marks.json';
import icons from '../../../assets/brand/services/icons.json';
import { Badge } from '../ui';

const bright = ( hex ) => {
	const [ r, g, b ] = [ 0, 2, 4 ].map( ( i ) => parseInt( hex.slice( i, i + 2 ), 16 ) );
	return ( 299 * r + 587 * g + 114 * b ) / 1000 > 150;
};

// The mark of a service on its own colour where its owner lets others show it, else an icon that says what it does.
export function Mark( { id, size = 40 } ) {
	const known = marks[ id ];
	const box = { width: size, height: size };
	if ( ! known ) {
		// The shapes are files of the plugin, not something people write.
		return (
			<span className="of-mark is-icon" aria-hidden="true" style={ box }>
				<svg viewBox="0 0 24 24" width={ size * 0.52 } height={ size * 0.52 } fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" dangerouslySetInnerHTML={ { __html: icons[ id ] || icons.plug } } />
			</span>
		);
	}
	return (
		<span className="of-mark" aria-hidden="true" style={ { ...box, background: '#' + known[ 0 ], color: bright( known[ 0 ] ) ? '#122b23' : '#ffffff' } }>
			<svg viewBox="0 0 24 24" width={ size * 0.55 } height={ size * 0.55 }><path fill="currentColor" d={ known[ 1 ] } /></svg>
		</span>
	);
}

export const healthOf = ( s ) => s.health || ( s.configured ? 'connected' : 'off' );

export function Health( { service } ) {
	const state = healthOf( service );
	return state === 'connected'
		? <Badge tone="ok">{ __( 'Connected', 'openforms' ) }</Badge>
		: state === 'attention'
			? <Badge tone="warn">{ __( 'Needs attention', 'openforms' ) }</Badge>
			: <Badge>{ __( 'Not connected', 'openforms' ) }</Badge>;
}

export const RUN = () => ( {
	queued: { tone: 'info', label: __( 'Waiting', 'openforms' ) },
	running: { tone: 'info', label: __( 'Running', 'openforms' ) },
	done: { tone: 'ok', label: __( 'Done', 'openforms' ) },
	failed: { tone: 'warn', label: __( 'Failed', 'openforms' ) },
	skipped: { tone: 'neutral', label: __( 'Not sent', 'openforms' ) },
} );

const flat = ( text ) => text.toLowerCase().normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );
export const matches = ( s, words ) => {
	const all = flat( `${ s.name } ${ s.description } ${ s.id }` );
	return flat( words ).split( /\s+/ ).every( ( w ) => all.includes( w ) );
};

// An error may name the page that helps. Only that address becomes a link: the rest can be words of a service.
const HELP = /(https:\/\/github\.com\/LucaFontanot\/openforms#[a-z-]+)/;
export const Said = ( { text } ) => String( text || '' ).split( HELP ).map( ( part, i ) => ( i % 2
	? <a key={ i } href={ part } target="_blank" rel="noopener noreferrer">{ __( 'How to allow it', 'openforms' ) }<span className="screen-reader-text"> { __( '(opens in a new tab)', 'openforms' ) }</span></a>
	: part ) );
