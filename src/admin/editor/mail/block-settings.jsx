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
	<Choice label={ __( 'Position', 'openforms' ) } value={ value } onChange={ onChange } options={ [
		{ value: 'start', label: __( 'Start', 'openforms' ) },
		{ value: 'center', label: __( 'Middle', 'openforms' ) },
		{ value: 'end', label: __( 'End', 'openforms' ) },
	] } />
);

export const Tint = ( { label, value, onChange, fallback } ) => (
	<div className="of-mailtint"><span>{ label }</span><ColorButton label={ label } value={ value } fallback={ fallback } onChange={ ( v ) => onChange( v.slice( 0, 7 ) ) } onReset={ () => onChange( '' ) } /></div>
);

export function Picture( { id, onPick, onRemove, small } ) {
	const file = useMedia( id > 0 ? [ id ] : [] )[ id ];
	const pick = () => pickMedia( { title: __( 'Choose a picture', 'openforms' ), type: 'image' } ).then( ( all ) => all[ 0 ] && onPick( all[ 0 ] ) );
	if ( ! ( id > 0 ) ) {
		return (
			<button type="button" className={ cx( 'of-pic of-pic--none', small && 'of-pic--small' ) } disabled={ ! canPick() } onClick={ pick }>
				<Glyph type="image" size={ 22 } />
				<span>{ canPick() ? __( 'Choose a picture', 'openforms' ) : __( 'Your account cannot add pictures', 'openforms' ) }</span>
			</button>
		);
	}
	return (
		<div className={ cx( 'of-pic', small && 'of-pic--small' ) }>
			{ file && <img src={ file.url } alt={ file.alt || '' } /> }
			{ file === null && <p className="of-mailwarn">{ __( 'This picture is no longer in the library.', 'openforms' ) }</p> }
			<div className="of-row">
				<Button small disabled={ ! canPick() } onClick={ pick }>{ __( 'Change picture', 'openforms' ) }</Button>
				<Button small kind="ghost" onClick={ onRemove }>{ __( 'Remove picture', 'openforms' ) }</Button>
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
			<Choice label={ __( 'Which answers', 'openforms' ) } value={ block.fields.length ? 'some' : 'all' } onChange={ ( v ) => set( { fields: v === 'all' ? [] : all.map( ( f ) => f.key ) } ) } options={ [
				{ value: 'all', label: __( 'All of them', 'openforms' ) },
				{ value: 'some', label: __( 'Some, in my order', 'openforms' ) },
			] } />
			{ block.fields.length > 0 && (
				<ul className="of-pickfields">
					{ chosen.map( ( key, i ) => {
						const label = fieldLabel( all.find( ( f ) => f.key === key ) );
						return (
							<li key={ key }>
								<Check label={ label } checked onChange={ () => chosen.length > 1 && set( { fields: chosen.filter( ( k ) => k !== key ) } ) } />
								<Button small kind="ghost" icon="up" aria-disabled={ i === 0 } onClick={ () => move( i, -1 ) } aria-label={ sprintf( __( 'Move “%s” up', 'openforms' ), label ) } />
								<Button small kind="ghost" icon="down" aria-disabled={ i === chosen.length - 1 } onClick={ () => move( i, 1 ) } aria-label={ sprintf( __( 'Move “%s” down', 'openforms' ), label ) } />
							</li>
						);
					} ) }
					{ all.filter( ( f ) => ! chosen.includes( f.key ) ).map( ( f ) => <li key={ f.key }><Check label={ fieldLabel( f ) } checked={ false } onChange={ () => set( { fields: [ ...chosen, f.key ] } ) } /></li> ) }
				</ul>
			) }
			<Switch label={ __( 'Show questions left empty', 'openforms' ) } checked={ block.empty } onChange={ ( empty ) => set( { empty } ) } />
		</Fragment>
	);
}

export function BlockSettings( { block, set, fields } ) {
	const align = <Align value={ block.align } onChange={ ( v ) => set( { align: v } ) } />;
	const color = <Tint label={ __( 'Colour', 'openforms' ) } value={ block.color } onChange={ ( v ) => set( { color: v } ) } />;
	const style = ( options ) => <Choice label={ __( 'Style', 'openforms' ) } value={ block.style } onChange={ ( v ) => set( { style: v } ) } options={ options } />;
	switch ( block.type ) {
		case 'heading':
			return <Fragment>
				<Choice label={ __( 'Size', 'openforms' ) } value={ block.level } onChange={ ( level ) => set( { level } ) } options={ [ { value: 1, label: __( 'Large', 'openforms' ) }, { value: 2, label: __( 'Medium', 'openforms' ) }, { value: 3, label: __( 'Small', 'openforms' ) } ] } />
				{ align }
				{ color }
			</Fragment>;
		case 'text':
			return <Fragment>
				<Choice label={ __( 'Size', 'openforms' ) } value={ block.size } onChange={ ( size ) => set( { size } ) } options={ [ { value: 'small', label: __( 'Small', 'openforms' ) }, { value: 'normal', label: __( 'Normal', 'openforms' ) }, { value: 'large', label: __( 'Large', 'openforms' ) } ] } />
				{ align }
			</Fragment>;
		case 'answers':
			return <Fragment>
				<Choice label={ __( 'Arrangement', 'openforms' ) } value={ block.layout } onChange={ ( layout ) => set( { layout } ) } options={ [ { value: 'table', label: __( 'Table', 'openforms' ) }, { value: 'cards', label: __( 'Cards', 'openforms' ) }, { value: 'plain', label: __( 'Plain list', 'openforms' ) } ] } />
				<AnswerPicker block={ block } fields={ fields } set={ set } />
			</Fragment>;
		case 'button':
			return <Fragment>
				<UrlText label={ __( 'Where it leads', 'openforms' ) } value={ block.url } fields={ fields } onChange={ ( url ) => set( { url }, 'url' ) } />
				{ style( [ { value: 'filled', label: __( 'Filled', 'openforms' ) }, { value: 'outline', label: __( 'Outline', 'openforms' ) } ] ) }
				{ align }
				<Switch label={ __( 'As wide as the e-mail', 'openforms' ) } checked={ block.wide } onChange={ ( wide ) => set( { wide } ) } />
				{ color }
			</Fragment>;
		case 'image':
			return <Fragment>
				<Text label={ __( 'What the picture shows', 'openforms' ) } help={ __( 'Read aloud, and shown when pictures are switched off.', 'openforms' ) } value={ block.alt } onChange={ ( alt ) => set( { alt }, 'alt' ) } />
				<UrlText optional label={ __( 'Link', 'openforms' ) } value={ block.url } fields={ fields } onChange={ ( url ) => set( { url }, 'url' ) } />
				<Num label={ __( 'Width, in percent', 'openforms' ) } min="10" max="100" value={ block.width } onChange={ ( width ) => set( { width }, 'width' ) } />
				{ align }
			</Fragment>;
		case 'divider':
			return <Fragment>
				{ style( [ { value: 'solid', label: __( 'Thin', 'openforms' ) }, { value: 'dashed', label: __( 'Dashed', 'openforms' ) }, { value: 'thick', label: __( 'Thick', 'openforms' ) } ] ) }
				{ color }
			</Fragment>;
		case 'spacer':
			return <Num label={ __( 'Height, in pixels', 'openforms' ) } min="4" max="120" value={ block.height } onChange={ ( height ) => set( { height }, 'height' ) } />;
		case 'social':
			return align;
		case 'columns':
			return <Fragment>
				<Choice label={ __( 'Columns', 'openforms' ) } value={ block.columns.length } onChange={ ( n ) => n !== block.columns.length && set( { columns: n === 3 ? [ ...block.columns, [] ] : [ block.columns[ 0 ], block.columns.slice( 1 ).flat() ] } ) } options={ [ { value: 2, label: '2' }, { value: 3, label: '3' } ] } />
				<Choice label={ __( 'Widths', 'openforms' ) } value={ block.split } onChange={ ( split ) => set( { split } ) } options={ [ { value: 'equal', label: __( 'Equal', 'openforms' ) }, { value: 'start', label: __( 'First is wider', 'openforms' ) }, { value: 'end', label: __( 'Last is wider', 'openforms' ) } ] } />
			</Fragment>;
	}
	return null;
}
