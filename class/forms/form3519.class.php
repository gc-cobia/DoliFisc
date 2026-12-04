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
	public $pdfFile = '3519-sd.pdf';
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
			'identity' => 'DoliFiscSectionIdentity',
			'signature' => 'DoliFiscSectionSignature',
			'reason' => 'DoliFiscSectionReason'
		);
	}

	protected function defineFields(): array
	{
		$f = array();
		$text = function (string $key, string $section, array $pos, array $extra = array()): array {
			return $this->field('text', $section, '', 'DoliFisc3519_'.$key, $pos, $extra);
		};
		$check = function (string $key, string $section, float $x, float $y): array {
			return $this->field('check', $section, '', 'DoliFisc3519_'.$key, array(1, $x, $y));
		};

		$f['R'] = $this->field('amount', 'refund', 'R', 'DoliFisc3519_R', array(1, 486.0, 576.0, 471.8));

		$f['CORR_ADDRESS'] = $text('CORR_ADDRESS', 'identity', array(1, 304.0, 576.0, 230.0, 'L', 300.0), array('multiline' => true));
		$f['CORR_PHONE'] = $text('CORR_PHONE', 'identity', array(1, 342.0, 576.0, 324.0), array('max' => 24));
		$f['NAT_FR'] = $check('NAT_FR', 'identity', 510.7, 410.5);
		$f['NAT_NR'] = $check('NAT_NR', 'identity', 510.7, 421.3);
		$f['NAT_REP'] = $check('NAT_REP', 'identity', 510.9, 432.1);

		$f['SIGNER'] = $text('SIGNER', 'signature', array(1, 176.0, 568.0, 564.4), array('max' => 90));
		$f['AMOUNT'] = $text('AMOUNT', 'signature', array(1, 420.0, 566.0, 618.2, 'R'), array('max' => 20));
		$f['ACCOUNT'] = $check('ACCOUNT', 'signature', 381.0, 626.9);
		$f['IMPUT'] = $check('IMPUT', 'signature', 381.3, 639.2);
		$f['PLACE'] = $text('PLACE', 'signature', array(1, 308.0, 445.0, 679.7), array('max' => 40));
		$f['DATE'] = $text('DATE', 'signature', array(1, 460.0, 570.0, 679.7), array('max' => 20));

		$f['FIRST'] = $check('FIRST', 'reason', 55.6, 716.2);
		$f['FIRST_DATE'] = $text('FIRST_DATE', 'reason', array(1, 170.0, 300.0, 718.2), array('max' => 20));
		$f['CESSATION'] = $check('CESSATION', 'reason', 55.6, 728.4);
		$f['CESSATION_DATE'] = $text('CESSATION_DATE', 'reason', array(1, 182.0, 302.0, 730.4), array('max' => 20));
		$f['OTHER'] = $check('OTHER', 'reason', 55.6, 740.6);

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

	public function defaults(array $values, array $context): array
	{
		$identity = $context['identity'] ?? array();
		$refund = (int) ($values['R'] ?? 0);
		$mode = (string) ($context['payment_mode'] ?? 'transfer');
		return array(
			'NAT_FR' => 1,
			'SIGNER' => (string) ($identity['sign_name_quality'] ?? ''),
			'AMOUNT' => $refund > 0 ? number_format($refund, 0, ',', ' ') : '',
			'ACCOUNT' => ($refund > 0 && $mode !== 'imputation') ? 1 : 0,
			'IMPUT' => ($refund > 0 && $mode === 'imputation') ? 1 : 0,
			'PLACE' => (string) ($identity['sign_place'] ?? ''),
			'DATE' => (string) ($context['sign_date'] ?? '')
		);
	}

	public function getHeaderPositions(): array
	{
		return array(
			'period_label' => array(1, 247.0, 440.0, 156.5),
			'dossier_full' => array('page' => 1, 'baseline' => 120.5, 'centers' => array(462.3, 476.5, 490.65, 504.8, 519.0, 533.15, 547.3, 561.5)),
			'company_name' => array(1, 20.0, 294.0, 239.0, 'rows' => array(-5.5, 1.0)),
			'company_address' => array(1, 20.0, 294.0, 243.0, 'L', 300.0),
			'phone' => array(1, 50.0, 294.0, 324.0),
			'activity' => array(1, 234.0, 576.0, 346.5, 'L', 'style' => 'U'),
			'key_siret' => array('page' => 1, 'baseline' => 378.5, 'centers' => array(172.1, 186.3, 200.5, 214.6, 228.8, 243.0, 257.2, 271.3, 285.5, 299.7, 313.8, 328.0, 342.2, 356.4, 370.5, 384.7))
		);
	}
}
