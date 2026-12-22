<?php
/**
 * Tests for the FAQ product data tab and panel.
 *
 * @package Woo_Product_FAQ
 */

/**
 * Covers which products the FAQ editor is offered for.
 */
class WPFAQ_Admin_Panel_Test extends WC_Unit_Test_Case {

	/**
	 * Admin component under test.
	 *
	 * @var WPFAQ_Admin
	 */
	private $admin;

	/**
	 * Logs in an administrator and loads WooCommerce's metabox field helpers.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$this->admin = new WPFAQ_Admin();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		if ( ! function_exists( 'woocommerce_wp_select' ) ) {
			require_once WC()->plugin_path() . '/includes/admin/wc-meta-box-functions.php';
		}
	}

	/**
	 * Resets the global post set by a test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $GLOBALS['post'] );
		parent::tearDown();
	}

	/**
	 * WooCommerce's product editor hides every tab that carries show_if_ or hide_if_ classes not
	 * matching the selected product type, so the FAQ tab must carry none to stay available for
	 * grouped, external and extension product types.
	 *
	 * @return void
	 */
	public function test_faq_tab_is_not_limited_to_any_product_type() {
		$tabs = $this->admin->add_product_data_tab( array() );

		$this->assertArrayHasKey( 'wpfaq', $tabs );
		$this->assertSame( 'wpfaq_product_data', $tabs['wpfaq']['target'] );

		foreach ( $tabs['wpfaq']['class'] as $class ) {
			$this->assertDoesNotMatchRegularExpression( '/^(show|hide)_if_/', $class );
		}
	}

	/**
	 * Lists one product of each core type.
	 *
	 * @return array
	 */
	public function product_type_provider() {
		return array(
			'simple'   => array( 'WC_Product_Simple' ),
			'variable' => array( 'WC_Product_Variable' ),
			'grouped'  => array( 'WC_Product_Grouped' ),
			'external' => array( 'WC_Product_External' ),
		);
	}

	/**
	 * The FAQ panel renders its fields for every core product type.
	 *
	 * @dataProvider product_type_provider
	 *
	 * @param string $product_class WooCommerce product class to create.
	 * @return void
	 */
	public function test_faq_panel_renders_for_product_type( $product_class ) {
		$product = new $product_class();
		$product->set_name( 'Panel product' );
		$product_id = $product->save();

		update_post_meta(
			$product_id,
			'_wpfaq_faqs',
			array(
				array(
					'question' => 'Does it ship abroad?',
					'answer'   => 'Yes.',
				),
			)
		);

		$GLOBALS['post'] = get_post( $product_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the panel reads the global post like the product editor does.

		ob_start();
		$this->admin->render_product_data_panel();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'id="wpfaq_product_data"', $html );
		$this->assertStringContainsString( 'name="wpfaq_faqs_nonce"', $html );
		$this->assertStringContainsString( 'Does it ship abroad?', $html );
	}

	/**
	 * Both repeaters tell the editor script the row limit the save handler enforces, and carry
	 * the note it shows once that limit is reached, so rows are never dropped without warning.
	 *
	 * @return void
	 */
	public function test_repeaters_expose_the_row_limit() {
		$product = new WC_Product_Simple();
		$product->set_name( 'Limit product' );
		$product_id = $product->save();

		$GLOBALS['post'] = get_post( $product_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the panel reads the global post like the product editor does.

		ob_start();
		$this->admin->render_product_data_panel();
		$html = ob_get_clean();

		$this->assertSame( 2, substr_count( $html, 'data-wpfaq-max="' . WPFAQ_MAX_ROWS . '"' ) );
		$this->assertSame( 2, substr_count( $html, 'class="description wpfaq-limit-note" role="status" hidden' ) );
		$this->assertStringContainsString( 'a product holds at most ' . WPFAQ_MAX_ROWS . '.', $html );
	}
}
