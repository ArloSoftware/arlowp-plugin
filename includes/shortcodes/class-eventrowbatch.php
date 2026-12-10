<?php
/**
 * Scopes batched event rows to one event list render.
 */

namespace ArloTraining\Shortcodes;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Publishes the rows of an event list to the shortcodes rendered inside it.
 *
 * `[arlo_event_session_list_item]` and `[arlo_event_presenters]` are separate `do_shortcode` callbacks, so
 * they cannot be handed the rows as arguments. This publishes them for exactly the duration of a callable
 * and restores the enclosing list's rows afterwards, including when the callable throws and when lists are
 * nested. A shortcode that finds no rows loads its own, so a missing or failed batch never changes output.
 *
 * Without this, every event and session in a list ran its own sessions and presenters query on each
 * uncached render. {@see EventRowLoader} holds the queries and {@see EventRowBatchContext} the rows.
 *
 * @internal
 */
final class EventRowBatch {

	/** @var EventRowBatchContext|null */
	private static $current = null;

	/**
	 * Loads the rows a list renders, runs the render with them published, then restores the previous rows.
	 *
	 * @param array<int, array<string, mixed>> $events          Top-level event rows of the list.
	 * @param int|string                       $import_id       Active import id.
	 * @param string                           $region          Active region code, or an empty string.
	 * @param bool                             $with_sessions   Whether the list template renders sessions.
	 * @param bool                             $with_presenters Whether the list template renders presenters.
	 * @param callable                         $render          Renders the list.
	 * @return mixed What $render returns.
	 */
	public static function with_rows( array $events, $import_id, string $region, bool $with_sessions, bool $with_presenters, callable $render ) {
		$context = EventRowBatchContext::load(
			new EventRowLoader( $import_id, $region ),
			$events,
			$with_sessions,
			$with_presenters
		);

		return self::with_context( $context, $render );
	}

	/**
	 * Publishes an existing context for the duration of a callable.
	 *
	 * @param EventRowBatchContext $context Rows to publish.
	 * @param callable             $render  Renders the list.
	 * @return mixed What $render returns.
	 */
	public static function with_context( EventRowBatchContext $context, callable $render ) {
		$previous      = self::$current;
		self::$current = $context;

		try {
			return $render();
		} finally {
			self::$current = $previous;
		}
	}

	/**
	 * Returns the sessions of an event from the list being rendered, or null to load them directly.
	 *
	 * @param int|string $parent_arlo_id Parent event e_arlo_id.
	 * @param int|string $import_id      Import id of the caller.
	 * @param string     $region         Region of the caller.
	 * @return array<int, array<string, mixed>>|null
	 */
	public static function get_sessions_for( $parent_arlo_id, $import_id, string $region ): ?array {
		return null === self::$current ? null : self::$current->get_sessions_for( $parent_arlo_id, $import_id, $region );
	}

	/**
	 * Returns the presenters of an event or session from the list being rendered, or null to load them directly.
	 *
	 * @param int|string $e_id      Event or session e_id.
	 * @param int|string $import_id Import id of the caller.
	 * @return array<int, array<string, mixed>>|null
	 */
	public static function get_presenters_for( $e_id, $import_id ): ?array {
		return null === self::$current ? null : self::$current->get_presenters_for( $e_id, $import_id );
	}
}
