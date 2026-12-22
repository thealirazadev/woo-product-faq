<?php
/**
 * Tests for WPFAQ_Frontend and the shared accordion renderer.
 *
 * @package Woo_Product_FAQ
 */

/**
 * Covers where the accordion renders and when its assets load.
 */
class WPFAQ_Frontend_Test extends WC_Unit_Test_Case {

	/**
	 * Frontend component under test.
	 *
	 * @var WPFAQ_Frontend
	 */
	private $frontend;

	/**
	 * Product post ID used across tests.
	 *
	 * @var int
	 */
	private $product_id;

	/**
	 * Creates a product and starts each test with no accordion assets queued.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$this->frontend = new WPFAQ_Frontend();
		$product        = new WC_Product_Simple();
		$product->set_name( 'Test Product' );
		$this->product_id = $product->save();

		$this->dequeue_assets();
	}

	/**
	 * Leaves no accordion assets queued for the next test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		$this->dequeue_assets();
		unset( $GLOBALS['post'] );
		parent::tearDown();
	}

	/**
	 * Removes the accordion assets from the queues.
	 *
	 * @return void
	 */
	private function dequeue_assets() {
		wp_dequeue_style( 'wpfaq-frontend' );
		wp_dequeue_script( 'wpfaq-frontend' );
	}

	/**
	 * Saves one FAQ on the test product.
	 *
	 * @param string $location Display location to save.
	 * @return void
	 */
	private function save_faq( $location ) {
		update_post_meta(
			$this->product_id,
			'_wpfaq_faqs',
			array(
				array(
					'question' => 'Is it waterproof?',
					'answer'   => 'Up to 30 metres.',
				),
			)
		);
		update_post_meta( $this->product_id, '_wpfaq_display_location', $location );
	}

	/**
	 * Asserts whether the accordion stylesheet and script are queued.
	 *
	 * @param bool $expected Whether both should be enqueued.
	 * @return void
	 */
	private function assertAssetsEnqueued( $expected ) {
		$this->assertSame( $expected, wp_style_is( 'wpfaq-frontend', 'enqueued' ) );
		$this->assertSame( $expected, wp_script_is( 'wpfaq-frontend', 'enqueued' ) );
	}

	/**
	 * A product page with FAQs loads the assets during wp_enqueue_scripts, so the stylesheet is in the head.
	 *
	 * @return void
	 */
	public function test_product_page_with_faqs_enqueues_assets_early() {
		$this->save_faq( 'tab' );
		$this->go_to( get_permalink( $this->product_id ) );

		$this->frontend->enqueue_assets();

		$this->assertAssetsEnqueued( true );
	}

	/**
	 * A product page without FAQs loads neither file.
	 *
	 * @return void
	 */
	public function test_product_page_without_faqs_loads_no_assets() {
		$this->go_to( get_permalink( $this->product_id ) );

		$this->frontend->enqueue_assets();

		$this->assertAssetsEnqueued( false );
		$this->assertTrue( wp_script_is( 'wpfaq-frontend', 'registered' ) );
	}

	/**
	 * A product rendered on an ordinary page, as the [product_page] shortcode and the Single Product
	 * block do, still gets its after-summary accordion and the assets it needs.
	 *
	 * @return void
	 */
	public function test_after_summary_accordion_renders_outside_the_product_page() {
		$this->save_faq( 'after_summary' );
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( get_permalink( $page_id ) );
		$this->assertFalse( is_product() );

		$this->frontend->enqueue_assets();
		$this->assertAssetsEnqueued( false );

		$GLOBALS['post'] = get_post( $this->product_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the shortcode sets up the product as the loop post.

		ob_start();
		$this->frontend->render_after_summary();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'class="wpfaq-accordion"', $html );
		$this->assertStringContainsString( 'Is it waterproof?', $html );
		$this->assertStringContainsString( 'wpfaq-panel-' . $this->product_id . '-0', $html );
		$this->assertAssetsEnqueued( true );
	}

	/**
	 * The FAQ tab enqueues the assets when it renders, wherever that happens.
	 *
	 * @return void
	 */
	public function test_faq_tab_enqueues_assets_when_rendered() {
		$this->save_faq( 'tab' );
		$GLOBALS['post'] = get_post( $this->product_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the tab callback reads the loop post.

		ob_start();
		( new WPFAQ_Tabs() )->render_faq_tab();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'class="wpfaq-accordion"', $html );
		$this->assertStringNotContainsString( 'wpfaq-accordion__title', $html );
		$this->assertAssetsEnqueued( true );
	}

	/**
	 * With the location set to the tab, nothing renders after the summary.
	 *
	 * @return void
	 */
	public function test_after_summary_renders_nothing_when_location_is_tab() {
		$this->save_faq( 'tab' );
		$GLOBALS['post'] = get_post( $this->product_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the hook reads the loop post.

		ob_start();
		$this->frontend->render_after_summary();
		$html = ob_get_clean();

		$this->assertSame( '', $html );
		$this->assertAssetsEnqueued( false );
	}

	/**
	 * Rendering the same product's accordion twice on one page keeps every element id unique,
	 * so each button controls its own panel.
	 *
	 * @return void
	 */
	public function test_second_accordion_for_the_same_product_gets_unique_ids() {
		$this->save_faq( 'after_summary' );

		ob_start();
		wpfaq_render_faq_accordion( $this->product_id, true );
		wpfaq_render_faq_accordion( $this->product_id, true );
		$html = ob_get_clean();

		preg_match_all( '/\sid="([^"]+)"/', $html, $ids );
		preg_match_all( '/aria-controls="([^"]+)"/', $html, $controls );

		$this->assertCount( 4, $ids[1] );
		$this->assertSame( $ids[1], array_unique( $ids[1] ) );
		$this->assertCount( 2, array_unique( $controls[1] ) );
		$this->assertStringContainsString( 'id="wpfaq-panel-' . $this->product_id . '-0"', $html );

		foreach ( $controls[1] as $panel_id ) {
			$this->assertStringContainsString( 'id="' . $panel_id . '"', $html );
		}
	}

	/**
	 * The shared renderer prints nothing and loads nothing for a product without FAQs.
	 *
	 * @return void
	 */
	public function test_renderer_skips_products_without_faqs() {
		ob_start();
		$rendered = wpfaq_render_faq_accordion( $this->product_id, true );
		$html     = ob_get_clean();

		$this->assertFalse( $rendered );
		$this->assertSame( '', $html );
		$this->assertAssetsEnqueued( false );
	}
}
