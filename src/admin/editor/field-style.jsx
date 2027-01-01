// How one field looks, when it should not look like the rest of the form.
import { h, Fragment, useState, __, sprintf } from '../wp';
import { boot } from '../api';
import { Button, Select, toast } from '../ui';
import { Drop } from '../ui/popover';
import { Fold, Item } from '../ui/fold';
import { TokenGroups } from '../look/groups';
import { layered, rows } from '../look/tokens';
import { applies } from './setting';
import { Settings } from './field-content';
import { traits } from './field-traits';
import { WIDTH_NAMES } from './card';
import { fieldLabel } from './model';
import { flat, mapFields, editField } from './inside';

// The style that was copied, for as long as the panel is open.
let copied = null;
const map = ( v ) => ( v && ! Array.isArray( v ) ? v : {} );

export function Style( { doc, change, field, set } ) {
	const t = traits( field );
	const [ , again ] = useState( 0 );
	const style = map( field.style );
	const count = Object.keys( style ).length;
	const under = layered( boot().design, doc.design );
	const layout = t.settings.filter( ( s ) => s.group === 'look' && ! ( t.named && s.key === 'sub_labels' ) && applies( s, field, t.all ) );
	const others = flat( doc.fields ).filter( ( f ) => f.id !== field.id && traits( f ).looks.length );
	const give = ( targets ) => {
		change( { ...doc, fields: mapFields( doc.fields, ( f ) => ( targets.some( ( x ) => x.id === f.id ) ? { ...f, style: { ...style } } : f ) ) } );
		toast( sprintf( __( 'Style given to %d fields', 'openforms' ), targets.length ) );
	};
	const same = others.filter( ( f ) => f.type === field.type );
	// Choices of this field become those of the form, which every field follows.
	const toForm = () => {
		change( { ...doc, design: { ...map( doc.design ), ...style }, fields: editField( doc.fields, field.id, ( f ) => ( { ...f, style: {} } ) ) } );
		toast( __( 'This is now the style of the whole form', 'openforms' ) );
	};
	return (
		<Fragment>
			<div className="of-styletools">
				<Button small kind="ghost" icon="copy" disabled={ ! count } onClick={ () => {
					copied = { ...style };
					again( ( n ) => n + 1 );
					toast( sprintf( __( 'Style of “%s” copied', 'openforms' ), fieldLabel( field ) ) );
				} }>{ __( 'Copy', 'openforms' ) }</Button>
				<Button small kind="ghost" icon="paste" disabled={ ! copied } onClick={ () => set( { style: { ...copied } } ) }>{ __( 'Paste', 'openforms' ) }</Button>
				<Drop label={ __( 'Use this style elsewhere', 'openforms' ) } width={ 260 } button={ ( p ) => <Button small kind="ghost" icon="wand" disabled={ ! count } { ...p }>{ __( 'Apply to', 'openforms' ) }</Button> }>
					{ ( close ) => (
						<ul className="of-ready">
							{ same.length > 0 && <li><button type="button" onClick={ () => {
								close();
								give( same );
							} }><b>{ sprintf( __( 'All fields like this one (%d)', 'openforms' ), same.length + 1 ) }</b></button></li> }
							{ others.length > 0 && <li><button type="button" onClick={ () => {
								close();
								give( others );
							} }><b>{ __( 'All fields', 'openforms' ) }</b></button></li> }
							<li><button type="button" onClick={ () => {
								close();
								toForm();
							} }><b>{ __( 'The whole form', 'openforms' ) }</b><small>{ __( 'Becomes the design that fields follow', 'openforms' ) }</small></button></li>
						</ul>
					) }
				</Drop>
				<Button small kind="ghost" icon="reset" disabled={ ! count } onClick={ () => set( { style: {} } ) }>{ __( 'Reset', 'openforms' ) }</Button>
			</div>
			{ ( t.sized || layout.length > 0 ) && (
				<Fold id="field-layout" title={ __( 'Layout', 'openforms' ) } icon="split">
					{ t.sized && <Item words={ __( 'Width', 'openforms' ) }><Select label={ __( 'Width', 'openforms' ) } inline value={ field.width || 'full' } onChange={ ( v ) => set( { width: v } ) } options={ Object.entries( WIDTH_NAMES() ).map( ( [ value, label ] ) => ( { value, label } ) ) } /></Item> }
					{ t.asks && ! t.consent && (
						<Item words={ __( 'Label position', 'openforms' ) }>
							<Select label={ __( 'Label position', 'openforms' ) } inline value={ field.label_position } onChange={ ( v ) => set( { label_position: v } ) } options={ [
								{ value: '', label: __( 'Same as the form', 'openforms' ) },
								{ value: 'top', label: __( 'Above', 'openforms' ) },
								{ value: 'side', label: __( 'Beside', 'openforms' ) },
								{ value: 'inside', label: __( 'Inside the box', 'openforms' ) },
								{ value: 'hidden', label: __( 'Hidden', 'openforms' ) },
							] } />
						</Item>
					) }
					<Settings list={ layout } field={ field } doc={ doc } set={ set } />
				</Fold>
			) }
			{ t.looks.length > 0 && rows().length > 0 && <TokenGroups scope="field" name="fieldlook" only={ t.looks } open={ [ 'box' ] } design={ style } under={ under } onChange={ ( next, key ) => set( { style: next }, 'style' + key ) } /> }
		</Fragment>
	);
}
