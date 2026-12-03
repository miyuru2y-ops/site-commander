<?php
/**
 * Scheduled jobs: routine site work that runs on its own (daily or weekly) and e-mails a
 * short summary, e.g. "every Monday at 7: fix new alt text, check links, update plugins".
 *
 * @package SiteCommander
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SC_Jobs {

	const OPTION = 'sc_jobs';
	const CRON   = 'sc_jobs_tick';

	public static function types() {
		return array(
			'alt_text'     => array( 'Fix missing image alt text', 'fix_image_alts', array( 'dry_run' => false, 'limit' => 200 ) ),
			'broken_links' => array( 'Find broken links', 'find_broken_links', array() ),
			'updates'      => array( 'Update plugins (with a site check)', 'run_updates', array( 'what' => 'plugins' ) ),
			'security'     => array( 'Security check', 'check_integrity', array() ),
			'seo_audit'    => array( 'SEO audit', 'seo_audit', array( 'limit' => 200 ) ),
			'speed'        => array( 'Homepage speed check', 'page_speed_check', array() ),
			'report'       => array( 'E-mail the activity report', 'send_activity_report', array( 'days' => 7 ) ),
		);
	}

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'tick' ) );
		if ( self::all() && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	public static function all() {
		$j = get_option( self::OPTION, array() );
		return is_array( $j ) ? $j : array();
	}

	/** Next run time (site-local timestamp) after $from. */
	public static function next_run( array $job, $from ) {
		$day = strtotime( gmdate( 'Y-m-d', $from ) . sprintf( ' %02d:00:00', (int) $job['hour'] ) );
		for ( $i = 0; $i < 9; $i++ ) {
			$ts = $day + $i * DAY_IN_SECONDS;
			if ( $ts > $from && ( 'daily' === $job['frequency'] || (int) gmdate( 'w', $ts ) === (int) $job['weekday'] ) ) {
				return $ts;
			}
		}
		return $from + WEEK_IN_SECONDS;
	}

	public static function save( array $a ) {
		$types = self::types();
		$type  = isset( $a['type'] ) ? sanitize_key( $a['type'] ) : '';
		if ( ! isset( $types[ $type ] ) ) {
			SC_Tools::fail( 'Unknown job type. Use one of: ' . implode( ', ', array_keys( $types ) ) . '.' );
		}
		$jobs = self::all();
		$id   = ( ! empty( $a['id'] ) && isset( $jobs[ $a['id'] ] ) ) ? (string) $a['id'] : 'j' . wp_generate_password( 6, false, false );
		$job  = array(
			'id'        => $id,
			'type'      => $type,
			'name'      => ! empty( $a['name'] ) ? sanitize_text_field( $a['name'] ) : $types[ $type ][0],
			'frequency' => ( isset( $a['frequency'] ) && 'weekly' === $a['frequency'] ) ? 'weekly' : 'daily',
			'weekday'   => isset( $a['weekday'] ) ? max( 0, min( 6, (int) $a['weekday'] ) ) : 1,
			'hour'      => isset( $a['hour'] ) ? max( 0, min( 23, (int) $a['hour'] ) ) : 7,
			'enabled'   => ! isset( $a['enabled'] ) || ! empty( $a['enabled'] ),
			'email'     => ! empty( $a['email'] ),
			'last_run'  => isset( $jobs[ $id ]['last_run'] ) ? $jobs[ $id ]['last_run'] : '',
			'last'      => isset( $jobs[ $id ]['last'] ) ? $jobs[ $id ]['last'] : '',
		);
		$job['next'] = self::next_run( $job, current_time( 'timestamp' ) );
		$jobs[ $id ] = $job;
		update_option( self::OPTION, $jobs, false );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
		return $job;
	}

	public static function delete( $id ) {
		$jobs = self::all();
		if ( ! isset( $jobs[ $id ] ) ) {
			return false;
		}
		unset( $jobs[ $id ] );
		update_option( self::OPTION, $jobs, false );
		if ( ! $jobs ) {
			self::unschedule();
		}
		return true;
	}

	public static function tick() {
		$now = current_time( 'timestamp' );
		foreach ( self::all() as $job ) {
			if ( ! empty( $job['enabled'] ) && $now >= (int) $job['next'] ) {
				self::run( $job['id'] );
			}
		}
	}

	private static function summarize( $tool, array $res ) {
		if ( empty( $res['ok'] ) ) {
			return 'Failed: ' . ( isset( $res['error'] ) ? $res['error'] : 'unknown error' );
		}
		$d = $res['data'];
		if ( is_array( $d ) && isset( $d['message'] ) ) {
			return (string) $d['message'];
		}
		if ( 'check_integrity' === $tool && is_array( $d ) ) {
			return ! empty( $d['ok'] ) ? 'No problems found.' : count( (array) $d['issues'] ) . ' finding(s): ' . implode( '; ', array_slice( array_column( (array) $d['issues'], 'message' ), 0, 5 ) );
		}
		if ( 'page_speed_check' === $tool && is_array( $d ) ) {
			return sprintf( 'Response %d ms. %s', $d['response_ms'], implode( ' ', (array) $d['to_fix'] ) );
		}
		$json = wp_json_encode( $d );
		return mb_strlen( $json ) > 600 ? mb_substr( $json, 0, 597 ) . '…' : $json;
	}

	public static function run( $id ) {
		$jobs = self::all();
		if ( ! isset( $jobs[ $id ] ) ) {
			SC_Tools::fail( 'Job not found.' );
		}
		$job   = $jobs[ $id ];
		$type  = self::types()[ $job['type'] ];
		$prev  = get_current_user_id();
		$user  = (int) SC_Plugin::setting( 'run_as_user' );
		if ( $user ) {
			wp_set_current_user( $user );
		}
		$keep             = SC_Auth::$current;
		SC_Auth::$current = null;
		SC_Log::$client   = 'Scheduled job: ' . $job['name'];
		$res              = SC_Tools::call( $type[1], $type[2] );
		SC_Auth::$current = $keep;
		wp_set_current_user( $prev );

		$summary         = self::summarize( $type[1], $res );
		$jobs            = self::all();
		$job             = $jobs[ $id ];
		$job['last_run'] = current_time( 'mysql' );
		$job['last']     = $summary;
		$job['next']     = self::next_run( $job, current_time( 'timestamp' ) );
		$jobs[ $id ]     = $job;
		update_option( self::OPTION, $jobs, false );
		$tool = SC_Tools::get( $type[1] );
		if ( $tool && ! $tool['write'] ) {
			SC_Log::add( $type[1], array(), ! empty( $res['ok'] ), 'Scheduled job "' . $job['name'] . '": ' . $summary );
		}
		if ( ! empty( $job['email'] ) ) {
			$to   = SC_Plugin::setting( 'guard_email' );
			$to   = is_email( $to ) ? $to : get_option( 'admin_email' );
			$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			wp_mail( $to, sprintf( '[%s] %s', $site, $job['name'] ), $summary . "\n\n" . admin_url( 'admin.php?page=site-commander#jobs' ) . "\n— Site Commander scheduled job\n" );
		}
		return array( 'message' => $job['name'] . ': ' . $summary, 'ok' => ! empty( $res['ok'] ) );
	}

	public static function register_tools() {
		$t = 'SC_Tools';
		$t::add( 'list_scheduled_jobs', array(
			'group'       => 'site',
			'description' => 'List scheduled jobs (routine work that runs on its own) with their last result and next run, plus the job types available.',
			'callback'    => function () {
				$types = array();
				foreach ( SC_Jobs::types() as $k => $v ) {
					$types[ $k ] = $v[0];
				}
				$jobs = array_values( SC_Jobs::all() );
				foreach ( $jobs as $i => $j ) {
					$jobs[ $i ]['next'] = gmdate( 'Y-m-d H:i', (int) $j['next'] );
				}
				return array( 'jobs' => $jobs, 'types' => $types, 'site_time' => current_time( 'Y-m-d H:i' ) );
			},
		) );
		$t::add( 'save_scheduled_job', array(
			'group'       => 'site',
			'description' => 'Create or change a scheduled job: type, daily or weekly, weekday (0 = Sunday), hour (site time), and whether to e-mail the result. Pass id to change an existing job.',
			'properties'  => array(
				'id'        => $t::p( 'string', 'Existing job id to change.' ),
				'type'      => $t::p_enum( array_keys( self::types() ), 'Job type.' ),
				'name'      => $t::p( 'string', 'Name shown in WordPress and e-mails.' ),
				'frequency' => $t::p_enum( array( 'daily', 'weekly' ), 'Default daily.' ),
				'weekday'   => $t::p( 'integer', 'For weekly: 0 = Sunday … 6 = Saturday. Default 1.' ),
				'hour'      => $t::p( 'integer', 'Hour 0-23 in site time. Default 7.' ),
				'enabled'   => $t::p( 'boolean', 'Default true.' ),
				'email'     => $t::p( 'boolean', 'E-mail the result to the owner. Default false.' ),
			),
			'required'    => array( 'type' ),
			'write'       => true,
			'callback'    => function ( $a ) {
				$j = SC_Jobs::save( $a );
				return array( 'message' => sprintf( 'Scheduled "%s" %s at %02d:00, next run %s.', $j['name'], 'weekly' === $j['frequency'] ? 'every ' . gmdate( 'l', strtotime( 'Sunday +' . $j['weekday'] . ' days' ) ) : 'daily', $j['hour'], gmdate( 'Y-m-d H:i', $j['next'] ) ), 'id' => $j['id'] );
			},
		) );
		$t::add( 'delete_scheduled_job', array(
			'group'       => 'site',
			'description' => 'Remove a scheduled job.',
			'properties'  => array( 'id' => $t::p( 'string', 'Job id.' ) ),
			'required'    => array( 'id' ),
			'write'       => true,
			'callback'    => function ( $a ) {
				if ( ! SC_Jobs::delete( (string) $a['id'] ) ) {
					SC_Tools::fail( 'Job not found.' );
				}
				return array( 'message' => 'Scheduled job removed.' );
			},
		) );
		$t::add( 'run_scheduled_job', array(
			'group'       => 'site',
			'description' => 'Run a scheduled job now and return its result.',
			'properties'  => array( 'id' => $t::p( 'string', 'Job id.' ) ),
			'required'    => array( 'id' ),
			'write'       => true,
			'callback'    => function ( $a ) {
				return SC_Jobs::run( (string) $a['id'] );
			},
		) );
	}
}
