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
		! t.wordless && row( 'label', __( 'Label Text Title', 'liberonda-forms' ), t.consent ? (
			<Area label={ __( 'Text next to the box', 'liberonda-forms' ) } help={ __( 'Write a link as [privacy policy](privacy), [terms](terms) or [read this](https://…).', 'liberonda-forms' ) } value={ field.label } onChange={ ( v ) => set( { label: v }, 'label' ) } />
		) : (
			<Text label={ t.page ? __( 'Page title', 'liberonda-forms' ) : t.section ? __( 'Section title', 'liberonda-forms' ) : __( 'Label', 'liberonda-forms' ) } value={ field.label } placeholder={ t.page ? __( 'New page', 'liberonda-forms' ) : t.section ? t.name : undefined } onChange={ ( v ) => set( { label: v }, 'label' ) } />
		) ),
		t.asks && ! t.consent && row( 'hide', __( 'Hide the label', 'liberonda-forms' ), <Switch label={ __( 'Hide the label', 'liberonda-forms' ) } help={ hidden ? __( 'Screen readers still say it.', 'liberonda-forms' ) : undefined } checked={ hidden } onChange={ ( v ) => set( { label_position: v ? 'hidden' : '' } ) } /> ),
		t.asks && ! [ 'calculation', 'serial', 'payment' ].includes( field.type ) && row( 'required', __( 'Required', 'liberonda-forms' ), <Switch label={ __( 'Required', 'liberonda-forms' ) } checked={ field.required } onChange={ ( v ) => set( { required: v } ) } /> ),
		...show( of( 'content' ) ),
		t.hidden && ( source === 'default' || source === 'param' ) && row( 'default', __( 'Value', 'liberonda-forms' ), <DefaultValue field={ field } label={ source === 'param' ? __( 'Value when the address has none', 'liberonda-forms' ) : __( 'Value', 'liberonda-forms' ) } onChange={ ( v ) => set( { default: v }, 'def' ) } /> ),
		t.typed && row( 'placeholder', __( 'Placeholder example', 'liberonda-forms' ), <Text label={ __( 'Placeholder', 'liberonda-forms' ) } help={ __( 'Grey example text inside the box.', 'liberonda-forms' ) } value={ field.placeholder } onChange={ ( v ) => set( { placeholder: v }, 'ph' ) } /> ),
	].filter( Boolean );
	const help = t.asks && ! t.consent ? [
		row( 'help', __( 'Help text', 'liberonda-forms' ), <Text label={ __( 'Help text', 'liberonda-forms' ) } value={ field.help } onChange={ ( v ) => set( { help: v }, 'help' ) } /> ),
		row( 'where', __( 'Place of the help text', 'liberonda-forms' ), <Choice label={ __( 'Place of the help text', 'liberonda-forms' ) } value={ field.help_position || 'below' } onChange={ ( v ) => set( { help_position: v } ) } options={ [ { value: 'above', label: __( 'Above the box', 'liberonda-forms' ) }, { value: 'below', label: __( 'Below the box', 'liberonda-forms' ) } ] } /> ),
		row( 'tooltip', __( 'Tooltip', 'liberonda-forms' ), <Text label={ __( 'Tooltip', 'liberonda-forms' ) } help={ __( 'Longer advice behind a question mark beside the label.', 'liberonda-forms' ) } value={ field.tooltip } onChange={ ( v ) => set( { tooltip: v }, 'tooltip' ) } /> ),
	] : [];
	const places = [
		...( t.inside ? [ { value: 'start', label: __( 'In the box, before', 'liberonda-forms' ) }, { value: 'end', label: __( 'In the box, after', 'liberonda-forms' ) } ] : [] ),
		{ value: 'label', label: __( 'Beside the label', 'liberonda-forms' ) },
	];
	const place = places.some( ( p ) => p.value === field.icon_position ) ? field.icon_position : places[ 0 ].value;
	const icon = t.iconic ? [
		row( 'icon', __( 'Icon picture symbol', 'liberonda-forms' ), <div className="lbf-a-line"><span className="lbf-a-line__name">{ __( 'Icon', 'liberonda-forms' ) }</span><IconPicker value={ field.icon } label={ __( 'Icon', 'liberonda-forms' ) } onChange={ ( v ) => set( { icon: v, ...( v && field.icon_position !== place ? { icon_position: place } : {} ) } ) } /></div> ),
		field.icon && t.asks && places.length > 1 && row( 'place', __( 'Place of the icon', 'liberonda-forms' ), <Choice label={ __( 'Place of the icon', 'liberonda-forms' ) } value={ place } onChange={ ( v ) => set( { icon_position: v } ) } options={ places } /> ),
	].filter( Boolean ) : [];
	const names = t.named ? show( of( 'look' ).filter( ( s ) => s.key === 'sub_labels' ) ) : [];
	return (
		<Fragment>
			{ [ 'file', 'signature' ].includes( field.type ) && boot().can.manage_settings && <Closed answers /> }
			{ isGroup( field ) && <Fold id="field-inside" title={ __( 'Fields of each one', 'liberonda-forms' ) } icon="repeat" open><Item words={ __( 'Fields of each one inside group rows', 'liberonda-forms' ) }><GroupFields doc={ doc } field={ field } actions={ actions } /></Item></Fold> }
			<Group id="words" title={ t.asks ? __( 'Question', 'liberonda-forms' ) : __( 'Content', 'liberonda-forms' ) } icon="text" open items={ words } />
			{ ( t.boxed || names.length > 0 ) && <Fold id="field-boxes" title={ __( 'Boxes', 'liberonda-forms' ) } icon="split">{ [ ...names, row( 'parts', __( 'Boxes names label placeholder', 'liberonda-forms' ), <Parts field={ field } set={ set } /> ) ] }</Fold> }
			<Group id="choices" title={ t.options ? __( 'Choices', 'liberonda-forms' ) : t.name } icon="checkboxes" open items={ [ t.options && row( 'options', __( 'Choices options list', 'liberonda-forms' ), <Options key={ field.id } doc={ doc } change={ change } field={ field } published={ published } /> ), ...show( of( 'choices' ) ) ].filter( Boolean ) } />
			<Group id="help" title={ __( 'Help', 'liberonda-forms' ) } icon="info" open={ false } items={ help } />
			<Group id="icon" title={ __( 'Icon', 'liberonda-forms' ) } icon="star" open={ false } items={ icon } />
			<Group id="format" title={ __( 'Format', 'liberonda-forms' ) } icon="mask" open={ false } items={ show( of( 'format' ) ) } />
			<Group id="limits" title={ __( 'Limits', 'liberonda-forms' ) } icon="shield" open={ false } items={ show( of( 'limits' ) ) } />
		</Fragment>
	);
}
