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
 * 3517-AGR-SD (CA12A, CA12AE for a fiscal year closing during the year), vintage 2026 (cerfa 10968*28,
 * 6 pages): simplified VAT regime of agriculture. The quarterly instalments (3525-bis) are typed.
 */
class DoliFiscFormCA12A extends DoliFiscTaxForm
{
	public $code = 'CA12A';
	public $number = '3517-AGR-SD';
	public $vintage = 2026;
	/** Amounts stay clear of the dotted lines */
	const DOT_BASELINE = 4.5;

	public $pdfFile = '3517-agr-sd.pdf';
	public $label = 'DoliFiscFormCA12A';
	public $refPrefix = 'CA12A';
	public $sources = array('CA12A');
	public $validYears = array(2025, 2026);
	public $periodKind = 'year';

	/** Smallest refund (frame VII) */
	const REFUND_MIN = 150;

	/** Lines with a base and a tax column: line => array(code, top of the dots) */
	const TAXED_LINES = array(
		'04' => array('0207', 163.6), '5A' => array('0151', 178.3), '5C' => array('0105', 193.0),
		'06' => array('0100', 222.5), '07' => array('0201', 237.2), '08' => array('0900', 266.7), '09' => array('0950', 281.4),
		'I1' => array('0210', 310.9), 'I2' => array('0211', 325.6), 'I3' => array('0212', 340.3), 'I4' => array('0213', 355.0), 'I5' => array('0214', 369.7), 'I6' => array('0215', 384.4),
		'9B' => array('0030', 418.5), '9C' => array('0044', 437.8), '10' => array('0970', 452.5), '11' => array('0980', 467.2), '12' => array('0981', 481.9), '13' => array('0031', 496.6)
	);

	public function getSections(): array
	{
		return array(
			'header' => 'DoliFiscSectionHeader',
			'untaxed' => 'DoliFiscSectionUntaxed',
			'gross' => 'DoliFiscSectionGross',
			'deductible' => 'DoliFiscSectionDeductible',
			'result' => 'DoliFiscSectionResult',
			'taxes' => 'DoliFiscSectionTaxes',
			'energy' => 'DoliFiscSectionEnergy',
			'total' => 'DoliFiscSectionTotal',
			'refund' => 'DoliFiscSectionRefund',
			'payment' => 'DoliFiscSectionPayment'
		);
	}

	/**
	 * @param array<int|string,array<string,mixed>> $f       Fields, completed
	 * @param string                                $key     Field
	 * @param string                                $section Section
	 * @param array<int,mixed>|null                 $pos     Position
	 * @param string                                $code    Code
	 * @param array<string,mixed>                   $extra   Other properties
	 */
	private function line(array &$f, string $key, string $section, ?array $pos, string $code = '', array $extra = array()): void
	{
		$f[$key] = $this->field('amount', $section, (string) preg_replace('/_[A-Z]$/', '', $key), 'DoliFiscCA12A_'.$key, $pos, array_merge(array('code' => $code), $extra));
	}

	protected function defineFields(): array
	{
		$f = array();

		foreach (array('CM' => array(276.0, 300.0), 'OPT' => array(302.0, 322.0), 'CODE_SERVICE' => array(324.0, 376.0), 'REGIME' => array(379.0, 433.0)) as $key => $x) {
			$f[$key] = $this->field('text', 'header', '', 'DoliFiscCA12_'.$key, array(1, $x[0], $x[1], 326.0, 'C'), array('max' => 6));
		}

		// Page 2: operations without VAT
		foreach (array('00' => array('0037', 52.2), '01' => array('0032', 76.1), '02' => array('0033', 95.4), '2A' => array('0047', 114.7)) as $key => $def) {
			$this->line($f, (string) $key, 'untaxed', $this->dot(2, 237.3, 293.3, $def[1]), $def[0], array('source' => array((string) $key, 'base')));
		}
		foreach (array('03' => array('0034', 52.2), '3B' => array('0029', 76.1), '3C' => array('0052', 95.4), '3D' => array('0055', 114.7)) as $key => $def) {
			$this->line($f, (string) $key, 'untaxed', $this->dot(2, 520.8, 576.8, $def[1]), $def[0], array('source' => array((string) $key, 'base')));
		}

		// Gross VAT
		$tax = array(469.9, 576.2);
		$taxes = array();
		foreach (self::TAXED_LINES as $line => $def) {
			$line = (string) $line;
			$this->line($f, $line.'_B', 'gross', $this->dot(2, 356.7, 462.9, $def[1]), $def[0], array('column' => 'base', 'label' => 'DoliFiscCA12A_'.$line, 'source' => array($line, 'base')));
			$this->line($f, $line.'_T', 'gross', $this->dot(2, $tax[0], $tax[1], $def[1]), $def[0], array('column' => 'tax', 'label' => 'DoliFiscCA12A_'.$line, 'source' => array($line, 'vat')));
			$taxes[] = $line.'_T';
		}
		$this->line($f, '14', 'gross', $this->dot(2, $tax[0], $tax[1], 511.3), '0600', array('source' => array('14', 'vat')));
		$this->line($f, '4B', 'gross', $this->dot(2, $tax[0], $tax[1], 526.0), '0602');
		$this->line($f, '15', 'gross', $this->dot(2, $tax[0], $tax[1], 541.7), '', array('formula' => $this->sum(array_merge($taxes, array('14', '4B')))));

		// Deductible VAT and net VAT
		$this->line($f, '17', 'deductible', $this->dot(2, $tax[0], $tax[1], 586.9), '0703', array('source' => array('17', 'vat')));
		$this->line($f, '18', 'deductible', $this->dot(2, $tax[0], $tax[1], 601.7), '0702', array('source' => array('18', 'vat')));
		$this->line($f, '19', 'deductible', $this->dot(2, $tax[0], $tax[1], 616.4), '0058');
		$this->line($f, '20', 'deductible', $this->dot(2, $tax[0], $tax[1], 631.2), '0059', array('source' => array('20', 'vat')));
		$this->line($f, '2B', 'deductible', $this->dot(2, $tax[0], $tax[1], 645.9), '0603');
		$f['20A'] = $this->field('number', 'deductible', '20A', 'DoliFiscCA12A_20A', $this->dot(2, 334.8, 383.6, 660.7));
		$this->line($f, '21', 'deductible', $this->dot(2, $tax[0], $tax[1], 676.4), '', array('formula' => $this->sum(array('17', '18', '19', '20', '2B'))));
		$this->line($f, '23', 'result', $this->dot(2, $tax[0], $tax[1], 705.9), '8900', array('formula' => $this->sum(array('15'), array('21'))));
		$this->line($f, '24', 'result', $this->dot(2, $tax[0], $tax[1], 720.6), '0705', array('formula' => $this->sum(array('21'), array('15'))));
		$this->line($f, '25', 'result', $this->dot(2, $tax[0], $tax[1], 750.1), '0018');
		$this->line($f, '28', 'result', $this->dot(2, $tax[0], $tax[1], 779.6), '', array('formula' => $this->sum(array('23'), array('24', '25'))));
		$this->line($f, '29', 'result', $this->dot(2, $tax[0], $tax[1], 794.3), '', array('formula' => $this->sum(array('25'), array('23'))));
		$this->line($f, '30', 'result', $this->dot(2, $tax[0], $tax[1], 809.0), '0020', array('formula' => $this->sum(array('24', '29'))));

		$this->defineTaxes($f);

		// Page 4: energy
		$this->energyFrame($f, 4, array('a' => array(103.8, 152.8), 'b' => array(238.4, 287.4), 'r' => array(377.5, 426.5), 'z' => array(515.7, 564.7)), array(332.9, 354.6, 376.2, 405.9, 439.7, 469.4, 499.1, 528.8, 565.4));

		// Frame VII, page 5 (before frame VI, which uses the amount requested)
		$refund = array(479.4, 575.4);
		$this->line($f, '42', 'refund', $this->dot(5, $refund[0], $refund[1], 32.9), '', array('formula' => $this->sum(array('24'))));
		$this->line($f, '43', 'refund', $this->dot(5, $refund[0], $refund[1], 56.8), '', array('formula' => $this->sum(array('29'))));
		$this->line($f, '44', 'refund', $this->dot(5, $refund[0], $refund[1], 71.6), '', array('formula' => $this->sum(array('42', '43'))));
		$this->line($f, '45', 'refund', $this->dot(5, $refund[0], $refund[1], 86.3), '');
		$this->line($f, '46', 'refund', $this->dot(5, $refund[0], $refund[1], 101.1), '', array('formula' => $this->sum(array('44'), array('45'))));
		$f['CESSATION'] = $this->field('check', 'refund', '', 'DoliFiscCessation', null);
		$f['VII_NAME'] = $this->field('text', 'refund', '', 'DoliFiscRefundName', array(5, 175.0, 573.0, 127.8), array('max' => 90));
		$f['VII_AMOUNT'] = $this->field('text', 'refund', '', 'DoliFiscRefundAmount', array(5, 343.0, 453.0, 151.7, 'R'), array('max' => 13));
		$f['VII_ACCOUNT'] = $this->field('check', 'refund', '', 'DoliFiscRefundAccount', array(5, 359.5, 165.5));
		$f['VII_IMPUT'] = $this->field('check', 'refund', '', 'DoliFiscRefundImputation', array(5, 359.5, 180.5));
		$f['VII_PLACE'] = $this->field('text', 'refund', '', 'DoliFiscSignPlace', array(5, 310.0, 418.0, 196.0), array('max' => 28));
		$f['VII_DATE'] = $this->field('text', 'refund', '', 'DoliFiscSignDate', array(5, 456.0, 568.0, 196.0), array('max' => 10));

		// Frame VI, page 4
		$left = array(241.2, 289.1);
		$right = array(526.8, 574.8);
		$this->line($f, '36', 'total', $this->dot(4, $left[0], $left[1], 632.7), '', array('formula' => $this->sum(array('30'))));
		$this->line($f, '37', 'total', $this->dot(4, $left[0], $left[1], 661.2), '8002', array('formula' => $this->sum(array('45'))));
		$this->line($f, '38', 'total', $this->dot(4, $left[0], $left[1], 692.5), '8003', array('formula' => $this->sum(array('36'), array('37'))));
		$this->line($f, 'Y5', 'total', $this->dot(4, $left[0], $left[1], 728.3), '8113', array('formula' => $this->sum(array('Y4'))));
		$this->line($f, 'X5', 'total', $this->dot(4, $right[0], $right[1], 632.7), '8103', array('formula' => $this->sum(array('X4'))));
		$this->line($f, '39', 'total', $this->dot(4, $right[0], $right[1], 661.2), '8901', array('formula' => $this->sum(array('28'), array('X5'))));
		$this->line($f, '40', 'total', $this->dot(4, $right[0], $right[1], 680.5), '', array('formula' => $this->sum(array('TA'))));
		$this->line($f, 'Z5', 'total', $this->dot(4, $right[0], $right[1], 699.8), '8123', array('formula' => $this->sum(array('Z4'))));
		$this->line($f, '41', 'total', $this->dot(4, $right[0], $right[1], 728.3), '9992', array('formula' => $this->sum(array('39', '40', 'Z5'))));

		// Page 1: payment
		$f['PAY_VIR'] = $this->field('check', 'payment', '', 'DoliFiscPayTransfer', array(1, 158.85, 559.0));
		$f['PAY_IMP'] = $this->field('check', 'payment', '', 'DoliFiscPayImputation', array(1, 158.85, 577.8));
		$f['CORR'] = $this->field('text', 'payment', '', 'DoliFiscCorrespondence', array(1, 20.0, 575.0, 608.0, 'L', 730.0), array('multiline' => true));

		return $f;
	}

	/**
	 * Pages 3 and 4: assimilated taxes.
	 *
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function defineTaxes(array &$f): void
	{
		$net = function (int $page, float $top): array {
			return $this->dot($page, 478.5, 574.5, $top);
		};
		$base = function (int $page, float $top, float $bottom): array {
			return $this->cell($page, 398.0, 445.0, $top, $bottom);
		};

		$this->tax($f, '31', '31', '4220', $net(3, 39.2));
		$this->rated($f, '33', '4213', $base(3, 50.0, 74.0), $net(3, 58.5), 1.0);
		foreach (array('34' => array('4326', 82.5), '35' => array('4314', 101.8), '35C' => array('4236', 116.5), '50A' => array('4253', 131.2), '50B' => array('4254', 145.9), '51' => array('4247', 160.6), '52' => array('4248', 179.9)) as $line => $d) {
			$this->tax($f, (string) $line, (string) $line, $d[0], $net(3, $d[1]));
		}
		$this->counted($f, '53', '4249', 'DoliFiscSubTonnes', $base(3, 195.0, 219.0), $net(3, 203.8));
		$this->counted($f, '54', '4250', 'DoliFiscSubSites', $base(3, 219.0, 243.0), $net(3, 227.8), 125.0);
		$this->tax($f, '55', '55', '4273', $net(3, 271.0));
		$this->tax($f, '56', '56', '4274', $net(3, 285.7));
		$this->phytopharmaceuticals($f, '56A', array($base(3, 311.0, 326.0), $base(3, 326.0, 341.0)), $net(3, 344.7));
		$this->rated($f, '57', '4268', $base(3, 379.0, 402.0), $net(3, 387.3), 11.0);
		$this->rated($f, '58', '4270', $base(3, 402.0, 425.0), $net(3, 410.0), 6.0);
		$this->rated($f, '59', '4269', $base(3, 440.0, 454.0), $net(3, 443.5), 0.5);
		$this->rated($f, '60', '4271', $base(3, 454.0, 469.0), $net(3, 458.2), 0.5);
		$this->heavyVehicles($f, '60A', 3, array(array(202.0, 253.0), array(253.0, 335.0), array(353.0, 445.0)), array(array(508.0, 532.0), array(532.0, 565.0), array(565.0, 589.0), array(589.0, 622.0), array(622.0, 637.0)), $net(3, 640.6));
		$this->vehicleCounts($f, '60B', '4323', $net(3, 659.9), array(
			'DoliFiscSubCO2New' => $base(3, 676.0, 692.0), 'DoliFiscSubCO2Old' => $base(3, 692.0, 726.0), 'DoliFiscSubCO2Other' => $base(3, 726.0, 743.0),
			'DoliFiscSubCO2Electric' => $base(3, 743.0, 766.0), 'DoliFiscSubCO2Exempt' => $base(3, 766.0, 783.0)
		));
		$this->vehicleCounts($f, '60C', '4313', $net(3, 792.0), array('DoliFiscSubPollutantExempt' => $base(4, 14.0, 31.0)));
		$this->vehicleCounts($f, '60D', '4335', $net(4, 44.3), array(
			'DoliFiscSubFleetTaxable' => $base(4, 65.0, 81.0), 'DoliFiscSubFleetLow' => $base(4, 81.0, 98.0), 'DoliFiscSubFleetNew' => $base(4, 98.0, 115.0),
			'DoliFiscSubFleetRented' => $base(4, 115.0, 139.0), 'DoliFiscSubFleetDuration' => $base(4, 139.0, 163.0)
		));
		$this->counted($f, '66', '4294', 'DoliFiscSubHectolitres', $base(4, 163.0, 186.0), $net(4, 171.4));
		$this->counted($f, '67', '4296', 'DoliFiscSubHectolitres', $base(4, 186.0, 209.0), $net(4, 193.8));
		$this->counted($f, '68', '4295', 'DoliFiscSubHectolitres', $base(4, 209.0, 232.0), $net(4, 217.1));

		$f['TA'] = $this->field('amount', 'taxes', 'Total', 'DoliFiscCA12A_TA', $net(4, 236.9), array('formula' => $this->sum($this->taxKeys($f))));
	}

	public function bucketsFor(array $allocation, string $territory): ?array
	{
		if ($allocation['category'] === DoliFiscClassifier::TAX_COLLECTED) {
			$line = $this->taxLine($allocation, $territory);
			return $line === null ? null : array($line);
		}
		$map = array(
			DoliFiscClassifier::PURCHASE_FRANCHISE => array('00'),
			DoliFiscClassifier::SALE_EXPORT => array('01'),
			DoliFiscClassifier::SALE_EXEMPT => array('02'),
			DoliFiscClassifier::SALE_NON_ESTABLISHED => array('02'),
			DoliFiscClassifier::SALE_DISTANCE_EU => array('2A'),
			DoliFiscClassifier::SALE_INTRACOM => array('03'),
			DoliFiscClassifier::SALE_ENERGY_ABROAD => array('3B'),
			DoliFiscClassifier::ACQ_UNTAXED => array('3D'),
			DoliFiscClassifier::TAX_CREDIT_NOTE_SALE => array('20'),
			DoliFiscClassifier::TAX_CREDIT_NOTE_RC => array('20'),
			DoliFiscClassifier::DEDUCT_ASSET => array('17'),
			DoliFiscClassifier::DEDUCT_OTHER => array('18'),
			DoliFiscClassifier::DEDUCT_REVERSAL => array('14')
		);
		return $map[$allocation['category']] ?? array();
	}

	/**
	 * @param array<string,mixed> $allocation Collected VAT
	 * @param string              $territory  Company territory
	 * @return string|null Line, or null if the form has none
	 */
	private function taxLine(array $allocation, string $territory): ?string
	{
		$key = rtrim(rtrim(number_format((float) $allocation['rate'], 3, '.', ''), '0'), '.');
		if ($allocation['origin'] === DoliFiscClassifier::RC_IMPORT) {
			$imports = array('20' => 'I1', '10' => 'I2', '8.5' => 'I3', '5.5' => 'I4', '2.1' => 'I5', '1.05' => 'I6');
			return $imports[$key] ?? null;
		}
		$byOrigin = array(
			DoliFiscClassifier::SALE_TAXED_OTHER => '10',
			DoliFiscClassifier::RC_SERVICES => '9C',
			DoliFiscClassifier::RC_ENERGY => '9B',
			DoliFiscClassifier::RC_DOMESTIC => '12',
			DoliFiscClassifier::RC_NON_ESTABLISHED => '12',
			DoliFiscClassifier::RC_INTRACOM => '13'
		);
		if (isset($byOrigin[$allocation['origin']])) {
			return $byOrigin[$allocation['origin']];
		}
		$overseas = in_array($territory, array('gp', 'mq', 're', 'gf', 'yt'), true);
		if ($key === '2.1') {
			return $overseas ? '06' : '09';
		}
		if ($key === '10' && $territory === 'corsica') {
			return '09';
		}
		$lines = array(
			'20' => '04', '10' => '5A', '5.5' => '5C', '8.5' => '07', '0.9' => '09', '1.75' => '09', '1.05' => '09', '13' => '09',
			'19.6' => '08', '7' => '08', '20.6' => '08', '18.6' => '08'
		);
		return $lines[$key] ?? null;
	}

	public function negativeTarget(string $field): string
	{
		if (substr($field, -2) === '_T' || $field === '14') {
			return '20';
		}
		if (in_array($field, array('17', '18', '20'), true)) {
			return '14';
		}
		return '';
	}

	public function printZero(): array
	{
		return array('41');
	}

	public function carryOver(array $history, string $start, string $end): array
	{
		$previous = $this->latest($history, 'CA12A', static function (array $entry) use ($start): bool {
			return $entry['end'] < $start;
		});
		return array('19' => $previous ? (int) ($previous['values']['38'] ?? 0) : 0);
	}

	public function check(array $values, string $periodEnd, array $carry = array()): array
	{
		$errors = array();
		$v = static function (string $key) use ($values): int {
			return (int) ($values[$key] ?? 0);
		};
		$refund = $v('45');
		if ($refund > 0 && $refund < self::REFUND_MIN && empty($values['CESSATION'])) {
			$errors[] = array('code' => 'AnnualRefundBelow', 'params' => array((string) $refund, (string) self::REFUND_MIN));
		}
		if ($refund > $v('44')) {
			$errors[] = array('code' => 'AnnualRefundAboveMax', 'params' => array((string) $refund, (string) $v('44')));
		}
		if ($v('37') > $v('36')) {
			$errors[] = array('code' => 'CreditUseAboveCredit', 'params' => array((string) $v('37'), (string) $v('36')));
		}
		if ($v('X5') > $v('28')) {
			$errors[] = array('code' => 'ExciseAboveBalance', 'params' => array((string) $v('X5'), (string) $v('28')));
		}
		return $errors;
	}

	public function amountDue(array $values): int
	{
		return (int) ($values['41'] ?? 0);
	}

	public function creditAmount(array $values): int
	{
		return (int) ($values['30'] ?? 0);
	}

	public function defaults(array $values, array $context): array
	{
		return $this->paymentDefaults($this->amountDue($values), $context) + $this->refundDefaults($context, (int) ($values['45'] ?? 0));
	}

	public function consistency(array $values, array $computed): ?array
	{
		$collected = 0;
		foreach (array_keys(self::TAXED_LINES) as $line) {
			$collected += (int) ($values[$line.'_T'] ?? 0);
		}
		return array(
			'collected' => (float) ($collected - (int) ($computed['20'] ?? 0)),
			'deductible' => (float) ((int) ($values['17'] ?? 0) + (int) ($values['18'] ?? 0) - (int) ($values['14'] ?? 0))
		);
	}

	public function periodWarnings(string $start, string $end): array
	{
		$warnings = parent::periodWarnings($start, $end);
		if ($end >= '2026-12-01' && $end <= '2026-12-31') {
			$warnings[] = array('code' => 'NextVintage', 'params' => array());
		}
		return $warnings;
	}

	public function getHeaderPositions(): array
	{
		return array(
			'period' => array('page' => 1, 'baseline' => 132.0, 'centers' => array(359.5, 378.5, 405.0, 434.5, 453.5, 480.0), 'year_digits' => 2),
			'strike_calendar' => array(1, 514.0, 60.7, 550.0),
			'strike_offset' => array(1, 518.0, 51.5, 546.5),
			'company_name' => array(1, 283.0, 572.0, 215.0, 'rows' => array(-4.0, 4.0)),
			'company_address' => array(1, 283.0, 572.0, 243.0, 'L', 278.0),
			'sie_code' => array(1, 16.0, 80.0, 326.0, 'C'),
			'dossier' => array(1, 84.0, 166.0, 326.0, 'C'),
			'dossier_key' => array(1, 170.0, 197.0, 326.0, 'C'),
			'period_code' => array(1, 200.0, 274.0, 326.0, 'C'),
			'siret' => array('page' => 1, 'baseline' => 351.5, 'centers' => array(247.3, 258.25, 269.2, 280.2, 291.15, 302.1, 313.1, 324.05, 335.0, 354.7, 365.7, 376.65, 387.6, 398.6)),
			'vat_number' => array('page' => 1, 'baseline' => 366.5, 'centers' => array(247.3, 258.25, 277.9, 288.9, 308.6, 319.55, 330.5, 341.5, 352.45, 363.4, 374.4, 385.35, 396.3)),
			'sign_date' => array(1, 42.0, 122.0, 516.7),
			'sign_name' => array(1, 272.0, 400.0, 518.9, 'rows' => array(0.0, 7.0)),
			'phone' => array(1, 64.0, 125.0, 531.4)
		);
	}
}
