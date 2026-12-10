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

require_once __DIR__.'/taxform.class.php';
require_once __DIR__.'/../classifier.class.php';

/**
 * 3310-CA3-SD, vintage 2026 (cerfa 10963*31, 3 pages).
 */
class DoliFiscFormCA3 extends DoliFiscTaxForm
{
	public $code = 'CA3';
	public $number = '3310-CA3-SD';
	public $vintage = 2026;
	public $label = 'DoliFiscFormCA3';
	public $refPrefix = 'CA3';
	public $sources = array('CA3', '3310A');
	public $mainFields = array('A1', '08_B', '08_T', '16', '19', '20', '22', '23', '25', 'TD', '26', '27', '28', '32');
	public $summaryFields = array('16', '23', 'TD', '25');

	// Refund thresholds (notice 3310-NOT-CA3-SD, line 26)
	const REFUND_MIN = 760;
	const REFUND_MIN_YEAR_END = 150;

	/** Rate lines of frame B with a base and a tax column */
	const RATE_LINES = array(
		'08' => '0207', '09' => '0105', '9B' => '0151', '10' => '0201', '11' => '0100',
		'T1' => '1120', 'T2' => '1110', 'TC' => '1090', 'T3' => '1081', 'T4' => '1050', 'T5' => '1040', 'T6' => '1010', 'T7' => '0990', '13' => '0900',
		'P1' => '0208', 'P2' => '0152',
		'I1' => '0210', 'I2' => '0211', 'I3' => '0212', 'I4' => '0213', 'I5' => '0214', 'I6' => '0215'
	);

	public function getSections(): array
	{
		return array(
			'options' => 'DoliFiscSectionOptions',
			'taxed' => 'DoliFiscSectionTaxed',
			'untaxed' => 'DoliFiscSectionUntaxed',
			'gross' => 'DoliFiscSectionGross',
			'deductible' => 'DoliFiscSectionDeductible',
			'result' => 'DoliFiscSectionResult',
			'energy' => 'DoliFiscSectionEnergy',
			'total' => 'DoliFiscSectionTotal'
		);
	}

	/**
	 * @param string $section Section
	 * @param string $line    Line number printed on the form
	 * @param string $code    Four digit code
	 * @return array<string,mixed>
	 */
	private function amount(string $section, string $line, string $code = ''): array
	{
		return array(
			'type' => 'amount', 'section' => $section, 'line' => $line, 'code' => $code, 'column' => '',
			'label' => 'DoliFiscCA3_'.$line
		);
	}

	protected function defineFields(): array
	{
		$f = array();

		// Page 1: options
		foreach (array('0001', '0005', '0010') as $code) {
			$f[$code] = $this->field('check', 'options', '', 'DoliFiscCA3_C'.$code, array('code' => $code));
		}

		// Page 2, frame A
		$taxed = array('A1' => '0979', 'A2' => '0981', 'A3' => '0044', 'A4' => '0056', 'A5' => '0051', 'B1' => '0048', 'B2' => '0031', 'B3' => '0030', 'B4' => '0040', 'B5' => '0036');
		foreach ($taxed as $line => $code) {
			$f[$line] = $this->amount('taxed', $line, $code);
			$f[$line]['source'] = array($line, 'base');
		}
		$untaxed = array('E1' => '0032', 'E2' => '0033', 'E3' => '0047', 'E4' => '0052', 'E5' => '0053', 'E6' => '0054', 'F1' => '0055', 'F2' => '0034', 'F3' => '0029', 'F4' => '0049', 'F5' => '0050', 'F6' => '0037', 'F7' => '0043', 'F8' => '0039', 'F9' => '0061');
		foreach ($untaxed as $line => $code) {
			$f[$line] = $this->amount('untaxed', $line, $code);
			$f[$line]['source'] = array($line, 'base');
		}

		// Frame B: gross VAT
		$taxFields = array();
		foreach (self::RATE_LINES as $line => $code) {
			$line = (string) $line;
			$base = $this->amount('gross', $line, $code);
			$base['column'] = 'base';
			$base['source'] = array($line, 'base');
			$tax = $this->amount('gross', $line, $code);
			$tax['column'] = 'tax';
			$tax['source'] = array($line, 'vat');
			$f[$line.'_B'] = $base;
			$f[$line.'_T'] = $tax;
			$taxFields[] = $line.'_T';
		}

		$f['15'] = $this->amount('gross', '15', '0600');
		$f['15']['source'] = array('15', 'vat');
		$f['15a'] = $this->amount('gross', '15a');
		$f['15b'] = $this->amount('gross', '15b');
		$f['5B'] = $this->amount('gross', '5B', '0602');

		// Page 3
		$f['16'] = $this->amount('gross', '16');
		$f['16']['formula'] = array('plus' => array_merge($taxFields, array('15', '5B')), 'minus' => array());
		$f['17'] = $this->amount('gross', '17', '0035');
		$f['17']['source'] = array('17', 'vat');
		$f['18'] = $this->amount('gross', '18', '0038');
		$f['18']['source'] = array('18', 'vat');

		$f['19'] = $this->amount('deductible', '19', '0703');
		$f['19']['source'] = array('19', 'vat');
		$f['20'] = $this->amount('deductible', '20', '0702');
		$f['20']['source'] = array('20', 'vat');
		$f['21'] = $this->amount('deductible', '21', '0059');
		$f['21']['source'] = array('21', 'vat');
		$f['21a'] = $this->amount('deductible', '21a');
		$f['21b'] = $this->amount('deductible', '21b');
		$f['21c'] = $this->amount('deductible', '21c');
		$f['21c']['source'] = array('21c', 'vat');
		$f['22'] = $this->amount('deductible', '22', '8001');
		$f['2C'] = $this->amount('deductible', '2C', '0603');
		$f['22A'] = $this->field('text', 'deductible', '22A', 'DoliFiscCA3_22A');
		$f['23'] = $this->amount('deductible', '23');
		$f['23']['formula'] = array('plus' => array('19', '20', '21', '22', '2C'), 'minus' => array());
		$f['24'] = $this->amount('deductible', '24', '0710');
		$f['24']['source'] = array('24', 'vat');
		$f['2E'] = $this->amount('deductible', '2E', '0711');

		$f['25'] = $this->amount('result', '25', '0705');
		$f['25']['formula'] = array('plus' => array('23'), 'minus' => array('16'));
		$f['TD'] = $this->amount('result', 'TD', '8900');
		$f['TD']['formula'] = array('plus' => array('16'), 'minus' => array('23'));

		$this->energyFrame($f);

		// Bottom of page 3
		$f['26'] = $this->amount('total', '26', '8002');
		$f['AA'] = $this->amount('total', 'AA', '8005');
		$f['27'] = $this->amount('total', '27', '8003');
		$f['27']['formula'] = array('plus' => array('25'), 'minus' => array('26', 'AA'));
		$f['Y5'] = $this->amount('total', 'Y5', '8113');
		$f['Y6'] = $this->amount('total', 'Y6', '8114');
		$f['X5'] = $this->amount('total', 'X5', '8103');
		$f['X5']['formula'] = array('plus' => array('X4'), 'minus' => array());
		$f['28'] = $this->amount('total', '28', '8901');
		$f['28']['formula'] = array('plus' => array('TD'), 'minus' => array('X5'));
		$f['29'] = $this->amount('total', '29', '9979');
		$f['Z5'] = $this->amount('total', 'Z5', '8123');
		$f['Z5']['formula'] = array('plus' => array('Z4'), 'minus' => array());
		$f['AB'] = $this->amount('total', 'AB', '9991');
		$f['32'] = $this->amount('total', '32', '9992');
		$f['32']['formula'] = array('plus' => array('28', '29', 'Z5'), 'minus' => array('AB'));

		return $f;
	}

	public function bucketsFor(array $allocation, string $territory): ?array
	{
		$map = array(
			DoliFiscClassifier::SALE_TAXED => array('A1'),
			DoliFiscClassifier::SALE_TAXED_OTHER => array('A2'),
			DoliFiscClassifier::SALE_EXPORT => array('E1'),
			DoliFiscClassifier::SALE_EXEMPT => array('E2'),
			DoliFiscClassifier::SALE_DISTANCE_EU => array('E3'),
			DoliFiscClassifier::SALE_INTRACOM => array('F2'),
			DoliFiscClassifier::SALE_ENERGY_ABROAD => array('F3'),
			DoliFiscClassifier::SALE_NON_ESTABLISHED => array('F7'),
			DoliFiscClassifier::ACQ_UNTAXED => array('F1'),
			DoliFiscClassifier::PURCHASE_FRANCHISE => array('F6'),
			// Subcontracting in the building trade and other domestic reverse charge: line A2 (notice)
			DoliFiscClassifier::RC_DOMESTIC => array('A2'),
			DoliFiscClassifier::RC_SERVICES => array('A3'),
			DoliFiscClassifier::RC_IMPORT => array('A4'),
			DoliFiscClassifier::RC_ENERGY => array('B3'),
			DoliFiscClassifier::RC_NON_ESTABLISHED => array('B4'),
			DoliFiscClassifier::RC_INTRACOM => array('B2'),
			DoliFiscClassifier::REGUL_SALE_TAXED => array('B5'),
			DoliFiscClassifier::REGUL_SALE_UNTAXED => array('F8'),
			DoliFiscClassifier::TAX_CREDIT_NOTE_SALE => array('21', '21c'),
			// Self-assessed VAT cancelled by a supplier credit note
			DoliFiscClassifier::TAX_CREDIT_NOTE_RC => array('21', '21c'),
			DoliFiscClassifier::TAX_INTRACOM_PART => array('17'),
			DoliFiscClassifier::TAX_MONACO_PART => array('18'),
			DoliFiscClassifier::DEDUCT_ASSET => array('19'),
			DoliFiscClassifier::DEDUCT_OTHER => array('20'),
			DoliFiscClassifier::DEDUCT_IMPORT_PART => array('24'),
			DoliFiscClassifier::DEDUCT_REVERSAL => array('15')
		);
		if ($allocation['category'] === DoliFiscClassifier::TAX_COLLECTED) {
			$line = $this->rateLine($allocation['rate'], $allocation['import'], $territory);
			return $line === null ? null : array($line);
		}
		return $map[$allocation['category']] ?? null;
	}

	/**
	 * Line of frame B for a rate.
	 *
	 * @param float  $rate      VAT rate
	 * @param bool   $import    Import
	 * @param string $territory Company territory
	 * @return string|null Line, or null for a rate the form has no automatic line for
	 */
	public function rateLine(float $rate, bool $import, string $territory): ?string
	{
		$key = rtrim(rtrim(number_format($rate, 3, '.', ''), '0'), '.');
		if ($import) {
			$lines = array('20' => 'I1', '10' => 'I2', '8.5' => 'I3', '5.5' => 'I4', '2.1' => 'I5', '1.05' => 'I6');
			return $lines[$key] ?? null;
		}
		$overseas = in_array($territory, array('gp', 'mq', 're', 'gf', 'yt'), true);
		if ($key === '2.1') {
			if ($overseas) {
				return '11';
			}
			return $territory === 'corsica' ? 'T4' : 'T6';
		}
		if ($key === '10' && $territory === 'corsica') {
			return 'T3';
		}
		$lines = array(
			'20' => '08', '5.5' => '09', '10' => '9B', '8.5' => '10', '1.75' => 'T1', '1.05' => 'T2', '0.9' => 'T5',
			// Former rates
			'19.6' => '13', '7' => '13', '20.6' => '13', '18.6' => '13'
		);
		return $lines[$key] ?? null;
	}

	public function negativeTarget(string $field): string
	{
		// B5 corrects sales to customers. A2 also holds reverse charged purchases: a negative total there has
		// no correction line, it is reported and not moved
		if ($field === 'A1') {
			return 'B5';
		}
		if (in_array($field, array('E1', 'E2', 'E3', 'F2', 'F3', 'F7'), true)) {
			return 'F8';
		}
		// Negative gross VAT is recovered on line 21, negative deductions are paid back on line 15
		if (substr($field, -2) === '_T') {
			return '21';
		}
		if (in_array($field, array('19', '20'), true)) {
			return '15';
		}
		if ($field === '15') {
			return '21';
		}
		if ($field === '21') {
			return '15';
		}
		return '';
	}

	/**
	 * @param string $periodEnd End of the period (Y-m-d)
	 * @return int Smallest refund that can be requested
	 */
	public function refundThreshold(string $periodEnd): int
	{
		return substr($periodEnd, 5, 2) === '12' ? self::REFUND_MIN_YEAR_END : self::REFUND_MIN;
	}

	public function check(array $values, string $periodEnd, array $carry = array()): array
	{
		$errors = array();
		$v = static function (string $key) use ($values): int {
			return (int) ($values[$key] ?? 0);
		};
		if ($v('26') > 0) {
			$min = $this->refundThreshold($periodEnd);
			if ($v('26') < $min) {
				$errors[] = array('code' => 'RefundBelowThreshold', 'params' => array((string) $v('26'), (string) $min));
			}
			if ($v('26') > $v('25')) {
				$errors[] = array('code' => 'RefundAboveCredit', 'params' => array((string) $v('26'), (string) $v('25')));
			}
		}
		if ($v('26') + $v('AA') > $v('25') && $v('AA') > 0) {
			$errors[] = array('code' => 'TransferAboveCredit', 'params' => array((string) $v('AA'), (string) $v('25')));
		}
		if ($v('X5') > $v('TD')) {
			$errors[] = array('code' => 'ExciseAboveVatDue', 'params' => array((string) $v('X5'), (string) $v('TD')));
		}
		if ($v('Y5') > 0 && $v('Y6') > 0) {
			$errors[] = array('code' => 'Y5Y6Exclusive', 'params' => array());
		}
		if ($v('AB') > $v('28') + $v('29') + $v('Z5')) {
			$errors[] = array('code' => 'GroupAboveTotal', 'params' => array());
		}
		if (!empty($values['0010'])) {
			foreach ($this->getFields() as $key => $field) {
				if ($field['type'] === 'amount' && $v((string) $key) !== 0) {
					$errors[] = array('code' => 'NilWithAmounts', 'params' => array());
					break;
				}
			}
		}
		return $errors;
	}

	public function amountDue(array $values): int
	{
		return (int) ($values['32'] ?? 0);
	}

	public function creditAmount(array $values): int
	{
		return (int) ($values['25'] ?? 0);
	}

	public function nilField(): string
	{
		return '0010';
	}

	public function carryOver(array $history, string $start, string $end): array
	{
		$previous = $this->latest($history, 'CA3', static function (array $entry) use ($start): bool {
			return $entry['end'] < $start;
		});
		// Taxes of the annex 3310-A of the same period, unless it is filed on its own
		$annex = $this->latest($history, '3310A', static function (array $entry) use ($start, $end): bool {
			return $entry['start'] === $start && $entry['end'] === $end && empty($entry['values']['ALONE']);
		});
		return array(
			'22' => $previous ? (int) ($previous['values']['27'] ?? 0) : 0,
			'29' => $annex ? (int) ($annex['values']['TOTAL'] ?? 0) : 0
		);
	}

	public function consistency(array $values, array $computed): ?array
	{
		$gross = 0;
		foreach ($this->getFields() as $key => $field) {
			if ($field['section'] === 'gross' && $field['column'] === 'tax') {
				$gross += (int) ($values[$key] ?? 0);
			}
		}
		return array(
			'collected' => (float) ($gross - (int) ($values['21c'] ?? 0)),
			'deductible' => (float) ((int) ($values['19'] ?? 0) + (int) ($values['20'] ?? 0) - (int) ($values['15'] ?? 0))
		);
	}
}
