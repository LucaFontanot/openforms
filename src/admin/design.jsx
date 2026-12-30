// The design keys of a form or of the whole site, with a sample that follows them.
import { h, Fragment, __, sprintf } from './wp';
import { Choice, Color, Button, Notice, contrast } from './ui';

const PRESETS = () => ( {
	theme: { label: __( 'Theme', 'openforms' ), help: __( 'Follows your theme', 'openforms' ), sample: { radius: 4, border: '#767676', accent: '#1e1e1e', background: '#ffffff', field: '#ffffff' } },
	clean: { label: __( 'Clean', 'openforms' ), help: __( 'Light and airy', 'openforms' ), sample: { radius: 6, border: '#8a8f98', accent: '#1d4ed8', background: '#ffffff', field: '#ffffff' } },
	soft: { label: __( 'Soft', 'openforms' ), help: __( 'Round and warm', 'openforms' ), sample: { radius: 14, border: '#b9a98a', accent: '#0f4a3c', background: '#fff6e3', field: '#ffffff' } },
	contrast: { label: __( 'High contrast', 'openforms' ), help: __( 'Easiest to read', 'openforms' ), sample: { radius: 2, border: '#000000', accent: '#000000', background: '#ffffff', field: '#ffffff', width: 2 } },
} );

// What the server's Design::attributes() puts on the wrapper of a form.
const LENGTHS = [ 'radius', 'border_width', 'gap', 'field_padding', 'font_size', 'button_radius' ];

export function designAttributes( design ) {
	const classes = [ 'opf-p-' + ( design.preset || 'theme' ) ];
	const style = {};
	Object.entries( design ).forEach( ( [ key, raw ] ) => {
		let v = String( raw ?? '' ).trim();
		if ( ! v || key === 'preset' ) {
			return;
		}
		if ( key === 'scheme' ) {
			if ( v !== 'auto' ) {
				classes.push( 'opf-scheme-' + v );
			}
			return;
		}
		if ( key === 'button_width' ) {
			v = v === 'full' ? '100%' : 'auto';
		} else if ( LENGTHS.includes( key ) && /^\d+(\.\d+)?$/.test( v ) ) {
			v += 'px';
		}
		classes.push( 'opf-d-' + key );
		style[ '--opf-' + key ] = v;
	} );
	return { classes, style };
}

const set = ( value, onChange, key, v, tag ) => {
	const next = { ...value };
	if ( v === '' || v === undefined || v === null ) {
		delete next[ key ];
	} else {
		next[ key ] = v;
	}
	onChange( next, tag );
};

function Colour( { name, label, value, onChange, fallback, warning } ) {
	const own = value[ name ];
	return (
		<div className={ 'of-look__color' + ( own ? '' : ' is-theme' ) }>
			<Color label={ label } value={ own || fallback } warning={ warning } onChange={ ( v ) => set( value, onChange, name, v, 'design' + name ) } />
			{ own ? <Button small kind="ghost" onClick={ () => set( value, onChange, name, '' ) } aria-label={ sprintf( __( 'Back to the theme: %s', 'openforms' ), label ) }>{ __( 'Theme', 'openforms' ) }</Button> : <span className="of-muted">{ __( 'Inherited', 'openforms' ) }</span> }
		</div>
	);
}

function Size( { name, label, value, onChange, min, max, fallback, step = 1 } ) {
	const own = value[ name ];
	const current = own === undefined || own === '' ? fallback : parseFloat( own );
	return (
		<div className="of-look__size">
			<label htmlFor={ 'of-design-' + name }>{ label }</label>
			<input id={ 'of-design-' + name } type="range" min={ min } max={ max } step={ step } value={ current } style={ { '--p': ( ( current - min ) / ( max - min ) ) * 100 + '%' } } aria-valuetext={ own === undefined ? __( 'Theme', 'openforms' ) : current + ' px' } onChange={ ( e ) => set( value, onChange, name, Number( e.target.value ), 'design' + name ) } />
			{ own === undefined || own === '' ? <output>{ __( 'Theme', 'openforms' ) }</output> : <Button small kind="ghost" onClick={ () => set( value, onChange, name, '' ) } aria-label={ sprintf( __( '%1$s is %2$s px. Back to the theme.', 'openforms' ), label, current ) }>{ current } px ×</Button> }
		</div>
	);
}

// Lengths are saved with a unit ("8px"); the sample needs the number.
const px = ( v, fallback ) => ( v === undefined || v === '' || Number.isNaN( parseFloat( v ) ) ? fallback : parseFloat( v ) );

export function effective( design ) {
	const preset = PRESETS()[ design.preset || 'theme' ].sample;
	const accent = design.accent || preset.accent;
	const dark = design.scheme === 'dark';
	return {
		accent,
		text: design.text || ( dark ? '#f0f0f0' : '#1e1e1e' ),
		background: design.background || ( dark ? '#14181a' : preset.background ),
		field: design.field_background || ( dark ? '#1f2427' : preset.field ),
		border: design.border || ( dark ? '#8b959a' : preset.border ),
		error: design.error || ( dark ? '#ff9b93' : '#b3261e' ),
		radius: px( design.radius, preset.radius ),
		width: px( design.border_width, preset.width || 1 ),
		button: design.button_background || accent,
		buttonText: design.button_text || '#ffffff',
		buttonRadius: px( design.button_radius, px( design.radius, preset.radius ) ),
	};
}

const low = ( a, b, min ) => ( /^#[0-9a-f]{6}/i.test( a ) && /^#[0-9a-f]{6}/i.test( b ) && contrast( a, b ) < min ? sprintf( __( 'Hard to read: contrast is %1$s to 1, it should be at least %2$s to 1.', 'openforms' ), contrast( a, b ).toFixed( 1 ), min ) : '' );

export function DesignControls( { value, onChange } ) {
	const e = effective( value );
	const p = { value, onChange };
	return (
		<div className="of-stack">
			<div className="of-presets">
			<Choice tiles label={ __( 'Style', 'openforms' ) } value={ value.preset || 'theme' } onChange={ ( v ) => set( value, onChange, 'preset', v ) } options={ Object.entries( PRESETS() ).map( ( [ key, x ] ) => ( {
				value: key,
				label: x.label,
				help: x.help,
				art: <span className="of-presetart" style={ { background: x.sample.background, borderRadius: x.sample.radius / 2 } } aria-hidden="true"><i style={ { borderColor: x.sample.border, borderRadius: x.sample.radius / 2 } } /><i style={ { background: x.sample.accent, borderColor: x.sample.accent, borderRadius: x.sample.radius / 2 } } /></span>,
			} ) ) } />
			</div>
			<div className="of-stack of-look__colors">
				<Colour { ...p } name="accent" label={ __( 'Accent', 'openforms' ) } fallback={ e.accent } warning={ low( e.accent, e.background, 3 ) } />
				<Colour { ...p } name="text" label={ __( 'Text', 'openforms' ) } fallback={ e.text } warning={ low( e.text, e.background, 4.5 ) || low( e.text, e.field, 4.5 ) } />
				<Colour { ...p } name="button_background" label={ __( 'Button', 'openforms' ) } fallback={ e.button } />
				<Colour { ...p } name="button_text" label={ __( 'Button text', 'openforms' ) } fallback={ e.buttonText } warning={ low( e.buttonText, e.button, 4.5 ) } />
			</div>
			<details className="of-more">
				<summary>{ __( 'More colours', 'openforms' ) }</summary>
				<div className="of-stack of-look__colors">
					<Colour { ...p } name="background" label={ __( 'Form background', 'openforms' ) } fallback={ e.background } />
					<Colour { ...p } name="field_background" label={ __( 'Box background', 'openforms' ) } fallback={ e.field } />
					<Colour { ...p } name="border" label={ __( 'Box border', 'openforms' ) } fallback={ e.border } warning={ low( e.border, e.background, 3 ) } />
					<Colour { ...p } name="error" label={ __( 'Error messages', 'openforms' ) } fallback={ e.error } warning={ low( e.error, e.background, 4.5 ) } />
				</div>
			</details>
			<details className="of-more">
				<summary>{ __( 'Corners, spacing and letters', 'openforms' ) }</summary>
				<div className="of-stack">
					<Size { ...p } name="radius" label={ __( 'Round corners', 'openforms' ) } min={ 0 } max={ 24 } fallback={ e.radius } />
					<Size { ...p } name="border_width" label={ __( 'Border thickness', 'openforms' ) } min={ 0 } max={ 4 } fallback={ e.width } />
					<Size { ...p } name="gap" label={ __( 'Space between fields', 'openforms' ) } min={ 4 } max={ 48 } fallback={ 16 } />
					<Size { ...p } name="field_padding" label={ __( 'Space inside boxes', 'openforms' ) } min={ 2 } max={ 24 } fallback={ 10 } />
					<Size { ...p } name="font_size" label={ __( 'Text size', 'openforms' ) } min={ 12 } max={ 24 } fallback={ 16 } />
					<Size { ...p } name="button_radius" label={ __( 'Button corners', 'openforms' ) } min={ 0 } max={ 30 } fallback={ e.buttonRadius } />
					<label className="of-field">
						<span>{ __( 'Font', 'openforms' ) }</span>
						<input className="of-input" value={ value.font || '' } placeholder={ __( 'The font of the theme', 'openforms' ) } onChange={ ( ev ) => set( value, onChange, 'font', ev.target.value, 'designfont' ) } />
					</label>
					<Choice label={ __( 'Label weight', 'openforms' ) } value={ String( value.label_weight || '' ) } onChange={ ( v ) => set( value, onChange, 'label_weight', v ) } options={ [ { value: '', label: __( 'Theme', 'openforms' ) }, { value: '400', label: __( 'Regular', 'openforms' ) }, { value: '600', label: __( 'Bold', 'openforms' ) } ] } />
					<Choice label={ __( 'Button width', 'openforms' ) } value={ value.button_width || 'auto' } onChange={ ( v ) => set( value, onChange, 'button_width', v === 'auto' ? '' : v ) } options={ [ { value: 'auto', label: __( 'As wide as its text', 'openforms' ) }, { value: 'full', label: __( 'Full width', 'openforms' ) } ] } />
					<Choice label={ __( 'Light or dark', 'openforms' ) } value={ value.scheme || 'auto' } onChange={ ( v ) => set( value, onChange, 'scheme', v === 'auto' ? '' : v ) } options={ [ { value: 'auto', label: __( 'Follow the visitor', 'openforms' ) }, { value: 'light', label: __( 'Light', 'openforms' ) }, { value: 'dark', label: __( 'Dark', 'openforms' ) } ] } />
				</div>
			</details>
		</div>
	);
}

// A drawing that follows the choices; the real page is in the preview.
export function DesignSample( { design } ) {
	const e = effective( design );
	const list = [ { id: 'a', label: __( 'Your name', 'openforms' ) }, { id: 'b', label: __( 'E-mail', 'openforms' ) }, { id: 'c', label: __( 'Message', 'openforms' ), tall: true } ];
	const box = { background: e.field, border: `${ e.width }px solid ${ e.border }`, borderRadius: e.radius, padding: px( design.field_padding, 10 ) };
	return (
		<aside className="of-sample" aria-label={ __( 'Sample of the look', 'openforms' ) }>
			<p className="of-sample__note">{ __( 'Sample. The Look tab of each form shows it in your theme.', 'openforms' ) }</p>
			<div className="of-sample__form" style={ { background: e.background, color: e.text, fontFamily: design.font || undefined, fontSize: px( design.font_size, 16 ), gap: px( design.gap, 16 ) } }>
				{ list.map( ( f ) => (
					<div key={ f.id }>
						<span style={ { fontWeight: design.label_weight || 600 } }>{ f.label }</span>
						<div style={ { ...box, minHeight: f.tall ? 76 : 0 } }>&nbsp;</div>
					</div>
				) ) }
				<small style={ { color: e.error } }>{ __( 'This is how an error looks.', 'openforms' ) }</small>
				<div className="of-sample__button" style={ { background: e.button, color: e.buttonText, borderRadius: e.buttonRadius, alignSelf: design.button_width === 'full' ? 'stretch' : 'start' } }>{ __( 'Send', 'openforms' ) }</div>
			</div>
		</aside>
	);
}
