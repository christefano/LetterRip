<?php
/**
 * Serialized send passes with bounded retries and durable progress.
 *
 * @package LetterRip
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Batch {
	const LOCK_PREFIX = 'letterrip_newsletter_lock_';
	const RESUME_HOOK = 'letterrip_newsletter_resume';
	const RETRY_MAX   = 3;

	public static function init() {
		add_action( self::RESUME_HOOK, array( __CLASS__, 'resume' ) );
	}

	public static function resume( $id ) {
		self::run( $id, 'resume' );
	}

	public static function clear_resume( $id ) {
		wp_clear_scheduled_hook( self::RESUME_HOOK, array( (int) $id ) );
	}

	public static function schedule_resume( $id, $when ) {
		$args = array( (int) $id );
		if ( wp_next_scheduled( self::RESUME_HOOK, $args ) ) {
			return true;
		}
		return true === wp_schedule_single_event( max( time() + 30, (int) $when ), self::RESUME_HOOK, $args );
	}

	public static function run( $id, $mode = 'manual' ) {
		$scope = 'issue_' . (int) $id;
		if ( ! LetterRip_Lock::acquire( $scope ) ) {
			return array( 'nl_busy', 0, 0 );
		}
		try {
			return self::pass( (int) $id, $mode, $scope );
		} finally {
			LetterRip_Lock::release( $scope );
		}
	}

	private static function pass( $id, $mode, $scope ) {
		$issue = LetterRip_Store::get( $id );
		if ( ! $issue || ! empty( $issue['trashed'] ) ) {
			return array( 'nl_missing', 0, 0 );
		}
		$sent  = (int) $issue['sent_count'];
		$total = (int) $issue['recipient_count'];
		if ( 'scheduled' === $issue['status'] && ( 'scheduled' !== $mode || LetterRip_Schedule::from_mysql( $issue['send_at'] ) > time() ) ) {
			return array( 'nl_is_scheduled', $sent, $total );
		}
		if ( ! in_array( $issue['status'], array( 'draft', 'scheduled', 'sending' ), true ) ) {
			return array( 'sent' === $issue['status'] ? 'nl_done' : 'nl_delivery_failed', $sent, $total );
		}
		if ( ( 'resume' === $mode && 'sending' !== $issue['status'] ) || ( 'scheduled' === $mode && 'scheduled' !== $issue['status'] ) ) {
			return array( 'nl_missing', $sent, $total );
		}
		if ( 'draft' === $issue['status'] && empty( $issue['previewed_at'] ) ) {
			return array( 'nl_not_previewed', $sent, $total );
		}

		if ( 'scheduled' === $mode && ( ! $issue['send_at'] || LetterRip_Schedule::is_stale( LetterRip_Schedule::from_mysql( $issue['send_at'] ), time() ) ) ) {
			if ( $issue['send_at'] ) {
				LetterRip_Missed_Schedules::record( $id, $issue['send_at'] );
			}
			LetterRip_Store::update_progress(
				$id,
				array(
					'status'  => 'draft',
					'send_at' => null,
				)
			);
			return array( 'nl_schedule_failed', $sent, $total );
		}

		$tag     = (string) $issue['target_tag'];
		$exclude = (string) $issue['exclude_tag'];
		if ( 'sending' !== $issue['status'] ) {
			$total = self::recipient_count( $tag, $exclude );
			if ( $total < 1 ) {
				if ( 'scheduled' === $mode ) {
					LetterRip_Store::update_progress(
						$id,
						array(
							'status'  => 'failed',
							'send_at' => null,
						)
					);
				}
				return array( 'nl_no_recipients', 0, 0 );
			}
			if ( ! LetterRip_Store::update_progress(
				$id,
				array(
					'status'          => 'sending',
					'recipient_count' => $total,
					'send_at'         => null,
				)
			) ) {
				return array( 'nl_progress_error', 0, $total );
			}
			LetterRip_Missed_Schedules::forget( $id );
			LetterRip_Editions::on_send_start( $id ); // Before the first message, so the web link in it works.
		}
		if ( ! empty( $issue['paused'] ) ) {
			return array( 'nl_paused', $sent, $total );
		}
		$retry_at = LetterRip_Schedule::from_mysql( $issue['retry_at'] );
		if ( $retry_at > time() ) {
			return self::requeue( $id, $retry_at, 'nl_retry', $sent, $total );
		}
		$last     = (int) $issue['last_subscriber_id'];
		$failed   = (int) $issue['failed_count'];
		$attempts = (int) $issue['retry_count'];
		// A previous worker may have reached the relay before losing its connection or exiting.
		if ( ! empty( $issue['in_flight_id'] ) ) {
			$last = (int) $issue['in_flight_id'];
			++$failed;
			$attempts = 0;
			LetterRip_Events::record( 'delivery_failed', $last, $id );
			if ( ! self::checkpoint( $id, $last, $sent, $failed ) ) {
				return array( 'nl_progress_error', $sent, $total );
			}
		}

		$start = microtime( true );
		foreach ( LetterRip_Subscribers::subscribed_after( $last, LetterRip_Rules::NEWSLETTER_BATCH_SIZE, $tag, $exclude ) as $candidate ) {
			if ( microtime( true ) - $start >= LetterRip_Rules::NEWSLETTER_TIME_BUDGET ) {
				break;
			}
			if ( ! LetterRip_Lock::owns( $scope ) ) {
				return array( 'nl_progress_error', $sent, $total );
			}
			$current = LetterRip_Store::get( $id );
			if ( ! $current || ! empty( $current['paused'] ) ) {
				return array( 'nl_paused', $sent, $total );
			}
			$recipient = LetterRip_Subscribers::get( (int) $candidate['id'] );
			$last      = (int) $candidate['id'];
			if ( ! $recipient || ! LetterRip_Rules::can_receive( $recipient['status'] ) || ( '' !== $tag && ! LetterRip_Rules::has_tag( $recipient['tags'], $tag ) ) || ( '' !== $exclude && LetterRip_Rules::has_tag( $recipient['tags'], $exclude ) ) ) {
				$attempts = 0;
				if ( ! self::checkpoint( $id, $last, $sent, $failed ) ) {
					return array( 'nl_progress_error', $sent, $total );
				}
				continue;
			}
			if ( ! LetterRip_Store::update_progress( $id, array( 'in_flight_id' => $last ) ) ) {
				return array( 'nl_progress_error', $sent, $total );
			}
			$accepted = LetterRip_Sender::send( $issue, $recipient );
			if ( ! LetterRip_Lock::owns( $scope ) ) {
				return array( 'nl_progress_error', $sent, $total );
			}
			if ( LetterRip_Sender::deferred() ) {
				if ( ! LetterRip_Store::update_progress( $id, array( 'in_flight_id' => 0 ) ) ) {
					return array( 'nl_progress_error', $sent, $total );
				}
				return self::requeue( $id, LetterRip_Rate::next_slot() + 5, 'nl_hour_cap', $sent, $total );
			}
			if ( $accepted ) {
				++$sent;
			} elseif ( ! LetterRip_Bounce::is_permanent_rejection( LetterRip_Sender::last_error() ) && ++$attempts < self::RETRY_MAX ) {
				$when = time() + 120 * $attempts;
				if ( ! LetterRip_Store::update_progress(
					$id,
					array(
						'in_flight_id' => 0,
						'retry_count'  => $attempts,
						'retry_at'     => LetterRip_Schedule::to_mysql( $when ),
					)
				) ) {
					return array( 'nl_progress_error', $sent, $total );
				}
				return self::requeue( $id, $when, 'nl_retry', $sent, $total );
			} else {
				++$failed;
				LetterRip_Events::record( 'delivery_failed', $last, $id );
			}
			$attempts = 0;
			if ( ! self::checkpoint( $id, $last, $sent, $failed ) ) {
				return array( 'nl_progress_error', $sent, $total );
			}
		}
		if ( LetterRip_Subscribers::subscribed_after( $last, 1, $tag, $exclude ) ) {
			return self::requeue( $id, time() + 120, 'nl_sent_batch', $sent, $total );
		}
		$status = $failed ? ( $sent ? 'partial' : 'failed' ) : ( $sent ? 'sent' : 'failed' );
		if ( ! LetterRip_Store::update_progress(
			$id,
			array(
				'status'  => $status,
				'sent_at' => current_time( 'mysql', true ),
			)
		) ) {
			return array( 'nl_progress_error', $sent, $total );
		}
		self::clear_resume( $id );
		/** An issue finished sending. $status is sent, partial, or failed. */
		do_action( 'letterrip_issue_finished', $id, $status );
		return array( 'sent' === $status ? 'nl_done' : 'nl_delivery_failed', $sent, $total );
	}

	private static function checkpoint( $id, $last, $sent, $failed ) {
		return LetterRip_Store::update_progress(
			$id,
			array(
				'last_subscriber_id' => $last,
				'sent_count'         => $sent,
				'failed_count'       => $failed,
				'in_flight_id'       => 0,
				'retry_count'        => 0,
				'retry_at'           => null,
			)
		);
	}

	private static function requeue( $id, $when, $result, $sent, $total ) {
		$current = LetterRip_Store::get( $id );
		if ( ! $current || ! empty( $current['paused'] ) ) {
			return array( 'nl_paused', $sent, $total );
		}
		return array( self::schedule_resume( $id, $when ) ? $result : 'nl_resume_failed', $sent, $total );
	}

	public static function recipient_count( $tag = '', $exclude = '' ) {
		return LetterRip_Subscribers::count_receiving( (string) $tag, (string) $exclude );
	}
}
