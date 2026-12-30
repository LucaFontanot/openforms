// The PDF: a template, its blocks and the page as it will be printed.
import { h, Fragment, useState, useEffect, useRef, __, sprintf } from '../../wp';
import { boot, post } from '../../api';
import { errorText } from '../../hooks';
import { Button, Choice, Color, Field, Icon, Notice, Num, Select, Switch, toast } from '../../ui';
import { ImagePick } from '../../ui/media';
import { uid } from '../model';
import { Rich } from '../mail/rich';
import { FieldSelect, FieldTicks, inputs, kit, ofType } from './kit';
import { Closed } from './download';
import { Waits } from './waits';

/* The five papers, drawn small. */
const line = ( x, y, w, c = '#b9c7c0' ) => <path key={ `${ x }-${ y }` } d={ `M${ x } ${ y }h${ w }` } stroke={ c } strokeWidth="2" />;
const PAPERS = {
	letter: ( c ) => <g><circle cx="13" cy="12" r="4" fill={ c } />{ line( 34, 20, 12 ) }{ line( 10, 28, 24, c ) }{ [ 34, 39, 44, 54, 59 ].map( ( y ) => line( 10, y, y === 59 ? 18 : 36 ) ) }</g>,
	summary: ( c ) => <g><path d="M0 0h56v16H0z" fill={ c } />{ line( 8, 8, 20, '#fff' ) }{ [ 25, 33, 41, 49, 57, 65 ].map( ( y ) => <g key={ y }>{ line( 8, y, 12 ) }{ line( 25, y, 23, '#7b8f86' ) }<path d={ `M8 ${ y + 4 }h40` } stroke="#e3e9e5" /></g> ) }</g>,
	certificate: ( c ) => <g><path d="M4 4h70v48H4z" fill="none" stroke={ c } strokeWidth="2" /><path d="M7 7h64v42H7z" fill="none" stroke={ c } strokeWidth=".7" />{ line( 28, 17, 22 ) }{ line( 18, 26, 42, c ) }{ line( 26, 34, 26 ) }<circle cx="39" cy="42" r="3" fill={ c } /></g>,
	ticket: ( c ) => <g><path d="M6 12h44v30H6z" fill="#fff" stroke={ c } strokeWidth="1.500" /><path d="M6 12h44v8H6z" fill={ c } />{ line( 10, 27, 16 ) }{ line( 10, 33, 12 ) }<path d="M34 24v14" stroke={ c } strokeDasharray="2 2" /><path d="M38 26h3v3h-3zM43 26h3v3h-3zM38 31h3v3h-3zM43 33h3v3h-3z" fill="#122b23" /></g>,
	contract: ( c ) => <g>{ line( 14, 11, 28, c ) }{ [ 20, 25, 30, 40, 45, 50 ].map( ( y ) => line( 8, y, 40 ) ) }<path d="M8 65h16M32 65h16" stroke={ c } /><path d="M34 62c2-5 4-5 4-1s3-4 4-2 2 2 4 0" fill="none" stroke={ c } strokeWidth="1.200" /></g>,
};
function Paper( { name, color } ) {
	const [ w, height ] = name === 'certificate' ? [ 78, 56 ] : [ 56, 78 ];
	return <svg className="of-paper" width={ w } height={ height } viewBox={ `0 0 ${ w } ${ height }` } aria-hidden="true"><path d={ `M0 0h${ w }v${ height }H0z` } fill="#fff" />{ PAPERS[ name ]( color ) }</svg>;
}

/* Blocks */

const NAMES = () => ( {
	text: __( 'Text', 'openforms' ),
	heading: __( 'Heading', 'openforms' ),
	answers: __( 'Answers', 'openforms' ),
	signature: __( 'Signature', 'openforms' ),
	qr: __( 'QR code', 'openforms' ),
	image: __( 'Picture', 'openforms' ),
	line: __( 'Line', 'openforms' ),
	space: __( 'Space', 'openforms' ),
	break: __( 'New page', 'openforms' ),
} );
const blank = ( type ) => ( { id: uid( 'p' ), type, text: '', html: '', align: type === 'qr' ? 'center' : 'start', size: 'medium', field: '', keys: [], image: 0 } );
const SIZED = [ 'heading', 'qr', 'image', 'signature', 'space', 'text' ];

function Block( { block, doc, set } ) {
	const fields = doc.fields;
	return (
		<Fragment>
			{ block.type === 'text' && <Rich bare label={ __( 'Text', 'openforms' ) } placeholder={ __( 'Write here', 'openforms' ) } value={ block.html } fields={ fields } onChange={ ( html ) => set( { html }, 'html' ) } /> }
			{ block.type === 'heading' && <Rich line bare label={ __( 'Heading', 'openforms' ) } placeholder={ __( 'Heading', 'openforms' ) } value={ block.text } fields={ fields } onChange={ ( text ) => set( { text }, 'text' ) } /> }
			{ block.type === 'qr' && <Rich line label={ __( 'What the code says', 'openforms' ) } help={ __( 'An address, or the number of the entry to check at the door.', 'openforms' ) } value={ block.text } fields={ fields } onChange={ ( text ) => set( { text }, 'text' ) } /> }
			{ block.type === 'answers' && (
				<Fragment>
					<Choice label={ __( 'Which answers', 'openforms' ) } value={ block.keys.length ? 'some' : 'all' } onChange={ ( v ) => set( { keys: v === 'all' ? [] : inputs( doc ).slice( 0, 1 ).map( ( f ) => f.key ) } ) } options={ [ { value: 'all', label: __( 'All of them', 'openforms' ) }, { value: 'some', label: __( 'Only some', 'openforms' ) } ] } />
					{ block.keys.length > 0 && <FieldTicks label={ __( 'Answers', 'openforms' ) } value={ block.keys } fields={ inputs( doc ).filter( ( f ) => f.type !== 'password' ) } onChange={ ( keys ) => set( { keys } ) } /> }
				</Fragment>
			) }
			{ block.type === 'signature' && <FieldSelect label={ __( 'Whose', 'openforms' ) } help={ __( 'Without a field there is a line to sign by hand.', 'openforms' ) } value={ block.field } fields={ ofType( doc, 'signature', 'file' ) } none={ __( 'A line to sign on paper', 'openforms' ) } onChange={ ( field ) => set( { field } ) } /> }
			{ ( block.type === 'signature' ) && <Rich line optional label={ __( 'Name under the line', 'openforms' ) } value={ block.text } fields={ fields } onChange={ ( text ) => set( { text }, 'text' ) } /> }
			{ block.type === 'image' && <Field label={ __( 'Picture', 'openforms' ) }>{ () => <ImagePick value={ block.image } label={ __( 'Picture', 'openforms' ) } onChange={ ( image ) => set( { image: Number( image ) || 0 } ) } /> }</Field> }
			{ ! [ 'answers', 'line', 'break' ].includes( block.type ) && (
				<div className="of-pdfblock__set">
					{ block.type !== 'space' && <Choice label={ __( 'Position', 'openforms' ) } value={ block.align } onChange={ ( align ) => set( { align } ) } options={ [ { value: 'start', label: __( 'Start', 'openforms' ) }, { value: 'center', label: __( 'Centre', 'openforms' ) }, { value: 'end', label: __( 'End', 'openforms' ) } ] } /> }
					{ SIZED.includes( block.type ) && <Choice label={ __( 'Size', 'openforms' ) } value={ block.size } onChange={ ( size ) => set( { size } ) } options={ [ { value: 'small', label: 'S', title: __( 'Small', 'openforms' ) }, { value: 'medium', label: 'M', title: __( 'Medium', 'openforms' ) }, { value: 'large', label: 'L', title: __( 'Large', 'openforms' ) } ] } /> }
				</div>
			) }
		</Fragment>
	);
}

function Blocks( { doc, blocks, onChange } ) {
	const [ open, setOpen ] = useState( '' );
	const names = NAMES();
	const says = ( b ) => ( b.text || new window.DOMParser().parseFromString( b.html || '', 'text/html' ).body.textContent || '' ).replace( /\{[^}]*\}/g, '…' ).slice( 0, 60 );
	const move = ( from, to ) => {
		if ( to < 0 || to >= blocks.length ) {
			return;
		}
		const next = blocks.slice();
		next.splice( to, 0, next.splice( from, 1 )[ 0 ] );
		onChange( next );
	};
	return (
		<fieldset className="of-pdfblocks">
			<legend>{ __( 'What is on the page', 'openforms' ) }</legend>
			<ol>
				{ blocks.map( ( b, i ) => (
					<li key={ b.id } className={ open === b.id ? 'is-open' : '' }>
						<div className="of-pdfblock__head">
							<button type="button" aria-expanded={ open === b.id } disabled={ [ 'line', 'break' ].includes( b.type ) } onClick={ () => setOpen( open === b.id ? '' : b.id ) }><strong>{ names[ b.type ] }</strong><span dir="auto">{ says( b ) }</span></button>
							<Button small kind="ghost" icon="up" disabled={ i === 0 } onClick={ () => move( i, i - 1 ) } aria-label={ sprintf( __( 'Move up: %s', 'openforms' ), names[ b.type ] ) } />
							<Button small kind="ghost" icon="down" disabled={ i === blocks.length - 1 } onClick={ () => move( i, i + 1 ) } aria-label={ sprintf( __( 'Move down: %s', 'openforms' ), names[ b.type ] ) } />
							<Button small kind="ghost" icon="trash" disabled={ blocks.length === 1 } onClick={ () => onChange( blocks.filter( ( x ) => x.id !== b.id ) ) } aria-label={ sprintf( __( 'Remove: %s', 'openforms' ), names[ b.type ] ) } />
						</div>
						{ open === b.id && <div className="of-stack"><Block block={ b } doc={ doc } set={ ( patch, tag ) => onChange( blocks.map( ( x ) => ( x.id === b.id ? { ...x, ...patch } : x ) ), tag && b.id + tag ) } /></div> }
					</li>
				) ) }
			</ol>
			<div className="of-row">
				{ Object.entries( names ).map( ( [ type, name ] ) => <Button key={ type } small icon="plus" disabled={ blocks.length >= 60 } onClick={ () => {
					const block = blank( type );
					onChange( [ ...blocks, block ] );
					setOpen( block.id );
				} }>{ name }</Button> ) }
			</div>
		</fieldset>
	);
}

/* The page itself, made by the server a moment after the last change. */

const bytesOf = ( text ) => Uint8Array.from( window.atob( text ), ( c ) => c.charCodeAt( 0 ) );

function Preview( { doc, formId } ) {
	const [ state, setState ] = useState( { url: '', error: '', busy: true } );
	const wanted = JSON.stringify( [ doc.title, doc.fields, doc.settings.pdf ] );
	const turn = useRef( 0 );
	const held = useRef( '' );
	useEffect( () => {
		const mine = ++turn.current;
		setState( ( s ) => ( { ...s, busy: true } ) );
		const timer = window.setTimeout( async () => {
			try {
				const out = await post( '/after/preview', { doc, lang: doc.language || '', form: formId || 0 } );
				if ( mine === turn.current ) {
					window.URL.revokeObjectURL( held.current );
					held.current = window.URL.createObjectURL( new window.Blob( [ bytesOf( out.pdf ) ], { type: 'application/pdf' } ) );
					setState( { url: held.current, error: '', busy: false } );
				}
			} catch ( e ) {
				if ( mine === turn.current ) {
					setState( ( s ) => ( { ...s, error: errorText( e ), busy: false } ) );
				}
			}
		}, 900 );
		return () => window.clearTimeout( timer );
	}, [ wanted ] );
	useEffect( () => () => {
		turn.current++;
		window.URL.revokeObjectURL( held.current );
	}, [] );
	return (
		<div className="of-pdfsee" aria-busy={ state.busy }>
			{ state.error && <Notice tone="fail">{ state.error }</Notice> }
			{ state.url ? <iframe key={ state.url } src={ state.url + '#toolbar=0&navpanes=0&view=FitH' } title={ __( 'The PDF with sample answers', 'openforms' ) } /> : ! state.error && <p>{ __( 'Making the page…', 'openforms' ) }</p> }
			{ state.url && <p><span role="status">{ state.busy ? __( 'Making the page…', 'openforms' ) : __( 'With sample answers', 'openforms' ) }</span><a className="of-link" href={ state.url } target="_blank" rel="noopener"><Icon name="download" size={ 16 } />{ __( 'Open it whole', 'openforms' ) }</a></p> }
		</div>
	);
}

const SCRIPTS = () => ( { zh_hans: __( 'Chinese, simplified', 'openforms' ), zh_hant: __( 'Chinese, traditional', 'openforms' ), ja: __( 'Japanese', 'openforms' ), ko: __( 'Korean', 'openforms' ) } );

function Letters() {
	const [ fonts, setFonts ] = useState( kit().pdf.fonts );
	const [ busy, setBusy ] = useState( '' );
	const fetchOne = async ( name ) => {
		setBusy( name );
		try {
			const out = await post( '/after/font', { name } );
			kit().pdf.fonts = out.fonts;
			setFonts( out.fonts );
			toast( __( 'The letters are here', 'openforms' ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		} finally {
			setBusy( '' );
		}
	};
	return (
		<details className="of-more">
			<summary>{ __( 'Chinese, Japanese and Korean letters', 'openforms' ) }</summary>
			<p>{ __( 'Latin, Greek, Cyrillic, Arabic and Hebrew letters are included. These are large, so your site downloads them once from Google Fonts, when you press the button. No answer is sent there.', 'openforms' ) }</p>
			<div className="of-row">{ Object.entries( fonts ).map( ( [ name, there ] ) => ( there ? <span key={ name } className="of-badge of-badge--ok">{ SCRIPTS()[ name ] || name }</span> : <Button key={ name } small icon="download" busy={ busy === name } disabled={ !! busy || ! boot().can.manage_settings } onClick={ () => fetchOne( name ) }>{ SCRIPTS()[ name ] || name }</Button> ) ) }</div>
		</details>
	);
}

export function Pdf( { doc, part, set, openOptin, formId } ) {
	const { starters, missing } = kit().pdf;
	const starter = starters[ part.template ] || {};
	const types = Object.fromEntries( doc.fields.slice().reverse().map( ( f ) => [ f.type, f.key ] ) );
	const own = part.blocks.length > 0;
	const name = types.name || types.text || 'name';
	const blocks = own ? part.blocks : ( starter.blocks || [] ).map( ( b ) => ( { ...blank( b.type ), ...b, text: ( b.text || '' ).replace( '{field:name}', `{field:${ name }}` ) } ) );
	const accent = part.color || ( starter.set || {} ).color || '#0f4a3c';
	return (
		<Fragment>
			{ missing.length > 0 && <Notice tone="fail">{ sprintf( __( 'This server lacks what a PDF needs. Ask your host to turn on the PHP extensions: %s.', 'openforms' ), missing.join( ', ' ) ) }</Notice> }
			{ boot().can.manage_settings && <Closed /> }
			<Choice tiles label={ __( 'Start from', 'openforms' ) } value={ part.template } onChange={ ( template ) => set( { template, ...starters[ template ].set } ) } options={ Object.entries( starters ).map( ( [ value, s ] ) => ( { value, label: s.label, title: s.text, art: <Paper name={ value } color={ value === part.template ? accent : s.set.color } /> } ) ) } />
			<p className="of-muted">{ starter.text }</p>
			<div className="of-pdf">
				<div className="of-stack">
					<div className="of-row">
						<Field label={ __( 'Logo', 'openforms' ) }>{ () => <ImagePick value={ part.logo } label={ __( 'Logo', 'openforms' ) } onChange={ ( logo ) => set( { logo: Number( logo ) || 0 } ) } /> }</Field>
						<Color label={ __( 'Colour', 'openforms' ) } value={ accent } onChange={ ( color ) => set( { color }, 'color' ) } />
					</div>
					<Rich line label={ __( 'Title', 'openforms' ) } placeholder={ __( 'The name of the form', 'openforms' ) } value={ part.title } fields={ doc.fields } onChange={ ( title ) => set( { title }, 'title' ) } />
					<Blocks doc={ doc } blocks={ blocks } onChange={ ( next, tag ) => set( { blocks: next }, tag ) } />
					{ own && <div><Button small kind="ghost" icon="reset" onClick={ () => set( { blocks: [] } ) }>{ __( 'Back to the texts of the template', 'openforms' ) }</Button></div> }
					<details className="of-more">
						<summary>{ __( 'Paper and letters', 'openforms' ) }</summary>
						<Choice label={ __( 'Letters', 'openforms' ) } value={ part.font } onChange={ ( font ) => set( { font } ) } options={ [ { value: 'sans', label: __( 'Plain', 'openforms' ) }, { value: 'serif', label: __( 'Book', 'openforms' ) }, { value: 'display', label: __( 'Elegant', 'openforms' ) } ] } />
						<div className="of-grid">
							<Select label={ __( 'Paper', 'openforms' ) } value={ part.paper } onChange={ ( paper ) => set( { paper } ) } options={ [ 'A4', 'A5', 'Letter', 'Legal' ].map( ( value ) => ( { value, label: value } ) ) } />
							<Num label={ __( 'Margin, in millimetres', 'openforms' ) } min="8" max="50" value={ part.margin } onChange={ ( margin ) => set( { margin }, 'margin' ) } />
						</div>
						<Switch label={ __( 'Wide page', 'openforms' ) } checked={ part.landscape } onChange={ ( landscape ) => set( { landscape } ) } />
					</details>
					<details className="of-more">
						<summary>{ __( 'Top and bottom of each page', 'openforms' ) }</summary>
						<Rich line optional label={ __( 'At the top of each page', 'openforms' ) } value={ part.header } fields={ doc.fields } onChange={ ( header ) => set( { header }, 'header' ) } />
						<Rich line optional label={ __( 'At the bottom of each page', 'openforms' ) } value={ part.footer } fields={ doc.fields } onChange={ ( footer ) => set( { footer }, 'footer' ) } />
						<Switch label={ __( 'Page numbers', 'openforms' ) } checked={ part.numbers } onChange={ ( numbers ) => set( { numbers } ) } />
					</details>
					<Letters />
				</div>
				<Preview doc={ doc } formId={ formId } />
			</div>
			<h4>{ __( 'Who gets it', 'openforms' ) }</h4>
			{ doc.notifications.length > 0 && <FieldTicks label={ __( 'Attached to these e-mails', 'openforms' ) } value={ part.attach } fields={ doc.notifications.map( ( n ) => ( { key: n.id, label: n.name || n.id, type: 'text' } ) ) } onChange={ ( attach ) => set( { attach } ) } /> }
			<Switch label={ __( 'Button on the thank-you screen', 'openforms' ) } checked={ part.on_screen } onChange={ ( on_screen ) => set( { on_screen } ) } />
			<Waits label={ __( 'When does the person get it?', 'openforms' ) } value={ part.wait } onChange={ ( wait ) => set( { wait } ) } doc={ doc } openOptin={ openOptin } />
			<div className="of-grid">
				<Num label={ __( 'Days the link works', 'openforms' ) } help={ __( '0 for no end.', 'openforms' ) } min="0" max="3650" value={ part.days } onChange={ ( days ) => set( { days }, 'days' ) } />
				<Rich line label={ __( 'Name of the file', 'openforms' ) } placeholder={ __( 'Form name and entry number', 'openforms' ) } value={ part.name } fields={ doc.fields } onChange={ ( v ) => set( { name: v }, 'name' ) } />
			</div>
			<p className="of-muted">{ __( 'You find the PDF on the page of each entry, and many together from the list of entries.', 'openforms' ) }</p>
		</Fragment>
	);
}

export const pdfSays = ( part ) => {
	const what = ( ( kit().pdf.starters || {} )[ part.template ] || {} ).label || part.template;
	if ( part.attach.length ) {
		return sprintf( part.on_screen ? __( '%s, attached to e-mails and on the screen', 'openforms' ) : __( '%s, attached to e-mails', 'openforms' ), what );
	}
	return sprintf( part.on_screen ? __( '%s, with a button on the screen', 'openforms' ) : __( '%s, only for you', 'openforms' ), what );
};
