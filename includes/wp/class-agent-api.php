<?php
/**
 * Public REST routes for AI agents, open only while the owner allows agents.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce;

use Wortic\AgenticCommerce\Core\X402;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Agent_Api {

	const NS         = 'wortic/v1';
	const PER_MINUTE = 120;
	const SESSION    = '(?P<id>wac_[A-Za-z0-9]{32})';

	public static function routes() {
		// Every route below is public on purpose: AI agents call it without a WordPress account. Access is controlled by the
		// store owner switch (gate(): agents_enabled), a rate limit per minute, and the catalog only returns published, visible,
		// non password-protected products (Catalog::product and Catalog::find).
		register_rest_route(
			self::NS,
			'/ucp/profile',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'profile_route' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/ucp/catalog/search',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'search' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/ucp/catalog/lookup',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'lookup' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/ucp/checkout-sessions',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/ucp/checkout-sessions/' . self::SESSION,
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'read' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/ucp/checkout-sessions/' . self::SESSION . '/complete',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'complete' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/ucp/checkout-sessions/' . self::SESSION . '/cancel',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'cancel' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/acp/feed',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'feed' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'page' => array(
						'type'              => 'integer',
						'default'           => 1,
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	public static function expose_headers( $headers ) {
		return array_merge( (array) $headers, array( 'PAYMENT-REQUIRED', 'PAYMENT-RESPONSE', 'Retry-After' ) );
	}

	public static function profile() {
		$s    = Settings::all();
		$v    = Checkout::UCP_VERSION;
		$spec = 'https://ucp.dev/' . $v;
		$out  = array(
			'ucp'  => array(
				'version'          => $v,
				'services'         => array(
					'dev.ucp.shopping' => array(
						array(
							'version'   => $v,
							'spec'      => $spec . '/specification/overview/',
							'transport' => 'rest',
							'endpoint'  => untrailingslashit( rest_url( self::NS . '/ucp' ) ),
							'schema'    => $spec . '/services/shopping/rest.openapi.json',
						),
					),
				),
				'capabilities'     => array(
					'dev.ucp.shopping.catalog'  => array(
						array(
							'version' => $v,
							'spec'    => $spec . '/specification/shopping/catalog',
						),
					),
					'dev.ucp.shopping.checkout' => array(
						array(
							'version' => $v,
							'spec'    => $spec . '/specification/shopping/checkout',
							'schema'  => $spec . '/schemas/shopping/checkout.json',
						),
					),
				),
				'payment_handlers' => array(),
			),
			'acp'  => array( 'feed_products' => rest_url( self::NS . '/acp/feed' ) ),
			'watp' => array(
				'node'     => (string) $s['node_id'],
				'registry' => 'https://watp.wortic.com/api/v1/registry/nodes',
				'verify'   => 'https://watp.wortic.com/api/v1/node',
			),
		);
		$net  = X402::network( (string) $s['network'] );
		if ( Settings::can_receive() && $net ) {
			$out['ucp']['payment_handlers']['com.wortic.x402'] = array(
				array(
					'version' => '2',
					'spec'    => 'https://www.x402.org/',
					'config'  => array(
						'scheme'  => 'exact',
						'network' => (string) $s['network'],
						'asset'   => $net['asset'],
						'payTo'   => (string) $s['pay_to'],
					),
				),
			);
		}
		return $out;
	}

	public static function profile_route() {
		$gate = self::gate();
		if ( $gate ) {
			return $gate;
		}
		$r = new \WP_REST_Response( self::profile(), 200 );
		$r->header( 'Cache-Control', 'public, max-age=300' );
		return $r;
	}

	public static function search( \WP_REST_Request $request ) {
		$gate = self::gate();
		if ( $gate ) {
			return $gate;
		}
		$body   = self::body( $request );
		$query  = isset( $body['query'] ) && is_scalar( $body['query'] ) ? sanitize_text_field( (string) $body['query'] ) : '';
		$limit  = isset( $body['limit'] ) ? absint( $body['limit'] ) : 20;
		$cursor = isset( $body['cursor'] ) ? absint( $body['cursor'] ) : 1;
		$found  = Catalog::search( $query, $limit ? $limit : 20, $cursor ? $cursor : 1 );
		$out    = array(
			'ucp'      => self::ucp_head( 'dev.ucp.shopping.catalog' ),
			'products' => $found['products'],
		);
		if ( '' !== $found['next_cursor'] ) {
			$out['pagination'] = array( 'next_cursor' => $found['next_cursor'] );
		}
		return new \WP_REST_Response( $out, 200 );
	}

	public static function lookup( \WP_REST_Request $request ) {
		$gate = self::gate();
		if ( $gate ) {
			return $gate;
		}
		$body  = self::body( $request );
		$ids   = isset( $body['ids'] ) && is_array( $body['ids'] ) ? array_filter( $body['ids'], 'is_scalar' ) : array();
		$found = Catalog::lookup( $ids );
		$out   = array(
			'ucp'      => self::ucp_head( 'dev.ucp.shopping.catalog' ),
			'products' => $found['products'],
		);
		foreach ( $found['not_found'] as $missing ) {
			$out['messages'][] = array(
				'type'    => 'info',
				'code'    => 'not_found',
				'content' => $missing,
			);
		}
		return new \WP_REST_Response( $out, 200 );
	}

	public static function create( \WP_REST_Request $request ) {
		$gate = self::gate();
		return $gate ? $gate : self::reply( Checkout::create( self::body( $request ) ) );
	}

	public static function read( \WP_REST_Request $request ) {
		$gate = self::gate();
		return $gate ? $gate : self::reply( Checkout::get( (string) $request['id'] ) );
	}

	public static function complete( \WP_REST_Request $request ) {
		$gate = self::gate();
		if ( $gate ) {
			return $gate;
		}
		$sig = (string) $request->get_header( 'payment_signature' );
		$url = rest_url( self::NS . '/ucp/checkout-sessions/' . $request['id'] . '/complete' );
		return self::reply( Checkout::complete( (string) $request['id'], $sig, $url ) );
	}

	public static function cancel( \WP_REST_Request $request ) {
		$gate = self::gate();
		return $gate ? $gate : self::reply( Checkout::cancel( (string) $request['id'] ) );
	}

	public static function feed( \WP_REST_Request $request ) {
		$gate = self::gate();
		if ( $gate ) {
			return $gate;
		}
		$found = Catalog::search( '', Catalog::MAX_LIMIT, (int) $request['page'] );
		$r     = new \WP_REST_Response( array( 'products' => $found['products'] ), 200 );
		if ( '' !== $found['next_cursor'] ) {
			$r->link_header( 'next', add_query_arg( 'page', $found['next_cursor'], rest_url( self::NS . '/acp/feed' ) ) );
		}
		$r->header( 'Cache-Control', 'public, max-age=300' );
		return $r;
	}

	private static function gate() {
		if ( 'yes' !== Settings::get( 'agents_enabled' ) ) {
			$d = Checkout::error( 503, 'agents_closed', __( 'This store is not open to AI agents.', 'wortic-agentic-commerce' ) );
			return self::reply( $d );
		}
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key   = 'wortic_ac_rl_' . md5( $ip . '|' . gmdate( 'YmdHi' ) );
		$count = (int) get_transient( $key );
		if ( $count >= self::PER_MINUTE ) {
			$d = Checkout::error( 429, 'rate_limited', __( 'Too many calls this minute. Try again shortly.', 'wortic-agentic-commerce' ) );
			$r = self::reply( $d );
			$r->header( 'Retry-After', '60' );
			return $r;
		}
		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );
		return null;
	}

	private static function body( \WP_REST_Request $request ) {
		$json = $request->get_json_params();
		return is_array( $json ) ? $json : array();
	}

	private static function ucp_head( $capability ) {
		return array(
			'version'      => Checkout::UCP_VERSION,
			'status'       => 'success',
			'capabilities' => array( $capability => array( array( 'version' => Checkout::UCP_VERSION ) ) ),
		);
	}

	private static function reply( array $result ) {
		$r = new \WP_REST_Response( $result['data'], $result['status'] );
		foreach ( $result['headers'] as $name => $value ) {
			$r->header( $name, $value );
		}
		$r->header( 'Cache-Control', 'no-store' );
		return $r;
	}
}
