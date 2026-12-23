<?php
/**
 * WP-CLI migration for existing Ryō Chess Newsletter sites.
 *
 * @package LetterRip
 */

namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

class LetterRip_Migration {
	const TABLES  = array( 'newsletter_subscribers', 'newsletters', 'newsletter_events' );
	const OPTIONS = array( 'settings', 'custom_templates', 'hour', 'last_error' );

	/**
	 * Inspect or import the former Ryō Chess Newsletter data on this site.
	 *
	 * ## OPTIONS
	 *
	 * [--apply]
	 * : Copy data and switch off the legacy Newsletter module. Requires site maintenance mode.
	 */
	public static function run( $args, $assoc_args ) {
		global $wpdb;
		$apply = isset( $assoc_args['apply'] );
		$lock  = 'letterrip_' . md5( DB_NAME . '|' . $wpdb->prefix );

		// Method-scoped CLI queries operate on plugin-owned tables during a one-time data copy.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB
		if ( $apply && '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			\WP_CLI::error( 'Another LetterRip migration is running.' );
		}

		$transaction = false;
		$error       = '';
		try {
			if ( LetterRip_Legacy::state() ) {
				\WP_CLI::log( 'Already migrated. LetterRip is serving legacy newsletter links.' );
				return;
			}
			if ( $apply ) {
				if ( ! self::maintenance_active() ) {
					throw new \RuntimeException( 'Activate WordPress maintenance mode before running --apply.' );
				}
				self::require_innodb( $wpdb->options );
				self::query( 'START TRANSACTION' );
				$transaction = true;
			}

			$map            = self::plan();
			$active         = class_exists( '\Ryochess_Modules' ) ? \Ryochess_Modules::active() : array();
			$legacy_enabled = in_array( 'newsletter', $active, true );
			\WP_CLI::log( 'Ryō Chess Newsletter is ' . ( $legacy_enabled ? 'enabled.' : 'disabled or absent.' ) );
			foreach ( $map as $key => $table ) {
				\WP_CLI::log( $key . ': ' . $table['count'] . ' source rows.' );
			}

			$issues  = $map['newsletters']['source'];
			$pending = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('sending', 'scheduled')", $issues ) );
			if ( $wpdb->last_error ) {
				throw new \RuntimeException( 'Unable to verify the old send queue.' );
			}
			if ( $pending ) {
				throw new \RuntimeException( "There are {$pending} scheduled or in-progress newsletters. Finish the active send and cancel any schedules in Ryō Chess before migrating." );
			}
			if ( ! $apply ) {
				\WP_CLI::success( 'Preflight passed. No data copied.' );
				return;
			}

			foreach ( $map as $table ) {
				$columns = $table['columns'];
				if ( ! $columns ) {
					continue;
				}
				$placeholders = implode( ', ', array_fill( 0, count( $columns ), '%i' ) );
				$sql          = $wpdb->prepare(
					"INSERT INTO %i ({$placeholders}) SELECT {$placeholders} FROM %i", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- This fragment holds only generated identifier placeholders.
					array_merge( array( $table['target'] ), $columns, $columns, array( $table['source'] ) )
				); // phpcs:ignore WordPress.DB.PreparedSQL -- The interpolated SQL fragment contains only generated %i placeholders.
				$copied       = self::query( $sql );
				if ( $table['count'] !== $copied ) {
					throw new \RuntimeException( 'Source changed while copying. The migration was rolled back.' );
				}
			}

			foreach ( self::OPTIONS as $suffix ) {
				$source = 'ryochess_newsletter_' . $suffix;
				$target = 'letterrip_newsletter_' . $suffix;
				$sql    = $wpdb->prepare( 'INSERT INTO %i (option_name, option_value, autoload) SELECT %s, option_value, %s FROM %i WHERE option_name = %s', $wpdb->options, $target, 'no', $wpdb->options, $source );
				self::query( $sql );
			}

			if ( ! LetterRip_Schema::repair_delivery_statuses() ) {
				throw new \RuntimeException( 'Could not reconcile imported delivery statuses.' );
			}
			// The migration marker and module switch commit together with the subscriber data.
			$state = array(
				'max_issue'      => $map['newsletters']['max_id'],
				'max_subscriber' => $map['newsletter_subscribers']['max_id'],
				'migrated_utc'   => current_time( 'mysql', true ),
			);
			self::insert_option( LetterRip_Legacy::OPTION, $state );
			if ( $legacy_enabled ) {
				$kept = array_values( array_diff( $active, array( 'newsletter' ) ) );
				self::replace_option( \Ryochess_Modules::OPTION_ACTIVE, $kept );
				self::replace_option( \Ryochess_Modules::OPTION_ACTIVE_TIER, \Ryochess_Modules::tier() );
			}
			self::query( 'COMMIT' );
			$transaction = false;
		} catch ( \RuntimeException $exception ) {
			$error = $exception->getMessage();
		} finally {
			if ( $transaction ) {
				$wpdb->query( 'ROLLBACK' );
			}
			if ( $apply ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			}
		}

		if ( '' !== $error ) {
			\WP_CLI::error( $error );
		}
		if ( $apply ) {
			foreach ( self::OPTIONS as $suffix ) {
				wp_cache_delete( 'letterrip_newsletter_' . $suffix, 'options' );
			}
			foreach ( array( LetterRip_Legacy::OPTION, 'ryochess_modules', 'ryochess_modules_tier', 'alloptions', 'notoptions' ) as $option ) {
				wp_cache_delete( $option, 'options' );
			}
			LetterRip_Subscribers::flush_cache();
			wp_unschedule_hook( 'ryochess_newsletter_resume' );
			wp_unschedule_hook( 'ryochess_newsletter_scheduled_send' );
			\WP_CLI::success( 'Data copied and verified. LetterRip will serve the migrated newsletter on the next request.' );
		}
	}

	private static function maintenance_active() {
		// WP-CLI skips the maintenance gate during bootstrap. Check the browser-facing state here.
		add_filter( 'enable_maintenance_mode', '__return_true', PHP_INT_MAX );
		$active = wp_is_maintenance_mode();
		remove_filter( 'enable_maintenance_mode', '__return_true', PHP_INT_MAX );
		return $active;
	}

	private static function plan() {
		global $wpdb;
		$result = array();
		foreach ( self::TABLES as $key ) {
			$source = $wpdb->prefix . 'ryochess_' . $key;
			$target = LetterRip_Schema::table( $key );
			self::require_innodb( $target );
			if ( 0 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $target ) ) || $wpdb->last_error ) {
				throw new \RuntimeException( 'The LetterRip destination contains data or cannot be read. The migration requires an empty destination.' );
			}
			// Older releases may lack the optional tracking table.
			if ( 'newsletter_events' === $key && ! self::engine( $source ) ) {
				$result[ $key ] = array(
					'count'   => 0,
					'max_id'  => 0,
					'columns' => array(),
					'source'  => $source,
					'target'  => $target,
				);
				continue;
			}
			self::require_innodb( $source );
			$source_columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $source ) );
			$target_columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $target ) );
			$columns        = array_values( array_intersect( $target_columns, $source_columns ) );
			$required       = array(
				'newsletter_subscribers' => array( 'id', 'email', 'token', 'status', 'consent_at', 'consent_source' ),
				'newsletters'            => array( 'id', 'subject', 'body', 'status' ),
				'newsletter_events'      => array( 'id', 'subscriber_id', 'newsletter_id', 'type' ),
			);
			if ( array_diff( $required[ $key ], $columns ) ) {
				throw new \RuntimeException( 'An old table lacks required columns for ' . $key . '.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text CLI error with a fixed table key.
			}
			$stats = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total, MAX(id) AS max_id FROM %i', $source ), ARRAY_A );
			if ( ! $stats ) {
				throw new \RuntimeException( 'Cannot read legacy ' . $key . '.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text CLI error with a fixed table key.
			}
			$result[ $key ] = array(
				'source'  => $source,
				'target'  => $target,
				'count'   => (int) $stats['total'],
				'max_id'  => (int) $stats['max_id'],
				'columns' => $columns,
			);
		}
		foreach ( self::OPTIONS as $suffix ) {
			if ( null !== get_option( 'letterrip_newsletter_' . $suffix, null ) ) {
				throw new \RuntimeException( 'LetterRip already has newsletter options. The migration requires a fresh LetterRip installation.' );
			}
		}
		return $result;
	}

	private static function engine( $table ) {
		global $wpdb;
		$info = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Unable to check a database table.' );
		}
		return $info['Engine'] ?? '';
	}

	private static function require_innodb( $table ) {
		if ( 'innodb' !== strtolower( self::engine( $table ) ) ) {
			throw new \RuntimeException( 'Missing or non-transactional table: ' . $table ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text CLI error with a WordPress schema identifier.
		}
	}

	private static function query( $sql ) {
		global $wpdb;
		$prior  = $wpdb->suppress_errors();
		$result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Private callers supply prepared queries or fixed transaction statements.
		$wpdb->suppress_errors( $prior );
		if ( false === $result ) {
			throw new \RuntimeException( 'A database write failed. No partial migration was saved.' );
		}
		return $result;
	}

	private static function insert_option( $key, $value ) {
		global $wpdb;
		self::query( $wpdb->prepare( 'INSERT INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $wpdb->options, $key, maybe_serialize( $value ), 'no' ) );
	}

	private static function replace_option( $key, $value ) {
		global $wpdb;
		self::query( $wpdb->prepare( 'INSERT INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s) ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)', $wpdb->options, $key, maybe_serialize( $value ), 'no' ) );
	}
}
