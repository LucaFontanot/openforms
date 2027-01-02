// The kinds of field: how they are grouped, what they are for, which ones this person uses most.
import { __ } from '../wp';
import { boot } from '../api';
import { recall, keep } from '../ui/memory';

export const GROUPS = () => ( {
	text: __( 'Text and contacts', 'liberonda-forms' ),
	choice: __( 'Choices', 'liberonda-forms' ),
	number: __( 'Numbers', 'liberonda-forms' ),
	rating: __( 'Ratings and scales', 'liberonda-forms' ),
	price: __( 'Prices and payments', 'liberonda-forms' ),
	file: __( 'Files and signature', 'liberonda-forms' ),
	date: __( 'Date and time', 'liberonda-forms' ),
	place: __( 'Places', 'liberonda-forms' ),
	consent: __( 'Consent', 'liberonda-forms' ),
	structure: __( 'Layout', 'liberonda-forms' ),
	display: __( 'Texts and pictures', 'liberonda-forms' ),
	data: __( 'Hidden data', 'liberonda-forms' ),
} );
// Names other parts of the plugin may use for the same groups.
const SAME = { files: 'file', upload: 'file', ratings: 'rating', prices: 'price', payment: 'price', payments: 'price', layout: 'structure' };

// The usual ones first, the rest as the server lists them.
const ORDER = 'text textarea name email phone url richtext username password mask number currency radio checkboxes select multiselect yesno date time daterange address country state postcode privacy terms section page repeater html hidden'.split( ' ' );
const rank = ( t ) => ( ORDER.indexOf( t.type ) + 1 ) || ORDER.length + 1;

// What each one is for, with words people may search by.
const ABOUT = () => ( {
	text: [ __( 'A short answer on one line.', 'liberonda-forms' ), 'input single line' ],
	repeater: [ __( 'Fields filled in once for each person, item or line: people add as many as they need.', 'liberonda-forms' ), 'repeat group rows list participants children order lines multiple' ],
	textarea: [ __( 'A longer answer on several lines.', 'liberonda-forms' ), 'message comment paragraph' ],
	name: [ __( 'First and last name, with a title or middle name if you want.', 'liberonda-forms' ), 'surname person' ],
	email: [ __( 'An address checked as it is typed. Can be asked twice.', 'liberonda-forms' ), 'mail newsletter' ],
	phone: [ __( 'A phone number, with the country code if you want.', 'liberonda-forms' ), 'telephone mobile whatsapp' ],
	url: [ __( 'The address of a website.', 'liberonda-forms' ), 'link website' ],
	richtext: [ __( 'Text the visitor can format: bold, lists, links.', 'liberonda-forms' ), 'editor formatted' ],
	username: [ __( 'A name to sign in with.', 'liberonda-forms' ), 'account login register' ],
	password: [ __( 'Typed as dots, never stored as it is.', 'liberonda-forms' ), 'account login register secret' ],
	mask: [ __( 'A code that must follow a pattern, such as AB-1234.', 'liberonda-forms' ), 'pattern format code tax plate' ],
	number: [ __( 'A number, with a smallest and a largest one.', 'liberonda-forms' ), 'quantity amount' ],
	currency: [ __( 'An amount of money.', 'liberonda-forms' ), 'price money euro dollar budget' ],
	radio: [ __( 'One answer out of a few, all in sight.', 'liberonda-forms' ), 'single choice option' ],
	checkboxes: [ __( 'Several answers out of a list.', 'liberonda-forms' ), 'multiple choice option tick' ],
	select: [ __( 'One answer from a menu. Good for long lists.', 'liberonda-forms' ), 'dropdown menu list' ],
	multiselect: [ __( 'Several answers from a menu with search.', 'liberonda-forms' ), 'dropdown tags multiple' ],
	yesno: [ __( 'A question with only two answers.', 'liberonda-forms' ), 'toggle switch boolean' ],
	date: [ __( 'A day, with the first and the last one allowed.', 'liberonda-forms' ), 'calendar day birthday' ],
	time: [ __( 'An hour of the day.', 'liberonda-forms' ), 'hour clock appointment' ],
	daterange: [ __( 'From one day to another.', 'liberonda-forms' ), 'period booking stay calendar' ],
	address: [ __( 'Street, city, postcode and country, in the order of the country.', 'liberonda-forms' ), 'street shipping' ],
	country: [ __( 'A menu with all countries.', 'liberonda-forms' ), 'nation' ],
	state: [ __( 'State or province of a country.', 'liberonda-forms' ), 'province region' ],
	postcode: [ __( 'Checked against the format of the country.', 'liberonda-forms' ), 'zip cap' ],
	privacy: [ __( 'A box to tick, with a link to your privacy policy.', 'liberonda-forms' ), 'gdpr consent' ],
	terms: [ __( 'A box to tick, with a link to your terms.', 'liberonda-forms' ), 'conditions consent' ],
	section: [ __( 'A title over a group of fields.', 'liberonda-forms' ), 'heading group' ],
	page: [ __( 'What follows goes to a new page, with Next and Back.', 'liberonda-forms' ), 'step multi wizard break' ],
	html: [ __( 'Your own text, pictures or HTML between the fields.', 'liberonda-forms' ), 'paragraph custom code' ],
	file: [ __( 'Files dropped or chosen, with their progress. Pictures, documents and more.', 'liberonda-forms' ), 'upload attachment photo document cv' ],
	signature: [ __( 'Signed with a finger, a pen or the mouse, or by typing the name.', 'liberonda-forms' ), 'sign contract' ],
	slider: [ __( 'A number chosen on a line.', 'liberonda-forms' ), 'range bar' ],
	range: [ __( 'From one number to another, on a line with two handles.', 'liberonda-forms' ), 'slider budget between' ],
	rating: [ __( 'Stars, hearts, faces or an icon of yours.', 'liberonda-forms' ), 'stars review vote feedback' ],
	scale: [ __( 'From 0 to 10, as in “Would you recommend us?”.', 'liberonda-forms' ), 'nps likert survey score' ],
	matrix: [ __( 'Several questions with the same answers, in a table.', 'liberonda-forms' ), 'grid likert survey table' ],
	ranking: [ __( 'Items to put in order by dragging them.', 'liberonda-forms' ), 'order sort priority drag' ],
	color: [ __( 'A colour, free or among those you offer.', 'liberonda-forms' ), 'color picker swatch' ],
	toggle: [ __( 'On or off.', 'liberonda-forms' ), 'switch yes no' ],
	quantity: [ __( 'A whole number with buttons to add and take one.', 'liberonda-forms' ), 'number stepper pieces' ],
	product: [ __( 'Something with a price and a picture, once or in any quantity.', 'liberonda-forms' ), 'price shop order item' ],
	payment: [ __( 'The bill, the discount code and the ways to pay.', 'liberonda-forms' ), 'pay checkout donation stripe paypal card bank' ],
	calculation: [ __( 'A total or any formula with the other answers, live.', 'liberonda-forms' ), 'math formula total sum quote' ],
	serial: [ __( 'A number that goes up with each entry, such as INV-0042.', 'liberonda-forms' ), 'unique id progressive ticket' ],
	heading: [ __( 'A title between the fields.', 'liberonda-forms' ), 'title h2 h3' ],
	paragraph: [ __( 'A text between the fields, with bold, lists and links.', 'liberonda-forms' ), 'text words' ],
	alert: [ __( 'A box that stands out: a note, a warning, good news.', 'liberonda-forms' ), 'notice warning info box' ],
	image: [ __( 'A picture from your library.', 'liberonda-forms' ), 'photo logo picture' ],
	video: [ __( 'YouTube, Vimeo or your own file. Nothing loads before play.', 'liberonda-forms' ), 'youtube vimeo film' ],
	map: [ __( 'A map of a place, loaded after a click.', 'liberonda-forms' ), 'google openstreetmap place directions' ],
	divider: [ __( 'A line, with a word in it if you want.', 'liberonda-forms' ), 'separator line hr' ],
	spacer: [ __( 'Empty space.', 'liberonda-forms' ), 'gap space' ],
	button: [ __( 'A button that opens a page.', 'liberonda-forms' ), 'link cta' ],
	hidden: [ __( 'Data sent along that visitors do not see.', 'liberonda-forms' ), 'utm tracking' ],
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
