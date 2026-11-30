<?php
/**
 * Tests for uninstall.php meta cleanup.
 *
 * @package Woo_Product_FAQ
 */

/**
 * Covers removal of plugin post meta from all products on uninstall.
 */
class WPFAQ_Uninstall_Test extends WP_UnitTestCase {

	/**
	 * Seeds two products with all three plugin meta keys, runs the
	 * uninstall routine, and asserts every key is gone from both.
	 *
	 * @return void
	 */
	public function test_uninstall_removes_plugin_meta_from_all_products() {
		$wpfaq_product_ids = array(
			$this->create_product_with_plugin_meta(),
			$this->create_product_with_plugin_meta(),
		);

		$this->run_uninstall();

		foreach ( $wpfaq_product_ids as $wpfaq_product_id ) {
			$this->assertPluginMetaRemoved( $wpfaq_product_id );
		}
	}

	/**
	 * On a network, meta stored on sites other than the one the plugin is deleted from is removed too.
	 *
	 * @group ms-required
	 *
	 * @return void
	 */
	public function test_uninstall_removes_plugin_meta_from_every_site_on_a_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Requires multisite; run with WP_MULTISITE=1.' );
		}

		$wpfaq_products = $this->seed_sites( 3 );

		$this->run_uninstall();

		$this->assertNetworkCleaned( $wpfaq_products );
	}

	/**
	 * Sites are fetched in batches; every batch, including a short last one, is cleaned.
	 *
	 * @group ms-required
	 *
	 * @return void
	 */
	public function test_network_cleanup_walks_every_batch() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Requires multisite; run with WP_MULTISITE=1.' );
		}

		$this->run_uninstall();

		$wpfaq_products = $this->seed_sites( 4 );

		wpfaq_uninstall_network( 2 );

		$this->assertNetworkCleaned( $wpfaq_products );
	}

	/**
	 * Creates sites and seeds one product with plugin meta on each, plus one on the main site.
	 *
	 * @param int $wpfaq_site_count Number of extra sites to create.
	 * @return array Map of site id to product id.
	 */
	private function seed_sites( $wpfaq_site_count ) {
		$wpfaq_products = array(
			get_current_blog_id() => $this->create_product_with_plugin_meta(),
		);

		foreach ( self::factory()->blog->create_many( $wpfaq_site_count ) as $wpfaq_site_id ) {
			switch_to_blog( $wpfaq_site_id );
			$wpfaq_products[ $wpfaq_site_id ] = $this->create_product_with_plugin_meta();
			restore_current_blog();
		}

		return $wpfaq_products;
	}

	/**
	 * Asserts the plugin meta is gone from each seeded product on its own site.
	 *
	 * @param array $wpfaq_products Map of site id to product id.
	 * @return void
	 */
	private function assertNetworkCleaned( $wpfaq_products ) {
		foreach ( $wpfaq_products as $wpfaq_site_id => $wpfaq_product_id ) {
			switch_to_blog( $wpfaq_site_id );
			$this->assertPluginMetaRemoved( $wpfaq_product_id );
			restore_current_blog();
		}
	}

	/**
	 * Runs uninstall.php the way WordPress does.
	 *
	 * @return void
	 */
	private function run_uninstall() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'woo-product-faq/woo-product-faq.php' );
		}

		require dirname( __DIR__ ) . '/uninstall.php';
	}

	/**
	 * Creates a product on the current site carrying all three plugin meta keys.
	 *
	 * @return int Product post ID.
	 */
	private function create_product_with_plugin_meta() {
		$wpfaq_product_id = self::factory()->post->create( array( 'post_type' => 'product' ) );

		update_post_meta(
			$wpfaq_product_id,
			'_wpfaq_faqs',
			array(
				array(
					'question' => 'Q?',
					'answer'   => 'A.',
				),
			)
		);
		update_post_meta( $wpfaq_product_id, '_wpfaq_display_location', 'after_summary' );
		update_post_meta(
			$wpfaq_product_id,
			'_wpfaq_custom_tabs',
			array(
				array(
					'title'   => 'T',
					'content' => 'C',
				),
			)
		);

		return $wpfaq_product_id;
	}

	/**
	 * Asserts none of the plugin meta keys remain on a product of the current site.
	 *
	 * @param int $wpfaq_product_id Product post ID.
	 * @return void
	 */
	private function assertPluginMetaRemoved( $wpfaq_product_id ) {
		$this->assertSame( '', get_post_meta( $wpfaq_product_id, '_wpfaq_faqs', true ) );
		$this->assertSame( '', get_post_meta( $wpfaq_product_id, '_wpfaq_display_location', true ) );
		$this->assertSame( '', get_post_meta( $wpfaq_product_id, '_wpfaq_custom_tabs', true ) );
	}
}
