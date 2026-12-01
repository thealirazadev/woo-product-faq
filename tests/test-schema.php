<?php
/**
 * Tests for WPFAQ_Schema.
 *
 * @package Woo_Product_FAQ
 */

/**
 * Covers the FAQPage JSON-LD data, its escaping, and where it is printed.
 */
class WPFAQ_Schema_Test extends WC_Unit_Test_Case {

	/**
	 * Schema component under test.
	 *
	 * @var WPFAQ_Schema
	 */
	private $schema;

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

		$this->schema = new WPFAQ_Schema();
		$product      = new WC_Product_Simple();
		$product->set_name( 'Test Product' );
		$this->product_id = $product->save();
	}

	/**
	 * Removes filters added by individual tests.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		remove_all_filters( 'wpfaq_faq_page_schema' );
		parent::tearDown();
	}

	/**
	 * Stores FAQ rows directly, the way the REST API or an import could.
	 *
	 * @param array $faqs Rows of question and answer.
	 * @return void
	 */
	private function set_faqs( $faqs ) {
		update_post_meta( $this->product_id, '_wpfaq_faqs', wp_slash( $faqs ) );
	}

	/**
	 * Runs the wp_footer callback and returns what it printed.
	 *
	 * @return string
	 */
	private function capture_footer_output() {
		ob_start();
		$this->schema->print_faq_page_schema();
		return (string) ob_get_clean();
	}

	/**
	 * Pulls the JSON out of the printed script element and decodes it.
	 *
	 * @param string $html Printed markup.
	 * @return array Decoded data.
	 */
	private function decode_printed_json( $html ) {
		$this->assertSame( 1, preg_match( '@^<script type="application/ld\+json" class="wpfaq-schema">(.*)</script>$@s', trim( $html ), $matches ) );

		$data = json_decode( $matches[1], true );

		$this->assertIsArray( $data );

		return $data;
	}

	/**
	 * A product with FAQs produces one Question per FAQ in stored order.
	 *
	 * @return void
	 */
	public function test_faq_page_data_lists_questions_in_order() {
		$this->set_faqs(
			array(
				array(
					'question' => 'Is it waterproof?',
					'answer'   => 'Yes, to <strong>50 m</strong>.',
				),
				array(
					'question' => 'Does it ship abroad?',
					'answer'   => 'To the EU and the UK.',
				),
			)
		);

		$this->assertSame(
			array(
				'@context'   => 'https://schema.org',
				'@type'      => 'FAQPage',
				'mainEntity' => array(
					array(
						'@type'          => 'Question',
						'name'           => 'Is it waterproof?',
						'acceptedAnswer' => array(
							'@type' => 'Answer',
							'text'  => '<p>Yes, to <strong>50 m</strong>.</p>',
						),
					),
					array(
						'@type'          => 'Question',
						'name'           => 'Does it ship abroad?',
						'acceptedAnswer' => array(
							'@type' => 'Answer',
							'text'  => '<p>To the EU and the UK.</p>',
						),
					),
				),
			),
			$this->schema->get_faq_page_data( $this->product_id )
		);
	}

	/**
	 * Answer text keeps only the tags Google accepts and drops attributes and scripts.
	 *
	 * @return void
	 */
	public function test_answer_text_is_limited_to_allowed_html() {
		$this->set_faqs(
			array(
				array(
					'question' => '<em>Sizes</em>?',
					'answer'   => '<span style="color:red">See</span> <a href="https://example.com/sizes" class="x" onclick="steal()">the chart</a><img src="x" onerror="alert(1)"><script>alert(2)</script><a href="javascript:alert(3)">bad</a>',
				),
			)
		);

		$data     = $this->schema->get_faq_page_data( $this->product_id );
		$question = $data['mainEntity'][0];

		$this->assertSame( 'Sizes?', $question['name'] );
		$text = $question['acceptedAnswer']['text'];

		$this->assertStringStartsWith( '<p>See <a href="https://example.com/sizes">the chart</a>', $text );

		foreach ( array( '<span', 'style=', 'class=', 'onclick', '<img', 'onerror', '<script', 'alert(2)', 'javascript:' ) as $forbidden ) {
			$this->assertStringNotContainsString( $forbidden, $text );
		}
	}

	/**
	 * Questions without an answer, and answers that are only markup, are left out.
	 *
	 * @return void
	 */
	public function test_questions_without_visible_answer_are_skipped() {
		$this->set_faqs(
			array(
				array(
					'question' => 'No answer yet?',
					'answer'   => '',
				),
				array(
					'question' => 'Only an image?',
					'answer'   => '<img src="x.png" alt="">',
				),
				array(
					'question' => '',
					'answer'   => 'An answer without a question.',
				),
			)
		);

		$this->assertSame( array(), $this->schema->get_faq_page_data( $this->product_id ) );
	}

	/**
	 * The filter can switch the output off.
	 *
	 * @return void
	 */
	public function test_filter_can_disable_the_schema() {
		$this->set_faqs(
			array(
				array(
					'question' => 'A question?',
					'answer'   => 'An answer.',
				),
			)
		);

		add_filter( 'wpfaq_faq_page_schema', '__return_empty_array' );
		$this->go_to( get_permalink( $this->product_id ) );

		$this->assertSame( array(), $this->schema->get_faq_page_data( $this->product_id ) );
		$this->assertSame( '', $this->capture_footer_output() );
	}

	/**
	 * A stored answer that tries to close the script element stays inside the JSON string.
	 *
	 * @return void
	 */
	public function test_printed_json_cannot_break_out_of_the_script_element() {
		$hostile = 'Fine</script><script>alert(1)</script><!-- & \'quotes\' "double"';

		$this->set_faqs(
			array(
				array(
					'question' => $hostile,
					'answer'   => 'Answer &amp; more',
				),
			)
		);
		$this->go_to( get_permalink( $this->product_id ) );

		$html = $this->capture_footer_output();

		$this->assertSame( 1, substr_count( $html, '<script' ) );
		$this->assertSame( 1, substr_count( $html, '</script>' ) );
		$this->assertStringNotContainsString( '<!--', $html );

		$data = $this->decode_printed_json( $html );

		$this->assertSame( 'FAQPage', $data['@type'] );
		// Saving runs sanitize_text_field(), which drops the script element and stores the
		// unclosed comment as entities; the JSON carries that text decoded, never as markup.
		$this->assertSame( 'Fine<!-- & \'quotes\' "double"', $data['mainEntity'][0]['name'] );
		$this->assertSame( '<p>Answer &amp; more</p>', $data['mainEntity'][0]['acceptedAnswer']['text'] );
	}

	/**
	 * The JSON-LD is printed on the product page, once per request.
	 *
	 * @return void
	 */
	public function test_printed_once_on_the_product_page() {
		$this->set_faqs(
			array(
				array(
					'question' => 'A question?',
					'answer'   => 'An answer.',
				),
			)
		);
		$this->go_to( get_permalink( $this->product_id ) );

		$data = $this->decode_printed_json( $this->capture_footer_output() );

		$this->assertSame( 'A question?', $data['mainEntity'][0]['name'] );
		$this->assertSame( '', $this->capture_footer_output() );
	}

	/**
	 * Nothing is printed for a product without FAQs.
	 *
	 * @return void
	 */
	public function test_nothing_printed_without_faqs() {
		$this->go_to( get_permalink( $this->product_id ) );

		$this->assertSame( '', $this->capture_footer_output() );
	}

	/**
	 * Nothing is printed away from single product pages.
	 *
	 * @return void
	 */
	public function test_nothing_printed_outside_product_pages() {
		$this->set_faqs(
			array(
				array(
					'question' => 'A question?',
					'answer'   => 'An answer.',
				),
			)
		);
		$this->go_to( home_url( '/' ) );

		$this->assertSame( '', $this->capture_footer_output() );
	}

	/**
	 * Nothing is printed while a password protected product's content is hidden.
	 *
	 * @return void
	 */
	public function test_nothing_printed_for_password_protected_product() {
		$this->set_faqs(
			array(
				array(
					'question' => 'A question?',
					'answer'   => 'An answer.',
				),
			)
		);
		wp_update_post(
			array(
				'ID'            => $this->product_id,
				'post_password' => 'secret',
			)
		);
		$this->go_to( get_permalink( $this->product_id ) );

		$this->assertSame( '', $this->capture_footer_output() );
	}

	/**
	 * The plugin registers the footer hook when it boots.
	 *
	 * @return void
	 */
	public function test_footer_hook_is_registered() {
		$schema = new WPFAQ_Schema();
		$schema->register_hooks();

		$this->assertSame( 10, has_action( 'wp_footer', array( $schema, 'print_faq_page_schema' ) ) );
	}
}
