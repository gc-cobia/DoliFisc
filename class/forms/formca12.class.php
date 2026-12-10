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
 * 3517-S-SD (CA12, CA12E for a fiscal year closing during the year), vintage 2026 (cerfa 11417*27, 7 pages).
 */
class DoliFiscFormCA12 extends DoliFiscTaxForm
{
	public $code = 'CA12';
	public $number = '3517-S-SD';
	public $vintage = 2026;
	public $label = 'DoliFiscFormCA12';
	public $refPrefix = 'CA12';
	public $sources = array('CA12', '3514');
	public $mainFields = array('5A_B', '5A_T', '16', '19', '20', '22', '23', '26', '28', '29', '30', '33', '34', '35', 'VII_d', '51', '56');
	public $summaryFields = array('19', '26', '28', '29');
	public $validYears = array(2025, 2026);
	public $periodKind = 'year';

	/** Smallest refund (notice, frame VII) */
	const REFUND_MIN = 150;
	/** First fiscal year start without the simplified regime */
	const ABOLISHED_FROM = '2027-01-01';

	/** Lines with a base and a tax column: line => code */
	const TAXED_LINES = array(
		'5A' => '0207', '5B' => '0208', '06' => '0105', '6C' => '0151',
		'07' => '0201', '08' => '0100', '09' => '0950', '9A' => '0152',
		'10' => '0900', 'AA' => '0030', 'AB' => '0040', 'AC' => '0044',
		'11' => '0970', '12' => '0980', '13' => '0981'
	);

	public function getSections(): array
	{
		return array(
			'header' => 'DoliFiscSectionOptions',
			'untaxed' => 'DoliFiscSectionUntaxed',
			'gross' => 'DoliFiscSectionGross',
			'deductible' => 'DoliFiscSectionDeductible',
			'result' => 'DoliFiscSectionResult',
			'instalments' => 'DoliFiscSectionInstalments',
			'taxes' => 'DoliFiscSectionTaxes',
			'energy' => 'DoliFiscSectionEnergy',
			'refund' => 'DoliFiscSectionRefund',
			'total' => 'DoliFiscSectionTotal'
		);
	}

	/**
	 * @param array<int|string,array<string,mixed>> $f       Fields, completed
	 * @param string                                $key     Field
	 * @param string                                $section Section
	 * @param string                                $code    Code
	 * @param array<string,mixed>                   $extra   Other properties
	 */
	private function line(array &$f, string $key, string $section, string $code = '', array $extra = array()): void
	{
		$f[$key] = $this->field('amount', $section, (string) preg_replace('/_[A-Z]$/', '', $key), 'DoliFiscCA12_'.$key, array_merge(array('code' => $code), $extra));
	}

	protected function defineFields(): array
	{
		$f = array();

		// Page 1
		$f['0010'] = $this->field('check', 'header', '', 'DoliFiscCA12_0010', array('code' => '0010'));
		// Page 2: operations without VAT
		foreach (array('01' => '0037', '02' => '0032', '03' => '0033', '3A' => '0047', '3B' => '0049') as $key => $code) {
			$this->line($f, (string) $key, 'untaxed', $code, array('source' => array((string) $key, 'base')));
		}
		foreach (array('04' => '0034', '4B' => '0043', '4D' => '0029') as $key => $code) {
			$this->line($f, (string) $key, 'untaxed', $code, array('source' => array((string) $key, 'base')));
		}

		// Gross VAT
		$taxes = array();
		foreach (self::TAXED_LINES as $line => $code) {
			$line = (string) $line;
			$this->line($f, $line.'_B', 'gross', $code, array('column' => 'base', 'label' => 'DoliFiscCA12_'.$line, 'source' => array($line, 'base')));
			$this->line($f, $line.'_T', 'gross', $code, array('column' => 'tax', 'label' => 'DoliFiscCA12_'.$line, 'source' => array($line, 'vat')));
			$taxes[] = $line.'_T';
		}
		$this->line($f, '16', 'gross', '', array('formula' => $this->sum($taxes)));
		$this->line($f, '17', 'gross', '0983');
		$this->line($f, '18', 'gross', '0600', array('source' => array('18', 'vat')));
		$this->line($f, '18P', 'gross', '');
		$this->line($f, 'AD', 'gross', '0602');
		$this->line($f, '19', 'gross', '', array('formula' => $this->sum(array('16', '17', '18', 'AD'))));

		// Deductible VAT
		$this->line($f, '20', 'deductible', '0702', array('source' => array('20', 'vat')));
		$this->line($f, '21', 'deductible', '0704');
		$this->line($f, '22', 'deductible', '', array('formula' => $this->sum(array('20', '21'))));
		$this->line($f, '23', 'deductible', '0703', array('source' => array('23', 'vat')));
		$this->line($f, '24', 'deductible', '0058');
		$this->line($f, '25', 'deductible', '0059', array('source' => array('25', 'vat')));
		$f['25A'] = $this->field('number', 'deductible', '25A', 'DoliFiscCA12_25A');
		$this->line($f, 'AE', 'deductible', '0603');
		$this->line($f, '26', 'deductible', '', array('formula' => $this->sum(array('22', '23', '24', '25', 'AE'))));
		$this->line($f, '2E', 'deductible', '0711');

		// Page 3: net VAT and instalments
		$this->line($f, '28', 'result', '8900', array('formula' => $this->sum(array('19'), array('26'))));
		$this->line($f, '29', 'result', '0705', array('formula' => $this->sum(array('26'), array('19'))));
		foreach (array('1', '2') as $number) {
			$this->line($f, '30A'.$number.'_P', 'instalments', '', array('line' => '30'));
			$this->line($f, '30A'.$number.'_R', 'instalments', '', array('line' => '30'));
		}
		$this->line($f, '30T1', 'instalments', '', array('line' => '30', 'formula' => $this->sum(array('30A1_P', '30A2_P'))));
		$this->line($f, '30T2', 'instalments', '', array('line' => '30', 'formula' => $this->sum(array('30A1_R', '30A2_R'))));
		$this->line($f, '30', 'instalments', '0018', array('formula' => $this->sum(array('30T1', '30T2'))));
		$this->line($f, '33', 'result', '', array('formula' => $this->sum(array('28'), array('29', '30'))));
		$this->line($f, '34', 'result', '', array('formula' => $this->sum(array('30'), array('28'))));
		$this->line($f, '35', 'result', '0020', array('formula' => $this->sum(array('29', '34'))));

		$this->defineTaxes($f);

		// Page 6: energy
		$this->energyFrame($f);

		// Frame VII (before frame VI, which uses the amount requested)
		$this->line($f, 'VII_a', 'refund', '', array('line' => 'a', 'formula' => $this->sum(array('29'))));
		$this->line($f, 'VII_b', 'refund', '', array('line' => 'b', 'formula' => $this->sum(array('34'))));
		$this->line($f, 'VII_c', 'refund', '', array('line' => 'c', 'formula' => $this->sum(array('VII_a', 'VII_b'))));
		$this->line($f, 'VII_d', 'refund', '', array('line' => 'd'));
		$this->line($f, 'VII_e', 'refund', '', array('line' => 'e', 'formula' => $this->sum(array('VII_c'), array('VII_d'))));
		$f['CESSATION'] = $this->field('check', 'refund', '', 'DoliFiscCessation');

		// Frame VI
		$this->line($f, '49', 'total', '', array('formula' => $this->sum(array('35'))));
		$this->line($f, '50', 'total', '8002', array('formula' => $this->sum(array('VII_d'))));
		$this->line($f, '52', 'total', '8004');
		$this->line($f, '51', 'total', '8003', array('formula' => $this->sum(array('49'), array('50', '52'))));
		$this->line($f, 'Y5', 'total', '8113', array('formula' => $this->sum(array('Y4'))));
		$this->line($f, 'X5', 'total', '8103', array('formula' => $this->sum(array('X4'))));
		$this->line($f, '54', 'total', '8901', array('formula' => $this->sum(array('33'), array('X5'))));
		$this->line($f, '55', 'total', '', array('formula' => $this->sum(array('TA'))));
		$this->line($f, 'Z5', 'total', '8123', array('formula' => $this->sum(array('Z4'))));
		$this->line($f, '56', 'total', '9992', array('formula' => $this->sum(array('54', '55', 'Z5'))));
		$this->line($f, '57', 'total', '', array('formula' => $this->sum(array('16'), array('11_T', '12_T', '22'))));
		foreach (array('58J', '58D') as $key) {
			$f[$key] = $this->field('text', 'total', '58', 'DoliFiscCA12_'.$key, array('max' => 4));
		}

		return $f;
	}

	/**
	 * Pages 3 to 5: assimilated taxes.
	 *
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function defineTaxes(array &$f): void
	{

		// Page 3
		$this->rated($f, '36', '4215', 5.0);
		$this->tax($f, '37', '37', '4220');
		$this->rated($f, '38A', '4330', 1.8025);
		$this->rated($f, '38B', '4331', 15.0);
		foreach (array('42' => array('4229', 5.15), '43' => array('4228', 15.0)) as $line => $d) {
			$this->twoBases($f, (string) $line, $d[0], $d[1]);
		}
		foreach (array('43A' => array('4298', 5.15), '43B' => array('4299', 15.0)) as $line => $d) {
			$this->twoBases($f, (string) $line, $d[0], $d[1]);
		}
		$this->counted($f, '44', '4206', 'DoliFiscSubActs', 14.89);
		$this->tax($f, '45', '45', '4314');
		$this->counted($f, '45B', '4325', 'DoliFiscSubPassengers');
		$this->rated($f, '46', '4217', 0.75);
		$this->rated($f, '47', '4213', 1.0);
		foreach (array('4F' => '4238', '4K' => '4236', '4L' => '4239', '4M' => '4326') as $line => $code) {
			$this->tax($f, (string) $line, (string) $line, $code);
		}
		$this->rated($f, '4N', '4334', null);
		foreach (array('60A' => '4253', '60B' => '4254', '61' => '4247', '62' => '4248') as $line => $code) {
			$this->tax($f, (string) $line, (string) $line, $code);
		}
		$this->counted($f, '63', '4249', 'DoliFiscSubTonnes');

		// Page 4
		$this->counted($f, '64', '4250', 'DoliFiscSubSites', 125.0);
		$this->tax($f, '65', '65', '4273');
		$this->tax($f, '66', '66', '4274');
		$this->phytopharmaceuticals($f, '66A');
		$this->rated($f, '67', '4268', 11.0);
		$this->rated($f, '68', '4270', 6.0);
		$this->rated($f, '69', '4269', 0.5);
		$this->rated($f, '70', '4271', 0.5);
		$this->heavyVehicles($f, '70A');
		$this->vehicleCounts($f, '70B', '4323', array('DoliFiscSubCO2New', 'DoliFiscSubCO2Old', 'DoliFiscSubCO2Other', 'DoliFiscSubCO2Electric', 'DoliFiscSubCO2Exempt'));
		$this->vehicleCounts($f, '70C', '4313', array('DoliFiscSubPollutantExempt'));
		$this->vehicleCounts($f, '70D', '4335', array('DoliFiscSubFleetTaxable', 'DoliFiscSubFleetLow', 'DoliFiscSubFleetNew', 'DoliFiscSubFleetRented', 'DoliFiscSubFleetDuration'));
		$this->rated($f, '71', '4256', 20.2);
		$this->rated($f, '72', '4259', 6.9);
		$this->rated($f, '73', '4255', 12.0);
		$this->rated($f, '73A', '4336', 20.2);

		// Page 5
		$this->tax($f, '74', '74', '4266');
		$this->tax($f, '75', '75', '4267');
		$this->rated($f, '76A', '4309', 33.7);
		$this->rated($f, '77A', '4310', null);
		$this->rated($f, '78A', '4311', 10.6);
		$this->rated($f, '76B', '4306', 27.9);
		$this->rated($f, '77B', '4307', null);
		$this->rated($f, '78B', '4308', 6.6);
		$this->rated($f, '79', '4258', 1.8);
		$this->rated($f, '80', '4261', null);
		$this->rated($f, '80A', '4337', 15.0);
		$this->hydrocarbons($f, '84', 5);
		$this->counted($f, '88', '4294', 'DoliFiscSubHectolitres');
		$this->counted($f, '89', '4296', 'DoliFiscSubHectolitres');
		$this->counted($f, '90', '4295', 'DoliFiscSubHectolitres');
		$this->mineralWaters($f, '92', 6);
		$this->taxCell($f, '93_a', '93', '4301', 'DoliFiscSubTsnMarket');
		$this->taxCell($f, '93_b', '93', '4301', 'DoliFiscSubTsnAds');
		$this->tax($f, '93', '93', '4301', $this->sum(array('93_a', '93_b')));
		$this->rated($f, '94', '4322', null);

		$f['TA'] = $this->field('amount', 'taxes', 'Total', 'DoliFiscCA12_TA', array('formula' => $this->sum($this->taxKeys($f))));
	}

	public function bucketsFor(array $allocation, string $territory): ?array
	{
		if ($allocation['category'] === DoliFiscClassifier::TAX_COLLECTED) {
			$line = $this->taxLine($allocation, $territory);
			return $line === null ? null : array($line);
		}
		$map = array(
			DoliFiscClassifier::PURCHASE_FRANCHISE => array('01'),
			DoliFiscClassifier::SALE_EXPORT => array('02'),
			DoliFiscClassifier::SALE_EXEMPT => array('03'),
			DoliFiscClassifier::SALE_DISTANCE_EU => array('3A'),
			DoliFiscClassifier::SALE_INTRACOM => array('04'),
			DoliFiscClassifier::SALE_NON_ESTABLISHED => array('4B'),
			DoliFiscClassifier::SALE_ENERGY_ABROAD => array('4D'),
			DoliFiscClassifier::TAX_CREDIT_NOTE_SALE => array('25'),
			DoliFiscClassifier::TAX_CREDIT_NOTE_RC => array('25'),
			DoliFiscClassifier::DEDUCT_ASSET => array('23'),
			DoliFiscClassifier::DEDUCT_OTHER => array('20'),
			DoliFiscClassifier::DEDUCT_REVERSAL => array('18')
		);
		// The other categories are the bases of frame I (written by the rate lines) and "of which" amounts
		return $map[$allocation['category']] ?? array();
	}

	/**
	 * @param array<string,mixed> $allocation Collected VAT
	 * @param string              $territory  Company territory
	 * @return string|null Line, or null if the form has none
	 */
	private function taxLine(array $allocation, string $territory): ?string
	{
		$byOrigin = array(
			DoliFiscClassifier::SALE_TAXED_OTHER => '11',
			DoliFiscClassifier::RC_SERVICES => 'AC',
			DoliFiscClassifier::RC_NON_ESTABLISHED => 'AB',
			DoliFiscClassifier::RC_ENERGY => 'AA',
			DoliFiscClassifier::RC_DOMESTIC => '13'
		);
		if ($allocation['origin'] === DoliFiscClassifier::RC_IMPORT) {
			return null; // An importer cannot be in the simplified regime
		}
		if (isset($byOrigin[$allocation['origin']])) {
			return $byOrigin[$allocation['origin']];
		}
		$key = rtrim(rtrim(number_format((float) $allocation['rate'], 3, '.', ''), '0'), '.');
		$overseas = in_array($territory, array('gp', 'mq', 're', 'gf', 'yt'), true);
		if ($key === '2.1') {
			return $overseas ? '08' : '09';
		}
		if ($key === '10' && $territory === 'corsica') {
			return '09';
		}
		$lines = array(
			'20' => '5A', '5.5' => '06', '10' => '6C', '8.5' => '07', '0.9' => '09', '1.75' => '09', '1.05' => '09', '13' => '09',
			'19.6' => '10', '7' => '10', '20.6' => '10', '18.6' => '10'
		);
		return $lines[$key] ?? null;
	}

	public function unsupportedAnomaly(array $allocation): string
	{
		// Credit notes of imports are only identified by their import flag: their tax has no origin
		return !empty($allocation['import']) || ($allocation['origin'] ?? '') === DoliFiscClassifier::RC_IMPORT ? 'ImportNotSimplified' : 'UnknownRate';
	}

	public function negativeTarget(string $field): string
	{
		if (substr($field, -2) === '_T' || in_array($field, array('18'), true)) {
			return '25';
		}
		if (in_array($field, array('20', '23', '25'), true)) {
			return '18';
		}
		return '';
	}

	public function nilField(): string
	{
		return '0010';
	}

	public function carryOver(array $history, string $start, string $end): array
	{
		$previous = $this->latest($history, 'CA12', static function (array $entry) use ($start): bool {
			return $entry['end'] < $start;
		});
		$carry = array(
			'24' => $previous ? (int) ($previous['values']['51'] ?? 0) : 0,
			'17' => 0,
			'AE' => 0,
			'30A1_P' => 0,
			'30A2_P' => 0
		);
		foreach ($this->instalments($history, $start, $end) as $instalment) {
			$values = $instalment['values'];
			// Refunds requested during the year, and credit used on the instalments
			$carry['17'] += (int) ($values['08'] ?? 0);
			$carry['AE'] += min((int) ($values['01'] ?? 0), (int) ($values['02'] ?? 0));
			$carry[$instalment['month'] === 7 ? '30A1_P' : '30A2_P'] += (int) ($values['03'] ?? 0);
		}
		return $carry;
	}

	public function check(array $values, string $periodEnd, array $carry = array()): array
	{
		$errors = array();
		$v = static function (string $key) use ($values): int {
			return (int) ($values[$key] ?? 0);
		};
		$refund = $v('VII_d');
		if ($refund > 0 && $refund < self::REFUND_MIN && empty($values['CESSATION'])) {
			$errors[] = array('code' => 'AnnualRefundBelow', 'params' => array((string) $refund, (string) self::REFUND_MIN));
		}
		if ($refund > $v('VII_c')) {
			$errors[] = array('code' => 'AnnualRefundAboveMax', 'params' => array((string) $refund, (string) $v('VII_c')));
		}
		if ($v('50') + $v('52') > $v('49')) {
			$errors[] = array('code' => 'CreditUseAboveCredit', 'params' => array((string) ($v('50') + $v('52')), (string) $v('49')));
		}
		if ($v('X5') > $v('33')) {
			$errors[] = array('code' => 'ExciseAboveBalance', 'params' => array((string) $v('X5'), (string) $v('33')));
		}
		if (!empty($values['0010']) && !$this->hasNoAmount($values)) {
			$errors[] = array('code' => 'NilWithAmounts', 'params' => array());
		}
		return $errors;
	}

	public function amountDue(array $values): int
	{
		return (int) ($values['56'] ?? 0);
	}

	public function creditAmount(array $values): int
	{
		return (int) ($values['35'] ?? 0);
	}

	public function defaults(array $values, array $context): array
	{
		$years = array();
		// Line 58: year of each instalment deducted on line 30, the one falling inside the fiscal year
		$end = (string) ($context['period_end'] ?? '');
		foreach (array('58J' => array(7, '30A1'), '58D' => array(12, '30A2')) as $key => $instalment) {
			$deducted = (int) ($values[$instalment[1].'_P'] ?? 0) + (int) ($values[$instalment[1].'_R'] ?? 0);
			$year = (int) substr($end, 0, 4) - ((int) substr($end, 5, 2) >= $instalment[0] ? 0 : 1);
			$years[$key] = ($deducted > 0 && $end !== '') ? (string) $year : '';
		}
		return $years;
	}

	public function consistency(array $values, array $computed): ?array
	{
		return array(
			'collected' => (float) ((int) ($values['16'] ?? 0) - (int) ($computed['25'] ?? 0)),
			'deductible' => (float) ((int) ($values['20'] ?? 0) + (int) ($values['23'] ?? 0) - (int) ($values['18'] ?? 0))
		);
	}

	public function periodWarnings(string $start, string $end): array
	{
		$warnings = parent::periodWarnings($start, $end);
		if ($start >= self::ABOLISHED_FROM) {
			$warnings[] = array('code' => 'SimplifiedAbolished', 'params' => array());
		} elseif ($end >= self::ABOLISHED_FROM) {
			$warnings[] = array('code' => 'SimplifiedLastYear', 'params' => array());
		}
		if ($end >= '2026-12-01' && $end <= '2026-12-31') {
			$warnings[] = array('code' => 'NextVintage', 'params' => array());
		}
		return $warnings;
	}
}
