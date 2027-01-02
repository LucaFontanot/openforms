<?php
/**
 * Helping an assistant through what it may not do.
 *
 * @package Liberonda\Forms
 */

namespace Liberonda\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * What can be done is done, what cannot is named: ids that were left out are found again,
 * translations are saved but for those of a person, and a draft says when only a person can
 * publish it.
 *
 * @internal
 */
class Abilities_Partial {

	/** Gives back the ids of fields, e-mails and messages sent without them. */
	public static function with_ids( array $changes, array $doc ) {
		foreach ( array( 'fields' => 'key', 'notifications' => 'to', 'confirmations' => 'type' ) as $part => $same ) {
			if ( ! isset( $changes[ $part ] ) || ! is_array( $changes[ $part ] ) ) {
				continue;
			}
			$old = array_values( $doc[ $part ] );
			foreach ( array_values( $changes[ $part ] ) as $i => $item ) {
				$item = (array) $item;
				if ( ! empty( $item['id'] ) || ! isset( $item[ $same ] ) ) {
					continue;
				}
				// A field by its key; the others by their place, when nothing moved.
				$found = 'fields' === $part ? array_search( $item[ $same ], array_column( $old, $same ), true ) : $i;
				if ( false !== $found && isset( $old[ $found ] ) && $old[ $found ][ $same ] === $item[ $same ] && ( 'fields' === $part || count( $old ) === count( $changes[ $part ] ) ) ) {
					$changes[ $part ][ $i ] = array( 'id' => $old[ $found ]['id'] ) + $item;
				}
			}
		}
		return self::with_screen( $changes, $doc );
	}

	/** What a person chose for the screen after sending is not lost when a message comes back without it. */
	private static function with_screen( array $changes, array $doc ) {
		if ( ! isset( $changes['confirmations'] ) || ! is_array( $changes['confirmations'] ) ) {
			return $changes;
		}
		$old  = array_column( $doc['confirmations'], null, 'id' );
		$mine = After\Screen::clean( array() );
		foreach ( $changes['confirmations'] as $i => $item ) {
			$item = (array) $item;
			$had  = isset( $item['id'] ) && is_string( $item['id'] ) && isset( $old[ $item['id'] ] ) ? $old[ $item['id'] ] : null;
			if ( $had && isset( $item['type'] ) && $item['type'] === $had['type'] ) {
				$changes['confirmations'][ $i ] = $item + array_intersect_key( $had, $mine );
			}
		}
		return $changes;
	}

	/**
	 * The translations that can be saved.
	 *
	 * @param array   $sent     Locale => path => text.
	 * @param array   $doc      The working copy.
	 * @param array[] $versions Published versions.
	 * @param array[] $left     Filled with language, path, reason of the others.
	 * @return array
	 */
	public static function translations( array $sent, array $doc, array $versions, array &$left ) {
		$consents = Abilities_Kept::consent_keys( $versions );
		$routing  = Abilities_Kept::decides( $doc );
		foreach ( $sent as $locale => $texts ) {
			$had     = isset( $doc['translations'][ $locale ] ) ? (array) $doc['translations'][ $locale ] : array();
			$refused = Translations::refusals( $doc, $locale, (array) $texts );
			foreach ( (array) $texts as $path => $text ) {
				$part = explode( '.', (string) $path, 3 );
				$now  = isset( $had[ $path ] ) ? $had[ $path ] : '';
				$why  = isset( $refused[ $path ] ) ? $refused[ $path ] : '';
				if ( '' === $why && $now !== $text ) {
					$why = self::why( (string) $path, $consents, $routing );
				}
				if ( '' === $why && 'title' === $path && array_diff( Abilities_Text::addresses( (string) $text ), Abilities_Text::addresses( (string) $now ) ) ) {
					$why = __( 'A title with an address: a person writes it.', 'liberonda-forms' );
				}
				if ( '' !== $why ) {
					unset( $sent[ $locale ][ $path ] );
					$left[] = array(
						'language' => (string) $locale,
						'path'     => (string) $path,
						'reason'   => $why,
					);
				}
			}
		}
		return $sent;
	}

	/** Why only a person writes the translation at a path, or ''. */
	private static function why( $path, array $consents, array $routing ) {
		$part = explode( '.', $path, 3 );
		if ( 'field' !== $part[0] || ! isset( $part[2] ) ) {
			return '';
		}
		if ( in_array( $part[1], $consents, true ) ) {
			return __( 'A published consent: a person writes this translation in the panel.', 'liberonda-forms' );
		}
		if ( 0 === strpos( $part[2], 'option.' ) && in_array( $part[1], $routing, true ) ) {
			return __( 'A choice that decides who gets an e-mail: a person writes it.', 'liberonda-forms' );
		}
		return '';
	}

	/** Takes from what is left to translate the texts only a person writes, and lists them. */
	public static function for_a_person( array $doc, array $versions, array &$todo ) {
		$consents = Abilities_Kept::consent_keys( $versions );
		$routing  = Abilities_Kept::decides( $doc );
		$out      = array();
		foreach ( $todo as $locale => $texts ) {
			foreach ( array_keys( $texts ) as $path ) {
				$why = self::why( (string) $path, $consents, $routing );
				if ( '' !== $why ) {
					unset( $todo[ $locale ][ $path ] );
					$out[] = array(
						'language' => (string) $locale,
						'path'     => (string) $path,
						'reason'   => $why,
					);
				}
			}
			if ( ! $todo[ $locale ] ) {
				unset( $todo[ $locale ] );
			}
		}
		return $out;
	}

	/** Says in the warnings how many of the missing translations wait for a person. */
	public static function waiting( array $issues, array $doc, array $person ) {
		foreach ( array_count_values( array_column( $person, 'language' ) ) as $locale => $waiting ) {
			$said = Form_Check::missing_translations( count( Schema::missing( $doc, $locale ) ), $locale );
			foreach ( $issues as $i => $issue ) {
				if ( $issue['message'] === $said ) {
					/* translators: %d: number of texts. */
					$issues[ $i ]['message'] .= ' ' . sprintf( __( '%d of them are waiting for a person.', 'liberonda-forms' ), $waiting );
				}
			}
		}
		return $issues;
	}

	/** Why this working copy can only be published by a person, or ''. */
	public static function needs_person( $form_id, array $doc ) {
		$versions = Abilities_Guard::versions( $form_id );
		$refused  = Abilities_Guard::refuse( $versions ? end( $versions ) : null, $doc, $versions, true );
		return $refused ? $refused->get_error_message() : '';
	}
}
