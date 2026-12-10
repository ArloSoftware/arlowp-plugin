<?php

namespace ArloTraining;

use ArloTraining\Importer\Importer;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Runs the plugin's bounded, best-effort housekeeping for its log and import-bookkeeping tables.
 *
 * Remarks:
 * - Maintenance must never stop an import. `run()` does not throw, every step is isolated, and a
 *   step that fails or finds no time simply leaves its work for the next lifecycle event.
 * - One wall-clock budget is shared by all steps. The log step runs first with its own cap and at
 *   most half of the pass, so a large log backlog cannot starve the table steps.
 * - Each step owns the SQL for the data it understands: `Logger`, `Scheduler` and `Importer`. This class
 *   holds no SQL.
 * - This is an explicit call from importer lifecycle events, not a WordPress action.
 */
class PluginMaintenance {

	/** Step that trims the diagnostic log. */
	const STEP_LOG = 'log';

	/** Step that trims finished scheduler task rows and their data rows. */
	const STEP_TASKS = 'tasks';

	/** Step that trims old import entries. */
	const STEP_IMPORT_ENTRIES = 'import_entries';

	/** Steps that touch the scheduler and importer bookkeeping tables rather than the log. */
	const TABLE_STEPS = array( self::STEP_TASKS, self::STEP_IMPORT_ENTRIES );

	/** Longest a whole pass may run, in seconds. */
	const PASS_CAP_SECONDS = 3.0;

	/** Seconds of an import step's working budget a pass leaves unspent. */
	const STEP_RESERVE_SECONDS = 2.0;

	/** Share of the pass the log step may use when table steps follow it. */
	const LOG_SHARE = 0.5;

	/** Share of the time left that the task step may use; the import-entry step takes what remains. */
	const TASKS_SHARE = 0.5;

	/**
	 * Steps in the order they run.
	 *
	 * @var array<string,callable>
	 */
	private $steps;

	/** @var callable|null Clock for tests. */
	private $clock;

	/**
	 * @param array<string,callable> $steps Named steps in run order; each takes a MaintenanceBudget and returns a status array.
	 * @param callable|null          $clock Optional clock for tests, returning float seconds.
	 */
	public function __construct( array $steps, ?callable $clock = null ) {
		$this->steps = $steps;
		$this->clock = $clock;
	}

	/**
	 * Builds the production coordinator over the plugin's own owners.
	 *
	 * @param Scheduler $scheduler Owner of the task tables.
	 * @param Importer  $importer  Owner of the import entry table.
	 * @return self
	 */
	public static function create( Scheduler $scheduler, Importer $importer ): self {
		return new self(
			array(
				self::STEP_LOG            => static function ( MaintenanceBudget $budget ): array {
					return Logger::execute_log_maintenance( Logger::LOG_CLEANUP_MAX_BATCHES, $budget->remaining() );
				},
				self::STEP_TASKS          => static function ( MaintenanceBudget $budget ) use ( $scheduler ): array {
					return $scheduler->prune_terminal_tasks( $budget );
				},
				self::STEP_IMPORT_ENTRIES => static function ( MaintenanceBudget $budget ) use ( $importer ): array {
					return $importer->prune_expired_import_entries( $budget );
				},
			)
		);
	}

	/**
	 * Runs one maintenance pass.
	 *
	 * @param float|null $step_remaining_seconds Seconds left in the running import step, or null when no step budget applies.
	 * @param bool       $include_tables         False to run only the log step, for events that must stay cheap.
	 * @return array Structured result: `status` (`completed`, `skipped` or `failed`), `reason`, `steps` keyed by
	 *               step name with each step's own status, and `elapsed_seconds`. Never throws.
	 */
	public function run( ?float $step_remaining_seconds = null, bool $include_tables = true ): array {
		$started_at = $this->now();

		try {
			$budget = MaintenanceBudget::start( $step_remaining_seconds, self::PASS_CAP_SECONDS, self::STEP_RESERVE_SECONDS, $this->clock );
			if ( null === $budget ) {
				return $this->build_result( 'skipped', 'no_time_budget', array(), $started_at );
			}

			$names = array_keys( $this->steps );
			if ( ! $include_tables ) {
				$names = array_values( array_diff( $names, self::TABLE_STEPS ) );
			}

			// The log step and the diagnostic line share the quiet, short-lock scope with the table steps: a
			// database error in housekeeping must not print into an AJAX or admin response, and a lock must
			// not hold the request for the database's default wait.
			$results = MaintenanceDatabase::run_quietly(
				function () use ( $names, $budget ): array {
					$step_results = array();
					foreach ( $names as $index => $name ) {
						$is_last               = ( count( $names ) - 1 ) === $index;
						$step_results[ $name ] = $this->run_step( $name, $budget, $is_last );
					}

					$this->log_outcome( $step_results );

					return $step_results;
				}
			);

			return $this->build_result( 'completed', '', $results, $started_at );
		} catch ( \Throwable $e ) {
			return $this->build_result( 'failed', 'exception', array(), $started_at, array( 'error' => $e->getMessage() ) );
		}
	}

	/**
	 * Builds the status array every maintenance step returns.
	 *
	 * Mirrors the log's status so one shape covers every step.
	 *
	 * @param string $status     `cleaned`, `partial` or `failed`.
	 * @param string $reason     Machine-readable detail for a non-clean status.
	 * @param float  $started_at Step start from microtime( true ).
	 * @param array  $extra      Fields that replace the defaults, such as `rows_deleted` and `batches`.
	 * @return array
	 */
	public static function build_status( string $status, string $reason, float $started_at, array $extra = array() ): array {
		return array_merge(
			array(
				'status'                => $status,
				'reason'                => $reason,
				'rows_deleted'          => 0,
				'batches'               => 0,
				'has_backlog_remaining' => false,
				'elapsed_seconds'       => round( microtime( true ) - $started_at, 6 ),
			),
			$extra
		);
	}

	/**
	 * Runs one step with its share of the pass, turning any failure into a status.
	 *
	 * @param string            $name    Step name.
	 * @param MaintenanceBudget $budget  Budget for the whole pass.
	 * @param bool              $is_last Whether no step follows this one.
	 * @return array Step status.
	 */
	private function run_step( string $name, MaintenanceBudget $budget, bool $is_last ): array {
		$started_at = microtime( true );

		try {
			if ( $budget->is_exhausted() ) {
				return self::build_status( 'partial', 'time_budget_exceeded', $started_at, array( 'has_backlog_remaining' => true ) );
			}

			$step_budget = $this->budget_for( $name, $budget, $is_last );
			$status      = call_user_func( $this->steps[ $name ], $step_budget );
			if ( ! is_array( $status ) ) {
				return self::build_status( 'failed', 'invalid_status', $started_at );
			}

			return $status;
		} catch ( \Throwable $e ) {
			return self::build_status( 'failed', 'exception', $started_at, array( 'error' => $e->getMessage() ) );
		}
	}

	/**
	 * Chooses the share of the remaining pass a step may use.
	 *
	 * @param string            $name    Step name.
	 * @param MaintenanceBudget $budget  Budget for the whole pass.
	 * @param bool              $is_last Whether no step follows this one.
	 * @return MaintenanceBudget
	 */
	private function budget_for( string $name, MaintenanceBudget $budget, bool $is_last ): MaintenanceBudget {
		if ( $is_last ) {
			return $name === self::STEP_LOG ? $budget->slice( 1.0, (float) Logger::LOG_CLEANUP_MAX_SECONDS ) : $budget;
		}

		if ( self::STEP_LOG === $name ) {
			return $budget->slice( self::LOG_SHARE, (float) Logger::LOG_CLEANUP_MAX_SECONDS );
		}

		return $budget->slice( self::TASKS_SHARE );
	}

	/**
	 * Writes one debug line per table step that removed rows or failed; clean passes stay silent.
	 *
	 * @param array $results Step statuses keyed by step name.
	 * @return void
	 */
	private function log_outcome( array $results ): void {
		$labels = array(
			self::STEP_TASKS          => 'Task maintenance',
			self::STEP_IMPORT_ENTRIES => 'Import entry maintenance',
		);

		foreach ( $labels as $name => $label ) {
			if ( ! isset( $results[ $name ] ) || ! is_array( $results[ $name ] ) ) {
				continue;
			}

			$status = $results[ $name ];
			if ( empty( $status['rows_deleted'] ) && 'failed' !== ( $status['status'] ?? '' ) ) {
				continue;
			}

			$reason = (string) ( $status['reason'] ?? '' );
			$line   = $label . ' completed [status=' . ( $status['status'] ?? 'unknown' )
				. '; reason=' . ( '' !== $reason ? $reason : 'none' )
				. '; rows_deleted=' . intval( $status['rows_deleted'] ?? 0 )
				. '; batches=' . intval( $status['batches'] ?? 0 )
				. '; backlog=' . ( ! empty( $status['has_backlog_remaining'] ) ? 'true' : 'false' )
				. '; elapsed_seconds=' . ( $status['elapsed_seconds'] ?? 0 )
				. ( isset( $status['error'] ) ? '; error=' . $status['error'] : '' )
				. ']';

			try {
				Logger::log_diagnostic( Logger::DIAGNOSTIC_VERBOSITY_DEBUG, $line );
			} catch ( \Throwable $e ) {
				// Diagnostics must not turn housekeeping into a failure.
				unset( $e );
			}
		}
	}

	/**
	 * @param string $status     Pass status.
	 * @param string $reason     Machine-readable detail.
	 * @param array  $steps      Step statuses keyed by name.
	 * @param float  $started_at Pass start from the clock.
	 * @param array  $extra      Extra fields.
	 * @return array
	 */
	private function build_result( string $status, string $reason, array $steps, float $started_at, array $extra = array() ): array {
		return array_merge(
			array(
				'status'          => $status,
				'reason'          => $reason,
				'steps'           => $steps,
				'elapsed_seconds' => round( $this->now() - $started_at, 6 ),
			),
			$extra
		);
	}

	/**
	 * @return float
	 */
	private function now(): float {
		return null === $this->clock ? microtime( true ) : (float) call_user_func( $this->clock );
	}
}
