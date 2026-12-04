<?php
/*
 * Copyright (C) 2026 DoliFisc
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

declare(strict_types=1);

require_once __DIR__.'/classifier.class.php';
require_once __DIR__.'/forms/form.class.php';

/**
 * Classifies the collected lines and adds them up per line of a form.
 * Pure functions: no database, no Dolibarr object.
 */
class DoliFiscAggregator
{
	/**
	 * @param array<int,array<string,mixed>> $records Lines (see DoliFiscClassifier), with factor_invoice, factor_payment,
	 *                                                source_type, source_id, line_id, source_ref, date_invoice
	 * @param array<string,mixed>            $context Company context
	 * @param DoliFiscForm                   $form    Form definition
	 * @return array{buckets:array<int|string,array{base:float,vat:float}>,audit:array<int,array<string,mixed>>,anomalies:array<int,array<string,mixed>>}
	 */
	public static function aggregate(array $records, array $context, DoliFiscForm $form): array
	{
		$buckets = array();
		$audit = array();
		$anomalies = array();

		foreach ($records as $record) {
			$basis = DoliFiscClassifier::exigibility($record, $context);
			// Expense reports have no delivery date
			$factor = (float) ($record['factor_'.$basis] ?? $record['factor_invoice']);
			if (abs($factor) < 0.0000001) {
				continue;
			}
			$result = DoliFiscClassifier::classify($record, $context);

			foreach ($result['anomalies'] as $anomaly) {
				self::addAnomaly($anomalies, $anomaly['level'], $anomaly['code'], $record, (float) $record['base'] * $factor, (float) $record['vat'] * $factor);
			}

			// A tax without a line makes the whole operation unusable: report it, do not count only a part of it
			$targets = array();
			$unsupported = '';
			foreach ($result['allocations'] as $index => $allocation) {
				$lines = $form->bucketsFor($allocation, (string) $context['company_territory']);
				if ($lines === null) {
					$unsupported = $form->unsupportedAnomaly($allocation);
					break;
				}
				$targets[$index] = $lines;
			}
			if ($unsupported !== '') {
				self::addAnomaly($anomalies, DoliFiscClassifier::LEVEL_ERROR, $unsupported, $record, (float) $record['base'] * $factor, (float) $record['vat'] * $factor);
				continue;
			}

			foreach ($result['allocations'] as $index => $allocation) {
				foreach ($targets[$index] as $bucket) {
					$base = $allocation['base'] * $factor;
					$vat = $allocation['vat'] * $factor;
					if (!isset($buckets[$bucket])) {
						$buckets[$bucket] = array('base' => 0.0, 'vat' => 0.0);
					}
					$buckets[$bucket]['base'] += $base;
					$buckets[$bucket]['vat'] += $vat;
					$audit[] = array(
						'bucket' => (string) $bucket,
						'source_type' => (string) $record['source_type'],
						'fk_source' => (int) $record['source_id'],
						'fk_source_line' => (int) $record['line_id'],
						'source_ref' => (string) $record['source_ref'],
						'date_source' => (string) $record['date_invoice'],
						'base_ht' => $base,
						'vat' => $vat,
						'rate' => (float) $allocation['rate'],
						'factor' => $factor
					);
				}
			}
		}

		return array('buckets' => $buckets, 'audit' => $audit, 'anomalies' => array_values($anomalies));
	}

	/**
	 * One anomaly per source document and code: the amounts of its lines are added.
	 *
	 * @param array<string,array<string,mixed>> $anomalies Anomalies, completed
	 * @param string                            $level     Level
	 * @param string                            $code      Code
	 * @param array<string,mixed>               $record    Line
	 * @param float                             $base      Base excluding tax
	 * @param float                             $vat       VAT
	 * @return void
	 */
	private static function addAnomaly(array &$anomalies, string $level, string $code, array $record, float $base, float $vat): void
	{
		$key = $code.'|'.$record['source_type'].'|'.$record['source_id'];
		if (!isset($anomalies[$key])) {
			$anomalies[$key] = array(
				'level' => $level,
				'code' => $code,
				'source_type' => (string) $record['source_type'],
				'source_id' => (int) $record['source_id'],
				'source_ref' => (string) $record['source_ref'],
				'base' => 0.0,
				'vat' => 0.0
			);
		}
		$anomalies[$key]['base'] = round($anomalies[$key]['base'] + $base, 2);
		$anomalies[$key]['vat'] = round($anomalies[$key]['vat'] + $vat, 2);
	}
}
