<?php

namespace ArloTraining;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class CacheControl {
	const DEFAULT_CACHE_TIME        = 1200;                      // 20 minutes (1200 seconds) — import-data safety-net TTL
	const CACHE_TIME_MUTABLE        = 60;                        // 60 seconds — safety-net TTL for event-driven groups that should recover quickly from a missed cache flush
	const GROUP_VERSIONS            = 'ArloCacheVersions';      //For cache versioning
	const GROUP_PRIMARY_OBJECTS     = 'ArloPrimaryObjects';     //For data synchronized from Arlo platform
	const GROUP_LOG                 = 'ArloLogs';               //For log generated in this plugin
	const GROUP_API                 = 'ArloAPI';                //For API responses
	const GROUP_MESSAGES            = 'ArloMessages';           //For messages
	const UPCOMING_WIDGET_CACHE_KEY = 'arlo-for-wordpress-upcoming-widget';

	/** Context for a purge requested because an import made new data live. */
	const PURGE_CONTEXT_IMPORT = 'import';

	/** Context for a purge requested because a delta changed Event availability. */
	const PURGE_CONTEXT_AVAILABILITY = 'availability';

	// Best-effort page-cache purge hooks exposed by some caching plugins.
	// These do not manage the WP object cache groups handled elsewhere in this class.
	private static $page_cache_purge_functions = [
		'wp_cache_clear_cache', // WP Super Cache
		'w3tc_flush_posts', // W3 Total Cache
	];

	private static function supportsGroupFlush() {
		return function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' );
	}

	/**
	 * Store a value in the cache for the requested group.
	 *
	 * When no explicit TTL is supplied, the group's default TTL is used.
	 *
	 * @param string   $key    Cache key.
	 * @param mixed    $data   Value to cache.
	 * @param string   $group  Cache group.
	 * @param int|null $expire Cache expiration in seconds.
	 * @return void
	 */
	public static function cache_set( $key, $data, $group = self::GROUP_PRIMARY_OBJECTS, $expire = null ) {
		if ( is_null( $expire ) ) {
			$expire = self::get_group_cache_time( $group );
		}

		// If cache supports group flush, store raw data without versioning
		if ( self::supportsGroupFlush() ) {
			wp_cache_set( $key, $data, $group, $expire );
			return;
		}
		// Store data with version information
		$cache_data = [
			'data'      => $data,
			'version'   => self::get_group_version( $group ),
			'timestamp' => time(),
		];

		wp_cache_set( $key, $cache_data, $group, $expire );
	}

	/**
	 * Read a value from the cache for the requested group.
	 *
	 * For caches using versioned fallback invalidation, this also verifies the
	 * stored group version before returning a hit.
	 *
	 * @param string $key   Cache key.
	 * @param string $group Cache group.
	 * @return mixed|false Cached value, or false on cache miss.
	 */
	public static function cache_get( $key, $group = self::GROUP_PRIMARY_OBJECTS ) {
		// If cache supports group flush, read raw value
		if ( self::supportsGroupFlush() ) {
			return wp_cache_get( $key, $group );
		}

		$cache_data = wp_cache_get( $key, $group );

		if ( $cache_data === false ) {
			return false;
		}

		// Check if version matches
		$current_version = self::get_group_version( $group );
		if ( ! isset( $cache_data['version'] ) || $cache_data['version'] !== $current_version ) {
			// Version mismatch, return cache miss
			wp_cache_delete( $key, $group );
			return false;
		}

		return $cache_data['data'];
	}

	/**
	 * Store several values in one cache group.
	 *
	 * Applies the same versioning and default TTL as cache_set().
	 *
	 * @param array<string, mixed> $items  Values to cache, keyed by cache key.
	 * @param string               $group  Cache group.
	 * @param int|null             $expire Cache expiration in seconds.
	 * @return void
	 */
	public static function cache_set_multiple( array $items, $group = self::GROUP_PRIMARY_OBJECTS, $expire = null ) {
		if ( empty( $items ) ) {
			return;
		}

		if ( is_null( $expire ) ) {
			$expire = self::get_group_cache_time( $group );
		}

		if ( ! self::supportsGroupFlush() ) {
			$version = self::get_group_version( $group );
			$now     = time();

			foreach ( $items as $key => $data ) {
				$items[ $key ] = [
					'data'      => $data,
					'version'   => $version,
					'timestamp' => $now,
				];
			}
		}

		wp_cache_set_multiple( $items, $group, $expire );
	}

	/**
	 * Read several values from one cache group with a single backend request where supported.
	 *
	 * Applies the same group-version check as cache_get().
	 *
	 * @param string[] $keys  Cache keys.
	 * @param string   $group Cache group.
	 * @return array<string, mixed> Cached value, or false on a miss, for every requested key.
	 */
	public static function cache_get_multiple( array $keys, $group = self::GROUP_PRIMARY_OBJECTS ) {
		if ( empty( $keys ) ) {
			return [];
		}

		$entries = wp_cache_get_multiple( $keys, $group );
		$result  = [];

		if ( self::supportsGroupFlush() ) {
			foreach ( $keys as $key ) {
				// A stored null is a hit, as for cache_get(); only an absent key is a miss.
				$result[ $key ] = array_key_exists( $key, $entries ) ? $entries[ $key ] : false;
			}

			return $result;
		}

		$current_version = self::get_group_version( $group );

		foreach ( $keys as $key ) {
			$entry          = $entries[ $key ] ?? false;
			$result[ $key ] = ( is_array( $entry ) && isset( $entry['version'] ) && $entry['version'] === $current_version ) ? $entry['data'] : false;
		}

		return $result;
	}

	/**
	 * Invalidate all cached entries for a cache group.
	 *
	 * Uses native group flushing when the active object-cache backend supports
	 * it; otherwise falls back to version-based invalidation.
	 *
	 * @param string $group Cache group.
	 * @return void
	 */
	public static function cache_delete( $group ) {
		// Check if the object cache implementation supports group flushing
		if ( self::supportsGroupFlush() ) {
			// Use native group flushing if available (more efficient)
			wp_cache_flush_group( $group );
		} else {
			// Fallback: Only increment version number, all old version caches will automatically expire
			self::increment_group_version( $group );
		}
	}

	/**
	 * Deletes any Upcoming Events widget output left in the object cache.
	 *
	 * The widget no longer caches its output; this clears entries stored by earlier versions
	 * and remains safe to call from the existing invalidation points.
	 *
	 * @return void
	 */
	public static function invalidate_upcoming_widget_cache(): void {
		wp_cache_delete( self::UPCOMING_WIDGET_CACHE_KEY, 'widget' );
	}

	/**
	 * Get the version number for a cache group
	 */
	public static function get_group_version( $group ) {
		$version = wp_cache_get( $group, self::GROUP_VERSIONS );

		if ( $version === false ) {
			$version = 1;
			wp_cache_set( $group, $version, self::GROUP_VERSIONS, 0 ); // Never expire
		}

		return $version;
	}

	/**
	 * Increment the version number for a cache group
	 */
	public static function increment_group_version( $group ) {
		$current_version = self::get_group_version( $group );
		$new_version     = $current_version + 1;

		wp_cache_set( $group, $new_version, self::GROUP_VERSIONS, 0 ); // Never expire

		return $new_version;
	}

	/**
	 * Get value from cache or compute it via callback if missing
	 *
	 * @param string   $key      Cache key
	 * @param callable $callback Function to generate data if cache miss
	 * @param string   $group    Cache group
	 * @param int|null $expire   Cache expiration in seconds
	 * @return mixed   Cached or computed value
	 */
	public static function get_cached_object( $key, $callback, $group = self::GROUP_PRIMARY_OBJECTS, $expire = null ) {
		$result = self::cache_get( $key, $group );

		if ( $result !== false ) {
			return $result;
		}

		$result = call_user_func( $callback );

		// Don't cache if result is false (standard WP behavior)
		if ( $result !== false ) {
			self::cache_set( $key, $result, $group, $expire );
		}

		return $result;
	}

	/**
	 * Fetch multiple results with caching
	 *
	 * @param string $query SQL query
	 * @param string $output_type Output type (OBJECT, ARRAY_A, ARRAY_N)
	 * @param string $group Cache group
	 * @param int|null $expire Cache expiration in seconds
	 * @param string|null $cache_key Optional custom cache key
	 * @return array|object|null Database query results
	 */
	public static function fetch_results( $query, $output_type = OBJECT, $group = self::GROUP_PRIMARY_OBJECTS, $expire = null, $cache_key = null ) {
		global $wpdb;
		if ( empty( $cache_key ) ) {
			$cache_key = md5( $query . 'results' . $output_type );
		}

		try {
			return self::get_cached_object(
				$cache_key,
				function () use ( $wpdb, $query, $output_type ) {
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- SQL preparation is the responsibility of the caller. Caching is handled by this class wrapper. Direct query is required for custom table
					$results = $wpdb->get_results( $query, $output_type );

					if ( ! empty( $wpdb->last_error ) ) {
						throw new \RuntimeException( $wpdb->last_error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception is caught locally and converted to a null result; not rendered in any browser context.
					}

					return $results;
				},
				$group,
				$expire
			);
		} catch ( \RuntimeException $e ) {
			return null;
		}
	}

	/**
	 * Fetch single row with caching
	 *
	 * @param string $query SQL query
	 * @param string $output_type Output type (OBJECT, ARRAY_A, ARRAY_N)
	 * @param string $group Cache group
	 * @param int|null $expire Cache expiration in seconds
	 * @param string|null $cache_key Optional custom cache key
	 * @return array|object|null Database query result
	 */
	public static function fetch_row( $query, $output_type = OBJECT, $group = self::GROUP_PRIMARY_OBJECTS, $expire = null, $cache_key = null ) {
		global $wpdb;
		if ( empty( $cache_key ) ) {
			$cache_key = md5( $query . 'row' . $output_type );
		}

		$row = self::get_cached_object(
			$cache_key,
			function () use ( $wpdb, $query, $output_type ) {
            	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- SQL preparation is the responsibility of the caller. Caching is handled by this class wrapper. Direct query is required for custom table
				return $wpdb->get_row( $query, $output_type );
			},
			$group,
			$expire
		);

		// Some persistent object caches return a cached "no row" (null) as an empty string.
		return ( is_array( $row ) || is_object( $row ) ) ? $row : null;
	}

	/**
	 * Trigger best-effort third-party page-cache purges after content changes.
	 *
	 * This does not clear CacheControl's object-cache groups. Group invalidation
	 * is handled by cache_delete() and, when available, wp_cache_flush_group().
	 *
	 * Fires arlo_page_cache_purge_requested first, so a host-specific integration can request its own purge. The announcement
	 * comes before the page-cache plugins because a listener may only record durable intent, such as a scheduled cron
	 * event, which a slow or failing third-party purge must not be able to lose. Callers that know why the purge is
	 * needed pass a PURGE_CONTEXT_* value; a call without one does not describe an import.
	 *
	 * Neither the announcement nor any page-cache plugin may stop the others or the caller: a failure in one is logged
	 * as a diagnostic and the rest still run.
	 *
	 * @param string $context Why the purge is requested, or an empty string when it is not an import.
	 * @return void
	 */
	public static function Clear( $context = '' ) {
		try {
			/**
			 * Fires when the plugin asks page caches to purge.
			 *
			 * @param string $context One of the CacheControl::PURGE_CONTEXT_* values, or an empty string.
			 */
			do_action( 'arlo_page_cache_purge_requested', (string) $context );
		} catch ( \Throwable $exception ) {
			self::log_page_cache_purge_failure( 'arlo_page_cache_purge_requested', $exception );
		}

		foreach ( self::$page_cache_purge_functions as $purge_function ) {
			if ( function_exists( $purge_function ) ) {
				try {
					$purge_function();
				} catch ( \Throwable $exception ) {
					self::log_page_cache_purge_failure( $purge_function, $exception );
				}
			}
		}
	}

	/**
	 * Records that a page-cache purge step failed, without letting a logging failure escape.
	 *
	 * @param string     $source    The purge function or action that failed.
	 * @param \Throwable $exception What went wrong.
	 * @return void
	 */
	private static function log_page_cache_purge_failure( $source, \Throwable $exception ) {
		try {
			Logger::log_diagnostic( Logger::DIAGNOSTIC_VERBOSITY_DEBUG, 'Page cache purge failed [source=' . $source . '; exception=' . get_class( $exception ) . '; message=' . $exception->getMessage() . '].' );
		} catch ( \Throwable $logging_failure ) {
			return;
		}
	}

	private static function get_group_cache_time( $group ) {
		switch ( $group ) {
			case self::GROUP_LOG:
			case self::GROUP_MESSAGES:
				return self::CACHE_TIME_MUTABLE;
			default:
				return self::DEFAULT_CACHE_TIME;
		}
	}
}
