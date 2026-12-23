<?php
/**
 * Newsletter bounce handling. Three ways an address becomes bounced: the relay
 * refuses it for good while a newsletter goes out (is_permanent_rejection), a
 * administrator ticks rows and picks Mark as bounced, or an administrator pastes addresses
 * read from a bounce message. A bounced address is never mailed. An unsubscribed
 * address is never changed: an opt-out is stronger.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Bounce {

	/** Words that mean the fault is not the recipient's address: the sender, the relay, spam policy, a full mailbox, or the network. */
	const NOT_THE_ADDRESS = '/\b(sender|relay|relaying|spam|spf|dkim|dmarc|blocked|blacklist|blocklist|reputation|policy|authenticat\w*|auth|denied|quota|mailbox full|over quota|rate|too many|throttl\w*|greylist\w*|timed? ?out|timeout|connect\w*|resolve|tls|ssl|certificate|try again|temporar\w*|not verified|identity|message rejected)\b/i';

	/** Phrases a server uses when the recipient does not exist. */
	const NO_SUCH_RECIPIENT = '/(user unknown|unknown user|no such user|no such recipient|recipient (address )?(rejected|unknown|not found)|mailbox (unavailable|not found|does not exist|unknown)|does not exist|domain not found|host or domain name not found|invalid recipient|address rejected)/i';

	/**
	 * True only for a permanent refusal of the recipient: an SMTP 550, 551, 553, or
	 * 554 reply, or text such as "user unknown". False for a 4xx reply, a timeout, a
	 * connection or login error, a rate limit, a refusal that names the sender, the
	 * relay, or spam policy (5.7.x), and anything not recognized. When unsure, false.
	 */
	public static function is_permanent_rejection( $message ) {
		$m = trim( (string) $message );
		if ( '' === $m ) {
			return false;
		}
		if ( preg_match( '/(?<!\d)4\d\d[ -]|(?<![\d.])4\.\d{1,3}\.\d{1,3}(?![\d.])|(?<![\d.])5\.7\.\d{1,3}(?![\d.])/', $m ) ) {
			return false;
		}
		if ( preg_match( self::NOT_THE_ADDRESS, $m ) ) {
			return false;
		}
		return (bool) ( preg_match( '/(?<!\d)55[0134][ -]/', $m ) || preg_match( self::NO_SUCH_RECIPIENT, $m ) );
	}

	/** A short, one-line reason for the Note field. */
	public static function short_reason( $message ) {
		$m = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $message ) ) );
		return '' === $m ? __( 'reported as bounced', 'letterrip' ) : mb_substr( $m, 0, 120 );
	}

	/** The Note text after a bounce: a dated first line, then whatever the note held. */
	public static function note_with_bounce( $note, $reason, $date ) {
		/* translators: 1: date, 2: reason */
		$line = sprintf( __( 'Bounced %1$s: %2$s', 'letterrip' ), $date, $reason );
		$note = trim( (string) $note );
		return '' === $note ? $line : $line . "\n" . $note;
	}

	/** Pending, imported, and subscribed rows may become bounced. Bounced and unsubscribed rows are left alone. */
	public static function can_mark( $status ) {
		return in_array( $status, array( LetterRip_Rules::STATUS_PENDING, LetterRip_Rules::STATUS_IMPORTED, LetterRip_Rules::STATUS_SUBSCRIBED ), true );
	}

	/** Mark one row bounced and save the reason in its note. True when the row changed. */
	public static function mark_row( array $row, $reason ) {
		global $wpdb;
		if ( ! self::can_mark( $row['status'] ) ) {
			return false;
		}
		LetterRip_Subscribers::flush_cache();
		$done = 1 === $wpdb->update(
			LetterRip_Subscribers::table(),
			array(
				'status' => LetterRip_Rules::STATUS_BOUNCED,
				'note'   => self::note_with_bounce( $row['note'], $reason, gmdate( 'Y-m-d' ) ),
			),
			array( 'id' => (int) $row['id'], 'token' => $row['token'], 'status' => $row['status'] )
		);
		if ( $done ) {
			LetterRip_Events::record_exit( 'bounce', (int) $row['id'] );
		}
		return $done;
	}

	/** @return int[] marked, skipped (already bounced, unsubscribed, or not found) */
	public static function mark_ids( array $ids, $reason ) {
		$marked  = 0;
		$skipped = 0;
		foreach ( $ids as $id ) {
			$row = LetterRip_Subscribers::get( $id );
			if ( $row && self::mark_row( $row, $reason ) ) {
				++$marked;
			} else {
				++$skipped;
			}
		}
		return array( $marked, $skipped );
	}

	/** Pasted addresses. @return int[] marked, skipped (already bounced or unsubscribed), not found on the list */
	public static function mark_emails( array $emails, $reason ) {
		$marked   = 0;
		$skipped  = 0;
		$notfound = 0;
		$seen     = array();
		foreach ( $emails as $raw ) {
			$email = LetterRip_Rules::normalize_email( $raw );
			if ( isset( $seen[ $email ] ) ) {
				continue;
			}
			$seen[ $email ] = true;
			$row            = '' === $email ? null : LetterRip_Subscribers::find_by_email( $email );
			if ( $row && $row['email'] !== $email ) {
				++$skipped; // Merged into a contact with another address, and never mailed.
			} elseif ( ! $row ) {
				++$notfound;
			} elseif ( self::mark_row( $row, $reason ) ) {
				++$marked;
			} else {
				++$skipped;
			}
		}
		return array( $marked, $skipped, $notfound );
	}

	/**
	 * Called by LetterRip_Sender::send() when a newsletter message to one
	 * subscriber failed. Marks the row only for a permanent rejection.
	 */
	public static function on_send_failure( array $subscriber, $error ) {
		if ( empty( $subscriber['id'] ) || ! self::is_permanent_rejection( $error ) ) {
			return false;
		}
		$row = LetterRip_Subscribers::get( (int) $subscriber['id'] );
		return $row ? self::mark_row( $row, self::short_reason( $error ) ) : false;
	}
}
