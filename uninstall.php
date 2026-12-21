<?php
/**
 * Remove temporary state and, if requested, stored LetterRip data.
 *
 * @package LetterRip
 */

namespace letterrip;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-letterrip-cleanup.php';

LetterRip_Cleanup::uninstall();
