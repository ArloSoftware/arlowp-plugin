<?php

namespace ArloTraining;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Reports where this site's web server sits on the network.
 *
 * It answers two questions: which IP addresses a host name resolves to, and which address the web server reports for
 * itself. An IP address is not rewritten the way a displayed host name can be, which makes the two useful support
 * detail when a displayed name cannot be trusted.
 *
 * Remarks:
 * - The two addresses are facts to read, not a test. They differ on many healthy sites, for example behind a CDN,
 *   proxy or load balancer, where a host name resolves to the front end and the web server reports its own internal
 *   address. A difference alone is not evidence of a problem, and nothing here compares them or decides anything.
 * - Every failure is an exception. A host name that does not resolve, or a server that does not report an address,
 *   is a `NetworkLookupException`; a caller's bad input is an `\InvalidArgumentException`.
 * - Host lookups use the system resolver, which has no timeout of its own, so call them only where a wait is
 *   acceptable: not on the path that sends a request, and not on the scheduler's recovery or polling paths. The
 *   server's own address (`get_server_ip()`) needs no lookup and can be read anywhere.
 * - Only IPv4 addresses are looked up: `gethostbynamel()` is the bounded system call, and the answer is for support
 *   detail rather than routing. An IPv6 literal is accepted and returned as it is.
 * - An instance is a service of the plugin (`Arlo_For_Wordpress::get_network_environment()`), passed to the code that
 *   needs it. `lookup_host()` is the only method that reaches the system resolver.
 */
class NetworkEnvironment {

	/**
	 * Resolves a host name to its IP addresses.
	 *
	 * @param string $host A bare host name or an IP address, without scheme, port, path or brackets.
	 * @return string[] One or more distinct, valid IP addresses.
	 * @throws \InvalidArgumentException When the host is empty or is not a valid host name or IP address.
	 * @throws NetworkLookupException    When the host does not resolve to any address.
	 */
	public function resolve_host_ips( string $host ): array {
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}

		if ( false === filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) ) {
			throw new \InvalidArgumentException( 'The host must be a valid host name or IP address.' );
		}

		$addresses = $this->lookup_host( $host );

		$valid = array_values(
			array_unique(
				array_filter(
					is_array( $addresses ) ? $addresses : array(),
					static fn ( $address ): bool => is_string( $address ) && false !== filter_var( $address, FILTER_VALIDATE_IP )
				)
			)
		);

		if ( array() === $valid ) {
			throw new NetworkLookupException( 'The host did not resolve to an address.' );
		}

		return $valid;
	}

	/**
	 * Resolves the host of a URL to its IP addresses.
	 *
	 * @param string $url A URL with a host.
	 * @return string[] One or more distinct, valid IP addresses.
	 * @throws \InvalidArgumentException When the URL has no host.
	 * @throws NetworkLookupException    When the host does not resolve to any address.
	 */
	public function resolve_host_ips_from_url( string $url ): array {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			throw new \InvalidArgumentException( 'The URL has no host.' );
		}

		// An IPv6 host is written in brackets in a URL, but not anywhere else.
		return $this->resolve_host_ips( trim( $host, '[]' ) );
	}

	/**
	 * Returns the address the web server reports for this request.
	 *
	 * Behind a proxy or load balancer this is the address of the machine running PHP, which is what a clone's stored
	 * address is compared with.
	 *
	 * @return string A valid IP address.
	 * @throws NetworkLookupException When the server reports no address, or one that is not valid.
	 */
	public function get_server_ip(): string {
		$address = ( isset( $_SERVER['SERVER_ADDR'] ) && is_string( $_SERVER['SERVER_ADDR'] ) ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : '';

		if ( false === filter_var( $address, FILTER_VALIDATE_IP ) ) {
			throw new NetworkLookupException( 'The web server does not report a valid address.' );
		}

		return $address;
	}

	/**
	 * Asks the system resolver for the IPv4 addresses of a validated host name.
	 *
	 * This is the one place that touches DNS, so a different resolver can be substituted by overriding it.
	 *
	 * @param string $host A validated host name.
	 * @return string[]|false The addresses, or false when the host does not resolve.
	 */
	protected function lookup_host( string $host ) {
		return gethostbynamel( $host );
	}
}
