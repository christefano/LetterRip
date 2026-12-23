<?php
/**
 * LetterRip database tables and versioned installation.
 *
 * @package LetterRip
 */

namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Schema {
	const REVISION = '8';
	const OPTION   = 'letterrip_db_version';
	const REQUIRED_TABLES = array( 'newsletter_subscribers', 'newsletters', 'newsletter_events', 'webhook_deliveries', 'newsletter_revisions', 'subscriber_merges' );

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'letterrip_' . $name;
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate        = $wpdb->get_charset_collate();
		$newsletter_subscribers = self::table( 'newsletter_subscribers' );
		$newsletters            = self::table( 'newsletters' );
		$newsletter_events      = self::table( 'newsletter_events' );
		$sql                    = array();

		$sql[] = "CREATE TABLE {$newsletter_subscribers} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			email varchar(191) NOT NULL,
			first_name varchar(80) NOT NULL DEFAULT '',
			last_name varchar(80) NOT NULL DEFAULT '',
			phone varchar(40) NOT NULL DEFAULT '',
			note text NULL,
			tags varchar(255) NOT NULL DEFAULT '',
			status varchar(15) NOT NULL DEFAULT 'pending',
			consent_at datetime DEFAULT NULL,
			consent_source varchar(40) NOT NULL DEFAULT '',
			consent_text varchar(255) NOT NULL DEFAULT '',
			pause_until datetime DEFAULT NULL,
			tracking_optout tinyint(1) unsigned NOT NULL DEFAULT 0,
			token varchar(40) NOT NULL DEFAULT '',
			reopen_requested_at datetime DEFAULT NULL,
			confirm_due datetime DEFAULT NULL,
			confirm_attempts tinyint unsigned NOT NULL DEFAULT 0,
			unsub_reason varchar(40) NOT NULL DEFAULT '',
			unsub_note varchar(255) NOT NULL DEFAULT '',
			created_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY email (email),
			KEY status (status),
			UNIQUE KEY token (token),
			KEY created_at (created_at),
			KEY confirm_due (confirm_due)
		) ENGINE=InnoDB {$charset_collate};";

		$sql[] = "CREATE TABLE {$newsletters} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			subject varchar(191) NOT NULL DEFAULT '',
			body longtext NULL,
			template varchar(30) NOT NULL DEFAULT 'announcement',
			email_layout varchar(30) NOT NULL DEFAULT '',
			footer_html longtext NULL,
			blocks longtext NULL,
			sent_links longtext NULL,
			target_tag varchar(80) NOT NULL DEFAULT '',
			exclude_tag varchar(80) NOT NULL DEFAULT '',
			status varchar(15) NOT NULL DEFAULT 'draft',
			recipient_count int(10) unsigned NOT NULL DEFAULT 0,
			sent_count int(10) unsigned NOT NULL DEFAULT 0,
			failed_count int(10) unsigned NOT NULL DEFAULT 0,
			last_subscriber_id bigint(20) unsigned NOT NULL DEFAULT 0,
			in_flight_id bigint(20) unsigned NOT NULL DEFAULT 0,
			retry_count tinyint unsigned NOT NULL DEFAULT 0,
			retry_at datetime DEFAULT NULL,
			paused tinyint(1) unsigned NOT NULL DEFAULT 0,
			previewed_at datetime DEFAULT NULL,
			send_at datetime DEFAULT NULL,
			sent_at datetime DEFAULT NULL,
			trashed tinyint(1) unsigned NOT NULL DEFAULT 0,
			created_at datetime DEFAULT NULL,
			updated_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status (status)
		) ENGINE=InnoDB {$charset_collate};";

		$sql[] = "CREATE TABLE {$newsletter_events} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			subscriber_id bigint(20) unsigned NOT NULL DEFAULT 0,
			newsletter_id bigint(20) unsigned NOT NULL DEFAULT 0,
			type varchar(20) NOT NULL DEFAULT '',
			url varchar(500) DEFAULT NULL,
			created_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY subscriber_id (subscriber_id),
			KEY newsletter_id (newsletter_id),
			KEY issue_type_subscriber (newsletter_id,type,subscriber_id),
			KEY activity_page (subscriber_id,created_at,id),
			KEY retention (type,created_at)
		) ENGINE=InnoDB {$charset_collate};";

		$webhook_deliveries = self::table( 'webhook_deliveries' );
		$sql[] = "CREATE TABLE {$webhook_deliveries} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			delivery_key char(36) NOT NULL DEFAULT '',
			event varchar(40) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			url varchar(500) NOT NULL DEFAULT '',
			status varchar(15) NOT NULL DEFAULT 'queued',
			attempts tinyint unsigned NOT NULL DEFAULT 0,
			result varchar(191) NOT NULL DEFAULT '',
			next_at datetime DEFAULT NULL,
			created_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY due (status,next_at),
			KEY created_at (created_at)
		) ENGINE=InnoDB {$charset_collate};";
		$newsletter_revisions = self::table( 'newsletter_revisions' );
		$sql[] = "CREATE TABLE {$newsletter_revisions} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			newsletter_id bigint(20) unsigned NOT NULL DEFAULT 0,
			author_id bigint(20) unsigned NOT NULL DEFAULT 0,
			subject varchar(191) NOT NULL DEFAULT '',
			body longtext NULL,
			email_layout varchar(30) NOT NULL DEFAULT '',
			footer_html longtext NULL,
			blocks longtext NULL,
			created_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY newsletter_id (newsletter_id,id)
		) ENGINE=InnoDB {$charset_collate};";
		$subscriber_merges = self::table( 'subscriber_merges' );
		$sql[] = "CREATE TABLE {$subscriber_merges} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			kept_id bigint(20) unsigned NOT NULL DEFAULT 0,
			gone_id bigint(20) unsigned NOT NULL DEFAULT 0,
			owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
			gone_email varchar(191) NOT NULL DEFAULT '',
			gone_token varchar(40) NOT NULL DEFAULT '',
			snapshot longtext NOT NULL,
			opted_out tinyint(1) unsigned NOT NULL DEFAULT 0,
			author_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY kept_id (kept_id),
			KEY gone_id (gone_id),
			KEY owner_id (owner_id),
			KEY gone_email (gone_email),
			KEY gone_token (gone_token)
		) ENGINE=InnoDB {$charset_collate};";

		dbDelta( $sql );
		foreach ( self::REQUIRED_TABLES as $name ) {
			$table = self::table( $name );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify schema immediately after dbDelta().
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				wp_die( esc_html__( 'The newsletter plugin could not create its database tables.', 'letterrip' ) );
			}
		}

		foreach ( array(
			array( $newsletters, 'in_flight_id' ),
			array( $newsletter_subscribers, 'confirm_due' ),
			array( $newsletter_subscribers, 'pause_until' ),
			array( $newsletter_subscribers, 'tracking_optout' ),
			array( $newsletter_subscribers, 'consent_text' ),
		) as list( $table, $column ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Confirm that the required columns exist before recording the revision.
			if ( $column !== $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, $wpdb->esc_like( $column ) ) ) ) {
				wp_die( esc_html__( 'The newsletter database upgrade could not be completed.', 'letterrip' ) );
			}
		}
		if ( ! self::repair_delivery_statuses() ) {
			wp_die( esc_html__( 'The newsletter database upgrade could not be completed.', 'letterrip' ) );
		}
		update_option( self::OPTION, self::REVISION );
	}

	public static function repair_delivery_statuses() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Scoped repair of earlier issue status.
		return false !== $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = CASE WHEN sent_count = 0 THEN 'failed' ELSE 'partial' END WHERE status = 'sent' AND failed_count > 0", self::table( 'newsletters' ) ) );
	}
}
