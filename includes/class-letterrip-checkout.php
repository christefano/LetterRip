<?php
/**
 * Newsletter opt-in at WooCommerce checkout, classic and block. The hooks never fire without WooCommerce.
 */
namespace letterrip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterRip_Checkout {

	const FIELD = 'letterrip_checkout_optin';
	const BLOCK = 'letterrip/optin';

	public static function init() {
		add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'box' ) );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'classic' ), 10, 3 );
		add_action( 'woocommerce_init', array( __CLASS__, 'register_block_field' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'block' ) );
	}

	public static function box() {
		if ( LetterRip_Mail_Settings::on( 'checkout_optin' ) ) {
			echo '<p class="form-row letterrip-checkout-optin"><label><input type="checkbox" name="' . esc_attr( self::FIELD ) . '" value="1"> ' . esc_html__( 'Subscribe to the newsletter', 'letterrip' ) . '</label></p>';
		}
	}

	/** Block checkout: an additional field (WooCommerce 8.9 or newer), unchecked by default. */
	public static function register_block_field() {
		if ( LetterRip_Mail_Settings::on( 'checkout_optin' ) && function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			woocommerce_register_additional_checkout_field(
				array(
					'id'       => self::BLOCK,
					'label'    => __( 'Subscribe to the newsletter', 'letterrip' ),
					'location' => 'order',
					'type'     => 'checkbox',
				)
			);
		}
	}

	public static function classic( $order_id, $posted, $order ) {
		if ( ! empty( $_POST[ self::FIELD ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checked the checkout nonce.
			self::signup( $order );
		}
	}

	public static function block( $order ) {
		if ( $order->get_meta( '_wc_other/' . self::BLOCK ) ) {
			self::signup( $order );
		}
	}

	/** Run the usual signup, with confirmation, for the order's address. Returns the notification code, or ''. */
	public static function signup( $order ) {
		if ( ! LetterRip_Mail_Settings::on( 'checkout_optin' ) ) {
			return '';
		}
		$products = array();
		foreach ( $order->get_items() as $item ) {
			$products[] = (int) $item->get_product_id();
		}
		return LetterRip_Signup::process(
			array(
				'email'      => $order->get_billing_email(),
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
				'rn_source'  => 'checkout',
				'rn_tags'    => self::tags_for( LetterRip_Mail_Settings::text( 'checkout_tags' ), $products ),
			),
			sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ),
			false,
			true
		);
	}

	/** Tags for the purchased products. One rule a line: "product:123 = Tag" or "category:slug = Tag". */
	public static function tags_for( $rules, array $products ) {
		$tags = array();
		foreach ( preg_split( '/\R/', (string) $rules ) as $line ) {
			if ( ! preg_match( '/^\s*(product|category)\s*:\s*([^=\s]+)\s*=\s*(.+)$/', $line, $m ) ) {
				continue;
			}
			foreach ( $products as $id ) {
				if ( 'product' === $m[1] ? (int) $m[2] === $id : has_term( $m[2], 'product_cat', $id ) ) {
					$tags[] = trim( $m[3] );
					break;
				}
			}
		}
		return implode( ',', $tags );
	}
}
