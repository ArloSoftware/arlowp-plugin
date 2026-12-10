<?php

namespace ArloTraining;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * An administrator-run test of whether the scheduler's request to this site's own address gets back to the site.
 *
 * The real kick is non-blocking, so its response is never seen. The test sends a blocking request to the same URL
 * that carries a one-time token. The scheduler endpoint answers a request with a valid token by echoing it and
 * stopping, without running the scheduler, so the token coming back is proof that this site's own handler answered.
 * Anything else is reported with the HTTP status or transport error that explains it.
 *
 * Remarks:
 * - The token is the whole credential: the request carries no cookies and no nonce, so nothing belonging to the
 *   administrator reaches a server that is not this site, and redirects are not followed.
 * - The probe never touches import, task or lock state, and it does not clear a pending lost-kick marker.
 * - The token is single-use and lasts one minute, and a short throttle bounds how often the test can run.
 * - Results are plain strings for the admin script to render as text.
 */
class SchedulerSelfProbe {

	/** Request field that carries the probe token. */
	const POST_FIELD = 'arlo_probe';

	/** Transient holding the token of the probe in flight. */
	const TOKEN_TRANSIENT = 'arlo_scheduler_probe_token';

	/** Transient that spaces tests apart. */
	const THROTTLE_TRANSIENT = 'arlo_scheduler_probe_throttle';

	/** Seconds a token stays valid. */
	const TOKEN_TTL_SECONDS = 60;

	/** Minimum seconds between two tests. */
	const THROTTLE_SECONDS = 10;

	/** Seconds the blocking request may take. */
	const TIMEOUT_SECONDS = 5;

	/** Most addresses shown for one host. */
	const MAX_ADDRESSES_SHOWN = 4;

	/** Most response bytes read; the expected answer is a short token, so anything longer is not ours. */
	const MAX_RESPONSE_BYTES = 1024;

	/**
	 * Claims the right to run a test, so repeated clicks cannot pile up requests.
	 *
	 * @return bool True when the test may run now.
	 */
	public static function claim_throttle(): bool {
		if ( false !== get_transient( self::THROTTLE_TRANSIENT ) ) {
			return false;
		}

		set_transient( self::THROTTLE_TRANSIENT, time(), self::THROTTLE_SECONDS );

		return true;
	}

	/**
	 * Creates and stores the single-use token for one test.
	 *
	 * @return string 32 lowercase hex characters.
	 */
	public static function issue_token(): string {
		$token = bin2hex( random_bytes( 16 ) );
		set_transient( self::TOKEN_TRANSIENT, $token, self::TOKEN_TTL_SECONDS );

		return $token;
	}

	/**
	 * Accepts a token once.
	 *
	 * @param mixed $candidate Value received from the request; anything but the issued token is refused.
	 * @return bool True when the token is the one in flight, which is then spent.
	 */
	public static function consume_token( $candidate ): bool {
		if ( ! is_string( $candidate ) || 1 !== preg_match( '/\A[0-9a-f]{32}\z/', $candidate ) ) {
			return false;
		}

		$expected = get_transient( self::TOKEN_TRANSIENT );
		if ( ! is_string( $expected ) || ! hash_equals( $expected, $candidate ) ) {
			return false;
		}

		delete_transient( self::TOKEN_TRANSIENT );

		return true;
	}

	/**
	 * Answers a probe request received by the scheduler endpoint, then ends the request.
	 *
	 * Called before the endpoint's nonce check, because the token is the credential. A valid token is echoed back and
	 * nothing else happens; any other value is refused the way a failed nonce is, so a probe field can never be used
	 * to run the scheduler.
	 *
	 * @param mixed $candidate Value of the probe field.
	 * @return void
	 */
	public static function respond( $candidate ): void {
		if ( self::consume_token( $candidate ) ) {
			wp_send_json( array( self::POST_FIELD => $candidate ) );
		}

		wp_die( -1, 403 );
	}

	/**
	 * Runs one test and describes the outcome.
	 *
	 * @param Scheduler          $scheduler Scheduler that knows the address its own requests use.
	 * @param NetworkEnvironment $network   Reports the addresses shown with the result.
	 * @return array See `describe()`.
	 */
	public static function run( Scheduler $scheduler, NetworkEnvironment $network ): array {
		$token = self::issue_token();
		$sent  = $scheduler->send_probe_request( $token );

		// A token that was answered is already spent; one that never was must not stay usable.
		delete_transient( self::TOKEN_TRANSIENT );

		return self::describe( $sent['response'], $token, $sent['url'], $sent['elapsed_ms'], $scheduler->is_import_running(), $network );
	}

	/**
	 * Classifies the response to a probe request.
	 *
	 * Result fields: `status` ('pass' or 'fail'), `code` (reached, no_answer, http_error or other_responder),
	 * `headline`, `advice` (empty on a pass) and `details`, a list of "Label: value" lines for support.
	 *
	 * @param array|\WP_Error $response       Response from `wp_remote_post()`.
	 * @param string          $token          Token that was sent.
	 * @param string          $url            URL the request was sent to.
	 * @param int             $elapsed_ms     How long the request took.
	 * @param bool            $import_running Whether an import is running, which can make a busy server miss the timeout.
	 * @param NetworkEnvironment $network     Reports the addresses shown in the details.
	 * @return array{status:string,code:string,headline:string,advice:string,details:string[]}
	 */
	public static function describe( $response, string $token, string $url, int $elapsed_ms, bool $import_running, NetworkEnvironment $network ): array {
		$status = null;
		$error  = '';
		$echoed = false;

		if ( is_wp_error( $response ) ) {
			$error = $response->get_error_message();
		} else {
			$status  = (int) wp_remote_retrieve_response_code( $response );
			$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$echoed  = is_array( $decoded ) && isset( $decoded[ self::POST_FIELD ] ) && is_string( $decoded[ self::POST_FIELD ] ) && hash_equals( $token, $decoded[ self::POST_FIELD ] );
		}

		$details = self::build_details( $url, $status, $error, $elapsed_ms, $network );

		if ( null !== $status && $status >= 200 && $status < 300 && $echoed ) {
			return array(
				'status'   => 'pass',
				'code'     => 'reached',
				/* translators: 1: HTTP status code, 2: milliseconds. */
				'headline' => sprintf( __( 'This site can reach itself (HTTP %1$d in %2$d ms).', 'arlo-training-and-event-management-system' ), $status, $elapsed_ms ),
				'advice'   => '',
				'details'  => $details,
			);
		}

		if ( null === $status ) {
			$advice = __( 'Check that the site address points at this server and that nothing blocks requests the site sends to itself.', 'arlo-training-and-event-management-system' );
			if ( $import_running ) {
				$advice .= ' ' . __( 'An import is running, so a busy server can also cause this. Try again when it finishes.', 'arlo-training-and-event-management-system' );
			}

			return array(
				'status'   => 'fail',
				'code'     => 'no_answer',
				'headline' => __( 'The request got no answer. Import steps may be slow or stall.', 'arlo-training-and-event-management-system' ),
				'advice'   => $advice,
				'details'  => $details,
			);
		}

		if ( $status >= 200 && $status < 300 ) {
			return array(
				'status'   => 'fail',
				'code'     => 'other_responder',
				'headline' => __( 'The request was answered, but not by this site\'s scheduler. Import steps may be slow or stall.', 'arlo-training-and-event-management-system' ),
				'advice'   => self::likely_causes(),
				'details'  => $details,
			);
		}

		return array(
			'status'   => 'fail',
			'code'     => 'http_error',
			/* translators: %d: HTTP status code. */
			'headline' => sprintf( __( 'The request failed with HTTP %d. Import steps may be slow or stall.', 'arlo-training-and-event-management-system' ), $status ),
			'advice'   => self::likely_causes(),
			'details'  => $details,
		);
	}

	/**
	 * Describes, for support, where the tested URL's host points and where this web server is.
	 *
	 * The lookup uses the system resolver, which has no timeout of its own. It is made here because the administrator
	 * has asked for this test and this request already waits for a response; it is never made on an automatic path.
	 * An address is not rewritten by a hosting layer the way a displayed host name can be, so the two are useful
	 * detail beside a URL that cannot be trusted. They are not a verdict: they often differ on a healthy site behind
	 * a CDN, proxy or load balancer.
	 *
	 * @param string             $url     URL whose host is looked up.
	 * @param NetworkEnvironment $network Reports the addresses.
	 * @return array{resolves_to:string,server_addr:string} Comma-separated addresses (at most four), or `unresolved` or `unknown` when they cannot be found.
	 */
	private static function describe_addresses( string $url, NetworkEnvironment $network ): array {
		try {
			$resolves_to = implode( ',', array_slice( $network->resolve_host_ips_from_url( $url ), 0, self::MAX_ADDRESSES_SHOWN ) );
		} catch ( \InvalidArgumentException $e ) {
			$resolves_to = 'unknown';
		} catch ( NetworkLookupException $e ) {
			$resolves_to = 'unresolved';
		}

		unset( $e );

		return array(
			'resolves_to' => $resolves_to,
			'server_addr' => SchedulerKickMonitor::describe_server_address( $network ),
		);
	}

	/**
	 * Explains why another server or a firewall might have answered in this site's place.
	 *
	 * @return string
	 */
	private static function likely_causes(): string {
		return __( 'This often means the site address points at another server, which is common on cloned or staging sites, or that a firewall or security plugin is intercepting the request.', 'arlo-training-and-event-management-system' );
	}

	/**
	 * Builds the support lines that go with a result.
	 *
	 * @param string   $url        URL the request was sent to.
	 * @param int|null $status     HTTP status, or null when there was no response.
	 * @param string   $error      Transport error message when there was no response.
	 * @param int      $elapsed_ms How long the request took.
	 * @param NetworkEnvironment $network Reports the addresses.
	 * @return string[]
	 */
	private static function build_details( string $url, ?int $status, string $error, int $elapsed_ms, NetworkEnvironment $network ): array {
		$result = null !== $status
			/* translators: 1: HTTP status code, 2: milliseconds. */
			? sprintf( __( 'HTTP %1$d in %2$d ms', 'arlo-training-and-event-management-system' ), $status, $elapsed_ms )
			/* translators: 1: error message, 2: milliseconds. */
			: sprintf( __( '%1$s after %2$d ms', 'arlo-training-and-event-management-system' ), $error, $elapsed_ms );

		$addresses = self::describe_addresses( $url, $network );

		return array(
			/* translators: %s: URL. */
			sprintf( __( 'URL tested: %s', 'arlo-training-and-event-management-system' ), SchedulerKickMonitor::describe_url( $url ) ),
			/* translators: %s: result description. */
			sprintf( __( 'Result: %s', 'arlo-training-and-event-management-system' ), $result ),
			/* translators: %s: URL. */
			sprintf( __( 'Stored site address: %s', 'arlo-training-and-event-management-system' ), SchedulerKickMonitor::describe_url( (string) get_option( 'siteurl' ) ) ),
			/* translators: %s: URL. */
			sprintf( __( 'Home address: %s', 'arlo-training-and-event-management-system' ), SchedulerKickMonitor::describe_url( (string) get_option( 'home' ) ) ),
			/* translators: %s: IP addresses. */
			sprintf( __( 'Stored host resolves to: %s', 'arlo-training-and-event-management-system' ), $addresses['resolves_to'] ),
			/* translators: %s: IP address. */
			sprintf( __( 'Address of this web server: %s', 'arlo-training-and-event-management-system' ), $addresses['server_addr'] ),
			/* translators: %s: date and time in UTC. */
			sprintf( __( 'Tested at: %s', 'arlo-training-and-event-management-system' ), gmdate( 'Y-m-d H:i:s' ) . ' UTC' ),
			__( 'Note: the addresses are for support. They often differ on a working site, for example behind a CDN or load balancer.', 'arlo-training-and-event-management-system' ),
		);
	}
}
