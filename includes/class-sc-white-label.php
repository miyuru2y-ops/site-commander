<?php
/**
 * White label (Pro): agencies can show the plugin under their own name on client sites:
 * in the Plugins list, the admin menu and page, and to AI apps that connect. Upgrade and
 * account links can be hidden.
 *
 * @package SiteCommander
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SC_White_Label {

	const OPTION = 'sc_white_label';

	public static function get() {
		$o = get_option( self::OPTION, array() );
		return array_merge(
			array( 'name' => '', 'author' => '', 'author_url' => '', 'description' => '', 'hide_links' => false ),
			is_array( $o ) ? $o : array()
		);
	}

	public static function active() {
		return SC_License::is_pro() && '' !== trim( self::get()['name'] );
	}

	public static function name() {
		return self::active() ? self::get()['name'] : 'Site Commander';
	}

	public static function save( array $in ) {
		$o = array(
			'name'        => mb_substr( sanitize_text_field( isset( $in['name'] ) ? $in['name'] : '' ), 0, 60 ),
			'author'      => mb_substr( sanitize_text_field( isset( $in['author'] ) ? $in['author'] : '' ), 0, 60 ),
			'author_url'  => esc_url_raw( isset( $in['author_url'] ) ? $in['author_url'] : '' ),
			'description' => mb_substr( sanitize_text_field( isset( $in['description'] ) ? $in['description'] : '' ), 0, 300 ),
			'hide_links'  => ! empty( $in['hide_links'] ),
		);
		update_option( self::OPTION, $o, false );
		return $o;
	}

	public static function init() {
		add_filter( 'all_plugins', array( __CLASS__, 'plugins_list' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SC_FILE ), array( __CLASS__, 'action_links' ), 999 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 999, 2 );
		if ( function_exists( 'sc_fs' ) && sc_fs() ) {
			sc_fs()->add_filter( 'is_submenu_visible', array( __CLASS__, 'submenu_visible' ), 10, 2 );
			sc_fs()->add_filter( 'show_admin_notice', array( __CLASS__, 'freemius_notice' ), 10, 2 );
		}
	}

	public static function plugins_list( $plugins ) {
		$base = plugin_basename( SC_FILE );
		if ( ! self::active() || ! isset( $plugins[ $base ] ) ) {
			return $plugins;
		}
		$w                         = self::get();
		$plugins[ $base ]['Name']  = $w['name'];
		$plugins[ $base ]['Title'] = $w['name'];
		if ( '' !== $w['description'] ) {
			$plugins[ $base ]['Description'] = $w['description'];
		}
		$author                           = '' !== $w['author'] ? $w['author'] : $w['name'];
		$plugins[ $base ]['Author']       = $author;
		$plugins[ $base ]['AuthorName']   = $author;
		$plugins[ $base ]['AuthorURI']    = $w['author_url'];
		$plugins[ $base ]['PluginURI']    = $w['author_url'];
		return $plugins;
	}

	private static function hiding() {
		return self::active() && ! empty( self::get()['hide_links'] );
	}

	/** Keep only the plugin's own settings link and Deactivate. */
	public static function action_links( $links ) {
		if ( ! self::hiding() ) {
			return $links;
		}
		foreach ( $links as $k => $html ) {
			if ( 'deactivate' === $k || false !== strpos( (string) $html, 'page=' . SC_Admin::PAGE . '"' ) || false !== strpos( (string) $html, 'page=' . SC_Admin::PAGE . "'" ) ) {
				continue;
			}
			if ( false !== stripos( (string) $html, 'freemius' ) || preg_match( '/(upgrade|pricing|account|opt[-_ ]?(in|out)|license|trial|addons|contact)/i', $k . ' ' . $html ) ) {
				unset( $links[ $k ] );
			}
		}
		return $links;
	}

	/** Drop "View details" / "Visit plugin site" links that point to us. */
	public static function row_meta( $meta, $file ) {
		if ( ! self::active() || plugin_basename( SC_FILE ) !== $file ) {
			return $meta;
		}
		return array_values(
			array_filter(
				$meta,
				function ( $m ) {
					return false === stripos( $m, 'getsitecommander.com' ) && false === stripos( $m, 'plugin-install.php' ) && false === stripos( $m, 'freemius' );
				}
			)
		);
	}

	public static function submenu_visible( $visible, $id ) {
		return self::hiding() ? false : $visible;
	}

	public static function freemius_notice( $show, $msg ) {
		return self::hiding() ? false : $show;
	}
}
