<?php
/**
 * x402 v2 (exact, USDC by EIP-3009) for stores. Only the public receiving address is used.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class X402 {
	const NETWORKS = array(
		'eip155:8453'  => array(
			'chain_id' => 8453,
			'label'    => 'Base',
			'asset'    => '0x833589fCD6eDb6E08f4c7C32D4f71b54bdA02913',
			'name'     => 'USD Coin',
			'rpc'      => 'https://mainnet.base.org',
			'explorer' => 'https://basescan.org',
			'test'     => false,
		),
		'eip155:84532' => array(
			'chain_id' => 84532,
			'label'    => 'Base Sepolia',
			'asset'    => '0x036CbD53842c5426634e7929541eC2318f3dCF7e',
			'name'     => 'USDC',
			'rpc'      => 'https://sepolia.base.org',
			'explorer' => 'https://sepolia.basescan.org',
			'test'     => true,
		),
	);

	const DECIMALS = 6;

	public static function network( $network ) {
		return isset( self::NETWORKS[ $network ] ) ? self::NETWORKS[ $network ] : null;
	}

	public static function is_address( $address ) {
		return (bool) preg_match( '/^0x[0-9a-fA-F]{40}$/', (string) $address );
	}

	public static function requirements( $network, $amount, $pay_to, $timeout = 300 ) {
		$n = self::network( $network );
		if ( ! $n || ! self::is_address( $pay_to ) || ! preg_match( '/^[1-9][0-9]{0,30}$/', (string) $amount ) ) {
			return null;
		}
		return array(
			'scheme'            => 'exact',
			'network'           => $network,
			'amount'            => (string) $amount,
			'asset'             => $n['asset'],
			'payTo'             => $pay_to,
			'maxTimeoutSeconds' => (int) $timeout,
			'extra'             => array(
				'assetTransferMethod' => 'eip3009',
				'name'                => $n['name'],
				'version'             => '2',
			),
		);
	}

	public static function payment_required( $resource_url, $description, array $requirements, $error = 'payment_required' ) {
		return array(
			'x402Version' => 2,
			'error'       => (string) $error,
			'resource'    => array(
				'url'         => (string) $resource_url,
				'description' => (string) $description,
				'mimeType'    => 'application/json',
			),
			'accepts'     => array( $requirements ),
		);
	}

	public static function header_value( array $value ) {
		return base64_encode( Canonical::encode( $value ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- x402 v2 transports JSON in base64 headers.
	}

	public static function read_signature( $header ) {
		$header = trim( (string) $header );
		if ( '' === $header || strlen( $header ) > 8192 ) {
			return null;
		}
		$raw = base64_decode( $header, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- x402 v2 transports JSON in base64 headers.
		if ( false === $raw ) {
			return null;
		}
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : null;
	}

	public static function mismatch( array $payload, array $requirements, $now ) {
		$accepted = isset( $payload['accepted'] ) && is_array( $payload['accepted'] ) ? $payload['accepted'] : array();
		$auth     = isset( $payload['payload']['authorization'] ) && is_array( $payload['payload']['authorization'] ) ? $payload['payload']['authorization'] : array();
		if ( ! isset( $payload['x402Version'] ) || 2 !== (int) $payload['x402Version'] || ! $accepted || ! $auth ) {
			return 'invalid_payload';
		}
		$same = 'exact' === self::field( $accepted, 'scheme' )
			&& self::field( $accepted, 'network' ) === $requirements['network']
			&& 0 === strcasecmp( self::field( $accepted, 'asset' ), $requirements['asset'] )
			&& 0 === strcasecmp( self::field( $accepted, 'payTo' ), $requirements['payTo'] )
			&& 0 === strcasecmp( self::field( $auth, 'to' ), $requirements['payTo'] )
			&& self::field( $auth, 'value' ) === $requirements['amount'];
		if ( ! $same ) {
			return 'invalid_payment_requirements';
		}
		$before = self::field( $auth, 'validBefore' );
		if ( '' === $before || ! ctype_digit( $before ) || (int) $before <= $now ) {
			return 'invalid_exact_evm_payload_authorization_valid_before';
		}
		return '';
	}

	public static function facilitator_body( array $payload, array $requirements ) {
		return Canonical::encode(
			array(
				'x402Version'         => 2,
				'paymentPayload'      => $payload,
				'paymentRequirements' => $requirements,
			)
		);
	}

	public static function facilitator( Http $http, $facilitator, $route, $body, $auth = '' ) {
		if ( 0 !== strpos( (string) $facilitator, 'https://' ) || ! in_array( $route, array( 'verify', 'settle' ), true ) ) {
			return null;
		}
		$headers = array( 'content-type' => 'application/json' );
		if ( '' !== $auth ) {
			$headers['authorization'] = $auth;
		}
		$r = $http->request( 'POST', rtrim( $facilitator, '/' ) . '/' . $route, $headers, $body, 30 );
		if ( 0 === $r['status'] ) {
			return null;
		}
		$data = json_decode( $r['body'], true );
		return is_array( $data ) ? $data : array( 'http_status' => $r['status'] );
	}

	public static function to_units( $amount ) {
		// Rounded up: the store never receives less than the price.
		$units = (int) ceil( round( (float) $amount * 1000000, 3 ) );
		return (string) max( 0, $units );
	}

	public static function format_units( $units ) {
		$units = ltrim( preg_replace( '/[^0-9]/', '', (string) $units ), '0' );
		$units = str_pad( $units, self::DECIMALS + 1, '0', STR_PAD_LEFT );
		$whole = substr( $units, 0, -self::DECIMALS );
		$frac  = rtrim( substr( $units, -self::DECIMALS ), '0' );
		return $whole . '.' . str_pad( $frac, 2, '0' );
	}

	public static function balance_call( $network, $owner ) {
		$n = self::network( $network );
		if ( ! $n || ! self::is_address( $owner ) ) {
			return null;
		}
		$data = '0x70a08231' . str_repeat( '0', 24 ) . strtolower( substr( $owner, 2 ) );
		return Canonical::encode(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'eth_call',
				'params'  => array(
					array(
						'to'   => $n['asset'],
						'data' => $data,
					),
					'latest',
				),
			)
		);
	}

	public static function hex_to_dec( $hex ) {
		$hex = ltrim( strtolower( preg_replace( '/^0x/i', '', (string) $hex ) ), '0' );
		if ( '' === $hex || ! ctype_xdigit( $hex ) ) {
			return '0';
		}
		$dec = '0';
		foreach ( str_split( $hex ) as $digit ) {
			$carry = hexdec( $digit );
			$out   = '';
			for ( $i = strlen( $dec ) - 1; $i >= 0; $i-- ) {
				$v     = ( (int) $dec[ $i ] ) * 16 + $carry;
				$out   = ( $v % 10 ) . $out;
				$carry = intdiv( $v, 10 );
			}
			while ( $carry > 0 ) {
				$out   = ( $carry % 10 ) . $out;
				$carry = intdiv( $carry, 10 );
			}
			$dec = ltrim( $out, '0' );
			if ( '' === $dec ) {
				$dec = '0';
			}
		}
		return $dec;
	}

	public static function eip681( $network, $to, $units = '' ) {
		$n = self::network( $network );
		if ( ! $n || ! self::is_address( $to ) ) {
			return '';
		}
		$uri = 'ethereum:' . $n['asset'] . '@' . $n['chain_id'] . '/transfer?address=' . $to;
		if ( preg_match( '/^[1-9][0-9]*$/', (string) $units ) ) {
			$uri .= '&uint256=' . $units;
		}
		return $uri;
	}

	private static function field( array $a, $k ) {
		return isset( $a[ $k ] ) && is_scalar( $a[ $k ] ) ? (string) $a[ $k ] : '';
	}
}
