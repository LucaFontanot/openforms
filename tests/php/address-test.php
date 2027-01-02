<?php
/**
 * What counts as a web address in the words of a form: everyday words are not, hidden ones are.
 *
 * @package Liberonda\Forms
 */

require __DIR__ . '/helpers.php';

$words = array( 'it'=> array('Grazie.A presto','Il costo è 12.50 euro','Prezzo 1.250,00 EUR','Orario 9.30-18.00','alle ore 15.30','S.p.A.','S.r.l.','Rossi S.r.l.s.','P.IVA 012','p.es. domani','ecc.ecc.','Sig.ra Rossi','Dott.ssa Bianchi','Egr.Sig. Rossi','Gent.mo cliente','Gent.ma Sig.ra','Spett.le ditta','n.ro ordine','art.13 GDPR','modulo.pdf','foto.jpg e listino.xlsx','fine.In allegato','casa.La consegna','Ing.Verdi','tel.ufficio','c.a. Mario','Reg.UE 679','Grazie.a presto','www','Node.js','12.Dicembre','S.r.l./S.p.A','14.30/15.30','12.50/kg','Sig.ra/Sig.'),
'de'=> array('Danke.Wir melden uns','z.B. morgen','z.Hd. Herrn Meier','d.h. heute','u.a. Berlin','12.50 EUR','1.250,00 €','um 15.30Uhr','24.Dezember','3.OG links','Nr.5','Dr.med. Schmidt','Dipl.Ing. Weber','Formular.pdf','inkl.MwSt','Str.12','Ende.Das Angebot','Tel.Nr. 5','i.d.R.','GmbH.Bitte','bzw.am Montag','ca.zwei Tage','Danke.Es folgt','z.B./usw.','24.12./25.12.'),
'fr'=> array('Merci.Nous répondrons','12.50 €','à 15h30','p.ex. demain','etc.etc.','M.Dupont','Mme.Durand','formulaire.pdf','fin.La suite','n.b. merci','c.-à-d.','S.A.R.L.','St.Etienne','av.J.-C.','réf.client','tél.bureau','Dr.Martin','fin.Es-tu','Merci.De rien'),
'en'=> array('end.Next','Thanks.We will reply','e.g. tomorrow','i.e. now','a.m. or p.m.','$12.50','at 3.30pm','U.S.A. only','Ph.D. thesis','form.pdf','photo.jpeg','Mr.Smith','St.John','Inc.All rights','v2.1 beta','No.5','ASP.NET','Node.js app','data.csv','Open Mon.to Fri.','done.In an hour','it.Is it ok','read me.txt','Jan.to March','Done.It works','Ask at.Us' ) );
$bad   = array( 'evil.example/pay','EVIL.example/pay','evil.Example/pay','evil.Example?x=1','evil.example','www.evil.example','www.evil.Example','a.evil.example','bit.ly/x','t.me/x','evil.com','evil.co.uk','evil.example:8080/x','evil.example#x','evil.example?x','xn--80ak6aa92e.com/pay','93.184.216.34/pay','http://93.184.216.34/','evil。example/pay','evil．example/pay','ev­il.example/pay','evil.exam&#112;le/pay','evil&#46;example/pay','bücher.de/x','évil.fr/x','evil.рф/pay','evil@evil.example','mailto:x@evil.example','evil.zip/x','evil.pdf/x','localhost/x','evil.example\\pay','evil.example/','Next.Com/pay','evil.museum' );

$flagged = array();
foreach ( $words as $list ) {
	foreach ( $list as $text ) {
		if ( Liberonda\Forms\Abilities_Text::addresses( $text ) ) {
			$flagged[] = $text;
		}
	}
}
// A slash or capitals after what ends like a domain read as an address.
liberonda_forms_eq( array( 'Sig.ra/Sig.', 'ASP.NET' ), array_values( array_intersect( $flagged, array( 'Sig.ra/Sig.', 'ASP.NET' ) ) ), 'the two known false refusals' );
liberonda_forms_eq( array(), array_values( array_diff( $flagged, array( 'Sig.ra/Sig.', 'ASP.NET' ) ) ), 'everyday words are no addresses' );
foreach ( $bad as $text ) {
	liberonda_forms_ok( (bool) Liberonda\Forms\Abilities_Text::addresses( $text ), "an address: $text" );
}

liberonda_forms_done();
