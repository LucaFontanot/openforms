// Everything about the selected field: what it asks, how it looks, when it shows, and the rest.
import { h, Fragment, useState, useEffect, useRef, __, sprintf, speak } from '../wp';
import { Button, Icon, Notice, Tabs } from '../ui';
import { Drop } from '../ui/popover';
import { Find, Fold, Item } from '../ui/fold';
import { fieldType, fieldLabel, isUnknown } from './model';
import { kinTypes, convert } from './convert';
import { Content } from './field-content';
import { Style } from './field-style';
import { Advanced } from './field-advanced';
import { RuleList } from './rule-list';
import { editField, flat, groupOf, scope } from './inside';

// The part last looked at stays open when another field is picked.
let lastTab = 'content';

function Kind( { field, change } ) {
	const t = fieldType( field.type );
	const others = kinTypes( field.type ).filter( ( x ) => x !== field.type );
	if ( ! others.length ) {
		return <h2><Icon name={ t.icon } size={ 18 } />{ t.name }</h2>;
	}
	return (
		<h2>
			<Drop label={ __( 'Change the kind of field', 'openforms' ) } width={ 250 } button={ ( p ) => <button type="button" className="of-kind" title={ __( 'Change the kind of field', 'openforms' ) } { ...p }><Icon name={ t.icon } size={ 18 } /><span>{ t.name }</span><Icon name="chevron" size={ 14 } /></button> }>
				{ ( close ) => (
					<Fragment>
						<p className="of-muted of-kind__note">{ __( 'Turn it into another kind. Its name, its rules and the answers already received stay.', 'openforms' ) }</p>
						<ul className="of-ready of-ready--icons">
							{ others.map( ( x ) => <li key={ x }><button type="button" onClick={ () => {
								close();
								change( convert( field, x ) );
								speak( sprintf( __( 'Now it is: %s', 'openforms' ), fieldType( x ).name ) );
							} }><Icon name={ fieldType( x ).icon } size={ 18 } /><b>{ fieldType( x ).name }</b></button></li> ) }
						</ul>
					</Fragment>
				) }
			</Drop>
		</h2>
	);
}

const Back = ( { onBack } ) => <Button small kind="ghost" icon="back" className="of-inspector__back of-flip" onClick={ onBack } aria-label={ __( 'Back to the form', 'openforms' ) } />;

export function Inspector( { doc, change, field, actions, published, issues = [], onRules, onBack } ) {
	const [ tab, setTab ] = useState( lastTab );
	const [ text, setText ] = useState( '' );
	const id = field && field.id;
	const total = flat( doc.fields ).length;
	const known = useRef( total );
	useEffect( () => {
		setText( '' );
		// A new field starts from its words, whatever was open for the one before.
		if ( total > known.current ) {
			setTab( 'content' );
		}
		known.current = total;
	}, [ id, total ] );
	if ( ! field ) {
		return (
			<aside className="of-inspector of-inspector--empty" aria-label={ __( 'Field settings', 'openforms' ) }>
				<Icon name="settings" size={ 28 } />
				<p>{ __( 'Select a field in the form to change it.', 'openforms' ) }</p>
				<ul>
					<li>{ __( 'Double-click any text on the form to rewrite it there.', 'openforms' ) }</li>
					<li>{ __( 'Drag a field to the side of another to put them in one row.', 'openforms' ) }</li>
					<li>{ __( 'Shift + click selects more fields at once.', 'openforms' ) }</li>
				</ul>
			</aside>
		);
	}
	if ( isUnknown( field ) ) {
		return (
			<aside className="of-inspector" aria-label={ __( 'Field settings', 'openforms' ) }>
				<div className="of-inspector__head"><Back onBack={ onBack } /><h2>{ __( 'Field of another plugin', 'openforms' ) }</h2></div>
				<div className="of-stack of-inspector__pad">
					<Notice tone="warn">{ __( 'The plugin that gives this kind of field is not active. Visitors do not see the field. Switch the plugin on to change it, or remove the field.', 'openforms' ) }</Notice>
					<dl className="of-details">
						<dt>{ __( 'Label', 'openforms' ) }</dt><dd dir="auto">{ field.label }</dd>
						<dt>{ __( 'Field name', 'openforms' ) }</dt><dd dir="ltr">{ field.key }</dd>
						<dt>{ __( 'Kind', 'openforms' ) }</dt><dd dir="ltr">{ field.type }</dd>
					</dl>
				</div>
			</aside>
		);
	}
	const set = ( patch, tag ) => change( ( now ) => ( { ...now, fields: editField( now.fields, field.id, ( f ) => ( { ...f, ...patch } ) ) } ), tag && field.id + tag );
	const swap = ( next ) => change( { ...doc, fields: editField( doc.fields, field.id, () => next ) } );
	const group = groupOf( doc.fields, field.id );
	const props = { doc, change, field, actions, published, issues, set };
	const rules = ( field.logic || [] ).length;
	const styled = Object.keys( field.style || {} ).length;
	const show = ( next ) => {
		lastTab = next;
		setTab( next );
		setText( '' );
	};
	const q = text.trim().toLowerCase();
	const ruled = field.type !== 'hidden';
	const at = tab === 'rules' && ! ruled ? 'content' : tab;
	const Rules = () => (
		<Fold id="field-rules" title={ __( 'When it shows', 'openforms' ) } icon="logic">
			<Item words={ __( 'Rules conditions show hide require', 'openforms' ) }>
				{ ! rules && <p className="of-muted">{ field.type === 'page' || field.type === 'section' ? __( 'Rules here apply to everything inside.', 'openforms' ) : __( 'Always there. A rule can show, hide, require or fill in this field depending on the other answers.', 'openforms' ) }</p> }
				<RuleList field={ field } fields={ scope( doc.fields, field ) } onChange={ ( logic, tag ) => set( { logic }, tag ) } />
				{ rules > 0 && <button type="button" className="of-textbtn" onClick={ onRules }>{ __( 'See all rules and try them out', 'openforms' ) }</button> }
			</Item>
		</Fold>
	);
	return (
		<aside className="of-inspector" aria-label={ __( 'Field settings', 'openforms' ) }>
			<div className="of-inspector__top">
				<div className="of-inspector__head"><Back onBack={ onBack } /><Kind field={ field } change={ swap } /></div>
				{ group && (
					<p className="of-crumb">
						<button type="button" className="of-textbtn" onClick={ () => actions.select( group.id ) }>{ sprintf( __( 'In “%s”', 'openforms' ), fieldLabel( group ) ) }</button>
						<button type="button" className="of-textbtn" onClick={ () => actions.transfer( field.id, '', doc.fields.indexOf( group ) + 1 ) }>{ __( 'Take it out of the group', 'openforms' ) }</button>
					</p>
				) }
				<div className="of-inspector__find">
					<Icon name="search" size={ 16 } />
					<input type="search" className="of-input" value={ text } placeholder={ __( 'Search the settings', 'openforms' ) } aria-label={ sprintf( __( 'Search the settings of %s', 'openforms' ), fieldLabel( field ) ) } onChange={ ( e ) => setText( e.target.value ) } />
				</div>
				{ ! q && <Tabs label={ __( 'Kinds of settings', 'openforms' ) } value={ at } onChange={ show } tabs={ [
					{ id: 'content', label: __( 'Content', 'openforms' ) },
					{ id: 'style', label: __( 'Style', 'openforms' ), count: styled },
					...( ruled ? [ { id: 'rules', label: __( 'Rules', 'openforms' ), count: rules } ] : [] ),
					{ id: 'advanced', label: __( 'Advanced', 'openforms' ) },
				] } /> }
			</div>
			<Find.Provider value={ q }>
				<div key={ field.id + field.type } className={ 'of-inspector__body' + ( q ? ' is-searching' : '' ) }>
					{ ( q || at === 'content' ) && <Content { ...props } /> }
					{ ( q || at === 'style' ) && <Style { ...props } /> }
					{ ruled && ( q || at === 'rules' ) && Rules() }
					{ ( q || at === 'advanced' ) && <Advanced { ...props } /> }
					{ q && <p className="of-inspector__none of-muted">{ __( 'No setting has that name. Try a simpler word.', 'openforms' ) }</p> }
				</div>
			</Find.Provider>
		</aside>
	);
}
