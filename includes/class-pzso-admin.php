<?php
/**
 * Admin screens: settings, connection test, diagnostics and the order meta box.
 *
 * @package pinzell-sync-for-odoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class PZSO_Admin {

	const CAP = 'manage_woocommerce';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_pzso_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_pzso_test', array( __CLASS__, 'test' ) );
		add_action( 'admin_post_pzso_diagnostics', array( __CLASS__, 'diagnostics' ) );
		add_action( 'admin_post_pzso_order', array( __CLASS__, 'order_action' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PZSO_FILE ), array( __CLASS__, 'links' ) );
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=pzso' ) ) . '">' . esc_html__( 'Settings', 'pinzell-sync-for-odoo' ) . '</a>' );
		return $links;
	}

	/**
	 * Menu under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Odoo Sync', 'pinzell-sync-for-odoo' ), __( 'Odoo Sync', 'pinzell-sync-for-odoo' ), self::CAP, 'pzso', array( __CLASS__, 'page' ) );
	}

	/**
	 * Settings page.
	 */
	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$s    = PZSO_Settings::get();
		$test = get_option( 'pzso_last_test', array() );
		echo '<div class="wrap"><h1>' . esc_html__( 'Pinzell Sync for Odoo', 'pinzell-sync-for-odoo' ) . '</h1>';
		echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'Which Odoo works?', 'pinzell-sync-for-odoo' ) . '</strong> ';
		echo esc_html__( 'Odoo Online (odoo.com hosting) only opens its external API on the Custom plan; the Standard and One App Free plans cannot be connected. Odoo.sh and self-hosted Odoo (Community or Enterprise) work on any plan.', 'pinzell-sync-for-odoo' ) . '</p></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'pzso_save' );
		echo '<input type="hidden" name="action" value="pzso_save" /><table class="form-table" role="presentation">';
		self::row( 'url', __( 'Odoo URL', 'pinzell-sync-for-odoo' ), '<input type="url" class="regular-text code" id="pzso_url" name="pzso[url]" value="' . esc_attr( $s['url'] ) . '" placeholder="https://mycompany.odoo.com" />' );
		self::row( 'db', __( 'Database', 'pinzell-sync-for-odoo' ), '<input type="text" class="regular-text code" id="pzso_db" name="pzso[db]" value="' . esc_attr( $s['db'] ) . '" />' );
		self::row( 'login', __( 'User login', 'pinzell-sync-for-odoo' ), '<input type="text" class="regular-text" id="pzso_login" name="pzso[login]" value="' . esc_attr( $s['login'] ) . '" autocomplete="off" />' );
		$ph = '' !== $s['api_key'] ? __( 'Saved - leave empty to keep it', 'pinzell-sync-for-odoo' ) : __( 'Odoo: Preferences > Account Security > New API Key', 'pinzell-sync-for-odoo' );
		self::row( 'api_key', __( 'API key', 'pinzell-sync-for-odoo' ), '<input type="password" class="regular-text code" id="pzso_api_key" name="pzso[api_key]" value="" placeholder="' . esc_attr( $ph ) . '" autocomplete="new-password" />' );
		$proto = '<select id="pzso_protocol" name="pzso[protocol]"><option value="jsonrpc"' . selected( $s['protocol'], 'jsonrpc', false ) . '>JSON-RPC (Odoo 14-19)</option><option value="json2"' . selected( $s['protocol'], 'json2', false ) . '>JSON-2 (Odoo 19+)</option></select>';
		self::row( 'protocol', __( 'API', 'pinzell-sync-for-odoo' ), $proto );
		self::row( 'fallback_product_id', __( 'Fallback product ID', 'pinzell-sync-for-odoo' ), '<input type="number" min="0" id="pzso_fallback_product_id" name="pzso[fallback_product_id]" value="' . esc_attr( (string) $s['fallback_product_id'] ) . '" /><p class="description">' . esc_html__( 'Odoo product used when a SKU is not found. Leave 0 to stop the push instead.', 'pinzell-sync-for-odoo' ) . '</p>' );
		self::row( 'shipping_product_id', __( 'Shipping product ID', 'pinzell-sync-for-odoo' ), '<input type="number" min="0" id="pzso_shipping_product_id" name="pzso[shipping_product_id]" value="' . esc_attr( (string) $s['shipping_product_id'] ) . '" /><p class="description">' . esc_html__( 'Odoo service product for shipping costs. Leave 0 to add shipping as a note line.', 'pinzell-sync-for-odoo' ) . '</p>' );
		do_action( 'pzso_settings_rows', $s );
		echo '</table>';
		submit_button( __( 'Save settings', 'pinzell-sync-for-odoo' ) );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Connection test', 'pinzell-sync-for-odoo' ) . '</h2>';
		if ( ! empty( $test['lines'] ) ) {
			/* translators: %s: date and time of the last test. */
			echo '<p>' . esc_html( sprintf( __( 'Last test: %s', 'pinzell-sync-for-odoo' ), wp_date( 'Y-m-d H:i', (int) $test['t'] ) ) ) . '</p><ul>';
			foreach ( (array) $test['lines'] as $line ) {
				echo '<li><code>' . esc_html( $line ) . '</code></li>';
			}
			echo '</ul>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'pzso_test' );
		echo '<input type="hidden" name="action" value="pzso_test" />';
		submit_button( __( 'Test connection', 'pinzell-sync-for-odoo' ), 'secondary', 'submit', false );
		echo ' <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pzso_diagnostics' ), 'pzso_diagnostics' ) ) . '">' . esc_html__( 'Download diagnostic bundle (secrets removed)', 'pinzell-sync-for-odoo' ) . '</a>';
		echo '</form>';

		echo '<h2>' . esc_html__( 'Activity', 'pinzell-sync-for-odoo' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'pinzell-sync-for-odoo' ) . '</th><th>' . esc_html__( 'Level', 'pinzell-sync-for-odoo' ) . '</th><th>' . esc_html__( 'Message', 'pinzell-sync-for-odoo' ) . '</th></tr></thead><tbody>';
		$rows = PZSO_Log::all( 30 );
		if ( empty( $rows ) ) {
			echo '<tr><td colspan="3">' . esc_html__( 'Nothing yet.', 'pinzell-sync-for-odoo' ) . '</td></tr>';
		}
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i:s', (int) $r['t'] ) ) . '</td><td>' . esc_html( $r['l'] ) . '</td><td>' . esc_html( $r['m'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * One settings row. $field_html is built only from escaped values above.
	 *
	 * @param string $id         Field id.
	 * @param string $label      Label.
	 * @param string $field_html Field HTML.
	 */
	private static function row( $id, $label, $field_html ) {
		echo '<tr><th scope="row"><label for="pzso_' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>' . wp_kses( $field_html, self::allowed_html() ) . '</td></tr>';
	}

	/**
	 * Allowed form HTML for settings rows.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$attrs = array(
			'type'         => true,
			'class'        => true,
			'id'           => true,
			'name'         => true,
			'value'        => true,
			'placeholder'  => true,
			'min'          => true,
			'max'          => true,
			'step'         => true,
			'autocomplete' => true,
			'checked'      => true,
			'selected'     => true,
		);
		return array(
			'input'  => $attrs,
			'select' => $attrs,
			'option' => $attrs,
			'label'  => array( 'for' => true ),
			'p'      => array( 'class' => true ),
			'br'     => array(),
			'code'   => array(),
		);
	}

	/**
	 * Save settings.
	 */
	public static function save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'pinzell-sync-for-odoo' ) );
		}
		check_admin_referer( 'pzso_save' );
		$in = isset( $_POST['pzso'] ) && is_array( $_POST['pzso'] ) ? map_deep( wp_unslash( $_POST['pzso'] ), 'sanitize_text_field' ) : array();
		$s  = PZSO_Settings::sanitize( $in, PZSO_Settings::get() );
		$s  = apply_filters( 'pzso_sanitize_settings', $s, $in );
		PZSO_Settings::save( $s );
		wp_safe_redirect( admin_url( 'admin.php?page=pzso&updated=1' ) );
		exit;
	}

	/**
	 * Connection test.
	 */
	public static function test() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'pinzell-sync-for-odoo' ) );
		}
		check_admin_referer( 'pzso_test' );
		$res = PZSO_Sync::test_connection();
		if ( $res['ok'] ) {
			$s                 = PZSO_Settings::get();
			$s['odoo_major']   = (int) $res['version']['major'];
			$s['odoo_version'] = (string) $res['version']['version'];
			PZSO_Settings::save( $s );
		}
		update_option(
			'pzso_last_test',
			array(
				't'     => time(),
				'ok'    => $res['ok'],
				'lines' => $res['lines'],
			),
			false
		);
		PZSO_Log::add( $res['ok'] ? 'info' : 'error', 'Connection test: ' . implode( ' | ', $res['lines'] ) );
		wp_safe_redirect( admin_url( 'admin.php?page=pzso' ) );
		exit;
	}

	/**
	 * Diagnostic bundle (JSON download), with every secret removed and e-mails masked.
	 *
	 * @return array
	 */
	public static function bundle() {
		global $wp_version;
		$hpos = false;
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			$hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		}
		$data = array(
			'generated_gmt' => gmdate( 'c' ),
			'plugin'        => PZSO_VERSION,
			'pro'           => defined( 'PZSO_PRO_VERSION' ) ? PZSO_PRO_VERSION : '',
			'wordpress'     => $wp_version,
			'woocommerce'   => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'php'           => PHP_VERSION,
			'hpos'          => $hpos,
			'settings'      => PZSO_Settings::get(),
			'last_test'     => get_option( 'pzso_last_test', array() ),
			'log'           => PZSO_Log::all(),
		);
		return PZSO_Mapper::redact( apply_filters( 'pzso_diagnostics', $data ) );
	}

	/**
	 * Download handler.
	 */
	public static function diagnostics() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'pinzell-sync-for-odoo' ) );
		}
		check_admin_referer( 'pzso_diagnostics' );
		nocache_headers();
		header( 'Content-Disposition: attachment; filename=pinzell-sync-for-odoo-diagnostics-' . gmdate( 'Ymd-His' ) . '.json' );
		wp_send_json( self::bundle() );
	}

	/**
	 * Order meta box (classic and HPOS order screens).
	 */
	public static function meta_box() {
		foreach ( array( 'shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
			add_meta_box( 'pzso-odoo', __( 'Odoo', 'pinzell-sync-for-odoo' ), array( __CLASS__, 'render_box' ), $screen, 'side', 'default' );
		}
	}

	/**
	 * Meta box content.
	 *
	 * @param WP_Post|WC_Order $obj Post or order.
	 */
	public static function render_box( $obj ) {
		$order = ( $obj instanceof WC_Order ) ? $obj : wc_get_order( $obj->ID );
		if ( ! $order ) {
			return;
		}
		$id   = (int) $order->get_meta( '_pzso_odoo_id' );
		$last = get_transient( 'pzso_result_' . get_current_user_id() . '_' . $order->get_id() );
		if ( $id ) {
			/* translators: %s: Odoo order reference. */
			echo '<p>' . esc_html( sprintf( __( 'In Odoo as %s.', 'pinzell-sync-for-odoo' ), (string) $order->get_meta( '_pzso_odoo_name' ) ) ) . '</p>';
		}
		if ( is_array( $last ) ) {
			echo '<p><strong>' . esc_html( $last['title'] ) . '</strong></p><ul style="margin-left:1em;list-style:disc">';
			foreach ( (array) $last['lines'] as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ul>';
		}
		if ( ! PZSO_Settings::is_configured() ) {
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=pzso' ) ) . '">' . esc_html__( 'Connect Odoo first', 'pinzell-sync-for-odoo' ) . '</a></p>';
			return;
		}
		$base = admin_url( 'admin-post.php?action=pzso_order&order_id=' . $order->get_id() );
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( $base . '&do=preview', 'pzso_order_' . $order->get_id() ) ) . '">' . esc_html__( 'Preview (dry run)', 'pinzell-sync-for-odoo' ) . '</a> ';
		if ( ! $id ) {
			echo '<a class="button button-primary" href="' . esc_url( wp_nonce_url( $base . '&do=push', 'pzso_order_' . $order->get_id() ) ) . '">' . esc_html__( 'Send to Odoo', 'pinzell-sync-for-odoo' ) . '</a>';
		}
		echo '</p>';
	}

	/**
	 * Preview or push from the order screen.
	 */
	public static function order_action() {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		check_admin_referer( 'pzso_order_' . $order_id );
		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'pinzell-sync-for-odoo' ) );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'pinzell-sync-for-odoo' ) );
		}
		$dry = isset( $_GET['do'] ) && 'preview' === sanitize_key( wp_unslash( $_GET['do'] ) );
		try {
			$res   = PZSO_Sync::push( $order, $dry );
			$title = $dry ? __( 'Preview - nothing was written', 'pinzell-sync-for-odoo' ) : ( 'error' === $res['status'] ? __( 'Not sent', 'pinzell-sync-for-odoo' ) : __( 'Sent to Odoo', 'pinzell-sync-for-odoo' ) );
			$lines = array_merge( $res['plan'], $res['errors'], $res['warnings'] );
			if ( ! $dry && 'error' === $res['status'] ) {
				PZSO_Log::add( 'error', 'Order ' . $order->get_order_number() . ': ' . implode( ' ', $res['errors'] ), $order_id );
			}
		} catch ( PZSO_Odoo_Exception $e ) {
			$title = __( 'Odoo error', 'pinzell-sync-for-odoo' );
			$lines = array( $e->getMessage() );
			PZSO_Log::add( 'error', 'Order ' . $order->get_order_number() . ': ' . $e->getMessage(), $order_id );
		}
		set_transient(
			'pzso_result_' . get_current_user_id() . '_' . $order_id,
			array(
				'title' => $title,
				'lines' => $lines,
			),
			10 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}
}
