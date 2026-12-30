<?php
/**
 * Uninstall: remove settings and the log. Odoo references stored on orders are kept with the orders.
 *
 * @package pinzell-sync-for-odoo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'pzso_settings' );
delete_option( 'pzso_log' );
delete_option( 'pzso_last_test' );
delete_option( 'pzso_review_since' );
delete_option( 'pzso_review_state' );
