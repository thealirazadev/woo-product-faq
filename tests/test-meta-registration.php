<?php
/**
 * Tests for the registered product meta keys.
 *
 * @package Woo_Product_FAQ
 */

/**
 * Covers sanitizing and write permissions for writes that bypass the product editor:
 * update_post_meta(), WC_Data::update_meta_data() (used by WooCommerce's REST API and CSV
 * importer), the WooCommerce REST API and the core REST API.
 */
class WPFAQ_Meta_Registration_Test extends WC_Unit_Test_Case {

	/**
	 * Product post ID used across tests.
	 *
	 * @var int
	 */
	private $product_id;

	/**
	 * Registers the meta keys, creates a product and signs in an administrator.
	 *
	 * The WordPress test case unregisters every meta key after each test, so the keys the
	 * plugin registered on init are put back here.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		wpfaq_register_meta();

		$product = new WC_Product_Simple();
		$product->set_name( 'Test Product' );
		$product->set_status( 'publish' );
		$this->product_id = $product->save();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Builds a list of FAQ rows.
	 *
	 * @param int $count Number of rows.
	 * @return array
	 */
	private function faq_rows( $count ) {
		$rows = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$rows[] = array(
				'question' => 'Question ' . $i,
				'answer'   => 'Answer ' . $i,
			);
		}

		return $rows;
	}

	/**
	 * All three keys are registered for products, each with a sanitizer.
	 *
	 * @return void
	 */
	public function test_meta_keys_are_registered_for_products() {
		$registered = get_registered_meta_keys( 'post', 'product' );

		foreach ( array( '_wpfaq_faqs', '_wpfaq_custom_tabs', '_wpfaq_display_location' ) as $meta_key ) {
			$this->assertArrayHasKey( $meta_key, $registered );
			$this->assertTrue( $registered[ $meta_key ]['single'] );
			$this->assertNotEmpty( $registered[ $meta_key ]['sanitize_callback'] );
		}
	}

	/**
	 * A direct update_post_meta() call is sanitized like an editor save.
	 *
	 * @return void
	 */
	public function test_update_post_meta_sanitizes_faqs() {
		update_post_meta(
			$this->product_id,
			'_wpfaq_faqs',
			array(
				7 => array(
					'question' => 'Is it <b>safe</b>?<script>alert(1)</script>',
					'answer'   => '<p>Yes.</p><script>alert(document.cookie)</script><img src=x onerror=alert(1)>',
					'extra'    => 'dropped',
				),
				'not-a-row',
				array(
					'question' => '   ',
					'answer'   => '<p></p>',
				),
				array(
					'question' => array( 'nested' ),
					'answer'   => 'Answer kept without a question.',
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'question' => 'Is it safe?',
					'answer'   => '<p>Yes.</p><img src="x">',
				),
				array(
					'question' => '',
					'answer'   => 'Answer kept without a question.',
				),
			),
			get_post_meta( $this->product_id, '_wpfaq_faqs', true )
		);
	}

	/**
	 * The row cap applies to direct writes, not only to editor saves.
	 *
	 * @return void
	 */
	public function test_update_post_meta_caps_faq_rows() {
		update_post_meta( $this->product_id, '_wpfaq_faqs', $this->faq_rows( WPFAQ_MAX_ROWS + 25 ) );

		$saved = get_post_meta( $this->product_id, '_wpfaq_faqs', true );

		$this->assertCount( WPFAQ_MAX_ROWS, $saved );
		$this->assertSame( 'Question 0', $saved[0]['question'] );
		$this->assertSame( 'Question ' . ( WPFAQ_MAX_ROWS - 1 ), $saved[ WPFAQ_MAX_ROWS - 1 ]['question'] );
	}

	/**
	 * A value that is not a list is stored as an empty list.
	 *
	 * @return void
	 */
	public function test_update_post_meta_replaces_a_non_list_with_an_empty_list() {
		update_post_meta( $this->product_id, '_wpfaq_faqs', '<script>alert(1)</script>' );

		$this->assertSame( array(), get_post_meta( $this->product_id, '_wpfaq_faqs', true ) );
	}

	/**
	 * Custom tabs written directly are sanitized, incomplete tabs dropped and the list capped.
	 *
	 * @return void
	 */
	public function test_update_post_meta_sanitizes_custom_tabs() {
		$tabs = array(
			array(
				'title'   => 'Care <i>guide</i>',
				'content' => '<h3>Washing</h3><style>body{display:none}</style><p onclick="steal()">Cold only.</p>',
			),
			array(
				'title'   => 'No content',
				'content' => '<p> </p>',
			),
			array(
				'title'   => '',
				'content' => 'No title.',
			),
		);

		for ( $i = 0; $i < WPFAQ_MAX_ROWS; $i++ ) {
			$tabs[] = array(
				'title'   => 'Tab ' . $i,
				'content' => 'Content ' . $i,
			);
		}

		add_post_meta( $this->product_id, '_wpfaq_custom_tabs', $tabs, true );

		$saved = get_post_meta( $this->product_id, '_wpfaq_custom_tabs', true );

		$this->assertCount( WPFAQ_MAX_ROWS, $saved );
		$this->assertSame(
			array(
				'title'   => 'Care guide',
				'content' => '<h3>Washing</h3><p>Cold only.</p>',
			),
			$saved[0]
		);
		$this->assertSame( 'Tab 0', $saved[1]['title'] );
	}

	/**
	 * An unknown display location is stored as the default.
	 *
	 * @return void
	 */
	public function test_update_post_meta_normalizes_display_location() {
		update_post_meta( $this->product_id, '_wpfaq_display_location', 'sidebar' );
		$this->assertSame( 'tab', get_post_meta( $this->product_id, '_wpfaq_display_location', true ) );

		update_post_meta( $this->product_id, '_wpfaq_display_location', 'after_summary' );
		$this->assertSame( 'after_summary', get_post_meta( $this->product_id, '_wpfaq_display_location', true ) );
	}

	/**
	 * WC_Data::update_meta_data(), which the WooCommerce REST API and CSV importer use, is sanitized.
	 *
	 * @return void
	 */
	public function test_woocommerce_meta_data_writes_are_sanitized() {
		$product = wc_get_product( $this->product_id );
		$product->update_meta_data(
			'_wpfaq_faqs',
			array(
				array(
					'question' => 'Imported?',
					'answer'   => 'Yes<script>alert(1)</script>',
				),
			)
		);
		$product->update_meta_data( '_wpfaq_display_location', 'nowhere' );
		$product->save();

		$this->assertSame(
			array(
				array(
					'question' => 'Imported?',
					'answer'   => 'Yes',
				),
			),
			get_post_meta( $this->product_id, '_wpfaq_faqs', true )
		);
		$this->assertSame( 'tab', get_post_meta( $this->product_id, '_wpfaq_display_location', true ) );

		// The second save updates the existing meta row rather than adding one.
		$product = wc_get_product( $this->product_id );
		$product->update_meta_data( '_wpfaq_faqs', $this->faq_rows( WPFAQ_MAX_ROWS + 1 ) );
		$product->save();

		$this->assertCount( WPFAQ_MAX_ROWS, get_post_meta( $this->product_id, '_wpfaq_faqs', true ) );
	}

	/**
	 * Product meta sent to the WooCommerce REST API is sanitized.
	 *
	 * @return void
	 */
	public function test_woocommerce_rest_api_meta_data_is_sanitized() {
		$request = new WP_REST_Request( 'PUT', '/wc/v3/products/' . $this->product_id );
		$request->set_body_params(
			array(
				'meta_data' => array(
					array(
						'key'   => '_wpfaq_faqs',
						'value' => array(
							array(
								'question' => 'Via the API?',
								'answer'   => '<a href="javascript:alert(1)">Yes</a>',
							),
						),
					),
				),
			)
		);

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'question' => 'Via the API?',
					'answer'   => '<a href="alert(1)">Yes</a>',
				),
			),
			get_post_meta( $this->product_id, '_wpfaq_faqs', true )
		);
	}

	/**
	 * The core REST API accepts and sanitizes the keys for a user who can edit the product.
	 *
	 * @return void
	 */
	public function test_core_rest_api_writes_are_sanitized() {
		$request = new WP_REST_Request( 'POST', '/wp/v2/product/' . $this->product_id );
		$request->set_body_params(
			array(
				'meta' => array(
					'_wpfaq_faqs'             => array(
						array(
							'question' => 'From REST?',
							'answer'   => 'Yes<script>alert(1)</script>',
						),
					),
					'_wpfaq_display_location' => 'after_summary',
				),
			)
		);

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'question' => 'From REST?',
					'answer'   => 'Yes',
				),
			),
			get_post_meta( $this->product_id, '_wpfaq_faqs', true )
		);
		$this->assertSame( 'after_summary', get_post_meta( $this->product_id, '_wpfaq_display_location', true ) );
	}

	/**
	 * The core REST API rejects values that do not match the schema instead of storing them.
	 *
	 * @return void
	 */
	public function test_core_rest_api_rejects_values_outside_the_schema() {
		$invalid_values = array(
			array( '_wpfaq_faqs' => $this->faq_rows( WPFAQ_MAX_ROWS + 1 ) ),
			array( '_wpfaq_faqs' => array( array( 'question' => array( 'nested' ) ) ) ),
			array( '_wpfaq_display_location' => 'sidebar' ),
		);

		foreach ( $invalid_values as $meta ) {
			$request = new WP_REST_Request( 'POST', '/wp/v2/product/' . $this->product_id );
			$request->set_body_params( array( 'meta' => $meta ) );

			$response = rest_get_server()->dispatch( $request );

			$this->assertSame( 400, $response->get_status(), wp_json_encode( $meta ) );
		}

		$this->assertSame( '', get_post_meta( $this->product_id, '_wpfaq_faqs', true ) );
		$this->assertSame( '', get_post_meta( $this->product_id, '_wpfaq_display_location', true ) );
	}

	/**
	 * Writing the keys requires permission to edit that product.
	 *
	 * @return void
	 */
	public function test_meta_writes_require_permission_to_edit_the_product() {
		$this->assertTrue( current_user_can( 'edit_post_meta', $this->product_id, '_wpfaq_faqs' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );

		foreach ( array( '_wpfaq_faqs', '_wpfaq_custom_tabs', '_wpfaq_display_location' ) as $meta_key ) {
			$this->assertFalse( current_user_can( 'edit_post_meta', $this->product_id, $meta_key ), $meta_key );
		}
	}

	/**
	 * Values sanitize the same way twice, so the editor's own pass followed by the registered
	 * sanitizer stores exactly what the editor computed.
	 *
	 * @return void
	 */
	public function test_sanitizers_are_idempotent() {
		$faqs = wpfaq_sanitize_faqs(
			array(
				array(
					'question' => 'A & B <em>?</em>',
					'answer'   => "<p>Line one\nline two</p><ul><li>Item</li></ul>",
				),
			)
		);
		$tabs = wpfaq_sanitize_custom_tabs(
			array(
				array(
					'title'   => 'Sizes > 10',
					'content' => '<table><tr><td>S</td></tr></table>',
				),
			)
		);

		$this->assertSame( $faqs, wpfaq_sanitize_faqs( $faqs ) );
		$this->assertSame( $tabs, wpfaq_sanitize_custom_tabs( $tabs ) );
	}
}
