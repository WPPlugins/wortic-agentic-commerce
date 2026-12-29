<?php
/**
 * Store currency to USD: parity for USD, Banco Central PTAX for BRL.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Fx {

	const PTAX = 'https://olinda.bcb.gov.br/olinda/servico/PTAX/versao/v1/odata/';
	const DAY  = 86400;

	public static function usd_rate( Http $http, $currency, $now ) {
		$currency = strtoupper( (string) $currency );
		if ( 'USD' === $currency ) {
			return array(
				'usd_per_unit' => 1.0,
				'rate'         => 1.0,
				'source'       => 'parity',
				'date'         => gmdate( 'Y-m-d', $now ),
			);
		}
		if ( 'BRL' !== $currency ) {
			return null;
		}
		$from = gmdate( 'm-d-Y', $now - 10 * self::DAY );
		$to   = gmdate( 'm-d-Y', $now );
		$url  = self::PTAX . 'CotacaoDolarPeriodo(dataInicial=@dataInicial,dataFinalCotacao=@dataFinalCotacao)'
			. "?@dataInicial='" . $from . "'&@dataFinalCotacao='" . $to . "'&\$format=json&\$select=cotacaoVenda,dataHoraCotacao";
		$r    = $http->request( 'GET', $url, array( 'accept' => 'application/json' ), null, 15 );
		if ( 200 !== $r['status'] ) {
			return null;
		}
		$data = json_decode( $r['body'], true );
		if ( empty( $data['value'] ) || ! is_array( $data['value'] ) ) {
			return null;
		}
		$last = end( $data['value'] );
		$sell = isset( $last['cotacaoVenda'] ) ? (float) $last['cotacaoVenda'] : 0.0;
		if ( $sell <= 0 ) {
			return null;
		}
		return array(
			'usd_per_unit' => 1 / $sell,
			'rate'         => $sell,
			'source'       => 'bcb_ptax_venda',
			'date'         => substr( (string) $last['dataHoraCotacao'], 0, 10 ),
		);
	}
}
