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
	public $pdfFile = '3514-sd.pdf';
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
			'header' => 'DoliFiscSectionHeader',
			'instalment' => 'DoliFiscSectionInstalment',
			'refund' => 'DoliFiscSectionAssetRefund',
			'payment' => 'DoliFiscSectionPayment'
		);
	}

	/**
	 * @param string                $key     Field
	 * @param string                $section Section
	 * @param float                 $top     Top of the row
	 * @param float                 $bottom  Bottom of the row
	 * @param array<string,mixed>   $extra   Other properties
	 * @return array<string,mixed>
	 */
	private function row(string $key, string $section, float $top, float $bottom, array $extra = array()): array
	{
		return $this->field('amount', $section, $key, 'DoliFisc3514_'.$key, $this->cell(2, 460.0, 573.0, $top, $bottom), $extra);
	}

	protected function defineFields(): array
	{
		$f = array();
		foreach (array('CDI' => array(217.0, 250.0), 'CODE_SERVICE' => array(252.0, 292.0), 'REGIME' => array(294.0, 339.0)) as $key => $x) {
			$f[$key] = $this->field('text', 'header', '', 'DoliFisc3514_'.$key, array(1, $x[0], $x[1], 295.5, 'C'), array('max' => 8));
		}
		$f['ETAB_ADDRESS'] = $this->field('text', 'header', '', 'DoliFisc3514_ETAB_ADDRESS', array(1, 30.0, 206.0, 215.0, 'L', 241.0), array('multiline' => true));

		$f['01'] = $this->row('01', 'instalment', 111.0, 136.0);
		$f['02'] = $this->row('02', 'instalment', 136.0, 171.0);
		$f['03'] = $this->row('03', 'instalment', 171.0, 194.0, array('formula' => $this->sum(array('01'), array('02'))));
		$f['04'] = $this->field('check', 'instalment', '04', 'DoliFisc3514_04', array(2, 485.1, 209.35));

		$f['05'] = $this->row('05', 'refund', 250.0, 275.0, array('source' => array('05', 'vat')));
		$f['06'] = $this->row('06', 'refund', 275.0, 300.0, array('source' => array('06', 'vat')));
		$f['07'] = $this->row('07', 'refund', 300.0, 326.0, array('formula' => $this->sum(array('06'), array('05'))));
		$f['08'] = $this->row('08', 'refund', 326.0, 374.0);

		$f['PAY_VIR'] = $this->field('check', 'payment', '', 'DoliFiscPayTransfer', array(1, 195.55, 753.85));
		$f['PAY_IMP'] = $this->field('check', 'payment', '', 'DoliFiscPayImputation', array(1, 195.55, 766.85));
		$f['CORR'] = $this->field('text', 'payment', '', 'DoliFiscCorrespondence', array(1, 30.0, 570.0, 595.0, 'L', 690.0), array('multiline' => true));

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

	public function printZero(): array
	{
		return array('03');
	}

	public function amountDue(array $values): int
	{
		return (int) ($values['03'] ?? 0);
	}

	public function creditAmount(array $values): int
	{
		return (int) ($values['07'] ?? 0);
	}

	public function defaults(array $values, array $context): array
	{
		return $this->paymentDefaults($this->amountDue($values), $context);
	}

	public function periodWarnings(string $start, string $end): array
	{
		$warnings = parent::periodWarnings($start, $end);
		if ($start >= '2027-01-01') {
			$warnings[] = array('code' => 'SimplifiedAbolished', 'params' => array());
		}
		return $warnings;
	}

	public function getHeaderPositions(): array
	{
		return array(
			'deadline' => array(1, 138.0, 185.0, 141.0, 'C'),
			'sie_address' => array(1, 240.0, 552.0, 118.0, 'L', 180.0),
			'company_block' => array(1, 240.0, 552.0, 188.0, 'L', 250.0),
			'sie_code' => array(1, 24.0, 111.0, 295.5, 'C'),
			'dossier' => array(1, 115.0, 189.0, 295.5, 'C'),
			'dossier_key' => array(1, 193.0, 214.0, 295.5, 'C'),
			'vat_siret' => array('page' => 1, 'baseline' => 307.5, 'centers' => array(58.5, 73.05, 87.35, 101.65, 116.15, 130.45, 144.95, 159.4, 173.5, 188.0, 202.75, 217.05, 231.55, 246.15, 260.3, 274.6, 288.6, 302.25)),
			'sign_date' => array(1, 48.0, 135.0, 719.8),
			// Under the printed "Signature :", beside the telephone
			'sign_name' => array(1, 143.0, 214.0, 731.1, 'rows' => array(0.0, 7.0)),
			'phone' => array(1, 68.0, 134.0, 731.1)
		);
	}
}
