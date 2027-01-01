import { h, Fragment, createRoot } from './wp';
import { boot } from './api';
import { Toasts } from './ui';
import { keepFocus } from './ui/focus';
import { stay } from './ui/stay';
import { Forms } from './pages/forms';
import { Entries } from './pages/entries';
import { Entry } from './pages/entry';
import { MailLog } from './pages/mail';
import { StatisticsPage } from './pages/statistics';
import { PaymentsPage } from './pages/payments';
import { SiteSettings } from './pages/settings';
import { IntegrationsPage } from './pages/integrations';
import { Editor } from './editor';
import { TranslateList, TranslateForm } from './pages/translate';

function App() {
	const params = new URLSearchParams( window.location.search );
	switch ( boot().page ) {
		case 'openforms-entries':
			return params.get( 'entry' ) ? <Entry id={ Number( params.get( 'entry' ) ) } /> : <Entries />;
		case 'openforms-mail':
			return <MailLog />;
		case 'openforms-statistics':
			return <StatisticsPage />;
		case 'openforms-payments':
			return <PaymentsPage />;
		case 'openforms-integrations':
			return <IntegrationsPage />;
		case 'openforms-settings':
			return <SiteSettings />;
		default: {
			// OpenTranslate links to a form as #/forms/12.
			const linked = /^#\/forms\/(\d+)/.exec( window.location.hash );
			const id = Number( params.get( 'form' ) || ( linked && linked[ 1 ] ) );
			if ( ! boot().can.manage_forms ) {
				return id ? <TranslateForm id={ id } /> : <TranslateList />;
			}
			return id ? <Editor id={ id } /> : <Forms />;
		}
	}
}

const root = document.getElementById( 'openforms-app' );
if ( root ) {
	keepFocus( root );
	stay();
	createRoot( root ).render( <Fragment><App /><Toasts /></Fragment> );
}
