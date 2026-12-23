<?php
/**
 * WordPress privacy tools for newsletter subscribers: the personal data exporter,
 * the eraser (both match a subscriber by email), and the suggested privacy policy
 * text. Tools > Export Personal Data and Tools > Erase Personal Data call them.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Privacy {

	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	private static function subscriber_label() {
		return LetterRip_Branding::ryochess_active() ? __( 'Newsletter subscriber', 'letterrip' ) : __( 'LetterRip subscriber', 'letterrip' );
	}

	public static function register_exporter( $exporters ) {
		$exporters['letterrip-newsletter'] = array(
			'exporter_friendly_name' => self::subscriber_label(),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['letterrip-newsletter'] = array(
			'eraser_friendly_name' => self::subscriber_label(),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/** @return array{data: array[], done: bool}|\WP_Error */
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$email = LetterRip_Rules::normalize_email( $email );
		if ( '' === $email ) {
			return array( 'data' => array(), 'done' => true );
		}
		if ( ! LetterRip_Lock::acquire( LetterRip_Custom_Fields::LOCK, 2 ) ) {
			return self::profile_export_error();
		}
		$previous = $wpdb->suppress_errors();
		try {
			return self::export_page( $email, $page );
		} catch ( \RuntimeException $e ) {
			return self::profile_export_error();
		} finally {
			$wpdb->suppress_errors( $previous );
			LetterRip_Lock::release( LetterRip_Custom_Fields::LOCK );
		}
	}

	private static function export_page( $email, $page ) {
		global $wpdb;
		$c = LetterRip_Subscribers::find_by_email( $email );
		if ( $wpdb->last_error ) {
			return self::profile_export_error();
		}
		if ( $c && LetterRip_Rules::normalize_email( $c['email'] ) !== $email && LetterRip_Merge::owner_by_email( $email ) !== (int) $c['id'] ) {
			$c = null;
		}
		$groups = array();
		if ( (int) $page <= 1 ) {
			$fields = self::profile_fields();
			if ( $c ) {
				$definitions = LetterRip_Custom_Fields::definitions();
				$c += LetterRip_Custom_Fields::values( $c, $definitions );
				$c['tracking_optout'] = empty( $c['tracking_optout'] ) ? '' : __( 'Yes', 'letterrip' );
				$groups[] = self::profile_group(
					'letterrip-newsletter',
					__( 'Newsletter subscriber', 'letterrip' ),
					$c,
					$fields + array( 'confirm_due' => __( 'Confirmation queued for (UTC)', 'letterrip' ) ) + $definitions
				);
				foreach ( LetterRip_Merge::of( $c['id'] ) as $merge ) {
					$saved = (array) json_decode( $merge['snapshot'], true );
					foreach ( array( 'kept', 'gone' ) as $side ) {
						$groups[] = self::profile_group(
							'letterrip-newsletter-merged-' . (int) $merge['id'],
							__( 'Newsletter subscriber before a merge', 'letterrip' ),
							$saved[ $side ] + $saved[ $side . '_values' ],
							$fields + $definitions
						);
					}
				}
			}
			$legacy = LetterRip_Legacy::archived_profile( $email );
			if ( is_wp_error( $legacy ) ) {
				return self::profile_export_error();
			}
			if ( $legacy ) {
				$groups[] = self::profile_group(
					'letterrip-newsletter-legacy',
					__( 'Archived newsletter subscriber', 'letterrip' ),
					$legacy,
					$fields + array(
						'chesscom_username' => __( 'Chess.com username', 'letterrip' ),
						'lichess_username'  => __( 'Lichess username', 'letterrip' ),
						'player_id'         => __( 'Ryō Chess player ID', 'letterrip' ),
					)
				);
			}
		}
		if ( ! $c ) {
			return array( 'data' => $groups, 'done' => true );
		}
		$activity = LetterRip_Events::privacy_page( (int) $c['id'], $page );
		if ( is_wp_error( $activity ) ) {
			return $activity;
		}
		foreach ( $activity['rows'] as $r ) {
			$groups[] = array(
				'group_id'    => 'letterrip-newsletter-activity',
				'group_label' => __( 'Newsletter activity', 'letterrip' ),
				'item_id'     => 'letterrip-newsletter-activity-' . (int) $r['id'],
				'data'        => array(
					array(
						'name'  => $r['created_at'] . ' UTC',
						'value' => $r['text'],
					),
				),
			);
		}
		return array(
			'data' => $groups,
			'done' => ! $activity['more'],
		);
	}

	private static function profile_fields() {
		return array(
			'email'               => __( 'Email', 'letterrip' ),
			'first_name'          => __( 'First name', 'letterrip' ),
			'last_name'           => __( 'Last name', 'letterrip' ),
			'phone'               => __( 'Phone number', 'letterrip' ),
			'note'                => __( 'Note', 'letterrip' ),
			'tags'                => __( 'Tags', 'letterrip' ),
			'status'              => __( 'Status', 'letterrip' ),
			'consent_at'          => __( 'Consent date (UTC)', 'letterrip' ),
			'consent_source'      => __( 'Consent source', 'letterrip' ),
			'consent_text'        => __( 'Consent wording', 'letterrip' ),
			'pause_until'         => __( 'Paused until (UTC)', 'letterrip' ),
			'tracking_optout'     => __( 'Opted out of open and click tracking', 'letterrip' ),
			'created_at'          => __( 'Added (UTC)', 'letterrip' ),
			'unsub_reason'        => __( 'Unsubscribe reason', 'letterrip' ),
			'unsub_note'          => __( 'Unsubscribe note', 'letterrip' ),
			'reopen_requested_at' => __( 'Resubscribe request (UTC)', 'letterrip' ),
		);
	}

	private static function profile_group( $group_id, $label, array $profile, array $fields ) {
		$data = array();
		foreach ( $fields as $key => $name ) {
			$value = (string) ( $profile[ $key ] ?? '' );
			if ( '' !== $value ) {
				$data[] = array( 'name' => $name, 'value' => $value );
			}
		}
		return array(
			'group_id'    => $group_id,
			'group_label' => $label,
			'item_id'     => $group_id . '-' . (int) $profile['id'],
			'data'        => $data,
		);
	}

	private static function profile_export_error() {
		return new \WP_Error( 'letterrip_profile_export', __( 'The newsletter subscriber profile could not be exported. Try again.', 'letterrip' ) );
	}

	/** Erase both copies on sites that ran the in-place migration. */
	public static function erase( $email, $page = 1 ) {
		global $wpdb;
		$email = LetterRip_Rules::normalize_email( $email );
		if ( '' === $email ) {
			return self::erasure_result( false, false );
		}
		if ( ! LetterRip_Lock::acquire( LetterRip_Custom_Fields::LOCK, 2 ) ) {
			return self::erasure_result( false, true );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Privacy erasure is transactional across the two plugin schemas.
		$started = false !== $wpdb->query( 'START TRANSACTION' );
		$committed = false;
		try {
			if ( ! $started ) {
				return self::erasure_result( false, true );
			}
			$row = $wpdb->get_row(
				$wpdb->prepare( 'SELECT id, email FROM %i WHERE email = %s FOR UPDATE', LetterRip_Subscribers::table(), $email ),
				ARRAY_A
			);
			$failed = (bool) $wpdb->last_error;
			$owner  = $row || $failed ? 0 : LetterRip_Merge::owner_by_email( $email );
			$emails = array( $email );
			if ( $row && LetterRip_Rules::normalize_email( $row['email'] ) !== $email ) {
				$failed = true;
			} elseif ( $row || $owner ) {
				// A merged contact is one person, so every address it had is erased.
				$row    = $row ? $row : LetterRip_Subscribers::get( $owner );
				$emails = $row ? array_unique( array_merge( $emails, array( $row['email'] ), array_column( LetterRip_Merge::of( $row['id'] ), 'gone_email' ) ) ) : $emails;
				$failed = ! $row || ! LetterRip_Subscribers::delete( (int) $row['id'] );
			}
			$rows_ok = ! $failed && ! $wpdb->last_error;
			if ( ! $rows_ok ) {
				return self::erasure_result( false, true );
			}
			$copy   = 0;
			$legacy = false;
			foreach ( $emails as $address ) {
				$deleted = $wpdb->delete( $wpdb->options, array( 'option_name' => LetterRip_Custom_Fields::archive_option( $address ) ) );
				$erased  = self::erase_legacy( $address );
				if ( false === $deleted || is_wp_error( $erased ) ) {
					return self::erasure_result( false, true );
				}
				$copy  += $deleted;
				$legacy = $legacy || $erased;
			}
			if ( ! LetterRip_Lock::owns( LetterRip_Custom_Fields::LOCK ) || false === $wpdb->query( 'COMMIT' ) ) {
				return self::erasure_result( false, true );
			}
			$committed = true;
			return self::erasure_result( (bool) $row || $legacy || (bool) $copy, false );
		} finally {
			if ( $started && ! $committed ) {
				$wpdb->query( 'ROLLBACK' );
			}
			LetterRip_Lock::release( LetterRip_Custom_Fields::LOCK );
		}
	}

	private static function erasure_result( $removed, $retained ) {
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $retained ? array( __( 'Newsletter data could not be erased. Check the newsletter database and retry.', 'letterrip' ) ) : array(),
			'done'           => true,
		);
	}

	private static function erase_legacy( $email ) {
		global $wpdb;
		if ( ! LetterRip_Legacy::state() ) {
			return false;
		}
		$subscribers     = $wpdb->prefix . 'ryochess_newsletter_subscribers';
		$events          = $wpdb->prefix . 'ryochess_newsletter_events';
		$has_subscribers = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $subscribers ) ) );
		if ( $wpdb->last_error ) {
			return new \WP_Error( 'letterrip_legacy_erasure' );
		}
		if ( ! $has_subscribers ) {
			return false;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, email FROM %i WHERE email = %s FOR UPDATE', $subscribers, $email ), ARRAY_A );
		if ( $wpdb->last_error ) {
			return new \WP_Error( 'letterrip_legacy_erasure' );
		}
		if ( ! $row || LetterRip_Rules::normalize_email( $row['email'] ) !== $email ) {
			return false;
		}
		$id = (int) $row['id'];
		$has_events = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $events ) ) );
		if ( $wpdb->last_error || ( $has_events && false === $wpdb->delete( $events, array( 'subscriber_id' => (int) $id ) ) ) ) {
			return new \WP_Error( 'letterrip_legacy_erasure' );
		}
		return 1 === $wpdb->delete( $subscribers, array( 'id' => (int) $id ) ) ? true : new \WP_Error( 'letterrip_legacy_erasure' );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery

	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<h3>' . esc_html__( 'Newsletters', 'letterrip' ) . '</h3>'
			. '<p>' . esc_html__( 'The newsletter signup form saves the email address and any name or phone number entered. When email confirmation is enabled, the address must be confirmed before it receives newsletters.', 'letterrip' ) . '</p>'
			. '<p>' . esc_html__( 'The date and source of that consent are kept with the address. Every newsletter carries an unsubscribe link. An unsubscribed address receives newsletters again only if the subscriber confirms a new request.', 'letterrip' ) . '</p>'
			. ( LetterRip_Settings::track() ? '<p>' . esc_html__( 'Open and click tracking is on. Each newsletter carries a one-pixel image, and its links go through a redirect on this site. The site saves when a newsletter was sent to an address, when it was opened, which link was selected, and when the address bounced, unsubscribed, or confirmed.', 'letterrip' ) . '</p>' : '' )
			. '<p>' . esc_html__( 'The data stays in the site database. Newsletters are sent through the mail service the site uses for all email. A person can ask for an export or erasure of this data through the privacy tools of this site.', 'letterrip' ) . '</p>';
		wp_add_privacy_policy_content( LetterRip_Branding::name(), wp_kses_post( $text ) );
	}
}
