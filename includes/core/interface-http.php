<?php
/**
 * HTTP transport used by the core, provided by each platform.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Http {
	public function request( $method, $url, array $headers = array(), $body = null, $timeout = 15 );
}
