<?php
/**
 * Single product page frontend integration.
 *
 * @package Woo_Product_FAQ
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues frontend assets and renders the FAQ accordion on product pages.
 */
final class WPFAQ_Frontend {

	/**
	 * Whether hooks have been registered.
	 *
	 * @var bool
	 */
	private $hooks_registered = false;

	/**
	 * Registers frontend hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		if ( $this->hooks_registered ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'woocommerce_after_single_product_summary', array( $this, 'render_after_summary' ), 15 );
		$this->hooks_registered = true;
	}

	/**
	 * Registers the accordion assets and enqueues them on a product page that has FAQs.
	 *
	 * Product pages without FAQs load nothing. Any other page that ends up rendering an
	 * accordion enqueues the assets at render time instead.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		wpfaq_register_frontend_assets();

		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		$wpfaq_product_id = get_queried_object_id();

		if ( ! $wpfaq_product_id || empty( wpfaq_get_faqs( $wpfaq_product_id ) ) ) {
			return;
		}

		wpfaq_enqueue_frontend_assets();
	}

	/**
	 * Renders the FAQ accordion after the product summary.
	 *
	 * WooCommerce fires this hook wherever it renders a full single product, which includes
	 * the [product_page] shortcode and the Single Product block on ordinary pages, so the
	 * current product comes from the loop rather than from is_product().
	 *
	 * @return void
	 */
	public function render_after_summary() {
		$wpfaq_product_id = get_the_ID();

		if ( ! $wpfaq_product_id ) {
			wpfaq_log( 'The FAQ accordion could not resolve a product id after the summary.' );
			return;
		}

		if ( 'after_summary' !== wpfaq_get_display_location( $wpfaq_product_id ) ) {
			return;
		}

		wpfaq_render_faq_accordion( $wpfaq_product_id, true );
	}
}
