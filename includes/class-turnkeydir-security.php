<?php
/**
 * Security helpers: client IP, rate limiting, the suspicious-request log,
 * the admin IP blocklist and response headers on directory pages.
 *
 * @link       https://turnkeydirectories.com
 * @since      2.0.0
 *
 * @package    Turnkey_Directories
 * @subpackage Turnkey_Directories/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Security class for the plugin.
 *
 * The Pro add-on calls check_rate_limit() and log_suspicious_request().
 *
 * @since 2.0.0
 */
class TURNKEYDIR_Security {

	/**
	 * Entries kept in the suspicious-request log.
	 */
	const LOG_MAX_ENTRIES = 500;

	/**
	 * Cloudflare edge ranges (https://www.cloudflare.com/ips/). Requests
	 * arriving from these addresses carry the visitor's IP in
	 * CF-Connecting-IP. Extend with the `turnkeydir_trusted_proxies` filter.
	 */
	const CLOUDFLARE_RANGES = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
		'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
		'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
		'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	);

	/**
	 * Rate-limit records already read in this request.
	 *
	 * @var array
	 */
	private static $rate_limit_cache = array();

	/**
	 * Register hooks.
	 *
	 * @since 2.1.0
	 */
	public static function init() {
		// The blocklist is enforced once the current user is known, so an
		// administrator is never locked out.
		add_action( 'init', array( __CLASS__, 'enforce_ip_blocklist' ), 1 );

		// Response headers on the directory's own pages only.
		add_action( 'template_redirect', array( __CLASS__, 'add_security_headers' ) );
	}

	/**
	 * Refuse front-end requests from blocked IP addresses.
	 *
	 * Never applied to wp-admin, the login page, WP-Cron, WP-CLI or logged-in
	 * administrators, so a mistaken block can always be undone.
	 */
	public static function enforce_ip_blocklist() {
		$blocked = get_option( 'turnkeydir_blocked_ips', array() );
		if ( empty( $blocked ) || ! is_array( $blocked ) ) {
			return;
		}
		if ( ( is_admin() && ! wp_doing_ajax() ) || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI )
			|| ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] )
			|| current_user_can( 'manage_options' ) ) {
			return;
		}

		$ip = self::get_client_ip();
		if ( $ip && in_array( $ip, $blocked, true ) ) {
			wp_die(
				esc_html__( 'Access denied. Your IP address has been blocked due to suspicious activity.', 'turnkey-directories' ),
				esc_html__( 'Access Denied', 'turnkey-directories' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Clickjacking / MIME-sniffing protection on the directory's pages.
	 *
	 * Up to 3.1.3 these were sent on every page of the site (twice) and
	 * included the obsolete X-XSS-Protection header. Filter
	 * `turnkeydir_security_headers` to change or remove them.
	 *
	 * @since 2.1.0
	 */
	public static function add_security_headers() {
		if ( headers_sent() || is_admin() || ! function_exists( 'turnkeydir_is_plugin_page' ) || ! turnkeydir_is_plugin_page() ) {
			return;
		}

		$headers = apply_filters(
			'turnkeydir_security_headers',
			array(
				'X-Frame-Options'        => 'SAMEORIGIN',
				'X-Content-Type-Options' => 'nosniff',
			)
		);
		foreach ( (array) $headers as $name => $value ) {
			if ( is_string( $name ) && '' !== (string) $value ) {
				header( $name . ': ' . $value );
			}
		}
	}

	/**
	 * The visitor's IP address.
	 *
	 * REMOTE_ADDR is used unless the request came through a reverse proxy
	 * the site can trust: a private/loopback address (load balancer,
	 * Docker, Varnish), a Cloudflare edge, or an address added with the
	 * `turnkeydir_trusted_proxies` filter. Behind such a proxy, the visitor
	 * is the first untrusted address in X-Forwarded-For (read right to
	 * left) or CF-Connecting-IP — otherwise every visitor would share the
	 * proxy's address and one busy page would rate-limit everyone.
	 *
	 * The `turnkeydir_trust_proxy_ip_headers` filter (true) keeps the old
	 * opt-in behaviour of always trusting those headers.
	 *
	 * @since 2.1.0
	 * @return string|false Validated client IP address, or false if invalid
	 */
	public static function get_client_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? filter_var( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ), FILTER_VALIDATE_IP ) : false;

		$cf_ip = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? filter_var( sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ), FILTER_VALIDATE_IP ) : false;
		$xff   = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) : '';

		if ( apply_filters( 'turnkeydir_trust_proxy_ip_headers', false ) ) {
			if ( $cf_ip ) {
				return $cf_ip;
			}
			if ( '' !== $xff ) {
				$first = filter_var( trim( strtok( $xff, ',' ) ), FILTER_VALIDATE_IP );
				if ( $first ) {
					return $first;
				}
			}
			return $remote;
		}

		if ( ! $remote || ! self::is_trusted_proxy( $remote ) ) {
			return $remote;
		}

		if ( $cf_ip && self::ip_in_ranges( $remote, self::CLOUDFLARE_RANGES ) ) {
			return $cf_ip;
		}

		if ( '' !== $xff ) {
			foreach ( array_reverse( explode( ',', $xff ) ) as $hop ) {
				$hop = filter_var( trim( $hop ), FILTER_VALIDATE_IP );
				if ( ! $hop ) {
					break;
				}
				if ( ! self::is_trusted_proxy( $hop ) ) {
					return $hop;
				}
			}
		}

		if ( isset( $_SERVER['HTTP_X_REAL_IP'] ) ) {
			$real = filter_var( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ) ), FILTER_VALIDATE_IP );
			if ( $real ) {
				return $real;
			}
		}

		return $remote;
	}

	/**
	 * Whether an address is a proxy in front of the site (private, loopback
	 * or reserved range, Cloudflare, or listed via `turnkeydir_trusted_proxies`).
	 *
	 * @param string $ip IP address.
	 * @return bool
	 */
	public static function is_trusted_proxy( $ip ) {
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return true;
		}
		$ranges = array_merge( self::CLOUDFLARE_RANGES, (array) apply_filters( 'turnkeydir_trusted_proxies', array() ) );
		return self::ip_in_ranges( $ip, $ranges );
	}

	/**
	 * Whether an IP is inside any of the given addresses / CIDR ranges.
	 *
	 * @param string   $ip     IP address.
	 * @param string[] $ranges Addresses or CIDR ranges (IPv4 or IPv6).
	 * @return bool
	 */
	private static function ip_in_ranges( $ip, $ranges ) {
		$ip_bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false.
		if ( false === $ip_bin ) {
			return false;
		}
		foreach ( $ranges as $range ) {
			$parts  = explode( '/', (string) $range, 2 );
			$subnet = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false.
			if ( false === $subnet || strlen( $subnet ) !== strlen( $ip_bin ) ) {
				continue;
			}
			$bits = isset( $parts[1] ) ? (int) $parts[1] : strlen( $ip_bin ) * 8;
			$full = intdiv( $bits, 8 );
			if ( substr( $ip_bin, 0, $full ) !== substr( $subnet, 0, $full ) ) {
				continue;
			}
			$rest = $bits % 8;
			if ( 0 === $rest ) {
				return true;
			}
			$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
			if ( ( ord( $ip_bin[ $full ] ) & $mask ) === ( ord( $subnet[ $full ] ) & $mask ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Why an address can't be blocked ('' when it can).
	 *
	 * Blocking your own address, the server's, or a proxy's (which every
	 * visitor shares) would lock out the site.
	 *
	 * @param string $ip IP address.
	 * @return string
	 */
	public static function block_ip_error( $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return __( 'Invalid IP address format.', 'turnkey-directories' );
		}
		if ( self::get_client_ip() === $ip ) {
			return __( 'That is your own IP address.', 'turnkey-directories' );
		}
		$server = isset( $_SERVER['SERVER_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : '';
		if ( $server === $ip ) {
			return __( "That is this server's IP address.", 'turnkey-directories' );
		}
		if ( self::is_trusted_proxy( $ip ) ) {
			return __( 'That is a private, reserved or proxy address shared by many visitors.', 'turnkey-directories' );
		}
		$blocked = get_option( 'turnkeydir_blocked_ips', array() );
		if ( is_array( $blocked ) && in_array( $ip, $blocked, true ) ) {
			return __( 'That IP address is already blocked.', 'turnkey-directories' );
		}
		return '';
	}

	/**
	 * Add an IP to the blocklist.
	 *
	 * @since 2.1.0
	 * @param string $ip     IP address to block.
	 * @param string $reason Reason for blocking.
	 * @return bool Success status
	 */
	public static function block_ip( $ip, $reason = '' ) {
		if ( '' !== self::block_ip_error( $ip ) ) {
			return false;
		}

		$blocked   = (array) get_option( 'turnkeydir_blocked_ips', array() );
		$blocked[] = $ip;
		update_option( 'turnkeydir_blocked_ips', array_values( array_unique( $blocked ) ) );

		$block_log   = (array) get_option( 'turnkeydir_ip_block_log', array() );
		$block_log[] = array(
			'ip'     => $ip,
			'time'   => current_time( 'mysql' ),
			'reason' => self::truncate( $reason, 255 ),
		);
		update_option( 'turnkeydir_ip_block_log', array_slice( $block_log, -self::LOG_MAX_ENTRIES ), false );

		return true;
	}

	/**
	 * Record a suspicious request (kept to the latest 500, not autoloaded).
	 *
	 * @since 2.1.0
	 * @param string $type Type of suspicious activity.
	 * @param array  $data Additional data about the request.
	 */
	public static function log_suspicious_request( $type, $data = array() ) {
		$log_data = array(
			'time'        => current_time( 'mysql' ),
			'ip'          => self::get_client_ip(),
			'type'        => self::truncate( $type, 64 ),
			'user_id'     => get_current_user_id(),
			'request_uri' => self::truncate( turnkeydir_request_uri(), 500 ),
			'user_agent'  => isset( $_SERVER['HTTP_USER_AGENT'] ) ? self::truncate( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 255 ) : '',
			'data'        => self::truncate_data( $data ),
		);

		$log   = get_option( 'turnkeydir_security_log', array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = $log_data;

		update_option( 'turnkeydir_security_log', array_slice( $log, -self::LOG_MAX_ENTRIES ), false );
	}

	/**
	 * Verify if the current user has admin access.
	 *
	 * @since  2.0.0
	 * @param  string $capability The capability to check (default: manage_options).
	 * @return bool
	 */
	public static function user_can_access( $capability = 'manage_options' ) {
		return current_user_can( $capability );
	}

	/**
	 * Fixed-window rate limit per visitor IP and key.
	 *
	 * Allows $max_count calls per $time_period seconds. The breach is logged
	 * once per window (up to 3.1.3 every refused call rewrote the whole
	 * security log, and every call pushed the window back).
	 *
	 * @since  2.0.0
	 * @param  string  $key         A unique key for this rate limit.
	 * @param  integer $max_count   Maximum number of calls allowed.
	 * @param  integer $time_period Time period in seconds.
	 * @return boolean True if within rate limit, false if exceeded.
	 */
	public static function check_rate_limit( $key = '', $max_count = 50, $time_period = 3600 ) {
		$time_period = max( 1, (int) $time_period );
		$cache_key   = 'turnkeydir_rl_' . md5( self::get_client_ip() . '|' . $key );
		$now         = time();

		$record = isset( self::$rate_limit_cache[ $cache_key ] ) ? self::$rate_limit_cache[ $cache_key ] : get_transient( $cache_key );
		if ( ! is_array( $record ) || ! isset( $record['count'], $record['start'] ) || $now - (int) $record['start'] >= $time_period ) {
			$record = array( 'count' => 0, 'start' => $now, 'logged' => false );
		}
		$ttl = max( 1, $time_period - ( $now - (int) $record['start'] ) );

		if ( $record['count'] >= $max_count ) {
			if ( empty( $record['logged'] ) ) {
				self::log_suspicious_request(
					'rate_limit_exceeded',
					array(
						'limit_key' => $key,
						'max_count' => $max_count,
					)
				);
				$record['logged'] = true;
				set_transient( $cache_key, $record, $ttl );
			}
			self::$rate_limit_cache[ $cache_key ] = $record;
			return false;
		}

		++$record['count'];
		set_transient( $cache_key, $record, $ttl );
		self::$rate_limit_cache[ $cache_key ] = $record;
		return true;
	}

	/**
	 * Shorten a string for storage.
	 *
	 * @param mixed $value  Value.
	 * @param int   $length Max characters.
	 * @return string
	 */
	private static function truncate( $value, $length ) {
		$value = (string) $value;
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $length ) : substr( $value, 0, $length );
	}

	/**
	 * Bound the extra log data (20 keys, 255 characters per value).
	 *
	 * @param mixed $data Data.
	 * @return array
	 */
	private static function truncate_data( $data ) {
		$out = array();
		foreach ( array_slice( (array) $data, 0, 20, true ) as $k => $v ) {
			$out[ self::truncate( $k, 64 ) ] = is_scalar( $v ) || null === $v ? self::truncate( $v, 255 ) : self::truncate( wp_json_encode( $v ), 255 );
		}
		return $out;
	}
}
