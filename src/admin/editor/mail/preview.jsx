// The e-mail as it will arrive, made by the server with the code that sends it.
import { h, useState, useEffect, useRef, useLayoutEffect, __, sprintf } from '../../wp';
import { boot, post } from '../../api';
import { errorText } from '../../hooks';
import { Button, Choice, Notice, Select, Text, cx, formatDate, toast } from '../../ui';

// A frame without scripts that loads nothing but the pictures of this site.
export const framed = ( html, dark ) => {
	const policy = `<meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'; img-src data: ${ window.location.origin }">`;
	// The device decides about dark mode; here the person does.
	const seen = String( html ).replace( /@media \(prefers-color-scheme: ?dark\)/g, dark ? '@media all' : '@media not all' ).replace( /<meta name="(supported-)?color-schemes?"[^>]*>/g, '' );
	return /<head[^>]*>/i.test( seen ) ? seen.replace( /<head[^>]*>/i, ( head ) => head + policy ) : '<!doctype html><meta charset="utf-8">' + policy + seen;
};

export function Frame( { html, title, phone, dark } ) {
	const box = useRef();
	const [ size, setSize ] = useState( { w: 0, h: 0 } );
	useLayoutEffect( () => {
		const see = () => box.current && setSize( { w: box.current.clientWidth, h: box.current.clientHeight } );
		see();
		const watch = new window.ResizeObserver( see );
		watch.observe( box.current );
		return () => watch.disconnect();
	}, [] );
	const wide = phone ? 375 : 680;
	const scale = Math.min( 1, size.w / wide || 1 );
	return (
		<div ref={ box } className={ cx( 'lbf-a-mailstage', phone && 'is-phone', dark && 'is-dark' ) }>
			<iframe sandbox="" title={ title } srcDoc={ framed( html, dark ) } style={ { width: phone ? wide : Math.max( wide, size.w ), height: size.h / scale || '100%', transform: scale < 1 ? `scale(${ scale })` : undefined } } />
		</div>
	);
}

function InboxRow( { mail } ) {
	return (
		<div className="lbf-a-inboxrow" aria-label={ __( 'In the list of messages', 'liberonda-forms' ) } role="group">
			<span className="lbf-a-inboxrow__face" aria-hidden="true">{ ( mail.from_name || '?' ).trim().charAt( 0 ).toUpperCase() }</span>
			<div>
				<p><strong dir="auto">{ mail.from_name }</strong><span dir="ltr">{ mail.from }</span></p>
				<p className="lbf-a-inboxrow__subject" dir="auto">{ mail.subject || __( '(no subject)', 'liberonda-forms' ) }</p>
				<p className="lbf-a-inboxrow__pre" dir="auto">{ mail.preheader }</p>
			</div>
		</div>
	);
}

function TestMail( { body } ) {
	const [ to, setTo ] = useState( boot().user.email );
	const [ busy, setBusy ] = useState( false );
	const [ result, setResult ] = useState( null );
	const send = async ( e ) => {
		e.preventDefault();
		setBusy( true );
		setResult( null );
		try {
			const out = await post( '/mail/send-test', { ...body, to } );
			if ( out.sent ) {
				toast( sprintf( __( 'Test sent to %s', 'liberonda-forms' ), out.to ) );
			}
			setResult( out.sent ? null : { text: out.explain || __( 'The site could not send the message.', 'liberonda-forms' ), error: out.error } );
		} catch ( error ) {
			setResult( { text: errorText( error ) } );
		} finally {
			setBusy( false );
		}
	};
	return (
		<form className="lbf-a-mailtest" onSubmit={ send }>
			<div className="lbf-a-row lbf-a-row--end">
				<Text label={ __( 'Send me a test', 'liberonda-forms' ) } type="email" value={ to } onChange={ setTo } readOnly={ ! boot().can.manage_settings } />
				<Button type="submit" icon="mail" busy={ busy }>{ __( 'Send', 'liberonda-forms' ) }</Button>
			</div>
			<div role="status">{ result && <Notice tone="fail">{ result.text }{ result.error && <small dir="auto">{ result.error }</small> }</Notice> }</div>
		</form>
	);
}

const language = ( code ) => {
	const known = ( boot().languages || {} )[ code ];
	return ( known && ( known.name || known.label ) ) || ( typeof known === 'string' ? known : code );
};

export function Preview( { doc, formId, mail, entries } ) {
	const [ device, setDevice ] = useState( 'desktop' );
	const [ dark, setDark ] = useState( false );
	const [ entry, setEntry ] = useState( 0 );
	const [ lang, setLang ] = useState( '' );
	const [ made, setMade ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const last = useRef( 0 );
	const body = { doc, form: formId, mail, entry: entry || '', lang };
	// Asked again when the typing stops. An older answer never covers a newer one.
	const wanted = JSON.stringify( [ doc.notifications, doc.fields, doc.settings, doc.title, doc.design, doc.translations, mail, entry, lang ] );
	useEffect( () => {
		const mine = ++last.current;
		const wait = window.setTimeout( () => {
			setBusy( true );
			post( '/mail/preview', body ).then( ( out ) => {
				if ( mine === last.current ) {
					setMade( out );
					setError( '' );
				}
			}, ( e ) => mine === last.current && setError( errorText( e ) ) ).finally( () => mine === last.current && setBusy( false ) );
		}, made ? 450 : 0 );
		return () => window.clearTimeout( wait );
	}, [ wanted ] );
	useEffect( () => () => {
		last.current = -1;
	}, [] );
	const languages = doc.languages || [];
	return (
		<section className="lbf-a-mailpreview" aria-label={ __( 'Preview of the e-mail', 'liberonda-forms' ) } aria-busy={ busy }>
			<div className="lbf-a-mailpreview__bar">
				<Choice label={ __( 'Screen', 'liberonda-forms' ) } value={ device } onChange={ setDevice } options={ [
					{ value: 'desktop', icon: 'desktop-size', label: __( 'Computer', 'liberonda-forms' ) },
					{ value: 'phone', icon: 'phone-size', label: __( 'Phone', 'liberonda-forms' ) },
				] } />
				<Choice label={ __( 'Light or dark', 'liberonda-forms' ) } value={ dark ? 'dark' : 'light' } onChange={ ( v ) => setDark( v === 'dark' ) } options={ [
					{ value: 'light', label: __( 'Light', 'liberonda-forms' ) },
					{ value: 'dark', label: __( 'Dark', 'liberonda-forms' ) },
				] } />
				{ entries.length > 0 && mail !== 'optin' && <Select label={ __( 'Filled in with', 'liberonda-forms' ) } value={ entry } onChange={ ( v ) => setEntry( Number( v ) ) } options={ [ { value: 0, label: __( 'Sample answers', 'liberonda-forms' ) }, ...entries.map( ( e ) => ( { value: e.id, label: sprintf( __( 'Entry %1$d, %2$s', 'liberonda-forms' ), e.id, formatDate( e.date ) ) } ) ) ] } /> }
				{ languages.length > 1 && <Select label={ __( 'Language', 'liberonda-forms' ) } value={ lang || doc.language } onChange={ setLang } options={ languages.map( ( l ) => ( { value: l, label: language( l ) } ) ) } /> }
			</div>
			{ error && <Notice tone="fail">{ error }</Notice> }
			{ made && <InboxRow mail={ made } /> }
			{ made && made.too_large && <Notice tone="warn">{ __( 'This message is large: Gmail shows only the first part of it.', 'liberonda-forms' ) }</Notice> }
			{ made ? <Frame html={ made.html } title={ __( 'The e-mail', 'liberonda-forms' ) } phone={ device === 'phone' } dark={ dark } /> : <div className="lbf-a-mailstage" /> }
			{ made && (
				<details className="lbf-a-more lbf-a-mailplain">
					<summary>{ __( 'Plain text version', 'liberonda-forms' ) }</summary>
					<pre className="lbf-a-mailtext" tabIndex={ 0 } dir="auto">{ made.text }</pre>
				</details>
			) }
			<TestMail key={ mail } body={ body } />
		</section>
	);
}
