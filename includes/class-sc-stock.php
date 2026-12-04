<?php
/**
 * Stock photos: search Unsplash (when the owner adds a free Unsplash access key) or
 * Openverse (openly licensed images, no key needed), then import one into the media
 * library with alt text and the photographer's credit.
 *
 * @package SiteCommander
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SC_Stock {

	const KEY_OPTION = 'sc_unsplash_access';

	public static function unsplash_key() {
		return trim( (string) get_option( self::KEY_OPTION, '' ) );
	}

	public static function set_unsplash_key( $key ) {
		$key = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $key );
		if ( '' === $key ) {
			delete_option( self::KEY_OPTION );
		} else {
			update_option( self::KEY_OPTION, $key, false );
		}
	}

	private static function get_json( $url, array $headers = array() ) {
		$res = wp_safe_remote_get( $url, array( 'timeout' => 15, 'headers' => array_merge( array( 'Accept' => 'application/json', 'Accept-Version' => 'v1' ), $headers ) ) );
		if ( is_wp_error( $res ) ) {
			SC_Tools::fail( 'Photo search failed: ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code >= 400 ) {
			SC_Tools::fail( 'Photo search failed (HTTP ' . $code . ')' . ( 401 === $code ? ': the Unsplash access key is not valid.' : '.' ) );
		}
		return is_array( $data ) ? $data : array();
	}

	public static function search( $a ) {
		$q = trim( SC_Tools::str( $a, 'query', '' ) );
		if ( '' === $q ) {
			SC_Tools::fail( 'Pass a query, e.g. "team meeting in a bright office".' );
		}
		$n      = max( 1, min( 30, SC_Tools::int( $a, 'per_page', 12 ) ) );
		$source = SC_Tools::str( $a, 'source', '' );
		$source = $source ? $source : ( self::unsplash_key() ? 'unsplash' : 'openverse' );
		$orient = SC_Tools::str( $a, 'orientation', '' );
		$out    = array();

		if ( 'unsplash' === $source ) {
			if ( ! self::unsplash_key() ) {
				SC_Tools::fail( 'No Unsplash access key is saved. The owner can add a free one in the plugin settings, or search source "openverse".' );
			}
			$args = array( 'query' => $q, 'per_page' => $n, 'content_filter' => 'high' );
			if ( in_array( $orient, array( 'landscape', 'portrait', 'squarish' ), true ) ) {
				$args['orientation'] = $orient;
			}
			$d = self::get_json( add_query_arg( array_map( 'rawurlencode', $args ), 'https://api.unsplash.com/search/photos' ), array( 'Authorization' => 'Client-ID ' . self::unsplash_key() ) );
			foreach ( isset( $d['results'] ) ? $d['results'] : array() as $p ) {
				$out[] = array(
					'id'          => 'unsplash:' . $p['id'],
					'description' => (string) ( $p['alt_description'] ? $p['alt_description'] : $p['description'] ),
					'size'        => $p['width'] . '×' . $p['height'],
					'thumbnail'   => $p['urls']['small'],
					'author'      => $p['user']['name'],
					'license'     => 'Unsplash License',
				);
			}
		} else {
			$args = array( 'q' => $q, 'page_size' => $n, 'license_type' => 'commercial,modification', 'mature' => 'false' );
			if ( in_array( $orient, array( 'landscape', 'portrait', 'squarish' ), true ) ) {
				$args['aspect_ratio'] = 'landscape' === $orient ? 'wide' : ( 'portrait' === $orient ? 'tall' : 'square' );
			}
			$d = self::get_json( add_query_arg( array_map( 'rawurlencode', $args ), 'https://api.openverse.org/v1/images/' ) );
			foreach ( isset( $d['results'] ) ? $d['results'] : array() as $p ) {
				$out[] = array(
					'id'          => 'openverse:' . $p['id'],
					'description' => (string) $p['title'],
					'size'        => ( isset( $p['width'] ) ? $p['width'] : '?' ) . '×' . ( isset( $p['height'] ) ? $p['height'] : '?' ),
					'thumbnail'   => isset( $p['thumbnail'] ) ? $p['thumbnail'] : $p['url'],
					'author'      => isset( $p['creator'] ) ? $p['creator'] : '',
					'license'     => strtoupper( 'cc0' === $p['license'] || 'pdm' === $p['license'] ? $p['license'] : 'CC ' . $p['license'] . ' ' . $p['license_version'] ),
				);
			}
		}
		return array(
			'source'  => $source,
			'results' => $out,
			'note'    => $out ? 'Import one with import_stock_photo (id). The credit is added to the image caption.' : 'No photos found. Try simpler words.',
		);
	}

	public static function import( $a ) {
		$id = SC_Tools::str( $a, 'id', '' );
		if ( ! preg_match( '/^(unsplash|openverse):([A-Za-z0-9_\-]+)$/', $id, $m ) ) {
			SC_Tools::fail( 'Pass an id from search_stock_photos, like "unsplash:abc123".' );
		}
		list( , $source, $ref ) = $m;
		if ( 'unsplash' === $source ) {
			if ( ! self::unsplash_key() ) {
				SC_Tools::fail( 'No Unsplash access key is saved.' );
			}
			$auth = array( 'Authorization' => 'Client-ID ' . self::unsplash_key() );
			$p    = self::get_json( 'https://api.unsplash.com/photos/' . rawurlencode( $ref ), $auth );
			self::get_json( $p['links']['download_location'], $auth ); // Required by Unsplash: counts the download.
			$url     = add_query_arg( array( 'w' => SC_Tools::int( $a, 'max_width', 2000 ), 'fm' => 'jpg', 'q' => 80 ), $p['urls']['raw'] );
			$alt     = (string) ( $p['alt_description'] ? $p['alt_description'] : $p['description'] );
			$utm     = '?utm_source=' . rawurlencode( sanitize_title( get_bloginfo( 'name' ) ) ) . '&utm_medium=referral';
			$caption = sprintf( 'Photo by <a href="%s">%s</a> on <a href="%s">Unsplash</a>', esc_url( $p['user']['links']['html'] . $utm ), esc_html( $p['user']['name'] ), esc_url( 'https://unsplash.com/' . $utm ) );
			$file    = 'unsplash-' . sanitize_title( $alt ? mb_substr( $alt, 0, 50 ) : $ref ) . '.jpg';
		} else {
			$p   = self::get_json( 'https://api.openverse.org/v1/images/' . rawurlencode( $ref ) . '/' );
			$url = $p['url'];
			$alt = (string) $p['title'];
			$lic = 'cc0' === $p['license'] || 'pdm' === $p['license'] ? strtoupper( $p['license'] ) : 'CC ' . strtoupper( $p['license'] ) . ' ' . $p['license_version'];
			$caption = sprintf(
				'"%s" by %s, %s',
				esc_html( $p['title'] ),
				! empty( $p['creator_url'] ) ? '<a href="' . esc_url( $p['creator_url'] ) . '">' . esc_html( $p['creator'] ) . '</a>' : esc_html( (string) $p['creator'] ),
				! empty( $p['license_url'] ) ? '<a href="' . esc_url( $p['license_url'] ) . '">' . esc_html( $lic ) . '</a>' : esc_html( $lic )
			);
			$ext  = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
			$file = 'photo-' . sanitize_title( $alt ? mb_substr( $alt, 0, 50 ) : $ref ) . '.' . ( in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp', 'gif' ), true ) ? $ext : 'jpg' );
		}
		$alt = SC_Tools::str( $a, 'alt', $alt );
		$post_id = SC_Tools::int( $a, 'attach_to' );
		$att     = SC_Tools_Media::sideload_url( $url, $post_id, $alt ? mb_substr( $alt, 0, 100 ) : null, $alt );
		wp_update_post( array( 'ID' => $att, 'post_excerpt' => $caption, 'post_name' => sanitize_title( pathinfo( $file, PATHINFO_FILENAME ) ) ) );
		update_post_meta( $att, '_sc_photo_source', array( 'source' => $source, 'id' => $ref, 'page' => 'unsplash' === $source ? $p['links']['html'] : $p['foreign_landing_url'] ) );
		if ( $post_id && SC_Tools::bool( $a, 'set_featured' ) ) {
			set_post_thumbnail( $post_id, $att );
		}
		return array(
			'message' => "Imported photo as media #$att with alt text and the credit in its caption" . ( $post_id && SC_Tools::bool( $a, 'set_featured' ) ? ", and set it as the featured image of #$post_id." : '.' ),
			'id'      => $att,
			'url'     => wp_get_attachment_url( $att ),
			'credit'  => wp_strip_all_tags( $caption ),
		);
	}

	public static function register_tools() {
		$t = 'SC_Tools';
		$t::add( 'search_stock_photos', array(
			'group'       => 'media',
			'description' => 'Search free stock photos: Unsplash if the owner saved an Unsplash access key, otherwise Openverse (openly licensed images that allow commercial use). Returns ids, descriptions, sizes, authors and thumbnails.',
			'properties'  => array(
				'query'       => $t::p( 'string', 'What the photo should show, in plain words.' ),
				'source'      => $t::p_enum( array( 'unsplash', 'openverse' ), 'Default: Unsplash when a key is saved, else Openverse.' ),
				'orientation' => $t::p_enum( array( 'landscape', 'portrait', 'squarish' ), 'Optional.' ),
				'per_page'    => $t::p( 'integer', 'Default 12, max 30.' ),
			),
			'required'    => array( 'query' ),
			'callback'    => array( __CLASS__, 'search' ),
		) );
		$t::add( 'import_stock_photo', array(
			'group'       => 'media',
			'description' => 'Import a photo from search_stock_photos into the media library, with alt text and the photographer credit in the caption. Optionally attach it to a post and set it as the featured image.',
			'properties'  => array(
				'id'           => $t::p( 'string', 'Photo id from search_stock_photos, e.g. "unsplash:abc123".' ),
				'alt'          => $t::p( 'string', 'Alt text. Default: the photo description.' ),
				'attach_to'    => $t::p( 'integer', 'Post ID to attach it to.' ),
				'set_featured' => $t::p( 'boolean', 'Make it the featured image of attach_to.' ),
				'max_width'    => $t::p( 'integer', 'Unsplash only: download width in pixels. Default 2000.' ),
			),
			'required'    => array( 'id' ),
			'write'       => true,
			'callback'    => array( __CLASS__, 'import' ),
		) );
	}
}
