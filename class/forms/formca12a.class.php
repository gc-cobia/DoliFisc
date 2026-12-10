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
	public $label = 'DoliFiscFormCA12A';
	public $refPrefix = 'CA12A';
	public $sources = array('CA12A');
	public $mainFields = array('04_B', '04_T', '15', '17', '18', '21', '23', '24', '25', '28', '29', '30', '38', '41', '45');
	public $summaryFields = array('15', '21', '23', '24');
	public $validYears = array(2025, 2026);
	public $periodKind = 'year';

	/** Smallest refund (frame VII) */
	const REFUND_MIN = 150;

	/** Lines with a base and a tax column: line => code */
	const TAXED_LINES = array(
		'04' => '0207', '5A' => '0151', '5C' => '0105',
		'06' => '0100', '07' => '0201', '08' => '0900', '09' => '0950',
		'I1' => '0210', 'I2' => '0211', 'I3' => '0212', 'I4' => '0213', 'I5' => '0214', 'I6' => '0215',
		'9B' => '0030', '9C' => '0044', '10' => '0970', '11' => '0980', '12' => '0981', '13' => '0031'
	);

	public function getSections(): array
	{
		return array(
			'untaxed' => 'DoliFiscSectionUntaxed',
			'gross' => 'DoliFiscSectionGross',
			'deductible' => 'DoliFiscSectionDeductible',
			'result' => 'DoliFiscSectionResult',
			'taxes' => 'DoliFiscSectionTaxes',
			'energy' => 'DoliFiscSectionEnergy',
			'total' => 'DoliFiscSectionTotal',
			'refund' => 'DoliFiscSectionRefund'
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
		$f[$key] = $this->field('amount', $section, (string) preg_replace('/_[A-Z]$/', '', $key), 'DoliFiscCA12A_'.$key, array_merge(array('code' => $code), $extra));
	}

	protected function defineFields(): array
	{
		$f = array();

		// Page 2: operations without VAT
		foreach (array('00' => '0037', '01' => '0032', '02' => '0033', '2A' => '0047') as $key => $code) {
			$this->line($f, (string) $key, 'untaxed', $code, array('source' => array((string) $key, 'base')));
		}
		foreach (array('03' => '0034', '3B' => '0029', '3C' => '0052', '3D' => '0055') as $key => $code) {
			$this->line($f, (string) $key, 'untaxed', $code, array('source' => array((string) $key, 'base')));
		}

		// Gross VAT
		$taxes = array();
		foreach (self::TAXED_LINES as $line => $code) {
			$line = (string) $line;
			$this->line($f, $line.'_B', 'gross', $code, array('column' => 'base', 'label' => 'DoliFiscCA12A_'.$line, 'source' => array($line, 'base')));
			$this->line($f, $line.'_T', 'gross', $code, array('column' => 'tax', 'label' => 'DoliFiscCA12A_'.$line, 'source' => array($line, 'vat')));
			$taxes[] = $line.'_T';
		}
		$this->line($f, '14', 'gross', '0600', array('source' => array('14', 'vat')));
		$this->line($f, '4B', 'gross', '0602');
		$this->line($f, '15', 'gross', '', array('formula' => $this->sum(array_merge($taxes, array('14', '4B')))));

		// Deductible VAT and net VAT
		$this->line($f, '17', 'deductible', '0703', array('source' => array('17', 'vat')));
		$this->line($f, '18', 'deductible', '0702', array('source' => array('18', 'vat')));
		$this->line($f, '19', 'deductible', '0058');
		$this->line($f, '20', 'deductible', '0059', array('source' => array('20', 'vat')));
		$this->line($f, '2B', 'deductible', '0603');
		$f['20A'] = $this->field('number', 'deductible', '20A', 'DoliFiscCA12A_20A');
		$this->line($f, '21', 'deductible', '', array('formula' => $this->sum(array('17', '18', '19', '20', '2B'))));
		$this->line($f, '23', 'result', '8900', array('formula' => $this->sum(array('15'), array('21'))));
		$this->line($f, '24', 'result', '0705', array('formula' => $this->sum(array('21'), array('15'))));
		$this->line($f, '25', 'result', '0018');
		$this->line($f, '28', 'result', '', array('formula' => $this->sum(array('23'), array('24', '25'))));
		$this->line($f, '29', 'result', '', array('formula' => $this->sum(array('25'), array('23'))));
		$this->line($f, '30', 'result', '0020', array('formula' => $this->sum(array('24', '29'))));

		$this->defineTaxes($f);

		// Page 4: energy
		$this->energyFrame($f);

		// Frame VII, page 5 (before frame VI, which uses the amount requested)
		$this->line($f, '42', 'refund', '', array('formula' => $this->sum(array('24'))));
		$this->line($f, '43', 'refund', '', array('formula' => $this->sum(array('29'))));
		$this->line($f, '44', 'refund', '', array('formula' => $this->sum(array('42', '43'))));
		$this->line($f, '45', 'refund', '');
		$this->line($f, '46', 'refund', '', array('formula' => $this->sum(array('44'), array('45'))));
		$f['CESSATION'] = $this->field('check', 'refund', '', 'DoliFiscCessation');

		// Frame VI, page 4
		$this->line($f, '36', 'total', '', array('formula' => $this->sum(array('30'))));
		$this->line($f, '37', 'total', '8002', array('formula' => $this->sum(array('45'))));
		$this->line($f, '38', 'total', '8003', array('formula' => $this->sum(array('36'), array('37'))));
		$this->line($f, 'Y5', 'total', '8113', array('formula' => $this->sum(array('Y4'))));
		$this->line($f, 'X5', 'total', '8103', array('formula' => $this->sum(array('X4'))));
		$this->line($f, '39', 'total', '8901', array('formula' => $this->sum(array('28'), array('X5'))));
		$this->line($f, '40', 'total', '', array('formula' => $this->sum(array('TA'))));
		$this->line($f, 'Z5', 'total', '8123', array('formula' => $this->sum(array('Z4'))));
		$this->line($f, '41', 'total', '9992', array('formula' => $this->sum(array('39', '40', 'Z5'))));

		return $f;
	}

	/**
	 * Pages 3 and 4: assimilated taxes.
	 *
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function defineTaxes(array &$f): void
	{

		$this->tax($f, '31', '31', '4220');
		$this->rated($f, '33', '4213', 1.0);
		foreach (array('34' => '4326', '35' => '4314', '35C' => '4236', '50A' => '4253', '50B' => '4254', '51' => '4247', '52' => '4248') as $line => $code) {
			$this->tax($f, (string) $line, (string) $line, $code);
		}
		$this->counted($f, '53', '4249', 'DoliFiscSubTonnes');
		$this->counted($f, '54', '4250', 'DoliFiscSubSites', 125.0);
		$this->tax($f, '55', '55', '4273');
		$this->tax($f, '56', '56', '4274');
		$this->phytopharmaceuticals($f, '56A');
		$this->rated($f, '57', '4268', 11.0);
		$this->rated($f, '58', '4270', 6.0);
		$this->rated($f, '59', '4269', 0.5);
		$this->rated($f, '60', '4271', 0.5);
		$this->heavyVehicles($f, '60A');
		$this->vehicleCounts($f, '60B', '4323', array('DoliFiscSubCO2New', 'DoliFiscSubCO2Old', 'DoliFiscSubCO2Other', 'DoliFiscSubCO2Electric', 'DoliFiscSubCO2Exempt'));
		$this->vehicleCounts($f, '60C', '4313', array('DoliFiscSubPollutantExempt'));
		$this->vehicleCounts($f, '60D', '4335', array('DoliFiscSubFleetTaxable', 'DoliFiscSubFleetLow', 'DoliFiscSubFleetNew', 'DoliFiscSubFleetRented', 'DoliFiscSubFleetDuration'));
		$this->counted($f, '66', '4294', 'DoliFiscSubHectolitres');
		$this->counted($f, '67', '4296', 'DoliFiscSubHectolitres');
		$this->counted($f, '68', '4295', 'DoliFiscSubHectolitres');

		$f['TA'] = $this->field('amount', 'taxes', 'Total', 'DoliFiscCA12A_TA', array('formula' => $this->sum($this->taxKeys($f))));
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
}
