<?php
/**
 * Uninstall routine.
 *
 * Removes all plugin post meta from every product. Runs only when the
 * plugin is deleted via the WordPress admin, never on deactivation.
 *
 * On a multisite network WordPress runs this file once, in the context of
 * the site the plugin was deleted from (the main site when it is deleted
 * from Network Admin), while the plugin may have stored meta on any site.
 * Every site is therefore cleaned, in batches so a large network is never
 * loaded into memory at once.
 *
 * @package Woo_Product_FAQ
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! function_exists( 'wpfaq_uninstall_site' ) ) {
	/**
	 * Removes the plugin's post meta from the current site.
	 *
	 * @return void
	 */
	function wpfaq_uninstall_site() {
		delete_post_meta_by_key( '_wpfaq_faqs' );
		delete_post_meta_by_key( '_wpfaq_display_location' );
		delete_post_meta_by_key( '_wpfaq_custom_tabs' );
	}
}

if ( ! function_exists( 'wpfaq_uninstall_network' ) ) {
	/**
	 * Removes the plugin's post meta from every site of every network.
	 *
	 * @param int $batch_size Number of site ids fetched per query.
	 * @return void
	 */
	function wpfaq_uninstall_network( $batch_size = 100 ) {
		$batch_size = max( 1, absint( $batch_size ) );
		$offset     = 0;

		do {
			$site_ids = get_sites(
				array(
					'fields'                 => 'ids',
					'number'                 => $batch_size,
					'offset'                 => $offset,
					'orderby'                => 'id',
					'order'                  => 'ASC',
					'update_site_meta_cache' => false,
				)
			);

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( $site_id );
				wpfaq_uninstall_site();
				restore_current_blog();
			}

			$fetched = count( $site_ids );
			$offset += $batch_size;
		} while ( $fetched === $batch_size );
	}
}

if ( is_multisite() ) {
	wpfaq_uninstall_network();
} else {
	wpfaq_uninstall_site();
}
