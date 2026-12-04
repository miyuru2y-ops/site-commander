<?php
/**
 * One-click connect: a small OAuth 2.1 authorization server for MCP clients (Claude,
 * ChatGPT, Cursor, VS Code …). The user pastes only the server URL into their AI app; the
 * app registers itself, sends the user to a WordPress approval screen, and receives an
 * ordinary Site Commander key as its access token. No key is copied by hand, and the
 * connection appears (and can be limited or removed) under AI connections like any other.
 *
 * Implements: RFC 9728 protected-resource metadata, RFC 8414 server metadata, RFC 7591
 * dynamic client registration, authorization code + PKCE (S256 only), refresh tokens.
 *
 * @package SiteCommander
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SC_OAuth {

	const CLIENTS = 'sc_oauth_clients';
	const REFRESH = 'sc_oauth_refresh';
	const ACTION  = 'sc_oauth_authorize';
	const TRACE   = 'sc_oauth_trace';

	/** Keep the last 40 sign-in events (no secrets) so a failed connection can be diagnosed. */
	public static function trace( $event, $detail = '' ) {
		$t = get_option( self::TRACE, array() );
		$t = is_array( $t ) ? $t : array();
		array_unshift(
			$t,
			array(
				'time'   => current_time( 'mysql' ),
				'event'  => $event,
				'detail' => mb_substr( (string) $detail, 0, 300 ),
				'ip'     => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
				'agent'  => isset( $_SERVER['HTTP_USER_AGENT'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 80 ) : '',
			)
		);
		update_option( self::TRACE, array_slice( $t, 0, 40 ), false );
	}

	public static function register_tools() {
		SC_Tools::add( 'get_connection_log', array(
			'group'       => 'site',
			'description' => 'Recent one-click (OAuth) connection events: metadata requests, app registrations, approvals, tokens and the reason for any failure. Use it to diagnose an AI app that cannot connect.',
			'callback'    => function () {
				$t = get_option( SC_OAuth::TRACE, array() );
				return $t ? $t : array( 'note' => 'No connection attempts recorded yet.' );
			},
		) );
	}

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'parse_request', array( __CLASS__, 'well_known' ), 0 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'challenge' ), 10, 3 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'authorize' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'login_first' ) );
	}

	/* --------------------------------------------------------------- URLs */

	/**
	 * The issuer lives under the REST API path, so apps can find its metadata at
	 * <issuer>/.well-known/openid-configuration inside /wp-json/. Many hosts' bot filters
	 * block /.well-known/ on the site root for non-browser clients; /wp-json/ gets through.
	 */
	public static function issuer() {
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return untrailingslashit( home_url() ); // Plain permalinks: REST URLs carry a query string.
		}
		return untrailingslashit( rest_url( SC_MCP_Server::NS ) );
	}

	public static function mcp_url() {
		return rest_url( SC_MCP_Server::NS . '/mcp' );
	}

	private static function rest( $path ) {
		return rest_url( SC_MCP_Server::NS . '/oauth/' . $path );
	}

	public static function authorize_url() {
		return admin_url( 'admin-post.php?action=' . self::ACTION );
	}

	public static function resource_metadata() {
		return array(
			'resource'                 => self::mcp_url(),
			'authorization_servers'    => array( self::issuer() ),
			'bearer_methods_supported' => array( 'header' ),
			'scopes_supported'         => array( 'read', 'write' ),
			'resource_name'            => get_bloginfo( 'name' ),
		);
	}

	public static function server_metadata() {
		return array(
			'issuer'                                => self::issuer(),
			'authorization_endpoint'                => self::authorize_url(),
			'token_endpoint'                        => self::rest( 'token' ),
			'registration_endpoint'                 => self::rest( 'register' ),
			'response_types_supported'              => array( 'code' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none', 'client_secret_post', 'client_secret_basic' ),
			'scopes_supported'                      => array( 'read', 'write' ),
			'client_id_metadata_document_supported' => true,
		);
	}

	/**
	 * Look up a client: one that registered here, or (Client ID Metadata Document, used by
	 * Claude and newer MCP apps) an https client_id that points to the app's own JSON
	 * description. The document is fetched with WordPress's safe HTTP API and cached.
	 */
	public static function client( $client_id ) {
		$client_id = (string) $client_id;
		$clients   = self::clients();
		if ( isset( $clients[ $client_id ] ) ) {
			return $clients[ $client_id ];
		}
		$u = wp_parse_url( $client_id );
		if ( ! $u || 'https' !== ( isset( $u['scheme'] ) ? $u['scheme'] : '' ) || empty( $u['host'] ) || empty( $u['path'] ) || '/' === $u['path'] || isset( $u['fragment'] ) || isset( $u['user'] ) ) {
			return null;
		}
		$cache = 'sc_oauth_cimd_' . md5( $client_id );
		$doc   = get_transient( $cache );
		if ( ! is_array( $doc ) ) {
			$res = wp_safe_remote_get( $client_id, array( 'timeout' => 8, 'redirection' => 0, 'limit_response_size' => 65536, 'headers' => array( 'Accept' => 'application/json' ) ) );
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				self::trace( 'client document unreadable', $client_id . ' → ' . ( is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $res ) ) );
				return null;
			}
			$doc = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( ! is_array( $doc ) || ! isset( $doc['client_id'] ) || $doc['client_id'] !== $client_id || empty( $doc['redirect_uris'] ) || ! is_array( $doc['redirect_uris'] ) ) {
				self::trace( 'client document invalid', $client_id );
				return null;
			}
			set_transient( $cache, $doc, HOUR_IN_SECONDS );
		}
		$uris = array_values( array_filter( $doc['redirect_uris'], array( __CLASS__, 'valid_redirect' ) ) );
		if ( ! $uris ) {
			return null;
		}
		$name = isset( $doc['client_name'] ) ? mb_substr( sanitize_text_field( (string) $doc['client_name'] ), 0, 60 ) : '';
		return array( 'name' => '' !== $name ? $name : $u['host'], 'redirect_uris' => $uris, 'created' => '', 'used' => true, 'cimd' => true );
	}

	/* ------------------------------------------------------- Discovery */

	/** Serve /.well-known/oauth-* from WordPress itself (no files or rewrite rules needed). */
	public static function well_known() {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		$base = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		$base = untrailingslashit( $base );
		$tail = '' === $base ? $path : ( 0 === strpos( $path, $base . '/' ) ? substr( $path, strlen( $base ) ) : $path );
		if ( in_array( untrailingslashit( $tail ), array( '/authorize', '/token', '/register' ), true ) && SC_Plugin::setting( 'enabled' ) ) {
			self::fallback( untrailingslashit( $tail ) );
		}
		if ( 0 !== strpos( $path, '/.well-known/' ) && ( '' === $base || 0 !== strpos( $path, $base . '/.well-known/' ) ) ) {
			return;
		}
		$rest = substr( $path, strpos( $path, '/.well-known/' ) + 13 );
		self::trace( 'metadata', '/.well-known/' . $rest );
		if ( 0 === strpos( $rest, 'oauth-protected-resource' ) ) {
			$data = self::resource_metadata();
		} elseif ( 0 === strpos( $rest, 'oauth-authorization-server' ) || 0 === strpos( $rest, 'openid-configuration' ) ) {
			$data = self::server_metadata();
		} else {
			return;
		}
		if ( ! SC_Plugin::setting( 'enabled' ) ) {
			status_header( 404 );
			exit;
		}
		nocache_headers();
		header( 'Access-Control-Allow-Origin: *' );
		wp_send_json( $data, 200 );
	}

	/**
	 * Older MCP clients that cannot read the metadata use /authorize, /token and /register
	 * on the site's root. Answer them too.
	 */
	private static function fallback( $which ) {
		self::trace( 'fallback', $which );
		if ( '/authorize' === $which ) {
			$q = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			wp_safe_redirect( self::authorize_url() . ( '' !== $q ? '&' . $q : '' ) );
			exit;
		}
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return;
		}
		$req = new WP_REST_Request( 'POST', '/' . SC_MCP_Server::NS . '/oauth' . $which );
		$req->set_headers( array( 'content-type' => isset( $_SERVER['CONTENT_TYPE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['CONTENT_TYPE'] ) ) : '', 'authorization' => isset( $_SERVER['HTTP_AUTHORIZATION'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] ) ) : '' ) );
		$req->set_body( file_get_contents( 'php://input' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$req->set_body_params( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$res = '/token' === $which ? self::token( $req ) : self::register( $req );
		nocache_headers();
		status_header( $res->get_status() );
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( $res->get_data() );
		exit;
	}

	/** A 401 from the MCP endpoint tells the client where to log in. */
	public static function challenge( $response, $server, $request ) {
		if ( $response instanceof WP_REST_Response && 401 === $response->get_status() && preg_match( '#/mcp$#', $request->get_route() ) ) {
			$response->header( 'WWW-Authenticate', 'Bearer resource_metadata="' . self::rest( 'resource' ) . '"' );
			// Some apps (ChatGPT/Codex) probe the optional GET stream without their token over and over; log POSTs only.
			if ( 'GET' !== $request->get_method() ) {
				self::trace( 'mcp 401', $request->get_method() . ' without a valid key' );
			}
		}
		return $response;
	}

	public static function routes() {
		$ns = SC_MCP_Server::NS;
		register_rest_route( $ns, '/oauth/resource', array( 'methods' => 'GET', 'callback' => function () { SC_OAuth::trace( 'metadata', 'oauth/resource' ); return SC_OAuth::resource_metadata(); }, 'permission_callback' => '__return_true' ) );
		foreach ( array( 'openid-configuration', 'oauth-authorization-server' ) as $doc ) {
			register_rest_route( $ns, '/\.well-known/' . $doc, array( 'methods' => 'GET', 'callback' => function () use ( $doc ) { SC_OAuth::trace( 'metadata', 'issuer/.well-known/' . $doc ); return SC_OAuth::server_metadata(); }, 'permission_callback' => '__return_true' ) );
		}
		register_rest_route( $ns, '/oauth/metadata', array( 'methods' => 'GET', 'callback' => function () { return SC_OAuth::server_metadata(); }, 'permission_callback' => '__return_true' ) );
		register_rest_route( $ns, '/oauth/register', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'register' ), 'permission_callback' => '__return_true' ) );
		register_rest_route( $ns, '/oauth/token', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'token' ), 'permission_callback' => '__return_true' ) );
	}

	private static function error( $code, $desc, $status = 400 ) {
		self::trace( 'error ' . $code, $desc );
		$r = new WP_REST_Response( array( 'error' => $code, 'error_description' => $desc ), $status );
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	/* --------------------------------------------- Client registration */

	/** https anywhere, or http only on this computer (desktop apps and CLIs). Custom app schemes are allowed too. */
	public static function valid_redirect( $uri ) {
		$p = wp_parse_url( (string) $uri );
		if ( ! $p || empty( $p['scheme'] ) || isset( $p['fragment'] ) ) {
			return false;
		}
		$s = strtolower( $p['scheme'] );
		if ( 'https' === $s ) {
			return ! empty( $p['host'] );
		}
		if ( 'http' === $s ) {
			return isset( $p['host'] ) && in_array( strtolower( $p['host'] ), array( 'localhost', '127.0.0.1', '[::1]', '::1' ), true );
		}
		return (bool) preg_match( '/^[a-z][a-z0-9+.\-]*$/', $s ) && ! in_array( $s, array( 'javascript', 'data', 'file', 'vbscript' ), true );
	}

	/** Exact match, or for loopback addresses (Claude Code, CLIs) the same URL on any port (RFC 8252). */
	public static function redirect_allowed( $uri, array $registered ) {
		if ( in_array( $uri, $registered, true ) ) {
			return true;
		}
		$u = wp_parse_url( $uri );
		if ( ! $u || 'http' !== ( isset( $u['scheme'] ) ? $u['scheme'] : '' ) || ! in_array( isset( $u['host'] ) ? $u['host'] : '', array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
			return false;
		}
		$strip = function ( $p ) {
			return $p['scheme'] . '://' . $p['host'] . ( isset( $p['path'] ) ? $p['path'] : '' ) . ( isset( $p['query'] ) ? '?' . $p['query'] : '' );
		};
		foreach ( $registered as $r ) {
			$p = wp_parse_url( $r );
			if ( $p && isset( $p['scheme'], $p['host'] ) && $strip( $p ) === $strip( $u ) ) {
				return true;
			}
		}
		return false;
	}

	public static function clients() {
		$c = get_option( self::CLIENTS, array() );
		return is_array( $c ) ? $c : array();
	}

	public static function register( WP_REST_Request $request ) {
		if ( ! SC_Plugin::setting( 'enabled' ) ) {
			return self::error( 'temporarily_unavailable', 'Connections are switched off on this site.', 503 );
		}
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : $request->get_body_params();
		$uris = isset( $body['redirect_uris'] ) ? array_values( array_filter( (array) $body['redirect_uris'], 'is_string' ) ) : array();
		if ( ! $uris || count( $uris ) > 10 ) {
			return self::error( 'invalid_redirect_uri', 'Pass one or more redirect_uris.' );
		}
		foreach ( $uris as $u ) {
			if ( ! self::valid_redirect( $u ) ) {
				return self::error( 'invalid_redirect_uri', 'Redirect URIs must use https (or http on localhost).' );
			}
		}
		$clients = self::clients();
		if ( count( $clients ) >= 200 ) { // Drop the oldest clients that never connected.
			uasort( $clients, function ( $a, $b ) { return strcmp( $a['created'], $b['created'] ); } );
			foreach ( $clients as $id => $c ) {
				if ( empty( $c['used'] ) ) {
					unset( $clients[ $id ] );
					break;
				}
			}
		}
		$id             = 'scc_' . bin2hex( random_bytes( 12 ) );
		$name           = isset( $body['client_name'] ) ? mb_substr( sanitize_text_field( (string) $body['client_name'] ), 0, 60 ) : '';
		$clients[ $id ] = array(
			'name'          => '' !== $name ? $name : 'AI app',
			'redirect_uris' => $uris,
			'created'       => gmdate( 'c' ),
			'used'          => false,
		);
		update_option( self::CLIENTS, $clients, false );
		self::trace( 'registered', $clients[ $id ]['name'] . ' → ' . implode( ', ', $uris ) );
		$r = new WP_REST_Response(
			array(
				'client_id'                  => $id,
				'client_id_issued_at'        => time(),
				'client_name'                => $clients[ $id ]['name'],
				'redirect_uris'              => $uris,
				'grant_types'                => array( 'authorization_code', 'refresh_token' ),
				'response_types'             => array( 'code' ),
				'token_endpoint_auth_method' => 'none',
			),
			201
		);
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}

	/* ------------------------------------------------- Approval screen */

	public static function login_first() {
		$back = add_query_arg( self::params(), self::authorize_url() );
		wp_safe_redirect( wp_login_url( $back ) );
		exit;
	}

	private static function params() {
		$keys = array( 'response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state', 'scope', 'resource' );
		$out  = array();
		foreach ( $keys as $k ) {
			// phpcs:ignore WordPress.Security.NonceVerification -- OAuth parameters; the approval itself is nonce-checked.
			$src = isset( $_POST[ $k ] ) ? $_POST[ $k ] : ( isset( $_GET[ $k ] ) ? $_GET[ $k ] : null );
			if ( is_string( $src ) ) {
				$out[ $k ] = 'redirect_uri' === $k || 'resource' === $k ? esc_url_raw( wp_unslash( $src ) ) : sanitize_text_field( wp_unslash( $src ) );
			}
		}
		return $out;
	}

	private static function back( $redirect, array $args ) {
		self::trace( 'sent back to app', isset( $args['error'] ) ? 'error ' . $args['error'] : 'approved, code issued' );
		wp_redirect( add_query_arg( array_map( 'rawurlencode', $args ), $redirect ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The AI app's registered redirect URI.
		exit;
	}

	private static function page( $title, $html ) {
		nocache_headers();
		header( 'X-Frame-Options: DENY' );
		?><!DOCTYPE html>
<html <?php language_attributes(); ?>><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title><?php echo esc_html( $title ); ?></title>
<style>body{margin:0;background:#f0f0f1;font:15px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#1d2327}.box{max-width:460px;margin:8vh auto;background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:28px 30px;box-shadow:0 2px 12px rgba(0,0,0,.05)}h1{font-size:21px;margin:0 0 6px}.muted{color:#646970;font-size:13px}.opt{display:block;border:1px solid #dcdcde;border-radius:8px;padding:10px 12px;margin:8px 0;cursor:pointer}.opt input{margin-right:8px}.btns{display:flex;gap:10px;margin-top:20px}.btn{flex:1;padding:10px;border-radius:8px;border:1px solid #2271b1;background:#2271b1;color:#fff;font-size:15px;cursor:pointer}.btn.no{background:#fff;color:#2271b1}code{background:#f6f7f7;padding:1px 5px;border-radius:4px}ul{padding-left:20px;margin:8px 0}</style>
</head><body><div class="box"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- Built from escaped parts below. ?></div></body></html>
		<?php
		exit;
	}

	private static function fail_page( $msg ) {
		self::trace( 'approval page refused', $msg );
		self::page( 'Cannot connect', '<h1>Cannot connect</h1><p>' . esc_html( $msg ) . '</p><p class="muted">Go back to your AI app and try adding the connection again.</p>' );
	}

	public static function authorize() {
		$p      = self::params();
		$client = isset( $p['client_id'] ) ? self::client( $p['client_id'] ) : null;
		if ( ! SC_Plugin::setting( 'enabled' ) ) {
			self::fail_page( 'Connections are switched off on this site.' );
		}
		if ( ! $client ) {
			self::fail_page( 'This AI app is not registered with the site (unknown client_id).' );
		}
		$redirect = isset( $p['redirect_uri'] ) ? $p['redirect_uri'] : ( 1 === count( $client['redirect_uris'] ) ? $client['redirect_uris'][0] : '' );
		if ( ! self::redirect_allowed( $redirect, $client['redirect_uris'] ) ) {
			self::fail_page( 'The return address does not match the one the app registered.' );
		}
		$state = isset( $p['state'] ) ? array( 'state' => $p['state'] ) : array();
		if ( ! isset( $p['response_type'] ) || 'code' !== $p['response_type'] ) {
			self::back( $redirect, array( 'error' => 'unsupported_response_type' ) + $state );
		}
		if ( empty( $p['code_challenge'] ) || ( isset( $p['code_challenge_method'] ) && 'S256' !== $p['code_challenge_method'] ) ) {
			self::back( $redirect, array( 'error' => 'invalid_request', 'error_description' => 'PKCE with S256 is required.' ) + $state );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			self::fail_page( 'Only an administrator of this site can connect an AI. Log in with an administrator account and try again.' );
		}

		$host = wp_parse_url( $redirect, PHP_URL_HOST );
		$host = $host ? $host : wp_parse_url( $redirect, PHP_URL_SCHEME );

		if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			check_admin_referer( 'sc_oauth_' . $p['client_id'] );
			if ( empty( $_POST['approve'] ) ) {
				self::back( $redirect, array( 'error' => 'access_denied', 'iss' => self::issuer() ) + $state );
			}
			// @pro-start
			if ( ! SC_License::can_add_key() ) {
				self::fail_page( 'The Free plan includes 1 AI connection. Disconnect the other one or upgrade, then try again.' );
			}
			// @pro-end
			$code = bin2hex( random_bytes( 24 ) );
			set_transient(
				'sc_oauth_code_' . hash( 'sha256', $code ),
				array(
					'client_id' => $p['client_id'],
					'redirect'  => $redirect,
					'challenge' => $p['code_challenge'],
					'read_only' => 'read' === ( isset( $_POST['access'] ) ? sanitize_key( $_POST['access'] ) : '' ),
					'user'      => get_current_user_id(),
				),
				10 * MINUTE_IN_SECONDS
			);
			self::back( $redirect, array( 'code' => $code, 'iss' => self::issuer() ) + $state );
		}

		self::trace( 'approval page shown', $client['name'] );
		$hidden = '';
		foreach ( $p as $k => $v ) {
			$hidden .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		$read_only = isset( $p['scope'] ) && false === strpos( $p['scope'], 'write' ) && false !== strpos( $p['scope'], 'read' );
		$site      = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$html      = '<h1>Connect ' . esc_html( $client['name'] ) . ' to ' . esc_html( $site ) . '?</h1>'
			. '<p class="muted">' . ( ! empty( $client['cimd'] ) ? 'App verified by <code>' . esc_html( (string) wp_parse_url( $p['client_id'], PHP_URL_HOST ) ) . '</code>. ' : '' ) . 'Returns to <code>' . esc_html( (string) $host ) . '</code>. Only approve if you just started this from your AI app.</p>'
			. '<form method="post" action="' . esc_url( self::authorize_url() ) . '">' . $hidden . wp_nonce_field( 'sc_oauth_' . $p['client_id'], '_wpnonce', true, false )
			. '<label class="opt"><input type="radio" name="access" value="full"' . ( $read_only ? '' : ' checked' ) . '><strong>Read and make changes</strong><br><span class="muted">Posts, pages, media, SEO and everything else Site Commander can do. Changes are logged and most can be undone.</span></label>'
			. '<label class="opt"><input type="radio" name="access" value="read"' . ( $read_only ? ' checked' : '' ) . '><strong>Read only</strong><br><span class="muted">It can look but not change anything.</span></label>'
			. '<p class="muted">You can limit or remove this connection any time in WordPress, under AI connections on this plugin\'s settings page.</p>'
			. '<div class="btns"><button class="btn no" name="approve" value="">Cancel</button><button class="btn" name="approve" value="1">Approve</button></div></form>';
		self::page( 'Connect ' . $client['name'], $html );
	}

	/* ----------------------------------------------------------- Token */

	private static function issue( $key_name, $read_only, $client_id ) {
		list( $key, $rec ) = SC_Auth::create_key( $key_name, array_keys( SC_Tools::groups() ), $read_only );
		$refresh           = 'scr_' . bin2hex( random_bytes( 24 ) );
		$map               = get_option( self::REFRESH, array() );
		$map               = is_array( $map ) ? $map : array();
		$map[ hash( 'sha256', $refresh ) ] = array( 'key_id' => $rec['id'], 'client_id' => $client_id );
		update_option( self::REFRESH, $map, false );
		$r = new WP_REST_Response(
			array(
				'access_token'  => $key,
				'token_type'    => 'Bearer',
				'refresh_token' => $refresh,
				'scope'         => $read_only ? 'read' : 'read write',
			),
			200
		);
		$r->header( 'Cache-Control', 'no-store' );
		return array( $r, $rec );
	}

	public static function token( WP_REST_Request $request ) {
		$b = $request->get_body_params();
		if ( ! $b ) {
			$b = (array) $request->get_json_params();
		}
		$grant     = isset( $b['grant_type'] ) ? (string) $b['grant_type'] : '';
		$client_id = isset( $b['client_id'] ) ? (string) $b['client_id'] : '';
		$auth      = $request->get_header( 'authorization' );
		if ( ! $client_id && $auth && preg_match( '/^\s*Basic\s+(\S+)/i', $auth, $m ) ) {
			$client_id = rawurldecode( (string) strtok( (string) base64_decode( $m[1] ), ':' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
		$client = self::client( $client_id );
		if ( ! $client ) {
			return self::error( 'invalid_client', 'Unknown client.', 401 );
		}

		if ( 'authorization_code' === $grant ) {
			$code = isset( $b['code'] ) ? (string) $b['code'] : '';
			$tkey = 'sc_oauth_code_' . hash( 'sha256', $code );
			$data = get_transient( $tkey );
			delete_transient( $tkey ); // One use only.
			if ( ! $data || $data['client_id'] !== $client_id ) {
				return self::error( 'invalid_grant', 'The code is invalid or expired.' );
			}
			if ( isset( $b['redirect_uri'] ) && (string) $b['redirect_uri'] !== $data['redirect'] ) {
				return self::error( 'invalid_grant', 'redirect_uri does not match.' );
			}
			$verifier = isset( $b['code_verifier'] ) ? (string) $b['code_verifier'] : '';
			$calc     = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			if ( strlen( $verifier ) < 43 || ! hash_equals( $data['challenge'], $calc ) ) {
				return self::error( 'invalid_grant', 'PKCE check failed.' );
			}
			$clients = self::clients();
			if ( isset( $clients[ $client_id ] ) ) {
				$clients[ $client_id ]['used'] = true;
				update_option( self::CLIENTS, $clients, false );
			}
			list( $res, $rec ) = self::issue( $client['name'], ! empty( $data['read_only'] ), $client_id );
			SC_Log::$client = $rec['name'];
			self::trace( 'token issued', $rec['name'] );
			SC_Log::add( 'create_key', array( 'name' => $rec['name'] ), true, 'Connected "' . $rec['name'] . '" with one-click approval' . ( $rec['read_only'] ? ' (read-only).' : '.' ) );
			return $res;
		}

		if ( 'refresh_token' === $grant ) {
			$map  = get_option( self::REFRESH, array() );
			$hash = hash( 'sha256', isset( $b['refresh_token'] ) ? (string) $b['refresh_token'] : '' );
			if ( ! is_array( $map ) || ! isset( $map[ $hash ] ) || $map[ $hash ]['client_id'] !== $client_id ) {
				return self::error( 'invalid_grant', 'Unknown refresh token.' );
			}
			$old = null;
			foreach ( SC_Auth::keys() as $rec ) {
				if ( $rec['id'] === $map[ $hash ]['key_id'] ) {
					$old = $rec;
				}
			}
			unset( $map[ $hash ] );
			update_option( self::REFRESH, $map, false );
			if ( ! $old ) {
				return self::error( 'invalid_grant', 'This connection was removed on the site. Connect again.' );
			}
			// Rotate: same name, access and limits, new secret.
			list( $res, $rec ) = self::issue( $old['name'], $old['read_only'], $client_id );
			SC_Auth::update_scope( $rec['id'], $old['groups'], $old['read_only'], array_intersect_key( $old, array_flip( array( 'approval', 'expires', 'ips', 'daily' ) ) ) );
			SC_Auth::revoke( $old['id'] );
			return $res;
		}

		return self::error( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' );
	}
}
