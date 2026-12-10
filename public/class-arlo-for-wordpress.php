<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
use ArloTraining\Provisioning\SchemaManager;
use ArloTraining\Logger;
use ArloTraining\VersionHandler;
use ArloTraining\Scheduler;
use ArloTraining\PluginMaintenance;
use ArloTraining\Importer\Importer;
use ArloTraining\Importer\ImportingParts;
use ArloTraining\Importer\ImportRequest;
use ArloTraining\MessageHandler;
use ArloTraining\NoticeHandler;
use ArloTraining\API\Transports\Wordpress;
use ArloTraining\API\Client;
use ArloTraining\Utilities;
use ArloTraining\CacheControl;
use ArloTraining\Environment;
use ArloTraining\ThemeManager;
use ArloTraining\TimeZoneManager;
use ArloTraining\SystemRequirements;
use ArloTraining\Redirect;
use ArloTraining\UserFlash;

/**
 * Arlo for WordPress.
 *
 * @package   Arlo_For_Wordpress
 * @author    Arlo Software <support@arlo.co>
 * @license   GPL-2.0-or-later
 * @link      https://arlo.co
 * @copyright 2015-2026 Arlo Software
 */

/**
 * Public-facing plugin class: routing, rendering, scheduling hooks and plugin lifecycle.
 *
 * @package Arlo_For_Wordpress
 */
class Arlo_For_Wordpress {

	/**
	 * Init static member with translation
	 */
	public static function init() {
		self::$post_types = array(
			'upcoming'    => array(
				'slug'          => 'upcomingevents',
				'name'          => esc_html__( 'Upcoming events', 'arlo-training-and-event-management-system' ),
				'singular_name' => esc_html__( 'Upcoming event list', 'arlo-training-and-event-management-system' ),
				'regionalized'  => true,
			),
			'event'       => array(
				'slug'          => 'event',
				'name'          => esc_html__( 'Events', 'arlo-training-and-event-management-system' ),
				'singular_name' => esc_html__( 'Catalogue', 'arlo-training-and-event-management-system' ),
				'regionalized'  => true,
			),
			'venue'       => array(
				'slug'          => 'venue',
				'name'          => esc_html__( 'Venues', 'arlo-training-and-event-management-system' ),
				'singular_name' => esc_html__( 'Venue list', 'arlo-training-and-event-management-system' ),
			),
			'presenter'   => array(
				'slug'          => 'presenter',
				'name'          => esc_html__( 'Presenters', 'arlo-training-and-event-management-system' ),
				'singular_name' => esc_html__( 'Presenter list', 'arlo-training-and-event-management-system' ),
			),
			'eventsearch' => array(
				'slug'          => 'eventsearch',
				'name'          => esc_html__( 'Event search', 'arlo-training-and-event-management-system' ),
				'singular_name' => esc_html__( 'Event search', 'arlo-training-and-event-management-system' ),
				'regionalized'  => true,
			),
			'schedule'    => array(
				'slug'          => 'schedule',
				'name'          => esc_html__( 'Schedule', 'arlo-training-and-event-management-system' ),
				'singular_name' => esc_html__( 'Schedule', 'arlo-training-and-event-management-system' ),
				'regionalized'  => true,
			),
			'oa'          => array(
				'slug'          => 'onlineactivities',
				'name'          => esc_html__( 'Online activities', 'arlo-training-and-event-management-system' ),
				'singular_name' => esc_html__( 'Online activity', 'arlo-training-and-event-management-system' ),
				'regionalized'  => true,
			),
		);

		self::get_templates();

		self::$filter_labels = array(
			'category'    => esc_html__( 'All categories', 'arlo-training-and-event-management-system' ),
			'delivery'    => esc_html__( 'All delivery options', 'arlo-training-and-event-management-system' ),
			'month'       => esc_html__( 'All months', 'arlo-training-and-event-management-system' ),
			'location'    => esc_html__( 'All locations', 'arlo-training-and-event-management-system' ),
			'state'       => esc_html__( 'Select state', 'arlo-training-and-event-management-system' ),
			'eventtag'    => esc_html__( 'Select tag', 'arlo-training-and-event-management-system' ),
			'templatetag' => esc_html__( 'Select tag', 'arlo-training-and-event-management-system' ),
			'presenter'   => esc_html__( 'All presenters', 'arlo-training-and-event-management-system' ),
			'oatag'       => esc_html__( 'All tags', 'arlo-training-and-event-management-system' ),
		);

		self::$filter_labels_v1 = array(
			'category'    => esc_html__( 'Categories', 'arlo-training-and-event-management-system' ),
			'delivery'    => esc_html__( 'Delivery Methods', 'arlo-training-and-event-management-system' ),
			'month'       => esc_html__( 'Months', 'arlo-training-and-event-management-system' ),
			'location'    => esc_html__( 'Locations', 'arlo-training-and-event-management-system' ),
			'region'      => esc_html__( 'Regions', 'arlo-training-and-event-management-system' ),
			'state'       => esc_html__( 'States', 'arlo-training-and-event-management-system' ),
			'eventtag'    => esc_html__( 'Event Tags', 'arlo-training-and-event-management-system' ),
			'templatetag' => esc_html__( 'Template Tags', 'arlo-training-and-event-management-system' ),
			'presenter'   => esc_html__( 'Presenters', 'arlo-training-and-event-management-system' ),
			'oatag'       => esc_html__( 'Tags', 'arlo-training-and-event-management-system' ),
		);
	}

	/**
	 * Minimum required PHP version
	 *
	 * @since   2.0.6
	 *
	 * @var     string
	 */
	const MIN_PHP_VERSION = '7.4.0';

	/**
	 * Maximum age, in seconds, since task_modified before an import is treated as stalled.
	 *
	 * @since   5.2.0
	 *
	 * @var     int
	 */
	const IMPORT_STALLED_TIMEOUT_SECONDS = 28 * MINUTE_IN_SECONDS;

	/**
	 * Longest an import waits for Arlo's snapshot callback, measured from the snapshot request.
	 *
	 * This is a separate limit from IMPORT_STALLED_TIMEOUT_SECONDS and IMPORT_MAX_DURATION_SECONDS.
	 * Once it passes, a missing callback fails the import and a callback that arrives later is ignored.
	 *
	 * @since   5.2.0
	 *
	 * @var     int
	 */
	const IMPORT_CALLBACK_WAIT_TIMEOUT_SECONDS = 5 * MINUTE_IN_SECONDS;

	/**
	 * Maximum total age, in seconds, since task_created before an import is stopped.
	 *
	 * @since   5.2.0
	 *
	 * @var     int
	 */
	const IMPORT_MAX_DURATION_SECONDS = 45 * MINUTE_IN_SECONDS;

	/**
	 * The default loaded theme
	 *
	 * @since   3.0
	 *
	 * @var     string
	 */
	const DEFAULT_THEME = 'jazz';

	/**
	 * The default platform name
	 *
	 * @since   3.0
	 *
	 * @var     string
	 */
	const DEFAULT_PLATFORM = 'websitetestdata';

	// Checkbox settings that are on until an administrator turns them off.
	const HEALTHCHECKS_SETTING        = 'import_connection_healthchecks_enabled';
	const SYNC_SETTING                = 'user_import_enabled';
	const SYNC_SETTINGS_ON_BY_DEFAULT = array( self::HEALTHCHECKS_SETTING, self::SYNC_SETTING );

	// Absent until an administrator decides; '1' shows the public credit.
	const POWERED_BY_SETTING = 'show_powered_by';

	// Set when an existing site upgrades, so the opt-in banner explains the credit is now off; removed once the choice is recorded.
	const POWERED_BY_UPGRADE_NOTICE_OPTION = 'arlo_powered_by_upgrade_notice';

	// Option holding the routing fingerprint that the stored rewrite rules were last flushed for.
	const REWRITE_SIGNATURE_OPTION = 'arlo_rewrite_signature';

	// Marks a stored fingerprint whose routes could not be found even right after a flush.
	const REWRITE_UNVERIFIED_SUFFIX = ':unverified';

	/**
	 * Longest meta description, in bytes, before it is cut at the next word boundary and given an ellipsis.
	 *
	 * The cut is looked for from ten bytes before this limit, so text shorter than the limit is never shortened.
	 *
	 * @var int
	 */
	const META_DESCRIPTION_MAX_LENGTH = 160;

	/**
	 * Priority at which core enqueues global styles on wp_enqueue_scripts.
	 *
	 * Core adds wp_enqueue_global_styles() to wp_enqueue_scripts without a
	 * priority in wp-includes/default-filters.php, so it runs at the default
	 * of 10. The plugin uses this value as the anchor for ordering its own
	 * stylesheets relative to core's global styles.
	 *
	 * @var int
	 */
	const WP_GLOBAL_STYLES_ENQUEUE_PRIORITY = 10;

	/**
	 * Deployment mode constants.
	 *
	 * @since   5.1.0
	 */
	const DEPLOYMENT_MODE_PRODUCTION     = 'production';
	const DEPLOYMENT_MODE_NON_PRODUCTION = 'non_production';

	/**
	 * Importer-mode values persisted in arlo_settings and sealed into each import session.
	 *
	 * FULL_DELTA retains full-shadow behavior while allowing later experimental
	 * delta behavior; it does not represent a delta-only import.
	 */
	const IMPORTER_MODE_FULL       = 'full';
	const IMPORTER_MODE_FULL_DELTA = 'full_delta';

	// Service escape hatch, absent or '0' by default: '1' makes new imports store region IDs as the pre-5.2.0 five-character column did.
	const LEGACY_REGION_ID_HANDLING_SETTING = 'legacy_region_id_handling';

	/**
	 * Minimum age for showing the sync error notice after a confirmed failure.
	 *
	 * @since   5.1.0
	 */
	const SYNC_ERROR_NOTICE_MIN_AGE = 6 * HOUR_IN_SECONDS;

	/**
	 * Unique identifier for the plugin.
	 *
	 *
	 * The variable name is used as the text domain when internationalizing strings
	 * of text. Its value should match the Text Domain file header in the main
	 * plugin file.
	 *
	 * @since    1.0.0
	 *
	 * @var      string
	 */
	public $plugin_slug = 'arlo-for-wordpress';

	/**
	 * Instance of this class.
	 *
	 * @since    1.0.0
	 *
	 * @var      object
	 */
	protected static $instance = null;

	/**
	 * Location for overloaded data.
	 *
	 * @since    1.0.0
	 *
	 * @var      array
	 */
	protected $data = array();

	/**
	 * Local-data keys for services scoped to one PHP request or built from them.
	 *
	 * The environment service uses the historical `get_environment` cache key.
	 *
	 * @var array
	 */
	const REQUEST_SCOPED_SERVICE_KEYS = array(
		'scheduler',
		'importer',
		'maintenance',
		'importing_parts',
		'get_environment',
		'message_handler',
		'api_client',
		'notice_handler',
		'timezone_manager',
		'schema_manager',
		'version_handler',
		'network_environment',
	);

	/**
	 * $post_types: used to set default settings & create posts types for import
	 *
	 * @since    1.0.0
	 *
	 * @var      array
	 */
	public static $post_types = array();

	/**
	 * Fingerprint of the routing inputs registered on this request, or an empty string when none was recorded.
	 *
	 * @since    5.2.2
	 *
	 * @var      string
	 */
	private static $routing_signature = '';

	/**
	 * Rewrite bases registered on this request, used to confirm the stored rules still contain the Arlo routes.
	 *
	 * @since    5.2.2
	 *
	 * @var      string[]
	 */
	private static $routing_bases = array();

	/**
	 * ID of the site the routing was recorded for, so it is never applied to another site after a blog switch.
	 *
	 * @since    5.2.2
	 *
	 * @var      int
	 */
	private static $routing_blog_id = 0;

	/**
	 * $pages: used to set the necessary pages
	 *
	 * @since    2.2.0
	 *
	 * @var      array
	 */

	public static $pages = array(

		array(
			'name'            => 'events',
			'title'           => 'Events',
			'content'         => '[arlo_event_template_list]',
			'child_post_type' => 'event',
			'post_types_key'  => 'event',
		),
		array(
			'name'            => 'eventsearch',
			'title'           => 'Event search',
			'content'         => '[arlo_event_template_search_list]',
			'child_post_type' => 'event',
			'post_types_key'  => 'eventsearch',
		),
		array(
			'name'           => 'upcoming',
			'title'          => 'Upcoming Events',
			'content'        => '[arlo_upcoming_list]',
			'post_types_key' => 'upcoming',
		),
		array(
			'name'            => 'presenters',
			'title'           => 'Presenters',
			'content'         => '[arlo_presenter_list]',
			'child_post_type' => 'presenter',
			'post_types_key'  => 'presenter',
		),
		array(
			'name'            => 'venues',
			'title'           => 'Venues',
			'content'         => '[arlo_venue_list]',
			'child_post_type' => 'venue',
			'post_types_key'  => 'venue',
		),
		array(
			'name'            => 'oa',
			'title'           => 'Online Activities',
			'content'         => '[arlo_onlineactivites_list]',
			'child_post_type' => 'event',
			'post_types_key'  => 'oa',
		),
		array(
			'name'            => 'schedule',
			'title'           => 'Schedule',
			'content'         => '[arlo_schedule]',
			'child_post_type' => 'event',
			'post_types_key'  => 'schedule',
		),
	);


	/**
	 * $price_settings: used to set the price showing on the site
	 *
	 * @since    2.1.0
	 *
	 * @var      array
	 */
	public static $price_settings = array(
		'exclgst' => 'Exclude GST.',
		'inclgst' => 'Include GST.',
	);

	/**
	 * $dismissible_notices: valid dismissible notices
	 *
	 * @since    2.1.5
	 *
	 * @var      array
	 */
	public static $dismissible_notices = array(
		'welcome'   => 'arlo-welcome-admin-notice',
		'newpages'  => 'arlo-newpages-admin-notice',
		'wp_video'  => 'arlo-wp-video',
		'pagesetup' => 'arlo-page-setup-admin-notice',
	);

	/**
	 * $delivery_labels: used to show the different delivery types
	 *
	 * @since    2.0.6
	 *
	 * @var      array
	 */
	public static $delivery_labels = array(
		0  => 'Workshop',
		1  => 'Online',
		99 => 'Online Activity',
	);

	/**
	 * $templates: defines the available templates for the plugin
	 *
	 * @since    1.0.0
	 *
	 * @var      array
	 */
	public static $templates = array();

	/**
	 * Lazy accessor for $templates. Ensures the array is populated on first
	 * access regardless of WordPress hook execution order — safe to call
	 * during register_activation_hook (which fires before 'init').
	 *
	 * @since    5.1.0
	 *
	 * @return   array
	 */
	public static function get_templates() {
		if ( empty( self::$templates ) ) {
			self::$templates = array(
				'event'       => array(
					'id'   => 'event',
					'name' => esc_html__( 'Event', 'arlo-training-and-event-management-system' ),
				),
				'events'      => array(
					'id'        => 'events',
					'shortcode' => '[arlo_event_template_list]',
					'name'      => esc_html__( 'Catalogue', 'arlo-training-and-event-management-system' ),
				),
				'schedule'    => array(
					'id'        => 'schedule',
					'shortcode' => '[arlo_schedule]',
					'name'      => esc_html__( 'Schedule', 'arlo-training-and-event-management-system' ),
				),
				'eventsearch' => array(
					'id'        => 'eventsearch',
					'shortcode' => '[arlo_event_template_search_list]',
					'name'      => esc_html__( 'Event search list', 'arlo-training-and-event-management-system' ),
				),
				'upcoming'    => array(
					'id'        => 'upcoming',
					'shortcode' => '[arlo_upcoming_list]',
					'name'      => esc_html__( 'Upcoming event list', 'arlo-training-and-event-management-system' ),
				),
				'oa'          => array(
					'id'        => 'oa',
					'shortcode' => '[arlo_onlineactivites_list]',
					'name'      => esc_html__( 'Online activity list', 'arlo-training-and-event-management-system' ),
				),
				'presenter'   => array(
					'id'   => 'presenter',
					'name' => esc_html__( 'Presenter', 'arlo-training-and-event-management-system' ),
				),
				'presenters'  => array(
					'id'        => 'presenters',
					'shortcode' => '[arlo_presenter_list]',
					'name'      => esc_html__( 'Presenter list', 'arlo-training-and-event-management-system' ),
				),
				'venue'       => array(
					'id'   => 'venue',
					'name' => esc_html__( 'Venue', 'arlo-training-and-event-management-system' ),
				),
				'venues'      => array(
					'id'        => 'venues',
					'shortcode' => '[arlo_venue_list]',
					'name'      => esc_html__( 'Venue list', 'arlo-training-and-event-management-system' ),
				),
				'new_custom'  => array(
					'id'   => 'new_custom',
					'name' => esc_html__( 'New', 'arlo-training-and-event-management-system' ),
				),
			);
		}

		return self::$templates;
	}


	/**
	 * $shortcoes_types: defines the available types of global shortcodes for the plugin
	 *
	 * @since    1.0.0
	 *
	 * @var      array
	 */
	public static $shortcode_types = array(
		'events'     => 'Catalogue',
		'schedule'   => 'Schedule',
		'upcoming'   => 'Upcoming',
		'oa'         => 'Online Activities',
		'presenters' => 'Presenters',
		'venues'     => 'Venues',
	);

	/**
	 * $available_filters: defines the available filters for the plugin
	 *
	 * @since    3.2.0
	 *
	 * @var      array
	 */

	public static $available_filters = array(
		'event'    => array(
			'name'    => 'Event',
			'filters' => array(
				'location' => 'Location',
				'state'    => 'State',
			),
		),
		'upcoming' => array(
			'name'    => 'Upcoming',
			'filters' => array(
				'category'    => 'Category',
				'month'       => 'Month',
				'location'    => 'Location',
				'delivery'    => 'Delivery',
				'eventtag'    => 'Event tag',
				'templatetag' => 'Template tag',
				'presenter'   => 'Presenter',
				'state'       => 'State',
			),
		),
		'oa'       => array(
			'name'    => 'Online activities',
			'filters' => array(
				//'oatag' => 'Online activity tag',  //OA cannot be tagged currently
				'templatetag' => 'Template tag',
				'category'    => 'Category',
			),
		),
		'template' => array(
			'name'    => 'Catalogue',
			'filters' => array(
				'category'    => 'Category',
				'delivery'    => 'Delivery',
				'location'    => 'Location',
				'templatetag' => 'Tag',
				'state'       => 'State',
			),
		),
		'schedule' => array(
			'name'    => 'Schedule',
			'filters' => array(
				'category'    => 'Category',
				'delivery'    => 'Delivery',
				'location'    => 'Location',
				'templatetag' => 'Tag',
				'state'       => 'State',
			),
		),
	);

	/**
	 * $available_page_filters: defines the available filters for the plugin
	 *
	 * @since    3.6.0
	 *
	 * @var      array
	 */

	public static $available_page_filters = array(
		'upcoming' => array(
			'name'    => 'Upcoming',
			'filters' => array(
				'category'    => 'Category',
				'location'    => 'Location',
				'delivery'    => 'Delivery',
				'eventtag'    => 'Event tag',
				'templatetag' => 'Template tag',
			),
		),
		'oa'       => array(
			'name'    => 'Online activities',
			'filters' => array(
				'category'    => 'Category',
				'templatetag' => 'Template tag',
			),
		),
		'template' => array(
			'name'    => 'Catalogue',
			'filters' => array(
				'category'    => 'Category',
				'delivery'    => 'Delivery',
				'location'    => 'Location',
				'templatetag' => 'Template tag',
			),
		),
		'schedule' => array(
			'name'    => 'Schedule',
			'filters' => array(
				'category'    => 'Category',
				'delivery'    => 'Delivery',
				'location'    => 'Location',
				'templatetag' => 'Template tag',
			),
		),
	);

	/**
	 * $page_filter_options: behaviour selector for page filters
	 *
	 * @since    3.6.0
	 *
	 * @var      array
	 */

	public static $page_filter_options = array(
		'showonly' => 'Hide all except',
		'exclude'  => 'Show all except', //phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- 'exclude' here is not for a sql query.
	);


	/**
	 * $filter_labels: maps filter name to their labels
	 *
	 * @since    3.5.0
	 *
	 * @var      array
	 */

	public static $filter_labels    = array();
	public static $filter_labels_v1 = array();


	/**
	 * Initialize the plugin by setting localization and loading public scripts
	 * and styles.
	 *
	 * @since     1.0.0
	 */
	private function __construct() {
		// check for a proxy redirect request
		add_action( 'wp', array( $this, 'redirect_proxy' ) );

		self::arlo_add_custom_shortcodes();

		// Register custom post types
		add_action( 'init', 'arlo_register_custom_post_types' );

		// Load public-facing style sheet and JavaScript.
		// Exactly one of these two enqueues the stylesheets, depending on requires_plugin_styles_before_global_css().
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_pre_global_styles' ), self::WP_GLOBAL_STYLES_ENQUEUE_PRIORITY - 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_post_global_styles' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );

		// cron actions
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Registers the plugin's 5-minute scheduler safety-net interval for fragmented import recovery; scheduled public imports still use the configured cadence gate.
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedules' ) );
		add_action( 'arlo_scheduler', array( $this, 'run_scheduler_queue' ), 10, 0 );

		add_action( 'arlo_set_import', array( $this, 'maybe_enqueue_scheduled_import' ) );

		//load custom css
		add_action( 'wp_head', array( $this, 'load_custom_css' ) );

		//add canonical urls for the filtered lists
		global $wp_version;
		if ( version_compare( '4.6', $wp_version ) === 1 ) {
			add_action( 'wp_head', array( $this, 'add_canonical_urls' ) );
		}
		add_filter( 'get_canonical_url', array( $this, 'filter_canonical_url' ), 10, 2 );
		add_filter( 'wpseo_canonical', array( $this, 'filter_yoast_canonical' ) );

		//add meta description
		add_action( 'wp_head', array( $this, 'add_meta_description' ) );

		// Schedule recurring automatic-sync checks while the plugin is active.
		// New installations wait one full interval; an existing schedule is preserved.
		if ( ! wp_next_scheduled( 'arlo_set_import' ) ) {
			wp_schedule_event( time() + ( 30 * MINUTE_IN_SECONDS ), 'minutes_30', 'arlo_set_import' );
		}

		// Renders the template an administrator saved (editable only with unfiltered_html) for Arlo's own
		// custom posts. Imported values are escaped by the shortcode handlers that render that template.
		add_filter( 'the_content', 'arlo_the_content' );

		add_action( 'wp_ajax_arlo_dismissible_notice', array( $this, 'dismissible_notice_callback' ) );

		add_action( 'wp_ajax_arlo_set_powered_by', array( $this, 'set_powered_by_callback' ) );

		add_action( 'wp_ajax_arlo_dismiss_message', array( $this, 'dismiss_message_callback' ) );

		add_action( 'wp_ajax_arlo_start_scheduler', array( $this, 'handle_start_scheduler_ajax' ) );

		add_action( 'wp_ajax_arlo_get_task_info', array( $this, 'arlo_get_task_info_callback' ) );

		add_action( 'wp_ajax_arlo_test_self_request', array( $this, 'test_self_request_callback' ) );

		add_action( 'wp_ajax_arlo_terminate_task', array( $this, 'arlo_terminate_task_callback' ) );

		add_action( 'wp_ajax_arlo_get_last_import_log', array( $this, 'arlo_get_last_import_log_callback' ) );

		//load scheduler tasks
		add_action( 'wp_ajax_arlo_run_scheduler', array( $this, 'handle_scheduler_loopback_request' ) );
		add_action( 'wp_ajax_nopriv_arlo_run_scheduler', array( $this, 'handle_scheduler_loopback_request' ) );

		add_action( 'wp_ajax_arlo_import_callback', array( $this, 'import_callback' ) );
		add_action( 'wp_ajax_nopriv_arlo_import_callback', array( $this, 'import_callback' ) );

		add_action( 'wp_ajax_arlo_check_page_shortcode', array( $this, 'check_page_shortcode_callback' ) );
		add_action( 'save_post_page', array( $this, 'invalidate_shortcode_check_cache' ) );
		add_action( 'transition_post_status', array( $this, 'invalidate_shortcode_check_cache_on_status_change' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'invalidate_shortcode_check_cache_on_delete' ), 10, 2 );

		// the_post action - allows us to inject Arlo-specific data as required
		// consider this later
		//add_action( 'the_posts', array( $this, 'the_posts_action' ) );

		add_action( 'init', 'arlo_set_search_redirect' );

		add_action( 'wp', 'arlo_set_region_redirect' );

		\ArloTraining\Shortcodes\Shortcodes::init();
	}

	/**
	 * Import callback
	 *
	 * @since     2.5
	 *
	 * @return    null
	 */

	public function import_callback() {
		// Treat the callback as a forced manual import so the soft gates (user_import_enabled
		// toggle, connection health auto-disable) do not silently drop it. If a request was
		// sent to the Arlo platform (which requires passing the gate at request time), the
		// resulting callback must be allowed to complete; swallowing it would orphan the task.
		// The hard system-requirements gate (arlo_import_disabled) still applies.
		if ( ! self::is_import_enabled( true ) ) {
			return;
		}
		$this->get_importer()->callback();
	}

	/**
	 * Handles the `arlo_run_scheduler` AJAX loopback request.
	 *
	 * Verifies the request, optionally
	 * applies the site's configured pacing delay when scheduler work appears
	 * to be waiting, then services the scheduler queue and ends the request.
	 *
	 * Registered for both authenticated and anonymous requests (a valid
	 * nonce is required either way), since this is the target the scheduler
	 * re-triggers itself with in the background. It can also process tasks
	 * created by admin-triggered sync actions.
	 *
	 * Remarks:
	 * - The configured `arlo_settings['sleep_between_import_tasks']` value is
	 *   read and clamped first (cheap, no DB query beyond the cached option).
	 *   Only when that clamped value is greater than zero are the scheduler
	 *   state checks (`Scheduler::has_available_task_slot()`,
	 *   `Scheduler::is_import_running()`, `Scheduler::has_waiting_task()`)
	 *   evaluated, so a site with no pacing delay configured skips those
	 *   extra queries on every request. Those checks only guard the sleep,
	 *   not `run_scheduler_queue()` itself — a request that will do no import work
	 *   skips the sleep instead of holding a PHP-FPM worker for its duration,
	 *   but cleanup still runs via `run_scheduler_queue()` on every request.
	 * - The clamp is enforced at read time (not just at admin-settings save
	 *   time) against `Scheduler::MAX_SLEEP_BETWEEN_TASKS_SECONDS` — a small
	 *   compatibility delay, not a storm-control mechanism.
	 * - Work is actually performed by `run_scheduler_queue()`.
	 *
	 * @since     5.2.0 Renamed from run_scheduler().
	 *
	 * @return    void Always terminates the request via `wp_die()`; never returns to the caller.
	 */
	public function handle_scheduler_loopback_request() {
		// The administrator's self-request test authenticates with its own single-use token, not a nonce, so it carries no cookies. It is answered here and goes no further: it must neither run the scheduler nor clear a pending kick.
		if ( isset( $_POST[ \ArloTraining\SchedulerSelfProbe::POST_FIELD ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Authenticated by a random single-use token compared in constant time, not by a nonce.
			\ArloTraining\SchedulerSelfProbe::respond( $_POST[ \ArloTraining\SchedulerSelfProbe::POST_FIELD ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- respond() accepts only a stored 32-character hex token and compares it unmodified.
		}

		// check_ajax_referer() string-casts the nonce it reads, so refuse a non-string value in the field it would read before it gets there.
		foreach ( array( 'nonce', '_ajax_nonce', '_wpnonce' ) as $nonce_field ) {
			if ( isset( $_REQUEST[ $nonce_field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shape check only; check_ajax_referer() verifies the nonce straight after.
				if ( ! is_string( $_REQUEST[ $nonce_field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shape check only; check_ajax_referer() verifies the nonce straight after.
					\ArloTraining\SchedulerKickMonitor::record_rejected();
					wp_die( -1, 403 );
				}
				break;
			}
		}

		// Not allowed to die here: a rejection must first be noted against a pending kick, then refused exactly as core would.
		if ( ! check_ajax_referer( 'arlo_import', 'nonce', false ) ) {
			\ArloTraining\SchedulerKickMonitor::record_rejected();
			wp_die( -1, 403 );
		}

		// Reaching this point proves the scheduler's request got back to this site.
		\ArloTraining\SchedulerKickMonitor::record_received();

		// Guard only the compatibility sleep; run_scheduler_queue() still handles recovery cleanup.
		$sleep_seconds = $this->get_pacing_sleep_seconds();
		if ( $sleep_seconds > 0 ) {
			$scheduler = $this->get_scheduler();
			if ( $scheduler->has_available_task_slot() && ! $scheduler->is_import_running() && $scheduler->has_waiting_task() ) {
				$this->pace_sleep( $sleep_seconds );
			}
		}

		$this->run_scheduler_queue( 'self-kick' );
		wp_die();
	}

	/**
	 * Return the plugin slug.
	 *
	 * @since    1.0.0
	 *
	 * @return    Plugin slug variable.
	 */
	public function get_plugin_slug() {
		return $this->plugin_slug;
	}

	/**
	 * Return an instance of this class.
	 *
	 * @since     1.0.0
	 *
	 * @return    object    A single instance of this class.
	 */
	public static function get_instance() {

		// If the single instance hasn't been set, set it now.
		if ( null == self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Fired when the plugin is activated.
	 *
	 * @since    1.0.0
	 *
	 * @param    boolean    $network_wide    True if WPMU superadmin uses
	 *                                       "Network Activate" action, false if
	 *                                       WPMU is disabled or plugin is
	 *                                       activated on an individual blog.
	 */
	public static function activate( $network_wide ) {
		$plugin = self::get_instance();

		if ( function_exists( 'is_multisite' ) && is_multisite() ) {

			if ( $network_wide ) {

				// Get all blog ids
				$blog_ids = $plugin->get_blog_ids();

				foreach ( $blog_ids as $blog_id ) {

					switch_to_blog( $blog_id );
					try {
						$plugin->single_activate();
					} finally {
						// Every switch pushes a frame, so each iteration must pop its own.
						restore_current_blog();
					}
				}
			} else {
				$plugin->single_activate();
			}
		} else {
			$plugin->single_activate();
		}
	}

	/**
	 * Fired when the plugin is deactivated.
	 *
	 * @since    1.0.0
	 *
	 * @param    boolean    $network_wide    True if WPMU superadmin uses
	 *                                       "Network Deactivate" action, false if
	 *                                       WPMU is disabled or plugin is
	 *                                       deactivated on an individual blog.
	 */
	public static function deactivate( $network_wide ) {
		$plugin = self::get_instance();

		if ( function_exists( 'is_multisite' ) && is_multisite() ) {

			if ( $network_wide ) {

				// Get all blog ids
				$blog_ids = $plugin->get_blog_ids();

				foreach ( $blog_ids as $blog_id ) {

					switch_to_blog( $blog_id );
					try {
						$plugin->single_deactivate();
					} finally {
						// Every switch pushes a frame, so each iteration must pop its own.
						restore_current_blog();
					}
				}
			} else {
				$plugin->single_deactivate();
			}
		} else {
			$plugin->single_deactivate();
		}
	}

	/**
	 * Fired when a new site is activated with a WPMU environment.
	 *
	 * @since    1.0.0
	 *
	 * @param    int    $blog_id    ID of the new blog.
	 */
	public function activate_new_site( $blog_id ) {

		if ( 1 !== did_action( 'wpmu_new_blog' ) ) {
			return;
		}

		switch_to_blog( $blog_id );
		$this->single_activate();
		restore_current_blog();
	}

	/**
	 * Get all blog ids of blogs in the current network that are:
	 * - not archived
	 * - not spam
	 * - not deleted
	 *
	 * @since    1.0.0
	 *
	 * @return   array|false    The blog ids, false if no matches.
	 */
	private function get_blog_ids() {
		// get_sites only exsit in multisite enviroment.
		if ( function_exists( 'get_sites' ) ) {
			$sites = get_sites(
				array(
					'archived' => 0,
					'spam'     => 0,
					'deleted'  => 0,
					'fields'   => 'ids',
				)
			);
			return array_map( 'strval', $sites );
		} else {
			return array();
		}
	}


	/**
	 * Runs check_plugin_version() when Arlo is updated through the WordPress plugin upgrader.
	 *
	 * Hooked to `upgrader_process_complete`.
	 *
	 * @since     2.4
	 *
	 * @param     \WP_Upgrader $upgrader_object Upgrader instance. Unused.
	 * @param     array        $data            Hook payload (`action`, `type`, and `plugin` or `plugins`).
	 * @return    void
	 */
	public static function bulk_plugin_updater( $upgrader_object, $data ) {
		// Other upgraders and plugins fire this hook too, so validate every value before use.
		// The previous release's code is still loaded here, so any migration for the new
		// release runs on the next request through the `init` and `admin_init` hooks.
		if ( isset( $data['action'], $data['type'] ) && 'update' === $data['action'] && 'plugin' === $data['type'] ) {
			// Plugin_Upgrader::bulk_upgrade() sends a `plugins` list; Plugin_Upgrader::upgrade()
			// (the one-click update) sends a single `plugin` string.
			if ( ! empty( $data['plugins'] ) && is_array( $data['plugins'] ) ) {
				foreach ( $data['plugins'] as $each_plugin ) {
					// Match the main file name, not the path: the plugin directory name can differ between installs.
					if ( is_string( $each_plugin ) && 'arlo-for-wordpress.php' === basename( $each_plugin ) ) {
						self::check_plugin_version();
					}
				}
			} elseif ( ! empty( $data['plugin'] ) && is_string( $data['plugin'] ) && 'arlo-for-wordpress.php' === basename( $data['plugin'] ) ) {
				self::check_plugin_version();
			}
		}
	}


	/**
	 * Ensures the plugin's database schema is consistent with the current version.
	 * Drops and recreates all plugin tables if the schema hash does not match, then
	 * posts an admin notice and kicks off a fresh import.
	 *
	 * @since     5.1.0
	 *
	 * @return    void
	 */
	public function ensure_consistent_db_schema() {
		$this->get_schema_manager()->ensure_consistent_db_schema();
	}

	/**
	 * Runs plugin-version migrations and then validates the resulting schema hash.
	 *
	 * Versioned migrations are the graceful upgrade path. `ensure_consistent_db_schema()`
	 * only runs after them and should act as a last-resort repair for unexpected drift.
	 *
	 * @since     2.4
	 *
	 * @return    void
	 */
	public static function check_plugin_version() {
		$plugin = self::get_instance();

		$plugin_version = $plugin->get_version_handler()->get_current_installed_version();

		if ( ! empty( $plugin_version ) ) {
			$import_id   = get_option( 'arlo_import_id', "" );
			$last_import = $plugin->get_importer()->get_last_import_date();

			//check system requirements and disable the import
			if ( ! SystemRequirements::overall_check() ) {
				update_option( 'arlo_import_disabled', '1' );
			} else {
				update_option( 'arlo_import_disabled', '0' );
				update_option( 'arlo_plugin_disabled', '0' );
			}

			if ( empty( $import_id ) ) {
				if ( empty( $last_import ) ) {
					$last_import = gmdate( "Y" );
				}
				$plugin->get_importer()->set_import_id( gmdate( "Y", strtotime( $last_import ) ) );
			}

			if ( $plugin_version != VersionHandler::VERSION ) {
				$plugin->get_version_handler()->run_update( $plugin_version );

				$plugin->get_schema_manager()->ensure_consistent_db_schema();
			}
		} else {
			arlo_add_datamodel();

			$plugin->get_version_handler()->set_installed_version();

			//check system requirements and disable the plugin/import
			if ( ! SystemRequirements::overall_check() ) {
				update_option( 'arlo_plugin_disabled', '1' );
				update_option( 'arlo_import_disabled', '1' );
			}
		}
	}


	/**
	 * Records a fingerprint of the routing the Arlo rewrite rules are registered from.
	 *
	 * $routes must describe the rules registered on this request, so the fingerprint cannot disagree with them. The
	 * permalink structure, home URL and plugin version are added because the rules depend on them too.
	 *
	 * @since    5.2.2
	 *
	 * @param array $routes Per post type key: the template type, the rewrite base and the mapped host page ID (or null).
	 * @return void
	 */
	public static function record_routing_signature( array $routes ): void {
		$encoded = wp_json_encode(
			array(
				$routes,
				get_option( 'permalink_structure' ),
				get_home_url(),
				VersionHandler::VERSION,
			)
		);

		// Without a signature nothing is flushed, which is safer than flushing blindly.
		self::$routing_signature = is_string( $encoded ) ? md5( $encoded ) : '';

		self::$routing_blog_id = get_current_blog_id();
		self::$routing_bases   = array();
		foreach ( $routes as $route ) {
			if ( isset( $route[1] ) && is_string( $route[1] ) && '' !== $route[1] ) {
				self::$routing_bases[] = $route[1];
			}
		}
	}

	/**
	 * Flushes the rewrite rules when the routing recorded by record_routing_signature() differs from the routing last
	 * flushed for, or when the stored rules no longer contain the Arlo routes.
	 *
	 * Does nothing unless a routing was recorded and the current user can edit pages. The flush is soft, so
	 * .htaccess and web.config are never rewritten.
	 *
	 * @since    5.2.2
	 *
	 * @return bool True when the rules were flushed, false when nothing needed doing.
	 */
	public static function maybe_flush_rewrite_rules(): bool {
		// Anonymous visitors can reach admin_init through wp-admin/admin-post.php. Only users who can edit pages can
		// change a host page, so only they can have changed the routing.
		if ( '' === self::$routing_signature || ! current_user_can( 'edit_pages' ) ) {
			return false;
		}

		// The rules and the fingerprint option belong to one site, so a blog switch since recording means the recorded
		// routing is not this site's.
		if ( get_current_blog_id() !== self::$routing_blog_id ) {
			return false;
		}

		$stored = get_option( self::REWRITE_SIGNATURE_OPTION, '' );

		// A previous flush could not find the routes, so checking again would flush on every request.
		if ( self::$routing_signature . self::REWRITE_UNVERIFIED_SUFFIX === $stored ) {
			return false;
		}

		if ( self::$routing_signature === $stored && self::stored_rules_contain_routes() ) {
			return false;
		}

		// Soft, because Arlo adds no server-level rules. The fingerprint is stored after the flush, so an interrupted
		// flush is retried on the next request.
		flush_rewrite_rules( false );
		update_option(
			self::REWRITE_SIGNATURE_OPTION,
			self::$routing_signature . ( self::stored_rules_contain_routes() ? '' : self::REWRITE_UNVERIFIED_SUFFIX ),
			false
		);

		return true;
	}

	/**
	 * Whether the stored rewrite rules contain a rule under every registered Arlo rewrite base.
	 *
	 * Without pretty permalinks WordPress stores no rules, so there is nothing to check.
	 *
	 * @since    5.2.2
	 *
	 * @return bool
	 */
	private static function stored_rules_contain_routes(): bool {
		$structure = get_option( 'permalink_structure' );
		if ( ! is_string( $structure ) || '' === $structure ) {
			return true;
		}

		$rules = get_option( 'rewrite_rules' );
		if ( ! is_array( $rules ) || empty( $rules ) ) {
			return false;
		}

		$patterns = array();
		foreach ( array_keys( $rules ) as $pattern ) {
			$patterns[] = ltrim( (string) $pattern, '^' );
		}

		foreach ( array_unique( self::$routing_bases ) as $base ) {
			$found = false;
			foreach ( $patterns as $pattern ) {
				if ( 0 === strpos( $pattern, $base . '/' ) ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Fired for each blog when the plugin is activated.
	 *
	 * @since    1.0.0
	 */
	private function single_activate() {
		//check plugin version and forca data modell update
		$this->check_plugin_version();
		arlo_add_datamodel();

		// flush permalinks upon plugin activation
		flush_rewrite_rules();

		// This request has not registered the Arlo rules, so the flush above lacks them. Clearing the fingerprint
		// makes the first admin request flush again.
		delete_option( self::REWRITE_SIGNATURE_OPTION );

		//set default themes
		$this->set_default_theme();

		// must happen before adding pages
		$this->set_default_options();

		// run import every 15 minutes
		Logger::log( "Plugin activated" );

		// now add pages
		$add_result = self::add_pages();
		self::assign_posts_page_defaults( $add_result['pages'] );

		update_option( 'arlo_plugin_version', VersionHandler::VERSION );

		if ( ! SystemRequirements::overall_check() ) {
			update_option( 'arlo_plugin_disabled', '1' );
			update_option( 'arlo_import_disabled', '1' );
		}
	}


	/**
	 * Set the default theme
	 *
	 * @since    3.0.0
	 *
	 */
	public function set_default_theme() {
		$theme_id = get_option( 'arlo_theme', '' );

		//set default theme
		if ( empty( $theme_id ) ) {
			$theme_manager  = $this->get_theme_manager();
			$theme_settings = $theme_manager->get_themes_settings();

			$theme_id = self::DEFAULT_THEME;

			$stored_themes_settings[ $theme_id ]            = $theme_settings[ $theme_id ];
			$stored_themes_settings[ $theme_id ]->templates = $theme_manager->load_default_templates( $theme_id );

			update_option( 'arlo_themes_settings', $stored_themes_settings, 1 );
			update_option( 'arlo_theme', $theme_id, 1 );
		}
	}

	/**
	 * Set the default values for arlo wp_options table option
	 *
	 * @since    1.0.0
	 *
	 */
	private function set_default_options() {
		$settings = get_option( 'arlo_settings' );

		if ( is_array( $settings ) && count( $settings ) ) {
			//add new templates
			foreach ( self::get_templates() as $id => $template ) {
				if ( empty( $settings['templates'][ $id ]['html'] ) ) {
					$settings['templates'][ $id ] = array(
						'html' => arlo_get_template( $id ),
					);
				}
			}

			// Backfill deployment_mode on activation for installs that pre-date 5.1.0.
			// Auto-updates are covered by the do_update('5.1.0') migration in VersionHandler.
			if ( ! isset( $settings['deployment_mode'] ) ) {
				$settings['deployment_mode'] = self::get_deployment_mode_default( $settings['platform_name'] ?? '' );
			}

			// A settings row created earlier in activation (for example the Custom CSS state) lacks the
			// new-install defaults. Settings readers expect a platform_name key, and a new install keeps its
			// settings on uninstall, which activation used to guarantee.
			if ( ! isset( $settings['platform_name'] ) ) {
				$settings['platform_name'] = '';
			}
			if ( ! isset( $settings['keep_settings'] ) && empty( $settings['platform_name'] ) ) {
				$settings['keep_settings'] = '1';
			}

			// Backfill post_types when missing or corrupt — can happen when arlo_settings was
			// written by a partial or legacy install that pre-dates this key, or when a
			// re-activation finds a non-empty option that never had post_types written into it.
			if ( ! isset( $settings['post_types'] ) || ! is_array( $settings['post_types'] ) ) {
				$settings['post_types'] = self::$post_types;
			}

			// A missing key reads as on, but a plain settings write turns it off, so store the default.
			foreach ( self::SYNC_SETTINGS_ON_BY_DEFAULT as $key ) {
				if ( ! array_key_exists( $key, $settings ) ) {
					$settings[ $key ] = '1';
				}
			}

			$settings['log_retention_max_rows']                   = Logger::normalize_retention_max_rows( $settings['log_retention_max_rows'] ?? null );
			$settings[ Logger::DIAGNOSTIC_VERBOSITY_SETTING_KEY ] = Logger::normalize_diagnostic_level( $settings[ Logger::DIAGNOSTIC_VERBOSITY_SETTING_KEY ] ?? null );

			update_option( 'arlo_settings', $settings );

		} else {
			$default_settings = array(
				'platform_name'                          => '',
				'keep_settings'                          => '1',
				'post_types'                             => self::$post_types,
				'templates'                              => array(),
				'log_retention_max_rows'                 => Logger::LOG_RETENTION_DEFAULT_MAX_ROWS,
				Logger::DIAGNOSTIC_VERBOSITY_SETTING_KEY => Logger::DIAGNOSTIC_VERBOSITY_OFF,
			);

			foreach ( self::SYNC_SETTINGS_ON_BY_DEFAULT as $key ) {
				$default_settings[ $key ] = '1';
			}

			foreach ( self::get_templates() as $id => $template ) {
				$default_settings['templates'][ $id ] = array(
					'html' => arlo_get_template( $id ),
				);
			}

			add_option( 'arlo_settings', $default_settings );
		}
	}

	/**
	 * Fired for each blog when the plugin is deactivated.
	 *
	 * @since    1.0.0
	 */
	private function single_deactivate() {
		// flush permalinks upon plugin deactivation
		flush_rewrite_rules();

		// Any flush while inactive drops the Arlo rules, so the fingerprint must not survive into reactivation.
		delete_option( self::REWRITE_SIGNATURE_OPTION );

		wp_clear_scheduled_hook( 'arlo_scheduler' );
		// wp_clear_scheduled_hook() is argument-sensitive; clear scheduler-owned
		// single-event wakeups explicitly for consistency with Scheduler::clear_cron().
		wp_clear_scheduled_hook( 'arlo_scheduler', \ArloTraining\Scheduler::RETRY_BACKOFF_CRON_ARGS );
		wp_clear_scheduled_hook( 'arlo_scheduler', \ArloTraining\Scheduler::IMMEDIATE_FALLBACK_CRON_ARGS );
		wp_clear_scheduled_hook( 'arlo_scheduler', \ArloTraining\Scheduler::LOCK_BUSY_RETRY_CRON_ARGS );
		wp_clear_scheduled_hook( 'arlo_set_import' );
		wp_clear_scheduled_hook( 'arlo_import' );
		wp_clear_scheduled_hook( 'arlo_kinsta_cache_purge_due' );

		$this->delete_running_tasks();
	}


	/**
	 * Enqueues the public-facing stylesheets before core enqueues global styles, when requires_plugin_styles_before_global_css() is true.
	 *
	 * @since    5.2.0
	 */
	public function enqueue_pre_global_styles(): void {
		if ( $this->requires_plugin_styles_before_global_css() ) {
			$this->enqueue_plugin_styles();
		}
	}

	/**
	 * Enqueues the public-facing stylesheets after core's global styles, unless enqueue_pre_global_styles() already has.
	 *
	 * @since    5.2.0
	 */
	public function enqueue_post_global_styles(): void {
		if ( ! $this->requires_plugin_styles_before_global_css() ) {
			$this->enqueue_plugin_styles();
		}
	}

	/**
	 * Whether the shipped Arlo stylesheets must be enqueued before core's global styles.
	 *
	 * True for block theme sites outside legacy Custom CSS mode.
	 *
	 * @return bool
	 */
	private function requires_plugin_styles_before_global_css(): bool {
		$settings = get_option( 'arlo_settings', [] );
		$state    = \ArloTraining\CustomCss::resolve_state( is_array( $settings ) ? $settings : [] );

		// Legacy mode keeps its historical order: its saved CSS prints after the Arlo styles, and sites may rely on that cascade until they migrate.
		if ( \ArloTraining\CustomCss::MODE_LEGACY === $state['mode'] ) {
			return false;
		}

		// A block theme prints Additional CSS inside the global styles element, so Arlo styles enqueued after it would override the site's
		// own CSS, whether it was migrated from Custom CSS or written there later. Classic themes print Additional CSS after every
		// enqueued stylesheet, so they need no change.
		return \ArloTraining\CustomCssMigration::STORE_GLOBAL_STYLES === \ArloTraining\CustomCssMigration::current_store();
	}

	/**
	 * Enqueues the plugin, theme and legacy Custom CSS stylesheets.
	 *
	 * The enqueue order is the Arlo cascade order: shipped base styles, then the selected Arlo theme's styles, then the legacy
	 * plugin-folder Custom CSS file. Only legacy mode links that file, and it is never enqueued ahead of core's global styles. When this
	 * runs relative to core's global styles is decided by the callers; see requires_plugin_styles_before_global_css().
	 */
	private function enqueue_plugin_styles(): void {

		wp_enqueue_style( $this->plugin_slug . '-plugin-styles-tingle', plugins_url( '../public/custom-assets/tingle/tingle.css', __FILE__ ), [], VersionHandler::VERSION );

		wp_enqueue_style( $this->plugin_slug . '-plugin-styles', plugins_url( 'assets/css/public.css', __FILE__ ), [], VersionHandler::VERSION );

		wp_enqueue_style( $this->plugin_slug . '-plugin-styles-bootstrap-modals', plugins_url( 'assets/css/libs/bootstrap-modals.css', __FILE__ ), [], VersionHandler::VERSION );

		wp_enqueue_style( $this->plugin_slug . '-plugin-styles-darktooltip', plugins_url( 'assets/css/libs/darktooltip.min.css', __FILE__ ), [], VersionHandler::VERSION );

		wp_enqueue_style( $this->plugin_slug . '-arlo-icons8', plugins_url( '../admin/assets/css/arlo-icons.css', __FILE__ ), [], VersionHandler::VERSION );

		// Enqueue theme assets from the current plugin path to avoid stale stored URLs.
		$theme_settings = $this->get_theme_settings_for_assets();

		if ( ! empty( $theme_settings ) ) {
			//internal resources
			if ( isset( $theme_settings->internalResources->stylesheets ) && is_array( $theme_settings->internalResources->stylesheets ) ) {
				foreach ( $theme_settings->internalResources->stylesheets as $key => $stylesheet ) {
					wp_enqueue_style( $this->plugin_slug . '-theme-internal-stylesheet-' . $key, $stylesheet, [], VersionHandler::VERSION );
				}
			}

			//external resources
			if ( isset( $theme_settings->externalResources->stylesheets ) && is_array( $theme_settings->externalResources->stylesheets ) ) {
				foreach ( $theme_settings->externalResources->stylesheets as $key => $stylesheet ) {
					if ( ! $this->is_usable_external_resource( $stylesheet ) ) {
						continue;
					}
					wp_enqueue_style( $this->plugin_slug . '-theme-external-stylesheet-' . $key, plugins_url( $stylesheet, __FILE__ ), [], VersionHandler::VERSION );
				}
			}
		}

		$settings = get_option( 'arlo_settings', [] );
		$state    = \ArloTraining\CustomCss::resolve_state( is_array( $settings ) ? $settings : [] );
		// Legacy mode only: links the pre-5.2.0 plugin-folder file until the site migrates; the plugin never writes it.
		if ( \ArloTraining\CustomCss::links_legacy_file( $state ) ) {
			wp_enqueue_style( $this->get_custom_css_style_handle(), plugins_url( 'assets/css/custom.css', __FILE__ ), [], get_option( 'arlo_customcss_timestamp', VersionHandler::VERSION ) );
		}
	}

	/**
	 * Add canonical urls for the filtered lists (upcoming, category).
	 * SEO compatibility
	 * @deprecated 4.1 Replaced by get_canonical_url filter
	 * @since    2.2.0
	 */
	public function add_canonical_urls() {
		$page_id = get_query_var( 'page_id', '' );
		$obj     = get_queried_object();

		$page_id = intval( empty( $obj->ID ) ? $page_id : $obj->ID );

		$filter_enabled_page_ids = [];
		$post_types_settings     = self::get_post_types_settings();

		foreach ( $this::$available_filters as $page => $filters ) {
			if ( ! empty( $post_types_settings[ $page ]['posts_page'] ) ) {
				$filter_enabled_page_ids[] = intval( $post_types_settings[ $page ]['posts_page'] );
			}
		}

		if ( in_array( $page_id, $filter_enabled_page_ids, true ) ) {
			$url = get_home_url() . '/' . $obj->post_name;
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading GET parameters for URL construction, no state change.
			//has to be the same order as in public.js to construct the same order
			if ( ! empty( $_GET['arlo-category'] ) ) {
				$url .= '/cat-' . sanitize_text_field( wp_unslash( $_GET['arlo-category'] ) );
			}

			if ( ! empty( $_GET['arlo-month'] ) ) {
				$url .= '/month-' . sanitize_text_field( wp_unslash( $_GET['arlo-month'] ) );
			}

			if ( ! empty( $_GET['arlo-location'] ) ) {
				$url .= '/location-' . sanitize_text_field( wp_unslash( $_GET['arlo-location'] ) );
			}

			if ( isset( $_GET['arlo-delivery'] ) && is_numeric( $_GET['arlo-delivery'] ) ) {
				$url .= '/delivery-' . intval( $_GET['arlo-delivery'] );
			}

			if ( ! empty( $_GET['arlo-presenter'] ) ) {
				$url .= '/presenter-' . sanitize_text_field( wp_unslash( $_GET['arlo-presenter'] ) );
			}

			if ( ! empty( $_GET['arlo-eventtag'] ) ) {
				if ( is_numeric( $_GET['arlo-eventtag'] ) ) {
					$tag = self::get_tag_by_id( sanitize_key( $_GET['arlo-eventtag'] ) );
					if ( ! empty( $tag['tag'] ) ) {
						$_GET['arlo-eventtag'] = $tag['tag'];
					}
				}
				$url .= '/eventtag-' . sanitize_text_field( wp_unslash( $_GET['arlo-eventtag'] ) );
			}

			if ( ! empty( $_GET['arlo-oatag'] ) ) {
				if ( is_numeric( $_GET['arlo-oatag'] ) ) {
					$tag = self::get_tag_by_id( sanitize_key( $_GET['arlo-oatag'] ) );
					if ( ! empty( $tag['tag'] ) ) {
						$_GET['arlo-oatag'] = $tag['tag'];
					}
				}
				$url .= '/oatag-' . sanitize_text_field( wp_unslash( $_GET['arlo-oatag'] ) );
			}

			if ( ! empty( $_GET['arlo-templatetag'] ) ) {
				if ( is_numeric( $_GET['arlo-templatetag'] ) ) {
					$tag = self::get_tag_by_id( sanitize_key( $_GET['arlo-templatetag'] ) );
					if ( ! empty( $tag['tag'] ) ) {
						$_GET['arlo-templatetag'] = $tag['tag'];
					}
				}

				$url .= '/templatetag-' . sanitize_text_field( wp_unslash( $_GET['arlo-templatetag'] ) );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			echo '<link rel="canonical" href="' . esc_url( $url ) . '/" />';
		}
	}

	/**
	 * Add meta descriptions for the template
	 * SEO compatibility
	 *
	 * @since    2.2.0
	 */
	public function add_meta_description() {
		$settings = get_option( 'arlo_settings' );
		$page_id  = get_query_var( 'page_id', '' );
		$obj      = get_queried_object();

		$page_id = ( empty( $obj->ID ) ? $page_id : $obj->ID );

		if ( ! empty( $obj->post_type ) && $obj->post_type == 'arlo_event' && ! empty( $obj->post_content ) ) {
			// Saved post content is entity-escaped by core, so decode it once here; the tag below escapes it again.
			$desc = html_entity_decode( wp_strip_all_tags( $obj->post_content ), ENT_QUOTES, 'UTF-8' );
		} else {
			$category = $this->fetch_category( $page_id );
			if ( ! empty( $category ) && ! empty( $category->c_header ) ) {
				$desc = wp_strip_all_tags( $category->c_header );
			}
		}

		if ( ! empty( $desc ) ) {
			$ellipsis = '';
			if ( strlen( $desc ) >= self::META_DESCRIPTION_MAX_LENGTH ) {
				$end_pos  = strpos( $desc, " ", self::META_DESCRIPTION_MAX_LENGTH - 10 );
				$ellipsis = '...';
			} else {
				$end_pos = strlen( $desc );
			}
			$desc = substr( $desc, 0, $end_pos ) . $ellipsis;

			echo '<meta name="description" content="' . esc_attr( htmlspecialchars( $desc, ENT_COMPAT, 'UTF-8' ) ) . '">';
		}
	}

	private function fetch_category( $page_id ) {
		$filter_settings = get_option( 'arlo_page_filter_settings', [] );

		$page = get_post( $page_id );
		if ( ! $page ) {
			return;
		}

		$template_name = $page->post_name;

		//too early to call get_selected_categories()
		$stored_atts = [];
		\ArloTraining\Utilities::set_base_filter( $template_name, 'category', $filter_settings, [], $stored_atts, '\ArloTraining\Utilities::convert_string_to_int_array' );
		\ArloTraining\Utilities::set_base_filter( $template_name, 'category', $filter_settings, [], $stored_atts, '\ArloTraining\Utilities::convert_string_to_int_array', null, true );
		$category_slug_or_array = \ArloTraining\Utilities::get_att_string( 'category', $stored_atts );

		$category_id = 0;
		if ( is_array( $category_slug_or_array ) ) {
			if ( isset( $category_slug_or_array[0] ) ) {
				$category_id = $category_slug_or_array[0];
			}
		} else {
			$category_id = intval( $category_slug_or_array );
		}

		if ( empty( $category_id ) ) {
			return '';
		}

		$import_id = $this->get_importer()->get_current_import_id();
		return \ArloTraining\Entities\Categories::get( [ 'id' => intval( $category_id ) ], 1, $import_id );
	}



	/**
	 * Prints saved Custom CSS after the head stylesheets for legacy sites that do not link the old file.
	 *
	 * @since    2.2.0
	 */
	public function load_custom_css() {
		$settings = get_option( 'arlo_settings', [] );
		$state    = \ArloTraining\CustomCss::resolve_state( is_array( $settings ) ? $settings : [] );
		// Legacy mode only: a migrated or disabled site prints nothing, because its CSS lives in Additional CSS.
		if ( \ArloTraining\CustomCss::prints_saved_css( $state ) && $this->register_custom_css_style() ) {
			wp_print_styles( $this->get_custom_css_style_handle() );
		}
	}

	/**
	 * Registers the stored Custom CSS as an inline style on the Custom CSS handle.
	 *
	 * The CSS is printed as stored, with any closing style tag escaped in place. Like core's Additional
	 * CSS, it is not otherwise parsed or filtered.
	 *
	 * @return bool Whether there is Custom CSS to output.
	 */
	private function register_custom_css_style() {
		$handle = $this->get_custom_css_style_handle();
		// The handle is only registered with non-empty CSS, so a registered handle means there is output.
		if ( wp_style_is( $handle, 'registered' ) ) {
			return true;
		}

		$settings = get_option( 'arlo_settings' );

		if ( ! is_array( $settings ) || ! isset( $settings['customcss'] ) || ! is_string( $settings['customcss'] ) ) {
			return false;
		}

		$custom_css = \ArloTraining\CustomCss::prepare_for_output( $settings['customcss'] );
		if ( '' === trim( $custom_css ) ) {
			return false;
		}

		wp_register_style( $handle, false, [], VersionHandler::VERSION );
		wp_add_inline_style( $handle, $custom_css );

		return true;
	}

	/**
	 * Returns the style handle that carries stored Custom CSS.
	 *
	 * @return string
	 */
	private function get_custom_css_style_handle() {
		return $this->plugin_slug . '-custom-styles';
	}

	/**
	 * Register and enqueues public-facing JavaScript files.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {

		wp_enqueue_script( $this->plugin_slug . '-plugin-script-tingle', plugins_url( '../public/custom-assets/tingle/tingle.min.js', __FILE__ ), [], VersionHandler::VERSION, false );

		wp_enqueue_script( $this->plugin_slug . '-plugin-script', plugins_url( 'assets/js/public.js', __FILE__ ), array( 'jquery' ), VersionHandler::VERSION, false );

		wp_enqueue_script( $this->plugin_slug . '-plugin-script-darktooltip', plugins_url( 'assets/js/libs/jquery.darktooltip.min.js', __FILE__ ), array( 'jquery' ), VersionHandler::VERSION, false );

		wp_enqueue_script( $this->plugin_slug . '-plugin-script-cookie', plugins_url( 'assets/js/libs/js.cookie.js', __FILE__ ), array( 'jquery' ), VersionHandler::VERSION, false );

		wp_localize_script(
			$this->plugin_slug . '-plugin-script',
			'objectL10n',
			array(
				'showmoredates' => esc_html__( 'Show me more dates', 'arlo-training-and-event-management-system' ),
			)
		);
		// Enqueue theme assets from the current plugin path to avoid stale stored URLs.
		$theme_settings = $this->get_theme_settings_for_assets();

		if ( ! empty( $theme_settings ) ) {
			//internal resources
			if ( isset( $theme_settings->internalResources->javascripts ) && is_array( $theme_settings->internalResources->javascripts ) ) {
				foreach ( $theme_settings->internalResources->javascripts as $key => $script ) {
					wp_enqueue_script( $this->plugin_slug . '-theme-internal-script-' . $key, $script, array( 'jquery' ), VersionHandler::VERSION, false );
				}
			}

			//external resources
			if ( isset( $theme_settings->externalResources->javascripts ) && is_array( $theme_settings->externalResources->javascripts ) ) {
				foreach ( $theme_settings->externalResources->javascripts as $key => $script ) {
					if ( ! $this->is_usable_external_resource( $script ) ) {
						continue;
					}
					wp_enqueue_script( $this->plugin_slug . '-theme-external-script-' . $key, plugins_url( $script, __FILE__ ), [], VersionHandler::VERSION, true );
				}
			}
		}
	}

	private function get_theme_settings_for_assets() {
		$theme_id = get_option( 'arlo_theme' );
		if ( ! is_string( $theme_id ) || '' === $theme_id || '.' === $theme_id || '..' === $theme_id || false !== strpos( $theme_id, '/' ) || false !== strpos( $theme_id, '\\' ) ) {
			return null;
		}

		$theme_manager = $this->get_theme_manager();

		// Load only the active theme instead of scanning all theme directories.
		$theme_settings = $theme_manager->get_single_theme_settings( $theme_id );
		if ( $theme_settings !== null ) {
			return $theme_settings;
		}

		$stored_themes_settings = get_option( 'arlo_themes_settings', [] );

		if ( is_array( $stored_themes_settings ) && isset( $stored_themes_settings[ $theme_id ] ) && is_object( $stored_themes_settings[ $theme_id ] ) ) {
			return $stored_themes_settings[ $theme_id ];
		}

		return null;
	}

	/**  Local Setter  */
	public function __set( $name, $value ) {
		$this->data[ $name ] = $value;
	}

	/**  Local Getter  */
	public function __get( $name ) {
		if ( array_key_exists( $name, $this->data ) ) {
			return $this->data[ $name ];
		}

		return null;
	}

	/**
	 * Clears cached services that are scoped to one PHP request.
	 *
	 * This is a request-boundary seam for integration tests that pump the
	 * importer in one PHP process. It deliberately does not re-run the
	 * constructor, register hooks, or clear persistent settings/options.
	 *
	 * @internal
	 * @return void
	 */
	public function reset_request_scoped_services() {
		foreach ( self::REQUEST_SCOPED_SERVICE_KEYS as $key ) {
			unset( $this->data[ $key ] );
		}
	}

	/**
	 * Returns the service that reports where this site's web server sits on the network.
	 *
	 * @return \ArloTraining\NetworkEnvironment
	 */
	public function get_network_environment(): \ArloTraining\NetworkEnvironment {
		$network = $this->__get( 'network_environment' );
		if ( $network instanceof \ArloTraining\NetworkEnvironment ) {
			return $network;
		}

		$network = new \ArloTraining\NetworkEnvironment();

		$this->__set( 'network_environment', $network );

		return $network;
	}

	public function get_scheduler() {
		$scheduler = $this->__get( 'scheduler' );
		if ( $scheduler ) {
			return $scheduler;
		}

		$scheduler = new Scheduler( $this );

		$this->__set( 'scheduler', $scheduler );

		return $scheduler;
	}

	/**
	 * Returns the housekeeping coordinator for the log and the scheduler and import bookkeeping tables.
	 *
	 * @return PluginMaintenance
	 */
	public function get_maintenance(): PluginMaintenance {
		$maintenance = $this->__get( 'maintenance' );
		if ( $maintenance instanceof PluginMaintenance ) {
			return $maintenance;
		}

		$maintenance = PluginMaintenance::create( $this->get_scheduler(), $this->get_importer() );

		$this->__set( 'maintenance', $maintenance );

		return $maintenance;
	}

	/**
	 * Runs plugin housekeeping without ever affecting the caller.
	 *
	 * Call it after the lifecycle event has finished its own work. A slow or failing pass is left for
	 * the next event and can never change an import's outcome.
	 *
	 * @param bool $include_tables False to run only the log step.
	 * @return void
	 */
	public function run_maintenance( bool $include_tables = true ): void {
		try {
			$this->get_maintenance()->run( null, $include_tables );
		} catch ( \Throwable $e ) {
			// Housekeeping is best effort: whatever failed is left for the next lifecycle event.
			unset( $e );
		}
	}

	public function get_theme_manager() {
		$theme_manager = $this->__get( 'theme_manager' );
		if ( $theme_manager ) {
			return $theme_manager;
		}

		$theme_manager = new ThemeManager( $this );

		$this->__set( 'theme_manager', $theme_manager );

		return $theme_manager;
	}

	public function get_importer() {
		$importer = $this->__get( 'importer' );
		if ( $importer ) {
			return $importer;
		}

		$settings = get_option( 'arlo_settings' );

		$importer = new Importer( $this->get_environment(), $this->get_message_handler(), $this->get_api_client(), $this->get_scheduler(), $this->get_importing_parts() );

		if ( ! empty( $settings['import_fragment_size'] ) ) {
			$importer->fragment_size = $settings['import_fragment_size'];
		}

		$this->__set( 'importer', $importer );

		return $importer;
	}

	public function get_importing_parts() {
		$importing_parts = $this->__get( 'importing_parts' );
		if ( $importing_parts ) {
			return $importing_parts;
		}

		$importing_parts = new ImportingParts();

		$this->__set( 'importing_parts', $importing_parts );

		return $importing_parts;
	}

	public function get_environment() {
		$get_environment = $this->__get( 'get_environment' );
		if ( $get_environment ) {
			return $get_environment;
		}

		$get_environment = new Environment();

		$this->__set( 'get_environment', $get_environment );

		return $get_environment;
	}

	public function get_notice_handler() {
		$notice_handler = $this->__get( 'notice_handler' );
		if ( $notice_handler ) {
			return $notice_handler;
		}

		$notice_handler = new NoticeHandler( $this->get_message_handler(), $this->get_importer() );

		$this->__set( 'notice_handler', $notice_handler );

		return $notice_handler;
	}

	public function get_message_handler() {
		$message_handler = $this->__get( 'message_handler' );
		if ( $message_handler ) {
			return $message_handler;
		}

		$message_handler = new MessageHandler();

		$this->__set( 'message_handler', $message_handler );

		return $message_handler;
	}

	public function get_timezone_manager() {
		$timezone_manager = $this->__get( 'timezone_manager' );
		if ( $timezone_manager ) {
			return $timezone_manager;
		}

		$timezone_manager = new TimeZoneManager( $this );

		$this->__set( 'timezone_manager', $timezone_manager );

		return $timezone_manager;
	}

	public function get_schema_manager() {
		$schema_manager = $this->__get( 'schema_manager' );
		if ( $schema_manager ) {
			return $schema_manager;
		}

		$schema_manager = new SchemaManager( $this->get_message_handler(), $this );

		$this->__set( 'schema_manager', $schema_manager );

		return $schema_manager;
	}

	public function get_version_handler() {
		$version_handler = $this->__get( 'version_handler' );
		if ( $version_handler ) {
			return $version_handler;
		}

		$version_handler = new VersionHandler( $this->get_message_handler(), $this, $this->get_theme_manager() );

		$this->__set( 'version_handler', $version_handler );

		return $version_handler;
	}

	public function get_api_client() {
		$platform_name = arlo_get_option( 'platform_name' );

		if ( ! $platform_name ) {
			return false;
		}

		$client = $this->__get( 'api_client' );
		if ( $client ) {
			return $client;
		}

		$transport = new Wordpress();
		$transport->setRequestTimeout( 20 );

		$client = new Client( $platform_name, $transport, VersionHandler::VERSION );

		$this->__set( 'api_client', $client );

		return $client;
	}

	/**
	 * Maybe enqueues an import task for the recurring `arlo_set_import` auto-sync tick.
	 *
	 * This method creates scheduler demand: it decides whether a new scheduled
	 * import task should be queued. It applies the configured sync cadence, avoids
	 * probing the importer while an import task is already non-terminal, checks the
	 * importer start gates, and inserts the task through Scheduler::set_task_unique()
	 * so concurrent ticks cannot create duplicate scheduled import rows.
	 *
	 * It is deliberately separate from run_scheduler_queue(), which services already
	 * queued work. After any enqueue or notice handling, this method calls
	 * run_scheduler_queue() so the existing or newly-created task queue can advance in
	 * the same request.
	 *
	 * @since   5.2.0 Renamed from cron_set_import().
	 * @return  void
	 */
	public function maybe_enqueue_scheduled_import() {
		$settings = get_option( 'arlo_settings', [] );
		$settings = is_array( $settings ) ? $settings : [];

		// No outbound contact until an admin has configured a platform.
		if ( ! self::has_configured_platform( $settings ) ) {
			return;
		}

		// Throttle: skip this tick if the required interval has not elapsed since
		// the last successful import. This lets the WP-Cron schedule remain at its
		// current cadence (including any custom frequency) while non-production
		// deployments simply absorb the extra ticks without hitting the platform.
		// Falls through when no successful import has ever run (empty last_import)
		// so the very first sync is never blocked.
		$last_import = $this->get_importer()->get_last_import_date();
		if ( ! empty( $last_import ) ) {
			$interval = self::get_sync_interval( $settings );
			if ( $interval !== null ) {
				$last_import_ts = strtotime( $last_import . ' UTC' );
				if ( $last_import_ts !== false && ( time() - $last_import_ts ) < $interval ) {
					return;
				}
			}
		}

		$scheduler = $this->get_scheduler();
		// Intentionally not gated on is_import_enabled() here — disabled-state
		// ticks should still run this method, but task queueing is gated by
		// should_importer_run(). If a task is queued while imports are disabled,
		// import() skips it as status 4.
		// The first outstanding-task check avoids unnecessary importer probing;
		// set_task_unique() repeats the check under a mutex before insertion.
		if ( ! $scheduler->has_non_terminal_task( 'import' ) ) {
			$should_enqueue_import = $this->get_importer()->should_importer_run( false, false );
			if ( $should_enqueue_import ) {
				$scheduler->set_task_unique( 'import' );
			} else {
				// Scheduled demand reached the importer gate but did not start work; keep maintenance moving during chronic backoff/disable periods.
				$this->run_maintenance();
			}
		}

		// Check last import date.
		$notice_type    = 'import_error';
		$last_import_ts = ! empty( $last_import ) ? strtotime( $last_import . ' UTC' ) : false;
		// If last_import is set but cannot be parsed as a timestamp, treat it as absent:
		// probe from the beginning of time and suppress the "last successful…" sentence.
		if ( ! empty( $last_import ) && $last_import_ts === false ) {
			$last_import = '';
		}
		$has_clear_failure_evidence = false;

		// Neither probe nor notice applies when auto-sync is disabled: connection-health
		// auto-disable has its own dedicated admin notice; admin-disabled import is
		// visually clear in the settings UX.
		$import_enabled = self::is_import_enabled();

		if ( $import_enabled && ! empty( $last_import ) && $last_import_ts !== false ) {
			$has_clear_failure_evidence = $scheduler->has_failed_scheduled_import_since( gmdate( 'Y-m-d H:i:s', $last_import_ts ) );
		} elseif ( $import_enabled && empty( $last_import ) ) {
			// No prior successful import: check for any failed import task since the beginning of time.
			$has_clear_failure_evidence = $scheduler->has_failed_scheduled_import_since( '0000-00-00 00:00:00' );
		}

		if ( $import_enabled && ! empty( $settings['platform_name'] ) && self::should_show_sync_error_notice( $last_import_ts !== false ? intval( $last_import_ts ) : null, $has_clear_failure_evidence ) ) {
			$message_handler  = $this->get_message_handler();
			$sync_error_title = esc_html__( 'Event synchronisation error', 'arlo-training-and-event-management-system' );

			if ( $message_handler->get_message_by_type_count( $notice_type ) == 0 ) {
				$message = [
					/* translators: %s: UTC time */
					'<p>' . esc_html__( 'Arlo for WordPress encountered problems when synchronising your event information. Information about your events may be out of date.', 'arlo-training-and-event-management-system' ) . ( ! empty( $last_import ) ? ' ' . sprintf( esc_html__( 'The last successful synchronisation was %s UTC', 'arlo-training-and-event-management-system' ), esc_html( $last_import ) ) : '' ) . '</p>',
					'<p><a href="' . esc_url( get_admin_url() . 'admin.php?page=arlo-for-wordpress-logs' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View diagnostic logs', 'arlo-training-and-event-management-system' ) . '</a> ' . esc_html__( 'for more information.', 'arlo-training-and-event-management-system' ) . '</p>',
				];

				if ( $message_handler->set_message( $notice_type, $sync_error_title, implode( '', $message ), true ) === false ) {
					Logger::log( "Couldn't create Arlo import error message" );
				}
			}
		}

		// Service the queue immediately after any enqueue or notice handling.
		$this->run_scheduler_queue( 'scheduled-import-tick' );
	}

	/**
	 * Runs the scheduler queue for cron and loopback wakeups.
	 *
	 * This method consumes scheduler demand: it does not decide whether a new
	 * scheduled auto-import should be created. Instead it is the common runner for
	 * the `arlo_scheduler` WP-Cron hook and the `arlo_run_scheduler` AJAX loopback
	 * used by the importer between fragmented steps.
	 *
	 * The AJAX loopback is the fast path while import work is progressing. The
	 * recurring `arlo_scheduler` cron event is the slower recovery ping that can
	 * clean up stalled or overlong tasks and resume queued work if a loopback was
	 * missed, delayed, or paused by hosting limits.
	 *
	 * @since   5.2.0 Renamed from cron_scheduler().
	 * @param   string  $source Scheduler wake source for support diagnostics.
	 * @return  void
	 */
	public function run_scheduler_queue( $source = 'cron-event' ) {
		Logger::log_diagnostic( Logger::DIAGNOSTIC_VERBOSITY_TRACE, 'Scheduler request started [source=' . $source . ']' );
		// A kick that reached this site clears its own marker, so only a wake from elsewhere can find one that did not.
		if ( 'self-kick' !== $source ) {
			\ArloTraining\SchedulerKickMonitor::report_if_lost( $this->get_scheduler(), $this->get_network_environment() );
		}
		try {
			$this->fail_stalled_or_overlong_import_tasks();
			$this->run_next_scheduler_task( $source );
			Logger::log_diagnostic( Logger::DIAGNOSTIC_VERBOSITY_TRACE, 'Scheduler request finished [source=' . $source . '; outcome=ok]' );
		} catch ( \Exception $e ) {
			Logger::log_diagnostic( Logger::DIAGNOSTIC_VERBOSITY_TRACE, 'Scheduler request finished [source=' . $source . '; outcome=exception]' );
			Logger::log( $e->getMessage() );
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				wp_die( '<pre>' . esc_html( print_r( $e, true ) ) . '</pre>' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- Debug detail gated behind WP_DEBUG; output is escaped via esc_html().
			} else {
				wp_die( esc_html__( 'An error occurred during the Arlo import scheduler. Please check the Arlo log for details.', 'arlo-training-and-event-management-system' ) );
			}
		}
	}

	private function delete_running_tasks() {
		$this->get_scheduler()->delete_running_tasks();
		$this->get_scheduler()->delete_paused_tasks();
	}

	/**
	 * Connects an unconfigured site to the demo platform and publishes its Arlo host pages.
	 *
	 * Only a page already mapped as a host page in the settings is published. Activation and the
	 * "Add draft pages" action map the pages they create, so those drafts are published here. A
	 * page that merely shares an Arlo slug, but was never mapped, belongs to the site: it is
	 * neither published nor adopted, and the host page is reported to the admin instead.
	 *
	 * @return void
	 */
	public function load_demo() {
		$settings = get_option( 'arlo_settings' );
		$settings = is_array( $settings ) ? $settings : [];
		$user     = wp_get_current_user();
		update_user_meta( $user->ID, self::$dismissible_notices['newpages'], 1 );

		if ( empty( $settings['platform_name'] ) ) {
			$settings['platform_name'] = self::DEFAULT_PLATFORM;
			$settings['keep_settings'] = "1";
		}

		$error = [];

		foreach ( self::$pages as $page ) {
			$key         = $page['post_types_key'];
			$mapped_id   = absint( $settings['post_types'][ $key ]['posts_page'] ?? 0 );
			$mapped_post = $mapped_id > 0 ? get_post( $mapped_id ) : null;

			if ( ! $mapped_post instanceof \WP_Post || 'page' !== $mapped_post->post_type || 'trash' === $mapped_post->post_status ) {
				$error[] = sanitize_text_field( $page['name'] );
				continue;
			}

			if ( 'draft' === $mapped_post->post_status ) {
				wp_publish_post( $mapped_post->ID );
			}
		}

		update_option( 'arlo_settings', $settings );

		UserFlash::set( UserFlash::DEMO_SETUP_ERRORS, $error );
	}

	/**
	 * Reset all connection-health state.
	 *
	 * Called on successful import, on platform name change, and on admin re-enable.
	 *
	 * Also clears the chronic-failure escalation timestamp
	 * (`arlo_platform_access_last_failure_at`) so a subsequent scheduled sync
	 * starts on the normal cadence again rather than continuing to back off.
	 *
	 * @since    5.1.0
	 */
	public static function reset_connection_health() {
		update_option( 'arlo_import_connection_health_disabled', '0' );
		delete_option( 'arlo_import_disabled_message' );
		delete_option( 'arlo_import_disabled_since' );
		update_option( 'arlo_platform_access_failure_count', 0 );
		delete_option( 'arlo_platform_access_first_failure_at' );
		delete_option( 'arlo_platform_access_last_failure_at' );
	}

	/**
	 * Returns whether an admin has connected the site to an Arlo platform.
	 *
	 * @param array $settings The arlo_settings option array.
	 * @return bool Whether a platform name is stored.
	 */
	public static function has_configured_platform( array $settings ): bool {
		return isset( $settings['platform_name'] ) && is_string( $settings['platform_name'] ) && '' !== $settings['platform_name'];
	}

	/**
	 * Determine whether an import is allowed to run.
	 *
	 * There are two categories of gate:
	 *
	 * Hard gate — always blocks, even for a forced manual import:
	 *   - arlo_import_disabled: set when system requirements (PHP version,
	 *     required extensions, etc.) are not met.
	 *
	 * Soft gates — apply to scheduled/automatic imports only; bypassed
	 * when $forced_manual_import is true so admins can run a manual sync
	 * for diagnostic purposes regardless of these states:
	 *   - arlo_import_connection_health_disabled: auto-set after sustained
	 *     platform access failures (only enforced when healthchecks are on).
	 *   - user_import_enabled: the "Automatic synchronisation enabled" admin
	 *     toggle. Turning it off disables cron imports but must not prevent
	 *     an explicitly requested manual sync.
	 *
	 * @param bool $forced_manual_import True when the import was explicitly
	 *                                   triggered by an admin action rather
	 *                                   than by the cron schedule.
	 */
	public static function is_import_enabled( bool $forced_manual_import = false ): bool {
		// Hard gate — applies to every import regardless of how it was triggered.
		if ( get_option( 'arlo_import_disabled', '0' ) == '1' ) {
			return false;
		}

		// Soft gates — skipped when an admin has explicitly requested an import.
		if ( ! $forced_manual_import ) {
			$arlo_settings = get_option( 'arlo_settings', [] );
			if ( ( $arlo_settings['import_connection_healthchecks_enabled'] ?? '1' ) === '1' && get_option( 'arlo_import_connection_health_disabled', '0' ) == '1' ) {
				return false;
			}
			if ( ( $arlo_settings['user_import_enabled'] ?? '1' ) !== '1' ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Returns whether the privileged importer-mode setting may offer delta.
	 *
	 * @return bool Whether the live schema is ready for delta (transaction-capable tables).
	 */
	public static function is_delta_import_settings_available(): bool {
		return self::get_instance()->get_schema_manager()->supports_delta_infrastructure();
	}

	/**
	 * Returns whether a value is one of the supported importer modes.
	 *
	 * @param mixed $mode Candidate importer mode.
	 * @return bool Whether the value is a supported mode token.
	 */
	public static function is_supported_importer_mode( $mode ): bool {
		return is_scalar( $mode ) && in_array( (string) $mode, [ self::IMPORTER_MODE_FULL, self::IMPORTER_MODE_FULL_DELTA ], true );
	}

	/**
	 * Normalizes a submitted importer mode at a privileged settings-save boundary.
	 *
	 * @param array $input Submitted settings.
	 * @param array $existing_settings Existing persisted settings.
	 * @return array Normalized settings.
	 */
	public static function normalize_importer_mode_setting( array $input, array $existing_settings ): array {
		$input = Utilities::normalize_filtered_enum_setting(
			'importer_mode',
			$input,
			$existing_settings,
			[
				self::IMPORTER_MODE_FULL,
				self::IMPORTER_MODE_FULL_DELTA,
			],
			self::IMPORTER_MODE_FULL
		);

		// A disabled field is not submitted, so the carried-over stored value is coerced as well.
		if ( self::IMPORTER_MODE_FULL_DELTA === ( $input['importer_mode'] ?? null ) && ! self::is_delta_import_settings_available() ) {
			$input['importer_mode'] = self::IMPORTER_MODE_FULL;
		}

		return $input;
	}

	/**
	 * Whether new imports should store region IDs limited to five characters, as before 5.2.0.
	 *
	 * Read once when an import starts; running imports use the value frozen in their task data.
	 *
	 * @return bool True only for the normalised stored value '1'.
	 */
	public static function is_legacy_region_id_handling_enabled(): bool {
		$settings = get_option( 'arlo_settings', [] );

		return is_array( $settings ) && isset( $settings[ self::LEGACY_REGION_ID_HANDLING_SETTING ] ) && '1' === $settings[ self::LEGACY_REGION_ID_HANDLING_SETTING ];
	}

	/**
	 * Resolves the importer mode for a new session.
	 *
	 * @return string A supported importer-mode token.
	 */
	public static function get_importer_mode(): string {
		$settings = get_option( 'arlo_settings', [] );
		$mode     = is_array( $settings ) ? ( $settings['importer_mode'] ?? null ) : null;

		if ( self::IMPORTER_MODE_FULL_DELTA === $mode ) {
			return self::IMPORTER_MODE_FULL_DELTA;
		}

		return self::IMPORTER_MODE_FULL;
	}

	/**
	 * Run one step of the import pipeline, or do nothing if imports are currently gated.
	 *
	 * Returns false only when the importer signals a hard failure. Returns true in all
	 * other cases, including when no import action was taken because plugin configuration
	 * or connection health has disabled imports -- a deliberate skip is not a failure.
	 *
	 * @param bool $force    True for a manually triggered import (task_priority = -1).
	 *                       Passed through to the importer to bypass per-import throttle
	 *                       checks, and forwarded to is_import_enabled() so that the soft
	 *                       gates (connection health auto-disable, user_import_enabled
	 *                       toggle) do not block an explicit admin-initiated sync.
	 *                       The hard system-requirements gate (arlo_import_disabled) still
	 *                       applies regardless.
	 * @param int  $task_id  Async task ID passed through to the importer.
	 *
	 * @return bool False on importer failure; true otherwise.
	 */
	public function import( $force = false, $task_id = 0 ): bool {
		if ( ! self::is_import_enabled( $force ) ) {
			// Mark the task as finished so it does not re-enter the queue on subsequent
			// scheduler runs. Without this, a pending task at status=0 is never updated
			// and gets re-processed on every 5-minute arlo_scheduler safety-net tick,
			// while recurring sync ticks can add new status=0 tasks behind it.
			// Status 4 is the terminal/completed queue state; the status text records the skip.
			if ( $task_id > 0 ) {
				if ( $this->get_scheduler()->update_task_if_active( $task_id, 4, 'Import task skipped: import is currently disabled' ) ) {
					// Run after the terminal skip so disabled imports do not starve maintenance.
					$this->run_maintenance();
				}
			}
			return true;
		}
		$importer = $this->get_importer();

		//track warnings during the import
		if ( $importer->run( $force, $task_id ) !== false ) {
			if ( $importer->is_finished ) {
				// flush the rewrite rules
				flush_rewrite_rules( true );
				// delete cache generated in Arlo plugin, instead of all caches.
				CacheControl::cache_delete( CacheControl::GROUP_PRIMARY_OBJECTS );
			}
			return true;
		}

		return false;
	}

	/**
	 * Deletes Arlo custom posts whose slugs are not retained by the entity table.
	 *
	 * @param string   $table     Allowed Arlo entity table suffix without prefix.
	 * @param string   $column    Allowed slug column to read from the entity table.
	 * @param string   $post_type Allowed Arlo post-type suffix without the arlo_ prefix.
	 * @param int|null $import_id Optional import id used to scope retained entity slugs.
	 * @return array{success: bool, deleted_count: int} Whether cleanup can continue and how many custom posts were deleted.
	 */
	public static function delete_custom_posts( $table, $column, $post_type, $import_id = null ) {
		global $wpdb;
		$deleted_count = 0;

		// Only importer-owned entity/post-type mappings are eligible for deletion.
		$allowed_map = array(
			'eventtemplates' => array( 'et_post_name', 'event' ),
			'presenters'     => array( 'p_post_name', 'presenter' ),
			'venues'         => array( 'v_post_name', 'venue' ),
		);
		if ( ! isset( $allowed_map[ $table ] ) || $allowed_map[ $table ][0] !== $column || $allowed_map[ $table ][1] !== $post_type ) {
			Logger::log( 'Custom post cleanup skipped because parameters are not from known safe calls.', $import_id );
			// Unknown mappings are a successful skip: nothing was deleted, and callers do not need to retry.
			return array(
				'success'       => true,
				'deleted_count' => 0,
			);
		}

		$sql = "SELECT `{$column}` FROM `{$wpdb->prefix}arlo_{$table}`";
		if ( $import_id !== null ) {
			$sql .= $wpdb->prepare( ' WHERE import_id = %d', intval( $import_id ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Direct database query is required for a custom table. Table and column are validated against the fixed allowlist above and import_id is prepared. Used by importer cleanup; no cache applies.
		$items = $wpdb->get_results( $sql, ARRAY_A );
		if ( ! is_array( $items ) ) {
			Logger::log( sprintf( 'Custom post cleanup skipped because retained slug query failed for %s: %s', $wpdb->prefix . 'arlo_' . $table, $wpdb->last_error ), $import_id );
			return array(
				'success'       => false,
				'deleted_count' => 0,
			);
		}

		$retained_post_names = array();
		foreach ( $items as $item ) {
			$retained_post_names[ $item[ $column ] ] = true;
		}

		$args = array(
			'post_type'      => 'arlo_' . $post_type,
			'posts_per_page' => -1,
		);

		$posts = get_posts( $args );

		if ( ! empty( $posts ) ) {
			foreach ( $posts as $post ) {
				if ( ! isset( $retained_post_names[ $post->post_name ] ) ) {
					$deleted_post = wp_delete_post( $post->ID, true );
					if ( ! empty( $deleted_post ) ) {
						++$deleted_count;
					}
				}
			}
		}

		return array(
			'success'       => true,
			'deleted_count' => $deleted_count,
		);
	}

	public static function arlo_template_source() {
		$plugin        = self::get_instance();
		$theme_manager = $plugin->get_theme_manager();

		$selected_theme_id = get_option( 'arlo_theme', self::DEFAULT_THEME );
		$theme_templates   = $theme_manager->load_default_templates( $selected_theme_id );

		$templates = [];

		foreach ( self::get_templates() as $key => $val ) {
			if ( $key == 'new_custom' ) {
				continue; }
			$template_type                                = array_key_exists( 'type', $val ) ? $val['type'] : $key;
			$templates[ ARLO_PLUGIN_PREFIX . '-' . $key ] = ( isset( $theme_templates[ $template_type ]['html'] ) ? $theme_templates[ $template_type ]['html'] : '' );
		}

		return $templates;
	}

	public static function arlo_add_custom_shortcodes() {
		$settings = get_option( 'arlo_settings' );

		if ( isset( $settings['custom_shortcodes'] ) ) {
			array_walk(
				$settings['custom_shortcodes'],
				function ( &$type, $shortcode ) {
					$type = array(
						'id'        => $shortcode,
						'name'      => ucfirst( str_replace( "_", " ", $shortcode ) ),
						'shortcode' => '[arlo_' . $shortcode . ']',
						'type'      => $type,
					);
				}
			);

			$current_templates = self::get_templates();
			$first_elements    = array_slice( $current_templates, 0, count( $current_templates ) - 1 );

			$last_element = array_slice( $current_templates, count( $current_templates ) - 1, 1 );

			self::$templates = array_merge( $first_elements, $settings['custom_shortcodes'], $last_element );

			$custom_post_types = array();

			foreach ( $settings['custom_shortcodes'] as $shortcode_id => $shortcode ) {
				$shortcode_name = $shortcode['name'];
				$regionalized   = ! in_array( $shortcode['type'], [ 'venue', 'presenter', 'venues', 'presenters' ], true );
				$shortcode_id   = $shortcode['id'];

				$custom_post_types[ $shortcode_id ] = array(
					'slug'          => $shortcode_id,
					'name'          => $shortcode_name,
					'singular_name' => $shortcode_name,
					'regionalized'  => $regionalized,
				);

			}

			self::$post_types = array_merge( self::$post_types, $custom_post_types );
		}
	}

	public function add_cron_schedules( $schedules ) {
		// $schedules is placed last so WP core and third-party definitions always
		// win on key collisions. WordPress core already provides 'hourly', 'daily',
		// and (since 5.4) 'weekly'; the plugin-only keys ('minutes_5', 'minutes_15',
		// 'minutes_30') are only registered when nothing else has claimed them.
		// The plugin-only keys are stored in the WP-Cron array of existing sites,
		// so they keep their original names for upgrade compatibility.
		return array_merge(
			[
				'minutes_5'  => [
					'interval' => 300,
					'display'  => esc_html__( 'Once every 5 minutes', 'arlo-training-and-event-management-system' ),
				],
				'minutes_15' => [
					'interval' => 900,
					'display'  => esc_html__( 'Once every 15 minutes', 'arlo-training-and-event-management-system' ),
				],
				'hourly'     => [
					'interval' => 3600,
					'display'  => esc_html__( 'Once every hour', 'arlo-training-and-event-management-system' ),
				],
				'minutes_30' => [
					'interval' => 1800,
					'display'  => esc_html__( 'Every 30 minutes', 'arlo-training-and-event-management-system' ),
				],
				'daily'      => [
					'interval' => DAY_IN_SECONDS,
					'display'  => esc_html__( 'Once daily', 'arlo-training-and-event-management-system' ),
				],
				'weekly'     => [
					'interval' => WEEK_IN_SECONDS,
					'display'  => esc_html__( 'Once weekly', 'arlo-training-and-event-management-system' ),
				],
			],
			$schedules
		);
	}

	/**
	 * Returns the default deployment mode for a given platform name.
	 *
	 * Called during install/upgrade when the deployment_mode key is absent.
	 * Uses the platform name alone — no WP function calls — so it is safe
	 * to unit-test without a WordPress environment.
	 *
	 * @since  5.1.0
	 * @param  string $platform_name  The platform name from arlo_settings. Always a bare
	 *                                label (e.g. "websitetestdata") — Utilities::sanitize_and_validate_platform_name()
	 *                                strips protocol prefixes, trailing slashes, and the
	 *                                ".arlo.co" suffix before storing, so full hostnames or
	 *                                URLs cannot be present in a functioning install.
	 * @return string                 One of the DEPLOYMENT_MODE_* constants.
	 */
	public static function get_deployment_mode_default( $platform_name ): string {
		// Treat non-scalar values (e.g. a corrupted option) as an empty string so
		// callers do not need to normalise before passing and no array-to-string
		// conversion warning is emitted.
		$platform_name = is_scalar( $platform_name ) ? (string) $platform_name : '';
		if ( $platform_name === '' || strtolower( $platform_name ) === self::DEFAULT_PLATFORM ) {
			return self::DEPLOYMENT_MODE_NON_PRODUCTION;
		}
		return self::DEPLOYMENT_MODE_PRODUCTION;
	}

	/**
	 * Returns the recurrence key corresponding to the effective sync cadence
	 * for the given settings. Used by get_sync_interval() to derive the
	 * throttle interval enforced by the tick-skip gate in maybe_enqueue_scheduled_import().
	 *
	 * Rules:
	 *   production                              → minutes_30 (null interval — gate disabled)
	 *   non_production + websitetestdata/empty  → weekly
	 *   non_production + any other platform     → daily
	 *
	 * Note: the arlo_set_import cron event is always registered at minutes_30
	 * regardless of this value. This method does NOT control the schedule
	 * registration — only the throttle gate cadence.
	 *
	 * This is a pure function (no WP calls) so it can be unit-tested directly.
	 *
	 * @since  5.1.0
	 * @param  array $settings  The arlo_settings option array.
	 * @return string           A schedule key registered in add_cron_schedules().
	 */
	public static function get_cron_schedule( array $settings ): string {
		$mode = $settings['deployment_mode'] ?? null;

		// If the key is absent, derive the default from the platform name so
		// the method is self-contained even before set_default_options() runs.
		if ( $mode === null ) {
			$mode = self::get_deployment_mode_default( $settings['platform_name'] ?? '' );
		}

		if ( $mode !== self::DEPLOYMENT_MODE_NON_PRODUCTION ) {
			return 'minutes_30';
		}

		// Non-production: weekly for the default test platform, daily for everything else.
		$platform = is_scalar( $settings['platform_name'] ?? '' ) ? (string) ( $settings['platform_name'] ?? '' ) : '';
		if ( $platform === '' || strtolower( $platform ) === self::DEFAULT_PLATFORM ) {
			return 'weekly';
		}

		return 'daily';
	}

	/**
	 * Returns the minimum number of seconds that must elapse between successful
	 * imports for the given settings. Used by maybe_enqueue_scheduled_import() to skip ticks
	 * that fire before the configured interval has elapsed, without altering the
	 * WP-Cron schedule itself.
	 *
	 * Returns null for production mode — production installs have no forced
	 * backoff and rely entirely on the WP-Cron schedule cadence, preserving
	 * pre-5.1.0 behaviour exactly. This also means a custom cron frequency
	 * on a production install is honoured without interference.
	 *
	 * @since  5.1.0
	 * @param  array $settings  The arlo_settings option array.
	 * @return int|null         Interval in seconds, or null for no forced backoff.
	 */
	public static function get_sync_interval( array $settings ): ?int {
		$map = [
			'daily'  => DAY_IN_SECONDS,
			'weekly' => WEEK_IN_SECONDS,
		];
		return $map[ self::get_cron_schedule( $settings ) ] ?? null;
	}

	/**
	 * Returns whether the sync error notice should be shown.
	 *
	 * Requires clear evidence that a scheduled sync has failed. When the site has
	 * never had a successful import, any confirmed failure triggers the notice
	 * immediately. When a prior successful import exists, the last successful import
	 * must be at least SYNC_ERROR_NOTICE_MIN_AGE old before the notice is shown.
	 *
	 * maybe_enqueue_scheduled_import() gates on is_import_enabled() before calling this helper,
	 * so it will not be reached when auto-sync is intentionally or automatically
	 * disabled — those states have their own dedicated notices.
	 *
	 * On non-production installs, maybe_enqueue_scheduled_import() only reaches this helper
	 * once the configured daily or weekly cadence is already due.
	 *
	 * @since  5.1.0
	 * @param  int|null $last_import_ts         UTC timestamp of the last successful import, or null if none has ever run.
	 * @param  bool     $has_failure_evidence   Whether a scheduled sync failure is known.
	 * @param  int|null $now_ts                 Optional current UTC timestamp for tests.
	 * @return bool                             True when the warning should be shown.
	 */
	public static function should_show_sync_error_notice( ?int $last_import_ts, bool $has_failure_evidence, ?int $now_ts = null ): bool {
		if ( ! $has_failure_evidence ) {
			return false;
		}

		// No prior successful import: show immediately on the first confirmed failure.
		if ( $last_import_ts === null || $last_import_ts <= 0 ) {
			return true;
		}

		$now_ts = $now_ts ?? time();
		if ( $now_ts <= $last_import_ts ) {
			return false;
		}

		return ( $now_ts - $last_import_ts ) >= self::SYNC_ERROR_NOTICE_MIN_AGE;
	}

	public function redirect_proxy() {
		Redirect::object_post_redirect();
	}

	/**
	 * Handles the admin AJAX request that wakes the scheduler queue.
	 *
	 * @since  5.2.0 Renamed from start_scheduler_callback().
	 * @return void
	 */
	public function handle_start_scheduler_ajax() {
		$nonce = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'nonce' );
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, $this->plugin_slug . '-arlo-for-wordpress-script' ) ) {
			wp_die();
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$this->run_scheduler_queue( 'admin-ajax' );

		wp_die();
	}

	public function arlo_get_last_import_log_callback() {
		$successful = isset( $_POST['successful'] ) ? true : false;
		$nonce      = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'nonce' );
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, $this->plugin_slug . '-arlo-for-wordpress-script' ) ) {
			wp_die();
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}
		$log = Logger::get_log_rows(
			[
				'successful'           => $successful,
				'max_diagnostic_level' => Logger::DIAGNOSTIC_LEVEL_INFO,
			],
			1
		);

		if ( count( $log ) ) {
			if ( strpos( $log[0]['message'], "Error code 404" ) !== false ) {
				$log[0]['message'] = __( 'The provided platform name does not exist.', 'arlo-training-and-event-management-system' );
			}

			$log[0]['last_import'] = $this->get_importer()->get_last_import_date();

			wp_send_json( $log[0] );
		}
		wp_die();
	}

	/**
	 * Terminates the selected import task from the admin AJAX action.
	 *
	 * Termination is cooperative: the task is marked terminal and live import mutex
	 * ownership is left alone so any already-running request can stop at its next check.
	 *
	 * @return void
	 */
	public function arlo_terminate_task_callback() {
		$task_id_string = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'taskID' );
		$nonce          = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'nonce' );
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, $this->plugin_slug . '-arlo-for-wordpress-script' ) ) {
			wp_die();
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}
		$task_id = intval( $task_id_string );
		if ( $task_id > 0 ) {
			// Terminate the selected import and drain later active import rows.
			$terminated_rows = $this->get_scheduler()->terminate_active_import_tasks_from( $task_id );
			if ( is_int( $terminated_rows ) && $terminated_rows > 0 ) {
				// Once per request, and only when the update ended at least one task.
				$this->run_maintenance();
			}

			echo esc_html( sprintf( "%d", $task_id ) );
		}

		wp_die();
	}


	/**
	 * Runs the administrator's test of whether the site can reach itself and returns the result.
	 *
	 * Requires its own nonce and `manage_options`. Tests are spaced apart by a short throttle.
	 *
	 * @return void Always ends the request with a JSON response.
	 */
	public function test_self_request_callback() {
		$nonce = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'nonce' );
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'arlo_self_request_test' ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'code' => 'forbidden' ), 403 );
		}

		if ( ! \ArloTraining\SchedulerSelfProbe::claim_throttle() ) {
			wp_send_json_error( array( 'code' => 'too_soon' ), 429 );
		}

		wp_send_json_success( \ArloTraining\SchedulerSelfProbe::run( $this->get_scheduler(), $this->get_network_environment() ) );
	}

	public function arlo_get_task_info_callback() {
		$task_id_string = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'taskID' );
		$nonce          = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'nonce' );
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, $this->plugin_slug . '-arlo-for-wordpress-script' ) ) {
			wp_die();
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}
		$task_id = intval( $task_id_string );
		if ( $task_id > 0 ) {
			// The admin watching an import is the quickest place to notice a scheduler request that never arrived.
			\ArloTraining\SchedulerKickMonitor::report_if_lost( $this->get_scheduler(), $this->get_network_environment() );
			$task = $this->get_scheduler()->get_tasks( null, null, $task_id );

			wp_send_json( $task );
		}

		wp_die();
	}

	public function dismiss_message_callback() {
		$nonce = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'nonce' );
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, $this->plugin_slug . '-arlo-for-wordpress-script' ) ) {
			wp_die();
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}
		$id_string = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'id' );
		$id        = intval( $id_string );

		if ( $id > 0 ) {
			$this->get_message_handler()->dismiss_message( $id );
		}

		echo esc_html( sprintf( "%d", $id ) );
		wp_die();
	}

	/**
	 * Records the site-wide "Powered by Arlo" choice made in the opt-in banner.
	 *
	 * @return void
	 */
	public function set_powered_by_callback() {
		$nonce = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'nonce' );
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, $this->plugin_slug . '-arlo-for-wordpress-script' ) ) {
			wp_send_json_error(
				[
					'code'    => 'invalid_nonce',
					'message' => __( 'Please reload the page and try saving your choice again.', 'arlo-training-and-event-management-system' ),
				],
				403
			);
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[
					'code'    => 'forbidden',
					'message' => __( 'You do not have permission to change this setting.', 'arlo-training-and-event-management-system' ),
				],
				403
			);
		}

		$value = isset( $_POST['value'] ) && is_string( $_POST['value'] ) ? wp_unslash( $_POST['value'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Scalar shape is checked here; only the exact '0'/'1' allowlist below is consumed.
		if ( '1' !== $value && '0' !== $value ) {
			wp_send_json_error(
				[
					'code'    => 'invalid_value',
					'message' => __( 'Please choose whether to show the "Powered by Arlo" link.', 'arlo-training-and-event-management-system' ),
				],
				400
			);
		}

		// The admin settings hooks are not loaded for AJAX requests, so the side effects of a recorded choice happen here.
		$settings = get_option( 'arlo_settings', [] );
		if ( ! is_array( $settings ) ) {
			wp_send_json_error(
				[
					'code'    => 'invalid_settings',
					'message' => __( 'The Arlo settings could not be read. Please review them in Arlo > Settings before trying again.', 'arlo-training-and-event-management-system' ),
				],
				500
			);
		}
		$previous                             = $settings[ self::POWERED_BY_SETTING ] ?? null;
		$settings[ self::POWERED_BY_SETTING ] = $value;

		// update_option() returns false for both failed writes and unchanged values.
		$saved           = $previous === $value || update_option( 'arlo_settings', $settings );
		$stored_settings = get_option( 'arlo_settings', [] );
		if ( ! $saved || ! is_array( $stored_settings ) || ( $stored_settings[ self::POWERED_BY_SETTING ] ?? null ) !== $value ) {
			wp_send_json_error(
				[
					'code'    => 'save_failed',
					'message' => __( 'Your choice could not be saved. Please try again.', 'arlo-training-and-event-management-system' ),
				],
				500
			);
		}
		delete_option( self::POWERED_BY_UPGRADE_NOTICE_OPTION );
		if ( $previous !== $value ) {
			\ArloTraining\CacheControl::invalidate_upcoming_widget_cache();
		}
		wp_send_json_success( [ 'value' => $value ] );
	}

	/**
	 * Returns whether the administrator opted in to the public "Powered by Arlo" credit.
	 *
	 * @param mixed $settings The arlo_settings option value.
	 * @return bool Whether the credit may be shown.
	 */
	public static function is_powered_by_enabled( $settings ): bool {
		return is_array( $settings ) && isset( $settings[ self::POWERED_BY_SETTING ] ) && '1' === $settings[ self::POWERED_BY_SETTING ];
	}

	/**
	 * Returns whether at least one saved template contains the credit shortcode.
	 *
	 * @param mixed $settings The arlo_settings option value.
	 * @return bool Whether a saved template would show the credit once the administrator opts in.
	 */
	public static function templates_contain_powered_by_credit( $settings ): bool {
		if ( ! is_array( $settings ) ) {
			return false;
		}

		foreach ( (array) ( $settings['templates'] ?? [] ) as $template ) {
			if ( is_array( $template ) && isset( $template['html'] ) && is_string( $template['html'] ) && has_shortcode( $template['html'], 'arlo_powered_by' ) ) {
				return true;
			}
		}

		return false;
	}


	public function dismissible_notice_callback() {
		$id    = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'id' );
		$nonce = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'nonce' );
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, $this->plugin_slug . '-arlo-for-wordpress-script' ) ) {
			wp_die();
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}
		if ( ! empty( $id ) ) {
			$this->get_notice_handler()->dismiss_user_notice( $id );
		}

		echo 0;
		wp_die();
	}

	public function change_setting( $setting_name, $value ) {
		$settings = get_option( 'arlo_settings' );

		$settings[ $setting_name ] = $value;

		update_option( 'arlo_settings', $settings );
	}

	/**
	 * Resolves a WordPress post type to the Arlo routing key it belongs to.
	 *
	 * Arlo registers each key in $post_types as the arlo_<key> post type. Other plugins can register types such as
	 * event or venue, so only the exact prefixed name of a registered key is accepted.
	 *
	 * @param mixed $post_type WordPress post type.
	 * @return string The routing key, or an empty string when the post type is not an Arlo post type.
	 */
	public static function get_post_type_key( $post_type ): string {
		if ( ! is_string( $post_type ) || 0 !== strpos( $post_type, 'arlo_' ) ) {
			return '';
		}

		$key = substr( $post_type, 5 );

		return isset( self::$post_types[ $key ] ) ? $key : '';
	}

	public static function get_post_types_settings(): array {
		$settings = get_option( 'arlo_settings', [] );
		if ( ! is_array( $settings ) || ! isset( $settings['post_types'] ) || ! is_array( $settings['post_types'] ) ) {
			return [];
		}

		$post_types = [];
		foreach ( $settings['post_types'] as $post_type => $config ) {
			if ( ! is_array( $config ) ) {
				continue;
			}

			$config['posts_page'] = ( isset( $config['posts_page'] ) && is_numeric( $config['posts_page'] ) )
				? absint( $config['posts_page'] )
				: 0;

			$post_types[ $post_type ] = $config;
		}

		return $post_types;
	}

	public static function get_posts_page_id( string $post_type ): int {
		$settings = get_option( 'arlo_settings', [] );
		if ( ! is_array( $settings ) || ! isset( $settings['post_types'] ) || ! is_array( $settings['post_types'] ) ) {
			return 0;
		}

		$config = $settings['post_types'][ $post_type ] ?? null;
		if ( ! is_array( $config ) || ! isset( $config['posts_page'] ) || ! is_numeric( $config['posts_page'] ) ) {
			return 0;
		}

		return absint( $config['posts_page'] );
	}

	public static function get_current_page_arlo_type( $default_page = null ) {
		global $post;
		if ( ! is_object( $post ) || empty( $post->ID ) ) {
			return $default_page;
		}

		foreach ( self::get_post_types_settings() as $key => $post_type ) {
			if ( ( $post_type['posts_page'] ?? 0 ) === (int) $post->ID ) {
				return $key;
			}
		}

		return $default_page;
	}

	/**
	 * Fall back to the current page only when WP has already resolved a real page
	 * that contains the expected shortcode. This keeps broken host-page settings
	 * from making arbitrary pages look valid, while still allowing the active
	 * event-search page to keep working when its stored posts_page ID is stale.
	 */
	public static function get_current_page_if_contains_shortcode( string $shortcode ) {
		global $post;

		$current_page = get_post( $post );
		if ( ! $current_page || $current_page->post_type !== 'page' || empty( $current_page->post_name ) ) {
			return null;
		}

		return has_shortcode( (string) $current_page->post_content, $shortcode ) ? $current_page : null;
	}

	/**
	 * Resolves the region to apply to the current request.
	 *
	 * The region in the URL takes precedence (upper-cased); otherwise the region cookie is used.
	 * Either source is ignored when it is not a usable string, and the result is returned only
	 * when it matches a configured region, compared case-insensitively.
	 *
	 * @return string The matching region as supplied by the request source, or an empty string.
	 */
	public static function get_region_parameter(): string {
		$regions = get_option( 'arlo_regions' );
		if ( ! is_array( $regions ) ) {
			return '';
		}

		$arlo_region = self::get_region_from_query();
		if ( ! empty( $arlo_region ) ) {
			$arlo_region = strtoupper( $arlo_region );
		} elseif ( ! empty( $_COOKIE['arlo-region'] ) && is_scalar( $_COOKIE['arlo-region'] ) ) {
			$arlo_region = sanitize_text_field( wp_unslash( $_COOKIE['arlo-region'] ) );
		} else {
			return '';
		}

		if ( empty( $arlo_region ) || ! \ArloTraining\Utilities::array_ikey_exists( $arlo_region, $regions ) ) {
			return '';
		}

		return $arlo_region;
	}

	/**
	 * Returns the arlo-region query value, validated as a string and percent-decoded when it came from the URL path.
	 *
	 * Request-supplied values are not guaranteed to be scalar, so anything other than
	 * a string is discarded before callers use it as a region key or cookie value.
	 *
	 * WordPress takes a query var from $_POST, then $_GET, then the rewrite capture. A value from $_POST or $_GET
	 * (?arlo-region=A%3AB) is already decoded. A rewrite capture (/region-A%3AB/) is the raw path segment, which is
	 * percent-encoded because every link the plugin builds uses rawurlencode(), so it is decoded exactly once. A
	 * region ID containing a literal "%" is therefore addressed as /region-A%2541/ or ?arlo-region=A%2541 and
	 * resolves to A%41 in both forms.
	 *
	 * @return string The region value as the visitor selected it, or an empty string when absent or not a string.
	 */
	public static function get_region_from_query(): string {
		$region = get_query_var( 'arlo-region', '' );

		if ( ! is_string( $region ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Only checks which source supplied the query var; the value is read through get_query_var() and matched against configured regions.
		$from_request_parameters = isset( $_GET['arlo-region'] ) || isset( $_POST['arlo-region'] );

		return $from_request_parameters ? $region : rawurldecode( $region );
	}

	/**
	 * Looks up a tag by its local ID.
	 *
	 * @param int|string $tag_id Local `arlo_tags.id` value.
	 * @return array{id: string, tag: string}|null The tag row, or null when there is no such tag or no live import.
	 */
	public function get_tag_by_id( $tag_id ): ?array {
		global $wpdb;

		$import_id = $this->get_importer()->get_current_import_id();
		if ( empty( $import_id ) ) {
			return null;
		}

		$prepared_sql = $wpdb->prepare( "SELECT id, tag FROM " . $wpdb->prefix . "arlo_tags WHERE id = %d AND import_id = %d", $tag_id, $import_id );

		return CacheControl::fetch_row( $prepared_sql, ARRAY_A );
	}

	/**
	 * Ensures each Arlo host page exists as a WordPress page, creating missing ones as drafts.
	 *
	 * Uses an exact slug match (not full-text search) to determine whether a page already
	 * exists, skipping creation only when a live (publish/future/draft/pending/private) page holds
	 * the intended slug. Trashed pages are ignored — WordPress appends '__trashed' to their
	 * slug when they are moved to the trash, so the original slug is always free to reuse.
	 *
	 * @since 2.2.0
	 * @since 5.1.0 Return shape changed: now returns `array{ pages: array[], added_count: int }`.
	 *              Previously returned `array{ created: int[], existing: int[] }`.
	 *
	 * @param string $page_name Optional. When non-empty, only the page whose slug matches this
	 *                          value is processed. Defaults to '' (process all pages).
	 * @return array {
	 *     @type array[] $pages       One entry per $pages item in scope. Each entry contains:
	 *                                post_id (int|null), post_status (string|null),
	 *                                post_types_key (string), is_new (bool).
	 *     @type int     $added_count Count of newly created draft pages.
	 * }
	 */
	public static function add_pages( $page_name = '' ): array {
		$result = array(
			'pages'       => array(),
			'added_count' => 0,
		);

		foreach ( self::$pages as $page ) {
			if ( ! empty( $page_name ) && $page['name'] !== $page_name ) {
				continue;
			}

			if ( empty( $page['post_types_key'] ) || ! is_string( $page['post_types_key'] ) ) {
				continue;
			}

			// Use an exact slug match to avoid false positives from full-text search.
			$existing = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
					'name'           => $page['name'],
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);

			if ( ! empty( $existing ) ) {
				$found_id     = $existing[0];
				$found_status = get_post_status( $found_id );

				// If the page vanished between get_posts() and get_post_status() (race condition),
				// treat both fields as null so assign_posts_page_defaults() skips this entry
				// rather than writing a dead post ID into settings.
				if ( false === $found_status ) {
					$found_id     = null;
					$found_status = null;
				}

				$result['pages'][] = array(
					'post_id'        => $found_id,
					'post_status'    => $found_status,
					'post_types_key' => $page['post_types_key'],
					'is_new'         => false,
				);
				continue;
			}

			$post_id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_name'    => $page['name'],
					'post_title'   => $page['title'],
					'post_content' => $page['content'],
				),
				true
			);

			if ( ! is_wp_error( $post_id ) && $post_id > 0 ) {
				$result['pages'][] = array(
					'post_id'        => $post_id,
					'post_status'    => 'draft',
					'post_types_key' => $page['post_types_key'],
					'is_new'         => true,
				);
				++$result['added_count'];
			} else {
				$result['pages'][] = array(
					'post_id'        => null,
					'post_status'    => null,
					'post_types_key' => $page['post_types_key'],
					'is_new'         => false,
				);
			}
		}

		return $result;
	}

	/**
	 * Writes posts_page settings for newly created Arlo pages.
	 *
	 * Assigns a mapping when the existing value is absent, zero, or points to a post that no
	 * longer exists or has been trashed. Only assigns when add_pages() created the page in the
	 * current run (is_new === true), preventing auto-adoption of a pre-existing page that
	 * merely shares an Arlo slug.
	 *
	 * For non-zero existing mappings, the mapped post is fetched to confirm it still exists
	 * and is not trashed. If the post is gone or trashed, a newly created replacement page
	 * is adopted. If the post is live, the mapping is left untouched regardless of status.
	 *
	 * Exits silently on any unexpected state (missing option, corrupt settings, null post IDs).
	 *
	 * Intended callers: single_activate() immediately after add_pages(), and the admin
	 * "Add draft pages" handler. Pass $result['pages'] from add_pages() directly.
	 *
	 * @since 5.1.0
	 *
	 * @param array[] $page_entries The `pages` array returned by add_pages() — one entry per page.
	 *                               Each entry: post_id (int|null), post_status (string|null),
	 *                               post_types_key (string), is_new (bool).
	 * @return void
	 */
	public static function assign_posts_page_defaults( array $page_entries ): void {
		if ( empty( $page_entries ) ) {
			return;
		}

		$settings = get_option( 'arlo_settings' );

		if ( ! is_array( $settings )
			|| ! isset( $settings['post_types'] )
			|| ! is_array( $settings['post_types'] )
		) {
			return;
		}

		$changed = false;

		foreach ( $page_entries as $page ) {
			if ( ! is_array( $page ) ) {
				continue;
			}

			$key     = $page['post_types_key'] ?? null;
			$post_id = $page['post_id'] ?? null;
			$is_new  = $page['is_new'] ?? false;

			if ( empty( $key ) || ! is_string( $key ) || empty( $post_id ) || ! is_int( $post_id ) || true !== $is_new ) {
				continue;
			}

			// Initialise a missing or null entry so the deep-key access below is safe on PHP 8.
			if ( ! is_array( $settings['post_types'][ $key ] ?? null ) ) {
				$settings['post_types'][ $key ] = array();
			}

			// If a non-zero mapping already exists, keep it — unless the mapped post has been
			// deleted or trashed, in which case a freshly created replacement should take over.
			$existing_id = absint( $settings['post_types'][ $key ]['posts_page'] ?? 0 );
			if ( $existing_id > 0 ) {
				$existing_post = get_post( $existing_id );
				if ( $existing_post && 'trash' !== $existing_post->post_status ) {
					continue; // Mapped post is live — do not overwrite.
				}
				// Mapped post is gone or trashed — allow the new page to replace it.
			}

			$settings['post_types'][ $key ]['posts_page'] = $post_id;
			$changed                                      = true;
		}

		if ( $changed ) {
			update_option( 'arlo_settings', $settings );
		}
	}

	/**
	 * Add extra parameters to the canonical URL generated by WP (default)
	 *
	 * Callback for the get_canonical_url filter. A suppressed canonical, and the canonical of content that is
	 * not an Arlo host page or entity page, is returned unchanged.
	 *
	 * @param  string|false $canonical_url The canonical URL, or an empty value when suppressed.
	 * @param  mixed        $post          Post the canonical URL belongs to.
	 * @todo Only add the segments the page's rewrite rule accepts
	 * @return string|false The canonical URL with the Arlo segments added, or the value received when it is
	 *                       suppressed or does not belong to an Arlo page.
	 */
	public function filter_canonical_url( $canonical_url, $post ) {
		// An empty or non-string canonical is intentionally suppressed, so it is left as is.
		if ( ! is_string( $canonical_url ) || '' === $canonical_url ) {
			return $canonical_url;
		}

		// Only a post can be an Arlo host page or entity page (Yoast passes any queried object).
		if ( ! $post instanceof \WP_Post ) {
			return $canonical_url;
		}

		$is_archive    = arlo_is_archive( $post );
		$post_type_key = '';
		if ( ! $is_archive ) {
			$post_type_key = self::get_post_type_key( $post->post_type );
			if ( '' === $post_type_key ) {
				// The canonical of content the plugin does not own is not modified.
				return $canonical_url;
			}
		}

		$canonical_url = untrailingslashit( $canonical_url );

		$region       = $this->get_region_parameter();
		$regionalized = false;
		if ( $is_archive ) {
			foreach ( self::get_post_types_settings() as $post_type => $config ) {
				if ( $config['posts_page'] == $post->ID && ! empty( $this::$post_types[ $post_type ]['regionalized'] ) ) {
					$regionalized = true;
				}
			}
		} elseif ( ! empty( $this::$post_types[ $post_type_key ]['regionalized'] ) ) {
			$regionalized = true;
		}

		if ( ! empty( $region ) && $regionalized ) {
			$canonical_url .= '/region-' . rawurlencode( $region );
		}
		$canonical_url = $this->append_url_filter_segments( $canonical_url );

		// Ensure that the canonical URL doesn't result in a 302
		return user_trailingslashit( $canonical_url );
	}

	/**
	 * Add extra parameters to the canonical URL generated by Yoast SEO (wpseo)
	 *
	 * Callback for the wpseo_canonical filter.
	 *
	 * @param  string|false $canonical_url The canonical URL, or an empty value when suppressed.
	 * @return string|false The canonical URL with the Arlo segments added, or the value received when it is
	 *                       suppressed or does not belong to an Arlo page.
	 */
	public function filter_yoast_canonical( $canonical_url ) {
		$post = get_queried_object();
		return $this->filter_canonical_url( $canonical_url, $post );
	}

	/**
	 * Legacy alias for `filter_canonical_url()`.
	 *
	 * The parameter names are unchanged, so callers that pass named arguments keep working.
	 *
	 * @deprecated 5.2.2 Use `filter_canonical_url()` instead.
	 *
	 * @param  string|false $canonical The canonical URL, or an empty value when suppressed.
	 * @param  mixed        $post      Post the canonical URL belongs to.
	 * @return string|false The canonical URL with the Arlo segments added, or the value received when it is
	 *                       suppressed or does not belong to an Arlo page.
	 */
	public function wp_canonical_fix( $canonical, $post ) {
		_deprecated_function( __METHOD__, '5.2.2', 'Arlo_For_Wordpress::filter_canonical_url' );
		return $this->filter_canonical_url( $canonical, $post );
	}

	/**
	 * Legacy alias for `filter_yoast_canonical()`.
	 *
	 * The parameter name is unchanged, so callers that pass a named argument keep working.
	 *
	 * @deprecated 5.2.2 Use `filter_yoast_canonical()` instead.
	 *
	 * @param  string|false $canonical The canonical URL, or an empty value when suppressed.
	 * @return string|false The canonical URL with the Arlo segments added, or the value received when it is
	 *                       suppressed or does not belong to an Arlo page.
	 */
	public function yoast_canonical_fix( $canonical ) {
		_deprecated_function( __METHOD__, '5.2.2', 'Arlo_For_Wordpress::filter_yoast_canonical' );
		return $this->filter_yoast_canonical( $canonical );
	}

	/**
	 * Appends the active Arlo filters to a canonical URL as path segments.
	 *
	 * Each value is sanitized and percent-encoded, so it cannot change the URL structure.
	 * The region segment is not added here; the caller adds it first.
	 *
	 * @param string $base_url Canonical URL without a trailing slash.
	 * @return string The URL with the filter segments appended.
	 */
	private function append_url_filter_segments( string $base_url ): string {
		$url = $base_url;

		// Filters are read from the main query as the segments the Arlo rewrite
		// rules capture (e.g. /cat-Sales/presenter-12-Jos%C3%A9-Garc%C3%ADa/).
		// A filter that is not set, or whose value has an unexpected type, adds
		// nothing.
		//
		// Values captured by a rewrite rule arrive percent-encoded (e.g.
		// Jos%C3%A9), and sanitize_text_field() would strip those raw %XX
		// sequences, mangling non-ASCII names. So each value is
		// rawurldecode()d first to get clean UTF-8, then sanitized, then
		// rawurlencode()d back into a safe path segment. This preserves the
		// readable value while ensuring no decoded character (/, ?, #, etc.)
		// can break the URL structure.
		//
		// rawurldecode() is used instead of urldecode() because these values
		// come from URL path segments, not query strings. urldecode() would
		// convert a literal '+' to a space, which is incorrect for path data.
		//
		// Values are read through Utilities::get_unslashed_query_var() so that a backslash
		// is neither removed from a path value nor doubled in a query-string
		// value. sanitize_text_field() keeps backslashes.
		//
		// is_string() guards each value because get_query_var() can return an
		// array (e.g. ?param[]=x) and rawurldecode() would throw a TypeError
		// on non-string input on PHP 8+.
		//
		// This mirrors add_canonical_urls(), which builds the same segments from
		// the query string.
		//
		// The segments must stay in the same order as the Arlo rewrite rules
		// and as public.js builds them, so the canonical URL matches the URL
		// the visitor reached.

		$category = \ArloTraining\Utilities::get_unslashed_query_var( 'arlo-category' );
		if ( ! empty( $category ) && is_string( $category ) ) {
			$url .= '/cat-' . rawurlencode( sanitize_text_field( rawurldecode( $category ) ) );
		}

		$month = \ArloTraining\Utilities::get_unslashed_query_var( 'arlo-month' );
		if ( ! empty( $month ) && is_string( $month ) ) {
			$url .= '/month-' . rawurlencode( sanitize_text_field( rawurldecode( $month ) ) );
		}

		$location = \ArloTraining\Utilities::get_unslashed_query_var( 'arlo-location' );
		if ( ! empty( $location ) && is_string( $location ) ) {
			$url .= '/location-' . rawurlencode( sanitize_text_field( rawurldecode( $location ) ) );
		}

		$venue = \ArloTraining\Utilities::get_unslashed_query_var( 'arlo-venue' );
		if ( ! empty( $venue ) && is_string( $venue ) ) {
			$url .= '/venue-' . rawurlencode( sanitize_text_field( rawurldecode( $venue ) ) );
		}

		if ( get_query_var( 'arlo-delivery' ) !== '' && is_numeric( get_query_var( 'arlo-delivery' ) ) ) {
			$url .= '/delivery-' . intval( get_query_var( 'arlo-delivery' ) );
		}

		$eventtag = \ArloTraining\Utilities::get_unslashed_query_var( 'arlo-eventtag' );
		if ( ! empty( $eventtag ) && is_string( $eventtag ) ) {
			$eventtag = rawurldecode( $eventtag );
			// A numeric value is a tag ID, which is replaced by the tag name for the URL.
			if ( is_numeric( $eventtag ) ) {
				$tag = $this->get_tag_by_id( $eventtag );
				if ( ! empty( $tag['tag'] ) ) {
					$eventtag = $tag['tag'];
				}
			}
			$url .= '/eventtag-' . rawurlencode( sanitize_text_field( $eventtag ) );
		}

		$presenter = \ArloTraining\Utilities::get_unslashed_query_var( 'arlo-presenter' );
		if ( ! empty( $presenter ) && is_string( $presenter ) ) {
			$url .= '/presenter-' . rawurlencode( sanitize_text_field( rawurldecode( $presenter ) ) );
		}

		$templatetag = \ArloTraining\Utilities::get_unslashed_query_var( 'arlo-templatetag' );
		if ( ! empty( $templatetag ) && is_string( $templatetag ) ) {
			$templatetag = rawurldecode( $templatetag );
			// A numeric value is a tag ID, which is replaced by the tag name for the URL.
			if ( is_numeric( $templatetag ) ) {
				$tag = $this->get_tag_by_id( $templatetag );
				if ( ! empty( $tag['tag'] ) ) {
					$templatetag = $tag['tag'];
				}
			}
			$url .= '/templatetag-' . rawurlencode( sanitize_text_field( $templatetag ) );
		}

		$state = \ArloTraining\Utilities::get_unslashed_query_var( 'arlo-state' );
		if ( ! empty( $state ) && is_string( $state ) ) {
			$url .= '/state-' . rawurlencode( sanitize_text_field( rawurldecode( $state ) ) );
		}

		$event_id = \ArloTraining\Utilities::get_unslashed_query_var( 'arlo-event-id' );
		if ( ! empty( $event_id ) && is_string( $event_id ) ) {
			$url .= '/event-' . rawurlencode( sanitize_text_field( rawurldecode( $event_id ) ) );
		}

		$search = \ArloTraining\Utilities::get_unslashed_query_var( 'arlo-search' );
		if ( ! empty( $search ) && is_string( $search ) ) {
			$url .= '/search/' . rawurlencode( sanitize_text_field( rawurldecode( $search ) ) );
		}

		// The page number is added last, unless the URL already carries one.
		if ( ! empty( get_query_var( 'paged' ) ) && is_numeric( get_query_var( 'paged' ) ) && strpos( $url, "/page/" ) === false ) {
			$url .= '/page/' . get_query_var( 'paged' );
		}

		return $url;
	}

	/**
	 * AJAX callback: check whether a WP page contains the expected Arlo shortcode.
	 *
	 * Privileged endpoint — no nopriv variant. Returns wp_send_json_success with
	 * the check result, or wp_send_json_error on invalid input. Indeterminate
	 * cases are success payloads (valid configured states), not errors.
	 *
	 * @since 5.1.0
	 */
	public function check_page_shortcode_callback() {
		$nonce = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'nonce' );
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, $this->plugin_slug . '-arlo-for-wordpress-script' ) ) {
			wp_die();
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$post_id     = absint( \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'post_id' ) );
		$template_id = \ArloTraining\Utilities::filter_string_polyfill( INPUT_POST, 'template_id' );

		if ( $post_id === 0 ) {
			wp_send_json_error( array( 'code' => 'invalid_post_id' ), 400 );
			return;
		}

		$templates = self::get_templates();
		if ( ! array_key_exists( $template_id, $templates ) || empty( $templates[ $template_id ]['shortcode'] ) ) {
			wp_send_json_error( array( 'code' => 'unknown_template' ), 400 );
			return;
		}

		$shortcode = $templates[ $template_id ]['shortcode'];
		$cache_key = 'arlo_sc_check_' . $template_id . '_' . $post_id;
		$cached    = get_transient( $cache_key );
		if ( $cached !== false ) {
			wp_send_json_success( $cached );
			return;
		}

		$post = get_post( $post_id );

		if ( $post === null ) {
			$data = array(
				'post_id'          => $post_id,
				'template_id'      => $template_id,
				'shortcode'        => $shortcode,
				'shortcode_exists' => null,
				'reason'           => 'post_not_found',
				'post_slug'        => null,
				'post_status'      => null,
			);
			set_transient( $cache_key, $data, 5 * MINUTE_IN_SECONDS );
			wp_send_json_success( $data );
			return;
		}

		if ( $post->post_type !== 'page' ) {
			$data = array(
				'post_id'          => $post_id,
				'template_id'      => $template_id,
				'shortcode'        => $shortcode,
				'shortcode_exists' => null,
				'reason'           => 'unsupported_post_type',
				'post_slug'        => null,
				'post_status'      => $post->post_status,
			);
			set_transient( $cache_key, $data, 5 * MINUTE_IN_SECONDS );
			wp_send_json_success( $data );
			return;
		}

		if ( $post->post_status !== 'publish' ) {
			// Compute slug for draft/future/pending pages that already have a slug set.
			$draftable_statuses = [ 'draft', 'future', 'pending' ];
			$not_pub_slug       = null;
			if ( in_array( $post->post_status, $draftable_statuses, true ) && '' !== $post->post_name ) {
				$uri = get_page_uri( $post );
				if ( is_string( $uri ) && '' !== $uri ) {
					$not_pub_slug = wp_make_link_relative( get_home_url( null, '/' . trim( $uri, '/' ) . '/' ) ) ?: null;
				}
			}
			$data = array(
				'post_id'          => $post_id,
				'template_id'      => $template_id,
				'shortcode'        => $shortcode,
				'shortcode_exists' => null,
				'reason'           => 'not_publishable',
				'post_slug'        => $not_pub_slug,
				'post_status'      => $post->post_status,
			);
			set_transient( $cache_key, $data, 5 * MINUTE_IN_SECONDS );
			wp_send_json_success( $data );
			return;
		}

		$content = $post->post_content;

		// Both publish branches (scan_unavailable and null reason) need the slug.
		// Compute once here so get_permalink() is called only once.
		$pub_permalink = get_permalink( $post_id );
		$pub_slug      = ( is_string( $pub_permalink ) && '' !== $pub_permalink )
			? ( wp_make_link_relative( $pub_permalink ) ?: null )
			: null;

		preg_match( '/^\[([^\s\]]+)/', $shortcode, $m );
		$tag   = isset( $m[1] ) ? $m[1] : '';
		$found = ( $tag !== '' ) && has_shortcode( $content, $tag );

		// When post_content is genuinely empty, the content may be managed outside
		// the core editor (for example by a page builder or other plugin). Only
		// flag this case; short-but-non-empty content (e.g. a single shortcode
		// tag) should still receive a definitive true/false result.
		if ( ! $found && trim( $content ) === '' ) {
			$data = array(
				'post_id'          => $post_id,
				'template_id'      => $template_id,
				'shortcode'        => $shortcode,
				'shortcode_exists' => null,
				'reason'           => 'scan_unavailable',
				'post_slug'        => $pub_slug,
				'post_status'      => 'publish',
			);
			set_transient( $cache_key, $data, 5 * MINUTE_IN_SECONDS );
			wp_send_json_success( $data );
			return;
		}

		$data = array(
			'post_id'          => $post_id,
			'template_id'      => $template_id,
			'shortcode'        => $shortcode,
			'shortcode_exists' => $found,
			'reason'           => null,
			'post_slug'        => $pub_slug,
			'post_status'      => 'publish',
		);
		set_transient( $cache_key, $data, 5 * MINUTE_IN_SECONDS );
		wp_send_json_success( $data );
	}

	/**
	 * Invalidate the shortcode check transient cache when a page is saved or trashed.
	 *
	 * Scoped to the save_post_page hook (WP pages only) so saves to other post
	 * types never pay the iteration cost.
	 *
	 * @since 5.1.0
	 *
	 * @param int $post_id The saved post ID.
	 */
	public function invalidate_shortcode_check_cache( $post_id ) {
		$safe_id   = absint( $post_id );
		$templates = self::get_templates();
		foreach ( $templates as $template_id => $template ) {
			if ( empty( $template['shortcode'] ) ) {
				continue;
			}
			delete_transient( 'arlo_sc_check_' . $template_id . '_' . $safe_id );
		}
	}

	/**
	 * Invalidate the shortcode check cache when a page changes status.
	 *
	 * @since 5.1.0
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Previous post status.
	 * @param WP_Post $post       The post object.
	 */
	public function invalidate_shortcode_check_cache_on_status_change( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status || ! ( $post instanceof WP_Post ) || $post->post_type !== 'page' ) {
			return;
		}

		$this->invalidate_shortcode_check_cache( $post->ID );
	}

	/**
	 * Invalidate the shortcode check cache when a page is permanently deleted.
	 *
	 * `transition_post_status` does not fire for permanent deletes, so this
	 * hook ensures the cached indicator is cleared immediately on deletion.
	 *
	 * @since 5.1.0
	 *
	 * @param int     $post_id The post ID about to be deleted.
	 * @param WP_Post $post    The post object.
	 */
	public function invalidate_shortcode_check_cache_on_delete( $post_id, $post ) {
		if ( ! ( $post instanceof WP_Post ) || $post->post_type !== 'page' ) {
			return;
		}

		$this->invalidate_shortcode_check_cache( $post_id );
	}

	/**
	 * Return the configured pacing delay between scheduler tasks, clamped to
	 * a safe range.
	 *
	 * Remarks:
	 * - Reads `arlo_settings['sleep_between_import_tasks']` and clamps it at
	 *   read time (not just at admin-settings save time) to
	 *   `Scheduler::MAX_SLEEP_BETWEEN_TASKS_SECONDS` — a small compatibility
	 *   delay, not a storm-control mechanism.
	 * - Returns `0` when the setting is absent, empty, non-numeric, or
	 *   clamps to zero (e.g. a negative saved value), which callers treat as
	 *   "no pacing delay configured."
	 *
	 * @since    5.2.0
	 *
	 * @return   int Seconds to pace between scheduler requests; `0` disables pacing.
	 */
	protected function get_pacing_sleep_seconds() {
		$settings = get_option( 'arlo_settings', [] );
		if ( ! is_array( $settings ) || empty( $settings['sleep_between_import_tasks'] ) || ! is_numeric( $settings['sleep_between_import_tasks'] ) ) {
			return 0;
		}

		return max( 0, min( (int) $settings['sleep_between_import_tasks'], Scheduler::MAX_SLEEP_BETWEEN_TASKS_SECONDS ) );
	}

	/**
	 * Pause the current request for the given number of seconds.
	 *
	 * Remarks:
	 * - Thin wrapper around PHP's `sleep()` so tests can mock the pacing
	 *   delay instead of actually waiting on it.
	 *
	 * @since    5.2.0
	 *
	 * @param    int  $seconds Number of seconds to sleep.
	 * @return   void
	 */
	protected function pace_sleep( $seconds ) {
		sleep( $seconds );
	}

	/**
	 * Fails abandoned or overlong import tasks and clears scheduler cron state.
	 *
	 * The stale-task sweep is keyed off `task_modified`, while the absolute-duration
	 * ceiling is keyed off `task_created` so a slow but still-progressing import
	 * cannot occupy the in-flight slot indefinitely.
	 *
	 * @return  void
	 */
	private function fail_stalled_or_overlong_import_tasks() {
		$scheduler      = $this->get_scheduler();
		$current_utc_ts = time();

		$in_flight_tasks      = array_merge( $scheduler->get_paused_tasks(), $scheduler->get_running_tasks() );
		$task_marked_terminal = false;

		foreach ( $in_flight_tasks as $task ) {
			$modified_ts = ! empty( $task->task_modified ) ? strtotime( $task->task_modified . ' UTC' ) : false;
			if ( $modified_ts !== false && $current_utc_ts - $modified_ts > self::IMPORT_STALLED_TIMEOUT_SECONDS ) {
				$task_data          = $this->decode_scheduler_task_data( $task->task_data_text );
				$post_switch_finish = $this->is_post_switch_finish_task_data( $task_data );

				$stalled_minutes = intval( self::IMPORT_STALLED_TIMEOUT_SECONDS / MINUTE_IN_SECONDS );
				$message         = $post_switch_finish
					? sprintf( 'Import cleanup stalled after processing completed for %d minutes', $stalled_minutes )
					: sprintf( "Import doesn't respond within %d minutes, stopped", $stalled_minutes );
				$status_text     = $post_switch_finish ? 'Stopped by the scheduler: import cleanup stalled after processing completed' : 'Stopped by the scheduler: ';

				if ( $scheduler->update_task_if_active( $task->task_id, 3, $status_text ) ) {
					if ( $post_switch_finish ) {
						update_option( 'arlo_import_cleanup_pending', $this->get_cleanup_pending_import_id( $task_data ) );
					}

					Logger::log( $message, ! empty( $task_data->import_id ) ? $task_data->import_id : 0 );
					$scheduler->clear_cron();
					$this->record_callback_timeout_for_swept_task( $task, $task_data, $post_switch_finish );
					$task_marked_terminal = true;
				}

				// Keep no-progress failures distinct from capacity-bound overlong imports.
				continue;
			}

			$created_ts = ! empty( $task->task_created ) ? strtotime( $task->task_created . ' UTC' ) : false;
			if ( $created_ts !== false && $current_utc_ts - $created_ts > self::IMPORT_MAX_DURATION_SECONDS ) {
				$task_data          = $this->decode_scheduler_task_data( $task->task_data_text );
				$post_switch_finish = $this->is_post_switch_finish_task_data( $task_data );
				// Absolute task age is a capacity limit; after live switch it means cleanup debt, not a bad catalogue.

				$max_duration_minutes = intval( self::IMPORT_MAX_DURATION_SECONDS / MINUTE_IN_SECONDS );
				$message              = $post_switch_finish
					? sprintf( 'Import processing complete; cleanup pending after exceeding maximum cleanup duration of %d minutes', $max_duration_minutes )
					: sprintf( 'Import task terminated (timed out) after %d minutes', $max_duration_minutes );
				$status               = $post_switch_finish ? 4 : 3;
				$status_text          = $post_switch_finish ? 'Import processing complete; cleanup pending' : 'Stopped by the scheduler: maximum duration exceeded';

				if ( $scheduler->update_task_if_active( $task->task_id, $status, $status_text ) ) {
					if ( $post_switch_finish ) {
						update_option( 'arlo_import_cleanup_pending', $this->get_cleanup_pending_import_id( $task_data ) );
					}

					Logger::log( $message, ! empty( $task_data->import_id ) ? $task_data->import_id : 0, null, $post_switch_finish );
					$scheduler->clear_cron();
					$this->record_callback_timeout_for_swept_task( $task, $task_data, $post_switch_finish );
					$task_marked_terminal = true;
				}
			}
		}

		if ( $task_marked_terminal ) {
			// Run once after the sweep wins at least one terminal update, and after the swept import's entry has been read; maintenance is best-effort.
			$this->run_maintenance();
		}
	}

	/**
	 * Counts a swept scheduled import toward the platform failure counter when it never received its callback.
	 *
	 * A task stopped by the stall or duration sweep while it was only waiting for the snapshot
	 * callback has failed for the same reason as one that exhausted its retries, so it must feed
	 * the failure backoff and connection-health breaker. Manual syncs and imports that were making
	 * progress are left uncounted, as in Importer::run_locked_import().
	 *
	 * @param object $task               Scheduler task row that was just marked failed.
	 * @param object $task_data          Decoded task checkpoint.
	 * @param bool   $post_switch_finish Whether the live switch had already happened.
	 * @return void
	 */
	private function record_callback_timeout_for_swept_task( $task, $task_data, bool $post_switch_finish ): void {
		if ( $post_switch_finish || ( isset( $task->task_priority ) && -1 === (int) $task->task_priority ) ) {
			return;
		}

		$waiting_for_callback = ( isset( $task_data->finished_subtask ) && 'ImportRequest' === $task_data->finished_subtask )
			|| ( isset( $task_data->current_subtask ) && 'Download' === $task_data->current_subtask );
		if ( ! $waiting_for_callback || empty( $task_data->import_id ) ) {
			return;
		}

		$import_id = (int) $task_data->import_id;
		$importer  = $this->get_importer();
		if ( ! $importer->is_awaiting_snapshot_callback( $import_id ) ) {
			return;
		}

		Logger::log( 'No snapshot callback was received before the import was stopped by the scheduler', $import_id );
		$importer->handle_platform_access_failure( new \ArloTraining\CallbackTimeoutException( 'No snapshot callback received before the import was stopped by the scheduler' ) );
	}

	/**
	 * Returns whether scheduler task data represents cleanup after a successful live switch.
	 *
	 * @param object|null $task_data Decoded scheduler task-data object.
	 * @return bool True when the task is tied to the current live import id or carries a live-switch flag.
	 */
	private function is_post_switch_finish_task_data( $task_data ): bool {
		if ( ! is_object( $task_data ) ) {
			return false;
		}

		if ( ! empty( $task_data->live_switch_done ) ) {
			return true;
		}

		if ( empty( $task_data->import_id ) ) {
			return false;
		}

		$current_live_import_id = $this->get_uncached_current_import_id();

		return (string) $task_data->import_id === (string) $current_live_import_id;
	}

	/**
	 * Returns the import id that should be marked as pending cleanup.
	 *
	 * @param object $task_data Decoded scheduler task-data object.
	 * @return string|int|null Import id from task data, or the current live import id when absent.
	 */
	private function get_cleanup_pending_import_id( $task_data ) {
		if ( ! empty( $task_data->import_id ) ) {
			return $task_data->import_id;
		}

		return $this->get_uncached_current_import_id();
	}

	/**
	 * Returns the current live import id without using the WordPress options cache.
	 *
	 * This uncached API exists because get_option('arlo_import_id') can be cached
	 * or stale during import cleanup.
	 *
	 * @return string|int|null Current live import id, or null when unset.
	 */
	private function get_uncached_current_import_id() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bypasses WP options cache; cached arlo_import_id can be stale while import cleanup is classified.
		return $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, 'arlo_import_id' ) );
	}

	/**
	 * Decodes scheduler task data for cleanup logging.
	 *
	 * @param   string|null  $task_data_text Raw JSON task data.
	 * @return  object Decoded task data object, or an empty object when absent/invalid.
	 */
	private function decode_scheduler_task_data( $task_data_text ): object {
		$task_data = json_decode( ! empty( $task_data_text ) ? $task_data_text : '{}' );

		return is_object( $task_data ) ? $task_data : (object) array();
	}

	/**
	 * Runs the next task selected by the scheduler queue.
	 *
	 * @param   string  $source Scheduler wake source for support diagnostics.
	 * @return  void
	 */
	private function run_next_scheduler_task( $source = 'cron-event' ) {
		$this->get_scheduler()->run_task( null, $source );
	}

	/**
	 * Tells whether a theme.json externalResources entry names a file.
	 *
	 * An empty entry resolves through plugins_url() to the plugin's public directory, which is not an asset.
	 *
	 * @param mixed $entry Entry from a theme's externalResources list.
	 * @return bool
	 */
	private function is_usable_external_resource( $entry ): bool {
		return is_string( $entry ) && '' !== trim( $entry );
	}
}
