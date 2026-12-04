<?php
/**
 * Bricks and Breakdance: read a page's element tree and change one element's text, links
 * or images without touching the rest of the layout.
 *
 * Bricks keeps each content area as a flat array of elements in post meta
 * (_bricks_page_content_2 etc.); Breakdance keeps a JSON tree in _breakdance_data.
 *
 * @package SiteCommander
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SC_Tools_Visual_Builders {

	const BRICKS_AREAS = array(
		'content' => '_bricks_page_content_2',
		'header'  => '_bricks_page_header_2',
		'footer'  => '_bricks_page_footer_2',
	);

	/** Setting names that hold text, links or images, shown in the summaries. */
	const TEXT_HINTS = '/(^|\.)(text|title|heading|subtitle|content|description|label|html|caption|alt|url|link|href|image|src|buttonText|button_text|placeholder|tag)$/i';

	public static function detect( $post_id ) {
		foreach ( self::BRICKS_AREAS as $meta ) {
			if ( get_post_meta( $post_id, $meta, true ) ) {
				return 'bricks';
			}
		}
		if ( get_post_meta( $post_id, '_breakdance_data', true ) ) {
			return 'breakdance';
		}
		return '';
	}

	public static function register() {
		$t = 'SC_Tools';

		$t::add( 'get_bricks_data', array(
			'group'       => 'content',
			'description' => 'Bricks pages and templates: list the elements (sections, containers, headings, text, buttons, images) with each element id, type and its text, link and image settings. Pass element_id with full=true to see every setting of one element.',
			'properties'  => array(
				'id'         => $t::p( 'integer', 'Page, post or Bricks template ID.' ),
				'area'       => $t::p_enum( array_keys( self::BRICKS_AREAS ), 'Content area. Default content (headers and footers live in Bricks templates).' ),
				'element_id' => $t::p( 'string', 'Only this element.' ),
				'full'       => $t::p( 'boolean', 'Return all settings of element_id. Default false.' ),
			),
			'required'    => array( 'id' ),
			'callback'    => array( __CLASS__, 'get_bricks_data' ),
		) );
		$t::add( 'update_bricks_element', array(
			'group'       => 'content',
			'description' => 'Bricks: change settings of one element by its id (from get_bricks_data), e.g. {"text":"New heading"} or {"link":{"type":"external","url":"https://example.com"}}. Settings are merged into the existing ones (objects merge, other values replace). Can be undone.',
			'properties'  => array(
				'id'         => $t::p( 'integer', 'Page, post or template ID.' ),
				'area'       => $t::p_enum( array_keys( self::BRICKS_AREAS ), 'Default content.' ),
				'element_id' => $t::p( 'string', 'Element id.' ),
				'settings'   => array( 'type' => 'object', 'description' => 'Settings to merge.' ),
			),
			'required'    => array( 'id', 'element_id', 'settings' ),
			'write'       => true,
			'callback'    => array( __CLASS__, 'update_bricks_element' ),
		) );
		$t::add( 'get_breakdance_data', array(
			'group'       => 'content',
			'description' => 'Breakdance pages: list the element tree with each node id, element type and its text, link and image properties (as dot paths such as content.content.text). Pass node_id with full=true to see all properties of one node.',
			'properties'  => array(
				'id'      => $t::p( 'integer', 'Page or post ID.' ),
				'node_id' => $t::p( 'string', 'Only this node.' ),
				'full'    => $t::p( 'boolean', 'Return all properties of node_id. Default false.' ),
			),
			'required'    => array( 'id' ),
			'callback'    => array( __CLASS__, 'get_breakdance_data' ),
		) );
		$t::add( 'update_breakdance_element', array(
			'group'       => 'content',
			'description' => 'Breakdance: change properties of one node by its id. Pass set as dot paths from get_breakdance_data, e.g. {"content.content.text":"New heading","content.content.link.url":"https://example.com"}. Clears the page CSS cache. Can be undone.',
			'properties'  => array(
				'id'      => $t::p( 'integer', 'Page or post ID.' ),
				'node_id' => $t::p( 'string', 'Node id.' ),
				'set'     => array( 'type' => 'object', 'description' => 'Property paths (under the node\'s properties) and their new values.' ),
			),
			'required'    => array( 'id', 'node_id', 'set' ),
			'write'       => true,
			'callback'    => array( __CLASS__, 'update_breakdance_element' ),
		) );
	}

	/* ------------------------------------------------------------ helpers */

	private static function post( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post ) {
			SC_Tools::fail( 'Post not found.' );
		}
		return $post;
	}

	/** Flatten string/number leaves to dot paths (for short summaries). */
	private static function leaves( $value, $prefix = '', array &$out = array(), $all = false ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				self::leaves( $v, '' === $prefix ? (string) $k : $prefix . '.' . $k, $out, $all );
			}
		} elseif ( is_scalar( $value ) && '' !== (string) $value && ( $all || preg_match( self::TEXT_HINTS, $prefix ) ) ) {
			$s            = (string) $value;
			$out[ $prefix ] = $all || mb_strlen( $s ) <= 200 ? $s : mb_substr( wp_strip_all_tags( $s ), 0, 200 ) . '…';
		}
		return $out;
	}

	private static function merge( array $base, array $patch ) {
		foreach ( $patch as $k => $v ) {
			if ( is_array( $v ) && isset( $base[ $k ] ) && is_array( $base[ $k ] ) && array_keys( $v ) !== range( 0, count( $v ) - 1 ) ) {
				$base[ $k ] = self::merge( $base[ $k ], $v );
			} elseif ( null === $v ) {
				unset( $base[ $k ] );
			} else {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}

	/* -------------------------------------------------------------- Bricks */

	private static function bricks_load( $a ) {
		$post = self::post( $a['id'] );
		$area = isset( $a['area'], self::BRICKS_AREAS[ $a['area'] ] ) ? $a['area'] : 'content';
		$els  = get_post_meta( $post->ID, self::BRICKS_AREAS[ $area ], true );
		if ( is_string( $els ) ) {
			$els = json_decode( $els, true );
		}
		if ( ! is_array( $els ) || ! $els ) {
			$found = self::detect( $post->ID );
			SC_Tools::fail( "#{$post->ID} has no Bricks $area data" . ( $found ? " (it uses $found)." : '.' ) . ( 'content' === $area ? '' : ' Headers and footers are stored in Bricks templates: pass the template ID.' ) );
		}
		return array( $post, $area, array_values( $els ) );
	}

	public static function get_bricks_data( $a ) {
		list( $post, $area, $els ) = self::bricks_load( $a );
		$want = SC_Tools::str( $a, 'element_id', '' );
		$out  = array();
		foreach ( $els as $el ) {
			if ( '' !== $want && (string) $el['id'] !== $want ) {
				continue;
			}
			$row = array(
				'id'       => (string) $el['id'],
				'type'     => isset( $el['name'] ) ? $el['name'] : '',
				'parent'   => isset( $el['parent'] ) ? (string) $el['parent'] : '0',
				'children' => isset( $el['children'] ) ? array_map( 'strval', (array) $el['children'] ) : array(),
			);
			if ( ! empty( $el['label'] ) ) {
				$row['label'] = $el['label'];
			}
			$row['settings'] = '' !== $want && SC_Tools::bool( $a, 'full' ) ? ( isset( $el['settings'] ) ? $el['settings'] : array() ) : self::leaves( isset( $el['settings'] ) ? $el['settings'] : array() );
			$out[]           = $row;
		}
		if ( '' !== $want && ! $out ) {
			SC_Tools::fail( "Element $want not found in the $area area." );
		}
		return array( 'id' => $post->ID, 'title' => get_the_title( $post ), 'area' => $area, 'elements' => count( $els ), 'items' => $out );
	}

	public static function update_bricks_element( $a ) {
		list( $post, $area, $els ) = self::bricks_load( $a );
		$want = (string) $a['element_id'];
		$hit  = false;
		foreach ( $els as $i => $el ) {
			if ( (string) $el['id'] === $want ) {
				$els[ $i ]['settings'] = SC_Plugin::clean( self::merge( isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array(), (array) $a['settings'] ) );
				$hit                   = $els[ $i ];
				break;
			}
		}
		if ( ! $hit ) {
			SC_Tools::fail( "Element $want not found in the $area area." );
		}
		update_post_meta( $post->ID, self::BRICKS_AREAS[ $area ], wp_slash( $els ) );
		delete_post_meta( $post->ID, '_bricks_page_css' ); // Bricks rebuilds inline/external CSS on the next load.
		wp_update_post( array( 'ID' => $post->ID ) );
		return array( 'message' => "Updated Bricks element $want ({$hit['name']}) on #{$post->ID}.", 'settings' => self::leaves( $hit['settings'] ) );
	}

	/* ---------------------------------------------------------- Breakdance */

	/** Returns array( post, raw wrapper, tree array, 'nested'|'direct' ). */
	private static function bd_load( $id ) {
		$post = self::post( $id );
		$raw  = get_post_meta( $post->ID, '_breakdance_data', true );
		$wrap = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $wrap ) ) {
			SC_Tools::fail( "#{$post->ID} is not a Breakdance page." );
		}
		if ( isset( $wrap['tree_json_string'] ) ) {
			$tree = json_decode( (string) $wrap['tree_json_string'], true );
			$mode = 'nested';
		} else {
			$tree = $wrap;
			$mode = 'direct';
		}
		$root = isset( $tree['root'] ) ? $tree['root'] : ( isset( $tree['tree'] ) ? $tree['tree'] : null );
		if ( ! is_array( $root ) ) {
			SC_Tools::fail( "Could not read the Breakdance tree of #{$post->ID}." );
		}
		return array( $post, $wrap, $tree, $mode );
	}

	private static function bd_root_key( array $tree ) {
		return isset( $tree['root'] ) ? 'root' : 'tree';
	}

	private static function bd_walk( array $node, $want, $full, array &$out, $depth = 0 ) {
		$type = isset( $node['data']['type'] ) ? (string) $node['data']['type'] : ( isset( $node['type'] ) ? (string) $node['type'] : '' );
		$id   = isset( $node['id'] ) ? (string) $node['id'] : '';
		$prop = isset( $node['data']['properties'] ) && is_array( $node['data']['properties'] ) ? $node['data']['properties'] : array();
		if ( 'root' !== $type && ( '' === $want || $id === $want ) ) {
			$out[] = array(
				'id'         => $id,
				'type'       => preg_replace( '/^EssentialElements\\\\/', '', $type ),
				'depth'      => $depth,
				'properties' => $full && $id === $want ? $prop : self::leaves( $prop ),
			);
		}
		foreach ( isset( $node['children'] ) ? (array) $node['children'] : array() as $child ) {
			if ( is_array( $child ) ) {
				self::bd_walk( $child, $want, $full, $out, $depth + 1 );
			}
		}
	}

	public static function get_breakdance_data( $a ) {
		list( $post, , $tree ) = self::bd_load( $a['id'] );
		$want = SC_Tools::str( $a, 'node_id', '' );
		$out  = array();
		self::bd_walk( $tree[ self::bd_root_key( $tree ) ], $want, SC_Tools::bool( $a, 'full' ), $out );
		if ( '' !== $want && ! $out ) {
			SC_Tools::fail( "Node $want not found." );
		}
		return array( 'id' => $post->ID, 'title' => get_the_title( $post ), 'nodes' => $out );
	}

	private static function bd_patch( array &$node, $want, array $set ) {
		if ( isset( $node['id'] ) && (string) $node['id'] === $want ) {
			if ( ! isset( $node['data']['properties'] ) || ! is_array( $node['data']['properties'] ) ) {
				$node['data']['properties'] = array();
			}
			foreach ( $set as $path => $value ) {
				$ref   = &$node['data']['properties'];
				$parts = explode( '.', (string) $path );
				foreach ( $parts as $i => $part ) {
					if ( $i === count( $parts ) - 1 ) {
						$ref[ $part ] = $value;
					} else {
						if ( ! isset( $ref[ $part ] ) || ! is_array( $ref[ $part ] ) ) {
							$ref[ $part ] = array();
						}
						$ref = &$ref[ $part ];
					}
				}
				unset( $ref );
			}
			return $node;
		}
		if ( ! empty( $node['children'] ) && is_array( $node['children'] ) ) {
			foreach ( $node['children'] as &$child ) {
				if ( is_array( $child ) ) {
					$hit = self::bd_patch( $child, $want, $set );
					if ( $hit ) {
						return $hit;
					}
				}
			}
			unset( $child );
		}
		return null;
	}

	public static function update_breakdance_element( $a ) {
		list( $post, $wrap, $tree, $mode ) = self::bd_load( $a['id'] );
		$set = SC_Plugin::clean( (array) $a['set'] );
		if ( ! $set ) {
			SC_Tools::fail( 'Pass set, e.g. {"content.content.text":"New text"}.' );
		}
		$key = self::bd_root_key( $tree );
		$hit = self::bd_patch( $tree[ $key ], (string) $a['node_id'], $set );
		if ( ! $hit ) {
			SC_Tools::fail( "Node {$a['node_id']} not found." );
		}
		if ( 'nested' === $mode ) {
			$wrap['tree_json_string'] = wp_json_encode( $tree );
		} else {
			$wrap = $tree;
		}
		update_post_meta( $post->ID, '_breakdance_data', wp_slash( wp_json_encode( $wrap ) ) );
		delete_post_meta( $post->ID, '_breakdance_css_cache' );
		delete_post_meta( $post->ID, '_breakdance_css_file_paths_cache' );
		do_action( 'breakdance_clear_cache', $post->ID );
		wp_update_post( array( 'ID' => $post->ID ) );
		return array( 'message' => "Updated Breakdance node {$a['node_id']} on #{$post->ID}.", 'properties' => self::leaves( $hit['data']['properties'] ) );
	}
}
