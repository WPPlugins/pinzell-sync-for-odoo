<?php
/**
 * Order and customer push (Woo -> Odoo) with dry-run preview.
 *
 * @package pinzell-sync-for-odoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sync engine.
 */
class PZSO_Sync {

	/**
	 * Site host (part of the idempotency key).
	 *
	 * @return string
	 */
	public static function host() {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * Plain array describing a WooCommerce order.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function order_payload( $order ) {
		$items = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$product = $item->get_product();
			$total   = (float) $item->get_total();
			$items[] = array(
				'name'     => $item->get_name(),
				'sku'      => $product ? (string) $product->get_sku() : '',
				'qty'      => (float) $item->get_quantity(),
				'total'    => $total,
				'tax_rate' => $total > 0 ? round( (float) $item->get_total_tax() / $total * 100, 2 ) : null,
			);
		}
		$fees = array();
		foreach ( $order->get_items( 'fee' ) as $fee ) {
			$total  = (float) $fee->get_total();
			$fees[] = array(
				'name'     => $fee->get_name(),
				'sku'      => '',
				'qty'      => 1,
				'total'    => $total,
				'tax_rate' => $total > 0 ? round( (float) $fee->get_total_tax() / $total * 100, 2 ) : null,
			);
		}
		$ship    = (float) $order->get_shipping_total();
		$created = $order->get_date_created();
		return array(
			'id'                => $order->get_id(),
			'number'            => (string) $order->get_order_number(),
			'currency'          => $order->get_currency(),
			'date_gmt'          => $created ? gmdate( 'Y-m-d H:i:s', $created->getTimestamp() ) : '',
			'customer_note'     => (string) $order->get_customer_note(),
			'customer'          => array(
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
				'company'    => $order->get_billing_company(),
				'email'      => $order->get_billing_email(),
				'phone'      => $order->get_billing_phone(),
				'address_1'  => $order->get_billing_address_1(),
				'address_2'  => $order->get_billing_address_2(),
				'city'       => $order->get_billing_city(),
				'postcode'   => $order->get_billing_postcode(),
				'country'    => $order->get_billing_country(),
				'vat'        => (string) apply_filters( 'pzso_customer_vat', (string) $order->get_meta( '_billing_vat' ), $order ),
			),
			'items'             => $items,
			'fees'              => $fees,
			'shipping_total'    => $ship,
			'shipping_method'   => $order->get_shipping_method(),
			'shipping_tax_rate' => $ship > 0 ? round( (float) $order->get_shipping_tax() / $ship * 100, 2 ) : null,
		);
	}

	/**
	 * Push one order. With $dry_run nothing is written in Odoo nor in WooCommerce: only read calls are made.
	 *
	 * Result: status (created|exists|dry_run|error), odoo_id, odoo_name, plan[], errors[], warnings[].
	 *
	 * @param WC_Order              $order   Order.
	 * @param bool                  $dry_run Dry run.
	 * @param PZSO_Odoo_Client|null $client  Client (tests).
	 * @return array
	 * @throws PZSO_Odoo_Exception On connection or Odoo errors (callers decide about retries).
	 */
	public static function push( $order, $dry_run = false, $client = null ) {
		$s      = PZSO_Settings::get();
		$client = $client ? $client : PZSO_Settings::client();
		$key    = PZSO_Mapper::order_key( self::host(), $order->get_id() );
		$res    = array(
			'status'    => $dry_run ? 'dry_run' : 'created',
			'odoo_id'   => 0,
			'odoo_name' => '',
			'key'       => $key,
			'plan'      => array(),
			'errors'    => array(),
			'warnings'  => array(),
		);
		$known  = (int) $order->get_meta( '_pzso_odoo_id' );
		if ( $known && ! $dry_run ) {
			$res['status']    = 'exists';
			$res['odoo_id']   = $known;
			$res['odoo_name'] = (string) $order->get_meta( '_pzso_odoo_name' );
			return $res;
		}
		$found = $client->search_read( 'sale.order', array( array( 'origin', '=', $key ) ), array( 'id', 'name' ), 1 );
		if ( ! empty( $found ) ) {
			$res['status']    = $dry_run ? 'dry_run' : 'exists';
			$res['odoo_id']   = (int) $found[0]['id'];
			$res['odoo_name'] = (string) $found[0]['name'];
			$res['plan'][]    = sprintf( 'Skip: already in Odoo as %s (idempotency key %s).', $res['odoo_name'], $key );
			if ( ! $dry_run ) {
				self::remember( $order, $res['odoo_id'], $res['odoo_name'] );
			}
			return $res;
		}
		$payload    = self::order_payload( $order );
		$customer   = $payload['customer'];
		$partner_id = 0;
		$domain     = PZSO_Mapper::partner_domain( $customer );
		if ( null !== $domain ) {
			$p = $client->search_read( 'res.partner', $domain, array( 'id', 'name' ), 1 );
			if ( ! empty( $p ) ) {
				$partner_id    = (int) $p[0]['id'];
				$res['plan'][] = sprintf( 'Use existing contact #%d %s.', $partner_id, $p[0]['name'] );
			}
		}
		$country_id = 0;
		if ( ! $partner_id && '' !== (string) $customer['country'] ) {
			$c          = $client->search_read( 'res.country', array( array( 'code', '=', strtoupper( $customer['country'] ) ) ), array( 'id' ), 1 );
			$country_id = empty( $c ) ? 0 : (int) $c[0]['id'];
		}
		$pvals = PZSO_Mapper::partner_vals( $customer, $country_id );
		if ( ! $partner_id ) {
			$res['plan'][] = sprintf( 'Create contact "%s".', $pvals['name'] );
		}
		$skus     = array_values( array_unique( array_filter( wp_list_pluck( $payload['items'], 'sku' ) ) ) );
		$products = array();
		if ( ! empty( $skus ) ) {
			foreach ( $client->search_read( 'product.product', array( array( 'default_code', 'in', $skus ) ), array( 'id', 'default_code' ) ) as $row ) {
				$products[ (string) $row['default_code'] ] = (int) $row['id'];
			}
		}
		$opt             = apply_filters(
			'pzso_order_options',
			array(
				'fallback_product_id' => (int) $s['fallback_product_id'],
				'shipping_product_id' => (int) $s['shipping_product_id'],
				'odoo_major'          => (int) $s['odoo_major'] ? (int) $s['odoo_major'] : 18,
				'key'                 => $key,
				'tax_map'             => array(),
			),
			$client,
			$order
		);
		$mapped          = PZSO_Mapper::order_vals( $payload, $partner_id ? $partner_id : 0, $products, $opt );
		$res['errors']   = $mapped['errors'];
		$res['warnings'] = $mapped['warnings'];
		$res['plan'][]   = sprintf( 'Create quotation with %d line(s), reference "%s".', count( $mapped['vals']['order_line'] ), $mapped['vals']['client_order_ref'] );
		if ( ! empty( $mapped['errors'] ) ) {
			$res['status'] = $dry_run ? 'dry_run' : 'error';
			return $res;
		}
		if ( $dry_run ) {
			return $res;
		}
		if ( ! $partner_id ) {
			$partner_id = $client->create( 'res.partner', $pvals );
		}
		$mapped['vals']['partner_id'] = $partner_id;
		$vals                         = apply_filters( 'pzso_order_vals', $mapped['vals'], $order, $payload );
		$id                           = $client->create( 'sale.order', $vals );
		$row                          = $client->search_read( 'sale.order', array( array( 'id', '=', $id ) ), array( 'name' ), 1 );
		$res['odoo_id']               = $id;
		$res['odoo_name']             = empty( $row ) ? '#' . $id : (string) $row[0]['name'];
		self::remember( $order, $id, $res['odoo_name'] );
		/* translators: %s: Odoo order reference, for example S00012. */
		$order->add_order_note( sprintf( __( 'Sent to Odoo as %s.', 'pinzell-sync-for-odoo' ), $res['odoo_name'] ) );
		PZSO_Log::add( 'info', sprintf( 'Order %s sent to Odoo as %s.', $payload['number'], $res['odoo_name'] ), $order->get_id() );
		do_action( 'pzso_order_created', $order, $id, $client, $s );
		return $res;
	}

	/**
	 * Store the Odoo id on the order (HPOS compatible meta API).
	 *
	 * @param WC_Order $order Order.
	 * @param int      $id    Odoo id.
	 * @param string   $name  Odoo name.
	 */
	public static function remember( $order, $id, $name ) {
		$order->update_meta_data( '_pzso_odoo_id', (int) $id );
		$order->update_meta_data( '_pzso_odoo_name', (string) $name );
		$order->update_meta_data( '_pzso_synced_at', time() );
		$order->save();
	}

	/**
	 * Connection test: version + authentication + read access to the models used.
	 *
	 * @param PZSO_Odoo_Client|null $client Client.
	 * @return array{ok:bool,lines:string[],version:array}
	 */
	public static function test_connection( $client = null ) {
		$client = $client ? $client : PZSO_Settings::client();
		$lines  = array();
		$ver    = array(
			'version' => '',
			'major'   => 0,
		);
		try {
			$ver     = $client->version();
			$lines[] = 'OK Odoo version ' . $ver['version'];
			$client->authenticate();
			$lines[] = 'OK API key accepted';
			foreach ( array( 'res.partner', 'sale.order', 'product.product' ) as $model ) {
				$client->search_read( $model, array(), array( 'id' ), 1 );
				$lines[] = 'OK read access to ' . $model;
			}
			return array(
				'ok'      => true,
				'lines'   => $lines,
				'version' => $ver,
			);
		} catch ( PZSO_Odoo_Exception $e ) {
			$lines[] = 'FAIL ' . $e->getMessage();
			if ( 404 === $e->http_code ) {
				$lines[] = 'HINT External API not reachable. Odoo Online needs the Custom plan; Odoo.sh and self-hosted Odoo work on any plan.';
			}
			return array(
				'ok'      => false,
				'lines'   => $lines,
				'version' => $ver,
			);
		}
	}
}
