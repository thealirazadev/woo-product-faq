<?php
/**
 * Plugin Name: WooCommerce Product FAQ
 * Plugin URI:  https://github.com/thealirazadev/woo-product-faq
 * Description: Adds per-product FAQs and custom tabs to WooCommerce products.
 * Version:     1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 10.9
 * License:     MIT
 * License URI: https://opensource.org/license/mit/
 * Text Domain: woo-product-faq
 * Domain Path: /languages
 *
 * @package Woo_Product_FAQ
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPFAQ_VERSION', '1.0.0' );
define( 'WPFAQ_PLUGIN_FILE', __FILE__ );
define( 'WPFAQ_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPFAQ_URL', plugin_dir_url( __FILE__ ) );

$wpfaq_functions_file = WPFAQ_PATH . 'includes/wpfaq-functions.php';

if ( ! is_readable( $wpfaq_functions_file ) ) {
	return;
}

require_once $wpfaq_functions_file;

$wpfaq_meta_file = WPFAQ_PATH . 'includes/wpfaq-meta.php';

if ( ! is_readable( $wpfaq_meta_file ) ) {
	return;
}

require_once $wpfaq_meta_file;

/**
 * Checks whether WooCommerce is available.
 *
 * @return bool
 */
function wpfaq_has_woocommerce() {
	return class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' );
}

/**
 * Checks whether WooCommerce is in an active plugin list.
 *
 * @return bool
 */
function wpfaq_has_active_woocommerce() {
	$active_plugins = get_option( 'active_plugins', array() );

	if ( ! is_array( $active_plugins ) ) {
		wpfaq_log( 'The active plugin list had an unexpected shape.' );
		$active_plugins = array();
	}

	if ( in_array( 'woocommerce/woocommerce.php', $active_plugins, true ) ) {
		return true;
	}

	if ( ! is_multisite() ) {
		return false;
	}

	$network_plugins = get_site_option( 'active_sitewide_plugins', array() );

	if ( ! is_array( $network_plugins ) ) {
		wpfaq_log( 'The network plugin list had an unexpected shape.' );
		return false;
	}

	return isset( $network_plugins['woocommerce/woocommerce.php'] );
}

/**
 * Prevents activation when WooCommerce is unavailable.
 *
 * WordPress core activate_plugin() adds this plugin to the active list after the activation hook returns, so
 * calling deactivate_plugins() from here is undone straight away and the plugin ends up active.
 * Stopping the request with wp_die() is what actually keeps it inactive: the active list is never
 * written, and WordPress shows the message on the plugin activation error screen.
 *
 * @return void
 */
function wpfaq_activate() {
	if ( wpfaq_has_active_woocommerce() ) {
		return;
	}

	wpfaq_log( 'Plugin activation was rejected because WooCommerce was unavailable.' );

	wp_die(
		esc_html__( 'WooCommerce Product FAQ requires WooCommerce to be installed and active.', 'woo-product-faq' ),
		esc_html__( 'Plugin activation failed', 'woo-product-faq' ),
		array( 'back_link' => true )
	);
}

/**
 * Lists the WooCommerce features this plugin has a known stance on.
 *
 * The plugin only reads and writes product post meta, so it works with High-Performance Order
 * Storage and with the block-based cart and checkout. WooCommerce treats any plugin that stays
 * silent about HPOS as incompatible, which flags the plugin on the Plugins screen and keeps the
 * merchant from switching HPOS on. The FAQ editor is a panel in the classic product data metabox
 * and has no counterpart in the block-based product editor, so that feature is declared incompatible
 * and WooCommerce keeps such stores on the classic editor instead of hiding the FAQ fields.
 *
 * @return array<string, bool> Feature id mapped to true (compatible) or false (incompatible).
 */
function wpfaq_get_woocommerce_feature_compatibility() {
	return array(
		'custom_order_tables'  => true,
		'cart_checkout_blocks' => true,
		'product_block_editor' => false,
	);
}

/**
 * Declares this plugin's stance on WooCommerce features.
 *
 * Runs on before_woocommerce_init, the only point at which WooCommerce accepts declarations.
 * Feature ids that the running WooCommerce version does not know are ignored by WooCommerce itself.
 *
 * @return void
 */
function wpfaq_declare_woocommerce_feature_compatibility() {
	if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		return;
	}

	foreach ( wpfaq_get_woocommerce_feature_compatibility() as $wpfaq_feature_id => $wpfaq_is_compatible ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( $wpfaq_feature_id, WPFAQ_PLUGIN_FILE, $wpfaq_is_compatible );
	}
}

/**
 * Stops the plugin from booting when WooCommerce becomes unavailable.
 *
 * @return void
 */
function wpfaq_check_woocommerce() {
	if ( wpfaq_has_woocommerce() ) {
		return;
	}

	wpfaq_log( 'WooCommerce was unavailable during plugin bootstrap.' );

	add_action( 'admin_notices', 'wpfaq_render_dependency_notice' );
}

/**
 * Renders the WooCommerce dependency notice.
 *
 * @return void
 */
function wpfaq_render_dependency_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	?>
	<div class="notice notice-error">
		<p>
			<?php esc_html_e( 'WooCommerce Product FAQ requires WooCommerce to be installed and active.', 'woo-product-faq' ); ?>
		</p>
	</div>
	<?php
}

/**
 * Loads and starts plugin components.
 *
 * @return void
 */
function wpfaq_boot_plugin() {
	if ( ! wpfaq_has_woocommerce() ) {
		return;
	}

	$wpfaq_class_files = array(
		WPFAQ_PATH . 'includes/class-wpfaq-admin.php',
		WPFAQ_PATH . 'includes/class-wpfaq-frontend.php',
		WPFAQ_PATH . 'includes/class-wpfaq-tabs.php',
		WPFAQ_PATH . 'includes/class-wpfaq-schema.php',
		WPFAQ_PATH . 'includes/class-wpfaq-plugin.php',
	);

	foreach ( $wpfaq_class_files as $wpfaq_class_file ) {
		if ( ! is_readable( $wpfaq_class_file ) ) {
			wpfaq_log( 'A required plugin class file was unavailable.', array( 'file' => basename( $wpfaq_class_file ) ) );
			return;
		}

		require_once $wpfaq_class_file;
	}

	if ( ! class_exists( 'WPFAQ_Plugin' ) || ! class_exists( 'WPFAQ_Admin' ) || ! class_exists( 'WPFAQ_Frontend' ) || ! class_exists( 'WPFAQ_Tabs' ) || ! class_exists( 'WPFAQ_Schema' ) ) {
		wpfaq_log( 'A required plugin class could not be loaded.' );
		return;
	}

	$wpfaq_plugin = WPFAQ_Plugin::get_instance();

	if ( ! $wpfaq_plugin instanceof WPFAQ_Plugin ) {
		wpfaq_log( 'The plugin orchestrator could not be initialized.' );
		return;
	}

	$wpfaq_plugin->register_hooks();
}

register_activation_hook( __FILE__, 'wpfaq_activate' );
add_action( 'before_woocommerce_init', 'wpfaq_declare_woocommerce_feature_compatibility' );
add_action( 'plugins_loaded', 'wpfaq_check_woocommerce', 1 );
add_action( 'plugins_loaded', 'wpfaq_boot_plugin', 20 );
add_action( 'init', 'wpfaq_load_textdomain' );
add_action( 'init', 'wpfaq_register_meta' );
