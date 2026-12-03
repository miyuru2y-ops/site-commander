<?php
/**
 * Brand memory: the site's voice, rules, call to action and link targets, saved once in
 * WordPress and handed to every AI that connects (in the MCP instructions and as tools).
 *
 * @package SiteCommander
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SC_Brand {

	const OPTION = 'sc_brand';

	public static function fields() {
		return array(
			'voice'    => 'Voice and tone',
			'audience' => 'Audience',
			'do'       => 'Always',
			'dont'     => 'Never',
			'banned'   => 'Banned words (comma separated)',
			'cta'      => 'Call to action',
			'links'    => 'Link targets (one per line: phrase | URL)',
			'notes'    => 'Other notes',
		);
	}

	public static function get() {
		$g = get_option( self::OPTION, array() );
		$g = is_array( $g ) ? $g : array();
		return array_merge( array_fill_keys( array_keys( self::fields() ), '' ), array_intersect_key( $g, self::fields() ) );
	}

	public static function is_set() {
		return (bool) array_filter( self::get() );
	}

	public static function save( array $in ) {
		$g = self::get();
		foreach ( self::fields() as $k => $label ) {
			if ( array_key_exists( $k, $in ) ) {
				$v       = is_array( $in[ $k ] ) ? implode( "\n", $in[ $k ] ) : (string) $in[ $k ];
				$g[ $k ] = mb_substr( sanitize_textarea_field( $v ), 0, 3000 );
			}
		}
		update_option( self::OPTION, $g, false );
		return $g;
	}

	public static function banned_words() {
		return array_values( array_filter( array_map( 'trim', explode( ',', self::get()['banned'] ) ) ) );
	}

	/** Link targets as array( array( 'phrase' => …, 'url' => … ) ). */
	public static function link_targets() {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', self::get()['links'] ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( 2 === count( $parts ) && '' !== $parts[0] && '' !== $parts[1] ) {
				$out[] = array( 'phrase' => $parts[0], 'url' => esc_url_raw( $parts[1] ) );
			}
		}
		return $out;
	}

	/** Short text for the MCP instructions, so every AI sees the guide when it connects. */
	public static function instructions() {
		if ( ! self::is_set() ) {
			return '';
		}
		$lines = array( 'Brand guide set by the site owner. Follow it in everything you write for this site (call get_brand_guide for the full text, check_brand to check a draft):' );
		foreach ( self::get() as $k => $v ) {
			if ( '' !== $v && 'links' !== $k ) {
				$lines[] = '- ' . self::fields()[ $k ] . ': ' . preg_replace( '/\s+/', ' ', mb_substr( $v, 0, 300 ) );
			}
		}
		if ( self::link_targets() ) {
			$lines[] = '- Link targets: link these phrases to the given pages where they fit (see get_brand_guide).';
		}
		return implode( "\n", $lines );
	}

	public static function check( $text ) {
		$plain  = wp_strip_all_tags( (string) $text );
		$issues = array();
		foreach ( self::banned_words() as $w ) {
			if ( preg_match_all( '/(?<![\p{L}\p{N}])' . preg_quote( $w, '/' ) . '(?![\p{L}\p{N}])/iu', $plain, $m ) ) {
				$issues[] = sprintf( 'Banned word "%s" appears %d time(s).', $w, count( $m[0] ) );
			}
		}
		$cta = trim( self::get()['cta'] );
		if ( '' !== $cta && false === mb_stripos( $plain, mb_substr( $cta, 0, 40 ) ) ) {
			$issues[] = 'The call to action is missing: "' . $cta . '".';
		}
		$suggest = array();
		foreach ( self::link_targets() as $l ) {
			if ( false !== mb_stripos( $plain, $l['phrase'] ) && false === strpos( (string) $text, $l['url'] ) ) {
				$suggest[] = sprintf( 'Link "%s" to %s.', $l['phrase'], $l['url'] );
			}
		}
		return array( 'ok' => ! $issues, 'issues' => $issues, 'link_suggestions' => $suggest );
	}

	public static function register_tools() {
		$t = 'SC_Tools';
		$t::add( 'get_brand_guide', array(
			'group'       => 'site',
			'description' => 'Read the brand guide the site owner saved: voice, audience, always/never rules, banned words, call to action and link targets. Follow it when writing for this site.',
			'callback'    => function () {
				return SC_Brand::is_set() ? array_merge( SC_Brand::get(), array( 'link_targets' => SC_Brand::link_targets() ) ) : array( 'note' => 'No brand guide saved yet. The owner can add one in WordPress, or ask you to save one with set_brand_guide.' );
			},
		) );
		$props = array();
		foreach ( self::fields() as $k => $label ) {
			$props[ $k ] = $t::p( 'string', $label . '.' );
		}
		$t::add( 'set_brand_guide', array(
			'group'       => 'site',
			'description' => 'Save or update the brand guide (only the fields you pass change). Use when the owner tells you how the site should sound.',
			'properties'  => $props,
			'write'       => true,
			'callback'    => function ( $a ) {
				SC_Brand::save( (array) $a );
				return array( 'message' => 'Brand guide saved.' );
			},
		) );
		$t::add( 'check_brand', array(
			'group'       => 'content',
			'description' => 'Check a draft (text, or a post by id) against the brand guide: banned words, missing call to action, link targets to add.',
			'properties'  => array(
				'text' => $t::p( 'string', 'Text or HTML to check.' ),
				'id'   => $t::p( 'integer', 'Or a post ID.' ),
			),
			'callback'    => function ( $a ) {
				$text = SC_Tools::str( $a, 'text', '' );
				if ( '' === $text && ! empty( $a['id'] ) ) {
					$p    = get_post( (int) $a['id'] );
					$text = $p ? $p->post_title . "\n" . $p->post_content : '';
				}
				if ( '' === $text ) {
					SC_Tools::fail( 'Pass text or id.' );
				}
				return SC_Brand::check( $text );
			},
		) );
	}
}
