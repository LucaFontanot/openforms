// What happens once the form is sent, in order, from top to bottom.
import { h, Fragment, useState, useRef, useEffect, __, sprintf, speak } from '../wp';
import { Button, Icon, Notice, Switch, cx } from '../ui';
import { When } from './conditions';
import { sentence } from './rules';
import { Drawing, kit, partOf } from './after/kit';
import { Confirmations, screenSays } from './after/confirmation';
import { Download, downloadMended, downloadSays } from './after/download';
import { Pdf, pdfSays } from './after/pdf';
import { Calendar, calendarSays, Front, frontSays } from './after/places';
import { Account, accountSays, Post, postSays, Approval, approvalSays } from './after/people';
import { opening } from './mail/helpers';

const PARTS = () => [
	{ name: 'download', title: __( 'Give a file', 'liberonda-forms' ), offer: __( 'A guide, a price list or a discount in exchange for the contact.', 'liberonda-forms' ), Panel: Download, says: downloadSays, mended: downloadMended },
	{ name: 'pdf', title: __( 'Make a PDF', 'liberonda-forms' ), offer: __( 'A letter, receipt, ticket, certificate or contract with the answers.', 'liberonda-forms' ), Panel: Pdf, says: pdfSays },
	{ name: 'calendar', title: __( 'Add to the calendar', 'liberonda-forms' ), offer: __( 'The appointment goes into the calendar of the person.', 'liberonda-forms' ), Panel: Calendar, says: calendarSays },
	{ name: 'account', title: __( 'Make an account', 'liberonda-forms' ), offer: __( 'People sign up, or change their profile, with this form.', 'liberonda-forms' ), Panel: Account, says: accountSays },
	{ name: 'post', title: __( 'Write a post', 'liberonda-forms' ), offer: __( 'The answers become a post or any other content, after your review.', 'liberonda-forms' ), Panel: Post, says: postSays },
	{ name: 'approval', title: __( 'Ask for my approval', 'liberonda-forms' ), offer: __( 'You say yes or no to each entry, and the person is told.', 'liberonda-forms' ), Panel: Approval, says: approvalSays },
	{ name: 'front', title: __( 'Show the entries on a page', 'liberonda-forms' ), offer: __( 'To each person their own, or the approved ones to everybody.', 'liberonda-forms' ), Panel: Front, says: frontSays, always: true },
];

// The part somebody asked to see, from the list of problems.
export const asked = { part: '' };

function Step( { name, title, says, part, open, setOpen, children, onSwitch, problems, when } ) {
	const body = `lbf-a-then-${ name }`;
	const off = part && ! part.enabled;
	return (
		<li className={ cx( 'lbf-a-then', open && 'is-open', off && 'is-off' ) } id={ `lbf-a-step-${ name }` }>
			<span className="lbf-a-then__art"><Drawing name={ name } /></span>
			<div className="lbf-a-then__card">
				<div className="lbf-a-then__head">
					<button type="button" aria-expanded={ open } aria-controls={ body } onClick={ () => setOpen( open ? '' : name ) }>
						<strong>{ title }</strong>
						<span dir="auto">{ off ? __( 'Off', 'liberonda-forms' ) : says }</span>
						{ ! off && when && <small dir="auto">{ when }</small> }
						<Icon name="chevron" size={ 18 } />
					</button>
					{ part && <Switch label={ <span className="screen-reader-text">{ title }</span> } checked={ part.enabled } onChange={ onSwitch } /> }
				</div>
				{ problems.length > 0 && <Notice tone={ problems.some( ( p ) => p.level === 'error' ) ? 'fail' : 'warn' }>{ problems.map( ( p, i ) => <p key={ i }>{ p.text }</p> ) }</Notice> }
				{ open && <div id={ body } className="lbf-a-then__body lbf-a-stack">{ children }</div> }
			</div>
		</li>
	);
}

export function After( { doc, change, setTab, formId, issues } ) {
	const [ open, setOpen ] = useState( asked.part );
	const [ added, setAdded ] = useState( [] );
	const root = useRef();
	useEffect( () => {
		const el = asked.part && document.getElementById( `lbf-a-step-${ asked.part }` );
		asked.part = '';
		if ( el ) {
			el.scrollIntoView( { block: 'start' } );
			el.querySelector( 'button' ).focus( { preventScroll: true } );
		}
	}, [] );
	const set = ( name ) => ( patch, tag ) => change( ( now ) => ( { ...now, settings: { ...now.settings, [ name ]: { ...partOf( now, name ), ...patch } } } ), tag && name + tag );
	// A part stays in the list while it holds something, also when it is off.
	const holds = ( name ) => {
		const part = partOf( doc, name );
		return part.enabled || Object.entries( partOf( {}, name ) ).some( ( [ k, v ] ) => k !== 'enabled' && JSON.stringify( part[ k ] ) !== JSON.stringify( v ) );
	};
	const parts = PARTS();
	const here = parts.filter( ( p ) => added.includes( p.name ) || holds( p.name ) );
	const offers = parts.filter( ( p ) => ! here.includes( p ) );
	const problems = ( { name, mended } ) => ( issues || [] ).filter( ( i ) => i.code === 'after_' + name && ! ( mended && mended( partOf( doc, name ), i.message ) ) ).map( ( i ) => {
		const text = i.message.replace( /^[^:]*: /, '' );
		return { level: i.level, text: text.charAt( 0 ).toLocaleUpperCase() + text.slice( 1 ) };
	} );
	const show = ( name ) => window.requestAnimationFrame( () => {
		const el = document.getElementById( `lbf-a-step-${ name }` );
		if ( el ) {
			el.querySelector( 'button' ).focus();
		}
	} );
	const add = ( p ) => {
		const first = p.name === 'pdf' ? ( ( kit().pdf.starters || {} ).summary || {} ).set : p.name === 'calendar' ? { date_field: ( doc.fields.find( ( f ) => f.type === 'date' ) || {} ).key || '' } : {};
		set( p.name )( { enabled: true, ...first } );
		setAdded( [ ...added, p.name ] );
		setOpen( p.name );
		speak( sprintf( __( '%s added', 'liberonda-forms' ), p.title ) );
		show( p.name );
	};
	const remove = ( p ) => {
		change( ( now ) => ( { ...now, settings: { ...now.settings, [ p.name ]: partOf( {}, p.name ) } } ) );
		setAdded( added.filter( ( n ) => n !== p.name ) );
		setOpen( '' );
		speak( sprintf( __( '%s removed', 'liberonda-forms' ), p.title ) );
		window.requestAnimationFrame( () => root.current.querySelector( '.lbf-a-offers button' ).focus() );
	};
	return (
		<div className="lbf-a-page lbf-a-after" ref={ root }>
			<h2>{ __( 'What happens when somebody sends the form', 'liberonda-forms' ) }</h2>
			<p className="lbf-a-after__start">{ __( 'The entry is saved first, always. Then, in this order:', 'liberonda-forms' ) }</p>
			<ol className="lbf-a-thens">
				<Step name="screen" title={ __( 'What the person sees', 'liberonda-forms' ) } says={ screenSays( doc ) } open={ open === 'screen' } setOpen={ setOpen } problems={ [] }>
					<Confirmations doc={ doc } change={ change } />
				</Step>
				{ here.map( ( p ) => {
					const part = partOf( doc, p.name );
					const put = set( p.name );
					return (
						<Step key={ p.name } name={ p.name } title={ p.title } says={ p.says( part, doc ) } part={ part } open={ open === p.name } setOpen={ setOpen } onSwitch={ ( enabled ) => put( { enabled } ) } problems={ part.enabled ? problems( p ) : [] } when={ part.when && ! p.always ? sentence( part.when, doc.fields ) : '' }>
							<p.Panel doc={ doc } part={ part } set={ put } setTab={ setTab } formId={ formId } openOptin={ () => {
								opening.at = 'optin';
								setTab( 'messages' );
							} } />
							{ ! p.always && <When value={ part.when } fields={ doc.fields } label={ __( 'Only when', 'liberonda-forms' ) } always={ __( 'It happens for every entry.', 'liberonda-forms' ) } onChange={ ( when ) => put( { when } ) } /> }
							<div><Button small kind="ghost" icon="trash" onClick={ () => remove( p ) }>{ __( 'Remove this step', 'liberonda-forms' ) }</Button></div>
						</Step>
					);
				} ) }
			</ol>
			{ offers.length > 0 && (
				<Fragment>
					<h3>{ __( 'Add a step', 'liberonda-forms' ) }</h3>
					<div className="lbf-a-offers">
						{ offers.map( ( p ) => <button type="button" key={ p.name } onClick={ () => add( p ) }><Drawing name={ p.name } size={ 48 } /><span><strong>{ p.title }</strong>{ p.offer }</span><Icon name="plus" size={ 18 } /></button> ) }
					</div>
				</Fragment>
			) }
		</div>
	);
}
