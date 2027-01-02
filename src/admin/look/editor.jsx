// The controls of a design, for one form and for the whole site.
import { h, Fragment, useState, __ } from '../wp';
import { boot } from '../api';
import { Button, Icon, Choice, Confirm, toast } from '../ui';
import { Drop } from '../ui/popover';
import { ColorButton, solidOf } from '../ui/color-picker';
import { Find, Fold, Item, Jump } from '../ui/fold';
import { harmony, near } from '../ui/colour';
import { TokenGroups } from './groups';
import { Gallery } from './gallery';
import { SaveDesign, DesignFile, FromForm, CssBox, mayCss } from './share';
import { layered, inherited, presets } from './tokens';

const map = ( v ) => ( v && ! Array.isArray( v ) ? v : {} );

export function DesignEditor( { value, onChange, css, onCss, site, formId, jump } ) {
	const design = map( value );
	const [ text, setText ] = useState( '' );
	const [ dialog, setDialog ] = useState( '' );
	const under = layered( site ? {} : boot().design, { preset: design.preset, ...( design.scheme ? { scheme: design.scheme } : {} ) } );
	const own = Object.keys( design ).filter( ( k ) => k !== 'preset' ).length;
	const now = ( presets().find( ( p ) => p.id === ( design.preset || ( ! site && map( boot().design ).preset ) || 'theme' ) ) || {} ).label;
	const scheme = design.scheme || under.scheme || 'auto';
	const accent = design.accent || inherited( 'accent', under );
	const q = text.trim().toLowerCase();
	const brand = ( colour, kind ) => onChange( { ...design, ...( kind ? { scheme: kind } : {} ), ...harmony( solidOf( colour ), kind || scheme ) }, 'brand' );
	// The palette made for light or dark goes with it. Colours chosen by hand stay.
	const asPage = () => {
		const made = harmony( solidOf( design.accent ), scheme );
		onChange( { ...Object.fromEntries( Object.entries( design ).filter( ( [ key, v ] ) => key === 'accent' || ! made[ key ] || ! near( made[ key ], v ) ) ), scheme: 'auto' }, 'brand' );
	};
	const pick = ( p ) => {
		const before = design;
		onChange( p.own ? { ...p.design } : { preset: p.id } );
		// Choices made by hand would hide the new look: they go, and can come back.
		if ( own ) {
			toast( __( 'Your own colours and sizes made room for the new design', 'liberonda-forms' ), 'ok', { label: __( 'Undo', 'liberonda-forms' ), run: () => onChange( before ) } );
		}
	};
	const colour = design.accent || accent;
	return (
		<div className="lbf-a-designer">
			<h2 className="screen-reader-text">{ __( 'Design settings', 'liberonda-forms' ) }</h2>
			<div className="lbf-a-designer__top">
				<div className="lbf-a-inspector__find">
					<Icon name="search" size={ 16 } />
					<input type="search" className="lbf-a-input" value={ text } placeholder={ __( 'Search: corners, shadow, button…', 'liberonda-forms' ) } aria-label={ __( 'Search the design settings', 'liberonda-forms' ) } onChange={ ( e ) => setText( e.target.value ) } />
				</div>
				<Drop label={ __( 'More for this design', 'liberonda-forms' ) } width={ 270 } button={ ( p ) => <Button kind="ghost" icon="more" aria-label={ __( 'More for this design', 'liberonda-forms' ) } title={ __( 'Save, export, copy, reset', 'liberonda-forms' ) } { ...p } /> }>
					{ ( close ) => {
						const item = ( icon, label, run, off ) => <li><button type="button" disabled={ off } onClick={ () => {
							close();
							run();
						} }><Icon name={ icon } size={ 18 } /><b>{ label }</b></button></li>;
						return (
							<ul className="lbf-a-ready lbf-a-ready--icons">
								{ item( 'star', __( 'Save as a ready design', 'liberonda-forms' ), () => setDialog( 'save' ), ! Object.keys( design ).length ) }
								{ item( 'download', __( 'Export or import', 'liberonda-forms' ), () => setDialog( 'file' ) ) }
								{ boot().can.manage_forms && item( 'copy', __( 'Copy from another form', 'liberonda-forms' ), () => setDialog( 'form' ) ) }
								{ item( 'reset', __( 'Start again', 'liberonda-forms' ), () => setDialog( 'reset' ), ! Object.keys( design ).length ) }
							</ul>
						);
					} }
				</Drop>
			</div>
			<Jump.Provider value={ jump }>
				<Find.Provider value={ q }>
					<div className={ 'lbf-a-designer__body' + ( q ? ' is-searching' : '' ) }>
						<Fold id="look-start" title={ __( 'Quick start', 'liberonda-forms' ) } icon="wand">
							<Item words={ __( 'Brand colour palette accent light dark', 'liberonda-forms' ) }>
								<div className="lbf-a-brandcolour">
									<div>
										<strong id="lbf-a-brand">{ __( 'Your brand colour', 'liberonda-forms' ) }</strong>
										<p className="lbf-a-field__help">{ __( 'One colour makes the whole palette, with text that stays easy to read.', 'liberonda-forms' ) }</p>
									</div>
									<ColorButton value={ colour } fallback="#0f4a3c" label={ __( 'Your brand colour', 'liberonda-forms' ) } onChange={ ( c ) => brand( c ) } />
								</div>
								<Choice label={ __( 'Light or dark', 'liberonda-forms' ) } value={ scheme } onChange={ ( v ) => ( ! design.accent ? onChange( { ...design, scheme: v } ) : v === 'auto' ? asPage() : brand( design.accent, v ) ) } options={ [ { value: 'auto', label: __( 'As the page', 'liberonda-forms' ) }, { value: 'light', label: __( 'Light', 'liberonda-forms' ) }, { value: 'dark', label: __( 'Dark', 'liberonda-forms' ) } ] } />
							</Item>
						</Fold>
						<Fold id="look-ready" title={ __( 'Ready designs', 'liberonda-forms' ) } icon="palette" note={ now }>
							<Item words={ __( 'Ready designs presets themes', 'liberonda-forms' ) + ' ' + presets().map( ( p ) => p.label ).join( ' ' ) }><Gallery value={ design } onPick={ pick } /></Item>
						</Fold>
						<TokenGroups design={ design } under={ under } name="look" onChange={ ( next, key ) => onChange( next, 'design' + key ) } />
						{ onCss && mayCss() && <Fold id="look-css" title={ __( 'Your CSS', 'liberonda-forms' ) } icon="html" open={ false } note={ css ? <span className="lbf-a-fold__count">1</span> : null }><Item words={ __( 'CSS code classes', 'liberonda-forms' ) }><CssBox site={ site } value={ css || '' } onChange={ onCss } /></Item></Fold> }
						{ q && <p className="lbf-a-inspector__none lbf-a-muted">{ __( 'No setting has that name. Try a simpler word.', 'liberonda-forms' ) }</p> }
					</div>
				</Find.Provider>
			</Jump.Provider>
			{ dialog === 'save' && <SaveDesign design={ design } onClose={ () => setDialog( '' ) } /> }
			{ dialog === 'file' && <DesignFile design={ design } onUse={ ( d ) => onChange( d ) } onClose={ () => setDialog( '' ) } /> }
			{ dialog === 'form' && <FromForm formId={ formId } onUse={ ( d ) => onChange( d ) } onClose={ () => setDialog( '' ) } /> }
			{ dialog === 'reset' && (
				<Confirm title={ __( 'Start again?', 'liberonda-forms' ) } action={ __( 'Remove my changes', 'liberonda-forms' ) } onClose={ () => setDialog( '' ) } onConfirm={ () => {
					onChange( {} );
					setDialog( '' );
				} }>
					<p>{ site ? __( 'All forms go back to the look of your theme.', 'liberonda-forms' ) : __( 'The form goes back to the design of the site. Styles of single fields stay.', 'liberonda-forms' ) }</p>
				</Confirm>
			) }
		</div>
	);
}
