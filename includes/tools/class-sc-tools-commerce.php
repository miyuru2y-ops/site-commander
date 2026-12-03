<?php
/**
 * WooCommerce tools (only listed when WooCommerce is active).
 *
 * @package SiteCommander
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SC_Tools_Commerce {

	public static function register() {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$t = 'SC_Tools';

		$product_props = array(
			'name'              => $t::p( 'string', 'Product name.' ),
			'description'       => $t::p( 'string', 'Long description (HTML).' ),
			'short_description' => $t::p( 'string', 'Short description (HTML).' ),
			'regular_price'     => $t::p( 'string', 'Regular price, e.g. "49.90".' ),
			'sale_price'        => $t::p( 'string', 'Sale price. Empty string removes the sale.' ),
			'sku'               => $t::p( 'string', 'SKU.' ),
			'stock_quantity'    => $t::p( 'integer', 'Stock (turns on stock management).' ),
			'stock_status'      => $t::p_enum( array( 'instock', 'outofstock', 'onbackorder' ), 'Stock status.' ),
			'status'            => $t::p_enum( array( 'publish', 'draft', 'pending', 'private' ), 'Status.' ),
			'categories'        => $t::p_list( 'Product category names (created if missing).' ),
			'tags'              => $t::p_list( 'Product tag names.' ),
			'image'             => array( 'type' => array( 'integer', 'string' ), 'description' => 'Main image: attachment ID or URL.' ),
			'gallery'           => array( 'type' => 'array', 'items' => array( 'type' => array( 'integer', 'string' ) ), 'description' => 'Gallery images: IDs or URLs.' ),
			'weight'            => $t::p( 'string', 'Weight.' ),
			'featured'          => $t::p( 'boolean', 'Featured product.' ),
			'seo'               => array( 'type' => 'object', 'description' => 'SEO fields: title, description, focus_keyword.' ),
		);

		$t::add( 'list_products', array(
			'group'       => 'commerce',
			'description' => 'List or search WooCommerce products with price, stock and status.',
			'properties'  => array(
				'search'       => $t::p( 'string', 'Search text.' ),
				'category'     => $t::p( 'string', 'Category slug.' ),
				'stock_status' => $t::p_enum( array( 'instock', 'outofstock', 'onbackorder' ), 'Filter by stock.' ),
				'per_page'     => $t::p( 'integer', 'Default 30.' ),
				'page'         => $t::p( 'integer', 'Default 1.' ),
			),
			'callback'    => array( __CLASS__, 'list_products' ),
		) );

		$t::add( 'save_product', array(
			'group'       => 'commerce',
			'description' => 'Create a simple product (no id) or update any product: name, descriptions, prices/sale, SKU, stock, categories, images, SEO.',
			'properties'  => array_merge( array( 'id' => $t::p( 'integer', 'Product ID to update.' ) ), $product_props ),
			'write'       => true,
			'callback'    => array( __CLASS__, 'save_product' ),
		) );

		$t::add( 'list_orders', array(
			'group'       => 'commerce',
			'description' => 'List recent WooCommerce orders (number, status, total, date, items).',
			'properties'  => array(
				'status'   => $t::p( 'string', 'e.g. processing, completed, on-hold. Default any.' ),
				'per_page' => $t::p( 'integer', 'Default 20.' ),
			),
			'callback'    => array( __CLASS__, 'list_orders' ),
		) );

		$t::add( 'update_order_status', array(
			'group'       => 'commerce',
			'description' => 'Change an order\'s status (e.g. processing → completed) with an optional order note. Customers may be emailed by WooCommerce.',
			'properties'  => array(
				'id'     => $t::p( 'integer', 'Order ID.' ),
				'status' => $t::p( 'string', 'New status: pending, processing, on-hold, completed, cancelled, refunded.' ),
				'note'   => $t::p( 'string', 'Order note.' ),
			),
			'required'    => array( 'id', 'status' ),
			'write'       => true,
			'callback'    => array( __CLASS__, 'update_order_status' ),
		) );
		// @pro-start
		self::register_more( $t );
		// @pro-end
	}

	private static function format( $p ) {
		return array(
			'id'            => $p->get_id(),
			'name'          => $p->get_name(),
			'type'          => $p->get_type(),
			'status'        => $p->get_status(),
			'sku'           => $p->get_sku(),
			'price'         => $p->get_price(),
			'regular_price' => $p->get_regular_price(),
			'sale_price'    => $p->get_sale_price(),
			'stock_status'  => $p->get_stock_status(),
			'stock'         => $p->get_stock_quantity(),
			'link'          => $p->get_permalink(),
		);
	}

	public static function list_products( $a ) {
		$args = array(
			'limit'    => min( 100, SC_Tools::int( $a, 'per_page', 30 ) ),
			'page'     => max( 1, SC_Tools::int( $a, 'page', 1 ) ),
			'status'   => array( 'publish', 'draft', 'pending', 'private' ),
			'paginate' => true,
		);
		if ( $s = SC_Tools::str( $a, 'search' ) ) {
			$args['s'] = $s;
		}
		if ( $c = SC_Tools::str( $a, 'category' ) ) {
			$args['category'] = array( $c );
		}
		if ( $st = SC_Tools::str( $a, 'stock_status' ) ) {
			$args['stock_status'] = $st;
		}
		$res = wc_get_products( $args );
		return array( 'total' => $res->total, 'items' => array_map( array( __CLASS__, 'format' ), $res->products ) );
	}

	private static function image_id( $v, $pid ) {
		return is_numeric( $v ) ? (int) $v : SC_Tools_Media::sideload_url( (string) $v, $pid );
	}

	public static function save_product( $a ) {
		$id = SC_Tools::int( $a, 'id' );
		if ( $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				SC_Tools::fail( 'Product not found.' );
			}
		} else {
			if ( empty( $a['name'] ) ) {
				SC_Tools::fail( 'name is required for a new product.' );
			}
			$p = new WC_Product_Simple();
			$p->set_status( 'draft' );
		}
		$setters = array(
			'name'              => 'set_name',
			'description'       => 'set_description',
			'short_description' => 'set_short_description',
			'regular_price'     => 'set_regular_price',
			'sale_price'        => 'set_sale_price',
			'sku'               => 'set_sku',
			'stock_status'      => 'set_stock_status',
			'status'            => 'set_status',
			'weight'            => 'set_weight',
		);
		try {
			foreach ( $setters as $k => $m ) {
				if ( isset( $a[ $k ] ) ) {
					$p->$m( (string) $a[ $k ] );
				}
			}
			if ( isset( $a['stock_quantity'] ) ) {
				$p->set_manage_stock( true );
				$p->set_stock_quantity( (int) $a['stock_quantity'] );
			}
			if ( isset( $a['featured'] ) ) {
				$p->set_featured( SC_Tools::bool( $a, 'featured' ) );
			}
		} catch ( WC_Data_Exception $e ) {
			SC_Tools::fail( $e->getMessage() );
		}
		$pid = $p->save();
		if ( isset( $a['categories'] ) ) {
			$ids = array();
			foreach ( (array) SC_Tools::arr( $a, 'categories' ) as $c ) {
				$ids[] = SC_Tools_Content::term_id( $c, 'product_cat' );
			}
			$p->set_category_ids( array_filter( $ids ) );
		}
		if ( isset( $a['tags'] ) ) {
			$ids = array();
			foreach ( (array) SC_Tools::arr( $a, 'tags' ) as $c ) {
				$ids[] = SC_Tools_Content::term_id( $c, 'product_tag' );
			}
			$p->set_tag_ids( array_filter( $ids ) );
		}
		if ( ! empty( $a['image'] ) ) {
			$p->set_image_id( self::image_id( $a['image'], $pid ) );
		}
		if ( isset( $a['gallery'] ) ) {
			$g = array();
			foreach ( (array) $a['gallery'] as $img ) {
				$g[] = self::image_id( $img, $pid );
			}
			$p->set_gallery_image_ids( $g );
		}
		$p->save();
		if ( ! empty( $a['seo'] ) && is_array( $a['seo'] ) ) {
			SC_Tools_SEO::apply_seo( $pid, $a['seo'] );
		}
		$out            = self::format( $p );
		$out['message'] = ( $id ? 'Updated' : 'Created' ) . " product #$pid.";
		return $out;
	}

	public static function list_orders( $a ) {
		$args = array( 'limit' => min( 100, SC_Tools::int( $a, 'per_page', 20 ) ), 'orderby' => 'date', 'order' => 'DESC' );
		if ( $s = SC_Tools::str( $a, 'status' ) ) {
			$args['status'] = $s;
		}
		return array_map(
			function ( $o ) {
				$items = array();
				foreach ( $o->get_items() as $it ) {
					$items[] = $it->get_quantity() . '× ' . $it->get_name();
				}
				return array(
					'id'       => $o->get_id(),
					'number'   => $o->get_order_number(),
					'status'   => $o->get_status(),
					'total'    => $o->get_total() . ' ' . $o->get_currency(),
					'date'     => $o->get_date_created() ? $o->get_date_created()->date( 'Y-m-d H:i' ) : null,
					'customer' => trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ),
					'items'    => $items,
				);
			},
			wc_get_orders( $args )
		);
	}

	public static function update_order_status( $a ) {
		$o = wc_get_order( (int) $a['id'] );
		if ( ! $o ) {
			SC_Tools::fail( 'Order not found.' );
		}
		$status = preg_replace( '/^wc-/', '', (string) $a['status'] );
		if ( ! array_key_exists( 'wc-' . $status, wc_get_order_statuses() ) ) {
			SC_Tools::fail( "Unknown order status '$status'." );
		}
		$o->update_status( $status, SC_Tools::str( $a, 'note', '' ), true );
		return array( 'message' => "Order #{$o->get_order_number()} is now $status." );
	}

	// @pro-start
	private static function register_more( $t ) {
		$t::add( 'get_order', array(
			'group'       => 'commerce',
			'description' => 'Full details of one order: items, totals, addresses, payment, notes and refunds.',
			'properties'  => array( 'id' => $t::p( 'integer', 'Order ID.' ) ),
			'required'    => array( 'id' ),
			'callback'    => array( __CLASS__, 'get_order' ),
		) );
		$t::add( 'add_order_note', array(
			'group'       => 'commerce',
			'description' => 'Add a note to an order. customer_note true also e-mails it to the customer.',
			'properties'  => array(
				'id'            => $t::p( 'integer', 'Order ID.' ),
				'note'          => $t::p( 'string', 'Note text.' ),
				'customer_note' => $t::p( 'boolean', 'Send to the customer. Default false (private note).' ),
			),
			'required'    => array( 'id', 'note' ),
			'write'       => true,
			'callback'    => array( __CLASS__, 'add_order_note' ),
		) );
		$t::add( 'refund_order', array(
			'group'       => 'commerce',
			'description' => 'Record a refund on an order. By default it only records it in WooCommerce; refund_payment true also sends the money back through the payment gateway (cannot be undone). Always confirm the amount with the owner first.',
			'properties'  => array(
				'id'             => $t::p( 'integer', 'Order ID.' ),
				'amount'         => $t::p( 'string', 'Amount to refund, e.g. "19.90". Default: the full remaining amount.' ),
				'reason'         => $t::p( 'string', 'Reason (shown in the order).' ),
				'restock'        => $t::p( 'boolean', 'Put the items back in stock (full refunds only). Default false.' ),
				'refund_payment' => $t::p( 'boolean', 'Also refund through the payment gateway. Default false.' ),
			),
			'required'    => array( 'id' ),
			'write'       => true,
			'destructive' => true,
			'callback'    => array( __CLASS__, 'refund_order' ),
		) );
		$t::add( 'list_coupons', array(
			'group'       => 'commerce',
			'description' => 'List coupons with type, amount, usage and expiry.',
			'properties'  => array( 'search' => $t::p( 'string', 'Code contains.' ) ),
			'callback'    => array( __CLASS__, 'list_coupons' ),
		) );
		$t::add( 'save_coupon', array(
			'group'       => 'commerce',
			'description' => 'Create a coupon (no id) or change one: code, percent/fixed discount, expiry, usage limits, minimum spend, free shipping, products.',
			'properties'  => array(
				'id'                 => $t::p( 'integer', 'Coupon ID to change.' ),
				'code'               => $t::p( 'string', 'Coupon code.' ),
				'discount_type'      => $t::p_enum( array( 'percent', 'fixed_cart', 'fixed_product' ), 'Default percent.' ),
				'amount'             => $t::p( 'string', 'Discount amount, e.g. "15".' ),
				'expires'            => $t::p( 'string', 'Expiry date YYYY-MM-DD. Empty string removes it.' ),
				'usage_limit'        => $t::p( 'integer', 'Total uses allowed (0 = unlimited).' ),
				'usage_limit_per_user' => $t::p( 'integer', 'Uses per customer (0 = unlimited).' ),
				'minimum_amount'     => $t::p( 'string', 'Minimum spend.' ),
				'individual_use'     => $t::p( 'boolean', 'Cannot be combined with other coupons.' ),
				'free_shipping'      => $t::p( 'boolean', 'Grants free shipping.' ),
				'product_ids'        => $t::p_list( 'Only these product IDs.', 'integer' ),
				'description'        => $t::p( 'string', 'Internal description.' ),
				'status'             => $t::p_enum( array( 'publish', 'draft' ), 'Default publish.' ),
			),
			'write'       => true,
			'callback'    => array( __CLASS__, 'save_coupon' ),
		) );
		$t::add( 'list_variations', array(
			'group'       => 'commerce',
			'description' => 'List the variations of a variable product (attributes, price, stock).',
			'properties'  => array( 'product_id' => $t::p( 'integer', 'Variable product ID.' ) ),
			'required'    => array( 'product_id' ),
			'callback'    => array( __CLASS__, 'list_variations' ),
		) );
		$t::add( 'save_variation', array(
			'group'       => 'commerce',
			'description' => 'Change a variation (variation_id) or add one to a variable product: attributes (e.g. {"size":"L"}), prices, SKU, stock.',
			'properties'  => array(
				'product_id'     => $t::p( 'integer', 'Parent variable product ID.' ),
				'variation_id'   => $t::p( 'integer', 'Variation to change. Omit to add a new one.' ),
				'attributes'     => array( 'type' => 'object', 'description' => 'Attribute values, e.g. {"pa_color":"blue"} or {"size":"L"}.' ),
				'regular_price'  => $t::p( 'string', 'Regular price.' ),
				'sale_price'     => $t::p( 'string', 'Sale price. Empty string removes it.' ),
				'sku'            => $t::p( 'string', 'SKU.' ),
				'stock_quantity' => $t::p( 'integer', 'Stock (turns on stock management).' ),
				'stock_status'   => $t::p_enum( array( 'instock', 'outofstock', 'onbackorder' ), 'Stock status.' ),
				'enabled'        => $t::p( 'boolean', 'Enabled for sale. Default true.' ),
			),
			'required'    => array( 'product_id' ),
			'write'       => true,
			'callback'    => array( __CLASS__, 'save_variation' ),
		) );
		$t::add( 'bulk_update_prices', array(
			'group'       => 'commerce',
			'description' => 'Raise or lower prices by a percentage for a category or a list of products, or start/end a sale. Dry run by default: shows old and new prices first. Pass dry_run false to apply (can be undone).',
			'properties'  => array(
				'category' => $t::p( 'string', 'Category slug. Omit to use ids (or all products).' ),
				'ids'      => $t::p_list( 'Product IDs.', 'integer' ),
				'percent'  => $t::p( 'number', 'Change in percent: 10 = +10 %, -15 = -15 %.' ),
				'target'   => $t::p_enum( array( 'regular', 'sale', 'end_sale' ), 'regular: change the regular price. sale: set a sale price that much below the regular price (percent as a positive discount). end_sale: remove sale prices. Default regular.' ),
				'round'    => $t::p( 'number', 'Round to this ending, e.g. 0.90 makes 23.47 → 22.90/23.90. Optional.' ),
				'dry_run'  => $t::p( 'boolean', 'Default true.' ),
			),
			'write'       => true,
			'callback'    => array( __CLASS__, 'bulk_update_prices' ),
		) );
		$t::add( 'stock_report', array(
			'group'       => 'commerce',
			'description' => 'Products and variations that are out of stock, on backorder or at/below the low-stock level.',
			'properties'  => array( 'threshold' => $t::p( 'integer', 'Low-stock level. Default: the WooCommerce setting.' ) ),
			'callback'    => array( __CLASS__, 'stock_report' ),
		) );
		$t::add( 'sales_report', array(
			'group'       => 'commerce',
			'description' => 'Sales for a period: revenue, orders, average order, refunds, best-selling products and daily totals.',
			'properties'  => array(
				'days' => $t::p( 'integer', 'Last N days. Default 30.' ),
				'from' => $t::p( 'string', 'Or a start date YYYY-MM-DD.' ),
				'to'   => $t::p( 'string', 'End date YYYY-MM-DD (with from).' ),
			),
			'callback'    => array( __CLASS__, 'sales_report' ),
		) );
		$t::add( 'list_customers', array(
			'group'       => 'commerce',
			'description' => 'List customers with order count, total spent and last order date.',
			'properties'  => array(
				'search'   => $t::p( 'string', 'Name or e-mail contains.' ),
				'orderby'  => $t::p_enum( array( 'registered', 'total_spent' ), 'Default registered (newest first).' ),
				'per_page' => $t::p( 'integer', 'Default 30, max 100.' ),
			),
			'callback'    => array( __CLASS__, 'list_customers' ),
		) );
		$t::add( 'save_product_category', array(
			'group'       => 'commerce',
			'description' => 'Create or change a product category: name, slug, parent, description, image.',
			'properties'  => array(
				'id'          => $t::p( 'integer', 'Category term ID to change.' ),
				'name'        => $t::p( 'string', 'Name.' ),
				'slug'        => $t::p( 'string', 'Slug.' ),
				'parent'      => $t::p( 'string', 'Parent category name, slug or ID.' ),
				'description' => $t::p( 'string', 'Description (HTML).' ),
				'image'       => array( 'type' => array( 'integer', 'string' ), 'description' => 'Image: attachment ID or URL.' ),
			),
			'write'       => true,
			'callback'    => array( __CLASS__, 'save_product_category' ),
		) );
	}

	private static function order( $id ) {
		$o = wc_get_order( (int) $id );
		if ( ! $o || is_a( $o, 'WC_Order_Refund' ) ) {
			SC_Tools::fail( 'Order not found.' );
		}
		return $o;
	}

	public static function get_order( $a ) {
		$o     = self::order( $a['id'] );
		$items = array();
		foreach ( $o->get_items() as $item_id => $it ) {
			$items[] = array(
				'item_id'      => $item_id,
				'product_id'   => $it->get_product_id(),
				'variation_id' => $it->get_variation_id(),
				'name'         => $it->get_name(),
				'quantity'     => $it->get_quantity(),
				'total'        => $it->get_total(),
			);
		}
		$notes = array();
		foreach ( wc_get_order_notes( array( 'order_id' => $o->get_id(), 'limit' => 20 ) ) as $n ) {
			$notes[] = array( 'date' => $n->date_created ? $n->date_created->date( 'Y-m-d H:i' ) : '', 'note' => wp_strip_all_tags( $n->content ), 'to_customer' => (bool) $n->customer_note );
		}
		$refunds = array();
		foreach ( $o->get_refunds() as $r ) {
			$refunds[] = array( 'id' => $r->get_id(), 'amount' => $r->get_amount(), 'reason' => $r->get_reason() );
		}
		return array(
			'id'             => $o->get_id(),
			'number'         => $o->get_order_number(),
			'status'         => $o->get_status(),
			'date'           => $o->get_date_created() ? $o->get_date_created()->date( 'Y-m-d H:i' ) : null,
			'currency'       => $o->get_currency(),
			'subtotal'       => $o->get_subtotal(),
			'shipping'       => $o->get_shipping_total(),
			'tax'            => $o->get_total_tax(),
			'discount'       => $o->get_discount_total(),
			'total'          => $o->get_total(),
			'refunded'       => $o->get_total_refunded(),
			'payment_method' => $o->get_payment_method_title(),
			'coupons'        => $o->get_coupon_codes(),
			'billing'        => $o->get_address( 'billing' ),
			'shipping_to'    => $o->get_address( 'shipping' ),
			'customer_note'  => $o->get_customer_note(),
			'items'          => $items,
			'notes'          => $notes,
			'refunds'        => $refunds,
			'edit_link'      => $o->get_edit_order_url(),
		);
	}

	public static function add_order_note( $a ) {
		$o = self::order( $a['id'] );
		$o->add_order_note( sanitize_textarea_field( (string) $a['note'] ), SC_Tools::bool( $a, 'customer_note' ) ? 1 : 0, false );
		return array( 'message' => 'Note added to order #' . $o->get_order_number() . ( SC_Tools::bool( $a, 'customer_note' ) ? ' and e-mailed to the customer.' : '.' ) );
	}

	public static function refund_order( $a ) {
		$o      = self::order( $a['id'] );
		$left   = (float) $o->get_total() - (float) $o->get_total_refunded();
		$amount = isset( $a['amount'] ) && '' !== $a['amount'] ? (float) wc_format_decimal( $a['amount'] ) : $left;
		if ( $amount <= 0 || $amount > $left + 0.001 ) {
			SC_Tools::fail( sprintf( 'Amount must be between 0 and %s (what is left to refund).', wc_format_decimal( $left, wc_get_price_decimals() ) ) );
		}
		$full  = abs( $amount - $left ) < 0.01;
		$args  = array(
			'amount'         => wc_format_decimal( $amount, wc_get_price_decimals() ),
			'reason'         => SC_Tools::str( $a, 'reason', '' ),
			'order_id'       => $o->get_id(),
			'refund_payment' => SC_Tools::bool( $a, 'refund_payment' ),
			'restock_items'  => $full && SC_Tools::bool( $a, 'restock' ),
		);
		if ( $full ) {
			$lines = array();
			foreach ( $o->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item_id => $it ) {
				$lines[ $item_id ] = array( 'qty' => $it->is_type( 'line_item' ) ? $it->get_quantity() : 0, 'refund_total' => $it->get_total(), 'refund_tax' => $it->get_taxes()['total'] ?? array() );
			}
			$args['line_items'] = $lines;
		}
		$r = wc_create_refund( $args );
		if ( is_wp_error( $r ) ) {
			SC_Tools::fail( $r->get_error_message() );
		}
		return array(
			'message'   => sprintf( 'Refunded %s %s on order #%s%s.', $args['amount'], $o->get_currency(), $o->get_order_number(), $args['refund_payment'] ? ' through the payment gateway' : ' (recorded only, no money moved)' ),
			'refund_id' => $r->get_id(),
		);
	}

	private static function coupon_out( $c ) {
		return array(
			'id'            => $c->get_id(),
			'code'          => $c->get_code(),
			'type'          => $c->get_discount_type(),
			'amount'        => $c->get_amount(),
			'expires'       => $c->get_date_expires() ? $c->get_date_expires()->date( 'Y-m-d' ) : null,
			'used'          => $c->get_usage_count(),
			'usage_limit'   => $c->get_usage_limit(),
			'minimum'       => $c->get_minimum_amount(),
			'free_shipping' => $c->get_free_shipping(),
			'status'        => get_post_status( $c->get_id() ),
		);
	}

	public static function list_coupons( $a ) {
		$q   = array( 'post_type' => 'shop_coupon', 'post_status' => array( 'publish', 'draft', 'future' ), 'numberposts' => 100, 'fields' => 'ids' );
		$s   = SC_Tools::str( $a, 'search' );
		if ( $s ) {
			$q['s'] = $s;
		}
		return array_map( function ( $id ) { return self::coupon_out( new WC_Coupon( $id ) ); }, get_posts( $q ) );
	}

	public static function save_coupon( $a ) {
		$id = SC_Tools::int( $a, 'id' );
		if ( $id ) {
			if ( 'shop_coupon' !== get_post_type( $id ) ) {
				SC_Tools::fail( 'Coupon not found.' );
			}
			$c = new WC_Coupon( $id );
		} else {
			if ( empty( $a['code'] ) ) {
				SC_Tools::fail( 'code is required for a new coupon.' );
			}
			if ( wc_get_coupon_id_by_code( (string) $a['code'] ) ) {
				SC_Tools::fail( 'A coupon with this code already exists.' );
			}
			$c = new WC_Coupon();
			$c->set_discount_type( 'percent' );
		}
		try {
			foreach ( array( 'code' => 'set_code', 'discount_type' => 'set_discount_type', 'amount' => 'set_amount', 'minimum_amount' => 'set_minimum_amount', 'description' => 'set_description' ) as $k => $m ) {
				if ( isset( $a[ $k ] ) ) {
					$c->$m( (string) $a[ $k ] );
				}
			}
			if ( isset( $a['expires'] ) ) {
				$c->set_date_expires( '' === $a['expires'] ? null : (string) $a['expires'] );
			}
			foreach ( array( 'usage_limit' => 'set_usage_limit', 'usage_limit_per_user' => 'set_usage_limit_per_user' ) as $k => $m ) {
				if ( isset( $a[ $k ] ) ) {
					$c->$m( (int) $a[ $k ] );
				}
			}
			foreach ( array( 'individual_use' => 'set_individual_use', 'free_shipping' => 'set_free_shipping' ) as $k => $m ) {
				if ( isset( $a[ $k ] ) ) {
					$c->$m( SC_Tools::bool( $a, $k ) );
				}
			}
			if ( isset( $a['product_ids'] ) ) {
				$c->set_product_ids( array_map( 'intval', (array) SC_Tools::arr( $a, 'product_ids' ) ) );
			}
			if ( isset( $a['status'] ) || ! $id ) {
				$c->set_status( 'draft' === SC_Tools::str( $a, 'status' ) ? 'draft' : 'publish' );
			}
		} catch ( WC_Data_Exception $e ) {
			SC_Tools::fail( $e->getMessage() );
		}
		$cid            = $c->save();
		$out            = self::coupon_out( new WC_Coupon( $cid ) );
		$out['message'] = ( $id ? 'Updated' : 'Created' ) . ' coupon ' . $c->get_code() . '.';
		return $out;
	}

	private static function variation_out( $v ) {
		return array(
			'id'            => $v->get_id(),
			'attributes'    => $v->get_attributes(),
			'sku'           => $v->get_sku(),
			'regular_price' => $v->get_regular_price(),
			'sale_price'    => $v->get_sale_price(),
			'stock'         => $v->get_stock_quantity(),
			'stock_status'  => $v->get_stock_status(),
			'enabled'       => 'publish' === $v->get_status(),
		);
	}

	private static function variable( $id ) {
		$p = wc_get_product( (int) $id );
		if ( ! $p || ! $p->is_type( 'variable' ) ) {
			SC_Tools::fail( 'Not a variable product.' );
		}
		return $p;
	}

	public static function list_variations( $a ) {
		$p   = self::variable( $a['product_id'] );
		$out = array();
		foreach ( $p->get_children() as $vid ) {
			$v = wc_get_product( $vid );
			if ( $v ) {
				$out[] = self::variation_out( $v );
			}
		}
		$attrs = array();
		foreach ( $p->get_attributes() as $key => $attr ) {
			$attrs[ $key ] = $attr->is_taxonomy() ? wc_get_product_terms( $p->get_id(), $key, array( 'fields' => 'slugs' ) ) : $attr->get_options();
		}
		return array( 'product' => $p->get_name(), 'attributes' => $attrs, 'variations' => $out );
	}

	public static function save_variation( $a ) {
		$p   = self::variable( $a['product_id'] );
		$vid = SC_Tools::int( $a, 'variation_id' );
		if ( $vid ) {
			$v = wc_get_product( $vid );
			if ( ! $v || (int) $v->get_parent_id() !== $p->get_id() ) {
				SC_Tools::fail( 'Variation not found on this product.' );
			}
		} else {
			$v = new WC_Product_Variation();
			$v->set_parent_id( $p->get_id() );
		}
		try {
			if ( ! empty( $a['attributes'] ) && is_array( $a['attributes'] ) ) {
				$attrs = array();
				foreach ( $a['attributes'] as $k => $val ) {
					$attrs[ sanitize_title( $k ) ] = (string) $val;
				}
				$v->set_attributes( $attrs );
			}
			foreach ( array( 'regular_price' => 'set_regular_price', 'sale_price' => 'set_sale_price', 'sku' => 'set_sku', 'stock_status' => 'set_stock_status' ) as $k => $m ) {
				if ( isset( $a[ $k ] ) ) {
					$v->$m( (string) $a[ $k ] );
				}
			}
			if ( isset( $a['stock_quantity'] ) ) {
				$v->set_manage_stock( true );
				$v->set_stock_quantity( (int) $a['stock_quantity'] );
			}
			if ( isset( $a['enabled'] ) || ! $vid ) {
				$v->set_status( SC_Tools::bool( $a, 'enabled', true ) ? 'publish' : 'private' );
			}
		} catch ( WC_Data_Exception $e ) {
			SC_Tools::fail( $e->getMessage() );
		}
		$id = $v->save();
		WC_Product_Variable::sync( $p->get_id() );
		$out            = self::variation_out( wc_get_product( $id ) );
		$out['message'] = ( $vid ? 'Updated' : 'Added' ) . " variation #$id of \"{$p->get_name()}\".";
		return $out;
	}

	/** Product and variation IDs a bulk price change applies to. */
	public static function price_targets( $a ) {
		$ids = array_filter( array_map( 'intval', (array) SC_Tools::arr( $a, 'ids' ) ) );
		if ( ! $ids ) {
			$q = array( 'limit' => 500, 'return' => 'ids', 'status' => array( 'publish', 'private', 'draft' ) );
			if ( $c = SC_Tools::str( $a, 'category' ) ) {
				$q['category'] = array( $c );
			}
			$ids = wc_get_products( $q );
		}
		$out = array();
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			if ( $p->is_type( 'variable' ) ) {
				$out = array_merge( $out, $p->get_children() );
			} elseif ( ! $p->is_type( 'grouped' ) ) {
				$out[] = $p->get_id();
			}
		}
		return array_values( array_unique( array_map( 'intval', $out ) ) );
	}

	private static function rounded( $price, $round ) {
		if ( null === $round || '' === $round ) {
			return round( $price, wc_get_price_decimals() );
		}
		$end = fmod( (float) $round, 1 );
		$try = floor( $price ) + $end;
		return round( abs( $try - $price ) <= abs( $try - 1 - $price ) ? $try : $try - 1, wc_get_price_decimals() );
	}

	public static function bulk_update_prices( $a ) {
		$target = SC_Tools::str( $a, 'target', 'regular' );
		$pct    = isset( $a['percent'] ) ? (float) $a['percent'] : 0.0;
		if ( 'end_sale' !== $target && ( ! $pct || $pct <= -100 ) ) {
			SC_Tools::fail( 'Pass percent (e.g. 10 or -15).' );
		}
		$dry     = SC_Tools::bool( $a, 'dry_run', true );
		$round   = isset( $a['round'] ) ? $a['round'] : null;
		$changes = array();
		foreach ( self::price_targets( $a ) as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			$reg = (float) $p->get_regular_price();
			if ( 'end_sale' !== $target && $reg <= 0 ) {
				continue;
			}
			if ( 'regular' === $target ) {
				$new = max( 0, self::rounded( $reg * ( 1 + $pct / 100 ), $round ) );
				$row = array( 'id' => $id, 'name' => $p->get_name(), 'regular' => $p->get_regular_price() . ' → ' . $new );
				if ( ! $dry ) {
					$p->set_regular_price( (string) $new );
					if ( '' !== $p->get_sale_price() && (float) $p->get_sale_price() >= $new ) {
						$p->set_sale_price( '' );
					}
				}
			} elseif ( 'sale' === $target ) {
				$new = max( 0, self::rounded( $reg * ( 1 - abs( $pct ) / 100 ), $round ) );
				$row = array( 'id' => $id, 'name' => $p->get_name(), 'sale' => ( '' === $p->get_sale_price() ? '—' : $p->get_sale_price() ) . ' → ' . $new . ' (regular ' . $p->get_regular_price() . ')' );
				if ( ! $dry ) {
					$p->set_sale_price( (string) $new );
				}
			} else {
				if ( '' === $p->get_sale_price() ) {
					continue;
				}
				$row = array( 'id' => $id, 'name' => $p->get_name(), 'sale' => $p->get_sale_price() . ' → removed' );
				if ( ! $dry ) {
					$p->set_sale_price( '' );
				}
			}
			if ( ! $dry ) {
				$p->save();
			}
			$changes[] = $row;
		}
		if ( ! $dry ) {
			wc_delete_product_transients();
		}
		return array(
			'dry_run' => $dry,
			'message' => ( $dry ? 'Dry run: would change ' : 'Changed ' ) . count( $changes ) . ' price(s).' . ( $dry ? ' Call again with dry_run false to apply.' : '' ),
			'changes' => array_slice( $changes, 0, 100 ),
		);
	}

	public static function stock_report( $a ) {
		$low  = isset( $a['threshold'] ) ? (int) $a['threshold'] : (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
		$rows = array( 'out_of_stock' => array(), 'on_backorder' => array(), 'low_stock' => array() );
		$ids  = wc_get_products( array( 'limit' => 1000, 'return' => 'ids', 'status' => array( 'publish', 'private' ), 'type' => array( 'simple', 'variable', 'external' ) ) );
		foreach ( $ids as $id ) {
			$p     = wc_get_product( $id );
			$check = $p->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $p->get_children() ) ) : array( $p );
			foreach ( $check as $x ) {
				$row = array( 'id' => $x->get_id(), 'name' => $x->get_name(), 'sku' => $x->get_sku(), 'stock' => $x->get_stock_quantity() );
				if ( 'outofstock' === $x->get_stock_status() ) {
					$rows['out_of_stock'][] = $row;
				} elseif ( 'onbackorder' === $x->get_stock_status() ) {
					$rows['on_backorder'][] = $row;
				} elseif ( $x->managing_stock() && null !== $x->get_stock_quantity() && $x->get_stock_quantity() <= $low ) {
					$rows['low_stock'][] = $row;
				}
			}
		}
		return array_merge( array( 'threshold' => $low ), $rows );
	}

	public static function sales_report( $a ) {
		$tz   = wp_timezone();
		$from = SC_Tools::str( $a, 'from' );
		if ( $from ) {
			$start = new DateTime( $from . ' 00:00:00', $tz );
			$end   = new DateTime( ( SC_Tools::str( $a, 'to' ) ?: current_time( 'Y-m-d' ) ) . ' 23:59:59', $tz );
		} else {
			$days  = max( 1, min( 366, SC_Tools::int( $a, 'days', 30 ) ) );
			$end   = new DateTime( 'now', $tz );
			$start = ( new DateTime( 'today', $tz ) )->modify( '-' . ( $days - 1 ) . ' days' );
		}
		$orders  = wc_get_orders( array( 'limit' => 3000, 'status' => array( 'wc-completed', 'wc-processing', 'wc-on-hold' ), 'date_created' => $start->getTimestamp() . '...' . $end->getTimestamp(), 'type' => 'shop_order' ) );
		$revenue = 0.0;
		$refunds = 0.0;
		$daily   = array();
		$top     = array();
		foreach ( $orders as $o ) {
			$total    = (float) $o->get_total();
			$revenue += $total;
			$refunds += (float) $o->get_total_refunded();
			$day      = $o->get_date_created() ? $o->get_date_created()->date( 'Y-m-d' ) : '';
			$daily[ $day ] = ( isset( $daily[ $day ] ) ? $daily[ $day ] : 0 ) + $total;
			foreach ( $o->get_items() as $it ) {
				$k = $it->get_product_id();
				if ( ! isset( $top[ $k ] ) ) {
					$top[ $k ] = array( 'product_id' => $k, 'name' => $it->get_name(), 'quantity' => 0, 'revenue' => 0.0 );
				}
				$top[ $k ]['quantity'] += $it->get_quantity();
				$top[ $k ]['revenue']  += (float) $it->get_total();
			}
		}
		usort( $top, function ( $x, $y ) { return $y['revenue'] <=> $x['revenue']; } );
		ksort( $daily );
		$n = count( $orders );
		$d = wc_get_price_decimals();
		return array(
			'from'          => $start->format( 'Y-m-d' ),
			'to'            => $end->format( 'Y-m-d' ),
			'currency'      => get_woocommerce_currency(),
			'orders'        => $n,
			'revenue'       => round( $revenue, $d ),
			'refunded'      => round( $refunds, $d ),
			'net'           => round( $revenue - $refunds, $d ),
			'average_order' => $n ? round( $revenue / $n, $d ) : 0,
			'top_products'  => array_slice( array_map( function ( $r ) use ( $d ) { $r['revenue'] = round( $r['revenue'], $d ); return $r; }, $top ), 0, 10 ),
			'daily'         => array_map( function ( $v ) use ( $d ) { return round( $v, $d ); }, $daily ),
			'note'          => 'Counts completed, processing and on-hold orders' . ( $n >= 3000 ? ' (first 3000 orders only).' : '.' ),
		);
	}

	public static function list_customers( $a ) {
		$q = array( 'role__in' => array( 'customer' ), 'number' => min( 100, SC_Tools::int( $a, 'per_page', 30 ) ), 'orderby' => 'registered', 'order' => 'DESC' );
		if ( $s = SC_Tools::str( $a, 'search' ) ) {
			$q['search']         = '*' . $s . '*';
			$q['search_columns'] = array( 'user_email', 'user_login', 'display_name' );
		}
		if ( 'total_spent' === SC_Tools::str( $a, 'orderby' ) ) {
			$q['meta_key'] = '_money_spent'; // phpcs:ignore WordPress.DB.SlowDBQuery
			$q['orderby']  = 'meta_value_num';
		}
		$out = array();
		foreach ( get_users( $q ) as $u ) {
			$c     = new WC_Customer( $u->ID );
			$last  = $c->get_last_order();
			$out[] = array(
				'id'          => $u->ID,
				'name'        => trim( $c->get_first_name() . ' ' . $c->get_last_name() ) ?: $u->display_name,
				'email'       => $u->user_email,
				'registered'  => $u->user_registered,
				'orders'      => $c->get_order_count(),
				'total_spent' => $c->get_total_spent(),
				'last_order'  => $last && $last->get_date_created() ? $last->get_date_created()->date( 'Y-m-d' ) : null,
				'city'        => $c->get_billing_city(),
				'country'     => $c->get_billing_country(),
			);
		}
		return $out;
	}

	public static function save_product_category( $a ) {
		$id   = SC_Tools::int( $a, 'id' );
		$args = array();
		foreach ( array( 'slug', 'description' ) as $k ) {
			if ( isset( $a[ $k ] ) ) {
				$args[ $k ] = (string) $a[ $k ];
			}
		}
		if ( ! empty( $a['parent'] ) ) {
			$args['parent'] = is_numeric( $a['parent'] ) ? (int) $a['parent'] : (int) SC_Tools_Content::term_id( (string) $a['parent'], 'product_cat' );
		}
		if ( $id ) {
			if ( isset( $a['name'] ) ) {
				$args['name'] = (string) $a['name'];
			}
			$r = wp_update_term( $id, 'product_cat', $args );
		} else {
			if ( empty( $a['name'] ) ) {
				SC_Tools::fail( 'name is required for a new category.' );
			}
			$r = wp_insert_term( (string) $a['name'], 'product_cat', $args );
		}
		if ( is_wp_error( $r ) ) {
			SC_Tools::fail( $r->get_error_message() );
		}
		$tid = (int) $r['term_id'];
		if ( ! empty( $a['image'] ) ) {
			update_term_meta( $tid, 'thumbnail_id', self::image_id( $a['image'], 0 ) );
		}
		$t = get_term( $tid, 'product_cat' );
		return array( 'message' => ( $id ? 'Updated' : 'Created' ) . " product category \"{$t->name}\" (#$tid).", 'term_id' => $tid, 'slug' => $t->slug, 'link' => get_term_link( $t ) );
	}
	// @pro-end
}
