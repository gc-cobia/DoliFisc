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
require_once __DIR__.'/../classifier.class.php';

/**
 * 3514-SD (cerfa 11744*10, 2 pages): half-yearly instalment of the simplified regime. The period is the
 * civil semester: first one paid in July, second one in December.
 */
class DoliFiscForm3514 extends DoliFiscForm
{
	public $code = '3514';
	public $number = '3514-SD';
	public $vintage = 2015;
	public $label = 'DoliFiscForm3514';
	public $refPrefix = '3514';
	public $sources = array('CA12', '3514');
	public $validYears = array(2015, 2026);
	public $periodKind = 'half';

	/** Share of the TVA of the previous year (line 57 of the CA12) */
	const RATE_JULY = 0.55;
	const RATE_DECEMBER = 0.40;
	/** No instalment below this amount of line 57 */
	const EXEMPTION_BELOW = 1000;
	/** Mention required by the form when no instalment is due */
	const EXEMPTION_MENTION = 'Dispense de paiement';
	/** Smallest refund of VAT on fixed assets */
	const REFUND_MIN = 760;

	public function getSections(): array
	{
		return array(
			'instalment' => 'DoliFiscSectionInstalment',
			'refund' => 'DoliFiscSectionAssetRefund'
		);
	}

	/**
	 * @param string                $key     Field
	 * @param string                $section Section
	 * @param array<string,mixed>   $extra   Other properties
	 * @return array<string,mixed>
	 */
	private function row(string $key, string $section, array $extra = array()): array
	{
		return $this->field('amount', $section, $key, 'DoliFisc3514_'.$key, $extra);
	}

	protected function defineFields(): array
	{
		$f = array();
		$f['01'] = $this->row('01', 'instalment');
		$f['02'] = $this->row('02', 'instalment');
		$f['03'] = $this->row('03', 'instalment', array('formula' => $this->sum(array('01'), array('02'))));
		$f['04'] = $this->field('check', 'instalment', '04', 'DoliFisc3514_04');

		// Mention required by the form when no instalment is due
		$f['CORR'] = $this->field('text', 'instalment', '', 'DoliFiscCorrespondence', array('multiline' => true));

		$f['05'] = $this->row('05', 'refund', array('source' => array('05', 'vat')));
		$f['06'] = $this->row('06', 'refund', array('source' => array('06', 'vat')));
		$f['07'] = $this->row('07', 'refund', array('formula' => $this->sum(array('06'), array('05'))));
		$f['08'] = $this->row('08', 'refund');

		return $f;
	}

	public function bucketsFor(array $allocation, string $territory): ?array
	{
		$map = array(
			DoliFiscClassifier::TAX_COLLECTED => array('05'),
			DoliFiscClassifier::DEDUCT_REVERSAL => array('05'),
			DoliFiscClassifier::TAX_CREDIT_NOTE_SALE => array('06'),
			DoliFiscClassifier::TAX_CREDIT_NOTE_RC => array('06'),
			DoliFiscClassifier::DEDUCT_ASSET => array('06'),
			DoliFiscClassifier::DEDUCT_OTHER => array('06')
		);
		return $map[$allocation['category']] ?? array();
	}

	public function negativeTarget(string $field): string
	{
		return $field === '05' ? '06' : ($field === '06' ? '05' : '');
	}

	/**
	 * Part 2 only concerns a company in a credit position.
	 */
	public function adjust(array $computed): array
	{
		if ((int) ($computed['06'] ?? 0) <= (int) ($computed['05'] ?? 0)) {
			$computed['05'] = 0;
			$computed['06'] = 0;
		}
		return $computed;
	}

	/**
	 * @param string $start Start of the semester
	 * @return string Date on which the instalment of this semester is paid
	 */
	private function paymentDate(string $start): string
	{
		return substr($start, 0, 4).((int) substr($start, 5, 2) <= 6 ? '-07-15' : '-12-15');
	}

	public function carryOver(array $history, string $start, string $end): array
	{
		$paid = $this->paymentDate($start);
		$annual = $this->latest($history, 'CA12', static function (array $entry) use ($paid): bool {
			return $entry['end'] < $paid;
		});
		if ($annual === null) {
			return array('01' => 0, '02' => 0);
		}
		$base = (int) ($annual['values']['57'] ?? 0);
		$share = (int) substr($start, 5, 2) <= 6 ? self::RATE_JULY : self::RATE_DECEMBER;
		$carry = array(
			'01' => $base < self::EXEMPTION_BELOW ? 0 : (int) round(round($base * $share, 4)),
			'02' => 0,
			'CORR' => $base < self::EXEMPTION_BELOW ? self::EXEMPTION_MENTION : ''
		);
		// Credit of the annual return not yet used by an earlier instalment
		$used = 0;
		foreach ($this->perPeriod($history, '3514', function (array $entry) use ($annual, $paid): bool {
			$other = $this->paymentDate($entry['start']);
			return $other > $annual['end'] && $other < $paid;
		}) as $other) {
			$used += min((int) ($other['values']['01'] ?? 0), (int) ($other['values']['02'] ?? 0));
		}
		$carry['02'] = max(0, (int) ($annual['values']['52'] ?? 0) - $used);
		return $carry;
	}

	public function check(array $values, string $periodEnd, array $carry = array()): array
	{
		$errors = array();
		$v = static function (string $key) use ($values): int {
			return (int) ($values[$key] ?? 0);
		};
		if ($v('08') > 0) {
			if ($v('08') < self::REFUND_MIN) {
				$errors[] = array('code' => 'InstalmentRefundBelow', 'params' => array((string) $v('08'), (string) self::REFUND_MIN));
			}
			if ($v('08') > $v('07')) {
				$errors[] = array('code' => 'InstalmentRefundAboveCredit', 'params' => array((string) $v('08'), (string) $v('07')));
			}
			if ($v('01') > 0) {
				$errors[] = array('code' => 'InstalmentWithRefund', 'params' => array((string) $v('01')));
			}
		}
		return $errors;
	}

	public function amountDue(array $values): int
	{
		return (int) ($values['03'] ?? 0);
	}

	public function creditAmount(array $values): int
	{
		return (int) ($values['07'] ?? 0);
	}

	public function periodWarnings(string $start, string $end): array
	{
		$warnings = parent::periodWarnings($start, $end);
		if ($start >= '2027-01-01') {
			$warnings[] = array('code' => 'SimplifiedAbolished', 'params' => array());
		}
		return $warnings;
	}
}
