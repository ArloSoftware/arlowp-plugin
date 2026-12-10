<?php
/**
 * The sessions and presenters loaded for one event list render.
 */

namespace ArloTraining\Shortcodes;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Holds the rows that one `[arlo_event_list_item]` render reads, and only for that import and region.
 *
 * Immutable once built. Build it with {@see EventRowBatchContext::load()}, which decides which ids the
 * list needs, and publish it for the duration of a render with {@see EventRowBatch::with_rows()}.
 *
 * @internal
 */
final class EventRowBatchContext {

	/** @var int */
	private $import_id;

	/** @var string */
	private $region;

	/** @var array<int, array<int, array<string, mixed>>> Session rows keyed by parent e_arlo_id. */
	private $sessions;

	/** @var array<int, array<int, array<string, mixed>>> Presenter rows keyed by e_id. */
	private $presenters;

	/**
	 * @param int                                              $import_id  Import id the rows belong to.
	 * @param string                                           $region     Region the session rows were loaded for.
	 * @param array<int, array<int, array<string, mixed>>>     $sessions   Session rows keyed by parent e_arlo_id.
	 * @param array<int, array<int, array<string, mixed>>>     $presenters Presenter rows keyed by e_id.
	 */
	public function __construct( int $import_id, string $region, array $sessions, array $presenters ) {
		$this->import_id  = $import_id;
		$this->region     = $region;
		$this->sessions   = $sessions;
		$this->presenters = $presenters;
	}

	/**
	 * Loads what a list of events renders.
	 *
	 * Presenters are loaded for the events and, when sessions were loaded, for their sessions too.
	 *
	 * @param EventRowLoader                  $loader          Data access for the active import and region.
	 * @param array<int, array<string, mixed>> $events          Top-level event rows of the list.
	 * @param bool                            $with_sessions   Whether the list template renders sessions.
	 * @param bool                            $with_presenters Whether the list template renders presenters.
	 * @return self
	 */
	public static function load( EventRowLoader $loader, array $events, bool $with_sessions, bool $with_presenters ): self {
		$sessions   = $with_sessions ? $loader->fetch_sessions_by_parent_arlo_ids( array_column( $events, 'e_arlo_id' ) ) : [];
		$presenters = [];

		if ( $with_presenters ) {
			$e_ids = array_column( $events, 'e_id' );

			foreach ( $sessions as $rows ) {
				foreach ( $rows as $row ) {
					$e_ids[] = $row['e_id'];
				}
			}

			$presenters = $loader->fetch_presenters_by_event_ids( $e_ids );
		}

		return new self( $loader->get_import_id(), $loader->get_region(), $sessions, $presenters );
	}

	/**
	 * Returns the sessions of an event, or null when they were not loaded for this import and region.
	 *
	 * @param int|string $parent_arlo_id Parent event e_arlo_id.
	 * @param int|string $import_id      Import id of the caller.
	 * @param string     $region         Region of the caller.
	 * @return array<int, array<string, mixed>>|null Rows in the shape of the single-event query.
	 */
	public function get_sessions_for( $parent_arlo_id, $import_id, string $region ): ?array {
		if ( (int) $import_id !== $this->import_id || $region !== $this->region ) {
			return null;
		}

		return $this->sessions[ (int) $parent_arlo_id ] ?? null;
	}

	/**
	 * Returns the presenters of an event or session, or null when they were not loaded for this import.
	 *
	 * @param int|string $e_id      Event or session e_id.
	 * @param int|string $import_id Import id of the caller.
	 * @return array<int, array<string, mixed>>|null Rows in the shape of the single-event query.
	 */
	public function get_presenters_for( $e_id, $import_id ): ?array {
		if ( (int) $import_id !== $this->import_id ) {
			return null;
		}

		return $this->presenters[ (int) $e_id ] ?? null;
	}
}
