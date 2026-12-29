<?php
/**
 * Core HTTP transport on the WordPress HTTP API.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce;

use Wortic\AgenticCommerce\Core\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wp_Http implements Http {
	public function request( $method, $url, array $headers = array(), $body = null, $timeout = 15 ) {
		$args = array(
			'method'      => $method,
			'headers'     => $headers,
			'timeout'     => (int) $timeout,
			'redirection' => 0,
			'user-agent'  => 'WorticAgenticCommerce/' . WORTIC_AC_VERSION . '; ' . home_url( '/' ),
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}
		$r = wp_remote_request( $url, $args );
		if ( is_wp_error( $r ) ) {
			return array(
				'status'  => 0,
				'headers' => array(),
				'body'    => '',
				'error'   => $r->get_error_code(),
			);
		}
		$headers_out = wp_remote_retrieve_headers( $r );
		return array(
			'status'  => (int) wp_remote_retrieve_response_code( $r ),
			'headers' => is_object( $headers_out ) && method_exists( $headers_out, 'getAll' ) ? $headers_out->getAll() : (array) $headers_out,
			'body'    => (string) wp_remote_retrieve_body( $r ),
			'error'   => '',
		);
	}
}
