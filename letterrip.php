<?php
/**
 * Plugin Name: LetterRip
 * Description: Write and send email newsletters, manage subscribers, and publish signup forms in WordPress.
 * Version: 1.0.0
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * Author: Christefano Reyes
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI: false
 * Text Domain: letterrip
 *
 * @package LetterRip
 */

namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LETTERRIP_VERSION', '1.0.0' );
define( 'LETTERRIP_PATH', plugin_dir_path( __FILE__ ) );
define( 'LETTERRIP_URL', plugin_dir_url( __FILE__ ) );
define( 'LETTERRIP_BASENAME', plugin_basename( __FILE__ ) );

require_once __DIR__ . '/includes/class-letterrip-branding.php';
require_once __DIR__ . '/includes/class-letterrip-schema.php';
require_once __DIR__ . '/includes/class-letterrip-cleanup.php';
require_once __DIR__ . '/includes/class-letterrip-legacy.php';
require_once __DIR__ . '/includes/class-letterrip-ryochess.php';

register_activation_hook( __FILE__, __NAMESPACE__ . '\activate' );
register_deactivation_hook( __FILE__, array( LetterRip_Cleanup::class, 'clear_send_state' ) );

function activate( $network_wide ) {
	if ( $network_wide ) {
		wp_die( esc_html__( 'Activate the newsletter plugin individually on each site.', 'letterrip' ) );
	}
	LetterRip_Schema::install();
	delete_option( 'letterrip_editions_flushed' ); // The next request flushes the rewrite rules for the edition archive.
}

function load() {
	if ( ! LetterRip_Ryochess::available() ) {
		return;
	}
	if ( LetterRip_Schema::REVISION !== get_option( LetterRip_Schema::OPTION ) ) {
		LetterRip_Schema::install();
	}
	require_once __DIR__ . '/includes/bootstrap.php';
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		require_once __DIR__ . '/includes/class-letterrip-migration.php';
		\WP_CLI::add_command( 'letterrip migrate-ryochess', array( LetterRip_Migration::class, 'run' ) );
	}
}

// The old Ryō Chess host resolves enabled modules at the default priority.
add_action( 'plugins_loaded', array( LetterRip_Ryochess::class, 'guard_legacy_module' ), 1 );
add_action( 'plugins_loaded', __NAMESPACE__ . '\load' );
