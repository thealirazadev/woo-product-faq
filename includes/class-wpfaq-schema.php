<?php
/**
 * FAQPage structured data for single product pages.
 *
 * @package Woo_Product_FAQ
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints schema.org FAQPage JSON-LD for the product page being viewed.
 */
final class WPFAQ_Schema {

	/**
	 * Whether hooks have been registered.
	 *
	 * @var bool
	 */
	private $hooks_registered = false;

	/**
	 * Whether the JSON-LD block was already printed in this request.
	 *
	 * @var bool
	 */
	private $printed = false;

	/**
	 * Registers frontend hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		if ( $this->hooks_registered ) {
			return;
		}

		add_action( 'wp_footer', array( $this, 'print_faq_page_schema' ) );
		$this->hooks_registered = true;
	}

	/**
	 * HTML elements Google accepts inside an Answer's text, with the attributes kept for each.
	 *
	 * Everything else is stripped from the answer before it goes into the JSON-LD, which keeps
	 * the markup small and avoids carrying attributes such as style or class into search results.
	 *
	 * @return array<string, array<string, bool>> Allowed elements for wp_kses().
	 */
	public static function allowed_answer_html() {
		$wpfaq_plain = array();

		return array(
			'h1'     => $wpfaq_plain,
			'h2'     => $wpfaq_plain,
			'h3'     => $wpfaq_plain,
			'h4'     => $wpfaq_plain,
			'h5'     => $wpfaq_plain,
			'h6'     => $wpfaq_plain,
			'br'     => $wpfaq_plain,
			'ol'     => $wpfaq_plain,
			'ul'     => $wpfaq_plain,
			'li'     => $wpfaq_plain,
			'a'      => array( 'href' => true ),
			'p'      => $wpfaq_plain,
			'div'    => $wpfaq_plain,
			'b'      => $wpfaq_plain,
			'strong' => $wpfaq_plain,
			'i'      => $wpfaq_plain,
			'em'     => $wpfaq_plain,
		);
	}

	/**
	 * Builds the FAQPage data for a product.
	 *
	 * Questions without a visible answer are left out, because a Question needs an acceptedAnswer
	 * with text to be valid. The result passes through the wpfaq_faq_page_schema filter, so a theme
	 * or SEO plugin that prints its own FAQPage can return an empty array to turn this one off.
	 *
	 * @param int $product_id Product post ID.
	 * @return array FAQPage data ready for JSON encoding, or an empty array when there is nothing to print.
	 */
	public function get_faq_page_data( $product_id ) {
		$product_id = absint( $product_id );

		if ( ! $product_id ) {
			return array();
		}

		$wpfaq_questions = array();

		foreach ( wpfaq_get_faqs( $product_id ) as $wpfaq_faq ) {
			// Saved questions are HTML text (sanitize_text_field() turns a stray < into &lt;),
			// but JSON-LD has no entities, so decode them back to the characters they stand for.
			// encode() hex-escapes <, > and & again, so this cannot break out of the script element.
			$wpfaq_name   = trim( html_entity_decode( wp_strip_all_tags( $wpfaq_faq['question'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			$wpfaq_answer = trim( wp_kses( wpfaq_sanitize_rich_text( wpautop( $wpfaq_faq['answer'] ) ), self::allowed_answer_html() ) );

			if ( '' === $wpfaq_name || '' === trim( wp_strip_all_tags( $wpfaq_answer ) ) ) {
				continue;
			}

			$wpfaq_questions[] = array(
				'@type'          => 'Question',
				'name'           => $wpfaq_name,
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $wpfaq_answer,
				),
			);
		}

		$wpfaq_data = array();

		if ( ! empty( $wpfaq_questions ) ) {
			$wpfaq_data = array(
				'@context'   => 'https://schema.org',
				'@type'      => 'FAQPage',
				'mainEntity' => $wpfaq_questions,
			);
		}

		/**
		 * Filters the FAQPage structured data printed on a single product page.
		 *
		 * Return an empty array to print nothing for this product.
		 *
		 * @param array $wpfaq_data FAQPage data, or an empty array when the product has no usable FAQs.
		 * @param int   $product_id Product post ID.
		 */
		$wpfaq_data = apply_filters( 'wpfaq_faq_page_schema', $wpfaq_data, $product_id );

		return is_array( $wpfaq_data ) ? $wpfaq_data : array();
	}

	/**
	 * Encodes FAQPage data as JSON that is safe to place inside a script element.
	 *
	 * JSON_HEX_TAG turns every < and > into < and >, so no answer can close the
	 * script element or open an HTML comment inside it, whatever was stored in post meta.
	 *
	 * @param array $data FAQPage data.
	 * @return string JSON, or an empty string when the data cannot be encoded.
	 */
	public static function encode( $data ) {
		$wpfaq_json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		return is_string( $wpfaq_json ) ? $wpfaq_json : '';
	}

	/**
	 * Prints the FAQPage JSON-LD for the product page being viewed.
	 *
	 * Runs on wp_footer. Prints nothing outside single product pages, for a password protected
	 * product whose content is hidden, or for a product without FAQs. Prints at most once per request.
	 *
	 * @return void
	 */
	public function print_faq_page_schema() {
		if ( $this->printed || ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		$wpfaq_product_id = get_queried_object_id();

		if ( ! $wpfaq_product_id || post_password_required( $wpfaq_product_id ) ) {
			return;
		}

		$wpfaq_data = $this->get_faq_page_data( $wpfaq_product_id );

		if ( empty( $wpfaq_data ) ) {
			return;
		}

		$wpfaq_json = self::encode( $wpfaq_data );

		if ( '' === $wpfaq_json ) {
			wpfaq_log( 'FAQPage structured data could not be encoded.', array( 'product_id' => $wpfaq_product_id ) );
			return;
		}

		$this->printed = true;

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded with JSON_HEX_TAG, so it cannot break out of the script element.
		echo '<script type="application/ld+json" class="wpfaq-schema">' . $wpfaq_json . '</script>' . "\n";
	}
}
