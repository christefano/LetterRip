<?php
/**
 * Newsletter import: CSV and plain-text email lists. Imported subscribers
 * get status `imported` and are never mailed until they confirm. A rerun adds
 * only addresses not already on the list (case-insensitive).
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Import {

	public static function csv( $text, $consent = false ) {
		$rows = LetterRip_Rules::parse_csv( $text );
		if ( ! $rows ) {
			return array( 'csv_empty', array() );
		}
		$defs = LetterRip_Custom_Fields::definitions();
		foreach ( $rows as $row ) {
			if ( ! LetterRip_Field_Validation::valid_values( $row['custom_fields'] ?? array(), $defs ) ) {
				return array( 'field_invalid', array() );
			}
		}
		return self::done( 'csv_done', self::apply( $rows, 'import-csv', $consent ) );
	}

	/** @return array{0: string, 1: int[]} */
	public static function text( $text, $consent = false ) {
		$rows = LetterRip_Rules::parse_email_list( $text );
		if ( ! $rows ) {
			return array( 'text_empty', array() );
		}
		return self::done( 'text_done', self::apply( $rows, 'import-text', $consent ) );
	}

	/** The code switches to its _typos form (a warning) when an added address has a known typo in the domain. */
	protected static function done( $code, array $counts ) {
		return array( isset( $counts[3] ) && $counts[3] > 0 ? $code . '_typos' : $code, $counts );
	}

	/** Add the planned subscribers. @return int[] added, duplicates, no email, possible typos */
	/** $consent: the administrator vouches that these people agreed (a sign-in sheet, for one), so they are subscribed at once. */
	protected static function apply( array $cands, $source, $consent = false ) {
		$plan  = LetterRip_Rules::plan_import( $cands, LetterRip_Subscribers::all_emails() );
		$added = 0;
		$typos = 0;
		$failed = 0;
		foreach ( $plan['add'] as $c ) {
			if ( LetterRip_Custom_Fields::add_subscriber( $c, $c['custom_fields'] ?? array(), $consent ? LetterRip_Rules::STATUS_SUBSCRIBED : LetterRip_Rules::STATUS_IMPORTED, $consent ? 'consent-' . $source : $source ) > 0 ) {
				++$added;
				if ( '' !== LetterRip_Rules::typo_fix( isset( $c['email'] ) ? $c['email'] : '' ) ) {
					++$typos;
				}
			} else {
				++$failed;
			}
		}
		return array( $added, $plan['duplicates'], $plan['no_email'] + $failed, $typos );
	}
}
