<?php

namespace ArloTraining;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * A wall-clock allowance for one bounded maintenance pass.
 *
 * Remarks:
 * - The deadline is absolute, so a budget handed to several steps is shared: each step sees only
 *   what earlier steps left.
 * - The clock is injectable so budget behaviour can be tested without waiting.
 */
class MaintenanceBudget {

	/** Smallest allowance worth starting a pass for, in seconds. */
	const MIN_USEFUL_SECONDS = 0.25;

	/** @var float Absolute deadline from the clock. */
	private $deadline;

	/** @var callable Returns the current time as float seconds. */
	private $clock;

	/**
	 * @param float         $deadline Absolute deadline, in the clock's seconds.
	 * @param callable|null $clock    Returns the current time as float seconds; defaults to microtime( true ).
	 */
	public function __construct( float $deadline, ?callable $clock = null ) {
		$this->deadline = $deadline;
		$this->clock    = $clock ?? static function (): float {
			return microtime( true );
		};
	}

	/**
	 * Starts a budget for a maintenance pass.
	 *
	 * @param float|null    $step_remaining Seconds left in the running import step, or null when no step budget applies.
	 * @param float         $cap            Longest the pass may run, in seconds.
	 * @param float         $reserve        Seconds of the step's budget to leave unspent.
	 * @param callable|null $clock          Optional clock for tests.
	 * @return self|null The budget, or null when too little time is left to start a pass.
	 */
	public static function start( ?float $step_remaining, float $cap, float $reserve, ?callable $clock = null ): ?self {
		$allowance = $cap;
		if ( null !== $step_remaining ) {
			$allowance = min( $cap, $step_remaining - $reserve );
		}

		if ( $allowance < self::MIN_USEFUL_SECONDS ) {
			return null;
		}

		$now = null === $clock ? microtime( true ) : (float) $clock();

		return new self( $now + $allowance, $clock );
	}

	/**
	 * Seconds left before the deadline, never negative.
	 *
	 * @return float
	 */
	public function remaining(): float {
		return max( 0.0, $this->deadline - (float) ( $this->clock )() );
	}

	/**
	 * Whether any time is left.
	 *
	 * @return bool
	 */
	public function is_exhausted(): bool {
		return $this->remaining() <= 0.0;
	}

	/**
	 * Whether a piece of work expected to take the given time still fits.
	 *
	 * @param float $seconds Expected duration, for example the previous batch's.
	 * @return bool
	 */
	public function has_time_for( float $seconds ): bool {
		return $this->remaining() > 0.0 && $this->remaining() >= $seconds;
	}

	/**
	 * A sub-budget that ends no later than this one.
	 *
	 * @param float $fraction Share of the time left now, from 0 to 1.
	 * @param float $cap      Longest the sub-budget may run, in seconds.
	 * @return self
	 */
	public function slice( float $fraction, float $cap = INF ): self {
		$fraction  = max( 0.0, min( 1.0, $fraction ) );
		$allowance = min( $this->remaining() * $fraction, $cap );
		$now       = (float) ( $this->clock )();

		return new self( $now + $allowance, $this->clock );
	}
}
