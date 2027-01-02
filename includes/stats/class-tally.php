<?php
/**
 * Sums up the answers to one question.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms\Stats;

use Liberonda\Forms\Fields\Choice;
use Liberonda\Forms\Fields\Matrix;
use Liberonda\Forms\Letters;
use Liberonda\Forms\Merge_Tags;

defined( 'ABSPATH' ) || exit;

/**
 * Gets the entries one by one, the newest first, and gives a card at the end.
 *
 * @internal
 */
class Tally {

	/** Texts shown as they were written. */
	const LATEST = 8;

	/** Most bars of a card. */
	const BARS = 60;

	private $question;
	private $lang;
	private $answered = 0;
	private $rows     = 0;
	private $counts   = array();
	private $numbers  = array();
	private $latest   = array();
	private $names    = array();
	private $words;

	/**
	 * Starts at nothing.
	 *
	 * @param array  $question As Questions gives it.
	 * @param string $lang     Language to name things in.
	 */
	public function __construct( array $question, $lang ) {
		$this->question = $question;
		$this->lang     = $lang;
		$this->words    = new Words();
		if ( in_array( $question['kind'], array( 'choice', 'ranking', 'matrix' ), true ) ) {
			foreach ( array_merge( array( $question['field'] ), $question['older'] ) as $field ) {
				foreach ( Choice::choices( $field ) as $option ) {
					$value        = isset( $option['value'] ) ? (string) $option['value'] : '';
					$label        = isset( $option['label'] ) && '' !== $option['label'] ? Merge_Tags::plain( $option['label'] ) : $value;
					$this->names += '' === $value ? array() : array( $value => $label );
				}
			}
		}
	}

	/** Takes the answers of one entry. */
	public function take( array $entry ) {
		$values = Questions::answers( $this->question, $entry['data'] );
		if ( ! $values ) {
			return;
		}
		++$this->answered;
		foreach ( $values as $value ) {
			++$this->rows;
			switch ( $this->question['kind'] ) {
				case 'choice':
					$this->choice( $value, $entry );
					break;
				case 'yesno':
					$this->count( is_scalar( $value ) && '1' === (string) $value ? '1' : '0' );
					break;
				case 'points':
				case 'number':
					$this->number( $value );
					break;
				case 'ranking':
					$this->ranking( $value );
					break;
				case 'matrix':
					$this->matrix( $value );
					break;
				case 'date':
					$this->date( $value );
					break;
				case 'time':
					if ( is_scalar( $value ) && preg_match( '/^(\d\d):\d\d/', (string) $value, $found ) ) {
						$this->count( $found[1] );
					}
					break;
				case 'text':
					$text = trim( Merge_Tags::plain( Merge_Tags::format( $value, $this->question['field'], $this->lang ) ) );
					$this->words->add( $text );
					$this->remember( $text, $entry );
			}
		}
	}

	private function count( $key ) {
		$this->counts[ $key ] = ( isset( $this->counts[ $key ] ) ? $this->counts[ $key ] : 0 ) + 1;
	}

	private function remember( $text, array $entry ) {
		if ( '' !== $text && count( $this->latest ) < self::LATEST ) {
			$short          = Letters::cut( $text, 400 );
			$this->latest[] = array(
				'text'  => $short === $text ? $text : rtrim( $short ) . '…',
				'entry' => (int) $entry['id'],
				'date'  => $entry['created_at'],
			);
		}
	}

	private function choice( $value, array $entry ) {
		foreach ( array_unique( array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) ) ) as $one ) {
			if ( '' === $one ) {
				continue;
			}
			if ( isset( $this->names[ $one ] ) ) {
				$this->count( $one );
			} elseif ( in_array( $this->question['type'], array( 'country', 'state', 'color' ), true ) ) {
				$this->names[ $one ] = Merge_Tags::format( $one, $this->question['field'], $this->lang );
				$this->count( $one );
			} else {
				// Written by the visitor under "Other", or a choice whose list is no longer known.
				$this->count( Choice::OTHER );
				$this->remember( Choice::OTHER === $one ? '' : $one, $entry );
			}
		}
	}

	private function number( $value ) {
		// A range has two numbers: the middle stands for it.
		$parts = array_filter( (array) $value, 'is_numeric' );
		if ( $parts ) {
			$this->numbers[] = array_sum( array_map( 'floatval', $parts ) ) / count( $parts );
		}
	}

	private function ranking( $value ) {
		foreach ( array_values( array_filter( (array) $value, 'is_scalar' ) ) as $place => $one ) {
			$old                         = isset( $this->counts[ (string) $one ] ) ? $this->counts[ (string) $one ] : array( 0, 0, 0 );
			$this->counts[ (string) $one ] = array( $old[0] + 1, $old[1] + $place + 1, $old[2] + ( 0 === $place ? 1 : 0 ) );
		}
	}

	private function matrix( $value ) {
		foreach ( (array) $value as $row => $columns ) {
			foreach ( array_unique( array_map( 'strval', array_filter( (array) $columns, 'is_scalar' ) ) ) as $column ) {
				if ( '' !== $column ) {
					$this->counts[ $row ][ $column ] = ( isset( $this->counts[ $row ][ $column ] ) ? $this->counts[ $row ][ $column ] : 0 ) + 1;
				}
			}
		}
	}

	private function date( $value ) {
		$from = is_array( $value ) ? ( isset( $value['from'] ) ? $value['from'] : '' ) : $value;
		$day  = is_scalar( $from ) ? substr( (string) $from, 0, 10 ) : '';
		if ( ! Figures::is_day( $day ) ) {
			return;
		}
		$this->count( $day );
		$to = is_array( $value ) && isset( $value['to'] ) && is_string( $value['to'] ) ? substr( $value['to'], 0, 10 ) : '';
		if ( Figures::is_day( $to ) && $to >= $day ) {
			$this->numbers[] = Figures::length( $day, $to );
		}
	}

	/** The card: what every kind has, and its own part. */
	public function card(): array {
		$card = array(
			'key'      => $this->question['key'],
			'label'    => $this->question['label'],
			'group'    => $this->question['group'],
			'type'     => $this->question['type'],
			'kind'     => $this->question['kind'],
			'gone'     => $this->question['gone'],
			'answered' => $this->answered,
			'rows'     => $this->rows,
		);
		if ( ! $this->answered ) {
			return $card;
		}
		switch ( $this->question['kind'] ) {
			case 'choice':
				return $card + $this->choice_card();
			case 'yesno':
				return $card + array( 'bars' => $this->bars( $this->yes_no_names() ) );
			case 'points':
				return $card + Numbers::points( $this->numbers, $this->question['field'] );
			case 'number':
				return $card + Numbers::spread( $this->numbers );
			case 'ranking':
				return $card + array( 'places' => $this->places() );
			case 'matrix':
				return $card + array( 'table' => $this->table() );
			case 'date':
				return $card + Numbers::dates( $this->counts, $this->numbers );
			case 'time':
				return $card + array( 'series' => $this->clock() );
			case 'text':
				return $card + array(
					'words'  => $this->words->top(),
					'latest' => $this->latest,
				);
		}
		return $card;
	}

	/** Bars for these names, in their order. */
	private function bars( array $names ): array {
		$bars = array();
		foreach ( $names as $value => $label ) {
			$bars[] = array(
				'value' => (string) $value,
				'label' => $label,
				'n'     => isset( $this->counts[ $value ] ) ? $this->counts[ $value ] : 0,
			);
		}
		return $bars;
	}

	private function choice_card(): array {
		$names = $this->names;
		if ( isset( $this->counts[ Choice::OTHER ] ) ) {
			$names[ Choice::OTHER ] = ! empty( $this->question['field']['other_label'] ) ? Merge_Tags::plain( $this->question['field']['other_label'] ) : __( 'Other answers', 'liberonda-forms' );
		}
		$bars = $this->bars( $names );
		// The largest first; equal ones as in the form, also where sorting does not promise it.
		$place = array_flip( array_column( $bars, 'value' ) );
		usort(
			$bars,
			static function ( $a, $b ) use ( $place ) {
				return array( $b['n'], $place[ $a['value'] ] ) <=> array( $a['n'], $place[ $b['value'] ] );
			}
		);
		foreach ( $bars as $i => $bar ) {
			if ( Choice::OTHER === $bar['value'] ) {
				// Each of them was written differently: they cannot be looked for as one.
				$bars[ $i ]['value'] = '';
			}
		}
		return array(
			'bars'   => array_slice( $bars, 0, self::BARS ),
			'more'   => max( 0, count( $bars ) - self::BARS ),
			'latest' => $this->latest,
		);
	}

	private function yes_no_names(): array {
		$field = $this->question['field'];
		if ( 'rating' === $field['type'] ) {
			$names = preg_split( '/\R/', isset( $field['point_names'] ) ? trim( $field['point_names'] ) : '' );
			return array(
				'1' => ! empty( $names[1] ) ? $names[1] : __( 'I like it', 'liberonda-forms' ),
				'0' => ! empty( $names[0] ) ? $names[0] : __( 'I do not like it', 'liberonda-forms' ),
			);
		}
		$own = array(
			'yesno'  => array( 'yes_label', 'no_label' ),
			'toggle' => array( 'on_text', 'off_text' ),
		);
		$own = isset( $own[ $field['type'] ] ) ? $own[ $field['type'] ] : array( '', '' );
		return array(
			'1' => ! empty( $field[ $own[0] ] ) ? Merge_Tags::plain( $field[ $own[0] ] ) : __( 'Yes', 'liberonda-forms' ),
			'0' => ! empty( $field[ $own[1] ] ) ? Merge_Tags::plain( $field[ $own[1] ] ) : __( 'No', 'liberonda-forms' ),
		);
	}

	/** Choices by their average place, the best first. */
	private function places(): array {
		$out = array();
		foreach ( $this->counts as $value => $sums ) {
			$average = $sums[1] / $sums[0];
			$out[]   = array(
				'label'   => isset( $this->names[ $value ] ) ? $this->names[ $value ] : (string) $value,
				'average' => round( $average, 2 ),
				'text'    => Numbers::show( $average ),
				'first'   => $sums[2],
				'n'       => $sums[0],
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return array( $a['average'], -$a['first'] ) <=> array( $b['average'], -$b['first'] );
			}
		);
		return $out;
	}

	/** Rows and columns of a table of questions. */
	private function table(): array {
		$field   = $this->question['field'];
		$rating  = isset( $field['row_answer'] ) && 'rating' === $field['row_answer'];
		$rows    = array();
		$columns = $rating ? array() : $this->names;
		foreach ( array_merge( array( $field ), $this->question['older'] ) as $one ) {
			$rows += Matrix::rows( $one );
		}
		foreach ( $this->counts as $row => $cells ) {
			$rows    += array( $row => (string) $row );
			$columns += array_combine( array_keys( $cells ), array_map( 'strval', array_keys( $cells ) ) );
		}
		if ( $rating ) {
			$most    = max( array_merge( array( isset( $field['points'] ) && is_numeric( $field['points'] ) ? (int) $field['points'] : 5 ), array_map( 'intval', array_keys( $columns ) ) ) );
			$points  = range( 1, max( 3, min( 10, $most ) ) );
			$columns = array_combine( $points, array_map( 'strval', $points ) );
		}
		$out = array();
		foreach ( $rows as $row => $label ) {
			$cells = array();
			$sum   = 0;
			foreach ( array_keys( $columns ) as $column ) {
				$n       = isset( $this->counts[ $row ][ $column ] ) ? $this->counts[ $row ][ $column ] : 0;
				$cells[] = $n;
				$sum    += $n * (float) $column;
			}
			$total = array_sum( $cells );
			$out[] = array(
				'label'   => Merge_Tags::plain( $label ),
				'cells'   => $cells,
				'total'   => $total,
				'average' => $rating && $total ? Numbers::show( $sum / $total ) : '',
			);
		}
		return array(
			'columns' => array_values( $columns ),
			'rows'    => $out,
			'rating'  => $rating,
		);
	}

	/** Every hour of the day. */
	private function clock(): array {
		$out = array();
		for ( $hour = 0; $hour < 24; $hour++ ) {
			$key   = sprintf( '%02d', $hour );
			$out[] = array(
				'label' => $key . ':00',
				'n'     => isset( $this->counts[ $key ] ) ? $this->counts[ $key ] : 0,
			);
		}
		return $out;
	}
}
