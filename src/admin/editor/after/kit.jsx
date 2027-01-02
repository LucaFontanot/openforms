// What the cards of "After sending" share.
import { h, __, sprintf } from '../../wp';
import { boot } from '../../api';
import { Select } from '../../ui';
import { fieldType, fieldLabel } from '../model';

export const kit = () => ( boot().modules || {} ).after || { roles: {}, accounts: false, types: [], users: [], pdf: { starters: {}, missing: [], fonts: {} }, defaults: { download: {}, approval: {}, account: {} }, max_file: 0, can_upload: false };

// The parts as the server stores them when nothing was chosen.
const EMPTY = {
	download: { enabled: false, when: null, files: [], on_screen: true, by_mail: true, email_field: '', wait: 'none', days: 7, limit: 0, title: '', button: '', subject: '', mail_message: '', wait_message: '' },
	pdf: { enabled: false, when: null, template: 'summary', paper: 'A4', landscape: false, margin: 18, color: '', font: 'sans', logo: 0, title: '', header: '', footer: '', numbers: true, name: '', attach: [], on_screen: true, wait: 'none', days: 30, blocks: [] },
	calendar: { enabled: false, when: null, source: 'field', date_field: '', time_field: '', date: '', minutes: 60, title: '', place: '', details: '', web: true },
	account: { enabled: false, when: null, mode: 'register', role: 'subscriber', email_field: '', username_field: '', password_field: '', typed_password: false, map: [], approve: false, login: false, tell: false, subject: '', mail_message: '' },
	post: { enabled: false, when: null, type: 'post', status: 'pending', author: 0, title: '', content_html: '', excerpt: '', image_field: '', terms: [], meta: [], approve: false },
	approval: { enabled: false, when: null, email_field: '', mail_yes: true, yes_subject: '', yes_message: '', mail_no: false, no_subject: '', no_message: '' },
	front: { enabled: false, when: null, public: false, own: true, fields: [], layout: 'table', per_page: 10, search: true, date: true, edit: false, edit_fields: [], withdraw: false, empty: '' },
};
export const partOf = ( doc, name ) => ( { ...EMPTY[ name ], ...( doc.settings || {} )[ name ] } );

export const inputs = ( doc ) => doc.fields.filter( ( f ) => fieldType( f.type ).is_input );
export const ofType = ( doc, ...types ) => doc.fields.filter( ( f ) => types.includes( f.type ) );

// A choice of one field; "none" says what an empty choice means.
export function FieldSelect( { label, help, value, onChange, fields, none } ) {
	const lost = value && ! fields.some( ( f ) => f.key === value );
	return <Select label={ label } help={ help } value={ value } onChange={ onChange } options={ [
		{ value: '', label: none || __( 'None', 'liberonda-forms' ) },
		...( lost ? [ { value, label: sprintf( __( 'A field that is gone (%s)', 'liberonda-forms' ), value ) } ] : [] ),
		...fields.map( ( f ) => ( { value: f.key, label: fieldLabel( f ) } ) ),
	] } />;
}

// Several fields, as small boxes to tick.
export function FieldTicks( { label, help, value, onChange, fields } ) {
	return (
		<fieldset className="lbf-a-ticks">
			<legend>{ label }</legend>
			{ help && <p className="lbf-a-field__help">{ help }</p> }
			<div>
				{ fields.map( ( f ) => (
					<label key={ f.key } className="lbf-a-check">
						<input type="checkbox" checked={ value.includes( f.key ) } onChange={ ( e ) => onChange( e.target.checked ? [ ...value, f.key ] : value.filter( ( k ) => k !== f.key ) ) } />
						<span>{ fieldLabel( f ) }</span>
					</label>
				) ) }
				{ ! fields.length && <p className="lbf-a-muted">{ __( 'There is no field for this yet.', 'liberonda-forms' ) }</p> }
			</div>
		</fieldset>
	);
}

/* Small drawings: what the person gets, not a symbol of a setting. */

const DRAWN = {
	screen: ( <g><rect x="5" y="8" width="46" height="34" rx="4" fill="#fff" stroke="#0f4a3c" strokeWidth="2" /><path d="M5 16h46" stroke="#0f4a3c" strokeWidth="2" /><circle cx="28" cy="28" r="7" fill="#ffc145" /><path d="m24.500 28 2.500 2.500 4.500-5" fill="none" stroke="#0f4a3c" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" /></g> ),
	download: ( <g><path d="M10 24h36v20H10z" fill="#ff6b4a" /><path d="M7 16h42v10H7z" fill="#0f4a3c" /><path d="M24 16h8v28h-8z" fill="#ffc145" /><path d="M28 16c-3-8-13-9-12-3 .5 3 7 3 12 3zm0 0c3-8 13-9 12-3-.5 3-7 3-12 3z" fill="none" stroke="#0f4a3c" strokeWidth="2.500" /></g> ),
	pdf: ( <g><path d="M13 5h21l10 10v31H13z" fill="#fff" stroke="#0f4a3c" strokeWidth="2" strokeLinejoin="round" /><path d="M34 5v10h10" fill="#8fbfa8" stroke="#0f4a3c" strokeWidth="2" strokeLinejoin="round" /><path d="M19 23h18M19 29h18M19 35h10" stroke="#ff6b4a" strokeWidth="2.500" strokeLinecap="round" /></g> ),
	calendar: ( <g><rect x="8" y="10" width="40" height="35" rx="4" fill="#fff" stroke="#0f4a3c" strokeWidth="2" /><path d="M8 14a4 4 0 0 1 4-4h32a4 4 0 0 1 4 4v7H8z" fill="#ff6b4a" /><path d="M18 5v9M38 5v9" stroke="#0f4a3c" strokeWidth="2.500" strokeLinecap="round" /><rect x="30" y="29" width="10" height="9" rx="2" fill="#ffc145" /><path d="M15 29h4M15 36h4M23 29h4M23 36h4" stroke="#8fbfa8" strokeWidth="2.500" strokeLinecap="round" /></g> ),
	account: ( <g><circle cx="24" cy="18" r="10" fill="#ffc145" stroke="#0f4a3c" strokeWidth="2" /><path d="M7 45c1-11 8-15 17-15s16 4 17 15z" fill="#8fbfa8" stroke="#0f4a3c" strokeWidth="2" strokeLinejoin="round" /><circle cx="43" cy="19" r="8" fill="#0f4a3c" /><path d="M43 15v8M39 19h8" stroke="#fff" strokeWidth="2.200" strokeLinecap="round" /></g> ),
	post: ( <g><rect x="6" y="9" width="36" height="36" rx="3" fill="#fff" stroke="#0f4a3c" strokeWidth="2" /><rect x="11" y="14" width="26" height="11" fill="#8fbfa8" /><path d="M11 31h18M11 37h12" stroke="#0f4a3c" strokeWidth="2" strokeLinecap="round" /><path d="m30 40 1-6 14-14 5 5-14 14z" fill="#ffc145" stroke="#0f4a3c" strokeWidth="2" strokeLinejoin="round" /></g> ),
	approval: ( <g><path d="M9 7h26v22H18l-9 8z" fill="#8fbfa8" stroke="#0f4a3c" strokeWidth="2" strokeLinejoin="round" /><path d="m16 18 4 4 8-9" fill="none" stroke="#0f4a3c" strokeWidth="2.500" strokeLinecap="round" strokeLinejoin="round" /><circle cx="41" cy="37" r="10" fill="#ff6b4a" /><path d="m37.500 33.500 7 7m0-7-7 7" stroke="#fff" strokeWidth="2.500" strokeLinecap="round" /></g> ),
	front: ( <g><rect x="6" y="8" width="44" height="38" rx="3" fill="#fff" stroke="#0f4a3c" strokeWidth="2" /><path d="M6 18h44" stroke="#0f4a3c" strokeWidth="2" /><path d="M6 11a3 3 0 0 1 3-3h38a3 3 0 0 1 3 3v7H6z" fill="#0f4a3c" /><rect x="11" y="23" width="15" height="7" fill="#ffc145" /><rect x="30" y="23" width="15" height="7" fill="#8fbfa8" /><rect x="11" y="34" width="15" height="7" fill="#8fbfa8" /><rect x="30" y="34" width="15" height="7" fill="#ff6b4a" /></g> ),
};
export const Drawing = ( { name, size = 56 } ) => <svg className="lbf-a-after__art" width={ size } height={ size * 52 / 56 } viewBox="0 0 56 52" aria-hidden="true">{ DRAWN[ name ] }</svg>;
