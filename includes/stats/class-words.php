<?php
/**
 * The words people use most.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Stats;

use Liberonda\Forms\Letters;

defined( 'ABSPATH' ) || exit;

/**
 * Each word counts once for each answer, so that one long text does not decide the list.
 *
 * @internal
 */
class Words {

	/** Different words kept in mind. */
	const KEEP = 20000;

	/** Words of the list. */
	const TOP = 24;

	/** Words of four letters and more that say nothing alone, in the languages the plugin meets most. */
	const COMMON = ' about after again also because been before being between both cannot could does doing down during each from further have having here hers herself himself into itself just like more most much myself ourselves only other over same should some such than that their them then there these they this those through under until very want were what when where which while whom will with would your yours yourself'
		. ' abbiamo alcuni alla alle allo anche ancora avere aveva avete cosa come così dagli dalla dalle dallo degli della delle dello dove dopo erano essere fare fatto hanno loro molto negli nella nelle nello nostra nostro ogni perché però poco prima quale quali quando quanto quella quelle quelli quello questa queste questi questo sarà sempre senza siamo siete solo sono sopra sotto stata stati stato sugli sulla sulle sullo tutta tutte tutti tutto vostra vostro vorrei'
		. ' aber alle allen alles auch aufgrund beim dann damit dass deine denn diese diesem diesen dieser dieses doch durch eine einem einen einer eines euch euer gegen haben hatte hier ihre ihrem ihren ihrer immer jetzt kann kein keine können machen mehr mein meine mich nach nicht noch nur oder ohne schon sehr sein seine sich sind soll über unser unsere unter viel vom wann warum weil wenn werden wird wurde wurden zwischen'
		. ' alors aussi autre autres avant avec avoir cela cette ceux chez comme dans depuis donc elle elles encore entre était être faire fait leur leurs mais même moins notre nous parce pour plus quand quel quelle sans sera seulement sont sous tous tout toute toutes très votre vous'
		. ' ante aquí como con contra cual cuando desde donde ella ellas ellos entre eran eres esta estaba están estas este esto estos fue fueron hace hacer hasta mucho muchos muy nada nosotros nuestra nuestro otra otro para pero poco porque quien sido siempre sobre también tanto tiene tienen toda todas todo todos usted ustedes vosotros'
		. ' ainda algum antes aquele aquela assim cada depois dela dele delas deles ele eles essa esse está estão estava foram houve isso isto mais mesmo minha muito muitos não nossa nosso onde pela pelas pelo pelos porque qual quando quem seja sempre seria será seus também tem têm tinha você vocês ';

	private $counts = array();

	/** Takes one answer. */
	public function add( $text ) {
		// Addresses are no words.
		$text = (string) preg_replace( '~\S*(://|@|www\.)\S*~u', ' ', Letters::lower( $text ) );
		if ( ! preg_match_all( "/\p{L}[\p{L}\p{M}]{3,39}/u", $text, $found ) ) {
			return;
		}
		foreach ( array_unique( $found[0] ) as $word ) {
			if ( false === strpos( self::COMMON, ' ' . $word . ' ' ) ) {
				$this->counts[ $word ] = ( isset( $this->counts[ $word ] ) ? $this->counts[ $word ] : 0 ) + 1;
			}
		}
		if ( count( $this->counts ) > self::KEEP ) {
			// The newest answers come first: a word met once among so many will hardly lead the list.
			$this->counts = array_filter(
				$this->counts,
				static function ( $n ) {
					return $n > 1;
				}
			);
		}
	}

	/** The words used in two answers or more. */
	public function top(): array {
		$out = array();
		arsort( $this->counts );
		foreach ( array_slice( $this->counts, 0, self::TOP, true ) as $word => $n ) {
			if ( $n > 1 ) {
				$out[] = array(
					'label' => (string) $word,
					'n'     => $n,
				);
			}
		}
		return $out;
	}
}
