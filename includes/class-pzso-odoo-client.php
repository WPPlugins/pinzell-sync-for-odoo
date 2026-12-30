<?php
/**
 * Minimal Odoo external API client (JSON-RPC for Odoo 14-19+, JSON-2 for Odoo 19+).
 *
 * @package pinzell-sync-for-odoo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the customer's own Odoo server. No data goes anywhere else.
 */
class PZSO_Odoo_Client {

	/**
	 * Settings: url, db, login, api_key, protocol (jsonrpc|json2).
	 *
	 * @var array
	 */
	private $cfg;

	/**
	 * HTTP callable: function( $url, $headers, $body, $timeout ) returning array( status, body ).
	 *
	 * @var callable
	 */
	private $http;

	/**
	 * Cached user id (JSON-RPC).
	 *
	 * @var int|null
	 */
	private $uid = null;

	/**
	 * Number of HTTP requests made (diagnostics and tests).
	 *
	 * @var int
	 */
	public $requests = 0;

	/**
	 * Constructor.
	 *
	 * @param array         $cfg  Connection settings.
	 * @param callable|null $http Optional HTTP transport (tests).
	 */
	public function __construct( array $cfg, $http = null ) {
		$this->cfg  = wp_parse_args(
			$cfg,
			array(
				'url'      => '',
				'db'       => '',
				'login'    => '',
				'api_key'  => '',
				'protocol' => 'jsonrpc',
			)
		);
		$this->http = is_callable( $http ) ? $http : array( __CLASS__, 'wp_http' );
	}

	/**
	 * Default transport using the WordPress HTTP API.
	 *
	 * @param string $url     URL.
	 * @param array  $headers Headers.
	 * @param string $body    JSON body.
	 * @param int    $timeout Timeout in seconds.
	 * @return array{0:int,1:string}
	 * @throws PZSO_Odoo_Exception On network error.
	 */
	public static function wp_http( $url, $headers, $body, $timeout ) {
		$res = wp_remote_post(
			$url,
			array(
				'timeout'     => $timeout,
				'headers'     => $headers,
				'body'        => $body,
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $res ) ) {
			$e = PZSO_Odoo_Exception::make( 'Network error: ' . $res->get_error_message(), 0, true );
			throw $e;
		}
		return array( (int) wp_remote_retrieve_response_code( $res ), (string) wp_remote_retrieve_body( $res ) );
	}

	/**
	 * Transient HTTP statuses.
	 *
	 * @param int $code HTTP status.
	 * @return bool
	 */
	public static function is_retryable_status( $code ) {
		$code = (int) $code;
		return 0 === $code || 408 === $code || 425 === $code || 429 === $code || $code >= 500;
	}

	/**
	 * Base URL without trailing slash.
	 *
	 * @return string
	 */
	public function base_url() {
		return untrailingslashit( trim( (string) $this->cfg['url'] ) );
	}

	/**
	 * POST JSON and decode.
	 *
	 * @param string $path    Path (starts with /).
	 * @param mixed  $payload Payload.
	 * @param array  $headers Extra headers.
	 * @return mixed
	 * @throws PZSO_Odoo_Exception On HTTP or decoding error.
	 */
	private function post( $path, $payload, $headers = array() ) {
		if ( '' === $this->base_url() || ! preg_match( '#^https?://#i', $this->base_url() ) ) {
			$e = PZSO_Odoo_Exception::make( 'The Odoo URL is missing or invalid.', 0, false );
			throw $e;
		}
		++$this->requests;
		$headers             = array_merge(
			array(
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
				'User-Agent'   => 'pinzell-sync-for-odoo/' . ( defined( 'PZSO_VERSION' ) ? PZSO_VERSION : 'dev' ),
			),
			$headers
		);
		list( $code, $body ) = call_user_func( $this->http, $this->base_url() . $path, $headers, wp_json_encode( $payload ), 20 );
		if ( $code < 200 || $code >= 300 ) {
			$retry = self::is_retryable_status( $code );
			if ( 401 === (int) $code || 403 === (int) $code ) {
				$retry = false;
			}
			$e = PZSO_Odoo_Exception::make( sprintf( 'HTTP %d from Odoo %s', (int) $code, self::error_excerpt( $body ) ), (int) $code, $retry );
			throw $e;
		}
		$data = json_decode( (string) $body, true );
		if ( null === $data && 'null' !== trim( (string) $body ) ) {
			$e = PZSO_Odoo_Exception::make( 'Odoo returned a response that is not JSON (check the URL).', (int) $code, false );
			throw $e;
		}
		return $data;
	}

	/**
	 * Short error text from a JSON-2 error body.
	 *
	 * @param string $body Body.
	 * @return string
	 */
	private static function error_excerpt( $body ) {
		$data = json_decode( (string) $body, true );
		if ( is_array( $data ) && isset( $data['message'] ) ) {
			return '(' . substr( (string) $data['message'], 0, 200 ) . ')';
		}
		return '';
	}

	/**
	 * JSON-RPC call with error mapping.
	 *
	 * @param string $path   Path.
	 * @param array  $params Params.
	 * @return mixed
	 * @throws PZSO_Odoo_Exception On Odoo error.
	 */
	private function rpc( $path, $params ) {
		$data = $this->post(
			$path,
			array(
				'jsonrpc' => '2.0',
				'method'  => 'call',
				'params'  => $params,
				'id'      => $this->requests + 1,
			)
		);
		if ( is_array( $data ) && isset( $data['error'] ) ) {
			$err  = $data['error'];
			$name = isset( $err['data']['name'] ) ? (string) $err['data']['name'] : '';
			$msg  = isset( $err['data']['message'] ) ? (string) $err['data']['message'] : ( isset( $err['message'] ) ? (string) $err['message'] : 'Odoo error' );
			$tmp  = (bool) preg_match( '/SerializationFailure|concurrent update|could not serialize|LockNotAvailable|TransactionRollbackError/i', $name . ' ' . $msg );
			$e    = PZSO_Odoo_Exception::make( trim( $msg . ( $name ? ' [' . $name . ']' : '' ) ), 0, $tmp );
			throw $e;
		}
		return is_array( $data ) && array_key_exists( 'result', $data ) ? $data['result'] : null;
	}

	/**
	 * Server version: array( 'version' => '18.0', 'major' => 18 ).
	 *
	 * @return array
	 */
	public function version() {
		if ( 'json2' === $this->cfg['protocol'] ) {
			$res = $this->rpc( '/web/version', new stdClass() );
		} else {
			$res = $this->rpc(
				'/jsonrpc',
				array(
					'service' => 'common',
					'method'  => 'version',
					'args'    => array(),
				)
			);
		}
		$info = is_array( $res ) && isset( $res['server_version_info'] ) ? (array) $res['server_version_info'] : array();
		return array(
			'version' => is_array( $res ) && isset( $res['server_version'] ) ? (string) $res['server_version'] : '',
			'major'   => isset( $info[0] ) ? (int) $info[0] : 0,
			'edition' => isset( $info[5] ) ? (string) $info[5] : '',
		);
	}

	/**
	 * Authenticate (JSON-RPC) or validate the key (JSON-2). Returns the user id (0 for JSON-2).
	 *
	 * @return int
	 * @throws PZSO_Odoo_Exception When the credentials are refused.
	 */
	public function authenticate() {
		if ( 'json2' === $this->cfg['protocol'] ) {
			$this->json2( 'res.users', 'context_get', new stdClass() );
			return 0;
		}
		if ( null !== $this->uid ) {
			return $this->uid;
		}
		$uid = $this->rpc(
			'/jsonrpc',
			array(
				'service' => 'common',
				'method'  => 'authenticate',
				'args'    => array( $this->cfg['db'], $this->cfg['login'], $this->cfg['api_key'], new stdClass() ),
			)
		);
		if ( ! is_int( $uid ) || $uid <= 0 ) {
			$e = PZSO_Odoo_Exception::make( 'Odoo refused the database, login or API key.', 401, false );
			throw $e;
		}
		$this->uid = $uid;
		return $uid;
	}

	/**
	 * JSON-2 call (Odoo 19+): POST /json/2/<model>/<method> with named arguments.
	 *
	 * @param string $model  Model.
	 * @param string $method Method.
	 * @param mixed  $named  Named arguments.
	 * @return mixed
	 */
	private function json2( $model, $method, $named ) {
		$headers = array( 'Authorization' => 'bearer ' . $this->cfg['api_key'] );
		if ( '' !== (string) $this->cfg['db'] ) {
			$headers['X-Odoo-Database'] = (string) $this->cfg['db'];
		}
		return $this->post( '/json/2/' . rawurlencode( $model ) . '/' . rawurlencode( $method ), $named, $headers );
	}

	/**
	 * JSON-RPC execute_kw.
	 *
	 * @param string $model  Model.
	 * @param string $method Method.
	 * @param array  $args   Positional args.
	 * @param array  $kwargs Keyword args.
	 * @return mixed
	 */
	private function execute_kw( $model, $method, $args, $kwargs = array() ) {
		$uid = $this->authenticate();
		return $this->rpc(
			'/jsonrpc',
			array(
				'service' => 'object',
				'method'  => 'execute_kw',
				'args'    => array( $this->cfg['db'], $uid, $this->cfg['api_key'], $model, $method, $args, empty( $kwargs ) ? new stdClass() : $kwargs ),
			)
		);
	}

	/**
	 * Search and read.
	 *
	 * @param string $model  Model.
	 * @param array  $domain Domain.
	 * @param array  $fields Fields.
	 * @param int    $limit  Limit (0 = none).
	 * @return array
	 */
	public function search_read( $model, array $domain, array $fields, $limit = 0 ) {
		$kw = array( 'fields' => $fields );
		if ( $limit > 0 ) {
			$kw['limit'] = (int) $limit;
		}
		if ( 'json2' === $this->cfg['protocol'] ) {
			$res = $this->json2( $model, 'search_read', array_merge( array( 'domain' => $domain ), $kw ) );
		} else {
			$res = $this->execute_kw( $model, 'search_read', array( $domain ), $kw );
		}
		return is_array( $res ) ? $res : array();
	}

	/**
	 * Create one record and return its id.
	 *
	 * @param string $model Model.
	 * @param array  $vals  Values.
	 * @return int
	 * @throws PZSO_Odoo_Exception When Odoo returns no id.
	 */
	public function create( $model, array $vals ) {
		if ( 'json2' === $this->cfg['protocol'] ) {
			$res = $this->json2( $model, 'create', array( 'vals_list' => array( $vals ) ) );
		} else {
			$res = $this->execute_kw( $model, 'create', array( array( $vals ) ) );
		}
		$id = is_array( $res ) ? (int) reset( $res ) : (int) $res;
		if ( $id <= 0 ) {
			$e = PZSO_Odoo_Exception::make( 'Odoo did not return the id of the new ' . $model . '.', 0, false );
			throw $e;
		}
		return $id;
	}

	/**
	 * Write values on records.
	 *
	 * @param string $model Model.
	 * @param int[]  $ids   Ids.
	 * @param array  $vals  Values.
	 * @return bool
	 */
	public function write( $model, array $ids, array $vals ) {
		if ( 'json2' === $this->cfg['protocol'] ) {
			return (bool) $this->json2(
				$model,
				'write',
				array(
					'ids'  => array_map( 'intval', $ids ),
					'vals' => $vals,
				)
			);
		}
		return (bool) $this->execute_kw( $model, 'write', array( array_map( 'intval', $ids ), $vals ) );
	}

	/**
	 * Call a public method on records (for example action_confirm).
	 *
	 * @param string $model  Model.
	 * @param string $method Method.
	 * @param int[]  $ids    Ids.
	 * @return mixed
	 */
	public function call_method( $model, $method, array $ids ) {
		if ( 'json2' === $this->cfg['protocol'] ) {
			return $this->json2( $model, $method, array( 'ids' => array_map( 'intval', $ids ) ) );
		}
		return $this->execute_kw( $model, $method, array( array_map( 'intval', $ids ) ) );
	}
}
