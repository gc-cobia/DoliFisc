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

require_once __DIR__.'/form.class.php';

/**
 * 3519-SD (cerfa 11255*16, 4 pages): refund of a VAT credit. The amount comes from line 26 of the CA3 of the
 * same period, else line 08 of the 3514, else frame VII of the CA12.
 */
class DoliFiscForm3519 extends DoliFiscForm
{
	public $code = '3519';
	public $number = '3519-SD';
	public $vintage = 2017;
	public $label = 'DoliFiscForm3519';
	public $refPrefix = '3519';
	public $sources = array('CA3', '3514', 'CA12', 'CA12A');
	public $validYears = array(2017, 2026);
	public $collects = false;

	// Smallest refunds (page 2 of the form)
	const REFUND_MIN = 760;
	const REFUND_MIN_YEAR_END = 150;

	public function getSections(): array
	{
		return array(
			'refund' => 'DoliFiscSectionRefund',
			'reason' => 'DoliFiscSectionReason'
		);
	}

	protected function defineFields(): array
	{
		$f = array();
		$f['R'] = $this->field('amount', 'refund', 'R', 'DoliFisc3519_R');

		foreach (array('FIRST' => 'check', 'FIRST_DATE' => 'text', 'CESSATION' => 'check', 'CESSATION_DATE' => 'text', 'OTHER' => 'check') as $key => $type) {
			$f[$key] = $this->field($type, 'reason', '', 'DoliFisc3519_'.$key, $type === 'text' ? array('max' => 20) : array());
		}

		return $f;
	}

	public function carryOver(array $history, string $start, string $end): array
	{
		$samePeriod = static function (array $entry) use ($start, $end): bool {
			return $entry['start'] === $start && $entry['end'] === $end;
		};
		foreach (array('CA3' => '26', '3514' => '08', 'CA12' => 'VII_d', 'CA12A' => '45') as $code => $field) {
			$code = (string) $code;
			$source = $this->latest($history, $code, $samePeriod);
			if ($source !== null && (int) ($source['values'][$field] ?? 0) > 0) {
				// SOURCE is not a box: it tells the checks which rules apply
				return array('R' => (int) $source['values'][$field], 'SOURCE' => $code);
			}
		}
		return array('R' => 0, 'SOURCE' => '');
	}

	public function check(array $values, string $periodEnd, array $carry = array()): array
	{
		$errors = array();
		$refund = (int) ($values['R'] ?? 0);
		$source = (string) ($carry['SOURCE'] ?? '');
		if ($refund <= 0) {
			return array(array('code' => 'NoRefundAmount', 'params' => array()));
		}
		$min = (substr($periodEnd, 5, 2) === '12' && $source !== '3514') ? self::REFUND_MIN_YEAR_END : self::REFUND_MIN;
		if ($refund < $min) {
			$errors[] = array('code' => 'RefundRequestBelow', 'params' => array((string) $refund, (string) $min));
		}
		// The refund must be the amount written on the return of the same period
		if ($source !== '' && $refund !== (int) ($carry['R'] ?? 0)) {
			$errors[] = array('code' => 'RefundMismatch', 'params' => array((string) $refund, (string) (int) ($carry['R'] ?? 0)));
		}
		return $errors;
	}

	public function carryWarnings(array $carry): array
	{
		$source = (string) ($carry['SOURCE'] ?? '');
		if ($source === '') {
			return array(array('code' => 'RefundNoSource', 'params' => array()));
		}
		if ($source === 'CA12' || $source === 'CA12A') {
			return array(array('code' => 'RefundOnAnnualReturn', 'params' => array()));
		}
		return array();
	}

	public function amountDue(array $values): int
	{
		return 0;
	}

	public function creditAmount(array $values): int
	{
		return (int) ($values['R'] ?? 0);
	}
}
