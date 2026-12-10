<?php

namespace ArloTraining\Hosts;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * The settings screen row for the Kinsta cache integration, and the rules for saving its settings.
 *
 * KinstaCachePurge decides when to ask Kinsta for a purge and owns the setting names and the interval choices. This
 * class lets an administrator change those settings in the Misc tab, and keeps them intact when the form is saved.
 *
 * Remarks:
 * - The row is added from here, at admin_init priority 11, so the plugin's own settings classes do not change.
 * - The row is shown only when a Kinsta MU plugin is present. A save from any other site omits the settings, so the
 *   stored values are carried over rather than dropped.
 * - An unchecked box posts nothing, so each box is preceded by a hidden 0.
 */
class KinstaCachePurgeSettings {

	/** Settings page that the row is added to. */
	const SETTINGS_PAGE = 'arlo-for-wordpress';

	/** Settings section that the row is added to. */
	const SETTINGS_SECTION = 'arlo_misc_section';

	/** Documentation for this setting, which the row links to. */
	const DOCUMENTATION_URL = 'https://developer.arlo.co/doc/wordpress/caching#kinsta';

	/** Documentation on choosing between current pages and a warm cache, which the visible link under the setting opens. */
	const PERFORMANCE_DOCUMENTATION_URL = 'https://developer.arlo.co/doc/wordpress/caching#kinsta-choosing';

	/**
	 * The integration whose settings are shown.
	 *
	 * @var KinstaCachePurge
	 */
	private $purge;

	/**
	 * Builds the settings screen for the given integration.
	 *
	 * @param KinstaCachePurge $purge Integration whose settings are shown.
	 */
	public function __construct( KinstaCachePurge $purge ) {
		$this->purge = $purge;
	}

	/**
	 * Adds the save-path filters and the settings row.
	 *
	 * @return void
	 */
	public function add_hooks(): void {
		add_filter( 'pre_update_option_arlo_settings', array( $this, 'carry_over_settings' ), 11, 2 );
		add_filter( 'sanitize_option_arlo_settings', array( $this, 'normalise_settings' ), 11 );
		add_action( 'update_option_arlo_settings', array( $this, 'reschedule_after_save' ) );
		add_action( 'admin_init', array( $this, 'add_settings_field' ), 11 );
	}

	/**
	 * Moves a waiting purge to the deadline the saved throttle settings allow.
	 *
	 * @return void
	 */
	public function reschedule_after_save(): void {
		try {
			$this->purge->reschedule_pending_purge();
		} catch ( \Throwable $exception ) {
			return;
		}
	}

	/**
	 * Keeps the integration's settings through a save that does not post them, and stops a held purge when it is turned off.
	 *
	 * @param mixed $new_value New settings.
	 * @param mixed $old_value Stored settings.
	 * @return mixed
	 */
	public function carry_over_settings( $new_value, $old_value ) {
		if ( ! is_array( $new_value ) ) {
			return $new_value;
		}

		// A failure here must never stop settings being saved, so the posted values are kept as they are.
		try {
			$old_value = is_array( $old_value ) ? $old_value : array();
			foreach ( array( KinstaCachePurge::SETTING_ENABLED, KinstaCachePurge::SETTING_THROTTLE, KinstaCachePurge::SETTING_THROTTLE_INTERVAL ) as $key ) {
				if ( ! array_key_exists( $key, $new_value ) && array_key_exists( $key, $old_value ) ) {
					$new_value[ $key ] = $old_value[ $key ];
				}
			}

			if ( ! $this->purge->is_enabled( $new_value ) ) {
				wp_clear_scheduled_hook( KinstaCachePurge::PURGE_DUE_HOOK );
			}
		} catch ( \Throwable $exception ) {
			return $new_value;
		}

		return $new_value;
	}

	/**
	 * Reduces the integration's settings to the values the plugin understands.
	 *
	 * @param mixed $value Settings after the plugin's own sanitising.
	 * @return mixed
	 */
	public function normalise_settings( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		// A failure here must never stop settings being saved, so the values are kept as they are.
		try {
			foreach ( array( KinstaCachePurge::SETTING_ENABLED, KinstaCachePurge::SETTING_THROTTLE ) as $key ) {
				if ( array_key_exists( $key, $value ) ) {
					$value[ $key ] = ( is_scalar( $value[ $key ] ) && '1' === (string) $value[ $key ] ) ? '1' : '0';
				}
			}
			if ( array_key_exists( KinstaCachePurge::SETTING_THROTTLE_INTERVAL, $value ) ) {
				$value[ KinstaCachePurge::SETTING_THROTTLE_INTERVAL ] = (string) $this->purge->normalise_throttle_interval( $value[ KinstaCachePurge::SETTING_THROTTLE_INTERVAL ] );
			}
		} catch ( \Throwable $exception ) {
			return $value;
		}

		return $value;
	}

	/**
	 * Adds the row to the Misc tab when a Kinsta MU plugin is present.
	 *
	 * @return void
	 */
	public function add_settings_field(): void {
		try {
			if ( null === $this->purge->get_mu_version() ) {
				return;
			}

			add_settings_field(
				'arlo_kinsta_cache_purge_setting',
				esc_html__( 'Kinsta cache', 'arlo-training-and-event-management-system' ) . ' <a href="' . esc_url( self::DOCUMENTATION_URL ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr__( 'Kinsta cache documentation', 'arlo-training-and-event-management-system' ) . '"><i class="arlo-icons8 arlo-icons8-help-filled size-16" aria-hidden="true"></i></a>',
				array( $this, 'render_settings_field' ),
				self::SETTINGS_PAGE,
				self::SETTINGS_SECTION
			);
		} catch ( \Throwable $exception ) {
			return;
		}
	}

	/**
	 * Prints the row, or the reason it cannot be used on this site.
	 *
	 * The row is built before anything is printed, so a failure leaves the Misc tab without the row and never half of it.
	 *
	 * @return void
	 */
	public function render_settings_field(): void {
		ob_start();
		try {
			$this->print_settings_field();
		} catch ( \Throwable $exception ) {
			ob_end_clean();
			return;
		}

		echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The buffer holds markup that print_settings_field() escaped as it was written.
	}

	/**
	 * Writes the row, or the reason it cannot be used on this site.
	 *
	 * @return void
	 */
	private function print_settings_field(): void {
		if ( ! $this->purge->is_supported() ) {
			echo '<p class="description">' . sprintf(
				/* translators: %s: the version of the Kinsta MU plugin installed on this site */
				esc_html__( 'This site\'s Kinsta MU plugin (version %s) is too old to clear its cache after imports. Update it in MyKinsta (Sites > the site > Plugins and themes > Kinsta Must-use plugins > Update plugin) to turn this on.', 'arlo-training-and-event-management-system' ),
				esc_html( (string) $this->purge->get_mu_version() )
			) . '</p>';
			return;
		}

		$settings        = $this->get_settings();
		$enabled_name    = 'arlo_settings[' . KinstaCachePurge::SETTING_ENABLED . ']';
		$throttle_name   = 'arlo_settings[' . KinstaCachePurge::SETTING_THROTTLE . ']';
		$interval_name   = 'arlo_settings[' . KinstaCachePurge::SETTING_THROTTLE_INTERVAL . ']';
		$throttle_is_on  = $this->purge->get_throttle_seconds() > 0;
		$current_seconds = $this->purge->normalise_throttle_interval( $settings[ KinstaCachePurge::SETTING_THROTTLE_INTERVAL ] ?? null );

		echo '<fieldset class="arlo-kinsta-cache-purge">';
		echo '<legend class="screen-reader-text"><span>' . esc_html__( 'Kinsta cache', 'arlo-training-and-event-management-system' ) . '</span></legend>';

		echo '<input type="hidden" name="' . esc_attr( $enabled_name ) . '" value="0">';
		echo '<label class="arlo-kinsta-label" for="arlo_kinsta_cache_purge"><input type="checkbox" name="' . esc_attr( $enabled_name ) . '" value="1" id="arlo_kinsta_cache_purge"' . ( $this->purge->is_enabled( $settings ) ? ' checked="checked"' : '' ) . '> ';
		echo '<span>' . esc_html__( 'Clear Kinsta\'s cached pages after each import (recommended)', 'arlo-training-and-event-management-system' ) . '</span></label>';
		echo '<p class="description arlo-kinsta-detail">' . esc_html__( 'Clears Kinsta\'s cached copies of all pages (not only Arlo\'s), including any edge cache.', 'arlo-training-and-event-management-system' )
			. '<br>' . esc_html__( 'Turn this off if you manage Kinsta\'s cache yourself.', 'arlo-training-and-event-management-system' ) . '</p>';

		echo '<div class="arlo-kinsta-throttle">';
		echo '<div class="arlo-kinsta-throttle-line">';
		echo '<input type="hidden" name="' . esc_attr( $throttle_name ) . '" value="0">';
		echo '<label class="arlo-kinsta-label" for="arlo_kinsta_cache_purge_throttle"><input type="checkbox" name="' . esc_attr( $throttle_name ) . '" value="1" id="arlo_kinsta_cache_purge_throttle"' . ( $throttle_is_on ? ' checked="checked"' : '' ) . '> ';
		echo '<span>' . esc_html__( 'Limit clearing to no more than once every', 'arlo-training-and-event-management-system' ) . '</span></label>';
		echo '<select name="' . esc_attr( $interval_name ) . '" id="arlo_kinsta_cache_purge_interval" aria-label="' . esc_attr__( 'Minimum time between cache clears', 'arlo-training-and-event-management-system' ) . '">';
		foreach ( KinstaCachePurge::THROTTLE_INTERVALS_SECONDS as $seconds ) {
			echo '<option value="' . esc_attr( (string) $seconds ) . '"' . selected( $current_seconds, $seconds, false ) . '>' . esc_html( $this->get_interval_label( $seconds ) ) . '</option>';
		}
		echo '</select></div>';
		echo '<p class="description arlo-kinsta-detail">' . esc_html__( 'The default is to clear it after every import, about every 30 minutes on production sites. With a limit, changes from imports might not appear on your site until the time you choose has passed.', 'arlo-training-and-event-management-system' ) . '</p>';
		echo '</div>';
		echo '<p class="description arlo-kinsta-note"><a href="' . esc_url( self::PERFORMANCE_DOCUMENTATION_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Learn more about managing cache performance', 'arlo-training-and-event-management-system' ) . '</a></p>';

		if ( $this->purge->is_autopurge_disabled() ) {
			echo '<p class="description">' . esc_html__( 'Kinsta\'s automatic cache clearing, or its clearing for option changes, is turned off for this site, so this setting has no effect.', 'arlo-training-and-event-management-system' ) . '</p>';
		}

		echo '<p class="description arlo-kinsta-status">' . implode( '<br>', array_map( 'esc_html', $this->get_status_lines() ) ) . '</p>';
		echo '</fieldset>';
	}

	/**
	 * Describes the last purge request and any request that is waiting for the interval to end, one line each.
	 *
	 * @return string[]
	 */
	private function get_status_lines(): array {
		$last    = $this->purge->get_last_requested();
		$pending = $this->purge->get_scheduled_purge();
		$lines   = [];

		if ( null === $last ) {
			$lines[] = __( 'No cache clear has been requested yet.', 'arlo-training-and-event-management-system' );
		} else {
			$last_time = (int) $last;
			$ago       = time() - $last_time < 60
				? __( 'just now', 'arlo-training-and-event-management-system' )
				/* translators: %s: human-readable time difference, e.g. "2 hours" */
				: sprintf( __( '%s ago', 'arlo-training-and-event-management-system' ), human_time_diff( $last_time, time() ) );

			/* translators: 1: date and time in UTC, 2: how long ago, e.g. "5 minutes ago" */
			$lines[] = sprintf( __( 'Last cache clear requested: %1$s (%2$s)', 'arlo-training-and-event-management-system' ), $this->format_utc( $last_time ), $ago );
		}

		if ( null !== $pending ) {
			/* translators: %s: date and time in UTC */
			$lines[] = sprintf( __( 'Next clear scheduled: %s', 'arlo-training-and-event-management-system' ), $this->format_utc( $pending ) );
		}

		return $lines;
	}

	/**
	 * Formats a timestamp the way the Last sync status does: year-month-day, 24-hour time and UTC.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	private function format_utc( int $timestamp ): string {
		return wp_date( 'Y-m-d H:i:s', $timestamp, new \DateTimeZone( 'UTC' ) ) . ' UTC';
	}

	/**
	 * Returns the interval label shown in the settings screen.
	 *
	 * @param int $seconds One of KinstaCachePurge::THROTTLE_INTERVALS_SECONDS.
	 * @return string
	 */
	private function get_interval_label( int $seconds ): string {
		$labels = array(
			1800  => __( '30 minutes', 'arlo-training-and-event-management-system' ),
			3600  => __( '1 hour', 'arlo-training-and-event-management-system' ),
			7200  => __( '2 hours', 'arlo-training-and-event-management-system' ),
			21600 => __( '6 hours', 'arlo-training-and-event-management-system' ),
			43200 => __( '12 hours', 'arlo-training-and-event-management-system' ),
		);

		return $labels[ $seconds ] ?? '';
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
}
