<?php
/**
 * Newsletter admin: the LetterRip menu, its tabs, the admin-post
 * routes for every button, and the subscribers CSV export. Each route runs a
 * LetterRip_Actions::do_* method and redirects with its notification.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Admin {

	const PAGE        = 'letterrip';
	const LEGACY_PAGE = 'ryochess-newsletter';
	const CAP         = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_filter( 'ryochess_admin_submenu_first', array( __CLASS__, 'ryochess_menu_order' ) );
		add_action( 'ryochess_adminbar_after_menu', array( __CLASS__, 'ryochess_toolbar' ) );
		add_filter( 'all_plugins', array( LetterRip_Branding::class, 'plugin_names' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_filter( 'debug_information', array( LetterRip_Branding::class, 'debug_information' ) );
		foreach ( array_keys( LetterRip_Actions::ROUTES ) as $name ) {
			add_action( 'admin_post_letterrip_newsletter_' . $name, array( __CLASS__, 'dispatch' ) );
		}
		add_action( 'admin_post_letterrip_newsletter_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_letterrip_newsletter_export_reports', array( __CLASS__, 'export_reports' ) );
		add_action( 'admin_page_access_denied', array( __CLASS__, 'redirect_legacy_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'bulk' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'toolbar' ), 80 ); // After the + New menu (priority 70) exists.
	}

	/** Place Newsletter before the team administration screens in Ryō Chess. */
	public static function ryochess_menu_order( array $slugs ) {
		$position = array_search( 'ryochess-team-accounts', $slugs, true );
		array_splice( $slugs, false === $position ? count( $slugs ) : $position, 0, array( self::PAGE ) );
		return $slugs;
	}

	/** A Newsletter item in the + New menu of the toolbar. */
	public static function toolbar( $bar ) {
		if ( ! current_user_can( self::CAP ) || self::legacy_menu_active() ) {
			return;
		}
		$issue = is_singular( LetterRip_Editions::TYPE ) ? LetterRip_Editions::issue_id( get_queried_object_id() ) : 0;
		if ( $issue ) {
			$bar->add_node(
				array(
					'id'    => 'letterrip-edit-edition',
					'title' => __( 'Edit edition', 'letterrip' ),
					'href'  => self::url(
						array(
							'tab' => 'newsletters',
							'nl'  => 'edit',
							'id'  => $issue,
						)
					),
				)
			);
		}
		$bar->add_node(
			array(
				'parent' => 'new-content',
				'id'     => 'letterrip-new-newsletter',
				'title'  => __( 'Newsletter', 'letterrip' ),
				'href'   => self::url(
					array(
						'tab' => 'newsletters',
						'nl'  => 'edit',
					)
				),
			)
		);
	}

	/** Ryō Chess builds its toolbar on both public and admin requests. */
	public static function ryochess_toolbar( $bar ) {
		if ( ! LetterRip_Branding::ryochess_active() || self::legacy_menu_active() ) {
			return;
		}

		$can_manage = current_user_can( self::CAP );
		$url        = self::url();
		// A saved Ryō Chess menu can contain either slug, even on the current host.
		foreach ( (array) $bar->get_nodes() as $node ) {
			if ( ( 'ryochess-menu' !== $node->parent && 'ryochess-menu' !== $node->id ) || ! is_string( $node->href ) ) {
				continue;
			}
			parse_str( (string) wp_parse_url( $node->href, PHP_URL_QUERY ), $query );
			if ( ! in_array( $query['page'] ?? '', array( self::PAGE, self::LEGACY_PAGE ), true ) ) {
				continue;
			}
			if ( 'ryochess-menu' === $node->id ) {
				$bar->add_node( array( 'id' => $node->id, 'href' => $can_manage ? $url : admin_url( 'admin.php?page=ryochess' ) ) );
			} else {
				$bar->remove_node( $node->id );
			}
		}
		if ( ! $can_manage ) {
			return;
		}
		$bar->add_node(
			array(
				'parent' => 'ryochess-menu',
				'id'     => 'letterrip-ryochess-newsletter',
				'title'  => esc_html( LetterRip_Branding::name() ),
				'href'   => $url,
			)
		);
	}

	/** Preserve read-only admin bookmarks after the bundled screen is retired. */
	public static function redirect_legacy_page() {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET only, read-only destination.
		if ( 'admin.php' !== $pagenow || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || self::LEGACY_PAGE !== ( $_GET['page'] ?? '' ) || ! current_user_can( self::CAP ) || ! LetterRip_Legacy::state() ) {
			return;
		}

		$args = array();
		foreach ( array( 'tab', 'nl', 'sub', 'id', 'template', 'status', 'order', 'orderby', 'paged', 'act', 'tag', 's', 'problem', 'as' ) as $key ) {
			if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) {
				$args[ $key ] = rawurlencode( sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/** The Subscribers list's bulk action posts back to the screen. Run it, then redirect with the notification. */
	public static function bulk() {
		if ( ! isset( $_GET['page'], $_GET['bulk_action'] ) || self::PAGE !== $_GET['page'] || ! is_string( $_GET['bulk_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the bulk nonce is checked inside the handler.
			return;
		}
		$req    = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $req['action'] ) && '-1' !== $req['action'] ? $req['action'] : ( isset( $req['action2'] ) ? $req['action2'] : '' );
		if ( ! is_string( $action ) ) {
			return; // An array value (action[]=x) does nothing.
		}
		$own = array( 'send_confirmation', 'mark_subscribed', 'export_selected', 'merge' );
		if ( ! in_array( $action, $own, true ) && ! isset( LetterRip_Bulk::HANDLERS[ $action ] ) ) {
			return;
		}
		if ( 'export_selected' === $action ) {
			$ids = LetterRip_Bulk::selected( (array) $req );
			if ( $ids ) {
				self::stream_csv( LetterRip_Bulk::csv( LetterRip_Subscribers::by_ids( $ids ) ), 'newsletter-subscribers-selected-' );
			}
			$res = array( null === $ids ? 'forbidden' : 'bulk_none', array() );
		} elseif ( 'merge' === $action ) {
			$ids = LetterRip_Bulk::selected( (array) $req );
			if ( $ids && 2 === count( $ids ) ) {
				wp_safe_redirect( self::url( array( 'tab' => 'subscribers' ) + LetterRip_Merge::screen_args( $ids ) ) );
				exit;
			}
			$res = array( null === $ids ? 'forbidden' : 'merge_pick_two', array() );
		} elseif ( 'mark_subscribed' === $action ) {
			$res = LetterRip_Actions::do_mark_subscribed( (array) $req );
		} elseif ( 'send_confirmation' === $action ) {
			$res = LetterRip_Actions::do_send_confirmation( (array) $req );
		} else {
			$res = LetterRip_Bulk::run( $action, (array) $req );
		}
		list( $code, $counts ) = $res;
		wp_safe_redirect( self::url( array_merge( array( 'tab' => 'subscribers' ), LetterRip_Notices::query( $code, $counts ) ) ) );
		exit;
	}

	/** Send a CSV download and stop. */
	protected static function stream_csv( $csv, $prefix ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $prefix . gmdate( 'Ymd' ) . '.csv"' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, quoted by Rules::csv_line().
		exit;
	}

	/** Keep the old module as the only newsletter UI until its data is migrated. */
	private static function legacy_menu_active() {
		return class_exists( 'Ryochess_Newsletter_Admin' );
	}

	public static function menu() {
		if ( self::legacy_menu_active() ) {
			return;
		}
		$label = LetterRip_Branding::name();
		if ( LetterRip_Branding::ryochess_active() ) {
			add_submenu_page( 'ryochess', $label, $label, self::CAP, self::PAGE, array( __CLASS__, 'render' ) );
			return;
		}
		add_menu_page( $label, $label, self::CAP, self::PAGE, array( __CLASS__, 'render' ), 'dashicons-email-alt' );
	}

	/** Add Newsletters, Subscribers, and Settings links to the plugin's description on the Plugins screen. */
	public static function row_meta( $links, $file ) {
		if ( LETTERRIP_BASENAME !== $file || ! current_user_can( self::CAP ) ) {
			return $links;
		}
		$links[] = '<a href="' . esc_url( self::url( array( 'tab' => 'newsletters' ) ) ) . '">' . esc_html__( 'Newsletters', 'letterrip' ) . '</a>';
		$links[] = '<a href="' . esc_url( self::url( array( 'tab' => 'subscribers' ) ) ) . '">' . esc_html__( 'Subscribers', 'letterrip' ) . '</a>';
		$links[] = '<a href="' . esc_url( self::url( array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Settings', 'letterrip' ) . '</a>';
		return $links;
	}

	public static function tabs() {
		return array(
			'newsletters' => __( 'Newsletters', 'letterrip' ),
			'subscribers' => __( 'Subscribers', 'letterrip' ),
			'fields'      => __( 'Fields', 'letterrip' ),
			'reports'     => __( 'Reports', 'letterrip' ),
			'templates'   => __( 'Templates', 'letterrip' ),
			'import'      => __( 'Import', 'letterrip' ),
			'settings'    => __( 'Settings', 'letterrip' ),
		);
	}

	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/** Run the route's handler, then redirect with its notification. */
	public static function dispatch() {
		$name   = str_replace( 'admin_post_letterrip_newsletter_', '', current_action() );
		$routes = LetterRip_Actions::ROUTES;
		if ( ! isset( $routes[ $name ] ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}
		list( $method, $tab ) = $routes[ $name ];
		$input                = in_array( $name, array( 'save_field', 'delete_field' ), true ) ? $_POST : $_REQUEST;
		$req                  = wp_unslash( $input ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked inside the do_* handler.
		if ( 'do_import_csv' === $method || 'do_import_text' === $method ) {
			$field      = 'do_import_csv' === $method ? 'csv' : 'txt';
			$csv        = '';
			$has_upload = isset( $_FILES[ $field ]['error'] ) && UPLOAD_ERR_NO_FILE !== $_FILES[ $field ]['error'];
			$upload_ok  = false;
			if ( LetterRip_Actions::allowed( $req, $name ) && $has_upload && isset( $_FILES[ $field ]['tmp_name'] ) && UPLOAD_ERR_OK === $_FILES[ $field ]['error'] ) {
				// PHP supplies this temporary path. Pass it through unchanged to verify its upload origin.
				$tmp_name = is_string( $_FILES[ $field ]['tmp_name'] ) ? $_FILES[ $field ]['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$size     = is_uploaded_file( $tmp_name ) ? filesize( $tmp_name ) : false;
				if ( false !== $size && $size <= 2 * MB_IN_BYTES ) {
					$upload_ok = true;
					$csv       = (string) file_get_contents( $tmp_name, false, null, 0, 2 * MB_IN_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the verified local upload.
				}
			}
			if ( LetterRip_Actions::allowed( $req, $name ) && ( ( $has_upload && ! $upload_ok ) || ( 'do_import_csv' === $method && ! $has_upload ) ) ) {
				$res = array( 'import_upload_failed', array(), array() );
			} elseif ( 'do_import_text' === $method ) {
				$res = LetterRip_Actions::do_import_text( (array) $req, ( isset( $req['emails'] ) ? (string) $req['emails'] : '' ) . "\n" . $csv );
			} else {
				$res = LetterRip_Actions::do_import_csv( (array) $req, $csv );
			}
		} else {
			$res = LetterRip_Actions::$method( (array) $req );
		}
		list( $code, $counts, $extra ) = $res;
		$query                         = array_merge( array( 'tab' => isset( $extra['nl'] ) || isset( $extra['continue'] ) ? 'newsletters' : $tab ), $extra, LetterRip_Notices::query( $code, $counts ) );
		wp_safe_redirect( self::url( $query ) );
		exit;
	}

	/** Stream every subscriber as CSV. A refused request goes back with the notification. */
	public static function export() {
		$req = wp_unslash( $_REQUEST ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked next.
		if ( ! LetterRip_Actions::allowed( (array) $req, 'export' ) ) {
			wp_safe_redirect( self::url( array_merge( array( 'tab' => 'subscribers' ), LetterRip_Notices::query( 'forbidden' ) ) ) );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="newsletter-subscribers-' . gmdate( 'Ymd' ) . '.csv"' );
		$definitions = LetterRip_Custom_Fields::definitions();
		echo LetterRip_Bulk::csv_header( $definitions ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV encoder handles quoting.
		$last = 0;
		do {
			$rows = LetterRip_Subscribers::export_batch( $last );
			foreach ( $rows as $row ) {
				echo LetterRip_Bulk::csv_row( $row, $definitions ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV encoding protects spreadsheet content.
				$last = (int) $row['id'];
			}
		} while ( count( $rows ) === 250 );
		exit;
	}

	/** Stream every report row as CSV. A refused request goes back with the notification. */
	public static function export_reports() {
		$req = wp_unslash( $_REQUEST ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked next.
		if ( ! LetterRip_Actions::allowed( (array) $req, 'export_reports' ) ) {
			wp_safe_redirect( self::url( array_merge( array( 'tab' => 'reports' ), LetterRip_Notices::query( 'forbidden' ) ) ) );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="newsletter-reports-' . gmdate( 'Ymd' ) . '.csv"' );
		echo LetterRip_Screen_Tools::report_csv(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV encoding protects spreadsheet content.
		exit;
	}

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Access denied.', 'letterrip' ) );
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'newsletters'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a screen choice, no change is made.
		$tab = isset( self::tabs()[ $tab ] ) ? $tab : 'newsletters';
		echo '<div class="wrap"><header class="letterrip-page-header">';
		// Keep action feedback above the heading and out of admin notice drawers.
		echo LetterRip_Notices::from_request( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.Security.NonceVerification.Recommended -- built and escaped by Notices.
		$nl = isset( $_GET['nl'] ) ? sanitize_key( wp_unslash( $_GET['nl'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a screen choice, no change is made.
		if ( 'newsletters' === $tab && '' === $nl ) {
			echo LetterRip_Missed_Schedules::notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in notice_html().
			echo LetterRip_Weekly::notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in notice_html().
		} elseif ( 'newsletters' === $tab && 'preview' === $nl ) {
			echo LetterRip_Missed_Schedules::notice_html( isset( $_GET['id'] ) ? (int) $_GET['id'] : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in notice_html().
		}
		// Header buttons sit beside the title, as on the Tournaments screens.
		echo '<h1 class="wp-heading-inline">' . esc_html( LetterRip_Branding::name() ) . '</h1>';
		echo '<a href="' . esc_url(
			self::url(
				array(
					'tab' => 'subscribers',
					'sub' => 'add',
				)
			)
		) . '" class="page-title-action">' . esc_html__( 'Add subscriber', 'letterrip' ) . '</a>';
		echo '<a href="' . esc_url(
			self::url(
				array(
					'tab' => 'newsletters',
					'nl'  => 'edit',
				)
			)
		) . '" class="page-title-action">' . esc_html__( 'Add newsletter', 'letterrip' ) . '</a>';
		echo '<hr class="wp-header-end"></header><h2 class="nav-tab-wrapper">';
		foreach ( self::tabs() as $slug => $label ) {
			printf( '<a href="%s" class="nav-tab%s"%s>%s</a>', esc_url( self::url( array( 'tab' => $slug ) ) ), $slug === $tab ? ' nav-tab-active' : '', $slug === $tab ? ' aria-current="page"' : '', esc_html( $label ) );
		}
		echo '</h2>';
		wp_enqueue_script( 'letterrip-confirm', LETTERRIP_URL . 'assets/js/confirm.js', array(), filemtime( LETTERRIP_PATH . 'assets/js/confirm.js' ), true );
		LetterRip_Screens::render( $tab );
		echo '</div>';
	}
}
