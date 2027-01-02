// How an e-mail looks: a design, then what differs from it. Used for the site, a form and one e-mail.
import { h, Fragment, __, sprintf } from '../../wp';
import { Choice, Range, Select } from '../../ui';
import { Picture, Tint } from './block-settings';
import { kit } from './helpers';

const FONT_NAMES = { arial: 'Arial', system: '', georgia: 'Georgia', palatino: 'Palatino', trebuchet: 'Trebuchet', verdana: 'Verdana', courier: 'Courier' };
const themeOf = ( id ) => kit().themes.find( ( t ) => t.id === id );

// What is drawn: the site, then the form, then the e-mail. As Mail_Themes::resolve does.
export function resolve( ...levels ) {
	let theme = themeOf( 'plain' ) || {};
	let own = {};
	levels.filter( Boolean ).forEach( ( level ) => {
		const next = level.theme && level.theme !== theme.id && themeOf( level.theme );
		if ( next ) {
			theme = next;
			own = Object.fromEntries( [ 'accent', 'logo', 'logo_width' ].filter( ( k ) => own[ k ] ).map( ( k ) => [ k, own[ k ] ] ) );
		}
		[ 'accent', 'background', 'card', 'text', 'font', 'button', 'width', 'logo', 'logo_width' ].forEach( ( k ) => {
			if ( level[ k ] ) {
				own[ k ] = level[ k ];
			}
		} );
	} );
	return { ...theme, ...own, theme: theme.id };
}

// A small drawing of a design: paper, header, two lines, a button.
export function Thumb( { look } ) {
	const c = look.card;
	const bar = ( y, w, color, high = 3 ) => <rect x="30" y={ y } width={ w } height={ high } rx="1" fill={ color } />;
	const line = look.text + '55';
	const top = {
		none: null,
		letter: <Fragment><rect x="30" y="16" width="22" height="3" fill={ look.accent } /><rect x="30" y="23" width="60" height=".8" fill={ line } /></Fragment>,
		ribbon: <rect x="22" y="10" width="76" height="4" fill={ look.accent } />,
		band: <rect x="22" y="10" width="76" height="20" fill={ look.accent } />,
		centre: <rect x="44" y="4" width="32" height="3" fill={ look.text } />,
		ledger: <Fragment><rect x="30" y="17" width="26" height="3" fill={ look.text } /><path d="M30 26h60M30 28h60" stroke={ look.accent } strokeWidth=".8" /></Fragment>,
		studio: <Fragment><rect x="30" y="16" width="26" height="3" fill={ look.text } /><rect x="30" y="23" width="12" height="3" fill={ look.accent } /></Fragment>,
		ticket: <Fragment><rect x="30" y="17" width="26" height="3" fill={ look.text } /><path d="M30 28h60" stroke={ look.accent } strokeWidth="1.500" strokeDasharray="4 3" /></Fragment>,
		side: <rect x="22" y="10" width="6" height="64" fill={ look.accent } />,
		ink: <rect x="22" y="10" width="76" height="18" fill={ look.text } />,
	}[ look.header ];
	const button = { square: 0, rounded: 2, pill: 5 }[ look.button ] ?? 2;
	return (
		<svg viewBox="0 0 120 84" aria-hidden="true" className="lbf-a-mailthumb">
			<rect width="120" height="84" fill={ look.background } />
			<rect x="22" y="10" width="76" height="64" rx={ Math.min( 5, ( look.radius || 0 ) / 3 ) } fill={ c } />
			{ top }
			{ bar( 36, 38, look.text, 4 ) }
			{ bar( 45, 58, line, 2 ) }
			{ bar( 50, 50, line, 2 ) }
			<rect x="30" y="59" width="28" height="9" rx={ button } fill={ look.accent } />
		</svg>
	);
}

/**
 * value: the look; above: the levels it lies on; inherit: what "no choice" is called.
 * What is empty comes from the level above, and says so.
 */
export function LookControls( { value, above = [], onChange, inherit } ) {
	const seen = resolve( ...above, value );
	const under = resolve( ...above, value.theme ? { theme: value.theme } : null );
	const set = ( patch, tag ) => onChange( { ...value, ...patch }, tag );
	// Another design brings its own colours and letters.
	const pick = ( theme ) => set( { theme, background: '', card: '', text: '', font: '', button: '', width: 0 } );
	const base = resolve( ...above );
	return (
		<div className="lbf-a-stack">
			<Choice tiles label={ __( 'Design', 'liberonda-forms' ) } value={ value.theme || ( inherit ? '' : 'plain' ) } onChange={ pick } options={ [
				...( inherit ? [ { value: '', label: inherit, art: <Thumb look={ base } /> } ] : [] ),
				...kit().themes.map( ( t ) => ( { value: t.id, label: t.name, art: <Thumb look={ { ...t, accent: value.accent || t.accent } } /> } ) ),
			] } />
			<div className="lbf-a-mailtints">
				<Tint label={ __( 'Main colour', 'liberonda-forms' ) } value={ value.accent } fallback={ under.accent } onChange={ ( v ) => set( { accent: v }, 'accent' ) } />
				<Tint label={ __( 'Around the message', 'liberonda-forms' ) } value={ value.background } fallback={ under.background } onChange={ ( v ) => set( { background: v }, 'background' ) } />
				<Tint label={ __( 'Paper', 'liberonda-forms' ) } value={ value.card } fallback={ under.card } onChange={ ( v ) => set( { card: v }, 'card' ) } />
				<Tint label={ __( 'Text', 'liberonda-forms' ) } value={ value.text } fallback={ under.text } onChange={ ( v ) => set( { text: v }, 'text' ) } />
			</div>
			<div className="lbf-a-grid">
				<Select label={ __( 'Letters', 'liberonda-forms' ) } value={ value.font } onChange={ ( font ) => set( { font } ) } options={ [ { value: '', label: __( 'As in the design', 'liberonda-forms' ) }, ...Object.keys( kit().fonts ).map( ( f ) => ( { value: f, label: FONT_NAMES[ f ] || __( 'Letters of the device', 'liberonda-forms' ) } ) ) ] } />
				<Choice label={ __( 'Buttons', 'liberonda-forms' ) } value={ value.button } onChange={ ( button ) => set( { button } ) } options={ [ { value: '', label: __( 'Design', 'liberonda-forms' ) }, { value: 'square', label: __( 'Square', 'liberonda-forms' ) }, { value: 'rounded', label: __( 'Rounded', 'liberonda-forms' ) }, { value: 'pill', label: __( 'Pill', 'liberonda-forms' ) } ] } />
			</div>
			<Range label={ __( 'Width of the message', 'liberonda-forms' ) } min={ 480 } max={ 720 } value={ seen.width || 600 } onChange={ ( width ) => set( { width }, 'width' ) } />
			<div className="lbf-a-maillogo">
				<p className="lbf-a-label">{ __( 'Logo', 'liberonda-forms' ) }</p>
				{ above.length > 0 && <Choice label={ __( 'Logo of this message', 'liberonda-forms' ) } value={ value.logo > 0 ? 'own' : value.logo === -1 ? 'none' : '' } onChange={ ( v ) => set( { logo: v === 'none' ? -1 : 0 } ) } options={ [ { value: '', label: __( 'As above', 'liberonda-forms' ), title: __( 'The logo of the site', 'liberonda-forms' ) }, { value: 'none', label: __( 'None', 'liberonda-forms' ) }, ...( value.logo > 0 ? [ { value: 'own', label: __( 'My own', 'liberonda-forms' ) } ] : [] ) ] } /> }
				{ value.logo !== -1 && <Picture id={ value.logo } onPick={ ( file ) => set( { logo: file.id } ) } onRemove={ () => set( { logo: 0 } ) } /> }
				{ ( value.logo > 0 || ( value.logo === 0 && base.logo > 0 && above.length > 0 ) ) && <Range label={ __( 'Width of the logo', 'liberonda-forms' ) } min={ 40 } max={ 400 } value={ seen.logo_width || 140 } onChange={ ( v ) => set( { logo_width: v }, 'logo_width' ) } /> }
			</div>
			<p className="lbf-a-muted">{ sprintf( __( 'On a phone in dark mode the message turns dark by itself; the main colour stays %s where it can be read.', 'liberonda-forms' ), seen.accent ) }</p>
		</div>
	);
}

