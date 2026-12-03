<?php
/**
 * Google Search Console (read-only). The site connects with a Google Cloud service
 * account key; the owner adds the service account's e-mail as a user of the property.
 * Only the read-only scope is ever requested.
 *
 * @package SiteCommander
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SC_GSC {

	const OPTION = 'sc_gsc';
	const SCOPE  = 'https://www.googleapis.com/auth/webmasters.readonly';
	const TOKEN  = 'sc_gsc_token';

	/* ---------------------------------------------------------------------
	 * Settings (the private key is stored encrypted with the site's salts).
	 * ------------------------------------------------------------------- */

	private static function cipher_key() {
		return hash( 'sha256', wp_salt( 'auth' ) . 'sc-gsc', true );
	}

	private static function encrypt( $plain ) {
		$iv = random_bytes( 16 );
		return base64_encode( $iv . openssl_encrypt( $plain, 'aes-256-cbc', self::cipher_key(), OPENSSL_RAW_DATA, $iv ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	private static function decrypt( $stored ) {
		$raw = base64_decode( (string) $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( ! $raw || strlen( $raw ) < 17 ) {
			return '';
		}
		$out = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', self::cipher_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
		return false === $out ? '' : $out;
	}

	public static function settings() {
		$s = get_option( self::OPTION, array() );
		return array_merge( array( 'email' => '', 'key' => '', 'token_uri' => 'https://oauth2.googleapis.com/token', 'property' => '' ), is_array( $s ) ? $s : array() );
	}

	public static function connected() {
		$s = self::settings();
		return '' !== $s['email'] && '' !== $s['key'];
	}

	/** Save a pasted service-account JSON key. Returns an error message or ''. */
	public static function save_key( $json ) {
		$k = json_decode( trim( (string) $json ), true );
		if ( ! is_array( $k ) || empty( $k['client_email'] ) || empty( $k['private_key'] ) || ( isset( $k['type'] ) && 'service_account' !== $k['type'] ) ) {
			return 'That is not a service account key. In Google Cloud open IAM & Admin → Service accounts → your account → Keys → Add key → JSON, and paste the whole file.';
		}
		if ( ! function_exists( 'openssl_sign' ) || ! openssl_pkey_get_private( $k['private_key'] ) ) {
			return 'The private key in this file could not be read (or PHP has no OpenSSL).';
		}
		$s              = self::settings();
		$s['email']     = sanitize_email( $k['client_email'] );
		$s['key']       = self::encrypt( $k['private_key'] );
		$s['token_uri'] = ! empty( $k['token_uri'] ) && 0 === strpos( $k['token_uri'], 'https://oauth2.googleapis.com/' ) ? $k['token_uri'] : 'https://oauth2.googleapis.com/token';
		update_option( self::OPTION, $s, false );
		delete_transient( self::TOKEN );
		delete_transient( 'sc_gsc_sites' );
		return '';
	}

	public static function set_property( $p ) {
		$s             = self::settings();
		$s['property'] = sanitize_text_field( (string) $p );
		update_option( self::OPTION, $s, false );
	}

	public static function disconnect() {
		delete_option( self::OPTION );
		delete_transient( self::TOKEN );
		delete_transient( 'sc_gsc_sites' );
	}

	/* ---------------------------------------------------------------------
	 * Google API.
	 * ------------------------------------------------------------------- */

	private static function b64url( $s ) {
		return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	private static function token() {
		$t = get_transient( self::TOKEN );
		if ( $t ) {
			return $t;
		}
		$s = self::settings();
		if ( ! self::connected() ) {
			SC_Tools::fail( 'Search Console is not connected. The site owner can connect it under Site Commander → Search Console.' );
		}
		$now   = time();
		$unsig = self::b64url( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) ) . '.' . self::b64url(
			wp_json_encode(
				array(
					'iss'   => $s['email'],
					'scope' => self::SCOPE,
					'aud'   => $s['token_uri'],
					'iat'   => $now,
					'exp'   => $now + 3600,
				)
			)
		);
		$sig = '';
		if ( ! openssl_sign( $unsig, $sig, self::decrypt( $s['key'] ), 'SHA256' ) ) {
			SC_Tools::fail( 'Could not sign the Google login. Paste the service account key again.' );
		}
		$res = wp_remote_post(
			$s['token_uri'],
			array(
				'timeout' => 20,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $unsig . '.' . self::b64url( $sig ),
				),
			)
		);
		$body = is_wp_error( $res ) ? array() : json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['access_token'] ) ) {
			SC_Tools::fail( 'Google refused the login: ' . ( is_wp_error( $res ) ? $res->get_error_message() : ( isset( $body['error_description'] ) ? $body['error_description'] : wp_remote_retrieve_body( $res ) ) ) );
		}
		set_transient( self::TOKEN, $body['access_token'], max( 60, (int) $body['expires_in'] - 300 ) );
		return $body['access_token'];
	}

	private static function api( $method, $url, $body = null ) {
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array( 'Authorization' => 'Bearer ' . self::token(), 'Content-Type' => 'application/json' ),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			SC_Tools::fail( 'Search Console could not be reached: ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 ) {
			$msg = isset( $data['error']['message'] ) ? $data['error']['message'] : 'HTTP ' . $code;
			if ( 403 === $code ) {
				$msg .= ' — add ' . self::settings()['email'] . ' as a user of this property in Search Console (Settings → Users and permissions; "Restricted" is enough).';
			}
			SC_Tools::fail( 'Search Console: ' . $msg );
		}
		return is_array( $data ) ? $data : array();
	}

	public static function sites() {
		$c = get_transient( 'sc_gsc_sites' );
		if ( is_array( $c ) ) {
			return $c;
		}
		$d   = self::api( 'GET', 'https://www.googleapis.com/webmasters/v3/sites' );
		$out = array();
		foreach ( isset( $d['siteEntry'] ) ? $d['siteEntry'] : array() as $e ) {
			$out[] = array( 'property' => $e['siteUrl'], 'permission' => $e['permissionLevel'] );
		}
		set_transient( 'sc_gsc_sites', $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/** The property for this site: the saved one, else the best match among those the account can see. */
	public static function property() {
		$p = self::settings()['property'];
		if ( '' !== $p ) {
			return $p;
		}
		$host  = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$best  = '';
		foreach ( self::sites() as $s ) {
			$u = $s['property'];
			if ( 'sc-domain:' . $host === $u ) {
				$best = $u;
				break;
			}
			if ( preg_replace( '/^www\./', '', (string) wp_parse_url( $u, PHP_URL_HOST ) ) === $host && ! $best ) {
				$best = $u;
			}
		}
		if ( ! $best ) {
			SC_Tools::fail( 'The service account cannot see a Search Console property for ' . $host . '. Add ' . self::settings()['email'] . ' as a user of the property in Search Console.' );
		}
		self::set_property( $best );
		return $best;
	}

	private static function site_path( $property ) {
		return 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $property );
	}

	/** Date range in the site's timezone: $days ending yesterday, or from/to. */
	private static function range( $a, $shift = 0 ) {
		$tz = wp_timezone();
		if ( ! empty( $a['from'] ) ) {
			$from = new DateTime( (string) $a['from'], $tz );
			$to   = new DateTime( ! empty( $a['to'] ) ? (string) $a['to'] : 'yesterday', $tz );
		} else {
			$days = max( 1, min( 480, SC_Tools::int( $a, 'days', 28 ) ) );
			$to   = new DateTime( 'yesterday', $tz );
			$from = ( clone $to )->modify( '-' . ( $days - 1 ) . ' days' );
		}
		if ( $shift ) {
			$len  = (int) $from->diff( $to )->days + 1;
			$to   = ( clone $from )->modify( '-1 day' );
			$from = ( clone $to )->modify( '-' . ( $len - 1 ) . ' days' );
		}
		return array( $from->format( 'Y-m-d' ), $to->format( 'Y-m-d' ) );
	}

	private static function query( $a, array $dims, $limit, $shift = 0 ) {
		list( $from, $to ) = self::range( $a, $shift );
		$filters           = array();
		foreach ( array( 'page' => 'page', 'query' => 'query', 'country' => 'country', 'device' => 'device' ) as $arg => $dim ) {
			$v = SC_Tools::str( $a, $arg . '_filter', '' );
			if ( '' !== $v ) {
				$op        = in_array( $dim, array( 'country', 'device' ), true ) ? 'equals' : ( 0 === strpos( $v, '=' ) ? 'equals' : 'contains' );
				$filters[] = array( 'dimension' => $dim, 'operator' => $op, 'expression' => ltrim( $v, '=' ) );
			}
		}
		$body = array(
			'startDate'  => $from,
			'endDate'    => $to,
			'dimensions' => $dims,
			'rowLimit'   => max( 1, min( 25000, (int) $limit ) ),
			'type'       => SC_Tools::str( $a, 'search_type', 'web' ),
			'dataState'  => 'all',
		);
		if ( $filters ) {
			$body['dimensionFilterGroups'] = array( array( 'filters' => $filters ) );
		}
		$d    = self::api( 'POST', self::site_path( self::property() ) . '/searchAnalytics/query', $body );
		$rows = array();
		foreach ( isset( $d['rows'] ) ? $d['rows'] : array() as $r ) {
			$row = array();
			foreach ( $dims as $i => $dim ) {
				$row[ $dim ] = $r['keys'][ $i ];
			}
			$rows[] = array_merge(
				$row,
				array(
					'clicks'      => (int) $r['clicks'],
					'impressions' => (int) $r['impressions'],
					'ctr'         => round( $r['ctr'] * 100, 2 ),
					'position'    => round( $r['position'], 1 ),
				)
			);
		}
		return array( 'from' => $from, 'to' => $to, 'rows' => $rows );
	}

	private static function totals( $rows ) {
		$c = array_sum( array_column( $rows, 'clicks' ) );
		$i = array_sum( array_column( $rows, 'impressions' ) );
		$p = 0.0;
		foreach ( $rows as $r ) {
			$p += $r['position'] * $r['impressions'];
		}
		return array( 'clicks' => $c, 'impressions' => $i, 'ctr' => $i ? round( $c / $i * 100, 2 ) : 0, 'position' => $i ? round( $p / $i, 1 ) : null );
	}

	/* ---------------------------------------------------------------------
	 * Tool callbacks.
	 * ------------------------------------------------------------------- */

	public static function performance( $a ) {
		$dims = array_values( array_intersect( (array) SC_Tools::arr( $a, 'dimensions' ), array( 'query', 'page', 'country', 'device', 'date', 'searchAppearance' ) ) );
		$dims = $dims ? $dims : array( 'query' );
		$r    = self::query( $a, $dims, SC_Tools::int( $a, 'limit', 50 ), 0 );
		$sum  = self::query( $a, array( 'date' ), 500, 0 );
		$out  = array( 'property' => self::property(), 'from' => $r['from'], 'to' => $r['to'], 'totals' => self::totals( $sum['rows'] ), 'rows' => $r['rows'] );
		if ( SC_Tools::bool( $a, 'compare' ) ) {
			$prev            = self::query( $a, array( 'date' ), 500, 1 );
			$out['previous'] = array_merge( array( 'from' => $prev['from'], 'to' => $prev['to'] ), self::totals( $prev['rows'] ) );
		}
		$out['note'] = 'CTR is in percent. Search Console data is usually 2–3 days behind; the last days can still change.';
		return $out;
	}

	public static function opportunities( $a ) {
		$r   = self::query( $a, array( 'query', 'page' ), 5000, 0 );
		$min = SC_Tools::int( $a, 'min_impressions', 50 );
		$out = array();
		foreach ( $r['rows'] as $row ) {
			if ( $row['impressions'] >= $min && $row['position'] >= 4 && $row['position'] <= 20 ) {
				$row['why'] = $row['position'] <= 10 ? 'On page 1 but below the top 3: improve the title/meta and content to win more clicks.' : 'On page 2: a stronger page, more internal links or a better match for the query can move it to page 1.';
				$out[]      = $row;
			}
		}
		usort( $out, function ( $x, $y ) { return $y['impressions'] <=> $x['impressions']; } );
		$low = array();
		foreach ( $r['rows'] as $row ) {
			if ( $row['impressions'] >= $min * 2 && $row['position'] <= 5 && $row['ctr'] < 2 ) {
				$low[] = $row;
			}
		}
		return array(
			'from'             => $r['from'],
			'to'               => $r['to'],
			'striking_distance' => array_slice( $out, 0, SC_Tools::int( $a, 'limit', 30 ) ),
			'low_ctr_top_5'    => array_slice( $low, 0, 15 ),
			'next_step'        => 'For each page, read it with get_content, then improve it (set_seo for title/description, update_content, add_internal_link). Measure again in 2–4 weeks.',
		);
	}

	public static function changes( $a ) {
		$dim  = 'query' === SC_Tools::str( $a, 'by', 'page' ) ? 'query' : 'page';
		$now  = self::query( $a, array( $dim ), 2000, 0 );
		$prev = self::query( $a, array( $dim ), 2000, 1 );
		$old  = array();
		foreach ( $prev['rows'] as $r ) {
			$old[ $r[ $dim ] ] = $r;
		}
		$diff = array();
		foreach ( $now['rows'] as $r ) {
			$o      = isset( $old[ $r[ $dim ] ] ) ? $old[ $r[ $dim ] ] : array( 'clicks' => 0, 'impressions' => 0, 'position' => null );
			$diff[] = array( $dim => $r[ $dim ], 'clicks' => $r['clicks'], 'clicks_before' => $o['clicks'], 'change' => $r['clicks'] - $o['clicks'], 'position' => $r['position'], 'position_before' => $o['position'] );
			unset( $old[ $r[ $dim ] ] );
		}
		foreach ( $old as $o ) {
			$diff[] = array( $dim => $o[ $dim ], 'clicks' => 0, 'clicks_before' => $o['clicks'], 'change' => -$o['clicks'], 'position' => null, 'position_before' => $o['position'] );
		}
		usort( $diff, function ( $x, $y ) { return $y['change'] <=> $x['change']; } );
		$n = SC_Tools::int( $a, 'limit', 15 );
		return array(
			'period'   => $now['from'] . ' – ' . $now['to'],
			'compared' => $prev['from'] . ' – ' . $prev['to'],
			'winners'  => array_values( array_filter( array_slice( $diff, 0, $n ), function ( $r ) { return $r['change'] > 0; } ) ),
			'losers'   => array_values( array_filter( array_slice( array_reverse( $diff ), 0, $n ), function ( $r ) { return $r['change'] < 0; } ) ),
		);
	}

	public static function inspect( $a ) {
		$url = SC_Tools::str( $a, 'url', '' );
		if ( ! $url && ! empty( $a['id'] ) ) {
			$url = get_permalink( (int) $a['id'] );
		}
		if ( ! $url ) {
			SC_Tools::fail( 'Pass url or id.' );
		}
		$d = self::api( 'POST', 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect', array( 'inspectionUrl' => $url, 'siteUrl' => self::property() ) );
		$r = isset( $d['inspectionResult'] ) ? $d['inspectionResult'] : array();
		$i = isset( $r['indexStatusResult'] ) ? $r['indexStatusResult'] : array();
		return array(
			'url'              => $url,
			'verdict'          => isset( $i['verdict'] ) ? $i['verdict'] : null,
			'coverage'         => isset( $i['coverageState'] ) ? $i['coverageState'] : null,
			'indexing_allowed' => isset( $i['indexingState'] ) ? $i['indexingState'] : null,
			'robots_txt'       => isset( $i['robotsTxtState'] ) ? $i['robotsTxtState'] : null,
			'page_fetch'       => isset( $i['pageFetchState'] ) ? $i['pageFetchState'] : null,
			'last_crawl'       => isset( $i['lastCrawlTime'] ) ? $i['lastCrawlTime'] : null,
			'crawled_as'       => isset( $i['crawledAs'] ) ? $i['crawledAs'] : null,
			'google_canonical' => isset( $i['googleCanonical'] ) ? $i['googleCanonical'] : null,
			'user_canonical'   => isset( $i['userCanonical'] ) ? $i['userCanonical'] : null,
			'sitemaps'         => isset( $i['sitemap'] ) ? $i['sitemap'] : array(),
			'referring_urls'   => isset( $i['referringUrls'] ) ? array_slice( $i['referringUrls'], 0, 10 ) : array(),
			'rich_results'     => isset( $r['richResultsResult'] ) ? $r['richResultsResult'] : null,
			'report_link'      => isset( $r['inspectionResultLink'] ) ? $r['inspectionResultLink'] : null,
			'note'             => 'Read-only: this cannot request indexing. The owner can do that from report_link.',
		);
	}

	public static function sitemaps() {
		$d   = self::api( 'GET', self::site_path( self::property() ) . '/sitemaps' );
		$out = array();
		foreach ( isset( $d['sitemap'] ) ? $d['sitemap'] : array() as $s ) {
			$sub = 0;
			$idx = 0;
			foreach ( isset( $s['contents'] ) ? $s['contents'] : array() as $c ) {
				$sub += (int) $c['submitted'];
				$idx += isset( $c['indexed'] ) ? (int) $c['indexed'] : 0;
			}
			$out[] = array(
				'url'            => $s['path'],
				'last_submitted' => isset( $s['lastSubmitted'] ) ? $s['lastSubmitted'] : null,
				'last_read'      => isset( $s['lastDownloaded'] ) ? $s['lastDownloaded'] : null,
				'pending'        => ! empty( $s['isPending'] ),
				'is_index'       => ! empty( $s['isSitemapsIndex'] ),
				'urls_submitted' => $sub,
				'errors'         => isset( $s['errors'] ) ? (int) $s['errors'] : 0,
				'warnings'       => isset( $s['warnings'] ) ? (int) $s['warnings'] : 0,
			);
		}
		return array( 'property' => self::property(), 'sitemaps' => $out, 'note' => $out ? '' : 'No sitemap submitted. WordPress has one at ' . home_url( '/wp-sitemap.xml' ) . ' (or your SEO plugin\'s); the owner can submit it in Search Console.' );
	}

	public static function register_tools() {
		$t      = 'SC_Tools';
		$period = array(
			'days'        => $t::p( 'integer', 'Last N days ending yesterday. Default 28.' ),
			'from'        => $t::p( 'string', 'Or a start date YYYY-MM-DD.' ),
			'to'          => $t::p( 'string', 'End date YYYY-MM-DD (with from).' ),
			'search_type' => $t::p_enum( array( 'web', 'image', 'video', 'news', 'discover', 'googleNews' ), 'Default web.' ),
			'page_filter'  => $t::p( 'string', 'Only URLs containing this text (start with = for an exact URL).' ),
			'query_filter' => $t::p( 'string', 'Only queries containing this text (start with = for exact).' ),
			'country_filter' => $t::p( 'string', 'Only this country (3-letter code, e.g. lka, usa, che).' ),
			'device_filter'  => $t::p_enum( array( 'DESKTOP', 'MOBILE', 'TABLET' ), 'Only this device.' ),
		);
		$t::add( 'gsc_status', array(
			'group'       => 'seo',
			'description' => 'Whether Google Search Console is connected, which property is used and which properties the connection can see.',
			'callback'    => function () {
				if ( ! SC_GSC::connected() ) {
					return array( 'connected' => false, 'note' => 'Not connected. The owner can connect it in WordPress under Site Commander → Search Console.' );
				}
				return array( 'connected' => true, 'service_account' => SC_GSC::settings()['email'], 'property' => SC_GSC::property(), 'properties' => SC_GSC::sites() );
			},
		) );
		$t::add( 'gsc_performance', array(
			'group'       => 'seo',
			'description' => 'Search Console performance: clicks, impressions, CTR and average position, grouped by query, page, country, device or date, with totals and an optional comparison with the previous period.',
			'properties'  => array_merge(
				array(
					'dimensions' => $t::p_list( 'Any of: query, page, country, device, date, searchAppearance. Default [query].' ),
					'limit'      => $t::p( 'integer', 'Rows. Default 50, max 25000.' ),
					'compare'    => $t::p( 'boolean', 'Also give totals for the previous period of the same length.' ),
				),
				$period
			),
			'callback'    => array( __CLASS__, 'performance' ),
		) );
		$t::add( 'gsc_opportunities', array(
			'group'       => 'seo',
			'description' => 'Quick SEO wins from Search Console: queries where a page ranks 4–20 with many impressions ("striking distance"), and top-5 rankings with a low click-through rate.',
			'properties'  => array_merge(
				array(
					'min_impressions' => $t::p( 'integer', 'Default 50.' ),
					'limit'           => $t::p( 'integer', 'Default 30.' ),
				),
				$period
			),
			'callback'    => array( __CLASS__, 'opportunities' ),
		) );
		$t::add( 'gsc_changes', array(
			'group'       => 'seo',
			'description' => 'Winners and losers: pages or queries whose clicks rose or fell most compared with the previous period of the same length.',
			'properties'  => array_merge(
				array(
					'by'    => $t::p_enum( array( 'page', 'query' ), 'Default page.' ),
					'limit' => $t::p( 'integer', 'Default 15 each.' ),
				),
				$period
			),
			'callback'    => array( __CLASS__, 'changes' ),
		) );
		$t::add( 'gsc_inspect_url', array(
			'group'       => 'seo',
			'description' => 'Ask Google about one URL: indexed or not and why, last crawl, Google\'s chosen canonical, robots.txt, rich results. Read-only (cannot request indexing).',
			'properties'  => array(
				'url' => $t::p( 'string', 'Full URL on this site.' ),
				'id'  => $t::p( 'integer', 'Or a post/page ID.' ),
			),
			'callback'    => array( __CLASS__, 'inspect' ),
		) );
		$t::add( 'gsc_sitemaps', array(
			'group'       => 'seo',
			'description' => 'Sitemaps submitted in Search Console with last read date, URL counts, errors and warnings.',
			'callback'    => array( __CLASS__, 'sitemaps' ),
		) );
	}
}
