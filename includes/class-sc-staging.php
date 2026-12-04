<?php
/**
 * Staging preview: the AI edits a hidden copy of a page, the owner opens a private preview
 * link, and only "apply" copies the changes onto the live page (with undo).
 *
 * @package SiteCommander
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SC_Staging {

	const OF    = '_sc_staged_of';
	const TOKEN = '_sc_stage_token';

	public static function init() {
		add_filter( 'request', array( __CLASS__, 'preview_request' ) );
	}

	/** The private preview link: ?sc_stage=<copy id>&sc_preview=<token>. */
	public static function preview_url( $copy_id ) {
		// "sc_preview", not "sc_token": some hosting firewalls block any URL with a parameter named like that.
		return add_query_arg( array( 'sc_stage' => (int) $copy_id, 'sc_preview' => get_post_meta( $copy_id, self::TOKEN, true ) ), home_url( '/' ) );
	}

	private static function requested_copy() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only preview; the token is the check.
		$id    = isset( $_GET['sc_stage'] ) ? absint( $_GET['sc_stage'] ) : 0;
		$token = isset( $_GET['sc_preview'] ) ? sanitize_text_field( wp_unslash( $_GET['sc_preview'] ) ) : ( isset( $_GET['sc_token'] ) ? sanitize_text_field( wp_unslash( $_GET['sc_token'] ) ) : '' );
		// phpcs:enable
		if ( ! $id || strlen( $token ) < 20 ) {
			return null;
		}
		$p    = get_post( $id );
		$real = $p ? (string) get_post_meta( $id, self::TOKEN, true ) : '';
		return ( $p && 'draft' === $p->post_status && '' !== $real && hash_equals( $real, $token ) ) ? $p : null;
	}

	/** Swap the main request for the staged copy (before WordPress parses it, so templates match). */
	public static function preview_request( $vars ) {
		if ( is_admin() ) {
			return $vars;
		}
		$p = self::requested_copy();
		if ( ! $p ) {
			return $vars;
		}
		$vars = 'page' === $p->post_type
			? array( 'page_id' => $p->ID, 'post_status' => 'draft' )
			: array( 'p' => $p->ID, 'post_type' => $p->post_type, 'post_status' => 'draft' );
		$id   = $p->ID;
		add_filter(
			'posts_results',
			function ( $posts ) use ( $id ) {
				foreach ( $posts as $post ) {
					if ( (int) $post->ID === $id ) {
						$post->post_status = 'publish'; // Shown read-only for this request only.
					}
				}
				return $posts;
			}
		);
		add_filter( 'redirect_canonical', '__return_false' );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		add_action( 'send_headers', 'nocache_headers' );
		return $vars;
	}

	private static function copy_meta( $from, $to, $skip_protected_keys = array() ) {
		$skip = array_merge( array( '_edit_lock', '_edit_last', '_wp_old_slug', self::OF, self::TOKEN ), $skip_protected_keys );
		foreach ( array_keys( (array) get_post_meta( $to ) ) as $k ) {
			if ( ! in_array( $k, $skip, true ) ) {
				delete_post_meta( $to, $k );
			}
		}
		foreach ( (array) get_post_meta( $from ) as $k => $vals ) {
			if ( in_array( $k, $skip, true ) ) {
				continue;
			}
			foreach ( $vals as $v ) {
				add_post_meta( $to, $k, wp_slash( maybe_unserialize( $v ) ) );
			}
		}
		foreach ( get_object_taxonomies( get_post_type( $from ) ) as $tax ) {
			$terms = wp_get_object_terms( $from, $tax, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) ) {
				wp_set_object_terms( $to, $terms, $tax );
			}
		}
	}

	public static function create( $a ) {
		$orig = get_post( (int) $a['id'] );
		if ( ! $orig || ! in_array( $orig->post_status, array( 'publish', 'private', 'future' ), true ) ) {
			SC_Tools::fail( 'Stage only published pages or posts (a draft can be edited directly).' );
		}
		foreach ( self::all() as $c ) {
			if ( (int) $c['of'] === $orig->ID ) {
				SC_Tools::fail( "This page already has a staged copy (#{$c['id']}). Edit that one, or apply or discard it first." );
			}
		}
		SC_Plugin::raw_html( true );
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => $orig->post_type,
					'post_title'   => $orig->post_title,
					'post_content' => $orig->post_content,
					'post_excerpt' => $orig->post_excerpt,
					'post_status'  => 'draft',
					'post_parent'  => $orig->post_parent,
					'menu_order'   => $orig->menu_order,
					'post_author'  => $orig->post_author,
				)
			),
			true
		);
		SC_Plugin::raw_html( false );
		if ( is_wp_error( $id ) ) {
			SC_Tools::fail( $id->get_error_message() );
		}
		self::copy_meta( $orig->ID, $id );
		update_post_meta( $id, self::OF, $orig->ID );
		update_post_meta( $id, self::TOKEN, wp_generate_password( 32, false, false ) );
		return array(
			'message'     => "Staged copy #$id of \"{$orig->post_title}\" created. Edit #$id with the normal tools (update_content, update_block, update_elementor_element …), then share the preview link and call apply_staged_copy when the owner approves.",
			'id'          => (int) $id,
			'of'          => $orig->ID,
			'preview_url' => self::preview_url( $id ),
		);
	}

	private static function copy_post( $id ) {
		$c = get_post( (int) $id );
		if ( ! $c || ! get_post_meta( $c->ID, self::OF, true ) ) {
			SC_Tools::fail( "#$id is not a staged copy. Use list_staged_copies." );
		}
		return $c;
	}

	public static function apply( $a ) {
		$c    = self::copy_post( $a['id'] );
		$orig = get_post( (int) get_post_meta( $c->ID, self::OF, true ) );
		if ( ! $orig ) {
			SC_Tools::fail( 'The original page no longer exists.' );
		}
		SC_Plugin::raw_html( true );
		$r = wp_update_post(
			wp_slash(
				array(
					'ID'           => $orig->ID,
					'post_title'   => $c->post_title,
					'post_content' => $c->post_content,
					'post_excerpt' => $c->post_excerpt,
				)
			),
			true
		);
		SC_Plugin::raw_html( false );
		if ( is_wp_error( $r ) ) {
			SC_Tools::fail( $r->get_error_message() );
		}
		self::copy_meta( $c->ID, $orig->ID );
		wp_trash_post( $c->ID );
		if ( class_exists( '\Elementor\Plugin' ) ) {
			delete_post_meta( $orig->ID, '_elementor_css' );
		}
		return array( 'message' => "Applied the staged changes to \"{$orig->post_title}\" (#{$orig->ID}) and removed the copy.", 'id' => $orig->ID, 'link' => get_permalink( $orig ) );
	}

	public static function discard( $a ) {
		$c = self::copy_post( $a['id'] );
		wp_trash_post( $c->ID );
		return array( 'message' => "Staged copy #{$c->ID} discarded. The live page was not changed." );
	}

	public static function all() {
		$ids = get_posts( array( 'post_type' => 'any', 'post_status' => 'draft', 'numberposts' => 50, 'fields' => 'ids', 'meta_key' => self::OF ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$out = array();
		foreach ( (array) $ids as $id ) {
			$of    = (int) get_post_meta( $id, self::OF, true );
			$out[] = array( 'id' => (int) $id, 'of' => $of, 'title' => get_the_title( $of ), 'modified' => get_post_field( 'post_modified', $id ), 'preview_url' => self::preview_url( $id ) );
		}
		return $out;
	}

	public static function register_tools() {
		$t = 'SC_Tools';
		$t::add( 'create_staged_copy', array(
			'group'       => 'content',
			'description' => 'Make a hidden copy of a live page or post to try big changes safely. Edit the copy with the normal tools, give the owner its private preview_url, then apply_staged_copy (or discard_staged_copy).',
			'properties'  => array( 'id' => $t::p( 'integer', 'Live page/post ID.' ) ),
			'required'    => array( 'id' ),
			'write'       => true,
			'callback'    => array( __CLASS__, 'create' ),
		) );
		$t::add( 'list_staged_copies', array(
			'group'       => 'content',
			'description' => 'List staged copies waiting to be applied or discarded, with their preview links.',
			'callback'    => array( __CLASS__, 'all' ),
		) );
		$t::add( 'apply_staged_copy', array(
			'group'       => 'content',
			'description' => 'Copy a staged copy\'s title, content, builder data and fields onto the live page, then remove the copy. Can be undone.',
			'properties'  => array( 'id' => $t::p( 'integer', 'Staged copy ID.' ) ),
			'required'    => array( 'id' ),
			'write'       => true,
			'callback'    => array( __CLASS__, 'apply' ),
		) );
		$t::add( 'discard_staged_copy', array(
			'group'       => 'content',
			'description' => 'Throw away a staged copy without changing the live page.',
			'properties'  => array( 'id' => $t::p( 'integer', 'Staged copy ID.' ) ),
			'required'    => array( 'id' ),
			'write'       => true,
			'callback'    => array( __CLASS__, 'discard' ),
		) );
	}
}
