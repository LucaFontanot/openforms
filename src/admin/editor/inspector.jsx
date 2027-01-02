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
			<Drop label={ __( 'Change the kind of field', 'liberonda-forms' ) } width={ 250 } button={ ( p ) => <button type="button" className="lbf-a-kind" title={ __( 'Change the kind of field', 'liberonda-forms' ) } { ...p }><Icon name={ t.icon } size={ 18 } /><span>{ t.name }</span><Icon name="chevron" size={ 14 } /></button> }>
				{ ( close ) => (
					<Fragment>
						<p className="lbf-a-muted lbf-a-kind__note">{ __( 'Turn it into another kind. Its name, its rules and the answers already received stay.', 'liberonda-forms' ) }</p>
						<ul className="lbf-a-ready lbf-a-ready--icons">
							{ others.map( ( x ) => <li key={ x }><button type="button" onClick={ () => {
								close();
								change( convert( field, x ) );
								speak( sprintf( __( 'Now it is: %s', 'liberonda-forms' ), fieldType( x ).name ) );
							} }><Icon name={ fieldType( x ).icon } size={ 18 } /><b>{ fieldType( x ).name }</b></button></li> ) }
						</ul>
					</Fragment>
				) }
			</Drop>
		</h2>
	);
}

const Back = ( { onBack } ) => <Button small kind="ghost" icon="back" className="lbf-a-inspector__back lbf-a-flip" onClick={ onBack } aria-label={ __( 'Back to the form', 'liberonda-forms' ) } />;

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
			<aside className="lbf-a-inspector lbf-a-inspector--empty" aria-label={ __( 'Field settings', 'liberonda-forms' ) }>
				<Icon name="settings" size={ 28 } />
				<p>{ __( 'Select a field in the form to change it.', 'liberonda-forms' ) }</p>
				<ul>
					<li>{ __( 'Double-click any text on the form to rewrite it there.', 'liberonda-forms' ) }</li>
					<li>{ __( 'Drag a field to the side of another to put them in one row.', 'liberonda-forms' ) }</li>
					<li>{ __( 'Shift + click selects more fields at once.', 'liberonda-forms' ) }</li>
				</ul>
			</aside>
		);
	}
	if ( isUnknown( field ) ) {
		return (
			<aside className="lbf-a-inspector" aria-label={ __( 'Field settings', 'liberonda-forms' ) }>
				<div className="lbf-a-inspector__head"><Back onBack={ onBack } /><h2>{ __( 'Field of another plugin', 'liberonda-forms' ) }</h2></div>
				<div className="lbf-a-stack lbf-a-inspector__pad">
					<Notice tone="warn">{ __( 'The plugin that gives this kind of field is not active. Visitors do not see the field. Switch the plugin on to change it, or remove the field.', 'liberonda-forms' ) }</Notice>
					<dl className="lbf-a-details">
						<dt>{ __( 'Label', 'liberonda-forms' ) }</dt><dd dir="auto">{ field.label }</dd>
						<dt>{ __( 'Field name', 'liberonda-forms' ) }</dt><dd dir="ltr">{ field.key }</dd>
						<dt>{ __( 'Kind', 'liberonda-forms' ) }</dt><dd dir="ltr">{ field.type }</dd>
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
		<Fold id="field-rules" title={ __( 'When it shows', 'liberonda-forms' ) } icon="logic">
			<Item words={ __( 'Rules conditions show hide require', 'liberonda-forms' ) }>
				{ ! rules && <p className="lbf-a-muted">{ field.type === 'page' || field.type === 'section' ? __( 'Rules here apply to everything inside.', 'liberonda-forms' ) : __( 'Always there. A rule can show, hide, require or fill in this field depending on the other answers.', 'liberonda-forms' ) }</p> }
				<RuleList field={ field } fields={ scope( doc.fields, field ) } onChange={ ( logic, tag ) => set( { logic }, tag ) } />
				{ rules > 0 && <button type="button" className="lbf-a-textbtn" onClick={ onRules }>{ __( 'See all rules and try them out', 'liberonda-forms' ) }</button> }
			</Item>
		</Fold>
	);
	return (
		<aside className="lbf-a-inspector" aria-label={ __( 'Field settings', 'liberonda-forms' ) }>
			<div className="lbf-a-inspector__top">
				<div className="lbf-a-inspector__head"><Back onBack={ onBack } /><Kind field={ field } change={ swap } /></div>
				{ group && (
					<p className="lbf-a-crumb">
						<button type="button" className="lbf-a-textbtn" onClick={ () => actions.select( group.id ) }>{ sprintf( __( 'In “%s”', 'liberonda-forms' ), fieldLabel( group ) ) }</button>
						<button type="button" className="lbf-a-textbtn" onClick={ () => actions.transfer( field.id, '', doc.fields.indexOf( group ) + 1 ) }>{ __( 'Take it out of the group', 'liberonda-forms' ) }</button>
					</p>
				) }
				<div className="lbf-a-inspector__find">
					<Icon name="search" size={ 16 } />
					<input type="search" className="lbf-a-input" value={ text } placeholder={ __( 'Search the settings', 'liberonda-forms' ) } aria-label={ sprintf( __( 'Search the settings of %s', 'liberonda-forms' ), fieldLabel( field ) ) } onChange={ ( e ) => setText( e.target.value ) } />
				</div>
				{ ! q && <Tabs label={ __( 'Kinds of settings', 'liberonda-forms' ) } value={ at } onChange={ show } tabs={ [
					{ id: 'content', label: __( 'Content', 'liberonda-forms' ) },
					{ id: 'style', label: __( 'Style', 'liberonda-forms' ), count: styled },
					...( ruled ? [ { id: 'rules', label: __( 'Rules', 'liberonda-forms' ), count: rules } ] : [] ),
					{ id: 'advanced', label: __( 'Advanced', 'liberonda-forms' ) },
				] } /> }
			</div>
			<Find.Provider value={ q }>
				<div key={ field.id + field.type } className={ 'lbf-a-inspector__body' + ( q ? ' is-searching' : '' ) }>
					{ ( q || at === 'content' ) && <Content { ...props } /> }
					{ ( q || at === 'style' ) && <Style { ...props } /> }
					{ ruled && ( q || at === 'rules' ) && Rules() }
					{ ( q || at === 'advanced' ) && <Advanced { ...props } /> }
					{ q && <p className="lbf-a-inspector__none lbf-a-muted">{ __( 'No setting has that name. Try a simpler word.', 'liberonda-forms' ) }</p> }
				</div>
			</Find.Provider>
		</aside>
	);
}
