<?php

namespace ArloTraining;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Notices when the scheduler's request to its own site never arrives.
 *
 * The scheduler advances an import by sending a non-blocking request to this site's stored address. The sender
 * cannot see the outcome: when the address resolves to another server, or a firewall drops the request, the
 * response is never observable and nothing in PHP records a failure. This class records a short-lived marker
 * when the request is sent and clears it when this site's own handler receives it. A marker that is still
 * there after the grace period means the request did not reach this site, whatever the reason.
 *
 * Remarks:
 * - The state is one per-site transient (`sent_at`, `url`, `rejected_at`, `handled_at`, `warned_task`), so no option persists.
 * - A missing marker never warns, so an expired transient or a flushed object cache fails silent.
 * - A kick belongs to the paused task that was last changed before it was sent. A task that has changed since has
 *   moved on by itself (a callback or retry wait, which no kick is sent for), so the kick is retired without a word.
 * - Each lost kick is handled once, so the poller does not query the tasks on every poll. The log row is written
 *   once per task; the task text is refreshed after each later lost kick, because the importer replaces it as the
 *   import is advanced from cron. A received kick deletes the state, which ends the incident.
 * - The cause cannot be told from here, so the message states likely causes rather than one.
 */
class SchedulerKickMonitor {

	/** Transient holding the pending-kick state. */
	const STATE_TRANSIENT = 'arlo_scheduler_kick_state';

	/** How long the state is kept; a lost kick older than this is not reported. */
	const STATE_TTL_SECONDS = HOUR_IN_SECONDS;

	/** Seconds a kick may stay unconfirmed before it is reported; below the 30 second fallback wake. */
	const GRACE_SECONDS = 20;

	/**
	 * Seconds a task may be changed after the kick that waits on it was sent.
	 *
	 * The kick the platform's callback triggers is sent by the callback request, which can finish a moment before the
	 * request that started the import pauses the task. Independent progress by cron is later than this.
	 */
	const PAUSE_AFTER_KICK_TOLERANCE_SECONDS = 5;

	/** Task text shown while the import waits and the scheduler could not be started. */
	const LOST_KICK_TASK_TEXT = 'Waiting to continue: the scheduler could not be started automatically';

	/**
	 * Records that a scheduler request is about to be sent.
	 *
	 * Called before the request is sent: a fast receiver could otherwise clear the state before it exists.
	 *
	 * @param string $url URL the request is sent to; kept, without credentials, so support can find it in server logs.
	 * @return void
	 */
	public static function record_sent( string $url = '' ): void {
		$state = self::read_state();

		$state['sent_at'] = time();
		$state['url']     = self::describe_url( $url );
		unset( $state['rejected_at'] );

		self::write_state( $state );
	}

	/**
	 * Records that a scheduler request reached this site and passed its security check.
	 *
	 * @return void
	 */
	public static function record_received(): void {
		if ( false !== get_transient( self::STATE_TRANSIENT ) ) {
			delete_transient( self::STATE_TRANSIENT );
		}
	}

	/**
	 * Records that a request reached the scheduler endpoint and failed its security check.
	 *
	 * Only a pending kick is touched, so a flood of unauthenticated requests costs one transient read.
	 *
	 * @return void
	 */
	public static function record_rejected(): void {
		$state = self::read_state();
		if ( ! isset( $state['sent_at'] ) || isset( $state['rejected_at'] ) ) {
			return;
		}

		$state['rejected_at'] = time();
		self::write_state( $state );
	}

	/**
	 * Returns the kick that was not confirmed within the grace period and has not been handled yet.
	 *
	 * @param int|null $now Current time; defaults to time().
	 * @return array|null The state, or null when nothing needs handling.
	 */
	public static function find_lost_kick( ?int $now = null ): ?array {
		$now   = $now ?? time();
		$state = self::read_state();

		if ( ! isset( $state['sent_at'] ) || ( $state['handled_at'] ?? null ) === $state['sent_at'] ) {
			return null;
		}

		$age = $now - $state['sent_at'];
		if ( $age < self::GRACE_SECONDS || $age > self::STATE_TTL_SECONDS ) {
			return null;
		}

		return $state;
	}

	/**
	 * Handles a lost scheduler kick: shows it in the paused import task's text, and logs it once per task.
	 *
	 * Never throws: a failure here must not stop the scheduler or the admin poller that called it.
	 *
	 * @param Scheduler          $scheduler Scheduler owning the task rows.
	 * @param NetworkEnvironment $network   Reports the web server's address shown in the log row.
	 * @return bool True when a log row was written.
	 */
	public static function report_if_lost( Scheduler $scheduler, NetworkEnvironment $network ): bool {
		try {
			$state = self::find_lost_kick();
			if ( null === $state ) {
				return false;
			}

			// The message says an import is waiting, so say nothing when none is (e.g. a marker left by a finished import).
			$paused_imports = array_filter(
				$scheduler->get_paused_tasks(),
				static function ( $task ) {
					return 'import' === ( $task->task_task ?? '' );
				}
			);
			if ( empty( $paused_imports ) ) {
				return false;
			}

			// Only a task that was paused before this kick was sent is waiting on it.
			$waiting = array_values(
				array_filter(
					$paused_imports,
					static function ( $task ) use ( $state ) {
						return self::was_last_changed_by( $task, $state['sent_at'] );
					}
				)
			);

			$claim = self::claim_report( $state, empty( $waiting ) ? null : (int) $waiting[0]->task_id );
			if ( null === $claim || empty( $waiting ) ) {
				return false;
			}

			$import_id = null;
			foreach ( $waiting as $task ) {
				$scheduler->update_paused_task_text( $task->task_id, self::LOST_KICK_TASK_TEXT );

				$task_data = json_decode( (string) ( $task->task_data_text ?? '' ) );
				if ( null === $import_id && is_object( $task_data ) && isset( $task_data->import_id ) && is_scalar( $task_data->import_id ) ) {
					$import_id = (int) $task_data->import_id;
				}
			}

			if ( $claim['log'] ) {
				Logger::log( self::build_message( $claim['state'], self::describe_server_address( $network ) ), $import_id );
			}

			return $claim['log'];
		} catch ( \Throwable $e ) {
			unset( $e );
			return false;
		}
	}

	/**
	 * Whether a task's last change was the one that left it waiting on a kick that was sent at the given time.
	 *
	 * A kick is sent as the request that paused the task shuts down, so the pause is never later than the kick, except
	 * for the kick the platform's callback triggers: that request can end a moment before the one that started the
	 * import pauses the task, so a short tolerance applies. A task changed well after the kick was sent has been
	 * resumed, or paused again, by something else, such as a callback or retry wait that no kick is sent for.
	 *
	 * @param object $task    Task row.
	 * @param int    $sent_at When the kick was sent.
	 * @return bool
	 */
	private static function was_last_changed_by( $task, int $sent_at ): bool {
		$modified = ! empty( $task->task_modified ) ? strtotime( $task->task_modified . ' UTC' ) : false;

		return false !== $modified && $modified <= $sent_at + self::PAUSE_AFTER_KICK_TOLERANCE_SECONDS;
	}

	/**
	 * Claims the handling of the kick that was seen, so it is handled once.
	 *
	 * The state is read again, past this request's cache, just before the claim is written, so a kick received or
	 * handled by another request since the first read is seen, and a received kick is not recreated. A transient
	 * cannot be claimed atomically, so this is best-effort: it narrows the window to two adjacent operations, which
	 * is enough for a diagnostic that must never take an import lock. A claim that cannot be saved is not acted on,
	 * so a failing database cannot turn one incident into a warning per request.
	 *
	 * @param array    $seen    State that was found lost.
	 * @param int|null $task_id Task waiting on the kick, or null when the kick is being retired because no task is.
	 * @return array{state:array,log:bool}|null The claimed state and whether this task still needs its log row, or null when the kick was received, already handled or the claim was not saved.
	 */
	private static function claim_report( array $seen, ?int $task_id ): ?array {
		$current = self::read_fresh_state();
		if ( ! isset( $current['sent_at'] ) || $current['sent_at'] !== $seen['sent_at'] || ( $current['handled_at'] ?? null ) === $current['sent_at'] ) {
			return null;
		}

		$log                   = null !== $task_id && ( $current['warned_task'] ?? null ) !== $task_id;
		$current['handled_at'] = $current['sent_at'];
		if ( null !== $task_id ) {
			$current['warned_task'] = $task_id;
		}

		return self::write_state( $current ) ? array(
			'state' => $current,
			'log'   => $log,
		) : null;
	}

	/**
	 * Builds the log message: plain wording first, support detail last.
	 *
	 * @param array  $state       Pending-kick state.
	 * @param string $server_addr The web server's address, or `unknown`.
	 * @return string
	 */
	private static function build_message( array $state, string $server_addr ): string {
		if ( isset( $state['rejected_at'] ) ) {
			$message = 'Import paused: a request to start the next step reached this site but failed its security check.';
		} else {
			$message = 'Import paused: this site could not reach itself to start the next step. Run the self-request test under Arlo > Settings > System requirements to see why.';
		}

		return sprintf(
			'%s It will continue when WP-Cron or another request runs the scheduler. [kick_url=%s; server_addr=%s; kick_sent_at=%s]',
			$message,
			'' !== ( $state['url'] ?? '' ) ? $state['url'] : 'unknown',
			$server_addr,
			gmdate( 'Y-m-d\TH:i:s\Z', (int) $state['sent_at'] )
		);
	}

	/**
	 * Describes, for support, where this web server is, without any lookup.
	 *
	 * The address is the one the web server reports, so it costs nothing and can be written on the recovery path. Where
	 * the stored host points needs a DNS lookup, which has no timeout of its own, so that is shown only by the
	 * administrator-run self-request test. The address is support detail, not a verdict: behind a CDN, proxy or load
	 * balancer it differs from the address the stored host resolves to on a healthy site.
	 *
	 * @param NetworkEnvironment $network Reports the address.
	 * @return string The address, or `unknown` when the web server reports none.
	 */
	public static function describe_server_address( NetworkEnvironment $network ): string {
		try {
			return $network->get_server_ip();
		} catch ( NetworkLookupException $e ) {
			unset( $e );

			return 'unknown';
		}
	}

	/**
	 * Reduces a URL to the scheme, host, port, path and query that appear in a server log.
	 *
	 * Credentials and any fragment are dropped, and only printable ASCII is kept, so the result is safe to store and to log.
	 *
	 * @param string $url URL to describe.
	 * @return string The reduced URL, or an empty string when it cannot be parsed.
	 */
	public static function describe_url( string $url ): string {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}

		$described = ( isset( $parts['scheme'] ) ? $parts['scheme'] . '://' : '//' )
			. $parts['host']
			. ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' )
			. ( $parts['path'] ?? '' )
			. ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );

		return substr( (string) preg_replace( '/[^\x21-\x7E]/', '', $described ), 0, 255 );
	}

	/**
	 * Reads the pending-kick state, discarding a malformed value.
	 *
	 * @return array
	 */
	private static function read_state(): array {
		$state = get_transient( self::STATE_TRANSIENT );
		if ( ! is_array( $state ) ) {
			return array();
		}

		foreach ( array( 'sent_at', 'rejected_at', 'handled_at', 'warned_task' ) as $key ) {
			if ( isset( $state[ $key ] ) && ! is_int( $state[ $key ] ) ) {
				unset( $state[ $key ] );
			}
		}
		if ( isset( $state['url'] ) && ! is_string( $state['url'] ) ) {
			unset( $state['url'] );
		}

		return $state;
	}

	/**
	 * Reads the pending-kick state as the database holds it now.
	 *
	 * Without a persistent object cache WordPress keeps each transient's backing option in a per-request cache, so a
	 * second read in the same request returns the first value even if another request has changed it since. That
	 * cache is dropped for this one transient before reading. With a persistent object cache the transient lives in
	 * that shared cache, which is already current.
	 *
	 * @return array
	 */
	private static function read_fresh_state(): array {
		if ( ! wp_using_ext_object_cache() ) {
			wp_cache_delete( '_transient_' . self::STATE_TRANSIENT, 'options' );
			wp_cache_delete( '_transient_timeout_' . self::STATE_TRANSIENT, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}

		return self::read_state();
	}

	/**
	 * Stores the pending-kick state.
	 *
	 * @param array $state State to store.
	 * @return bool Whether the state was saved.
	 */
	private static function write_state( array $state ): bool {
		return (bool) set_transient( self::STATE_TRANSIENT, $state, self::STATE_TTL_SECONDS );
	}
}
