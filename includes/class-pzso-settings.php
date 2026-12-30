<?php
/**
 * Settings storage.
 *
 * @package pinzell-sync-for-odoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings (one option, not autoloaded). The API key can also come from the PZSO_ODOO_API_KEY constant.
 */
class PZSO_Settings {

	const OPTION = 'pzso_settings';

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'url'                 => '',
			'db'                  => '',
			'login'               => '',
			'api_key'             => '',
			'protocol'            => 'jsonrpc',
			'fallback_product_id' => 0,
			'shipping_product_id' => 0,
			'odoo_major'          => 0,
			'odoo_version'        => '',
		);
	}

	/**
	 * Current settings.
	 *
	 * @return array
	 */
	public static function get() {
		$s = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		if ( defined( 'PZSO_ODOO_API_KEY' ) && '' !== (string) constant( 'PZSO_ODOO_API_KEY' ) ) {
			$s['api_key'] = (string) constant( 'PZSO_ODOO_API_KEY' );
		}
		return $s;
	}

	/**
	 * Clean submitted values. An empty API key keeps the stored one (the key is never printed back).
	 *
	 * @param array $in  Submitted values (already unslashed).
	 * @param array $old Stored values.
	 * @return array
	 */
	public static function sanitize( array $in, array $old ) {
		$out             = wp_parse_args( $old, self::defaults() );
		$out['url']      = isset( $in['url'] ) ? untrailingslashit( esc_url_raw( trim( (string) $in['url'] ), array( 'https', 'http' ) ) ) : $out['url'];
		$out['db']       = isset( $in['db'] ) ? sanitize_text_field( (string) $in['db'] ) : $out['db'];
		$out['login']    = isset( $in['login'] ) ? sanitize_text_field( (string) $in['login'] ) : $out['login'];
		$out['protocol'] = ( isset( $in['protocol'] ) && 'json2' === $in['protocol'] ) ? 'json2' : 'jsonrpc';
		if ( isset( $in['api_key'] ) && '' !== trim( (string) $in['api_key'] ) ) {
			$out['api_key'] = sanitize_text_field( (string) $in['api_key'] );
		}
		foreach ( array( 'fallback_product_id', 'shipping_product_id' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$out[ $k ] = absint( $in[ $k ] );
			}
		}
		return $out;
	}

	/**
	 * Save.
	 *
	 * @param array $s Settings.
	 */
	public static function save( array $s ) {
		update_option( self::OPTION, wp_parse_args( $s, self::defaults() ), false );
	}

	/**
	 * Odoo client built from the settings.
	 *
	 * @param callable|null $http Optional HTTP transport.
	 * @return PZSO_Odoo_Client
	 */
	public static function client( $http = null ) {
		return new PZSO_Odoo_Client( self::get(), null !== $http ? $http : apply_filters( 'pzso_odoo_http', null ) );
	}

	/**
	 * Whether a connection is configured.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		$s = self::get();
		return '' !== $s['url'] && '' !== $s['api_key'] && ( 'json2' === $s['protocol'] || ( '' !== $s['db'] && '' !== $s['login'] ) );
	}
}
