<?php
/**
 * Pure mapping logic between WooCommerce order data and Odoo values (no WordPress calls, unit tested).
 *
 * @package pinzell-sync-for-odoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Maps plain arrays. Inputs come from PZSO_Sync::order_payload().
 */
class PZSO_Mapper {

	/**
	 * Idempotency key stored in sale.order "origin": the same Woo order can never create two Odoo orders.
	 *
	 * @param string $host     Site host.
	 * @param int    $order_id Woo order id.
	 * @return string
	 */
	public static function order_key( $host, $order_id ) {
		return 'woo:' . strtolower( preg_replace( '/[^A-Za-z0-9.\-]/', '', (string) $host ) ) . ':' . (int) $order_id;
	}

	/**
	 * Odoo domain that finds the existing contact: VAT first, then e-mail. Null when there is nothing to match on.
	 *
	 * @param array $c Customer.
	 * @return array|null
	 */
	public static function partner_domain( array $c ) {
		$vat = isset( $c['vat'] ) ? strtoupper( preg_replace( '/\s+/', '', (string) $c['vat'] ) ) : '';
		if ( '' !== $vat ) {
			return array( array( 'vat', '=', $vat ) );
		}
		$email = isset( $c['email'] ) ? strtolower( trim( (string) $c['email'] ) ) : '';
		if ( '' !== $email ) {
			return array( array( 'email', '=ilike', $email ) );
		}
		return null;
	}

	/**
	 * res.partner values.
	 *
	 * @param array    $c          Customer.
	 * @param int|bool $country_id Odoo country id or false.
	 * @return array
	 */
	public static function partner_vals( array $c, $country_id = false ) {
		$c    = array_merge(
			array_fill_keys( array( 'first_name', 'last_name', 'company', 'email', 'phone', 'address_1', 'address_2', 'city', 'postcode', 'vat' ), '' ),
			$c
		);
		$name = trim( $c['first_name'] . ' ' . $c['last_name'] );
		$vals = array(
			'name'          => '' !== $c['company'] ? $c['company'] : ( '' !== $name ? $name : $c['email'] ),
			'email'         => strtolower( trim( $c['email'] ) ),
			'phone'         => $c['phone'],
			'street'        => $c['address_1'],
			'street2'       => $c['address_2'],
			'city'          => $c['city'],
			'zip'           => $c['postcode'],
			'is_company'    => '' !== $c['company'],
			'customer_rank' => 1,
		);
		if ( '' !== $c['vat'] ) {
			$vals['vat'] = strtoupper( preg_replace( '/\s+/', '', $c['vat'] ) );
		}
		if ( $country_id ) {
			$vals['country_id'] = (int) $country_id;
		}
		return array_filter(
			$vals,
			static function ( $v ) {
				return '' !== $v && null !== $v;
			}
		);
	}

	/**
	 * Name of the taxes field on sale.order.line (renamed in Odoo 19).
	 *
	 * @param int $major Odoo major version.
	 * @return string
	 */
	public static function tax_field( $major ) {
		return (int) $major >= 19 ? 'tax_ids' : 'tax_id';
	}

	/**
	 * sale.order values. Returns array( 'vals' => array, 'errors' => string[], 'warnings' => string[] ).
	 *
	 * Options: fallback_product_id, shipping_product_id, tax_map (rate => Odoo tax id, Pro), odoo_major, key.
	 *
	 * @param array $o          Order payload.
	 * @param int   $partner_id Odoo partner id.
	 * @param array $products   SKU => Odoo product.product id.
	 * @param array $opt        Options.
	 * @return array
	 */
	public static function order_vals( array $o, $partner_id, array $products, array $opt ) {
		$opt      = array_merge(
			array(
				'fallback_product_id' => 0,
				'shipping_product_id' => 0,
				'tax_map'             => array(),
				'odoo_major'          => 18,
				'key'                 => '',
			),
			$opt
		);
		$errors   = array();
		$warnings = array();
		$lines    = array();
		$tax_f    = self::tax_field( $opt['odoo_major'] );
		$items    = isset( $o['items'] ) ? (array) $o['items'] : array();
		if ( isset( $o['fees'] ) ) {
			$items = array_merge( $items, (array) $o['fees'] );
		}
		foreach ( $items as $it ) {
			$it  = array_merge(
				array(
					'name'     => '',
					'sku'      => '',
					'qty'      => 1,
					'total'    => 0,
					'tax_rate' => null,
				),
				$it
			);
			$qty = (float) $it['qty'];
			$pid = ( '' !== (string) $it['sku'] && isset( $products[ $it['sku'] ] ) ) ? (int) $products[ $it['sku'] ] : 0;
			if ( ! $pid && $opt['fallback_product_id'] ) {
				$pid        = (int) $opt['fallback_product_id'];
				$warnings[] = sprintf( 'SKU "%s" not found in Odoo: fallback product used for "%s".', $it['sku'], $it['name'] );
			}
			if ( ! $pid ) {
				$errors[] = sprintf( 'SKU "%s" (%s) not found in Odoo and no fallback product is set.', $it['sku'], $it['name'] );
				continue;
			}
			if ( $qty <= 0 ) {
				$qty = 1;
			}
			$line = array(
				'product_id'      => $pid,
				'name'            => (string) $it['name'],
				'product_uom_qty' => $qty,
				'price_unit'      => round( (float) $it['total'] / $qty, 6 ),
			);
			self::apply_tax( $line, $it['tax_rate'], $opt['tax_map'], $tax_f, $warnings );
			$lines[] = array( 0, 0, $line );
		}
		$ship = isset( $o['shipping_total'] ) ? (float) $o['shipping_total'] : 0.0;
		if ( $ship > 0 ) {
			$label = isset( $o['shipping_method'] ) && '' !== $o['shipping_method'] ? (string) $o['shipping_method'] : 'Shipping';
			if ( $opt['shipping_product_id'] ) {
				$line = array(
					'product_id'      => (int) $opt['shipping_product_id'],
					'name'            => $label,
					'product_uom_qty' => 1,
					'price_unit'      => round( $ship, 6 ),
				);
				self::apply_tax( $line, isset( $o['shipping_tax_rate'] ) ? $o['shipping_tax_rate'] : null, $opt['tax_map'], $tax_f, $warnings );
				$lines[] = array( 0, 0, $line );
			} else {
				$lines[]    = array(
					0,
					0,
					array(
						'display_type' => 'line_note',
						'name'         => sprintf( '%s: %s %s', $label, number_format( $ship, 2, '.', '' ), isset( $o['currency'] ) ? $o['currency'] : '' ),
					),
				);
				$warnings[] = 'No shipping product set: shipping added as a note line, not as an amount.';
			}
		}
		if ( empty( $lines ) && empty( $errors ) ) {
			$errors[] = 'The order has no lines.';
		}
		$vals = array(
			'partner_id'       => (int) $partner_id,
			'client_order_ref' => 'WooCommerce #' . ( isset( $o['number'] ) ? $o['number'] : '' ),
			'origin'           => (string) $opt['key'],
			'order_line'       => $lines,
		);
		if ( ! empty( $o['date_gmt'] ) ) {
			$vals['date_order'] = (string) $o['date_gmt'];
		}
		if ( ! empty( $o['customer_note'] ) ) {
			$vals['note'] = (string) $o['customer_note'];
		}
		return array(
			'vals'     => $vals,
			'errors'   => $errors,
			'warnings' => $warnings,
		);
	}

	/**
	 * Add the mapped Odoo tax to a line (Pro passes a tax map; Free keeps the product taxes defined in Odoo).
	 *
	 * @param array      $line     Line values (by reference).
	 * @param float|null $rate     Tax rate in percent.
	 * @param array      $map      Rate => tax id.
	 * @param string     $field    Tax field name.
	 * @param string[]   $warnings Warnings (by reference).
	 */
	private static function apply_tax( array &$line, $rate, array $map, $field, array &$warnings ) {
		if ( empty( $map ) || null === $rate ) {
			return;
		}
		$key = self::rate_key( $rate );
		if ( isset( $map[ $key ] ) ) {
			$line[ $field ] = array( array( 6, 0, array( (int) $map[ $key ] ) ) );
		} elseif ( 0.0 === (float) $rate ) {
			$line[ $field ] = array( array( 6, 0, array() ) );
		} else {
			$warnings[] = sprintf( 'No Odoo sales tax of %s%% found: product default taxes kept.', $key );
		}
	}

	/**
	 * Normalised tax rate key, for example 21.0 -> "21", 5.5 -> "5.5".
	 *
	 * @param float $rate Rate.
	 * @return string
	 */
	public static function rate_key( $rate ) {
		return rtrim( rtrim( number_format( round( (float) $rate, 2 ), 2, '.', '' ), '0' ), '.' );
	}

	/**
	 * Keys whose values are always removed from diagnostics.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function is_secret_key( $key ) {
		return (bool) preg_match( '/pass|secret|token|api_?key|authori[sz]ation|cookie|licen[cs]e_?key|^key$/i', (string) $key );
	}

	/**
	 * Recursively redact secrets and mask e-mail addresses (diagnostic bundle).
	 *
	 * @param mixed  $data Data.
	 * @param string $key  Current key.
	 * @return mixed
	 */
	public static function redact( $data, $key = '' ) {
		if ( '' !== (string) $key && self::is_secret_key( $key ) ) {
			return ( '' === $data || null === $data ) ? '' : '[redacted]';
		}
		if ( is_array( $data ) ) {
			$out = array();
			foreach ( $data as $k => $v ) {
				$out[ $k ] = self::redact( $v, is_string( $k ) ? $k : '' );
			}
			return $out;
		}
		if ( is_string( $data ) ) {
			$data = preg_replace_callback(
				'/([A-Za-z0-9._%+\-])[A-Za-z0-9._%+\-]*@([A-Za-z0-9.\-]+\.[A-Za-z]{2,})/',
				static function ( $m ) {
					return $m[1] . '***@' . $m[2];
				},
				$data
			);
			return preg_replace( '/(bearer\s+)[A-Za-z0-9._\-]+/i', '$1[redacted]', $data );
		}
		return $data;
	}
}
