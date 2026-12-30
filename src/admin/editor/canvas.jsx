import { h, Fragment, __, sprintf } from '../wp';
import { Button, Icon, cx } from '../ui';
import { fieldType, fieldLabel, htmlText, linkWords, isUnknown } from './model';
import { sentence, ACTIONS } from './rules';

// A drawing of the control, only to recognise the field at a glance.
function Sketch( { field } ) {
	const t = field.type;
	if ( ( field.options && field.options.length ) || t === 'yesno' ) {
		const options = field.options && field.options.length ? field.options : [ { label: __( 'Yes', 'openforms' ) }, { label: __( 'No', 'openforms' ) } ];
		if ( t === 'select' || t === 'multiselect' ) {
			return <div className="of-sketch of-sketch--select">{ options[ 0 ] && options[ 0 ].label }<Icon name="chevron" size={ 14 } /></div>;
		}
		return (
			<div className={ cx( 'of-sketch--choices', t === 'checkboxes' && 'is-check' ) }>
				{ options.slice( 0, 4 ).map( ( o, i ) => <span key={ i }><i />{ o.label }</span> ) }
				{ options.length > 4 && <span>+{ options.length - 4 }</span> }
			</div>
		);
	}
	if ( t === 'privacy' || t === 'terms' ) {
		return <div className="of-sketch--choices is-check"><span><i />{ linkWords( field.label ) || fieldLabel( field ) }</span></div>;
	}
	if ( t === 'html' ) {
		return <div className="of-sketch--html">{ htmlText( field.content ).slice( 0, 160 ) || __( 'Your own text', 'openforms' ) }</div>;
	}
	if ( t === 'hidden' ) {
		return <div className="of-sketch--note">{ __( 'Not visible to visitors', 'openforms' ) }</div>;
	}
	if ( t === 'name' || t === 'address' || t === 'daterange' ) {
		return <div className="of-sketch--row"><div className="of-sketch" /><div className="of-sketch" /></div>;
	}
	return <div className={ cx( 'of-sketch', ( t === 'textarea' || t === 'richtext' ) && 'of-sketch--tall' ) }>{ field.placeholder }</div>;
}

export function Canvas( { innerRef, doc, selected, actions, drag, onAdd, onOpen } ) {
	const fields = doc.fields;
	let page = 1;
	return (
		<div className="of-canvas" ref={ innerRef } tabIndex={ -1 } role="region" aria-label={ __( 'Your form', 'openforms' ) }>
			<div className="of-canvas__sheet">
				{ ! fields.length && (
					<div className={ cx( 'of-canvas__empty', drag.target !== null && 'is-target' ) }>
						<h2>{ __( 'Your form is empty', 'openforms' ) }</h2>
						<p>{ __( 'Pick a field from the list, or drag it here.', 'openforms' ) }</p>
						<Button kind="primary" icon="plus" onClick={ () => onAdd( 'text' ) }>{ __( 'Add a text field', 'openforms' ) }</Button>
					</div>
				) }
				<ul className="of-canvas__grid" aria-label={ __( 'Fields in order', 'openforms' ) }>
					{ fields.map( ( f, i ) => {
						const t = fieldType( f.type );
						const on = f.id === selected;
						const isPage = f.type === 'page';
						const isSection = f.type === 'section';
						if ( isPage && i > 0 ) {
							page++;
						}
						const rules = ( f.logic || [] ).map( ( r ) => `${ ( ACTIONS().find( ( a ) => a.value === r.action ) || {} ).short } ${ sentence( r.when, fields ) }` );
						return (
							<li
								key={ f.id }
								data-of-index={ i }
								data-of-id={ f.id }
								className={ cx(
									'of-card',
									`of-w-${ isPage || isSection ? 'full' : f.width || 'full' }`,
									isPage && 'of-card--page',
									isSection && 'of-card--section',
									on && 'is-on',
									drag.ghost && drag.ghost.source.id === f.id && 'is-dragging',
									drag.target === i && 'is-before',
									drag.target === fields.length && i === fields.length - 1 && 'is-after'
								) }
							>
								<button type="button" className="of-card__grip" tabIndex={ -1 } aria-hidden="true" onPointerDown={ ( e ) => drag.start( e, { id: f.id } ) }>
									<Icon name="drag" size={ 16 } />
								</button>
								<button
									type="button"
									className="of-card__pick"
									aria-pressed={ on }
									onPointerDown={ ( e ) => e.pointerType === 'mouse' && drag.start( e, { id: f.id } ) }
									onClick={ () => drag.clicked() && actions.select( f.id ) }
									onKeyDown={ ( e ) => {
										const step = { ArrowUp: -1, ArrowDown: 1 }[ e.key ];
										if ( step && e.altKey ) {
											e.preventDefault();
											actions.select( f.id );
											actions.move( i, i + step );
										}
									} }
								>
									<span className="of-card__label">
										<Icon name={ t.icon } size={ 16 } />
										<span>{ isPage && <b>{ sprintf( __( 'Page break: page %d starts here', 'openforms' ), i > 0 ? page : 1 ) } </b> }{ f.type === 'privacy' || f.type === 'terms' ? t.name : ( isPage || isSection ) && ! f.label ? <i className="of-muted">{ isPage ? __( 'New page', 'openforms' ) : t.name }</i> : fieldLabel( f ) }</span>
										{ f.required && <span className="of-card__req" title={ __( 'Required', 'openforms' ) }>*<span className="screen-reader-text"> { __( 'Required', 'openforms' ) }</span></span> }
										{ rules.length > 0 && <span className="of-card__flag" title={ rules.join( '. ' ) }><Icon name="logic" size={ 14 } /><span className="screen-reader-text">{ rules.join( '. ' ) }</span></span> }
									</span>
								</button>
								{ isUnknown( f ) && <p className="of-card__unknown">{ __( 'This field needs a plugin that is not active. Visitors do not see it; it is kept as it is.', 'openforms' ) }</p> }
								{ ! isPage && ! isSection && ! isUnknown( f ) && <div className="of-card__sketch" aria-hidden="true" onClick={ () => actions.select( f.id ) }><Sketch field={ f } /></div> }
								{ f.help && <p className="of-card__help">{ htmlText( f.help ) }</p> }
								{ on && (
									<div className="of-card__tools" role="group" aria-label={ sprintf( __( 'Actions for %s', 'openforms' ), fieldLabel( f ) ) }>
										<Button small kind="ghost" icon="up" aria-disabled={ i === 0 } onClick={ () => actions.move( i, i - 1 ) } aria-label={ __( 'Move up', 'openforms' ) } title={ __( 'Move up (Alt + arrow up)', 'openforms' ) } />
										<Button small kind="ghost" icon="down" aria-disabled={ i === fields.length - 1 } onClick={ () => actions.move( i, i + 1 ) } aria-label={ __( 'Move down', 'openforms' ) } title={ __( 'Move down (Alt + arrow down)', 'openforms' ) } />
										<Button small kind="ghost" icon="copy" onClick={ () => actions.duplicate( i ) } aria-label={ __( 'Duplicate', 'openforms' ) } />
										<Button small kind="ghost" icon="trash" onClick={ () => actions.remove( i ) } aria-label={ __( 'Remove', 'openforms' ) } />
										<Button small icon="settings" className="of-card__edit" onClick={ onOpen }>{ __( 'Settings', 'openforms' ) }</Button>
									</div>
								) }
							</li>
						);
					} ) }
				</ul>
				{ fields.length > 0 && <div className="of-canvas__submit" aria-hidden="true">{ doc.settings.submit || __( 'Send', 'openforms' ) }</div> }
			</div>
		</div>
	);
}
