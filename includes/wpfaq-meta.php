<?php
/**
 * Product meta registration and sanitizing.
 *
 * The plugin's three meta keys are registered with WordPress so the same rules apply to every
 * write, not only to the product editor's save handler: WooCommerce's REST API and CSV importer
 * (both write through WC_Data::update_meta_data()), the core REST API, XML-RPC, and any code that
 * calls update_post_meta() or add_post_meta() directly all pass through sanitize_meta().
 *
 * @package Woo_Product_FAQ
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WPFAQ_MAX_ROWS' ) ) {
	/*
	 * Maximum number of FAQ rows, and of custom tabs, stored per product.
	 */
	define( 'WPFAQ_MAX_ROWS', 50 );
}

/**
 * Registers the plugin's product meta keys with their sanitizers and write permissions.
 *
 * Runs on init. The keys are also exposed on the core REST API's product endpoint with a
 * schema, so a REST client gets a validation error for a malformed value instead of having it
 * silently dropped.
 *
 * @return void
 */
function wpfaq_register_meta() {
	$wpfaq_string = array( 'type' => 'string' );

	register_post_meta(
		'product',
		'_wpfaq_faqs',
		array(
			'type'              => 'array',
			'description'       => __( 'Product FAQs, in display order.', 'woo-product-faq' ),
			'single'            => true,
			'sanitize_callback' => 'wpfaq_sanitize_faqs',
			'auth_callback'     => 'wpfaq_can_edit_meta',
			'show_in_rest'      => array(
				'schema' => array(
					'type'     => 'array',
					'maxItems' => WPFAQ_MAX_ROWS,
					'items'    => array(
						'type'                 => 'object',
						'properties'           => array(
							'question' => $wpfaq_string,
							'answer'   => $wpfaq_string,
						),
						'additionalProperties' => false,
					),
				),
			),
		)
	);

	register_post_meta(
		'product',
		'_wpfaq_custom_tabs',
		array(
			'type'              => 'array',
			'description'       => __( 'Extra product tabs, in display order.', 'woo-product-faq' ),
			'single'            => true,
			'sanitize_callback' => 'wpfaq_sanitize_custom_tabs',
			'auth_callback'     => 'wpfaq_can_edit_meta',
			'show_in_rest'      => array(
				'schema' => array(
					'type'     => 'array',
					'maxItems' => WPFAQ_MAX_ROWS,
					'items'    => array(
						'type'                 => 'object',
						'properties'           => array(
							'title'   => $wpfaq_string,
							'content' => $wpfaq_string,
						),
						'additionalProperties' => false,
					),
				),
			),
		)
	);

	register_post_meta(
		'product',
		'_wpfaq_display_location',
		array(
			'type'              => 'string',
			'description'       => __( 'Where the FAQ accordion is shown on the product page.', 'woo-product-faq' ),
			'single'            => true,
			'sanitize_callback' => 'wpfaq_sanitize_display_location',
			'auth_callback'     => 'wpfaq_can_edit_meta',
			'show_in_rest'      => array(
				'schema' => array(
					'type' => 'string',
					'enum' => array( 'tab', 'after_summary' ),
				),
			),
		)
	);
}

/**
 * Decides whether a user may write one of the plugin's meta keys on a product.
 *
 * Used as the auth_callback of every registered key, which is what the REST API, XML-RPC and
 * the edit_post_meta capability check consult. Protected meta is otherwise not writable there.
 *
 * @param bool   $allowed   Whether the user can write the meta key. Ignored.
 * @param string $meta_key  Meta key.
 * @param int    $object_id Product post ID.
 * @param int    $user_id   User ID.
 * @return bool
 */
function wpfaq_can_edit_meta( $allowed, $meta_key, $object_id, $user_id ) {
	return user_can( (int) $user_id, 'edit_post', (int) $object_id );
}

/**
 * Normalizes a list of FAQ rows for storage.
 *
 * Questions are plain text and answers are rich text. A row is dropped only when both fields
 * are blank, so a half-written row survives a save of the editor. Rows that are not arrays are
 * dropped, the list is reindexed, and it is capped at WPFAQ_MAX_ROWS.
 *
 * @param mixed $rows Unslashed rows, normally a list of ['question' => string, 'answer' => string].
 * @return array List of ['question' => string, 'answer' => string].
 */
function wpfaq_sanitize_faqs( $rows ) {
	$wpfaq_sanitized = array();

	foreach ( wpfaq_meta_rows( $rows ) as $wpfaq_row ) {
		if ( count( $wpfaq_sanitized ) >= WPFAQ_MAX_ROWS ) {
			break;
		}

		$wpfaq_question = sanitize_text_field( wpfaq_meta_field( $wpfaq_row, 'question' ) );
		$wpfaq_answer   = wpfaq_sanitize_rich_text( wpfaq_meta_field( $wpfaq_row, 'answer' ) );

		if ( '' === trim( $wpfaq_question ) && '' === trim( wp_strip_all_tags( $wpfaq_answer ) ) ) {
			continue;
		}

		$wpfaq_sanitized[] = array(
			'question' => $wpfaq_question,
			'answer'   => $wpfaq_answer,
		);
	}

	return $wpfaq_sanitized;
}

/**
 * Normalizes a list of custom tabs for storage.
 *
 * Titles are plain text and content is rich text. A tab is dropped when either field is blank,
 * because it would be useless on the product page. Rows that are not arrays are dropped, the
 * list is reindexed, and it is capped at WPFAQ_MAX_ROWS.
 *
 * @param mixed $rows Unslashed rows, normally a list of ['title' => string, 'content' => string].
 * @return array List of ['title' => string, 'content' => string].
 */
function wpfaq_sanitize_custom_tabs( $rows ) {
	$wpfaq_sanitized = array();

	foreach ( wpfaq_meta_rows( $rows ) as $wpfaq_row ) {
		if ( count( $wpfaq_sanitized ) >= WPFAQ_MAX_ROWS ) {
			break;
		}

		$wpfaq_title   = sanitize_text_field( wpfaq_meta_field( $wpfaq_row, 'title' ) );
		$wpfaq_content = wpfaq_sanitize_rich_text( wpfaq_meta_field( $wpfaq_row, 'content' ) );

		if ( '' === trim( $wpfaq_title ) || '' === trim( wp_strip_all_tags( $wpfaq_content ) ) ) {
			continue;
		}

		$wpfaq_sanitized[] = array(
			'title'   => $wpfaq_title,
			'content' => $wpfaq_content,
		);
	}

	return $wpfaq_sanitized;
}

/**
 * Normalizes the display location for storage.
 *
 * @param mixed $location Unslashed value.
 * @return string Either 'after_summary' or 'tab'.
 */
function wpfaq_sanitize_display_location( $location ) {
	return 'after_summary' === $location ? 'after_summary' : 'tab';
}

/**
 * Returns the array rows of a submitted list, in order.
 *
 * @param mixed $rows Submitted list.
 * @return array[] Rows that are arrays; empty when $rows is not an array.
 */
function wpfaq_meta_rows( $rows ) {
	if ( ! is_array( $rows ) ) {
		return array();
	}

	return array_values( array_filter( $rows, 'is_array' ) );
}

/**
 * Reads one field of a submitted row as a string.
 *
 * @param array  $row Submitted row.
 * @param string $key Field name.
 * @return string The field when it is a scalar, otherwise an empty string.
 */
function wpfaq_meta_field( $row, $key ) {
	if ( ! isset( $row[ $key ] ) || ! is_scalar( $row[ $key ] ) ) {
		return '';
	}

	return (string) $row[ $key ];
}
