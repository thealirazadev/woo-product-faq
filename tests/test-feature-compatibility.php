<?php
/**
 * Tests for the WooCommerce feature compatibility declarations.
 *
 * @package Woo_Product_FAQ
 */

use Automattic\WooCommerce\Internal\Features\FeaturesController;
use Automattic\WooCommerce\Utilities\FeaturesUtil;

/**
 * Covers the before_woocommerce_init declarations made by the main plugin file.
 */
class WPFAQ_Feature_Compatibility_Test extends WC_Unit_Test_Case {

	/**
	 * Plugin id WooCommerce resolves the main plugin file to.
	 *
	 * @var string
	 */
	const PLUGIN_ID = 'woo-product-faq/woo-product-faq.php';

	/**
	 * Callbacks attached to before_woocommerce_init before the test replaced them.
	 *
	 * @var WP_Hook|null
	 */
	private $saved_hook = null;

	/**
	 * Makes WordPress list the plugin under its real directory name.
	 *
	 * The test suite loads the plugin from the checkout rather than from wp-content/plugins, so
	 * get_plugins() would not know it and WooCommerce could not map the plugin file to an id.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! class_exists( FeaturesUtil::class ) ) {
			$this->markTestSkipped( 'This WooCommerce version has no feature compatibility API.' );
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins                    = get_plugins();
		$plugins[ self::PLUGIN_ID ] = array(
			'Name'    => 'WooCommerce Product FAQ',
			'Version' => WPFAQ_VERSION,
		);
		wp_cache_set( 'plugins', array( '' => $plugins ), 'plugins' );
	}

	/**
	 * Restores before_woocommerce_init and the plugin cache.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		global $wp_filter;

		if ( null !== $this->saved_hook ) {
			$wp_filter['before_woocommerce_init'] = $this->saved_hook; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring the hook the test swapped out.
			$this->saved_hook                     = null;
		}

		wp_cache_delete( 'plugins', 'plugins' );
		parent::tearDown();
	}

	/**
	 * Runs only this plugin's declaration callback inside before_woocommerce_init.
	 *
	 * Firing the real hook again would re-run WooCommerce's own callbacks, so the other
	 * callbacks are set aside for the duration of the call.
	 *
	 * @return void
	 */
	private function declare_inside_before_woocommerce_init() {
		global $wp_filter;

		$this->saved_hook = isset( $wp_filter['before_woocommerce_init'] ) ? $wp_filter['before_woocommerce_init'] : null;
		remove_all_actions( 'before_woocommerce_init' );
		add_action( 'before_woocommerce_init', 'wpfaq_declare_woocommerce_feature_compatibility' );

		do_action( 'before_woocommerce_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- firing WooCommerce's hook on purpose.
	}

	/**
	 * The declaration is attached to the hook WooCommerce requires.
	 *
	 * @return void
	 */
	public function test_declaration_runs_on_before_woocommerce_init() {
		$this->assertSame( 10, has_action( 'before_woocommerce_init', 'wpfaq_declare_woocommerce_feature_compatibility' ) );
	}

	/**
	 * The plugin is compatible with HPOS and the cart and checkout blocks, but not the product block editor.
	 *
	 * @return void
	 */
	public function test_feature_stances() {
		$this->assertSame(
			array(
				'custom_order_tables'  => true,
				'cart_checkout_blocks' => true,
				'product_block_editor' => false,
			),
			wpfaq_get_woocommerce_feature_compatibility()
		);
	}

	/**
	 * WooCommerce defaults plugins that stay silent to incompatible with HPOS; after the declaration
	 * it reports this plugin as compatible.
	 *
	 * @return void
	 */
	public function test_woocommerce_records_the_plugin_as_hpos_compatible() {
		$this->declare_inside_before_woocommerce_init();

		$plugins = wc_get_container()->get( FeaturesController::class )->get_compatible_plugins_for_feature( 'custom_order_tables' );

		$this->assertContains( self::PLUGIN_ID, $plugins['compatible'] );
		$this->assertNotContains( self::PLUGIN_ID, $plugins['incompatible'] );
	}

	/**
	 * The plugin is recorded as compatible with the cart and checkout blocks.
	 *
	 * @return void
	 */
	public function test_woocommerce_records_the_plugin_as_cart_checkout_blocks_compatible() {
		$this->declare_inside_before_woocommerce_init();

		$plugins = wc_get_container()->get( FeaturesController::class )->get_compatible_plugins_for_feature( 'cart_checkout_blocks' );

		$this->assertContains( self::PLUGIN_ID, $plugins['compatible'] );
	}

	/**
	 * Declaring outside before_woocommerce_init is rejected by WooCommerce, which is why the
	 * declaration is a hook callback rather than code that runs when the file loads.
	 *
	 * @return void
	 */
	public function test_declaring_outside_the_hook_is_rejected() {
		$this->setExpectedIncorrectUsage( 'FeaturesController::declare_compatibility' );

		$this->assertFalse( FeaturesUtil::declare_compatibility( 'custom_order_tables', WPFAQ_PLUGIN_FILE, true ) );
	}
}
