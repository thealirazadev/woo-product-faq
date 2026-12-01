<?php
/**
 * Tests for wpfaq_get_faqs().
 *
 * @package Woo_Product_FAQ
 */

/**
 * Covers shape and default-value behavior of the FAQ data helper.
 */
class WPFAQ_Get_Faqs_Test extends WC_Unit_Test_Case {

	/**
	 * Product post ID used across tests.
	 *
	 * @var int
	 */
	private $product_id;

	/**
	 * Creates a product for each test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$product = new WC_Product_Simple();
		$product->set_name( 'Test Product' );
		$this->product_id = $product->save();
	}

	/**
	 * Stores a meta value without running the plugin's sanitizer.
	 *
	 * Writes through update_post_meta() are sanitized, so malformed values can only exist when
	 * they were stored before the meta keys were registered or written straight to the database.
	 * The readers must still cope with those, which is what these tests cover.
	 *
	 * @param string $meta_key Meta key.
	 * @param mixed  $value    Value to store as-is.
	 * @return void
	 */
	private function store_raw_meta( $meta_key, $value ) {
		remove_all_filters( "sanitize_post_meta_{$meta_key}_for_product" );
		update_post_meta( $this->product_id, $meta_key, $value );
	}

	/**
	 * A product with no saved meta returns an empty array.
	 *
	 * @return void
	 */
	public function test_returns_empty_array_when_no_meta_saved() {
		$this->assertSame( array(), wpfaq_get_faqs( $this->product_id ) );
	}

	/**
	 * Saved rows are returned in stored order with their original shape.
	 *
	 * @return void
	 */
	public function test_returns_saved_rows_in_order() {
		$rows = array(
			array(
				'question' => 'First question?',
				'answer'   => 'First answer.',
			),
			array(
				'question' => 'Second question?',
				'answer'   => 'Second answer.',
			),
		);

		update_post_meta( $this->product_id, '_wpfaq_faqs', $rows );

		$this->assertSame( $rows, wpfaq_get_faqs( $this->product_id ) );
	}

	/**
	 * A non-array meta value is treated as no FAQs.
	 *
	 * @return void
	 */
	public function test_returns_empty_array_when_meta_is_malformed() {
		$this->store_raw_meta( '_wpfaq_faqs', 'not-an-array' );

		$this->assertSame( array(), wpfaq_get_faqs( $this->product_id ) );
	}

	/**
	 * Rows missing a question or answer key are dropped.
	 *
	 * @return void
	 */
	public function test_drops_rows_missing_expected_keys() {
		$this->store_raw_meta(
			'_wpfaq_faqs',
			array(
				array( 'question' => 'Only a question?' ),
				array(
					'question' => 'Kept question?',
					'answer'   => 'Kept answer.',
				),
				'not-an-array-row',
			)
		);

		$this->assertSame(
			array(
				array(
					'question' => 'Kept question?',
					'answer'   => 'Kept answer.',
				),
			),
			wpfaq_get_faqs( $this->product_id )
		);
	}

	/**
	 * Rows with a blank question are skipped, since they would render as an unlabeled button.
	 *
	 * @return void
	 */
	public function test_skips_rows_with_a_blank_question() {
		update_post_meta(
			$this->product_id,
			'_wpfaq_faqs',
			array(
				array(
					'question' => '',
					'answer'   => 'An answer with no question.',
				),
				array(
					'question' => '   ',
					'answer'   => 'Whitespace question.',
				),
				array(
					'question' => 'Kept question?',
					'answer'   => 'Kept answer.',
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'question' => 'Kept question?',
					'answer'   => 'Kept answer.',
				),
			),
			wpfaq_get_faqs( $this->product_id )
		);
	}

	/**
	 * A zero or invalid product id returns an empty array without a lookup.
	 *
	 * @return void
	 */
	public function test_returns_empty_array_for_invalid_product_id() {
		$this->assertSame( array(), wpfaq_get_faqs( 0 ) );
	}

	/**
	 * A product with no saved display location defaults to 'tab'.
	 *
	 * @return void
	 */
	public function test_display_location_defaults_to_tab() {
		$this->assertSame( 'tab', wpfaq_get_display_location( $this->product_id ) );
	}

	/**
	 * A saved 'after_summary' value is returned as-is.
	 *
	 * @return void
	 */
	public function test_display_location_returns_after_summary_when_saved() {
		update_post_meta( $this->product_id, '_wpfaq_display_location', 'after_summary' );

		$this->assertSame( 'after_summary', wpfaq_get_display_location( $this->product_id ) );
	}

	/**
	 * An invalid stored value falls back to 'tab'.
	 *
	 * @return void
	 */
	public function test_display_location_falls_back_to_tab_for_invalid_value() {
		$this->store_raw_meta( '_wpfaq_display_location', 'not-a-real-location' );

		$this->assertSame( 'tab', wpfaq_get_display_location( $this->product_id ) );
	}

	/**
	 * A zero or invalid product id defaults to 'tab'.
	 *
	 * @return void
	 */
	public function test_display_location_defaults_to_tab_for_invalid_product_id() {
		$this->assertSame( 'tab', wpfaq_get_display_location( 0 ) );
	}

	/**
	 * A product with no saved custom tabs returns an empty array.
	 *
	 * @return void
	 */
	public function test_get_custom_tabs_returns_empty_array_when_no_meta_saved() {
		$this->assertSame( array(), wpfaq_get_custom_tabs( $this->product_id ) );
	}

	/**
	 * Saved custom tabs are returned in stored order with their original shape.
	 *
	 * @return void
	 */
	public function test_get_custom_tabs_returns_saved_rows_in_order() {
		$tabs = array(
			array(
				'title'   => 'Shipping',
				'content' => 'Ships in 3 days.',
			),
			array(
				'title'   => 'Returns',
				'content' => '30-day returns.',
			),
		);

		update_post_meta( $this->product_id, '_wpfaq_custom_tabs', $tabs );

		$this->assertSame( $tabs, wpfaq_get_custom_tabs( $this->product_id ) );
	}

	/**
	 * Rows missing a title or content key are dropped.
	 *
	 * @return void
	 */
	public function test_get_custom_tabs_drops_rows_missing_expected_keys() {
		$this->store_raw_meta(
			'_wpfaq_custom_tabs',
			array(
				array( 'title' => 'Only a title' ),
				array(
					'title'   => 'Kept tab',
					'content' => 'Kept content.',
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'title'   => 'Kept tab',
					'content' => 'Kept content.',
				),
			),
			wpfaq_get_custom_tabs( $this->product_id )
		);
	}

	/**
	 * A non-array custom tabs meta value is treated as no tabs.
	 *
	 * @return void
	 */
	public function test_get_custom_tabs_returns_empty_array_when_meta_is_malformed() {
		$this->store_raw_meta( '_wpfaq_custom_tabs', 'not-an-array' );

		$this->assertSame( array(), wpfaq_get_custom_tabs( $this->product_id ) );
	}

	/**
	 * A zero or invalid product id returns no custom tabs.
	 *
	 * @return void
	 */
	public function test_get_custom_tabs_returns_empty_array_for_invalid_product_id() {
		$this->assertSame( array(), wpfaq_get_custom_tabs( 0 ) );
	}
}
