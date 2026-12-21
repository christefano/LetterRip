<?php
/**
 * Scheduled sends that the site did not start within an hour. The issue
 * returns to draft, and this record keeps the fact visible until the issue
 * is scheduled again, sent, or trashed.
 *
 * @package LetterRip
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Missed_Schedules {
	const OPTION = 'letterrip_missed_schedules';
	const KEEP   = 20;

	/** @return array<int,string> Issue id => the send time it missed (MySQL, UTC). */
	public static function all() {
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? $list : array();
	}

	public static function record( $id, $send_at ) {
		$list        = self::all();
		$list[ (int) $id ] = (string) $send_at;
		$list        = array_slice( $list, -self::KEEP, null, true );
		update_option( self::OPTION, $list, false );
	}

	public static function forget( $id ) {
		$list = self::all();
		if ( isset( $list[ (int) $id ] ) ) {
			unset( $list[ (int) $id ] );
			update_option( self::OPTION, $list, false );
		}
	}

	/** Warning markup for the top of the Newsletters tab, or of one issue's preview. Empty when nothing was missed. */
	public static function notice_html( $only_id = 0 ) {
		$out = '';
		foreach ( self::all() as $id => $send_at ) {
			if ( $only_id && (int) $only_id !== (int) $id ) {
				continue;
			}
			$text = sprintf(
				/* translators: %s: the date and time the newsletter was scheduled for */
				__( 'This newsletter was scheduled for %s, but the site did not start the send within an hour. It is a draft again. Schedule it again or send it now.', 'letterrip' ),
				LetterRip_Schedule::label( $send_at )
			);
			$out .= '<div class="notice notice-warning inline" role="status"><p>' . esc_html( $text ) . '</p></div>';
		}
		return $out;
	}
}
