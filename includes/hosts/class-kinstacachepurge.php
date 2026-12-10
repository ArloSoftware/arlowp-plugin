<?php

namespace ArloTraining\Hosts;

use ArloTraining\CacheControl;
use ArloTraining\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

require_once __DIR__ . '/class-kinstacachepurgesettings.php';

/**
 * Requests a Kinsta cache purge after an import makes data live.
 *
 * It listens for the arlo_page_cache_purge_requested action and schedules a WP-Cron event. When the event runs it asks Kinsta
 * to clear its site cache. Nothing is requested from Kinsta in the announcing request, so an import neither waits on Kinsta
 * nor shares its failures.
 *
 * There are two ways to ask, from the Kinsta MU plugin source and documentation:
 * - Directly. Kinsta\Cache_Purge::purge_complete_site_cache(), on $kinsta_muplugin->kinsta_cache_purge, is what the "Clear Site
 *   Cache" button runs. It clears the site cache and the edge cache and leaves the CDN and the object cache alone. It is not
 *   documented as a public interface, so it is used only when the object offers it, and a call that fails falls back to the
 *   option marker. Kinsta does not apply its global autopurge switch to it, so is_autopurge_disabled() does, along with its option controller.
 * - Through the option marker. The filter kinsta/kmp/cache/autopurge/wp/options lists the options whose change purges. A purge
 *   is triggered by updated_option and not added_option, so the marker is created first and always set to a new value. It runs
 *   synchronously inside update_option() and clears the site cache, the CDN and, with wp_cache_flush(), the entire object
 *   cache and not only Arlo's entries. The trigger cannot choose between them. CDN autopurge needs MU plugin 3.7.0.
 * If any of this changes, the integration has no effect. It may still schedule the event and change the marker.
 *
 * Kinsta rate limits its purge calls, so an import must ask for one purge. Two within a few seconds make the second call to
 * the CDN endpoint fail, and Kinsta logs it.
 *
 * Kinsta's per-post purge was rejected: Arlo data is shown through shortcodes on any page, so the pages an import
 * affects cannot be listed.
 */
class KinstaCachePurge {

	/** Option that holds when the site cache was last cleared directly. Kinsta does not watch it, so writing it never purges. */
	const LAST_REQUESTED_OPTION = 'arlo_kinsta_cache_purge_last';

	/** Name Kinsta gives its autopurge controller for option changes, the key in its stored autopurge settings. */
	const OPTION_CONTROLLER = 'wp_option_controller';

	/** Option that Kinsta is asked to watch, on a MU plugin that cannot be asked directly; its changing value is the purge request. */
	const MARKER_OPTION = 'arlo_kinsta_cache_purge_requested';

	/** Cron event that requests the purge, outside the request that announced it. */
	const PURGE_DUE_HOOK = 'arlo_kinsta_cache_purge_due';

	/** Option that holds when data last changed. Kinsta does not watch it. A cron run that finds the marker newer has nothing left to request. */
	const ANNOUNCED_OPTION = 'arlo_kinsta_cache_purge_announced';

	/** Kinsta filter that lists the options whose change purges every cache. */
	const KINSTA_OPTIONS_FILTER = 'kinsta/kmp/cache/autopurge/wp/options';

	/** Oldest Kinsta MU plugin accepted. The options filter exists from 3.4.0; 3.6.0 added the namespaced version constant and fixed crashes when purging the object cache on busy sites, which the option marker triggers on every import. */
	const MIN_MU_VERSION = '3.6.0';

	/** Setting that turns the purge request on; an absent value means on. */
	const SETTING_ENABLED = 'kinsta_cache_purge';

	/** Setting that turns the throttle on; an absent value means off. */
	const SETTING_THROTTLE = 'kinsta_cache_purge_throttle';

	/** Setting that holds the throttle interval in seconds. */
	const SETTING_THROTTLE_INTERVAL = 'kinsta_cache_purge_interval';

	/** Seconds the throttle offers, in the order shown. */
	const THROTTLE_INTERVALS_SECONDS = [ 1800, 3600, 7200, 21600, 43200 ];

	/** Seconds used when the stored interval is missing or not on offer. */
	const DEFAULT_THROTTLE_INTERVAL_SECONDS = 3600;

	/**
	 * Reads a constant by name, returning null when it is not defined.
	 *
	 * @var callable
	 */
	private $constant_reader;

	/**
	 * Returns the current time in seconds as a float.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Returns the Kinsta MU plugin object that can clear the site cache on its own, or null when there is none.
	 *
	 * @var callable
	 */
	private $site_purger_locator;

	/**
	 * Returns whether Kinsta's global automatic cache clearing is on, or null when the MU plugin cannot say.
	 *
	 * @var callable
	 */
	private $autopurge_reader;

	/**
	 * Returns whether Kinsta's autopurge for option changes is on. The direct call does not go through that controller, so the plugin applies it.
	 *
	 * @var callable
	 */
	private $option_controller_reader;

	/**
	 * Registers the integration and its settings screen on the running site.
	 *
	 * This runs when the plugin loads, so a failure leaves the integration inactive rather than stopping the site.
	 *
	 * @return void
	 */
	public static function register(): void {
		try {
			$purge = new self();
			$purge->add_hooks();

			$settings = new KinstaCachePurgeSettings( $purge );
			$settings->add_hooks();
		} catch ( \Throwable $exception ) {
			return;
		}
	}

	/**
	 * Builds the integration.
	 *
	 * @param callable|null $constant_reader          Reads a constant by name, or returns null when it is not defined.
	 * @param callable|null $clock                    Returns the current time in seconds as a float.
	 * @param callable|null $site_purger_locator      Returns the object that clears the site cache, or null. Defaults to the one the Kinsta MU plugin keeps in its global.
	 * @param callable|null $autopurge_reader         Returns whether Kinsta's global autopurge is on, or null when unknown. Defaults to the MU plugin's own check.
	 * @param callable|null $option_controller_reader Returns whether Kinsta's autopurge for option changes is on. Defaults to the MU plugin's stored setting, which includes a setting forced by its filter.
	 */
	public function __construct( ?callable $constant_reader = null, ?callable $clock = null, ?callable $site_purger_locator = null, ?callable $autopurge_reader = null, ?callable $option_controller_reader = null ) {
		$this->constant_reader          = $constant_reader ?? static function ( string $name ) {
			return defined( $name ) ? constant( $name ) : null;
		};
		$this->clock                    = $clock ?? static function (): float {
			return microtime( true );
		};
		$this->site_purger_locator      = $site_purger_locator ?? static function () {
			$kinsta = $GLOBALS['kinsta_muplugin'] ?? null;
			$purger = is_object( $kinsta ) && isset( $kinsta->kinsta_cache_purge ) ? $kinsta->kinsta_cache_purge : null;

			return is_object( $purger ) && is_callable( array( $purger, 'purge_complete_site_cache' ) ) ? $purger : null;
		};
		$this->autopurge_reader         = $autopurge_reader ?? static function () {
			return function_exists( 'Kinsta\KMP\is_autopurge_enabled' ) ? (bool) call_user_func( 'Kinsta\KMP\is_autopurge_enabled' ) : null;
		};
		$this->option_controller_reader = $option_controller_reader ?? static function (): bool {
			$stored = get_option( 'kinsta_kmp_cache_autopurge' );
			$value  = is_array( $stored ) && array_key_exists( self::OPTION_CONTROLLER, $stored ) ? $stored[ self::OPTION_CONTROLLER ] : null;

			// Kinsta treats a missing value as on.
			return in_array( $value, array( true, 1, '1', null ), true );
		};
	}

	/**
	 * Adds the purge hooks. Kinsta applies its options filter at init priority 5, so this must run when the plugin loads.
	 *
	 * @return void
	 */
	public function add_hooks(): void {
		if ( ! $this->is_supported() || ! $this->is_enabled() ) {
			return;
		}

		add_filter( self::KINSTA_OPTIONS_FILTER, array( $this, 'add_marker_to_autopurge_options' ) );
		add_action( 'arlo_page_cache_purge_requested', array( $this, 'handle_page_cache_purged' ) );
		add_action( self::PURGE_DUE_HOOK, array( $this, 'run_due_purge' ) );
	}

	/**
	 * Schedules the purge when the plugin announces a page-cache purge for an import.
	 *
	 * This only schedules. The import carries on without waiting for Kinsta.
	 *
	 * @param string $context Why the purge was announced.
	 * @return void
	 */
	public function handle_page_cache_purged( $context ): void {
		if ( ! in_array( $context, array( CacheControl::PURGE_CONTEXT_IMPORT, CacheControl::PURGE_CONTEXT_AVAILABILITY ), true ) ) {
			return;
		}

		try {
			$skip_reason = $this->get_skip_reason();
			if ( null !== $skip_reason ) {
				$this->log_diagnostic( 'Kinsta cache clear not requested: ' . $skip_reason . '.' );
				return;
			}

			$this->record_announcement();
			$this->schedule_purge( CacheControl::PURGE_CONTEXT_IMPORT === $context ? 'an import' : 'an availability update' );
		} catch ( \Throwable $exception ) {
			$this->log_failure( $exception );
		}
	}

	/**
	 * Requests the purge from Kinsta, unless the throttle asks for it to wait.
	 *
	 * @return void
	 */
	public function run_due_purge(): void {
		try {
			$skip_reason = $this->get_skip_reason();
			if ( null !== $skip_reason ) {
				$this->log_diagnostic( 'Kinsta cache clear not requested: ' . $skip_reason . '.' );
				return;
			}

			// The throttle may have been switched on or lengthened after the event was scheduled.
			$hold_until = $this->get_hold_until();
			if ( null !== $hold_until ) {
				$this->schedule_event( $hold_until, 'because the throttle interval has not ended' );
				return;
			}

			// WP-Cron can run one event twice when two processes race over its single list of events, as seen on a Kinsta site
			// during an import. Skip a run when nothing was announced since the last request. The check is not atomic, so
			// two runs that start within the same few milliseconds can both pass it, which costs one extra purge.
			if ( ! $this->has_unrequested_announcement() ) {
				$this->log_diagnostic( 'Kinsta cache clear not requested again: nothing was announced since the last request.' );
				return;
			}

			$this->request_purge();
		} catch ( \Throwable $exception ) {
			$this->log_failure( $exception );
		}
	}

	/**
	 * Moves a waiting purge to the time the current throttle settings allow.
	 *
	 * Called after the settings are saved, so shortening or switching off the throttle does not leave a purge waiting
	 * for the old deadline. Turning the integration off is handled by the settings class, which cancels the event.
	 *
	 * @return void
	 */
	public function reschedule_pending_purge(): void {
		try {
			$scheduled = $this->get_scheduled_purge();
			if ( null === $scheduled || null !== $this->get_skip_reason() ) {
				return;
			}

			$hold_until = $this->get_hold_until();
			$when       = $hold_until ?? (int) floor( (float) call_user_func( $this->clock ) );
			if ( $when === $scheduled ) {
				return;
			}

			wp_unschedule_event( $scheduled, self::PURGE_DUE_HOOK );
			if ( $this->schedule_event( $when, 'because the throttle settings changed' ) && null === $hold_until && function_exists( 'spawn_cron' ) ) {
				spawn_cron();
			}
		} catch ( \Throwable $exception ) {
			$this->log_failure( $exception );
		}
	}

	/**
	 * Lists Kinsta's own options with the marker added; the marker is never added to a list that was replaced.
	 *
	 * @param mixed $option_names Option names Kinsta is already watching.
	 * @return array
	 */
	public function add_marker_to_autopurge_options( $option_names ): array {
		$option_names = is_array( $option_names ) ? $option_names : array();
		if ( ! in_array( self::MARKER_OPTION, $option_names, true ) ) {
			$option_names[] = self::MARKER_OPTION;
		}

		return $option_names;
	}

	/**
	 * Whether the Kinsta MU plugin is present at a version that applies the options filter.
	 *
	 * Only the leading numbers are compared, so a label after them, such as a release candidate, does not hide a newer plugin.
	 *
	 * @return bool
	 */
	public function is_supported(): bool {
		$version = $this->get_mu_version();
		if ( null === $version || 1 !== preg_match( '/^v?(\d+(?:\.\d+){0,2})/i', $version, $matches ) ) {
			return false;
		}

		// A bare 3.6 compares lower than 3.6.0 in PHP, so pad it to the three parts the minimum has.
		$numbers = array_pad( explode( '.', $matches[1] ), 3, '0' );

		return version_compare( implode( '.', $numbers ), self::MIN_MU_VERSION, '>=' );
	}

	/**
	 * Returns the Kinsta MU plugin version, or null when the plugin is not present.
	 *
	 * Kinsta deprecated KINSTAMU_VERSION in 3.6.0 in favour of a namespaced constant, so the new one is read first.
	 *
	 * @return string|null
	 */
	public function get_mu_version(): ?string {
		foreach ( array( 'Kinsta\KMP\VERSION', 'KINSTAMU_VERSION' ) as $name ) {
			$version = call_user_func( $this->constant_reader, $name );
			if ( null !== $version ) {
				return is_scalar( $version ) ? (string) $version : '';
			}
		}

		return null;
	}

	/**
	 * Whether Kinsta's automatic cache clearing has been turned off.
	 *
	 * The documented KINSTAMU_DISABLE_AUTOPURGE constant always counts. Kinsta's documentation also mentions KINSTA_DISABLE_AUTOPURGE,
	 * but the plugin source reads only KINSTAMU_DISABLE_AUTOPURGE. A MU plugin that can report its global setting is asked as well, which
	 * covers turning autopurge off on Kinsta's admin page or with WP-CLI. An older one cannot say, so only the constant is checked.
	 * Kinsta's autopurge for option changes counts too: the option marker obeys it inside Kinsta, and the direct call would not.
	 *
	 * @return bool
	 */
	public function is_autopurge_disabled(): bool {
		if ( true === call_user_func( $this->constant_reader, 'KINSTAMU_DISABLE_AUTOPURGE' ) ) {
			return true;
		}

		return false === call_user_func( $this->autopurge_reader ) || false === call_user_func( $this->option_controller_reader );
	}

	/**
	 * Returns the object that can clear Kinsta's site cache on its own, or null when this MU plugin does not offer one.
	 *
	 * @return object|null
	 */
	private function get_site_purger() {
		$purger = call_user_func( $this->site_purger_locator );

		return is_object( $purger ) ? $purger : null;
	}

	/**
	 * Whether the administrator wants a purge requested after an import; the default is yes.
	 *
	 * @param array|null $settings Settings to read, or null for the stored ones.
	 * @return bool
	 */
	public function is_enabled( ?array $settings = null ): bool {
		$settings = $settings ?? $this->get_settings();

		return ! array_key_exists( self::SETTING_ENABLED, $settings ) || '0' !== $this->to_string( $settings[ self::SETTING_ENABLED ] );
	}

	/**
	 * Returns the minimum seconds between two purge requests, or 0 when the throttle is off.
	 *
	 * @return int
	 */
	public function get_throttle_seconds(): int {
		$settings = $this->get_settings();
		if ( ! array_key_exists( self::SETTING_THROTTLE, $settings ) || '1' !== $this->to_string( $settings[ self::SETTING_THROTTLE ] ) ) {
			return 0;
		}

		return $this->normalise_throttle_interval( $settings[ self::SETTING_THROTTLE_INTERVAL ] ?? null );
	}

	/**
	 * Returns a seconds value from THROTTLE_INTERVALS_SECONDS, using the default for anything else.
	 *
	 * @param mixed $value Submitted or stored interval.
	 * @return int
	 */
	public function normalise_throttle_interval( $value ): int {
		$seconds = ( is_scalar( $value ) && is_numeric( $value ) ) ? (int) $value : 0;

		return in_array( $seconds, self::THROTTLE_INTERVALS_SECONDS, true ) ? $seconds : self::DEFAULT_THROTTLE_INTERVAL_SECONDS;
	}

	/**
	 * Returns when a purge was last requested, as a Unix time with a fraction, or null when none has been.
	 *
	 * @return float|null
	 */
	public function get_last_requested(): ?float {
		$latest = null;
		foreach ( array( self::MARKER_OPTION, self::LAST_REQUESTED_OPTION ) as $name ) {
			$stored = get_option( $name, false );
			if ( is_scalar( $stored ) && is_numeric( $stored ) && (float) $stored > 0 && ( null === $latest || (float) $stored > $latest ) ) {
				$latest = (float) $stored;
			}
		}

		return $latest;
	}

	/**
	 * Returns when the purge is scheduled to be requested, or null when none is waiting.
	 *
	 * @return int|null
	 */
	public function get_scheduled_purge(): ?int {
		$scheduled = wp_next_scheduled( self::PURGE_DUE_HOOK );

		return false === $scheduled ? null : (int) $scheduled;
	}

	/**
	 * Returns why no purge should be requested, or null when one should.
	 *
	 * @return string|null
	 */
	private function get_skip_reason(): ?string {
		if ( ! $this->is_supported() ) {
			return 'a supported Kinsta MU plugin is not present';
		}
		if ( ! $this->is_enabled() ) {
			return 'the setting is turned off';
		}
		if ( $this->is_autopurge_disabled() ) {
			return 'Kinsta automatic cache clearing is turned off';
		}

		return null;
	}

	/**
	 * Schedules the purge for as soon as the throttle allows, unless one is already waiting.
	 *
	 * A purge that is already waiting covers this one, so several imports before it runs cause a single purge.
	 *
	 * @param string $reason What announced the purge, for the diagnostic log.
	 * @return void
	 */
	private function schedule_purge( string $reason ): void {
		if ( null !== $this->get_scheduled_purge() ) {
			return;
		}

		$hold_until = $this->get_hold_until();
		$when       = $hold_until ?? (int) floor( (float) call_user_func( $this->clock ) );
		if ( ! $this->schedule_event( $when, 'after ' . $reason ) ) {
			return;
		}

		// Cron may not run for a while on a quiet site, and a purge that is due now should not wait for a visitor.
		if ( null === $hold_until && function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Records when data last changed, so a later cron run can tell whether anything is still waiting to be requested.
	 *
	 * A failure is logged and does not stop the purge from being scheduled.
	 *
	 * @return void
	 */
	private function record_announcement(): void {
		try {
			update_option( self::ANNOUNCED_OPTION, number_format( (float) call_user_func( $this->clock ), 4, '.', '' ), false );
		} catch ( \Throwable $exception ) {
			$this->log_failure( $exception );
		}
	}

	/**
	 * Whether data changed at or after the last request, so the request is still owed.
	 *
	 * Without a usable record of either time, or with a last request dated in the future, the request is owed.
	 *
	 * @return bool
	 */
	private function has_unrequested_announcement(): bool {
		$announced = get_option( self::ANNOUNCED_OPTION, false );
		$last      = $this->get_last_requested();
		if ( null === $last || ! is_scalar( $announced ) || ! is_numeric( $announced ) ) {
			return true;
		}

		return $last > (float) call_user_func( $this->clock ) || $last <= (float) $announced;
	}

	/**
	 * Returns when a purge may next be requested, or null when one may be requested now.
	 *
	 * A time in the future for the last request, such as after the clock moved back, does not hold anything back.
	 *
	 * @return int|null
	 */
	private function get_hold_until(): ?int {
		$interval = $this->get_throttle_seconds();
		$last     = $this->get_last_requested();
		if ( $interval < 1 || null === $last ) {
			return null;
		}

		$now = (float) call_user_func( $this->clock );
		if ( $last > $now || $now - $last >= $interval ) {
			return null;
		}

		return (int) ceil( $last + $interval );
	}

	/**
	 * Schedules the single cron event that requests the purge, unless one is already waiting.
	 *
	 * @param int    $when   Unix time at which the purge may be requested.
	 * @param string $reason Why it was scheduled, for the diagnostic log.
	 * @return bool Whether an event is now waiting.
	 */
	private function schedule_event( int $when, string $reason ): bool {
		if ( null !== $this->get_scheduled_purge() ) {
			return true;
		}

		if ( true !== wp_schedule_single_event( $when, self::PURGE_DUE_HOOK ) ) {
			$this->log_diagnostic( 'Kinsta cache clear could not be scheduled ' . $reason . '.' );
			return false;
		}

		$this->log_diagnostic( 'Kinsta cache clear scheduled ' . $reason . ' [due=' . gmdate( 'Y-m-d H:i:s', $when ) . ' UTC].' );
		return true;
	}

	/**
	 * Requests the purge from Kinsta.
	 *
	 * Where the Kinsta MU plugin can clear the site cache on its own, only that is cleared. If it cannot, or the request
	 * fails, the option marker is changed instead, which makes Kinsta clear the site cache, the CDN and the whole object cache.
	 *
	 * @return void
	 */
	private function request_purge(): void {
		$purger = $this->get_site_purger();
		if ( null !== $purger && $this->try_request_site_cache_purge( $purger ) ) {
			return;
		}

		$this->request_global_purge_via_marker();
	}

	/**
	 * Tries to clear Kinsta's site cache, and the edge cache with it, as a best-effort scoped purge that avoids clearing the whole
	 * Redis object cache and the CDN.
	 *
	 * The request is recorded before it is made, so a repeated cron run sees it. Kinsta's own check of its global autopurge
	 * setting is not applied to this call, so the caller has already skipped a site that turned it off.
	 *
	 * @param object $purger The Kinsta MU plugin's cache purge object.
	 * @return bool Whether Kinsta accepted the request. False means the caller should fall back to the global purge.
	 */
	private function try_request_site_cache_purge( $purger ): bool {
		update_option( self::LAST_REQUESTED_OPTION, number_format( (float) call_user_func( $this->clock ), 4, '.', '' ), false );

		try {
			$response = call_user_func( array( $purger, 'purge_complete_site_cache' ) );
		} catch ( \Throwable $exception ) {
			$this->log_failure( $exception );
			return false;
		}

		if ( is_wp_error( $response ) ) {
			$this->log_diagnostic( 'Kinsta did not accept the site cache clear: ' . $response->get_error_message() . '. Using the option trigger instead.' );
			return false;
		}

		$code = is_array( $response ) ? (int) wp_remote_retrieve_response_code( $response ) : 0;
		if ( $code < 200 || $code >= 300 ) {
			$this->log_diagnostic( 'Kinsta did not accept the site cache clear: it answered ' . $code . '. Using the option trigger instead.' );
			return false;
		}

		$this->log_notice( 'Requested Kinsta cache clear after an import changed live data' );

		return true;
	}

	/**
	 * Requests a global purge by changing the marker option's value, which makes Kinsta clear the site cache, the CDN and the
	 * whole object cache, and records the request in the log.
	 *
	 * Kinsta listens for a changed option, and WordPress reports a first write as a new option, so the marker is created first.
	 * The request is logged before the change because Kinsta runs its purge inside it.
	 *
	 * @return void
	 */
	private function request_global_purge_via_marker(): void {
		if ( false === get_option( self::MARKER_OPTION, false ) ) {
			add_option( self::MARKER_OPTION, '0', '', false );
		}

		$this->log_notice( 'Requested Kinsta cache clear after an import changed live data' );
		update_option( self::MARKER_OPTION, $this->get_next_marker_value() );
	}

	/**
	 * Returns a marker value that differs from the stored one, so the option always counts as changed.
	 *
	 * @return string
	 */
	private function get_next_marker_value(): string {
		$stored = $this->to_string( get_option( self::MARKER_OPTION, '' ) );
		$value  = (float) call_user_func( $this->clock );
		do {
			$candidate = number_format( $value, 4, '.', '' );
			$value    += 0.0001;
		} while ( $candidate === $stored );

		return $candidate;
	}

	/**
	 * Returns a value as a string, or an empty string for an array or object, so an unexpected stored value cannot raise an error.
	 *
	 * @param mixed $value Stored value.
	 * @return string
	 */
	private function to_string( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Returns the stored plugin settings.
	 *
	 * @return array
	 */
	private function get_settings(): array {
		$settings = get_option( 'arlo_settings', array() );

		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Records a diagnostic entry; a failure to log is never allowed to stop the import.
	 *
	 * @param string $message Entry text.
	 * @return void
	 */
	private function log_diagnostic( string $message ): void {
		try {
			Logger::log_diagnostic( Logger::DIAGNOSTIC_VERBOSITY_DEBUG, $message, $this->get_import_id() );
		} catch ( \Throwable $exception ) {
			return;
		}
	}

	/**
	 * Records an entry in the Arlo log; a failure to log is never allowed to stop the purge or the import.
	 *
	 * @param string $message Entry text.
	 * @return void
	 */
	private function log_notice( string $message ): void {
		try {
			Logger::log( $message, $this->get_import_id() );
		} catch ( \Throwable $exception ) {
			return;
		}
	}

	/**
	 * Records why a purge could not be scheduled or requested.
	 *
	 * @param \Throwable $exception What went wrong.
	 * @return void
	 */
	private function log_failure( \Throwable $exception ): void {
		$this->log_diagnostic( 'Kinsta cache clear failed [exception=' . get_class( $exception ) . '; message=' . $exception->getMessage() . '].' );
	}

	/**
	 * Returns the live import id for log entries, or null when there is none.
	 *
	 * @return int|null
	 */
	private function get_import_id(): ?int {
		$import_id = (int) get_option( 'arlo_import_id', 0 );

		return $import_id > 0 ? $import_id : null;
	}
}
