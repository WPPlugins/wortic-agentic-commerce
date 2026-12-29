<?php
/**
 * WATP client: envelopes, recording and receipt checks.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Watp_Client {

	const BASE         = 'https://watp.wortic.com';
	const RECEIPT_HEAD = "WATP-ED25519-V1\nwatp.wortic.com\n";
	const TYPES        = array( 'HASH_INTEREST', 'HASH_PROPOSAL', 'HASH_COUNTER', 'HASH_CONCLUDED', 'HASH_CANCELLED', 'HASH_WAITING_HUMAN' );

	private $http;

	private $key;
	private $base;

	public function __construct( Http $http, $key = '', $base = self::BASE ) {
		$this->http = $http;
		$this->key  = (string) $key;
		$this->base = rtrim( (string) $base, '/' );
	}

	public static function envelope( $type, array $payload, $sender, $negotiation_id = null, $previous_hash = null ) {
		if ( ! in_array( $type, self::TYPES, true ) ) {
			$type = 'HASH_CANCELLED';
		}
		$timestamp = self::timestamp();
		$envelope  = array( 'id' => self::uuid4() );
		if ( null !== $negotiation_id && '' !== $negotiation_id ) {
			$envelope['negotiation_id'] = (string) $negotiation_id;
		}
		$envelope['type']         = $type;
		$envelope['payload']      = $payload ? $payload : new \stdClass();
		$envelope['hash']         = Canonical::watp_hash( $type, $envelope['payload'], $previous_hash, $timestamp );
		$envelope['previousHash'] = $previous_hash;
		$envelope['timestamp']    = $timestamp;
		$envelope['sender']       = (string) $sender;
		return $envelope;
	}

	public function record( array $envelope ) {
		return $this->call( 'POST', '/api/v1/messages', Canonical::encode( $envelope ), true );
	}

	public function negotiation( $negotiation_id ) {
		$id = preg_replace( '/[^A-Za-z0-9._:-]/', '', (string) $negotiation_id );
		return $this->call( 'GET', '/api/v1/negotiations/' . $id, null, true );
	}

	public function usage() {
		return $this->call( 'GET', '/api/v1/usage', null, true );
	}

	public function node() {
		return $this->call( 'GET', '/api/v1/node', null, false );
	}

	public function announce( $node_id, $name, $url, $platform ) {
		$body = Canonical::encode(
			array(
				'node_id'  => (string) $node_id,
				'name'     => (string) $name,
				'url'      => (string) $url,
				'platform' => (string) $platform,
			)
		);
		return $this->call( 'POST', '/api/v1/registry/nodes', $body, true );
	}

	public static function receipt_valid( $hash, $signature, $public_key_hex ) {
		if ( ! preg_match( '/^ed25519=([0-9a-f]{128})$/', (string) $signature, $m ) || ! preg_match( '/^[0-9a-f]{64}$/', (string) $public_key_hex ) ) {
			return false;
		}
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return false;
		}
		try {
			return sodium_crypto_sign_verify_detached( hex2bin( $m[1] ), self::RECEIPT_HEAD . $hash, hex2bin( $public_key_hex ) );
		} catch ( \Exception $e ) {
			return false;
		}
	}

	public static function timestamp() {
		$t     = microtime( true );
		$whole = (int) floor( $t );
		return gmdate( 'Y-m-d\TH:i:s', $whole ) . sprintf( '.%06dZ', (int) round( ( $t - $whole ) * 1000000 ) % 1000000 );
	}

	public static function uuid4() {
		$b    = random_bytes( 16 );
		$b[6] = chr( ( ord( $b[6] ) & 0x0f ) | 0x40 );
		$b[8] = chr( ( ord( $b[8] ) & 0x3f ) | 0x80 );
		$h    = bin2hex( $b );
		return substr( $h, 0, 8 ) . '-' . substr( $h, 8, 4 ) . '-' . substr( $h, 12, 4 ) . '-' . substr( $h, 16, 4 ) . '-' . substr( $h, 20 );
	}

	private function call( $method, $path, $body, $with_key ) {
		$headers = array( 'accept' => 'application/json' );
		if ( null !== $body ) {
			$headers['content-type'] = 'application/json';
		}
		if ( $with_key ) {
			if ( '' === $this->key ) {
				return array(
					'status' => 0,
					'data'   => null,
					'error'  => 'missing_key',
				);
			}
			$headers['x-api-key'] = $this->key;
		}
		$r    = $this->http->request( $method, $this->base . $path, $headers, $body, 15 );
		$data = '' !== $r['body'] ? json_decode( $r['body'], true ) : null;
		$err  = $r['error'];
		if ( '' === $err && ( $r['status'] < 200 || $r['status'] >= 300 ) ) {
			$err = is_array( $data ) && isset( $data['error']['code'] ) ? (string) $data['error']['code'] : 'http_' . $r['status'];
		}
		return array(
			'status' => (int) $r['status'],
			'data'   => $data,
			'error'  => $err,
		);
	}
}
