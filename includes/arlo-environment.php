<?php

namespace ArloTraining;

use ArloTraining\Utilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Describes the execution limits of the current PHP request for the importer.
 *
 * Remarks:
 * - The importer is cooperative: it never gets interrupted, it asks `check_viable_execution_environment()`
 *   between units of work and saves its position when the request has used its working budget.
 * - The working budget is `TIME_LIMIT_SECONDS` seconds counted from `start_time`, which a running import step sets,
 *   or 90% of the PHP memory limit, whichever comes first. It is deliberately shorter than any host's hard limit.
 * - `arlo_set_time_limit()` separately asks PHP for a longer hard limit for the duration of an import
 *   request. Hosts may refuse it, so the working budget does not depend on it.
 * - Time is counted in whole seconds from `time()`, so the budget is accurate to about one second.
 */
class Environment {

	/**
	 * Seconds an import step may work before it should save its position and stop.
	 */
	const TIME_LIMIT_SECONDS = 20;

	/**
	 * Former, lowercase name of `TIME_LIMIT_SECONDS`, kept so existing references keep working.
	 *
	 * @deprecated Use `TIME_LIMIT_SECONDS`.
	 */
	const time_limit = self::TIME_LIMIT_SECONDS; // phpcs:ignore Generic.NamingConventions.UpperCaseConstantName.ClassConstantNotUpperCase -- Historical public name kept as an alias of TIME_LIMIT_SECONDS.

	/**
	 * Unix time at which the current import step began, or null before any step has started in this request.
	 *
	 * @var int|null
	 */
	public $start_time;

	/**
	 * The PHP memory limit in bytes; unlimited is reported as 32 GB.
	 *
	 * @var int
	 */
	protected $memory_limit;

	/**
	 * Reads the PHP memory limit once for the request.
	 */
	public function __construct() {
		$this->memory_limit = $this->get_memory_limit();
	}

	/**
	 * Raises PHP's execution time limit for the current request, as far as the host allows.
	 *
	 * Callers set the limit before import work and restore it afterwards with the value returned here.
	 *
	 * @param int|string $time Seconds to allow; the limit restarts from now when `set_time_limit()` is available.
	 * @return string|false The limit that was in force before the change, for restoring.
	 */
	public function arlo_set_time_limit( $time ) {
		$original_time_limit = ini_get( 'max_execution_time' );
		$disabled_functions  = array_map( 'trim', explode( ',', ini_get( 'disable_functions' ) ) );

		if ( ! in_array( 'ini_set', $disabled_functions, true ) ) {
			// phpcs:ignore WordPress.PHP.IniSet.max_execution_time_Disallowed, Squiz.PHP.DiscouragedFunctions.Discouraged -- Best-effort attempt to extend execution time on hosts where changing max_execution_time is allowed; set_time_limit() below resets the timer when available.
			ini_set( 'max_execution_time', $time );
		}

		if ( ! in_array( 'set_time_limit', $disabled_functions, true ) ) {
			set_time_limit( $time ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Required for long-running import processes. Even if it might not be 100% successful, it's worth a try.
		}

		return $original_time_limit;
	}

	/**
	 * Whether the current step may keep working.
	 *
	 * @return bool False once the step has used its time budget or memory is nearly exhausted.
	 */
	public function check_viable_execution_environment() {
		return ! ( $this->time_exceeded() || $this->memory_exceeded() );
	}

	/**
	 * Seconds left in the current import step's working budget.
	 *
	 * Mirrors check_viable_execution_environment(): the budget is `TIME_LIMIT_SECONDS` seconds from `start_time`,
	 * and is treated as spent once memory use is high. Unlike that check it reports "no budget" rather than
	 * "spent" when no step has started, because `start_time` is then unset and there is nothing to count from.
	 *
	 * @return float|null Remaining seconds, never negative, or null when no step has started in this request.
	 */
	public function get_remaining_seconds(): ?float {
		if ( empty( $this->start_time ) ) {
			return null;
		}

		if ( $this->memory_exceeded() ) {
			return 0.0;
		}

		return max( 0.0, (float) ( $this->start_time + self::TIME_LIMIT_SECONDS - time() ) );
	}

	/**
	 * Reads the PHP memory limit in bytes.
	 *
	 * @return int Bytes; an unlimited setting is reported as 32 GB so that the 90% check still has a ceiling.
	 */
	protected function get_memory_limit() {
		if ( function_exists( 'ini_get' ) ) {
			$memory_limit_setting = ini_get( 'memory_limit' );
			$memory_limit         = Utilities::settingToMegabytes( $memory_limit_setting );
		} else {
			// Sensible default.
			$memory_limit = '128M';
		}

		if ( ! $memory_limit || -1 === $memory_limit ) {
			// Unlimited, set to 32GB.
			$memory_limit = '32000M';
		}

		return intval( $memory_limit ) * 1024 * 1024;
	}

	/**
	 * Whether the current step has used its time budget.
	 *
	 * With no `start_time` the budget counts from the epoch and is therefore spent, which is why callers that can
	 * run before any step has started use get_remaining_seconds() instead.
	 *
	 * @return bool
	 */
	protected function time_exceeded() {
		$finish = $this->start_time + self::TIME_LIMIT_SECONDS;

		return time() >= $finish;
	}

	/**
	 * Whether memory use has reached 90% of the PHP memory limit.
	 *
	 * @return bool
	 */
	protected function memory_exceeded() {
		$memory_limit   = $this->memory_limit * 0.9; // 90% of max memory
		$current_memory = memory_get_usage( true );

		return $current_memory >= $memory_limit;
	}
}
