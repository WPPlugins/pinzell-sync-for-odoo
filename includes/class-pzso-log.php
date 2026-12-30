<?php
/**
 * Small activity log (last 100 entries, not autoloaded).
 *
 * @package pinzell-sync-for-odoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Activity log.
 */
class PZSO_Log {

	const OPTION = 'pzso_log';
	const MAX    = 100;

	/**
	 * Merge new entries (newest first) and trim.
	 *
	 * @param array $log     Current log.
	 * @param array $entry   New entry.
	 * @param int   $max_len Max entries.
	 * @return array
	 */
	public static function merge( array $log, array $entry, $max_len = self::MAX ) {
		array_unshift( $log, $entry );
		return array_slice( $log, 0, $max_len );
	}

	/**
	 * Add an entry.
	 *
	 * @param string $level   info|warning|error.
	 * @param string $message Message.
	 * @param int    $order   Order id.
	 */
	public static function add( $level, $message, $order = 0 ) {
		$log = get_option( self::OPTION, array() );
		update_option(
			self::OPTION,
			self::merge(
				is_array( $log ) ? $log : array(),
				array(
					't' => time(),
					'l' => (string) $level,
					'm' => substr( (string) $message, 0, 500 ),
					'o' => (int) $order,
				)
			),
			false
		);
	}

	/**
	 * Entries.
	 *
	 * @param int $limit Limit.
	 * @return array
	 */
	public static function all( $limit = self::MAX ) {
		$log = get_option( self::OPTION, array() );
		return array_slice( is_array( $log ) ? $log : array(), 0, $limit );
	}
}
