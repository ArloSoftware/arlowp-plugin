<?php
/**
 * Batched data access for the rows rendered inside an event list.
 */

namespace ArloTraining\Shortcodes;

use ArloTraining\CacheControl;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Loads the sessions and presenters of many events with a few bounded queries.
 *
 * This is the data-access half of the event list batching: it knows the SQL, the chunk size, the
 * per-event cache entries and how a failed query is reported, and nothing about shortcodes or the
 * render in progress. {@see EventRowBatchContext} decides which ids to load and {@see EventRowBatch}
 * scopes the result to a render.
 *
 * With a persistent object cache each event's rows are cached under their own key, in the same group
 * (and so with the same invalidation) as the single-row queries. A call then costs one multi-get and
 * queries only for the ids that are not cached. Without one the rows are loaded for this request only.
 */
final class EventRowLoader {
	/**
	 * Ids per query. Bounds statement size, row count and planning time.
	 */
	public const CHUNK_SIZE = 200;

	/** @var int */
	private $import_id;

	/** @var string */
	private $region;

	/** @var object */
	private $wpdb;

	/**
	 * @param int|string  $import_id Active import id.
	 * @param string      $region    Active region code, or an empty string.
	 * @param object|null $wpdb      Database object; defaults to the global one.
	 */
	public function __construct( $import_id, string $region, ?object $wpdb = null ) {
		$this->import_id = (int) $import_id;
		$this->region    = $region;
		$this->wpdb      = $wpdb ?? $GLOBALS['wpdb'];
	}

	/**
	 * Returns the import the loaded rows belong to.
	 *
	 * @return int Import id.
	 */
	public function get_import_id(): int {
		return $this->import_id;
	}

	/**
	 * Returns the region the session rows are loaded for.
	 *
	 * @return string Region code, or an empty string when no region is active.
	 */
	public function get_region(): string {
		return $this->region;
	}

	/**
	 * Fetches the child sessions of the given events.
	 *
	 * The ids are the Arlo ids (`e_arlo_id`) that a session row references in `e_parent_arlo_id`, not the local
	 * `e_id` of the parent or of any session.
	 *
	 * @param int[] $parent_arlo_ids e_arlo_id of each parent event.
	 * @return array<int, array<int, array<string, mixed>>> Session rows keyed by parent id, in the shape of the
	 *         single-event query. A parent without sessions maps to an empty array; a parent whose query failed is
	 *         left out so the caller can fall back to its own query.
	 */
	public function fetch_sessions_by_parent_arlo_ids( array $parent_arlo_ids ): array {
		return $this->fetch_rows_by_ids(
			'sessions',
			$this->region,
			$parent_arlo_ids,
			function ( array $ids ): ?array {
				return $this->query_session_rows_by_parent_arlo_ids( $ids );
			}
		);
	}

	/**
	 * Fetches the presenters of the given events or sessions.
	 *
	 * The ids are local `arlo_events.e_id` values. Sessions are rows in the same table as their events, so the
	 * ids of both can be mixed.
	 *
	 * @param int[] $e_ids e_id of each event or session.
	 * @return array<int, array<int, array<string, mixed>>> Presenter rows keyed by e_id, ordered as the
	 *         single-event query orders them. A failed query leaves its ids out, as for
	 *         fetch_sessions_by_parent_arlo_ids().
	 */
	public function fetch_presenters_by_event_ids( array $e_ids ): array {
		return $this->fetch_rows_by_ids(
			'presenters',
			'',
			$e_ids,
			function ( array $ids ): ?array {
				return $this->query_presenter_rows_by_event_ids( $ids );
			}
		);
	}

	/**
	 * Returns the rows of each id, reading cached entries first and querying the rest in chunks.
	 *
	 * The shared part of both fetch methods: it deduplicates and sorts the ids, reads and writes the
	 * per-id cache entries when there is a persistent object cache, and runs the query one chunk at a time.
	 *
	 * @param string   $cache_kind  Names the kind of row in the cache key.
	 * @param string   $cache_scope Anything besides the import and id that changes the rows, such as the region.
	 * @param int[]    $ids         Ids to load.
	 * @param callable $query_chunk Receives at most CHUNK_SIZE ids and returns their rows grouped by id, or null
	 *                              when the query failed.
	 * @return array<int, array<int, array<string, mixed>>> Rows keyed by id; an id without rows maps to an empty
	 *         array and an id whose chunk failed is left out.
	 */
	private function fetch_rows_by_ids( string $cache_kind, string $cache_scope, array $ids, callable $query_chunk ): array {
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		sort( $ids );

		$rows       = [];
		$missing    = $ids;
		$persistent = wp_using_ext_object_cache();
		$keys       = [];

		if ( $persistent && $ids ) {
			foreach ( $ids as $id ) {
				$keys[ $id ] = $this->get_cache_key( $cache_kind, $cache_scope, $id );
			}

			$cached  = CacheControl::cache_get_multiple( array_values( $keys ) );
			$missing = [];

			foreach ( $ids as $id ) {
				if ( is_array( $cached[ $keys[ $id ] ] ?? false ) ) {
					$rows[ $id ] = $cached[ $keys[ $id ] ];
				} else {
					$missing[] = $id;
				}
			}
		}

		$to_cache = [];

		foreach ( array_chunk( $missing, self::CHUNK_SIZE ) as $chunk ) {
			$fetched = $query_chunk( $chunk );

			if ( null === $fetched ) {
				continue;
			}

			foreach ( $chunk as $id ) {
				$rows[ $id ] = $fetched[ $id ] ?? [];

				if ( $persistent ) {
					$to_cache[ $keys[ $id ] ] = $rows[ $id ];
				}
			}
		}

		CacheControl::cache_set_multiple( $to_cache );

		return $rows;
	}

	/**
	 * Builds the cache key of one id.
	 *
	 * @param string $cache_kind  Names the kind of row.
	 * @param string $cache_scope Anything besides the import and id that changes the rows.
	 * @param int    $id          Row id.
	 * @return string Cache key.
	 */
	private function get_cache_key( string $cache_kind, string $cache_scope, int $id ): string {
		return 'arlo_event_batch_' . $cache_kind . '_' . md5( $this->import_id . '|' . $cache_scope . '|' . $id );
	}

	/**
	 * Queries the child sessions of one chunk of parent events.
	 *
	 * @param int[] $parent_arlo_ids e_arlo_id of each parent event; at most CHUNK_SIZE.
	 * @return array<int, array<int, array<string, mixed>>>|null Session rows keyed by parent id, or null when the
	 *         query failed.
	 */
	private function query_session_rows_by_parent_arlo_ids( array $parent_arlo_ids ): ?array {
		$wpdb         = $this->wpdb;
		$placeholders = $this->get_id_placeholders( $parent_arlo_ids );
		$params       = array_merge( $parent_arlo_ids, [ $this->import_id ] );
		$sql          = "
			SELECT
				e_name,
				e_id,
				e_arlo_id,
				e_locationname,
				e_locationvisible,
				e_startdatetime,
				e_finishdatetime,
				e_startdatetimeoffset,
				e_finishdatetimeoffset,
				e_starttimezoneabbr,
				e_finishtimezoneabbr,
				e_isonline,
				e_timezone_id,
				e_sessiondescription,
				e_summary,
				e_isfull,
				0 AS v_id,
				e_parent_arlo_id
			FROM {$wpdb->prefix}arlo_events
			WHERE e_parent_arlo_id IN ({$placeholders})
			AND import_id = %d";

		if ( '' !== $this->region ) {
			$sql     .= ' AND e_region = %s';
			$params[] = $this->region;
		}

		$sql .= ' ORDER BY e_startdatetime, e_id';

		return $this->query_rows_keyed_by( $sql, $params, 'e_parent_arlo_id' );
	}

	/**
	 * Queries the presenters of one chunk of events or sessions.
	 *
	 * The rows carry only the columns that `[arlo_event_presenters]` renders, not every presenter column.
	 *
	 * @param int[] $e_ids e_id of each event or session; at most CHUNK_SIZE.
	 * @return array<int, array<int, array<string, mixed>>>|null Presenter rows keyed by e_id, or null when the
	 *         query failed.
	 */
	private function query_presenter_rows_by_event_ids( array $e_ids ): ?array {
		$wpdb         = $this->wpdb;
		$placeholders = $this->get_id_placeholders( $e_ids );

		// Only the columns the presenter shortcode renders. A presenter is repeated for every event they are
		// linked to, so selecting the long profile, qualifications and interests text would multiply it in memory
		// and in every cached entry.
		$sql = "
			SELECT p.p_arlo_id, p.p_firstname, p.p_lastname, p.p_viewuri, p.p_post_name, ep.e_id AS batch_e_id
			FROM {$wpdb->prefix}arlo_presenters AS p
			INNER JOIN {$wpdb->prefix}arlo_events_presenters AS ep
				ON p.p_arlo_id = ep.p_arlo_id
				AND p.import_id = ep.import_id
			WHERE p.import_id = %d
			AND ep.e_id IN ({$placeholders})
			GROUP BY ep.e_id, p.p_arlo_id
			ORDER BY ep.p_order";

		return $this->query_rows_keyed_by( $sql, array_merge( [ $this->import_id ], $e_ids ), 'batch_e_id' );
	}

	/**
	 * Builds one `%d` placeholder for each id, for an `IN (...)` list.
	 *
	 * @param int[] $ids Ids the statement will be prepared with.
	 * @return string Comma-separated placeholders.
	 */
	private function get_id_placeholders( array $ids ): string {
		return implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	}

	/**
	 * Prepares and runs a statement, and returns its rows in lists keyed by the value of one selected column.
	 *
	 * @param string $sql        Statement built by the caller from fixed text, the table prefix and one `%d`
	 *                           placeholder for each integer id.
	 * @param array  $params     Values for the statement's placeholders, in order.
	 * @param string $key_column Selected column whose value keys each list of rows. It is not part of the
	 *                           returned rows.
	 * @return array<int, array<int, array<string, mixed>>>|null Lists of rows keyed by the key column, or null
	 *         when the query failed.
	 */
	private function query_rows_keyed_by( string $sql, array $params, string $key_column ): ?array {
		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is fixed text, the table prefix and one %d placeholder per integer id, and is prepared here with every value as a parameter. Caching is handled per event by this class. Direct query is required for custom tables.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		if ( ! empty( $wpdb->last_error ) || ! is_array( $results ) ) {
			return null;
		}

		$keyed = [];

		foreach ( $results as $row ) {
			$key = (int) $row[ $key_column ];
			unset( $row[ $key_column ] );
			$keyed[ $key ][] = $row;
		}

		return $keyed;
	}
}
