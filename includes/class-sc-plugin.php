<?php
/**
 * Plugin bootstrap and settings.
 *
 * @package SiteCommander
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SC_Plugin {

	const OPTION = 'sc_settings';

	/**
	 * Default settings. Risky abilities are off until the site owner turns them on.
	 */
	public static function defaults() {
		return array(
			'enabled'                => 1,
			'run_as_user'            => 0,
			'allow_theme_files'      => 1, // CSS / JS / HTML / JSON files in themes.
			'allow_php_edits'        => 0, // PHP theme files (syntax-checked, backed up).
			'allow_extensions'       => 0, // Install / activate / deactivate plugins and install themes.
			'allow_permanent_delete' => 0, // Skip trash, delete media files.
			'allow_users'            => 0, // Create users, change roles.
			'allow_code'             => 0, // Header/footer code snippets (analytics, pixels, custom JS).
			'allow_database'         => 0, // Database-wide search & replace.
			'allow_updates'          => 1, // Update WordPress core, plugins, themes, translations.
			'seo_output'             => 'auto', // auto | on | off.
			'log_404'                => 1,
			'maintenance_mode'       => 0,
			// @pro-start
			'guard_enabled'          => 1, // Daily security check with e-mail alert.
			// @pro-end
			// @lite: 'guard_enabled'          => 0, // Off until the owner turns it on: it contacts WordPress.org.
			'guard_email'            => '', // Empty = site admin e-mail.
			'webp_uploads'           => 0, // Save resized copies of new JPEG/PNG uploads as WebP.
			'report_enabled'         => 0, // E-mail an AI activity report.
			'report_email'           => '',
			'report_frequency'       => 'monthly', // weekly | monthly.
		);
	}

	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function setting( $key ) {
		$s = self::settings();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}

	public static function update_settings( array $changes ) {
		$s = array_merge( self::settings(), $changes );
		update_option( self::OPTION, $s, false );
		return $s;
	}

	public static function init() {
		add_action( 'rest_api_init', array( 'SC_MCP_Server', 'register_routes' ) );
		SC_SEO_Frontend::init();
		SC_Guard::init();
		// @pro-start
		SC_Webhooks::init();
		SC_Staging::init();
		SC_White_Label::init();
		SC_Jobs::init();
		// @pro-end
		SC_Report::init();
		SC_OAuth::init();
		// @lite: SC_Review::init();
		SC_Tools_Extras::init();
		if ( is_admin() ) {
			SC_Admin::init();
		}
	}

	/** The plugin's display name (an agency's own name when white label is on). */
	public static function brand() {
		// @pro-start
		if ( class_exists( 'SC_White_Label' ) ) {
			return SC_White_Label::name();
		}
		// @pro-end
		return 'Site Commander';
	}

	public static function activate() {
		$s = self::settings();
		// @pro-start
		if ( empty( $s['run_as_user'] ) ) {
			$s['run_as_user'] = get_current_user_id();
		}
		// @pro-end
		update_option( self::OPTION, $s, false );
	}

	/**
	 * Free edition: run HTML coming from the AI through wp_kses_post() before it is
	 * stored outside post content (widgets, page-builder data, custom fields).
	 */
	public static function clean( $value ) {
		if ( ! defined( 'SC_LITE' ) ) {
			return $value;
		}
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'clean' ), $value );
		}
		return is_string( $value ) ? wp_kses_post( $value ) : $value;
	}

	/** Who the AI may act as: an administrator in Pro, a non-administrator who can edit posts in the free edition. */
	public static function valid_run_as( $user ) {
		if ( defined( 'SC_LITE' ) ) {
			return $user && user_can( $user, 'edit_posts' ) && ! user_can( $user, 'manage_options' );
		}
		return $user && user_can( $user, 'manage_options' );
	}

	/**
	 * Allow raw HTML for the next save (Pro only). The free edition always keeps
	 * WordPress' HTML filtering on, so markup is cleaned like any non-admin edit.
	 */
	public static function raw_html( $on ) {
		// @pro-start
		if ( defined( 'SC_LITE' ) ) {
			return;
		}
		if ( $on ) {
			kses_remove_filters();
		} else {
			kses_init_filters();
		}
		// @pro-end
	}

	public static function deactivate() {
		SC_Guard::unschedule();
		SC_Report::unschedule();
		// @pro-start
		SC_Jobs::unschedule();
		// @pro-end
		// Nothing destructive: keys and settings stay so reactivation just works.
	}

	// @pro-start
	/**
	 * Directory for theme-file backups, protected from direct web access.
	 */
	public static function backup_dir() {
		$up = wp_upload_dir( null, false );
		return trailingslashit( $up['basedir'] ) . 'site-commander-backups';
	}
	// @pro-end

	// @pro-start
	public static function ensure_backup_dir() {
		$dir = self::backup_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			@file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			@file_put_contents( $dir . '/index.php', "<?php // Silence.\n" ); // phpcs:ignore
		}
		return $dir;
	}
	// @pro-end
}
