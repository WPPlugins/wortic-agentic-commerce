<?php
/**
 * Catalog in the UCP and ACP product shape.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Catalog {

	const MAX_LIMIT = 50;

	public static function minor( $amount ) {
		return (int) round( (float) $amount * pow( 10, wc_get_price_decimals() ) );
	}

	public static function search( $query, $limit, $page ) {
		$limit = max( 1, min( self::MAX_LIMIT, (int) $limit ) );
		$page  = max( 1, (int) $page );
		$args  = array(
			'status'     => 'publish',
			'visibility' => 'catalog',
			'limit'      => $limit + 1,
			'page'       => $page,
			'orderby'    => 'date',
			'order'      => 'DESC',
			'type'       => array( 'simple', 'variable' ),
		);
		if ( '' !== $query ) {
			$args['s'] = $query;
		}
		$found = wc_get_products( $args );
		$more  = count( $found ) > $limit;
		$out   = array();
		foreach ( array_slice( $found, 0, $limit ) as $product ) {
			$item = self::product( $product );
			if ( $item ) {
				$out[] = $item;
			}
		}
		return array(
			'products'    => $out,
			'next_cursor' => $more ? (string) ( $page + 1 ) : '',
		);
	}

	public static function lookup( array $ids ) {
		$out     = array();
		$missing = array();
		foreach ( array_slice( $ids, 0, self::MAX_LIMIT ) as $raw ) {
			$product = self::find( (string) $raw );
			if ( $product && $product->get_parent_id() ) {
				$product = wc_get_product( $product->get_parent_id() );
			}
			$item = $product ? self::product( $product ) : null;
			if ( $item ) {
				$out[ $item['id'] ] = $item;
			} else {
				$missing[] = sanitize_text_field( (string) $raw );
			}
		}
		return array(
			'products'  => array_values( $out ),
			'not_found' => $missing,
		);
	}

	public static function find( $id ) {
		$id      = trim( $id );
		$product = null;
		if ( ctype_digit( $id ) ) {
			$product = wc_get_product( (int) $id );
		}
		if ( ! $product && '' !== $id ) {
			$by_sku  = wc_get_product_id_by_sku( $id );
			$product = $by_sku ? wc_get_product( $by_sku ) : null;
		}
		if ( ! $product ) {
			return null;
		}
		$parent = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
		if ( ! $parent || self::locked( $parent ) || 'publish' !== $parent->get_status() || 'hidden' === $parent->get_catalog_visibility() || ( $product->get_parent_id() && 'publish' !== $product->get_status() ) ) {
			return null;
		}
		return $product;
	}

	public static function product( \WC_Product $product ) {
		if ( self::locked( $product ) || 'publish' !== $product->get_status() || 'hidden' === $product->get_catalog_visibility() ) {
			return null;
		}
		$currency = get_woocommerce_currency();
		$variants = array();
		$sources  = $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_children() ) ) : array( $product );
		foreach ( $sources as $v ) {
			if ( '' === $v->get_price() ) {
				continue;
			}
			$variant = array(
				'id'           => (string) $v->get_id(),
				'title'        => wp_strip_all_tags( $v->get_name() ),
				'url'          => $v->get_permalink(),
				'price'        => array(
					'amount'   => self::minor( wc_get_price_to_display( $v ) ),
					'currency' => $currency,
				),
				'availability' => array(
					'available' => $v->is_purchasable() && $v->is_in_stock(),
					'status'    => self::stock_status( $v ),
				),
			);
			if ( $v->is_on_sale() && '' !== $v->get_regular_price() ) {
				$variant['list_price'] = array(
					'amount'   => self::minor( wc_get_price_to_display( $v, array( 'price' => $v->get_regular_price() ) ) ),
					'currency' => $currency,
				);
			}
			if ( '' !== $v->get_sku() ) {
				$variant['barcodes'] = array(
					array(
						'type'  => 'sku',
						'value' => $v->get_sku(),
					),
				);
			}
			$variants[] = $variant;
		}
		if ( ! $variants ) {
			return null;
		}
		$amounts = wp_list_pluck( wp_list_pluck( $variants, 'price' ), 'amount' );
		$text    = trim( wp_strip_all_tags( $product->get_short_description() ? $product->get_short_description() : $product->get_description() ) );
		$item    = array(
			'id'          => (string) $product->get_id(),
			'title'       => wp_strip_all_tags( $product->get_name() ),
			'url'         => $product->get_permalink(),
			'price_range' => array(
				'min' => array(
					'amount'   => min( $amounts ),
					'currency' => $currency,
				),
				'max' => array(
					'amount'   => max( $amounts ),
					'currency' => $currency,
				),
			),
			'variants'    => $variants,
		);
		if ( '' !== $text ) {
			$item['description'] = array( 'plain' => wp_html_excerpt( $text, 2000, '…' ) );
		}
		$image = $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'large' ) : '';
		if ( $image ) {
			$item['media'] = array(
				array(
					'type'     => 'image',
					'url'      => $image,
					'alt_text' => wp_strip_all_tags( $product->get_name() ),
				),
			);
		}
		return $item;
	}

	/**
	 * Password-protected products stay out of every agent route (search, lookup, feed and checkout): an AI agent has no way
	 * to enter the password, so their name, description and price are never exposed. Variations follow their parent.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return bool
	 */
	private static function locked( \WC_Product $product ) {
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		return '' !== (string) get_post_field( 'post_password', $id );
	}

	private static function stock_status( \WC_Product $p ) {
		$status = $p->get_stock_status();
		if ( 'onbackorder' === $status ) {
			return 'backorder';
		}
		if ( 'outofstock' === $status ) {
			return 'out_of_stock';
		}
		$qty = $p->managing_stock() ? (int) $p->get_stock_quantity() : null;
		return null !== $qty && $qty <= 5 ? 'limited_stock' : 'in_stock';
	}
}
