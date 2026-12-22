<?php
/**
 * Shared plugin functions.
 *
 * @package Woo_Product_FAQ
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes a structured debug log entry.
 *
 * @param string $message Log message.
 * @param array  $context Structured context without sensitive values.
 * @return void
 */
function wpfaq_log( $message, $context = array() ) {
	if ( ! defined( 'WP_DEBUG' ) || true !== WP_DEBUG ) {
		return;
	}

	if ( ! is_string( $message ) || '' === trim( $message ) ) {
		return;
	}

	if ( ! is_array( $context ) ) {
		$context = array( 'context_type' => gettype( $context ) );
	}

	$encoded_context = wp_json_encode( $context );

	if ( false === $encoded_context ) {
		$encoded_context = '{}';
	}

	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- This is the plugin's centralized, debug-only logger.
	if ( false === error_log( '[woo-product-faq] ' . $message . ' ' . $encoded_context ) ) {
		return;
	}
}

/**
 * Loads a plugin template file, exposing $args to it.
 *
 * @param string $template_name Template file name relative to templates/.
 * @param array  $args          Variables the template can read from $args.
 * @return void
 */
function wpfaq_get_template( $template_name, $args = array() ) {
	$template_name = ltrim( (string) $template_name, '/' );
	$template_path = WPFAQ_PATH . 'templates/' . $template_name;

	if ( ! is_readable( $template_path ) ) {
		wpfaq_log( 'A template file was unavailable.', array( 'template' => $template_name ) );
		return;
	}

	if ( ! is_array( $args ) ) {
		$args = array();
	}

	include $template_path;
}

/**
 * Reads the saved FAQ rows for a product, ready to display.
 *
 * The save handler keeps a row whose question is blank as long as it has an answer, so a
 * half-written row is not lost in the editor. Such a row is skipped here: the accordion would
 * render it as a button with no text, which has no accessible name and nothing to click on.
 *
 * @param int $product_id Product post ID.
 * @return array List of ['question' => string, 'answer' => string], empty when none saved.
 */
function wpfaq_get_faqs( $product_id ) {
	$product_id = absint( $product_id );

	if ( ! $product_id ) {
		return array();
	}

	$wpfaq_faqs = get_post_meta( $product_id, '_wpfaq_faqs', true );

	if ( ! is_array( $wpfaq_faqs ) ) {
		return array();
	}

	$wpfaq_valid_faqs = array();

	foreach ( $wpfaq_faqs as $wpfaq_faq ) {
		if ( ! is_array( $wpfaq_faq ) || ! isset( $wpfaq_faq['question'], $wpfaq_faq['answer'] ) ) {
			continue;
		}

		if ( '' === trim( (string) $wpfaq_faq['question'] ) ) {
			continue;
		}

		$wpfaq_valid_faqs[] = array(
			'question' => (string) $wpfaq_faq['question'],
			'answer'   => (string) $wpfaq_faq['answer'],
		);
	}

	return $wpfaq_valid_faqs;
}

/**
 * Registers the accordion stylesheet and script without enqueueing them.
 *
 * Safe to call more than once.
 *
 * @return void
 */
function wpfaq_register_frontend_assets() {
	if ( ! wp_style_is( 'wpfaq-frontend', 'registered' ) ) {
		wp_register_style(
			'wpfaq-frontend',
			WPFAQ_URL . 'assets/css/frontend.css',
			array(),
			WPFAQ_VERSION
		);
	}

	if ( ! wp_script_is( 'wpfaq-frontend', 'registered' ) ) {
		wp_register_script(
			'wpfaq-frontend',
			WPFAQ_URL . 'assets/js/frontend.js',
			array(),
			WPFAQ_VERSION,
			true
		);
	}
}

/**
 * Enqueues the accordion stylesheet and script.
 *
 * Called from wp_enqueue_scripts for a product page that has FAQs, so the stylesheet lands in
 * the head, and again whenever an accordion is rendered, so pages that render a product outside
 * its own page (the [product_page] shortcode, a Single Product block, a quick view) still get the
 * assets. When the second call comes after the head was printed, WordPress prints the stylesheet
 * and script in the footer. Enqueueing an already enqueued handle is a no-op.
 *
 * @return void
 */
function wpfaq_enqueue_frontend_assets() {
	wpfaq_register_frontend_assets();
	wp_enqueue_style( 'wpfaq-frontend' );
	wp_enqueue_script( 'wpfaq-frontend' );
}

/**
 * Renders the FAQ accordion for a product and makes sure its assets are loaded.
 *
 * Renders nothing when the product has no displayable FAQs.
 *
 * @param int  $product_id Product post ID.
 * @param bool $show_title Whether to print the "FAQ" heading above the items.
 * @return bool Whether an accordion was rendered.
 */
function wpfaq_render_faq_accordion( $product_id, $show_title ) {
	static $wpfaq_rendered = array();

	$wpfaq_faqs = wpfaq_get_faqs( $product_id );

	if ( empty( $wpfaq_faqs ) ) {
		return false;
	}

	wpfaq_enqueue_frontend_assets();

	// The same product can render more than once on a page (two [product_page] shortcodes, or a
	// Single Product block on the product's own page). Element ids include the product id, so a
	// second accordion would repeat them and its buttons would toggle the first one's panels.
	// Count renders per product and give every accordion after the first its own id prefix.
	$product_id = absint( $product_id );

	$wpfaq_rendered[ $product_id ] = isset( $wpfaq_rendered[ $product_id ] ) ? $wpfaq_rendered[ $product_id ] + 1 : 0;

	wpfaq_get_template(
		'faq-accordion.php',
		array(
			'faqs'       => $wpfaq_faqs,
			'show_title' => (bool) $show_title,
			'product_id' => $product_id,
			'instance'   => $wpfaq_rendered[ $product_id ],
		)
	);

	return true;
}

/**
 * Reads the saved display location for a product.
 *
 * @param int $product_id Product post ID.
 * @return string Either 'tab' or 'after_summary'; defaults to 'tab'.
 */
function wpfaq_get_display_location( $product_id ) {
	$product_id = absint( $product_id );

	if ( ! $product_id ) {
		return 'tab';
	}

	$wpfaq_location = get_post_meta( $product_id, '_wpfaq_display_location', true );

	if ( 'after_summary' === $wpfaq_location ) {
		return 'after_summary';
	}

	return 'tab';
}

/**
 * Reads the saved custom tabs for a product.
 *
 * @param int $product_id Product post ID.
 * @return array List of ['title' => string, 'content' => string], empty when none saved.
 */
function wpfaq_get_custom_tabs( $product_id ) {
	$product_id = absint( $product_id );

	if ( ! $product_id ) {
		return array();
	}

	$wpfaq_custom_tabs = get_post_meta( $product_id, '_wpfaq_custom_tabs', true );

	if ( ! is_array( $wpfaq_custom_tabs ) ) {
		return array();
	}

	$wpfaq_valid_tabs = array();

	foreach ( $wpfaq_custom_tabs as $wpfaq_tab ) {
		if ( ! is_array( $wpfaq_tab ) || ! isset( $wpfaq_tab['title'], $wpfaq_tab['content'] ) ) {
			continue;
		}

		$wpfaq_valid_tabs[] = array(
			'title'   => (string) $wpfaq_tab['title'],
			'content' => (string) $wpfaq_tab['content'],
		);
	}

	return $wpfaq_valid_tabs;
}

/**
 * Loads the plugin translation catalog.
 *
 * @return void
 */
function wpfaq_load_textdomain() {
	$relative_path = dirname( plugin_basename( WPFAQ_PATH . 'woo-product-faq.php' ) ) . '/languages';
	$loaded        = load_plugin_textdomain( 'woo-product-faq', false, $relative_path );
	$locale        = determine_locale();

	if ( false === $loaded && 'en_US' !== $locale ) {
		wpfaq_log(
			'Translation catalog could not be loaded.',
			array( 'locale' => sanitize_key( $locale ) )
		);
	}
}

/**
 * Sanitizes merchant-entered rich text.
 *
 * Script and style elements are removed together with their contents first, because
 * wp_kses_post() drops the tags but keeps the text between them.
 *
 * @param string $html Raw HTML.
 * @return string Allowed post HTML.
 */
function wpfaq_sanitize_rich_text( $html ) {
	$html = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $html );
	return wp_kses_post( $html );
}
