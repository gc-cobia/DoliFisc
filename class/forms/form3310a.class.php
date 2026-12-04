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
	public $pdfFile = '3310-a-sd.pdf';
	public $label = 'DoliFiscForm3310A';
	public $refPrefix = '3310A';
	public $collects = false;

	/** Fraction of the communications services below which the tax is not due */
	const TELECOM_ALLOWANCE = 5000000;

	public function getSections(): array
	{
		return array(
			'options' => 'DoliFiscSectionOptions',
			'taxes' => 'DoliFiscSectionTaxes',
			'total' => 'DoliFiscSectionTotal',
			'payment' => 'DoliFiscSectionPayment'
		);
	}

	protected function defineFields(): array
	{
		$f = array();
		// Printed nowhere: it decides whether the payment frame of page 1 is filled and the CA3 takes the total
		$f['ALONE'] = $this->field('check', 'options', '', 'DoliFisc3310A_ALONE', null);

		$this->definePage2($f);
		$this->definePage3($f);
		$this->definePage4($f);
		$this->definePage5($f);
		$this->definePage6($f);

		$f['TOTAL'] = $this->field('amount', 'total', 'Total', 'DoliFisc3310A_TOTAL', $this->net(6, 575.9), array('formula' => $this->sum($this->taxKeys($f))));

		// Page 1: payment and signature, only when the annex is filed on its own
		$f['SIGN_DATE'] = $this->field('text', 'payment', '', 'DoliFiscSignDate', array(1, 45.0, 160.0, 275.0));
		$f['PHONE'] = $this->field('text', 'payment', '', 'DoliFiscPhone', array(1, 62.0, 180.0, 290.0));
		$f['SIGN_NAME'] = $this->field('text', 'payment', '', 'DoliFiscSignName', array(1, 72.0, 260.0, 305.0), array('max' => 60));
		$f['PAY_VIR'] = $this->field('check', 'payment', '', 'DoliFiscPayTransfer', array(1, 207.0, 315.5));
		$f['PAY_IMP'] = $this->field('check', 'payment', '', 'DoliFiscPayImputation', array(1, 207.0, 329.0));
		$f['NB_VIR'] = $this->field('text', 'payment', '', 'DoliFiscTransferCount', array(1, 423.0, 442.0, 342.0, 'C'), array('max' => 3));
		$f['CORR'] = $this->field('text', 'payment', '', 'DoliFiscCorrespondence', array(1, 18.0, 578.0, 395.0, 'L', 510.0), array('multiline' => true));

		return $f;
	}

	/**
	 * @return array<int,mixed> Position in the "net to pay" column
	 */
	private function net(int $page, float $top): array
	{
		return $this->dot($page, 496.2, 576.5, $top);
	}

	/**
	 * Cell of one of the detail tables (lines 56, 65, 131, 133).
	 *
	 * @param array<int|string,array<string,mixed>> $f       Fields, completed
	 * @param string                                $key     Field
	 * @param string                                $line    Line
	 * @param string                                $code    Code
	 * @param array<int,mixed>                      $pos     Position
	 * @param array<string,mixed>|null              $formula Formula
	 */
	private function detail(array &$f, string $key, string $line, string $code, array $pos, ?array $formula = null): void
	{
		$this->taxCell($f, $key, $line, $code, $pos, 'DoliFisc3310A_'.$key, 'amount', $formula === null ? array() : array('formula' => $formula));
	}

	/**
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function definePage2(array &$f): void
	{
		$base = function (float $top, float $bottom): array {
			return $this->cell(2, 423.0, 466.0, $top, $bottom);
		};
		$this->rated($f, '47', '4213', $base(37.0, 61.0), $this->net(2, 45.4), 1.0);
		$this->rated($f, '48', '4215', $base(61.0, 85.0), $this->net(2, 69.4), 5.0);
		$this->tax($f, '49', '49', '4238', $this->net(2, 89.8));
		$this->tax($f, '50', '50', '4220', $this->net(2, 110.3));
		$this->rated($f, '51', '4334', $base(126.0, 150.0), $this->net(2, 134.3), null);
		$this->counted($f, '55', '4207', 'DoliFiscSubKm', $base(150.0, 174.0), $this->net(2, 158.2));

		// Long distance transport infrastructures: 2025 return, 2026 instalments, 2026 balance
		$c = function (float $left, float $right, float $top, float $bottom): array {
			return $this->cell(2, $left, $right, $top, $bottom);
		};
		$this->detail($f, '56_a', '56', '4328', $c(106.0, 160.0, 240.0, 258.0));
		$this->detail($f, '56_b', '56', '4328', $c(174.0, 249.0, 240.0, 258.0), array('plus' => array('56_a'), 'rate' => 4.6));
		$this->detail($f, '56_c', '56', '4328', $c(263.0, 314.0, 240.0, 258.0));
		$this->detail($f, '56_d', '56', '4328', $c(328.0, 398.0, 240.0, 258.0), $this->sum(array('56_c'), array('56_b')));
		$this->detail($f, '56_e', '56', '4328', $c(412.0, 466.0, 240.0, 258.0), $this->sum(array('56_b'), array('56_c')));
		$this->detail($f, '56A_a1', '56A', '4328', $c(109.0, 160.0, 301.0, 315.0));
		$this->detail($f, '56A_b1', '56A', '4328', $c(177.0, 249.0, 301.0, 315.0), $this->sum(array('56_d')));
		$this->detail($f, '56A_c1', '56A', '4328', $c(266.0, 360.0, 301.0, 315.0), $this->sum(array('56A_b1'), array('56A_a1')));
		$this->detail($f, '56A_d1', '56A', '4328', $c(377.0, 466.0, 301.0, 315.0), $this->sum(array('56_e')));
		$this->detail($f, '56A_a2', '56A', '4328', $c(109.0, 212.0, 349.0, 368.0));
		$this->detail($f, '56A_b2', '56A', '4328', $c(229.0, 333.0, 349.0, 368.0));
		$this->detail($f, '56A_c2', '56A', '4328', $c(350.0, 466.0, 349.0, 368.0), $this->sum(array('56A_b2'), array('56A_a2')));
		$this->tax($f, '56A', '56A', '4328', $this->net(2, 320.2), $this->sum(array('56A_a1', '56A_d1', '56A_a2'), array('56A_b1', '56A_b2')));
		$this->detail($f, '56B_a', '56B', '4329', $c(106.0, 184.0, 392.0, 420.0));
		$this->detail($f, '56B_b', '56B', '4329', $c(198.0, 276.0, 392.0, 420.0), array('plus' => array('56B_a'), 'rate' => 4.6));
		$this->detail($f, '56B_c', '56B', '4329', $c(290.0, 375.0, 392.0, 420.0));
		$this->detail($f, '56B_d', '56B', '4329', $c(389.0, 466.0, 392.0, 420.0), $this->sum(array('56B_c'), array('56B_b')));
		$this->tax($f, '56B', '56B', '4329', $this->net(2, 406.4), $this->sum(array('56B_b'), array('56B_c')));

		$this->rated($f, '58A', '4330', $base(435.0, 450.0), $this->net(2, 439.2), 1.8025);
		$this->rated($f, '58B', '4331', $base(450.0, 465.0), $this->net(2, 454.4), 15.0);
		$this->rated($f, '58C', '4332', $base(481.0, 496.0), $this->net(2, 484.8), null);
		$this->rated($f, '58D', '4333', $base(496.0, 511.0), $this->net(2, 500.0), null);

		foreach (array('59' => array('4229', 557.0, 571.0, 560.3, 5.15), '60' => array('4228', 571.0, 586.0, 575.0, 15.0), '60A' => array('4298', 640.0, 654.0, 643.6, 5.15), '60B' => array('4299', 654.0, 669.0, 658.4, 15.0)) as $line => $d) {
			$this->twoBases($f, (string) $line, $d[0], array($c(180.0, 267.0, $d[1], $d[2]), $c(281.0, 365.0, $d[1], $d[2]), $c(365.0, 466.0, $d[1], $d[2])), $this->net(2, $d[3]), $d[4]);
		}
		$this->tax($f, '61', '61', '4314', $this->net(2, 673.1));
		$this->counted($f, '64', '4206', 'DoliFiscSubActs', $base(684.0, 708.0), $this->net(2, 692.9), 14.89);
	}

	/**
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function definePage3(array &$f): void
	{
		$c = function (float $left, float $right, float $top, float $bottom): array {
			return $this->cell(3, $left, $right, $top, $bottom);
		};
		// Electronic communications services: 2025 return (no line number), 2026 instalment, 2026 balance
		$this->detail($f, '65_ra', '65', '4226', $c(48.0, 166.0, 100.0, 114.0));
		$this->detail($f, '65_rb', '65', '4226', $c(180.0, 314.0, 100.0, 114.0));
		$this->detail($f, '65_rc', '65', '4226', $c(328.0, 466.0, 100.0, 114.0), array('plus' => array('65_ra'), 'minus' => array('65_rb'), 'constant' => -self::TELECOM_ALLOWANCE));
		$this->detail($f, '65_rd', '65', '4226', $c(48.0, 136.0, 138.0, 158.0), array('plus' => array('65_rc'), 'rate' => 1.3));
		$this->detail($f, '65_re', '65', '4226', $c(150.0, 244.0, 138.0, 158.0));
		$this->detail($f, '65_rf', '65', '4226', $c(258.0, 356.0, 138.0, 158.0), $this->sum(array('65_re'), array('65_rd')));
		$this->detail($f, '65_rg', '65', '4226', $c(370.0, 466.0, 138.0, 158.0), $this->sum(array('65_rd'), array('65_re')));
		$this->detail($f, '65_a', '65', '4226', $c(48.0, 132.0, 224.0, 243.0));
		$this->detail($f, '65_b', '65', '4226', $c(146.0, 244.0, 224.0, 243.0), $this->sum(array('65_rf')));
		$this->detail($f, '65_c', '65', '4226', $c(258.0, 354.0, 224.0, 243.0), $this->sum(array('65_b'), array('65_a')));
		$this->detail($f, '65_d', '65', '4226', $c(368.0, 466.0, 224.0, 243.0), $this->sum(array('65_rg')));
		$this->tax($f, '65', '65', '4226', $this->net(3, 209.0), $this->sum(array('65_a', '65_d'), array('65_b')));
		$this->detail($f, '65A_a', '65A', '4026', $c(48.0, 169.0, 291.0, 306.0));
		$this->detail($f, '65A_b', '65A', '4026', $c(184.0, 318.0, 291.0, 306.0));
		$this->detail($f, '65A_c', '65A', '4026', $c(332.0, 466.0, 291.0, 306.0), array('plus' => array('65A_a'), 'minus' => array('65A_b'), 'constant' => -self::TELECOM_ALLOWANCE));
		$this->detail($f, '65A_d', '65A', '4026', $c(48.0, 169.0, 330.0, 345.0), array('plus' => array('65A_c'), 'rate' => 1.3));
		$this->detail($f, '65A_e', '65A', '4026', $c(184.0, 318.0, 330.0, 345.0));
		$this->detail($f, '65A_f', '65A', '4026', $c(332.0, 466.0, 330.0, 345.0), $this->sum(array('65A_e'), array('65A_d')));
		$this->tax($f, '65A', '65A', '4026', $this->net(3, 298.5), $this->sum(array('65A_d'), array('65A_e')));

		$this->counted($f, '67', '4325', 'DoliFiscSubPassengers', $c(402.0, 466.0, 345.0, 368.0), $this->net(3, 353.1));
		$this->rated($f, '68', '4217', $c(402.0, 466.0, 369.0, 402.0), $this->net(3, 381.7), 0.75);
		foreach (array('69' => array('4239', 405.6), '70' => array('4326', 425.0), '76' => array('4236', 444.3), '80' => array('4243', 459.1)) as $line => $d) {
			$this->tax($f, (string) $line, (string) $line, $d[0], $this->net(3, $d[1]));
		}

		// Offshore wind farms
		$amounts = array();
		foreach (array(array(499.0, 514.0), array(514.0, 529.0), array(529.0, 544.0), array(544.0, 558.0), array(558.0, 573.0), array(573.0, 588.0)) as $i => $row) {
			$number = array('row' => (string) ($i + 1));
			$this->taxCell($f, '81_'.($i + 1).'_I', '81', '4244', $c(34.0, 340.0, $row[0], $row[1]), 'DoliFiscSubWindFarm', 'text', $number + array('max' => 60, 'pos' => array(3, 40.0, 336.0, ($row[0] + $row[1]) / 2 + 3)));
			$this->taxCell($f, '81_'.($i + 1).'_M', '81', '4244', $c(340.0, 466.0, $row[0], $row[1]), 'DoliFiscSubAmount', 'amount', $number);
			$amounts[] = '81_'.($i + 1).'_M';
		}
		$this->tax($f, '81', '81', '4244', $this->net(3, 591.8), $this->sum($amounts));
		$this->rated($f, '83', '4252', $c(423.0, 466.0, 603.0, 627.0), $this->net(3, 611.2), 0.0505);
		foreach (array('84A' => array('4253', 630.5), '84B' => array('4254', 645.3), '85' => array('4247', 660.0), '86' => array('4248', 679.4)) as $line => $d) {
			$this->tax($f, (string) $line, (string) $line, $d[0], $this->net(3, $d[1]));
		}
		$this->counted($f, '87', '4249', 'DoliFiscSubTonnes', $c(423.0, 466.0, 695.0, 719.0), $this->net(3, 703.3));
		$this->counted($f, '88', '4250', 'DoliFiscSubSites', $c(423.0, 466.0, 719.0, 743.0), $this->net(3, 727.3), 125.0);
		$this->tax($f, '89', '89', '4273', $this->net(3, 770.6));
		$this->tax($f, '90', '90', '4274', $this->net(3, 785.3));
	}

	/**
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function definePage4(array &$f): void
	{
		$base = function (float $top, float $bottom): array {
			return $this->cell(4, 423.0, 466.0, $top, $bottom);
		};
		$this->phytopharmaceuticals($f, '90A', array($this->cell(4, 408.0, 466.0, 52.0, 66.0), $this->cell(4, 408.0, 466.0, 66.0, 81.0)), $this->net(4, 85.1));
		$lines = array(
			// line => code, top and bottom of the base, top of the dots, rate
			'91' => array('4268', 120.0, 135.0, 123.8, 11.0), '92' => array('4270', 135.0, 154.0, 140.8, 6.0),
			'93' => array('4269', 169.0, 183.0, 172.6, 0.5), '94' => array('4271', 183.0, 198.0, 187.4, 0.5),
			'95' => array('4272', 0.0, 0.0, 202.1, null),
			'96' => array('4256', 228.0, 242.0, 231.6, 20.2), '97' => array('4259', 242.0, 266.0, 251.0, 6.9),
			'98' => array('4255', 266.0, 290.0, 274.9, 12.0), '98A' => array('4336', 290.0, 314.0, 298.9, 20.2),
			'99' => array('4266', 0.0, 0.0, 333.0, null), '100' => array('4267', 0.0, 0.0, 347.7, null),
			'101A' => array('4309', 373.0, 395.0, 380.7, 33.7), '102A' => array('4310', 395.0, 419.0, 403.5, null), '103A' => array('4311', 419.0, 443.0, 427.4, 10.6),
			'101B' => array('4306', 460.0, 481.0, 467.2, 27.9), '102B' => array('4307', 482.0, 505.0, 490.0, null), '103B' => array('4308', 505.0, 529.0, 514.0, 6.6),
			'104' => array('4258', 544.0, 559.0, 548.1, 1.8), '105' => array('4261', 559.0, 583.0, 567.4, null),
			'107A' => array('4312', 583.0, 616.0, 596.0, 5.1), '107B' => array('4290', 616.0, 640.0, 624.5, null),
			'107C' => array('4304', 0.0, 0.0, 648.5, null), '107D' => array('4337', 664.0, 688.0, 672.4, 15.0)
		);
		foreach ($lines as $line => $d) {
			if ($d[1] > 0) {
				$this->rated($f, (string) $line, $d[0], $base($d[1], $d[2]), $this->net(4, $d[3]), $d[4]);
			} else {
				$this->tax($f, (string) $line, (string) $line, $d[0], $this->net(4, $d[3]));
			}
		}
	}

	/**
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function definePage5(array &$f): void
	{
		$base = function (float $top, float $bottom): array {
			return $this->cell(5, 423.0, 466.0, $top, $bottom);
		};
		$this->heavyVehicles($f, '116', 5, array(array(172.0, 267.0), array(267.0, 365.0), array(389.0, 466.0)), array(array(76.0, 99.0), array(100.0, 123.0), array(123.0, 147.0), array(147.0, 184.0), array(184.0, 199.0)), $this->net(5, 204.0));
		$this->vehicleCounts($f, '117', '4323', $this->net(5, 224.5), array(
			'DoliFiscSubCO2New' => $base(240.0, 255.0), 'DoliFiscSubCO2Old' => $base(255.0, 288.0), 'DoliFiscSubCO2Other' => $base(288.0, 302.0),
			'DoliFiscSubCO2Electric' => $base(303.0, 326.0), 'DoliFiscSubCO2Exempt' => $base(327.0, 341.0)
		));
		$this->vehicleCounts($f, '118', '4313', $this->net(5, 349.8), array('DoliFiscSubPollutantExempt' => $base(365.0, 380.0)));
		$this->vehicleCounts($f, '119', '4335', $this->net(5, 393.1), array(
			'DoliFiscSubFleetTaxable' => $base(413.0, 432.0), 'DoliFiscSubFleetLow' => $base(432.0, 452.0), 'DoliFiscSubFleetNew' => $base(452.0, 471.0),
			'DoliFiscSubFleetRented' => $base(471.0, 495.0), 'DoliFiscSubFleetDuration' => $base(495.0, 519.0)
		));
		$this->hydrocarbons($f, '121', 5, array(array(543.0, 558.0), array(558.0, 573.0), array(573.0, 587.0), array(587.0, 602.0), array(602.0, 617.0), array(617.0, 632.0)), array(340.0, 423.0, 466.0), $this->net(5, 635.4));
		$this->counted($f, '124', '4294', 'DoliFiscSubHectolitres', $base(646.0, 670.0), $this->net(5, 654.8));
		$this->counted($f, '125', '4296', 'DoliFiscSubHectolitres', $base(670.0, 685.0), $this->net(5, 674.1));
		$this->counted($f, '126', '4295', 'DoliFiscSubHectolitres', $base(685.0, 709.0), $this->net(5, 693.5));
	}

	/**
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function definePage6(array &$f): void
	{
		$c = function (float $left, float $right, float $top, float $bottom, string $align = ''): array {
			return $this->cell(6, $left, $right, $top, $bottom, $align);
		};
		$this->mineralWaters($f, '128', 6, array(array(76.0, 90.0), array(90.0, 105.0), array(105.0, 120.0), array(120.0, 135.0), array(135.0, 149.0), array(149.0, 164.0), array(164.0, 179.0)), array(244.0, 340.0, 423.0, 466.0), $this->net(6, 182.8));
		$this->rated($f, '129', '4322', $c(423.0, 466.0, 194.0, 217.0), $this->net(6, 202.1), null);
		$this->tax($f, '130', '130', '4340', $this->net(6, 221.5));

		// Digital services tax: balance of 2025, turnover, group members, instalment of 2026
		$columns = array(array(103.0, 166.0), array(166.0, 225.0), array(225.0, 284.0), array(284.0, 344.0), array(344.0, 404.0), array(404.0, 466.0));
		foreach (array('a', 'b', 'c', 'd', 'e') as $i => $letter) {
			$this->detail($f, '131_'.$letter, '131', '4301', $c($columns[$i][0], $columns[$i][1], 304.0, 319.0));
		}
		$this->detail($f, '131_x', '131', '4301', $c($columns[5][0], $columns[5][1], 304.0, 319.0), $this->sum(array('131_e'), array('131_a', '131_b', '131_c', '131_d')));
		$this->tax($f, '131', '131', '4301', $this->net(6, 287.7), $this->sum(array('131_a', '131_b', '131_c', '131_d'), array('131_e')));
		$turnover = array();
		foreach (array('market', 'matching', 'placement', 'data') as $i => $key) {
			$this->detail($f, '131_ca_'.$key, '131', '4301', $c($columns[$i + 1][0], $columns[$i + 1][1], 352.0, 367.0));
			$turnover[] = '131_ca_'.$key;
		}
		$this->detail($f, '131_ca_total', '131', '4301', $c($columns[5][0], $columns[5][1], 352.0, 367.0), $this->sum($turnover));
		foreach (array(array(420.0, 435.0), array(435.0, 450.0), array(450.0, 465.0), array(465.0, 479.0)) as $i => $row) {
			$number = array('row' => (string) ($i + 1));
			$this->taxCell($f, '131_g'.($i + 1).'_I', '131', '4301', $c(34.0, 175.0, $row[0], $row[1], 'C'), 'DoliFiscSubSiren', 'text', $number + array('max' => 24));
			$this->taxCell($f, '131_g'.($i + 1).'_N', '131', '4301', $c(175.0, 402.0, $row[0], $row[1], 'L'), 'DoliFiscSubName', 'text', $number + array('max' => 60));
			$this->taxCell($f, '131_g'.($i + 1).'_M', '131', '4301', $c(402.0, 466.0, $row[0], $row[1]), 'DoliFiscSubAmount', 'amount', $number);
		}
		$this->detail($f, '133_a', '133', '4300', $c(175.0, 289.0, 549.0, 564.0));
		$this->detail($f, '133_b', '133', '4300', $c(289.0, 402.0, 549.0, 564.0), $this->sum(array('131_x')));
		$this->detail($f, '133_x', '133', '4300', $c(402.0, 466.0, 549.0, 564.0), $this->sum(array('133_b'), array('133_a')));
		$this->tax($f, '133', '133', '4300', $this->net(6, 526.4), $this->sum(array('133_a'), array('133_b')));
	}

	public function printZero(): array
	{
		return array('TOTAL');
	}

	public function amountDue(array $values): int
	{
		return (int) ($values['TOTAL'] ?? 0);
	}

	public function creditAmount(array $values): int
	{
		return 0;
	}

	public function defaults(array $values, array $context): array
	{
		$alone = !empty($values['ALONE']);
		$identity = $context['identity'] ?? array();
		$defaults = $this->paymentDefaults($alone ? $this->amountDue($values) : 0, $context);
		$defaults['NB_VIR'] = $defaults['PAY_VIR'] ? '1' : '';
		$defaults['SIGN_DATE'] = $alone ? (string) ($context['sign_date'] ?? '') : '';
		$defaults['PHONE'] = $alone ? (string) ($identity['phone'] ?? '') : '';
		$defaults['SIGN_NAME'] = $alone ? (string) ($identity['sign_name'] ?? '') : '';
		return $defaults;
	}

	public function getHeaderPositions(): array
	{
		return array(
			'period' => array('page' => 1, 'baseline' => 121.5, 'centers' => array(181.0, 202.5, 228.0, 268.5, 292.0, 322.0)),
			'company_name' => array(1, 18.0, 320.0, 157.5, 'rows' => array(-3.8, 2.7)),
			'company_address' => array(1, 18.0, 320.0, 162.0, 'L', 190.0),
			'sie_address' => array(1, 330.0, 576.0, 136.0, 'L', 188.0),
			'siren' => array(1, 72.0, 200.0, 202.0)
		);
	}
}
