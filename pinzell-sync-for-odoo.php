<?php
/**
 * Plugin Name:       Pinzell Sync for Odoo
 * Plugin URI:        https://rgcglobalnet.com/pinzell-sync-for-odoo/
 * Description:       Send WooCommerce orders and customers to Odoo as quotations and contacts. Connection tester, dry-run preview and a redacted diagnostic export.
 * Version:           1.0.1
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Pinzell
 * Author URI:        https://rgcglobalnet.com/pinzell/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pinzell-sync-for-odoo
 * Domain Path:       /languages
 * WC requires at least: 8.5
 * WC tested up to:   11.3
 *
 * @package pinzell-sync-for-odoo
 */

defined( 'ABSPATH' ) || exit;

define( 'PZSO_VERSION', '1.0.1' );
define( 'PZSO_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-pzso-odoo-exception.php';
require_once __DIR__ . '/includes/class-pzso-odoo-client.php';
require_once __DIR__ . '/includes/class-pzso-mapper.php';
require_once __DIR__ . '/includes/class-pzso-settings.php';
require_once __DIR__ . '/includes/class-pzso-log.php';
require_once __DIR__ . '/includes/class-pzso-sync.php';
require_once __DIR__ . '/includes/class-pzso-admin.php';
require_once __DIR__ . '/includes/class-pzso-review.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'PZSO_Admin', 'init' ) );

add_action(
	'init',
	static function () {
		// Bundled translations live in /languages until translate.wordpress.org language packs exist.
		global $wp_textdomain_registry;
		if ( isset( $wp_textdomain_registry ) && is_object( $wp_textdomain_registry ) && method_exists( $wp_textdomain_registry, 'set_custom_path' ) ) {
			$wp_textdomain_registry->set_custom_path( 'pinzell-sync-for-odoo', __DIR__ . '/languages' );
		}
	},
	0
);

register_activation_hook( __FILE__, array( 'PZSO_Review', 'activate' ) );
add_action(
	'plugins_loaded',
	static function () {
		if ( is_admin() ) {
			PZSO_Review::init();
		}
	}
);
