<?php
/**
 * Fixed-window rate limiter for the public beacon endpoint.
 *
 * @package ReactWoo_AI_Insights
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counter storage. Production uses the object cache or a short transient; tests use an array.
 */
interface RWAI_Counter_Store {

	/**
	 * Increment a counter that expires after $ttl seconds and return its new value.
	 *
	 * @param string $key Key.
	 * @param int    $ttl Seconds.
	 * @return int
	 */
	public function incr( $key, $ttl );
}

/**
 * Per-client and global limits per minute. A blocked client does not consume the global budget.
 */
final class RWAI_Rate_Limiter {

	public const WINDOW = 60;

	/**
	 * Counter storage.
	 *
	 * @var RWAI_Counter_Store
	 */
	private $store;

	/**
	 * Allowed requests per client per window.
	 *
	 * @var int
	 */
	private $per_client;

	/**
	 * Allowed requests across all clients per window.
	 *
	 * @var int
	 */
	private $global;

	/**
	 * Constructor.
	 *
	 * @param RWAI_Counter_Store $store      Storage.
	 * @param int                $per_client Per-client limit.
	 * @param int                $global     Global limit.
	 */
	public function __construct( RWAI_Counter_Store $store, $per_client = 60, $global = 600 ) {
		$this->store      = $store;
		$this->per_client = max( 1, (int) $per_client );
		$this->global     = max( 1, (int) $global );
	}

	/**
	 * Count one request and say whether it may proceed.
	 *
	 * @param string $client_key Hashed client key.
	 * @param int    $now        Unix time.
	 * @return array{allowed: bool, retry_after: int, scope: string}
	 */
	public function hit( $client_key, $now ) {
		$window      = (int) floor( $now / self::WINDOW );
		$retry_after = max( 1, ( $window + 1 ) * self::WINDOW - (int) $now );

		if ( $this->store->incr( 'rwai_rl_c_' . $client_key . '_' . $window, self::WINDOW * 2 ) > $this->per_client ) {
			return array(
				'allowed'     => false,
				'retry_after' => $retry_after,
				'scope'       => 'client',
			);
		}
		if ( $this->store->incr( 'rwai_rl_g_' . $window, self::WINDOW * 2 ) > $this->global ) {
			return array(
				'allowed'     => false,
				'retry_after' => $retry_after,
				'scope'       => 'global',
			);
		}
		return array(
			'allowed'     => true,
			'retry_after' => 0,
			'scope'       => '',
		);
	}
}

/**
 * Counter store for WordPress: atomic with a persistent object cache, a short transient otherwise.
 */
final class RWAI_WP_Counter_Store implements RWAI_Counter_Store {

	/**
	 * Increment.
	 *
	 * @param string $key Key.
	 * @param int    $ttl Seconds.
	 * @return int
	 */
	public function incr( $key, $ttl ) {
		if ( wp_using_ext_object_cache() ) {
			$n = wp_cache_incr( $key, 1, 'rwai' );
			if ( false === $n ) {
				wp_cache_add( $key, 1, 'rwai', $ttl );
				return 1;
			}
			return (int) $n;
		}
		// Without a persistent cache a transient is the only shared store. The race is harmless: a limit is approximate.
		$n = (int) get_transient( $key ) + 1;
		set_transient( $key, $n, $ttl );
		return $n;
	}
}
