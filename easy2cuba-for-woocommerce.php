<?php
/**
 * Plugin Name:       Easy2Cuba for WooCommerce
 * Description:       Checkout built to sell from anywhere and ship to Cuba. It separates buyer and recipient, includes all 15 Cuban provinces and 168 municipalities, charges shipping by province (provinces can be switched on or off), shows the order with photos, quantities and unit prices, and works with WooCommerce payment gateways. When the payment is confirmed it emails an informative PDF with all the delivery details, with a document log, custom logo, optional SMTP and privacy tools.
 * Version:           1.8.1
 * Author:            GMETI
 * Author URI:        https://gmeti.com
 * Text Domain:       easy2cuba-for-woocommerce
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   11.2
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EASY2CUBA_VERSION', '1.8.1' );
define( 'EASY2CUBA_FILE', __FILE__ );
define( 'EASY2CUBA_PATH', plugin_dir_path( __FILE__ ) );
define( 'EASY2CUBA_URL', plugin_dir_url( __FILE__ ) );

require_once EASY2CUBA_PATH . 'includes/class-e2c-i18n.php';
require_once EASY2CUBA_PATH . 'includes/class-e2c-data.php';
require_once EASY2CUBA_PATH . 'includes/class-e2c-migrate.php';

/**
 * Compatibilidad con HPOS (pedidos en tablas propias).
 * El checkout de bloques se marca como no compatible: el plugin usa el checkout clásico.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', EASY2CUBA_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', EASY2CUBA_FILE, false );
		}
	}
);

register_activation_hook(
	__FILE__,
	function () {
		// Sin WooCommerce activo no se activa (para WordPress anterior a 6.5, que no lee «Requires Plugins»).
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$has_wc = class_exists( 'WooCommerce' ) || in_array( 'woocommerce/woocommerce.php', $active, true );
		if ( ! $has_wc ) {
			deactivate_plugins( plugin_basename( __FILE__ ) );
			wp_die(
				'<p><strong>Easy2Cuba for WooCommerce</strong> ' . esc_html( Easy2Cuba_I18n::t( 'wc_missing' ) ) . '</p><p>' . esc_html( Easy2Cuba_I18n::t( 'wc_install' ) ) . '</p>',
				'Easy2Cuba for WooCommerce',
				array( 'back_link' => true )
			);
		}
		Easy2Cuba_Migrate::maybe_run();
		if ( false === get_option( Easy2Cuba_Data::OPTION ) ) {
			add_option( Easy2Cuba_Data::OPTION, Easy2Cuba_Data::defaults() );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'easy2cuba_cleanup_invoices' );
	}
);

add_action(
	'plugins_loaded',
	function () {
		Easy2Cuba_Migrate::maybe_run();
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p><strong>Easy2Cuba for WooCommerce:</strong> ' . esc_html( Easy2Cuba_I18n::t( 'wc_missing' ) ) . '</p></div>';
				}
			);
			return;
		}

		require_once EASY2CUBA_PATH . 'includes/class-e2c-checkout.php';
		require_once EASY2CUBA_PATH . 'includes/class-e2c-orders.php';
		require_once EASY2CUBA_PATH . 'includes/class-e2c-invoices.php';
		require_once EASY2CUBA_PATH . 'includes/class-e2c-privacy.php';
		Easy2Cuba_Privacy::init();
		Easy2Cuba_Checkout::init();
		Easy2Cuba_Orders::init();
		Easy2Cuba_Invoices::init();

		if ( is_admin() ) {
			require_once EASY2CUBA_PATH . 'includes/class-e2c-admin.php';
			Easy2Cuba_Admin::init();
		}
	}
);

// Descripción del plugin en el idioma del panel.
add_filter(
	'all_plugins',
	function ( $plugins ) {
		$base = plugin_basename( EASY2CUBA_FILE );
		if ( isset( $plugins[ $base ] ) ) {
			$plugins[ $base ]['Description'] = Easy2Cuba_I18n::t( 'plugin_desc' );
		}
		return $plugins;
	}
);

// El enlace de GMETI en la lista de plugins se abre en una pestaña nueva.
add_filter(
	'plugin_row_meta',
	function ( $meta, $file ) {
		if ( plugin_basename( EASY2CUBA_FILE ) !== $file ) {
			return $meta;
		}
		foreach ( $meta as $i => $item ) {
			if ( false !== strpos( $item, 'gmeti.com' ) && false === strpos( $item, 'target=' ) ) {
				$meta[ $i ] = str_replace( '<a ', '<a target="_blank" rel="noopener noreferrer" ', $item );
			}
		}
		$meta[] = '<a href="https://wordpress.org/support/plugin/easy2cuba-for-woocommerce/" target="_blank" rel="noopener noreferrer">' . esc_html( Easy2Cuba_I18n::t( 'i_support' ) ) . '</a>';
		return $meta;
	},
	10,
	2
);
