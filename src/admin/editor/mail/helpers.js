// What the parts of the e-mail designer share.
import { __, _x, sprintf } from '../../wp';
import { boot } from '../../api';
import { uid, fieldLabel, fieldType } from '../model';
import { tagList } from '../tags';

export const kit = () => ( boot().modules || {} ).mail_design || { optin: {}, themes: [], fonts: {}, social: {}, icons: '', brand: {}, starters: [], site: '', email: '', from: {} };

export const EMPTY_LOOK = { theme: '', accent: '', background: '', card: '', text: '', font: '', button: '', width: 0, logo: 0, logo_width: 0 };
export const EMPTY_DELAY = { mode: 'now', amount: 1, unit: 'hours', field: '', side: 'before', time: '09:00' };
export const EMPTY_ATTACH = { uploads: false, csv: false, files: [] };

// Every key, also for an e-mail that has a plain message only.
export const whole = ( n ) => ( {
	preheader: '',
	format: 'text',
	from_name: '',
	from_email: '',
	priority: 'normal',
	language: 'form',
	confirmed: false,
	event: 'sent',
	...n,
	routes: n.routes || [],
	to: n.to || [],
	cc: n.cc || [],
	bcc: n.bcc || [],
	blocks: n.blocks || [],
	look: { ...EMPTY_LOOK, ...n.look },
	delay: { ...EMPTY_DELAY, ...n.delay },
	attach: { ...EMPTY_ATTACH, ...n.attach },
} );

// Whether an e-mail differs from the common look in anything.
export const hasLook = ( n ) => Object.keys( EMPTY_LOOK ).some( ( k ) => ( n.look || {} )[ k ] );

export const emailFields = ( fields ) => fields.filter( ( f ) => f.type === 'email' );
export const answerFields = ( fields ) => fields.filter( ( f ) => fieldType( f.type ).is_input && f.type !== 'password' );

const NAMED = /^\{field:([a-z0-9_]+)\}$/;

// The part of the tab to open next, when another tab leads there.
export const opening = { at: '' };

// Who reads it: the person who writes, the owner, or somebody else.
export function audience( n ) {
	const to = n.to || [];
	if ( to.some( ( a ) => NAMED.test( a ) ) ) {
		return 'person';
	}
	const mine = [ '{site:email}', kit().email, boot().user.email ].filter( Boolean ).map( ( a ) => a.toLowerCase() );
	return ! to.length || to.some( ( a ) => mine.includes( a.toLowerCase() ) ) ? 'owner' : 'others';
}

export const tagName = ( tag, fields ) => {
	for ( const group of tagList( fields ) ) {
		const found = group.items.find( ( i ) => i.tag === tag );
		if ( found ) {
			return found.label;
		}
	}
	return '';
};

export const addressName = ( address, fields ) => {
	const m = NAMED.exec( address );
	if ( m ) {
		const f = fields.find( ( x ) => x.key === m[ 1 ] );
		return f ? sprintf( __( 'Whoever fills in “%s”', 'liberonda-forms' ), fieldLabel( f ) ) : sprintf( __( 'A field that is gone (%s)', 'liberonda-forms' ), m[ 1 ] );
	}
	return address === '{site:email}' ? sprintf( __( 'Site address (%s)', 'liberonda-forms' ), kit().email ) : address;
};

/* Blocks */

const BASE = () => ( {
	heading: { text: __( 'A heading', 'liberonda-forms' ), level: 1, align: 'start', color: '' },
	text: { html: '', align: 'start', size: 'normal' },
	answers: { layout: 'table', fields: [], empty: false },
	button: { label: _x( 'Open', 'text of a button', 'liberonda-forms' ), url: '{site:url}', align: 'start', wide: false, style: 'filled', color: '' },
	image: { image: 0, alt: '', url: '', width: 100, align: 'start' },
	divider: { style: 'solid', color: '' },
	spacer: { height: 24 },
	signature: { image: 0, name: '{site:name}', role: '', details: '' },
	social: { align: 'start' },
	columns: { split: 'equal', columns: [ [], [] ] },
} );

export const newBlock = ( type, data = {} ) => {
	const block = { id: uid( 'b' ), type, ...BASE()[ type ], ...data };
	if ( type === 'columns' ) {
		block.columns = block.columns.map( ( column ) => column.map( ( b ) => newBlock( b.type, b ) ) );
	}
	return block;
};

export const copyBlock = ( block ) => ( { ...block, id: uid( 'b' ), ...( block.columns ? { columns: block.columns.map( ( c ) => c.map( copyBlock ) ) } : {} ) } );

export const TYPES = () => [
	{ type: 'heading', name: __( 'Heading', 'liberonda-forms' ), words: 'title h1' },
	{ type: 'text', name: __( 'Text', 'liberonda-forms' ), words: 'paragraph list link' },
	{ type: 'answers', name: __( 'Answers', 'liberonda-forms' ), words: 'table fields data entry' },
	{ type: 'button', name: __( 'Button', 'liberonda-forms' ), words: 'link action' },
	{ type: 'image', name: __( 'Picture', 'liberonda-forms' ), words: 'image photo logo' },
	{ type: 'columns', name: __( 'Columns', 'liberonda-forms' ), words: 'side two three' },
	{ type: 'divider', name: __( 'Line', 'liberonda-forms' ), words: 'divider separator' },
	{ type: 'spacer', name: __( 'Space', 'liberonda-forms' ), words: 'gap margin' },
	{ type: 'signature', name: __( 'Signature', 'liberonda-forms' ), words: 'name person sign' },
	{ type: 'social', name: __( 'Social links', 'liberonda-forms' ), words: 'facebook instagram linkedin' },
];

export const typeName = ( type ) => ( TYPES().find( ( t ) => t.type === type ) || { name: type } ).name;

/* Ready e-mails */

// "{field:@name}" stands for the first field of that kind. A greeting without its name stays a greeting.
function settle( text, fields ) {
	if ( typeof text !== 'string' ) {
		return text;
	}
	const first = {
		email: fields.find( ( f ) => f.type === 'email' ),
		name: fields.find( ( f ) => f.type === 'name' ) || fields.find( ( f ) => f.type === 'text' && /name|nome|nom\b/i.test( f.key + ' ' + f.label ) ),
		date: fields.find( ( f ) => f.type === 'date' || f.type === 'daterange' ),
	};
	return text.replace( /( ?[^\s<>{}]*)? ?\{field:@(email|name|date)\}/g, ( all, word, kind ) => {
		const f = first[ kind ];
		if ( f ) {
			return all.replace( `@${ kind }`, f.key );
		}
		// "from {name}", "for {date}": the little word goes with it. "Hello" stays.
		return kind === 'name' && /^ ?\p{Lu}/u.test( word || '' ) ? word : '';
	} ).replace( /:\s*$/, '' ).trim();
}

export function fromStarter( starter, fields ) {
	const blocks = starter.blocks.map( ( b ) => {
		const out = { ...b };
		[ 'text', 'html', 'label', 'name', 'role', 'details' ].forEach( ( k ) => {
			if ( out[ k ] ) {
				out[ k ] = settle( out[ k ], fields );
			}
		} );
		return newBlock( out.type, out );
	} );
	const email = emailFields( fields )[ 0 ];
	return whole( {
		id: uid( 'n' ),
		name: starter.name,
		enabled: true,
		to: starter.to === 'person' ? ( email ? [ `{field:${ email.key }}` ] : [] ) : [ '{site:email}' ],
		reply_to: starter.to === 'person' ? '' : ( email ? email.key : '' ),
		subject: settle( starter.subject, fields ),
		preheader: settle( starter.preheader, fields ),
		message: '',
		when: null,
		format: 'blocks',
		blocks,
		look: { ...EMPTY_LOOK, theme: starter.theme },
		confirmed: !! starter.optin,
		language: starter.to === 'person' ? 'visitor' : 'form',
	} );
}

// The text of an e-mail as blocks: what it says stays the same.
export function toBlocks( message, fields ) {
	const text = String( message || '' );
	const blocks = [];
	text.split( /(?:<p>\s*)?\{all_fields\}(?:\s*<\/p>)?/ ).forEach( ( part, i ) => {
		if ( i ) {
			blocks.push( newBlock( 'answers' ) );
		}
		const inner = part.trim();
		if ( inner ) {
			blocks.push( newBlock( 'text', { html: /<(p|ul|ol|div|h\d|table)\b/i.test( inner ) ? inner : inner.split( /\n{2,}/ ).map( ( p ) => `<p>${ p.trim().replace( /\n/g, '<br>' ) }</p>` ).join( '' ) } ) );
		}
	} );
	return blocks.length ? blocks : [ newBlock( 'answers' ) ];
}

/* Pictures and files of the media library */

export const canPick = () => !! ( window.wp && window.wp.media );

export function pickMedia( { title, multiple = false, type } ) {
	return new Promise( ( done ) => {
		const frame = window.wp.media( { title, multiple, library: type ? { type } : undefined, button: { text: __( 'Use it', 'liberonda-forms' ) } } );
		frame.on( 'select', () => done( frame.state().get( 'selection' ).toJSON() ) );
		frame.open();
	} );
}
