// Who may send the form, when and how many times.
import { h, __, sprintf } from '../../wp';
import { Section } from '../../ui';
import { Fold } from '../../ui/fold';
import { limitsOf, setter, summary } from './kit';
import { Hours } from './hours';
import { HowMany, Who } from './people';
import { Places } from './places';
import { Messages } from './messages';

export { Moment } from './kit';
export const limitsOn = ( settings ) => summary( { ...settings, limit: {} } ).length > 0;

export function LimitSettings( { doc, change, formId } ) {
	const limits = limitsOf( doc.settings );
	const set = setter( change );
	const active = summary( doc.settings );
	const all = { doc, change, limits, set, formId };
	return (
		<Section title={ __( 'More limits', 'liberonda-forms' ) } intro={ __( 'Opening hours, people, passwords and places. Open only what you need.', 'liberonda-forms' ) }>
			<p className="lbf-a-limits__now" role="status">{ active.length ? sprintf( __( 'Now: %s.', 'liberonda-forms' ), active.join( ', ' ) ) : __( 'Now: always open, for everybody.', 'liberonda-forms' ) }</p>
			<div className="lbf-a-limits">
				<Fold id="limits-hours" title={ __( 'Opening hours', 'liberonda-forms' ) } icon="time" open={ false }><Hours { ...all } /></Fold>
				<Fold id="limits-many" title={ __( 'How many', 'liberonda-forms' ) } icon="chart" open={ false }><HowMany { ...all } /></Fold>
				<Fold id="limits-who" title={ __( 'Who', 'liberonda-forms' ) } icon="privacy" open={ false }><Who { ...all } /></Fold>
				<Fold id="limits-places" title={ __( 'Places', 'liberonda-forms' ) } icon="forms" open={ false }><Places { ...all } /></Fold>
				<Fold id="limits-messages" title={ __( 'Messages', 'liberonda-forms' ) } icon="text" open={ false }><Messages { ...all } /></Fold>
			</div>
		</Section>
	);
}
