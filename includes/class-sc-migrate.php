<?php
/**
 * Moving from the free WordPress.org plugin (Miyuru AI Content Assistant) to Site Commander.
 *
 * Imports the free plugin's AI keys, settings, activity log, redirects and SEO extras, and
 * keeps the free plugin's MCP/REST address answering, so AI tools that are already set up
 * keep working without new keys or URLs.
 *
 * @package SiteCommander
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SC_Migrate {

	const FREE_FILE = 'miyuru-ai-content-assistant/miyuru-ai-content-assistant.php';
	const FREE_NS   = 'miyuru-ai-content-assistant/v1';
	const DONE      = 'sc_imported_free';

	public static function free_active() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( self::FREE_FILE );
	}

	/** The free plugin has data we have not imported yet. */
	public static function available() {
		if ( get_option( self::DONE ) ) {
			return false;
		}
		$keys = get_option( 'miyuru_keys', array() );
		return ( is_array( $keys ) && $keys ) || false !== get_option( 'miyuru_settings', false );
	}

	public static function imported() {
		return (bool) get_option( self::DONE );
	}

	/** Answer on the free plugin's address too, once imported and the free plugin is off. */
	public static function alias_namespace() {
		return ( self::imported() && ! self::free_active() ) ? self::FREE_NS : '';
	}

	private static function arr( $name ) {
		$v = get_option( $name, array() );
		return is_array( $v ) ? $v : array();
	}

	public static function import() {
		$out = array();

		// AI keys: same records, looked up by the key's hash, so the AI keeps its key.
		$keys  = self::arr( SC_Auth::OPTION );
		$added = 0;
		foreach ( self::arr( 'miyuru_keys' ) as $hash => $rec ) {
			if ( ! isset( $keys[ $hash ] ) && is_array( $rec ) ) {
				$rec['name']   = isset( $rec['name'] ) ? $rec['name'] : 'AI connection';
				$keys[ $hash ] = $rec;
				$added++;
			}
		}
		update_option( SC_Auth::OPTION, $keys, false );
		$out['keys'] = $added;

		// Activity log: merge, newest first.
		$log = array_merge( self::arr( 'miyuru_activity_log' ), self::arr( SC_Log::OPTION ) );
		usort(
			$log,
			function ( $a, $b ) {
				return strcmp( isset( $b['time'] ) ? $b['time'] : '', isset( $a['time'] ) ? $a['time'] : '' );
			}
		);
		update_option( SC_Log::OPTION, array_slice( $log, 0, SC_Log::MAX ), false );
		$out['log_entries'] = count( self::arr( 'miyuru_activity_log' ) );

		// Redirects and the 404 log: keep ours where both have the same path.
		update_option( SC_Tools_SEO::REDIRECTS, self::arr( SC_Tools_SEO::REDIRECTS ) + self::arr( 'miyuru_redirects' ), false );
		update_option( SC_Tools_SEO::LOG_404, self::arr( SC_Tools_SEO::LOG_404 ) + self::arr( 'miyuru_404_log' ), false );
		$out['redirects'] = count( self::arr( 'miyuru_redirects' ) );

		// robots.txt extras and homepage SEO, only where Site Commander has none yet.
		foreach ( array( SC_Tools_SEO::ROBOTS => 'miyuru_robots_extra', SC_Tools_SEO::HOME_SEO => 'miyuru_home_seo' ) as $ours => $theirs ) {
			$v = get_option( $theirs, null );
			if ( null !== $v && ! get_option( $ours ) ) {
				update_option( $ours, $v, false );
			}
		}

		// A few settings. "AI acts as" is not copied: Site Commander acts as an administrator.
		$free = self::arr( 'miyuru_settings' );
		$copy = array();
		foreach ( array( 'guard_enabled', 'guard_email', 'report_enabled', 'report_email', 'report_frequency', 'seo_output' ) as $k ) {
			if ( isset( $free[ $k ] ) ) {
				$copy[ $k ] = $free[ $k ];
			}
		}
		if ( $copy ) {
			SC_Plugin::update_settings( $copy );
		}

		update_option( self::DONE, current_time( 'mysql' ), false );
		SC_Log::$client = 'wp-admin';
		SC_Log::add( 'import_free_plugin', array(), true, sprintf( 'Imported from Miyuru AI Content Assistant: %d AI key(s), %d log entries, %d redirect(s).', $out['keys'], $out['log_entries'], $out['redirects'] ) );
		return $out;
	}

	public static function deactivate_free() {
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		deactivate_plugins( self::FREE_FILE );
	}
}
