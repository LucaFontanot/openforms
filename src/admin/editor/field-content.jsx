// What a field asks: its words, its choices, its boxes, its limits.
import { h, Fragment, __ } from '../wp';
import { Text, Area, Switch, Choice } from '../ui';
import { Fold, Item } from '../ui/fold';
import { IconPicker } from '../ui/icon-picker';
import { DefaultValue } from './default-value';
import { Setting, applies } from './setting';
import { Options } from './options';
import { Parts, partSettings } from './field-parts';
import { traits } from './field-traits';
import { boot } from '../api';
import { Closed } from './after/download';
import { groupOf, isGroup, scope } from './inside';
import { GroupFields } from './group-fields';

// What makes sense once in a form only, as Repeater\Rows::inner().
const ONCE = [ 'total', 'one_of', 'from_user' ];

const Group = ( { id, title, icon, open, items } ) => items.length > 0 && <Fold id={ 'field-' + id } title={ title } icon={ icon } open={ open }>{ items }</Fold>;

export function Settings( { list, field, doc, set, issues = [] } ) {
	// A parameter of the address that the site reads itself.
	const reserved = issues.find( ( i ) => i.code === 'reserved_parameter' && i.field === field.key );
	const group = groupOf( doc.fields, field.id );
	return list.filter( ( s ) => ! group || ! ONCE.includes( s.key ) ).map( ( s ) => (
		<Item key={ field.id + s.key } words={ s.label + ' ' + ( s.help || '' ) }>
			<Setting item={ s } doc={ doc } error={ s.key === 'param' && reserved ? reserved.message : '' } value={ field[ s.key ] } field={ field } fields={ scope( doc.fields, field ) } onChange={ ( v ) => set( { [ s.key ]: v }, s.key ) } />
		</Item>
	) );
}

export function Content( { doc, change, field, actions, published, issues, set } ) {
	const t = traits( field );
	const taken = partSettings( field );
	const of = ( ...groups ) => t.settings.filter( ( s ) => groups.includes( s.group || 'content' ) && ! taken.includes( s.key ) && applies( s, field, t.all ) );
	const show = ( list ) => ( list.length ? Settings( { list, field, doc, set, issues } ) : [] );
	const source = field.source || 'default';
	const hidden = ( field.label_position || '' ) === 'hidden';
	const row = ( key, words, control ) => <Item key={ key } words={ words }>{ control }</Item>;
	const words = [
		! t.wordless && row( 'label', __( 'Label Text Title', 'openforms' ), t.consent ? (
			<Area label={ __( 'Text next to the box', 'openforms' ) } help={ __( 'Write a link as [privacy policy](privacy), [terms](terms) or [read this](https://…).', 'openforms' ) } value={ field.label } onChange={ ( v ) => set( { label: v }, 'label' ) } />
		) : (
			<Text label={ t.page ? __( 'Page title', 'openforms' ) : t.section ? __( 'Section title', 'openforms' ) : __( 'Label', 'openforms' ) } value={ field.label } placeholder={ t.page ? __( 'New page', 'openforms' ) : t.section ? t.name : undefined } onChange={ ( v ) => set( { label: v }, 'label' ) } />
		) ),
		t.asks && ! t.consent && row( 'hide', __( 'Hide the label', 'openforms' ), <Switch label={ __( 'Hide the label', 'openforms' ) } help={ hidden ? __( 'Screen readers still say it.', 'openforms' ) : undefined } checked={ hidden } onChange={ ( v ) => set( { label_position: v ? 'hidden' : '' } ) } /> ),
		t.asks && ! [ 'calculation', 'serial', 'payment' ].includes( field.type ) && row( 'required', __( 'Required', 'openforms' ), <Switch label={ __( 'Required', 'openforms' ) } checked={ field.required } onChange={ ( v ) => set( { required: v } ) } /> ),
		...show( of( 'content' ) ),
		t.hidden && ( source === 'default' || source === 'param' ) && row( 'default', __( 'Value', 'openforms' ), <DefaultValue field={ field } label={ source === 'param' ? __( 'Value when the address has none', 'openforms' ) : __( 'Value', 'openforms' ) } onChange={ ( v ) => set( { default: v }, 'def' ) } /> ),
		t.typed && row( 'placeholder', __( 'Placeholder example', 'openforms' ), <Text label={ __( 'Placeholder', 'openforms' ) } help={ __( 'Grey example text inside the box.', 'openforms' ) } value={ field.placeholder } onChange={ ( v ) => set( { placeholder: v }, 'ph' ) } /> ),
	].filter( Boolean );
	const help = t.asks && ! t.consent ? [
		row( 'help', __( 'Help text', 'openforms' ), <Text label={ __( 'Help text', 'openforms' ) } value={ field.help } onChange={ ( v ) => set( { help: v }, 'help' ) } /> ),
		row( 'where', __( 'Place of the help text', 'openforms' ), <Choice label={ __( 'Place of the help text', 'openforms' ) } value={ field.help_position || 'below' } onChange={ ( v ) => set( { help_position: v } ) } options={ [ { value: 'above', label: __( 'Above the box', 'openforms' ) }, { value: 'below', label: __( 'Below the box', 'openforms' ) } ] } /> ),
		row( 'tooltip', __( 'Tooltip', 'openforms' ), <Text label={ __( 'Tooltip', 'openforms' ) } help={ __( 'Longer advice behind a question mark beside the label.', 'openforms' ) } value={ field.tooltip } onChange={ ( v ) => set( { tooltip: v }, 'tooltip' ) } /> ),
	] : [];
	const places = [
		...( t.inside ? [ { value: 'start', label: __( 'In the box, before', 'openforms' ) }, { value: 'end', label: __( 'In the box, after', 'openforms' ) } ] : [] ),
		{ value: 'label', label: __( 'Beside the label', 'openforms' ) },
	];
	const place = places.some( ( p ) => p.value === field.icon_position ) ? field.icon_position : places[ 0 ].value;
	const icon = t.iconic ? [
		row( 'icon', __( 'Icon picture symbol', 'openforms' ), <div className="of-line"><span className="of-line__name">{ __( 'Icon', 'openforms' ) }</span><IconPicker value={ field.icon } label={ __( 'Icon', 'openforms' ) } onChange={ ( v ) => set( { icon: v, ...( v && field.icon_position !== place ? { icon_position: place } : {} ) } ) } /></div> ),
		field.icon && t.asks && places.length > 1 && row( 'place', __( 'Place of the icon', 'openforms' ), <Choice label={ __( 'Place of the icon', 'openforms' ) } value={ place } onChange={ ( v ) => set( { icon_position: v } ) } options={ places } /> ),
	].filter( Boolean ) : [];
	const names = t.named ? show( of( 'look' ).filter( ( s ) => s.key === 'sub_labels' ) ) : [];
	return (
		<Fragment>
			{ [ 'file', 'signature' ].includes( field.type ) && boot().can.manage_settings && <Closed answers /> }
			{ isGroup( field ) && <Fold id="field-inside" title={ __( 'Fields of each one', 'openforms' ) } icon="repeat" open><Item words={ __( 'Fields of each one inside group rows', 'openforms' ) }><GroupFields doc={ doc } field={ field } actions={ actions } /></Item></Fold> }
			<Group id="words" title={ t.asks ? __( 'Question', 'openforms' ) : __( 'Content', 'openforms' ) } icon="text" open items={ words } />
			{ ( t.boxed || names.length > 0 ) && <Fold id="field-boxes" title={ __( 'Boxes', 'openforms' ) } icon="split">{ [ ...names, row( 'parts', __( 'Boxes names label placeholder', 'openforms' ), <Parts field={ field } set={ set } /> ) ] }</Fold> }
			<Group id="choices" title={ t.options ? __( 'Choices', 'openforms' ) : t.name } icon="checkboxes" open items={ [ t.options && row( 'options', __( 'Choices options list', 'openforms' ), <Options key={ field.id } doc={ doc } change={ change } field={ field } published={ published } /> ), ...show( of( 'choices' ) ) ].filter( Boolean ) } />
			<Group id="help" title={ __( 'Help', 'openforms' ) } icon="info" open={ false } items={ help } />
			<Group id="icon" title={ __( 'Icon', 'openforms' ) } icon="star" open={ false } items={ icon } />
			<Group id="format" title={ __( 'Format', 'openforms' ) } icon="mask" open={ false } items={ show( of( 'format' ) ) } />
			<Group id="limits" title={ __( 'Limits', 'openforms' ) } icon="shield" open={ false } items={ show( of( 'limits' ) ) } />
		</Fragment>
	);
}
