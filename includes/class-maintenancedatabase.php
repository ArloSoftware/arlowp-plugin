<?php

namespace ArloTraining;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Quiet, exception-raising database access for the plugin's bounded maintenance steps.
 *
 * Remarks:
 * - Maintenance runs inside import requests and must not print or surface database errors there.
 *   `run_quietly()` suppresses wpdb's error output for the callback and restores the previous setting.
 * - Each helper throws a `\RuntimeException` carrying wpdb's error when a query fails, so a step can
 *   stop at the first failure and report it. Missing rows are a null or empty result, not an error.
 * - Callers pass fixed SQL that uses plugin-owned table names and placeholders; every value is bound here.
 */
class MaintenanceDatabase {

	/** Seconds a maintenance statement waits for a row lock before giving up. */
	const LOCK_WAIT_SECONDS = 2;

	/**
	 * Runs a callback with wpdb error output suppressed and a short database lock wait.
	 *
	 * The default InnoDB lock wait is 50 seconds, longer than an import request lives. A maintenance
	 * statement that meets a lock must give up quickly and leave its work for the next event, so the
	 * session's wait is lowered for the callback and restored afterwards.
	 *
	 * @param callable $callback              Work to run.
	 * @param bool     $require_short_lock_wait Whether the callback may run only once the lock wait has been shortened.
	 *                                          Steps that delete rows require it; when the wait cannot be lowered they
	 *                                          do not run, rather than risk waiting on a lock past the pass's budget.
	 * @return mixed The callback's return value.
	 * @throws \RuntimeException When a short lock wait is required and could not be set.
	 */
	public static function run_quietly( callable $callback, bool $require_short_lock_wait = false ) {
		global $wpdb;

		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'suppress_errors' ) ) {
			return $callback();
		}

		$previous_suppression = $wpdb->suppress_errors( true );
		$previous_lock_wait   = self::lower_lock_wait();
		try {
			if ( $require_short_lock_wait && null === $previous_lock_wait ) {
				throw new \RuntimeException( 'The database lock wait could not be shortened.' );
			}

			return $callback();
		} finally {
			self::restore_lock_wait( $previous_lock_wait );
			$wpdb->suppress_errors( $previous_suppression );
		}
	}

	/**
	 * Lowers the session's lock wait timeout.
	 *
	 * @return int|null The previous timeout in seconds, or null when it could not be read or changed.
	 */
	private static function lower_lock_wait(): ?int {
		global $wpdb;

		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Session setting read; there is nothing to cache.
			$previous = $wpdb->get_var( 'SELECT @@SESSION.innodb_lock_wait_timeout' );
			if ( ! is_numeric( $previous ) ) {
				return null;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Session setting, restored by restore_lock_wait(); it changes no schema or data.
			if ( false === $wpdb->query( $wpdb->prepare( 'SET SESSION innodb_lock_wait_timeout = %d', self::LOCK_WAIT_SECONDS ) ) ) {
				return null;
			}

			return (int) $previous;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Puts the session's lock wait timeout back.
	 *
	 * @param int|null $previous Timeout returned by lower_lock_wait(), or null when none was changed.
	 * @return void
	 */
	private static function restore_lock_wait( ?int $previous ): void {
		global $wpdb;

		if ( null === $previous ) {
			return;
		}

		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Restores the session setting changed by lower_lock_wait(); it changes no schema or data.
			$wpdb->query( $wpdb->prepare( 'SET SESSION innodb_lock_wait_timeout = %d', $previous ) );
		} catch ( \Throwable $e ) {
			// The setting only affects later statements on this connection and the next request starts fresh.
			unset( $e );
		}
	}

	/**
	 * Reads one value.
	 *
	 * @param string $sql  SQL with %d and %s placeholders.
	 * @param array  $args Values to bind.
	 * @return string|null The value, or null when there is no row.
	 * @throws \RuntimeException When the query fails.
	 */
	public static function get_var( string $sql, array $args = array() ): ?string {
		global $wpdb;

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The SQL is prepared by self::prepare(). Maintenance reads live bookkeeping rows on plugin-owned tables; caching would hide the rows being trimmed.
		$value = $wpdb->get_var( self::prepare( $sql, $args ) );
		self::assert_no_error();

		return null === $value ? null : (string) $value;
	}

	/**
	 * Reads one column.
	 *
	 * @param string $sql  SQL with %d and %s placeholders.
	 * @param array  $args Values to bind.
	 * @return string[] The column values; empty when there are no rows.
	 * @throws \RuntimeException When the query fails.
	 */
	public static function get_col( string $sql, array $args = array() ): array {
		global $wpdb;

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The SQL is prepared by self::prepare(). Maintenance reads live bookkeeping rows on plugin-owned tables; caching would hide the rows being trimmed.
		$values = $wpdb->get_col( self::prepare( $sql, $args ) );
		self::assert_no_error();

		return is_array( $values ) ? $values : array();
	}

	/**
	 * Runs a write.
	 *
	 * @param string $sql  SQL with %d and %s placeholders.
	 * @param array  $args Values to bind.
	 * @return int Rows affected.
	 * @throws \RuntimeException When the query fails.
	 */
	public static function execute( string $sql, array $args = array() ): int {
		global $wpdb;

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The SQL is prepared by self::prepare(). Maintenance deletes rows from plugin-owned bookkeeping tables; there is nothing to cache or invalidate.
		$result = $wpdb->query( self::prepare( $sql, $args ) );
		if ( false === $result ) {
			throw new \RuntimeException( self::describe_error() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The message is database text caught by the maintenance coordinator and never output.
		}
		self::assert_no_error();

		return (int) $result;
	}

	/**
	 * @param string $sql  SQL with placeholders.
	 * @param array  $args Values to bind.
	 * @return string Prepared SQL.
	 * @throws \RuntimeException When the SQL cannot be prepared.
	 */
	private static function prepare( string $sql, array $args ): string {
		global $wpdb;

		if ( array() === $args ) {
			return $sql;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Callers pass fixed SQL with placeholders and plugin-owned table names; the values are bound here.
		$prepared = $wpdb->prepare( $sql, $args );
		if ( ! is_string( $prepared ) || '' === $prepared ) {
			throw new \RuntimeException( 'Maintenance query could not be prepared.' );
		}

		return $prepared;
	}

	/**
	 * @return void
	 * @throws \RuntimeException When the last query reported an error.
	 */
	private static function assert_no_error(): void {
		global $wpdb;

		if ( ! empty( $wpdb->last_error ) ) {
			throw new \RuntimeException( self::describe_error() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The message is database text caught by the maintenance coordinator and never output.
		}
	}

	/**
	 * @return string
	 */
	private static function describe_error(): string {
		global $wpdb;

		return ! empty( $wpdb->last_error ) ? (string) $wpdb->last_error : 'Maintenance query failed.';
	}
}
