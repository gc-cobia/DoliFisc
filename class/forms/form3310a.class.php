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

/**
 * 3310-A-SD, vintage 2026 (cerfa 10960*36, 6 pages): assimilated taxes, annex of the CA3 (line 29) or
 * filed on its own. Nothing comes from the invoices: the user types the bases, the printed rates apply.
 */
class DoliFiscForm3310A extends DoliFiscTaxForm
{
	public $code = '3310A';
	public $number = '3310-A-SD';
	public $vintage = 2026;
	public $label = 'DoliFiscForm3310A';
	public $refPrefix = '3310A';
	public $collects = false;
	public $mainFields = array('ALONE', 'TOTAL');

	/** Fraction of the communications services below which the tax is not due */
	const TELECOM_ALLOWANCE = 5000000;

	public function getSections(): array
	{
		return array(
			'options' => 'DoliFiscSectionOptions',
			'taxes' => 'DoliFiscSectionTaxes',
			'total' => 'DoliFiscSectionTotal'
		);
	}

	protected function defineFields(): array
	{
		$f = array();
		// Not a box of the form: it decides whether the CA3 takes the total
		$f['ALONE'] = $this->field('check', 'options', '', 'DoliFisc3310A_ALONE');

		$this->definePage2($f);
		$this->definePage3($f);
		$this->definePage4($f);
		$this->definePage5($f);
		$this->definePage6($f);

		$f['TOTAL'] = $this->field('amount', 'total', 'Total', 'DoliFisc3310A_TOTAL', array('formula' => $this->sum($this->taxKeys($f))));

		return $f;
	}

	/**
	 * Cell of one of the detail tables (lines 56, 65, 131, 133).
	 *
	 * @param array<int|string,array<string,mixed>> $f       Fields, completed
	 * @param string                                $key     Field
	 * @param string                                $line    Line
	 * @param string                                $code    Code
	 * @param array<string,mixed>|null              $formula Formula
	 */
	private function detail(array &$f, string $key, string $line, string $code, ?array $formula = null): void
	{
		$this->taxCell($f, $key, $line, $code, 'DoliFisc3310A_'.$key, 'amount', $formula === null ? array() : array('formula' => $formula));
	}

	/**
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function definePage2(array &$f): void
	{
		$this->rated($f, '47', '4213', 1.0);
		$this->rated($f, '48', '4215', 5.0);
		$this->tax($f, '49', '49', '4238');
		$this->tax($f, '50', '50', '4220');
		$this->rated($f, '51', '4334', null);
		$this->counted($f, '55', '4207', 'DoliFiscSubKm');

		// Long distance transport infrastructures: 2025 return, 2026 instalments, 2026 balance
		$this->detail($f, '56_a', '56', '4328');
		$this->detail($f, '56_b', '56', '4328', array('plus' => array('56_a'), 'rate' => 4.6));
		$this->detail($f, '56_c', '56', '4328');
		$this->detail($f, '56_d', '56', '4328', $this->sum(array('56_c'), array('56_b')));
		$this->detail($f, '56_e', '56', '4328', $this->sum(array('56_b'), array('56_c')));
		$this->detail($f, '56A_a1', '56A', '4328');
		$this->detail($f, '56A_b1', '56A', '4328', $this->sum(array('56_d')));
		$this->detail($f, '56A_c1', '56A', '4328', $this->sum(array('56A_b1'), array('56A_a1')));
		$this->detail($f, '56A_d1', '56A', '4328', $this->sum(array('56_e')));
		$this->detail($f, '56A_a2', '56A', '4328');
		$this->detail($f, '56A_b2', '56A', '4328');
		$this->detail($f, '56A_c2', '56A', '4328', $this->sum(array('56A_b2'), array('56A_a2')));
		$this->tax($f, '56A', '56A', '4328', $this->sum(array('56A_a1', '56A_d1', '56A_a2'), array('56A_b1', '56A_b2')));
		$this->detail($f, '56B_a', '56B', '4329');
		$this->detail($f, '56B_b', '56B', '4329', array('plus' => array('56B_a'), 'rate' => 4.6));
		$this->detail($f, '56B_c', '56B', '4329');
		$this->detail($f, '56B_d', '56B', '4329', $this->sum(array('56B_c'), array('56B_b')));
		$this->tax($f, '56B', '56B', '4329', $this->sum(array('56B_b'), array('56B_c')));

		$this->rated($f, '58A', '4330', 1.8025);
		$this->rated($f, '58B', '4331', 15.0);
		$this->rated($f, '58C', '4332', null);
		$this->rated($f, '58D', '4333', null);

		foreach (array('59' => array('4229', 5.15), '60' => array('4228', 15.0), '60A' => array('4298', 5.15), '60B' => array('4299', 15.0)) as $line => $d) {
			$this->twoBases($f, (string) $line, $d[0], $d[1]);
		}
		$this->tax($f, '61', '61', '4314');
		$this->counted($f, '64', '4206', 'DoliFiscSubActs', 14.89);
	}

	/**
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function definePage3(array &$f): void
	{
		// Electronic communications services: 2025 return (no line number), 2026 instalment, 2026 balance
		$this->detail($f, '65_ra', '65', '4226');
		$this->detail($f, '65_rb', '65', '4226');
		$this->detail($f, '65_rc', '65', '4226', array('plus' => array('65_ra'), 'minus' => array('65_rb'), 'constant' => -self::TELECOM_ALLOWANCE));
		$this->detail($f, '65_rd', '65', '4226', array('plus' => array('65_rc'), 'rate' => 1.3));
		$this->detail($f, '65_re', '65', '4226');
		$this->detail($f, '65_rf', '65', '4226', $this->sum(array('65_re'), array('65_rd')));
		$this->detail($f, '65_rg', '65', '4226', $this->sum(array('65_rd'), array('65_re')));
		$this->detail($f, '65_a', '65', '4226');
		$this->detail($f, '65_b', '65', '4226', $this->sum(array('65_rf')));
		$this->detail($f, '65_c', '65', '4226', $this->sum(array('65_b'), array('65_a')));
		$this->detail($f, '65_d', '65', '4226', $this->sum(array('65_rg')));
		$this->tax($f, '65', '65', '4226', $this->sum(array('65_a', '65_d'), array('65_b')));
		$this->detail($f, '65A_a', '65A', '4026');
		$this->detail($f, '65A_b', '65A', '4026');
		$this->detail($f, '65A_c', '65A', '4026', array('plus' => array('65A_a'), 'minus' => array('65A_b'), 'constant' => -self::TELECOM_ALLOWANCE));
		$this->detail($f, '65A_d', '65A', '4026', array('plus' => array('65A_c'), 'rate' => 1.3));
		$this->detail($f, '65A_e', '65A', '4026');
		$this->detail($f, '65A_f', '65A', '4026', $this->sum(array('65A_e'), array('65A_d')));
		$this->tax($f, '65A', '65A', '4026', $this->sum(array('65A_d'), array('65A_e')));

		$this->counted($f, '67', '4325', 'DoliFiscSubPassengers');
		$this->rated($f, '68', '4217', 0.75);
		foreach (array('69' => '4239', '70' => '4326', '76' => '4236', '80' => '4243') as $line => $code) {
			$this->tax($f, (string) $line, (string) $line, $code);
		}

		// Offshore wind farms
		$amounts = array();
		for ($i = 1; $i <= 6; $i++) {
			$number = array('row' => (string) $i);
			$this->taxCell($f, '81_'.$i.'_I', '81', '4244', 'DoliFiscSubWindFarm', 'text', $number + array('max' => 60));
			$this->taxCell($f, '81_'.$i.'_M', '81', '4244', 'DoliFiscSubAmount', 'amount', $number);
			$amounts[] = '81_'.$i.'_M';
		}
		$this->tax($f, '81', '81', '4244', $this->sum($amounts));
		$this->rated($f, '83', '4252', 0.0505);
		foreach (array('84A' => '4253', '84B' => '4254', '85' => '4247', '86' => '4248') as $line => $code) {
			$this->tax($f, (string) $line, (string) $line, $code);
		}
		$this->counted($f, '87', '4249', 'DoliFiscSubTonnes');
		$this->counted($f, '88', '4250', 'DoliFiscSubSites', 125.0);
		$this->tax($f, '89', '89', '4273');
		$this->tax($f, '90', '90', '4274');
	}

	/**
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function definePage4(array &$f): void
	{
		$this->phytopharmaceuticals($f, '90A');
		$lines = array(
			// line => code, then the rate (null: amount typed); without a rate, the form asks for no base
			'91' => array('4268', 11.0), '92' => array('4270', 6.0), '93' => array('4269', 0.5), '94' => array('4271', 0.5), '95' => array('4272'),
			'96' => array('4256', 20.2), '97' => array('4259', 6.9), '98' => array('4255', 12.0), '98A' => array('4336', 20.2),
			'99' => array('4266'), '100' => array('4267'),
			'101A' => array('4309', 33.7), '102A' => array('4310', null), '103A' => array('4311', 10.6),
			'101B' => array('4306', 27.9), '102B' => array('4307', null), '103B' => array('4308', 6.6),
			'104' => array('4258', 1.8), '105' => array('4261', null), '107A' => array('4312', 5.1), '107B' => array('4290', null),
			'107C' => array('4304'), '107D' => array('4337', 15.0)
		);
		foreach ($lines as $line => $d) {
			if (array_key_exists(1, $d)) {
				$this->rated($f, (string) $line, $d[0], $d[1]);
			} else {
				$this->tax($f, (string) $line, (string) $line, $d[0]);
			}
		}
	}

	/**
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function definePage5(array &$f): void
	{
		$this->heavyVehicles($f, '116');
		$this->vehicleCounts($f, '117', '4323', array('DoliFiscSubCO2New', 'DoliFiscSubCO2Old', 'DoliFiscSubCO2Other', 'DoliFiscSubCO2Electric', 'DoliFiscSubCO2Exempt'));
		$this->vehicleCounts($f, '118', '4313', array('DoliFiscSubPollutantExempt'));
		$this->vehicleCounts($f, '119', '4335', array('DoliFiscSubFleetTaxable', 'DoliFiscSubFleetLow', 'DoliFiscSubFleetNew', 'DoliFiscSubFleetRented', 'DoliFiscSubFleetDuration'));
		$this->hydrocarbons($f, '121', 6);
		$this->counted($f, '124', '4294', 'DoliFiscSubHectolitres');
		$this->counted($f, '125', '4296', 'DoliFiscSubHectolitres');
		$this->counted($f, '126', '4295', 'DoliFiscSubHectolitres');
	}

	/**
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function definePage6(array &$f): void
	{
		$this->mineralWaters($f, '128', 7);
		$this->rated($f, '129', '4322', null);
		$this->tax($f, '130', '130', '4340');

		// Digital services tax: balance of 2025, turnover, group members, instalment of 2026
		foreach (array('a', 'b', 'c', 'd', 'e') as $letter) {
			$this->detail($f, '131_'.$letter, '131', '4301');
		}
		$this->detail($f, '131_x', '131', '4301', $this->sum(array('131_e'), array('131_a', '131_b', '131_c', '131_d')));
		$this->tax($f, '131', '131', '4301', $this->sum(array('131_a', '131_b', '131_c', '131_d'), array('131_e')));
		$turnover = array();
		foreach (array('market', 'matching', 'placement', 'data') as $key) {
			$this->detail($f, '131_ca_'.$key, '131', '4301');
			$turnover[] = '131_ca_'.$key;
		}
		$this->detail($f, '131_ca_total', '131', '4301', $this->sum($turnover));
		for ($i = 1; $i <= 4; $i++) {
			$number = array('row' => (string) $i);
			$this->taxCell($f, '131_g'.$i.'_I', '131', '4301', 'DoliFiscSubSiren', 'text', $number + array('max' => 24));
			$this->taxCell($f, '131_g'.$i.'_N', '131', '4301', 'DoliFiscSubName', 'text', $number + array('max' => 60));
			$this->taxCell($f, '131_g'.$i.'_M', '131', '4301', 'DoliFiscSubAmount', 'amount', $number);
		}
		$this->detail($f, '133_a', '133', '4300');
		$this->detail($f, '133_b', '133', '4300', $this->sum(array('131_x')));
		$this->detail($f, '133_x', '133', '4300', $this->sum(array('133_b'), array('133_a')));
		$this->tax($f, '133', '133', '4300', $this->sum(array('133_a'), array('133_b')));
	}

	public function amountDue(array $values): int
	{
		return (int) ($values['TOTAL'] ?? 0);
	}

	public function creditAmount(array $values): int
	{
		return 0;
	}
}
