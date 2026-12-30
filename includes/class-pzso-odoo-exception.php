<?php
/**
 * Odoo client exception.
 *
 * @package pinzell-sync-for-odoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Error raised by the Odoo client. "retryable" is true for network errors, 408/429/5xx and concurrency errors.
 */
class PZSO_Odoo_Exception extends Exception {

	/**
	 * Whether a later retry may succeed.
	 *
	 * @var bool
	 */
	public $retryable = false;

	/**
	 * HTTP status (0 = network error or Odoo-level error).
	 *
	 * @var int
	 */
	public $http_code = 0;

	/**
	 * Constructor.
	 *
	 * @param string $message   Message.
	 * @param int    $http_code HTTP status.
	 * @param bool   $retryable Retryable.
	 */
	public function __construct( $message, $http_code = 0, $retryable = false ) {
		parent::__construct( $message );
		$this->http_code = (int) $http_code;
		$this->retryable = (bool) $retryable;
	}

	/**
	 * Build an exception. The message is plain text and is escaped wherever it is displayed.
	 *
	 * @param string $message   Message.
	 * @param int    $http_code HTTP status.
	 * @param bool   $retryable Retryable.
	 * @return PZSO_Odoo_Exception
	 */
	public static function make( $message, $http_code = 0, $retryable = false ) {
		return new self( (string) $message, (int) $http_code, (bool) $retryable );
	}
}
