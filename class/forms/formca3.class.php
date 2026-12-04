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
 * 3310-CA3-SD, vintage 2026 (cerfa 10963*31, 3 pages).
 */
class DoliFiscFormCA3 extends DoliFiscForm
{
	public $code = 'CA3';
	public $number = '3310-CA3-SD';
	public $vintage = 2026;
	public $pdfFile = '3310-ca3-sd.pdf';
	public $label = 'DoliFiscFormCA3';
	public $refPrefix = 'CA3';
	public $sources = array('CA3', '3310A');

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

	// Right edge of the amount columns and vertical offset of the baseline from the top of the dotted line
	const X_A = 296.5;
	const X_E = 576.5;
	const X_BASE = 502.5;
	const X_TAX = 576.5;
	const BASELINE = 4.0;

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
			'total' => 'DoliFiscSectionTotal',
			'payment' => 'DoliFiscSectionPayment'
		);
	}

	/**
	 * @param string $section Section
	 * @param string $line    Line number printed on the form
	 * @param string $code    Four digit code
	 * @param int    $page    Page
	 * @param float  $right   Right edge of the column
	 * @param float  $top     Top of the dotted line
	 * @param float  $width   Width available
	 * @return array<string,mixed>
	 */
	private function amount(string $section, string $line, string $code, int $page, float $right, float $top, float $width = 62): array
	{
		return array(
			'type' => 'amount', 'section' => $section, 'line' => $line, 'code' => $code, 'column' => '',
			'label' => 'DoliFiscCA3_'.$line,
			'pos' => array($page, $right - $width, $right, $top + self::BASELINE)
		);
	}

	protected function defineFields(): array
	{
		$f = array();

		// Page 1: references printed by the administration, typed from the preprinted return
		foreach (array('CM' => array(276.0, 300.0), 'OPT' => array(302.0, 322.0), 'CODE_SERVICE' => array(324.0, 376.0), 'REGIME' => array(379.0, 433.0)) as $key => $x) {
			$f[$key] = array('type' => 'text', 'section' => 'options', 'line' => '', 'code' => '', 'column' => '', 'label' => 'DoliFiscCA12_'.$key, 'max' => 6, 'pos' => array(1, $x[0], $x[1], 291.0, 'C'));
		}

		// Page 1: options
		$checks = array('0001' => 365.2, '0005' => 403.0, '0010' => 428.1);
		foreach ($checks as $code => $y) {
			$f[(string) $code] = array('type' => 'check', 'section' => 'options', 'line' => '', 'code' => (string) $code, 'column' => '', 'label' => 'DoliFiscCA3_C'.$code, 'pos' => array(1, 556.9, $y));
		}

		// Page 2, frame A
		$taxed = array('A1' => array('0979', 48.0), 'A2' => array('0981', 65.0), 'A3' => array('0044', 88.4), 'A4' => array('0056', 110.3), 'A5' => array('0051', 136.2), 'B1' => array('0048', 165.8), 'B2' => array('0031', 183.4), 'B3' => array('0030', 201.0), 'B4' => array('0040', 226.6), 'B5' => array('0036', 250.7));
		foreach ($taxed as $line => $def) {
			$f[$line] = $this->amount('taxed', $line, $def[0], 2, self::X_A, $def[1]);
			$f[$line]['source'] = array($line, 'base');
		}
		$untaxed = array('E1' => array('0032', 48.0), 'E2' => array('0033', 65.0), 'E3' => array('0047', 88.4), 'E4' => array('0052', 110.3), 'E5' => array('0053', 136.2), 'E6' => array('0054', 165.8), 'F1' => array('0055', 183.4), 'F2' => array('0034', 201.0), 'F3' => array('0029', 226.6), 'F4' => array('0049', 250.7), 'F5' => array('0050', 270.7), 'F6' => array('0037', 288.3), 'F7' => array('0043', 309.9), 'F8' => array('0039', 331.5), 'F9' => array('0061', 349.1));
		foreach ($untaxed as $line => $def) {
			$f[$line] = $this->amount('untaxed', $line, $def[0], 2, self::X_E, $def[1]);
			$f[$line]['source'] = array($line, 'base');
		}

		// Frame B: gross VAT
		$rateTops = array(
			'08' => 411.6, '09' => 425.8, '9B' => 439.9, '10' => 471.1, '11' => 485.2,
			'T1' => 516.4, 'T2' => 530.5, 'TC' => 544.7, 'T3' => 558.8, 'T4' => 573.0, 'T5' => 587.1, 'T6' => 601.3, 'T7' => 615.4, '13' => 629.6,
			'P1' => 660.7, 'P2' => 674.9,
			'I1' => 706.0, 'I2' => 720.2, 'I3' => 734.3, 'I4' => 748.5, 'I5' => 762.6, 'I6' => 776.8
		);
		$taxFields = array();
		foreach (self::RATE_LINES as $line => $code) {
			$line = (string) $line;
			$base = $this->amount('gross', $line, $code, 2, self::X_BASE, $rateTops[$line]);
			$base['column'] = 'base';
			$base['source'] = array($line, 'base');
			$tax = $this->amount('gross', $line, $code, 2, self::X_TAX, $rateTops[$line]);
			$tax['column'] = 'tax';
			$tax['source'] = array($line, 'vat');
			$f[$line.'_B'] = $base;
			$f[$line.'_T'] = $tax;
			$taxFields[] = $line.'_T';
		}

		$f['15'] = $this->amount('gross', '15', '0600', 2, self::X_TAX, 797.7);
		$f['15']['source'] = array('15', 'vat');
		$f['15a'] = $this->amount('gross', '15a', '', 2, 327.5, 790.7, 44);
		$f['15b'] = $this->amount('gross', '15b', '', 2, 398.5, 804.5, 44);
		$f['5B'] = $this->amount('gross', '5B', '0602', 2, self::X_TAX, 818.4);

		// Page 3
		$f['16'] = $this->amount('gross', '16', '', 3, self::X_TAX, 18.0);
		$f['16']['formula'] = array('plus' => array_merge($taxFields, array('15', '5B')), 'minus' => array());
		$f['17'] = $this->amount('gross', '17', '0035', 3, self::X_TAX, 31.6);
		$f['17']['source'] = array('17', 'vat');
		$f['18'] = $this->amount('gross', '18', '0038', 3, self::X_TAX, 45.1);
		$f['18']['source'] = array('18', 'vat');

		$f['19'] = $this->amount('deductible', '19', '0703', 3, self::X_TAX, 72.3);
		$f['19']['source'] = array('19', 'vat');
		$f['20'] = $this->amount('deductible', '20', '0702', 3, self::X_TAX, 85.9);
		$f['20']['source'] = array('20', 'vat');
		$f['21'] = $this->amount('deductible', '21', '0059', 3, self::X_TAX, 99.4);
		$f['21']['source'] = array('21', 'vat');
		$f['21a'] = $this->amount('deductible', '21a', '', 3, 219.8, 107.8, 17);
		$f['21b'] = $this->amount('deductible', '21b', '', 3, 293.2, 115.8, 20);
		$f['21c'] = $this->amount('deductible', '21c', '', 3, 350.0, 123.9, 17);
		$f['21c']['source'] = array('21c', 'vat');
		$f['22'] = $this->amount('deductible', '22', '8001', 3, self::X_TAX, 137.1);
		$f['2C'] = $this->amount('deductible', '2C', '0603', 3, self::X_TAX, 150.7);
		$f['22A'] = array('type' => 'text', 'section' => 'deductible', 'line' => '22A', 'code' => '', 'column' => '', 'label' => 'DoliFiscCA3_22A', 'pos' => array(3, 258.0, 291.0, 180.8, 'R'));
		$f['23'] = $this->amount('deductible', '23', '', 3, 573.0, 164.8, 47);
		$f['23']['formula'] = array('plus' => array('19', '20', '21', '22', '2C'), 'minus' => array());
		$f['24'] = $this->amount('deductible', '24', '0710', 3, self::X_TAX, 181.9);
		$f['24']['source'] = array('24', 'vat');
		$f['2E'] = $this->amount('deductible', '2E', '0711', 3, self::X_TAX, 202.4);

		$f['25'] = $this->amount('result', '25', '0705', 3, 294.0, 235.3);
		$f['25']['formula'] = array('plus' => array('23'), 'minus' => array('16'));
		$f['TD'] = $this->amount('result', 'TD', '8900', 3, self::X_TAX, 235.3);
		$f['TD']['formula'] = array('plus' => array('16'), 'minus' => array('23'));

		// Energy excise
		$columns = array('a' => 151.0, 'b' => 291.5, 'r' => 433.5, 'z' => 575.5);
		$rows = array(
			// row => array(top, line (b), code (b), line (a-b), code (a-b), line (Z), code (Z))
			'1' => array(330.3, 'X1', '8100', 'Y1', '8110', 'Z1', '8120'),
			'2' => array(352.4, 'X2', '8101', 'Y2', '8111', 'Z2', '8121'),
			'3' => array(374.5, 'X3', '8102', 'Y3', '8112', 'Z3', '8122'),
			'A' => array(400.7, 'XA', '8105', 'YA', '8115', '', ''),
			'B' => array(430.8, '', '', '', '', 'ZB', '8125'),
			'M1' => array(461.0, 'M1', '8200', 'M4', '8210', 'M7', '8220'),
			'M2' => array(491.1, 'M2', '8201', 'M5', '8211', 'M8', '8221'),
			'M3' => array(521.3, 'M3', '8202', 'M6', '8212', 'M9', '8222')
		);
		$constated = array();
		$imputed = array();
		$remaining = array();
		$paid = array();
		foreach ($rows as $key => $row) {
			if ($row[1] !== '') {
				$a = 'a'.$row[1];
				$f[$a] = $this->amount('energy', $a, '', 3, $columns['a'], $row[0]);
				$constated[] = $a;
				$f[$row[1]] = $this->amount('energy', $row[1], $row[2], 3, $columns['b'], $row[0]);
				$imputed[] = $row[1];
				$f[$row[3]] = $this->amount('energy', $row[3], $row[4], 3, $columns['r'], $row[0]);
				$remaining[] = $row[3];
			}
			if ($row[5] !== '') {
				$f[$row[5]] = $this->amount('energy', $row[5], $row[6], 3, $columns['z'], $row[0]);
				$paid[] = $row[5];
			}
		}
		$totals = array('aT' => array('a', $constated), 'X4' => array('b', $imputed), 'Y4' => array('r', $remaining), 'Z4' => array('z', $paid));
		foreach ($totals as $line => $def) {
			$f[$line] = $this->amount('energy', $line, '', 3, $columns[$def[0]], 558.3);
			$f[$line]['formula'] = array('plus' => $def[1], 'minus' => array());
		}

		// Bottom of page 3
		$f['26'] = $this->amount('total', '26', '8002', 3, 291.5, 610.1);
		$f['AA'] = $this->amount('total', 'AA', '8005', 3, 291.5, 635.7);
		$f['27'] = $this->amount('total', '27', '8003', 3, 291.5, 661.3);
		$f['27']['formula'] = array('plus' => array('25'), 'minus' => array('26', 'AA'));
		$f['Y5'] = $this->amount('total', 'Y5', '8113', 3, 291.5, 691.0);
		$f['Y6'] = $this->amount('total', 'Y6', '8114', 3, 291.5, 724.6);
		$f['X5'] = $this->amount('total', 'X5', '8103', 3, self::X_TAX, 610.1);
		$f['X5']['formula'] = array('plus' => array('X4'), 'minus' => array());
		$f['28'] = $this->amount('total', '28', '8901', 3, self::X_TAX, 635.7);
		$f['28']['formula'] = array('plus' => array('TD'), 'minus' => array('X5'));
		$f['29'] = $this->amount('total', '29', '9979', 3, self::X_TAX, 661.3);
		$f['Z5'] = $this->amount('total', 'Z5', '8123', 3, self::X_TAX, 691.0);
		$f['Z5']['formula'] = array('plus' => array('Z4'), 'minus' => array());
		$f['AB'] = $this->amount('total', 'AB', '9991', 3, self::X_TAX, 724.6);
		$f['32'] = $this->amount('total', '32', '9992', 3, self::X_TAX, 754.3);
		$f['32']['formula'] = array('plus' => array('28', '29', 'Z5'), 'minus' => array('AB'));

		// Page 1: payment, signature
		$f['PAY_VIR'] = array('type' => 'check', 'section' => 'payment', 'line' => '', 'code' => '', 'column' => '', 'label' => 'DoliFiscCA3_PAY_VIR', 'pos' => array(1, 197.85, 516.5));
		$f['PAY_IMP'] = array('type' => 'check', 'section' => 'payment', 'line' => '', 'code' => '', 'column' => '', 'label' => 'DoliFiscCA3_PAY_IMP', 'pos' => array(1, 197.85, 531.2));
		$f['NB_VIR'] = array('type' => 'text', 'section' => 'payment', 'line' => '', 'code' => '', 'column' => '', 'label' => 'DoliFiscCA3_NB_VIR', 'max' => 2, 'pos' => array(1, 394.5, 412.8, 521.0, 'C'));
		$f['CORR'] = array('type' => 'text', 'section' => 'payment', 'line' => '', 'code' => '', 'column' => '', 'label' => 'DoliFiscCA3_CORR', 'multiline' => true, 'pos' => array(1, 20.0, 575.0, 582.0, 'L', 765.0));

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

	public function printZero(): array
	{
		return array('32');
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

	public function defaults(array $values, array $context): array
	{
		$defaults = $this->paymentDefaults($this->amountDue($values), $context);
		$defaults['NB_VIR'] = $defaults['PAY_VIR'] ? '1' : '';
		return $defaults;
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

	public function getHeaderPositions(): array
	{
		$siret = array();
		for ($i = 0; $i < 9; $i++) {
			$siret[] = 247.3 + $i * 10.96;
		}
		for ($i = 0; $i < 5; $i++) {
			$siret[] = 354.7 + $i * 10.96;
		}
		// FR + 2 digit key + 9 digit SIREN
		$vat = array(247.3, 258.3, 277.9, 288.9);
		for ($i = 0; $i < 9; $i++) {
			$vat[] = 308.6 + $i * 10.96;
		}

		return array(
			// Day, month, year of the start then of the end: centers
			// The start year has little room between "/" and "au"
			'period' => array('page' => 1, 'baseline' => 101.0, 'centers' => array(153.9, 174.9, 196.0, 224.1, 244.0, 268.0), 'year_size' => 7),
			'sie_address' => array(1, 285.0, 570.0, 124.0, 'L', 160.0),
			'company_name' => array(1, 285.0, 570.0, 185.5, 'rows' => array(-4.0, 4.0)),
			'company_address' => array(1, 285.0, 570.0, 207.0, 'L', 242.0),
			'sie_code' => array(1, 16.0, 80.0, 291.0, 'C'),
			'dossier' => array(1, 84.0, 165.5, 291.0, 'C'),
			'dossier_key' => array(1, 169.0, 197.0, 291.0, 'C'),
			'period_code' => array(1, 200.0, 274.0, 291.0, 'C'),
			'siret' => array('page' => 1, 'baseline' => 317.4, 'centers' => $siret),
			'vat_number' => array('page' => 1, 'baseline' => 332.1, 'centers' => $vat),
			'sign_date' => array(1, 42.0, 120.0, 474.2),
			'sign_name' => array(1, 172.0, 229.0, 475.9, 'rows' => array(0.0, 7.0)),
			'phone' => array(1, 63.0, 125.0, 489.0)
		);
	}
}
