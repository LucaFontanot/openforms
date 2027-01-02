// The settings of one block, under the block itself.
import { h, Fragment, __, sprintf } from '../../wp';
import { Button, Choice, Check, Text, Num, Switch, cx } from '../../ui';
import { ColorButton } from '../../ui/color-picker';
import { fieldLabel } from '../model';
import { UrlText } from './rich-menus';
import { answerFields, canPick, pickMedia } from './helpers';
import { useMedia } from './media';

const DRAWN = {
	heading: 'M6 5v14M18 5v14M6 12h12',
	text: 'M4 6h16M4 11h16M4 16h10',
	answers: 'M4 5h16v14H4zM4 10h16M4 14.500h16M10 5v14',
	button: 'M3 8h18v8H3zM8 12h8',
	image: 'M4 5h16v14H4zM8 10h.01M4 17l5-5 4 4 3-3 4 4',
	columns: 'M4 5h7v14H4zM13 5h7v14h-7z',
	divider: 'M4 12h16',
	spacer: 'M12 5v14M9 8l3-3 3 3M9 16l3 3 3-3',
	signature: 'M4 16c3-9 5-11 6-9s-3 8-1 8 3-5 4.500-5 0 4 2 4 2-1 4.500-1M4 20h16',
	social: 'M7 12a2.500 2.500 0 1 0-5 0 2.500 2.500 0 0 0 5 0zM21 6a2.500 2.500 0 1 0-5 0 2.500 2.500 0 0 0 5 0zM21 18a2.500 2.500 0 1 0-5 0 2.500 2.500 0 0 0 5 0zM6.800 10.800l9.400-3.700M6.800 13.200l9.400 3.700',
};
export const Glyph = ( { type, size = 20 } ) => <svg width={ size } height={ size } viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={ DRAWN[ type ] } /></svg>;

const Align = ( { value, onChange } ) => (
	<Choice label={ __( 'Position', 'liberonda-forms' ) } value={ value } onChange={ onChange } options={ [
		{ value: 'start', label: __( 'Start', 'liberonda-forms' ) },
		{ value: 'center', label: __( 'Middle', 'liberonda-forms' ) },
		{ value: 'end', label: __( 'End', 'liberonda-forms' ) },
	] } />
);

export const Tint = ( { label, value, onChange, fallback } ) => (
	<div className="lbf-a-mailtint"><span>{ label }</span><ColorButton label={ label } value={ value } fallback={ fallback } onChange={ ( v ) => onChange( v.slice( 0, 7 ) ) } onReset={ () => onChange( '' ) } /></div>
);

export function Picture( { id, onPick, onRemove, small } ) {
	const file = useMedia( id > 0 ? [ id ] : [] )[ id ];
	const pick = () => pickMedia( { title: __( 'Choose a picture', 'liberonda-forms' ), type: 'image' } ).then( ( all ) => all[ 0 ] && onPick( all[ 0 ] ) );
	if ( ! ( id > 0 ) ) {
		return (
			<button type="button" className={ cx( 'lbf-a-pic lbf-a-pic--none', small && 'lbf-a-pic--small' ) } disabled={ ! canPick() } onClick={ pick }>
				<Glyph type="image" size={ 22 } />
				<span>{ canPick() ? __( 'Choose a picture', 'liberonda-forms' ) : __( 'Your account cannot add pictures', 'liberonda-forms' ) }</span>
			</button>
		);
	}
	return (
		<div className={ cx( 'lbf-a-pic', small && 'lbf-a-pic--small' ) }>
			{ file && <img src={ file.url } alt={ file.alt || '' } /> }
			{ file === null && <p className="lbf-a-mailwarn">{ __( 'This picture is no longer in the library.', 'liberonda-forms' ) }</p> }
			<div className="lbf-a-row">
				<Button small disabled={ ! canPick() } onClick={ pick }>{ __( 'Change picture', 'liberonda-forms' ) }</Button>
				<Button small kind="ghost" onClick={ onRemove }>{ __( 'Remove picture', 'liberonda-forms' ) }</Button>
			</div>
		</div>
	);
}

function AnswerPicker( { block, fields, set } ) {
	const all = answerFields( fields );
	const chosen = block.fields.filter( ( k ) => all.some( ( f ) => f.key === k ) );
	const move = ( i, by ) => {
		if ( i + by < 0 || i + by >= chosen.length ) {
			return;
		}
		const next = chosen.slice();
		next.splice( i + by, 0, next.splice( i, 1 )[ 0 ] );
		set( { fields: next } );
	};
	return (
		<Fragment>
			<Choice label={ __( 'Which answers', 'liberonda-forms' ) } value={ block.fields.length ? 'some' : 'all' } onChange={ ( v ) => set( { fields: v === 'all' ? [] : all.map( ( f ) => f.key ) } ) } options={ [
				{ value: 'all', label: __( 'All of them', 'liberonda-forms' ) },
				{ value: 'some', label: __( 'Some, in my order', 'liberonda-forms' ) },
			] } />
			{ block.fields.length > 0 && (
				<ul className="lbf-a-pickfields">
					{ chosen.map( ( key, i ) => {
						const label = fieldLabel( all.find( ( f ) => f.key === key ) );
						return (
							<li key={ key }>
								<Check label={ label } checked onChange={ () => chosen.length > 1 && set( { fields: chosen.filter( ( k ) => k !== key ) } ) } />
								<Button small kind="ghost" icon="up" aria-disabled={ i === 0 } onClick={ () => move( i, -1 ) } aria-label={ sprintf( __( 'Move “%s” up', 'liberonda-forms' ), label ) } />
								<Button small kind="ghost" icon="down" aria-disabled={ i === chosen.length - 1 } onClick={ () => move( i, 1 ) } aria-label={ sprintf( __( 'Move “%s” down', 'liberonda-forms' ), label ) } />
							</li>
						);
					} ) }
					{ all.filter( ( f ) => ! chosen.includes( f.key ) ).map( ( f ) => <li key={ f.key }><Check label={ fieldLabel( f ) } checked={ false } onChange={ () => set( { fields: [ ...chosen, f.key ] } ) } /></li> ) }
				</ul>
			) }
			<Switch label={ __( 'Show questions left empty', 'liberonda-forms' ) } checked={ block.empty } onChange={ ( empty ) => set( { empty } ) } />
		</Fragment>
	);
}

export function BlockSettings( { block, set, fields } ) {
	const align = <Align value={ block.align } onChange={ ( v ) => set( { align: v } ) } />;
	const color = <Tint label={ __( 'Colour', 'liberonda-forms' ) } value={ block.color } onChange={ ( v ) => set( { color: v } ) } />;
	const style = ( options ) => <Choice label={ __( 'Style', 'liberonda-forms' ) } value={ block.style } onChange={ ( v ) => set( { style: v } ) } options={ options } />;
	switch ( block.type ) {
		case 'heading':
			return <Fragment>
				<Choice label={ __( 'Size', 'liberonda-forms' ) } value={ block.level } onChange={ ( level ) => set( { level } ) } options={ [ { value: 1, label: __( 'Large', 'liberonda-forms' ) }, { value: 2, label: __( 'Medium', 'liberonda-forms' ) }, { value: 3, label: __( 'Small', 'liberonda-forms' ) } ] } />
				{ align }
				{ color }
			</Fragment>;
		case 'text':
			return <Fragment>
				<Choice label={ __( 'Size', 'liberonda-forms' ) } value={ block.size } onChange={ ( size ) => set( { size } ) } options={ [ { value: 'small', label: __( 'Small', 'liberonda-forms' ) }, { value: 'normal', label: __( 'Normal', 'liberonda-forms' ) }, { value: 'large', label: __( 'Large', 'liberonda-forms' ) } ] } />
				{ align }
			</Fragment>;
		case 'answers':
			return <Fragment>
				<Choice label={ __( 'Arrangement', 'liberonda-forms' ) } value={ block.layout } onChange={ ( layout ) => set( { layout } ) } options={ [ { value: 'table', label: __( 'Table', 'liberonda-forms' ) }, { value: 'cards', label: __( 'Cards', 'liberonda-forms' ) }, { value: 'plain', label: __( 'Plain list', 'liberonda-forms' ) } ] } />
				<AnswerPicker block={ block } fields={ fields } set={ set } />
			</Fragment>;
		case 'button':
			return <Fragment>
				<UrlText label={ __( 'Where it leads', 'liberonda-forms' ) } value={ block.url } fields={ fields } onChange={ ( url ) => set( { url }, 'url' ) } />
				{ style( [ { value: 'filled', label: __( 'Filled', 'liberonda-forms' ) }, { value: 'outline', label: __( 'Outline', 'liberonda-forms' ) } ] ) }
				{ align }
				<Switch label={ __( 'As wide as the e-mail', 'liberonda-forms' ) } checked={ block.wide } onChange={ ( wide ) => set( { wide } ) } />
				{ color }
			</Fragment>;
		case 'image':
			return <Fragment>
				<Text label={ __( 'What the picture shows', 'liberonda-forms' ) } help={ __( 'Read aloud, and shown when pictures are switched off.', 'liberonda-forms' ) } value={ block.alt } onChange={ ( alt ) => set( { alt }, 'alt' ) } />
				<UrlText optional label={ __( 'Link', 'liberonda-forms' ) } value={ block.url } fields={ fields } onChange={ ( url ) => set( { url }, 'url' ) } />
				<Num label={ __( 'Width, in percent', 'liberonda-forms' ) } min="10" max="100" value={ block.width } onChange={ ( width ) => set( { width }, 'width' ) } />
				{ align }
			</Fragment>;
		case 'divider':
			return <Fragment>
				{ style( [ { value: 'solid', label: __( 'Thin', 'liberonda-forms' ) }, { value: 'dashed', label: __( 'Dashed', 'liberonda-forms' ) }, { value: 'thick', label: __( 'Thick', 'liberonda-forms' ) } ] ) }
				{ color }
			</Fragment>;
		case 'spacer':
			return <Num label={ __( 'Height, in pixels', 'liberonda-forms' ) } min="4" max="120" value={ block.height } onChange={ ( height ) => set( { height }, 'height' ) } />;
		case 'social':
			return align;
		case 'columns':
			return <Fragment>
				<Choice label={ __( 'Columns', 'liberonda-forms' ) } value={ block.columns.length } onChange={ ( n ) => n !== block.columns.length && set( { columns: n === 3 ? [ ...block.columns, [] ] : [ block.columns[ 0 ], block.columns.slice( 1 ).flat() ] } ) } options={ [ { value: 2, label: '2' }, { value: 3, label: '3' } ] } />
				<Choice label={ __( 'Widths', 'liberonda-forms' ) } value={ block.split } onChange={ ( split ) => set( { split } ) } options={ [ { value: 'equal', label: __( 'Equal', 'liberonda-forms' ) }, { value: 'start', label: __( 'First is wider', 'liberonda-forms' ) }, { value: 'end', label: __( 'Last is wider', 'liberonda-forms' ) } ] } />
			</Fragment>;
	}
	return null;
}
