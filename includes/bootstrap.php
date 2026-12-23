<?php
/**
 * Register LetterRip services. The admin-post
 * routes and the unsubscribe endpoint must exist on every request, so they are
 * registered here and never from a render path.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach ( array( 'legacy', 'lock', 'rules', 'field-validation', 'custom-fields', 'notices', 'templates', 'email-layout', 'progress', 'subscribers', 'merge', 'bounce', 'bulk', 'store', 'blocks', 'revisions', 'import', 'settings', 'rate', 'events', 'tracking', 'sender', 'batch', 'schedule', 'missed-schedules', 'maintenance', 'unsub-reasons', 'sender-id', 'unsubscribe', 'signup-rules', 'confirm', 'signup', 'signup-form', 'widget', 'contact-form', 'checkout', 'privacy', 'preferences', 'subscriber-form', 'editions', 'mail-settings', 'lifecycle', 'content', 'weekly', 'presend', 'rest', 'webhooks', 'actions', 'admin', 'screen-newsletters', 'screen-subscribers', 'screen-tools', 'screens' ) as $letterrip_part ) {
	require_once __DIR__ . '/class-letterrip-' . $letterrip_part . '.php';
}

if ( is_admin() ) {
	LetterRip_Settings::init();
}
LetterRip_Admin::init();
LetterRip_Unsubscribe::init();
LetterRip_Confirm::init();
LetterRip_Signup::init();
LetterRip_Signup_Form::init();
add_action( 'widgets_init', array( LetterRip_Widget::class, 'register' ) );
LetterRip_Contact_Form::init();
LetterRip_Checkout::init();
LetterRip_Privacy::init();
LetterRip_Preferences::init();
LetterRip_Tracking::init();
LetterRip_Batch::init();
LetterRip_Schedule::init();
LetterRip_Unsub_Reasons::init();
LetterRip_Editions::init();
LetterRip_Lifecycle::init();
LetterRip_Content::init();
LetterRip_Weekly::init();

LetterRip_Legacy::init();
LetterRip_Maintenance::init();
LetterRip_Rest::init();
LetterRip_Merge::init();
LetterRip_Webhooks::init();

require_once __DIR__ . '/class-letterrip-health.php';
LetterRip_Health::init();
