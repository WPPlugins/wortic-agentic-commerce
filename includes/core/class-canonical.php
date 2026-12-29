<?php
/**
 * JSON text equal to JavaScript JSON.stringify, the input of the WATP hash.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Canonical {
	public static function encode( $value ) {
		if ( null === $value ) {
			return 'null';
		}
		if ( true === $value ) {
			return 'true';
		}
		if ( false === $value ) {
			return 'false';
		}
		if ( is_int( $value ) ) {
			return (string) $value;
		}
		if ( is_float( $value ) ) {
			return self::number( $value );
		}
		if ( is_string( $value ) ) {
			return self::text( $value );
		}
		if ( $value instanceof \stdClass ) {
			return self::object( get_object_vars( $value ) );
		}
		// An empty PHP array is written as []: pass (object) array() for {}.
		if ( is_array( $value ) ) {
			if ( self::is_list( $value ) ) {
				$parts = array();
				foreach ( $value as $item ) {
					$parts[] = self::encode( $item );
				}
				return '[' . implode( ',', $parts ) . ']';
			}
			return self::object( $value );
		}
		return 'null';
	}

	public static function watp_hash( $type, $payload, $previous_hash, $timestamp ) {
		return hash( 'sha256', self::watp_body( $type, $payload, $previous_hash, $timestamp ) );
	}

	public static function watp_body( $type, $payload, $previous_hash, $timestamp ) {
		return '{"type":' . self::text( (string) $type )
			. ',"payload":' . self::encode( $payload )
			. ',"previousHash":' . ( null === $previous_hash ? 'null' : self::text( (string) $previous_hash ) )
			. ',"timestamp":' . self::text( (string) $timestamp ) . '}';
	}

	private static function object( array $fields ) {
		$parts = array();
		foreach ( $fields as $key => $item ) {
			$parts[] = self::text( (string) $key ) . ':' . self::encode( $item );
		}
		return '{' . implode( ',', $parts ) . '}';
	}

	private static function is_list( array $value ) {
		$i = 0;
		foreach ( $value as $key => $unused ) {
			if ( $key !== $i ) {
				return false;
			}
			++$i;
		}
		return true;
	}

	public static function text( $value ) {
		$out = json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS | JSON_INVALID_UTF8_SUBSTITUTE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- core runs outside WordPress too.
		return false === $out ? '""' : $out;
	}

	public static function number( $x ) {
		if ( is_nan( $x ) || is_infinite( $x ) ) {
			return 'null';
		}
		if ( 0.0 === $x ) {
			return '0';
		}
		$sign = $x < 0 ? '-' : '';
		$x    = abs( $x );
		$sci  = '';
		for ( $p = 1; $p <= 17; $p++ ) {
			$sci = sprintf( '%.' . ( $p - 1 ) . 'e', $x );
			if ( (float) $sci === $x ) {
				break;
			}
		}
		list( $mantissa, $exp ) = explode( 'e', $sci );
		$digits                 = rtrim( str_replace( '.', '', $mantissa ), '0' );
		if ( '' === $digits ) {
			$digits = '0';
		}
		$k = strlen( $digits );
		$n = (int) $exp + 1;
		if ( $k <= $n && $n <= 21 ) {
			return $sign . $digits . str_repeat( '0', $n - $k );
		}
		if ( 0 < $n && $n <= 21 ) {
			return $sign . substr( $digits, 0, $n ) . '.' . substr( $digits, $n );
		}
		if ( -6 < $n && $n <= 0 ) {
			return $sign . '0.' . str_repeat( '0', -$n ) . $digits;
		}
		$e = $n - 1;
		$m = 1 === $k ? $digits : $digits[0] . '.' . substr( $digits, 1 );
		return $sign . $m . 'e' . ( $e < 0 ? '-' : '+' ) . abs( $e );
	}
}
