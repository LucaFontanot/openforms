// The kinds of field: how they are grouped, what they are for, which ones this person uses most.
import { __ } from '../wp';
import { boot } from '../api';
import { recall, keep } from '../ui/memory';

export const GROUPS = () => ( {
	text: __( 'Text and contacts', 'openforms' ),
	choice: __( 'Choices', 'openforms' ),
	number: __( 'Numbers', 'openforms' ),
	rating: __( 'Ratings and scales', 'openforms' ),
	price: __( 'Prices and payments', 'openforms' ),
	file: __( 'Files and signature', 'openforms' ),
	date: __( 'Date and time', 'openforms' ),
	place: __( 'Places', 'openforms' ),
	consent: __( 'Consent', 'openforms' ),
	structure: __( 'Layout', 'openforms' ),
	display: __( 'Texts and pictures', 'openforms' ),
	data: __( 'Hidden data', 'openforms' ),
} );
// Names other parts of the plugin may use for the same groups.
const SAME = { files: 'file', upload: 'file', ratings: 'rating', prices: 'price', payment: 'price', payments: 'price', layout: 'structure' };

// The usual ones first, the rest as the server lists them.
const ORDER = 'text textarea name email phone url richtext username password mask number currency radio checkboxes select multiselect yesno date time daterange address country state postcode privacy terms section page repeater html hidden'.split( ' ' );
const rank = ( t ) => ( ORDER.indexOf( t.type ) + 1 ) || ORDER.length + 1;

// What each one is for, with words people may search by.
const ABOUT = () => ( {
	text: [ __( 'A short answer on one line.', 'openforms' ), 'input single line' ],
	repeater: [ __( 'Fields filled in once for each person, item or line: people add as many as they need.', 'openforms' ), 'repeat group rows list participants children order lines multiple' ],
	textarea: [ __( 'A longer answer on several lines.', 'openforms' ), 'message comment paragraph' ],
	name: [ __( 'First and last name, with a title or middle name if you want.', 'openforms' ), 'surname person' ],
	email: [ __( 'An address checked as it is typed. Can be asked twice.', 'openforms' ), 'mail newsletter' ],
	phone: [ __( 'A phone number, with the country code if you want.', 'openforms' ), 'telephone mobile whatsapp' ],
	url: [ __( 'The address of a website.', 'openforms' ), 'link website' ],
	richtext: [ __( 'Text the visitor can format: bold, lists, links.', 'openforms' ), 'editor formatted' ],
	username: [ __( 'A name to sign in with.', 'openforms' ), 'account login register' ],
	password: [ __( 'Typed as dots, never stored as it is.', 'openforms' ), 'account login register secret' ],
	mask: [ __( 'A code that must follow a pattern, such as AB-1234.', 'openforms' ), 'pattern format code tax plate' ],
	number: [ __( 'A number, with a smallest and a largest one.', 'openforms' ), 'quantity amount' ],
	currency: [ __( 'An amount of money.', 'openforms' ), 'price money euro dollar budget' ],
	radio: [ __( 'One answer out of a few, all in sight.', 'openforms' ), 'single choice option' ],
	checkboxes: [ __( 'Several answers out of a list.', 'openforms' ), 'multiple choice option tick' ],
	select: [ __( 'One answer from a menu. Good for long lists.', 'openforms' ), 'dropdown menu list' ],
	multiselect: [ __( 'Several answers from a menu with search.', 'openforms' ), 'dropdown tags multiple' ],
	yesno: [ __( 'A question with only two answers.', 'openforms' ), 'toggle switch boolean' ],
	date: [ __( 'A day, with the first and the last one allowed.', 'openforms' ), 'calendar day birthday' ],
	time: [ __( 'An hour of the day.', 'openforms' ), 'hour clock appointment' ],
	daterange: [ __( 'From one day to another.', 'openforms' ), 'period booking stay calendar' ],
	address: [ __( 'Street, city, postcode and country, in the order of the country.', 'openforms' ), 'street shipping' ],
	country: [ __( 'A menu with all countries.', 'openforms' ), 'nation' ],
	state: [ __( 'State or province of a country.', 'openforms' ), 'province region' ],
	postcode: [ __( 'Checked against the format of the country.', 'openforms' ), 'zip cap' ],
	privacy: [ __( 'A box to tick, with a link to your privacy policy.', 'openforms' ), 'gdpr consent' ],
	terms: [ __( 'A box to tick, with a link to your terms.', 'openforms' ), 'conditions consent' ],
	section: [ __( 'A title over a group of fields.', 'openforms' ), 'heading group' ],
	page: [ __( 'What follows goes to a new page, with Next and Back.', 'openforms' ), 'step multi wizard break' ],
	html: [ __( 'Your own text, pictures or HTML between the fields.', 'openforms' ), 'paragraph custom code' ],
	file: [ __( 'Files dropped or chosen, with their progress. Pictures, documents and more.', 'openforms' ), 'upload attachment photo document cv' ],
	signature: [ __( 'Signed with a finger, a pen or the mouse, or by typing the name.', 'openforms' ), 'sign contract' ],
	slider: [ __( 'A number chosen on a line.', 'openforms' ), 'range bar' ],
	range: [ __( 'From one number to another, on a line with two handles.', 'openforms' ), 'slider budget between' ],
	rating: [ __( 'Stars, hearts, faces or an icon of yours.', 'openforms' ), 'stars review vote feedback' ],
	scale: [ __( 'From 0 to 10, as in “Would you recommend us?”.', 'openforms' ), 'nps likert survey score' ],
	matrix: [ __( 'Several questions with the same answers, in a table.', 'openforms' ), 'grid likert survey table' ],
	ranking: [ __( 'Items to put in order by dragging them.', 'openforms' ), 'order sort priority drag' ],
	color: [ __( 'A colour, free or among those you offer.', 'openforms' ), 'color picker swatch' ],
	toggle: [ __( 'On or off.', 'openforms' ), 'switch yes no' ],
	quantity: [ __( 'A whole number with buttons to add and take one.', 'openforms' ), 'number stepper pieces' ],
	product: [ __( 'Something with a price and a picture, once or in any quantity.', 'openforms' ), 'price shop order item' ],
	payment: [ __( 'The bill, the discount code and the ways to pay.', 'openforms' ), 'pay checkout donation stripe paypal card bank' ],
	calculation: [ __( 'A total or any formula with the other answers, live.', 'openforms' ), 'math formula total sum quote' ],
	serial: [ __( 'A number that goes up with each entry, such as INV-0042.', 'openforms' ), 'unique id progressive ticket' ],
	heading: [ __( 'A title between the fields.', 'openforms' ), 'title h2 h3' ],
	paragraph: [ __( 'A text between the fields, with bold, lists and links.', 'openforms' ), 'text words' ],
	alert: [ __( 'A box that stands out: a note, a warning, good news.', 'openforms' ), 'notice warning info box' ],
	image: [ __( 'A picture from your library.', 'openforms' ), 'photo logo picture' ],
	video: [ __( 'YouTube, Vimeo or your own file. Nothing loads before play.', 'openforms' ), 'youtube vimeo film' ],
	map: [ __( 'A map of a place, loaded after a click.', 'openforms' ), 'google openstreetmap place directions' ],
	divider: [ __( 'A line, with a word in it if you want.', 'openforms' ), 'separator line hr' ],
	spacer: [ __( 'Empty space.', 'openforms' ), 'gap space' ],
	button: [ __( 'A button that opens a page.', 'openforms' ), 'link cta' ],
	hidden: [ __( 'Data sent along that visitors do not see.', 'openforms' ), 'utm tracking' ],
} );

export const about = ( type ) => {
	const t = boot().field_types.find( ( x ) => x.type === type ) || {};
	return t.description || ( ABOUT()[ type ] || [ '' ] )[ 0 ];
};

export function search( text ) {
	const q = text.trim().toLowerCase();
	const words = ABOUT();
	const list = boot().field_types.filter( ( t ) => ! q || [ t.name, t.type, about( t.type ), ( words[ t.type ] || [] )[ 1 ] || '' ].join( ' ' ).toLowerCase().includes( q ) );
	// A name that starts with the words comes before a description that has them.
	const score = ( t ) => ( ! q ? 0 : t.name.toLowerCase().startsWith( q ) ? 0 : t.name.toLowerCase().includes( q ) ? 1 : 2 );
	return list.sort( ( a, b ) => score( a ) - score( b ) || rank( a ) - rank( b ) );
}

export function grouped( list ) {
	const names = GROUPS();
	const groups = {};
	list.forEach( ( t ) => {
		const id = SAME[ t.group ] || t.group;
		( groups[ id ] = groups[ id ] || [] ).push( t );
	} );
	const known = Object.keys( names ).filter( ( id ) => groups[ id ] );
	const others = Object.keys( groups ).filter( ( id ) => ! names[ id ] );
	return [ ...known, ...others ].map( ( id ) => ( { id, name: names[ id ] || id.charAt( 0 ).toUpperCase() + id.slice( 1 ), types: groups[ id ] } ) );
}

const USED = 'fields-used';
const LIKED = 'fields-liked';
export const countUse = ( type ) => {
	const used = recall( USED, {} );
	keep( USED, { ...used, [ type ]: ( used[ type ] || 0 ) + 1 } );
};
export const liked = () => recall( LIKED );
export const like = ( type ) => keep( LIKED, liked().includes( type ) ? liked().filter( ( t ) => t !== type ) : [ ...liked(), type ] );
export const mostUsed = ( most ) => {
	const used = recall( USED, {} );
	return Object.keys( used ).filter( ( type ) => used[ type ] > 1 && boot().field_types.some( ( t ) => t.type === type ) ).sort( ( a, b ) => used[ b ] - used[ a ] ).slice( 0, most );
};
