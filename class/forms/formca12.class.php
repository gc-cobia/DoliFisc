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
	/** Amounts stay clear of the dotted lines */
	const DOT_BASELINE = 4.5;

	public $pdfFile = '3517-s-sd.pdf';
	public $label = 'DoliFiscFormCA12';
	public $refPrefix = 'CA12';
	public $sources = array('CA12', '3514');
	public $validYears = array(2025, 2026);
	public $periodKind = 'year';

	/** Smallest refund (notice, frame VII) */
	const REFUND_MIN = 150;
	/** First fiscal year start without the simplified regime */
	const ABOLISHED_FROM = '2027-01-01';

	/** Lines with a base and a tax column: line => array(code, top of the dots) */
	const TAXED_LINES = array(
		'5A' => array('0207', 182.3), '5B' => array('0208', 197.0), '06' => array('0105', 211.7), '6C' => array('0151', 226.4),
		'07' => array('0201', 255.9), '08' => array('0100', 270.6), '09' => array('0950', 300.1), '9A' => array('0152', 314.8),
		'10' => array('0900', 329.5), 'AA' => array('0030', 359.0), 'AB' => array('0040', 382.9), 'AC' => array('0044', 406.8),
		'11' => array('0970', 430.7), '12' => array('0980', 445.4), '13' => array('0981', 460.1)
	);

	public function getSections(): array
	{
		return array(
			'header' => 'DoliFiscSectionHeader',
			'untaxed' => 'DoliFiscSectionUntaxed',
			'gross' => 'DoliFiscSectionGross',
			'deductible' => 'DoliFiscSectionDeductible',
			'result' => 'DoliFiscSectionResult',
			'instalments' => 'DoliFiscSectionInstalments',
			'taxes' => 'DoliFiscSectionTaxes',
			'energy' => 'DoliFiscSectionEnergy',
			'refund' => 'DoliFiscSectionRefund',
			'total' => 'DoliFiscSectionTotal',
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
		$f[$key] = $this->field('amount', $section, (string) preg_replace('/_[A-Z]$/', '', $key), 'DoliFiscCA12_'.$key, $pos, array_merge(array('code' => $code), $extra));
	}

	protected function defineFields(): array
	{
		$f = array();

		// Page 1
		$f['0010'] = $this->field('check', 'header', '', 'DoliFiscCA12_0010', array(1, 557.0, 398.0), array('code' => '0010'));
		foreach (array('CM' => array(276.0, 300.0), 'OPT' => array(302.0, 322.0), 'CODE_SERVICE' => array(324.0, 376.0), 'REGIME' => array(379.0, 433.0)) as $key => $x) {
			$f[$key] = $this->field('text', 'header', '', 'DoliFiscCA12_'.$key, array(1, $x[0], $x[1], 310.0, 'C'), array('max' => 6));
		}

		// Page 2: operations without VAT
		foreach (array('01' => array('0037', 49.4), '02' => array('0032', 65.8), '03' => array('0033', 80.5), '3A' => array('0047', 104.4), '3B' => array('0049', 132.9)) as $key => $def) {
			$this->line($f, (string) $key, 'untaxed', $this->dot(2, 234.2, 290.2, $def[1]), $def[0], array('source' => array((string) $key, 'base')));
		}
		foreach (array('04' => array('0034', 64.1), '4B' => array('0043', 104.4), '4D' => array('0029', 132.9)) as $key => $def) {
			$this->line($f, (string) $key, 'untaxed', $this->dot(2, 520.5, 576.5, $def[1]), $def[0], array('source' => array((string) $key, 'base')));
		}

		// Gross VAT
		$taxes = array();
		foreach (self::TAXED_LINES as $line => $def) {
			$line = (string) $line;
			$this->line($f, $line.'_B', 'gross', $this->dot(2, 357.0, 463.2, $def[1]), $def[0], array('column' => 'base', 'label' => 'DoliFiscCA12_'.$line, 'source' => array($line, 'base')));
			$this->line($f, $line.'_T', 'gross', $this->dot(2, 470.8, 577.0, $def[1]), $def[0], array('column' => 'tax', 'label' => 'DoliFiscCA12_'.$line, 'source' => array($line, 'vat')));
			$taxes[] = $line.'_T';
		}
		$this->line($f, '16', 'gross', $this->dot(2, 470.8, 577.0, 475.8), '', array('formula' => $this->sum($taxes)));
		$this->line($f, '17', 'gross', $this->dot(2, 470.8, 577.0, 506.7), '0983');
		$this->line($f, '18', 'gross', $this->dot(2, 470.8, 577.0, 521.4), '0600', array('source' => array('18', 'vat')));
		$this->line($f, '18P', 'gross', $this->dot(2, 302.1, 354.5, 521.4), '');
		$this->line($f, 'AD', 'gross', $this->dot(2, 470.8, 577.0, 536.1), '0602');
		$this->line($f, '19', 'gross', $this->dot(2, 470.8, 577.0, 551.8), '', array('formula' => $this->sum(array('16', '17', '18', 'AD'))));

		// Deductible VAT
		$this->line($f, '20', 'deductible', $this->dot(2, 470.8, 577.0, 594.4), '0702', array('source' => array('20', 'vat')));
		$this->line($f, '21', 'deductible', $this->dot(2, 470.8, 577.0, 609.1), '0704');
		$this->line($f, '22', 'deductible', $this->dot(2, 470.8, 577.0, 624.8), '', array('formula' => $this->sum(array('20', '21'))));
		$this->line($f, '23', 'deductible', $this->dot(2, 470.8, 577.0, 655.4), '0703', array('source' => array('23', 'vat')));
		$this->line($f, '24', 'deductible', $this->dot(2, 470.8, 577.0, 686.1), '0058');
		$this->line($f, '25', 'deductible', $this->dot(2, 470.8, 577.0, 700.8), '0059', array('source' => array('25', 'vat')));
		$f['25A'] = $this->field('number', 'deductible', '25A', 'DoliFiscCA12_25A', $this->dot(2, 294.2, 346.6, 716.0));
		$this->line($f, 'AE', 'deductible', $this->dot(2, 470.8, 577.0, 730.7), '0603');
		$this->line($f, '26', 'deductible', $this->dot(2, 470.8, 577.0, 746.4), '', array('formula' => $this->sum(array('22', '23', '24', '25', 'AE'))));
		$this->line($f, '2E', 'deductible', $this->dot(2, 470.8, 577.0, 760.5), '0711');

		// Page 3: net VAT and instalments
		$right = array(488.7, 576.7);
		$this->line($f, '28', 'result', $this->dot(3, $right[0], $right[1], 56.8), '8900', array('formula' => $this->sum(array('19'), array('26'))));
		$this->line($f, '29', 'result', $this->dot(3, $right[0], $right[1], 71.5), '0705', array('formula' => $this->sum(array('26'), array('19'))));
		foreach (array('1' => 117.0, '2' => 133.1) as $number => $top) {
			$this->line($f, '30A'.$number.'_P', 'instalments', $this->dot(3, 92.5, 162.3, $top), '', array('line' => '30'));
			$this->line($f, '30A'.$number.'_R', 'instalments', $this->dot(3, 177.3, 247.1, $top), '', array('line' => '30'));
		}
		$this->line($f, '30T1', 'instalments', $this->dot(3, 113.1, 161.6, 149.2), '', array('line' => '30', 'formula' => $this->sum(array('30A1_P', '30A2_P'))));
		$this->line($f, '30T2', 'instalments', $this->dot(3, 198.0, 246.5, 149.2), '', array('line' => '30', 'formula' => $this->sum(array('30A1_R', '30A2_R'))));
		$this->line($f, '30', 'instalments', $this->dot(3, $right[0], $right[1], 105.6), '0018', array('formula' => $this->sum(array('30T1', '30T2'))));
		$this->line($f, '33', 'result', $this->dot(3, $right[0], $right[1], 177.7), '', array('formula' => $this->sum(array('28'), array('29', '30'))));
		$this->line($f, '34', 'result', $this->dot(3, $right[0], $right[1], 193.4), '', array('formula' => $this->sum(array('30'), array('28'))));
		$this->line($f, '35', 'result', $this->dot(3, $right[0], $right[1], 209.1), '0020', array('formula' => $this->sum(array('29', '34'))));

		$this->defineTaxes($f);

		// Page 6: energy
		$this->energyFrame($f, 6, array('a' => array(106.8, 155.8), 'b' => array(241.5, 290.5), 'r' => array(377.6, 426.6), 'z' => array(515.0, 564.0)), array(109.6, 132.3, 155.0, 181.5, 211.6, 241.8, 271.9, 302.1, 339.1));

		// Frame VII (before frame VI, which uses the amount requested)
		$this->line($f, 'VII_a', 'refund', $this->cell(6, 496.0, 576.0, 636.0, 660.0), '', array('line' => 'a', 'formula' => $this->sum(array('29'))));
		$this->line($f, 'VII_b', 'refund', $this->cell(6, 496.0, 576.0, 660.0, 674.0), '', array('line' => 'b', 'formula' => $this->sum(array('34'))));
		$this->line($f, 'VII_c', 'refund', $this->cell(6, 496.0, 576.0, 675.0, 689.0), '', array('line' => 'c', 'formula' => $this->sum(array('VII_a', 'VII_b'))));
		$this->line($f, 'VII_d', 'refund', $this->cell(6, 496.0, 576.0, 689.0, 704.0), '', array('line' => 'd'));
		$this->line($f, 'VII_e', 'refund', $this->cell(6, 496.0, 576.0, 704.0, 719.0), '', array('line' => 'e', 'formula' => $this->sum(array('VII_c'), array('VII_d'))));
		$f['CESSATION'] = $this->field('check', 'refund', '', 'DoliFiscCessation', null);
		$f['VII_NAME'] = $this->field('text', 'refund', '', 'DoliFiscRefundName', array(6, 150.0, 575.0, 731.0), array('max' => 90));
		$f['VII_AMOUNT'] = $this->field('text', 'refund', '', 'DoliFiscRefundAmount', array(6, 260.0, 313.0, 748.0, 'R'), array('max' => 13));
		$f['VII_ACCOUNT'] = $this->field('check', 'refund', '', 'DoliFiscRefundAccount', array(6, 266.5, 761.5));
		$f['VII_IMPUT'] = $this->field('check', 'refund', '', 'DoliFiscRefundImputation', array(6, 266.5, 778.0));
		$f['VII_PLACE'] = $this->field('text', 'refund', '', 'DoliFiscSignPlace', array(6, 328.0, 438.0, 743.8), array('max' => 28));
		$f['VII_DATE'] = $this->field('text', 'refund', '', 'DoliFiscSignDate', array(6, 465.0, 576.0, 743.8), array('max' => 10));

		// Frame VI
		$left = array(237.2, 286.1);
		$col = array(526.7, 575.7);
		$this->line($f, '49', 'total', $this->dot(6, $left[0], $left[1], 409.2), '', array('formula' => $this->sum(array('35'))));
		$this->line($f, '50', 'total', $this->dot(6, $left[0], $left[1], 437.7), '8002', array('formula' => $this->sum(array('VII_d'))));
		$this->line($f, '52', 'total', $this->dot(6, $left[0], $left[1], 494.7), '8004');
		$this->line($f, '51', 'total', $this->dot(6, $left[0], $left[1], 466.2), '8003', array('formula' => $this->sum(array('49'), array('50', '52'))));
		$this->line($f, 'Y5', 'total', $this->dot(6, $left[0], $left[1], 523.7), '8113', array('formula' => $this->sum(array('Y4'))));
		$this->line($f, 'X5', 'total', $this->dot(6, $col[0], $col[1], 409.2), '8103', array('formula' => $this->sum(array('X4'))));
		$this->line($f, '54', 'total', $this->dot(6, $col[0], $col[1], 437.7), '8901', array('formula' => $this->sum(array('33'), array('X5'))));
		$this->line($f, '55', 'total', $this->dot(6, $col[0], $col[1], 466.2), '', array('formula' => $this->sum(array('TA'))));
		$this->line($f, 'Z5', 'total', $this->dot(6, $col[0], $col[1], 494.7), '8123', array('formula' => $this->sum(array('Z4'))));
		$this->line($f, '56', 'total', $this->dot(6, 525.9, 574.9, 564.1), '9992', array('formula' => $this->sum(array('54', '55', 'Z5'))));
		$this->line($f, '57', 'total', $this->dot(6, $col[0], $col[1], 597.1), '', array('formula' => $this->sum(array('16'), array('11_T', '12_T', '22'))));
		foreach (array('58J' => array(94.9, 105.9, 116.85, 127.8), '58D' => array(230.7, 241.7, 252.65, 263.6)) as $key => $centers) {
			$f[$key] = $this->field('text', 'total', '58', 'DoliFiscCA12_'.$key, array(6, $centers[0], $centers[3], 571.0), array('max' => 4, 'centers' => $centers));
		}

		// Page 1: payment
		$f['PAY_VIR'] = $this->field('check', 'payment', '', 'DoliFiscPayTransfer', array(1, 197.85, 515.8));
		$f['PAY_IMP'] = $this->field('check', 'payment', '', 'DoliFiscPayImputation', array(1, 197.85, 530.6));
		$f['CORR'] = $this->field('text', 'payment', '', 'DoliFiscCorrespondence', array(1, 20.0, 575.0, 580.0, 'L', 700.0), array('multiline' => true));

		return $f;
	}

	/**
	 * Pages 3 to 5: assimilated taxes.
	 *
	 * @param array<int|string,array<string,mixed>> $f Fields, completed
	 */
	private function defineTaxes(array &$f): void
	{
		$net = function (int $page, float $top): array {
			return $this->dot($page, 488.7, 576.7, $top);
		};
		$base = function (int $page, float $top, float $bottom): array {
			return $this->cell($page, 397.0, 450.0, $top, $bottom);
		};

		// Page 3
		$this->rated($f, '36', '4215', $base(3, 249.0, 273.0), $net(3, 257.9), 5.0);
		$this->tax($f, '37', '37', '4220', $net(3, 278.4));
		$this->rated($f, '38A', '4330', $base(3, 305.0, 320.0), $net(3, 309.0), 1.8025);
		$this->rated($f, '38B', '4331', $base(3, 320.0, 334.0), $net(3, 323.7), 15.0);
		foreach (array('42' => array('4229', 378.0, 392.0, 381.5, 5.15), '43' => array('4228', 392.0, 406.0, 395.7, 15.0)) as $line => $d) {
			$this->twoBases($f, (string) $line, $d[0], array($this->cell(3, 178.0, 263.0, $d[1], $d[2]), $this->cell(3, 278.0, 362.0, $d[1], $d[2]), $this->cell(3, 362.0, 450.0, $d[1], $d[2])), $net(3, $d[3]), $d[4]);
		}
		foreach (array('43A' => array('4298', 459.0, 474.0, 463.3, 5.15), '43B' => array('4299', 474.0, 489.0, 478.0, 15.0)) as $line => $d) {
			$this->twoBases($f, (string) $line, $d[0], array($this->cell(3, 178.0, 258.0, $d[1], $d[2]), $this->cell(3, 272.0, 356.0, $d[1], $d[2]), $this->cell(3, 356.0, 450.0, $d[1], $d[2])), $net(3, $d[3]), $d[4]);
		}
		$this->counted($f, '44', '4206', 'DoliFiscSubActs', $base(3, 489.0, 513.0), $net(3, 493.2), 14.89);
		$this->tax($f, '45', '45', '4314', $net(3, 517.2));
		$this->counted($f, '45B', '4325', 'DoliFiscSubPassengers', $base(3, 528.0, 552.0), $net(3, 531.9));
		$this->rated($f, '46', '4217', $base(3, 552.0, 585.0), $net(3, 565.1), 0.75);
		$this->rated($f, '47', '4213', $base(3, 585.0, 609.0), $net(3, 593.6), 1.0);
		foreach (array('4F' => array('4238', 613.0), '4K' => array('4236', 627.7), '4L' => array('4239', 642.4), '4M' => array('4326', 661.7)) as $line => $d) {
			$this->tax($f, (string) $line, (string) $line, $d[0], $net(3, $d[1]));
		}
		$this->rated($f, '4N', '4334', $base(3, 677.0, 701.0), $net(3, 685.6), null);
		foreach (array('60A' => array('4253', 705.0), '60B' => array('4254', 719.7), '61' => array('4247', 734.4), '62' => array('4248', 758.3)) as $line => $d) {
			$this->tax($f, (string) $line, (string) $line, $d[0], $net(3, $d[1]));
		}
		$this->counted($f, '63', '4249', 'DoliFiscSubTonnes', $base(3, 778.0, 811.0), $net(3, 782.2));

		// Page 4
		$this->counted($f, '64', '4250', 'DoliFiscSubSites', $base(4, 14.0, 38.0), $net(4, 22.7), 125.0);
		$this->tax($f, '65', '65', '4273', $net(4, 66.9));
		$this->tax($f, '66', '66', '4274', $net(4, 81.6));
		$this->phytopharmaceuticals($f, '66A', array($base(4, 107.0, 122.0), $base(4, 122.0, 137.0)), $net(4, 140.6));
		$this->rated($f, '67', '4268', $base(4, 175.0, 190.0), $net(4, 179.2), 11.0);
		$this->rated($f, '68', '4270', $base(4, 190.0, 214.0), $net(4, 198.6), 6.0);
		$this->rated($f, '69', '4269', $base(4, 229.0, 244.0), $net(4, 232.7), 0.5);
		$this->rated($f, '70', '4271', $base(4, 244.0, 267.0), $net(4, 252.0), 0.5);
		$this->heavyVehicles($f, '70A', 4, array(array(218.0, 258.0), array(258.0, 343.0), array(359.0, 450.0)), array(array(306.0, 325.0), array(326.0, 349.0), array(349.0, 364.0), array(364.0, 392.0), array(392.0, 406.0)), $net(4, 410.5));
		$this->vehicleCounts($f, '70B', '4323', $net(4, 429.8), array(
			'DoliFiscSubCO2New' => $base(4, 445.0, 460.0), 'DoliFiscSubCO2Old' => $base(4, 460.0, 493.0), 'DoliFiscSubCO2Other' => $base(4, 493.0, 508.0),
			'DoliFiscSubCO2Electric' => $base(4, 508.0, 532.0), 'DoliFiscSubCO2Exempt' => $base(4, 532.0, 547.0)
		));
		$this->vehicleCounts($f, '70C', '4313', $net(4, 555.1), array('DoliFiscSubPollutantExempt' => $base(4, 571.0, 585.0)));
		$this->vehicleCounts($f, '70D', '4335', $net(4, 598.4), array(
			'DoliFiscSubFleetTaxable' => $base(4, 618.0, 633.0), 'DoliFiscSubFleetLow' => $base(4, 633.0, 648.0), 'DoliFiscSubFleetNew' => $base(4, 648.0, 663.0),
			'DoliFiscSubFleetRented' => $base(4, 663.0, 687.0), 'DoliFiscSubFleetDuration' => $base(4, 687.0, 711.0)
		));
		$this->rated($f, '71', '4256', $base(4, 725.0, 740.0), $net(4, 729.3), 20.2);
		$this->rated($f, '72', '4259', $base(4, 740.0, 764.0), $net(4, 748.6), 6.9);
		$this->rated($f, '73', '4255', $base(4, 764.0, 788.0), $net(4, 772.6), 12.0);
		$this->rated($f, '73A', '4336', $base(4, 788.0, 812.0), $net(4, 796.5), 20.2);

		// Page 5
		$this->tax($f, '74', '74', '4266', $net(5, 32.8));
		$this->tax($f, '75', '75', '4267', $net(5, 47.5));
		$this->rated($f, '76A', '4309', $base(5, 73.0, 88.0), $net(5, 77.0), 33.7);
		$this->rated($f, '77A', '4310', $base(5, 88.0, 112.0), $net(5, 96.3), null);
		$this->rated($f, '78A', '4311', $base(5, 112.0, 136.0), $net(5, 120.3), 10.6);
		$this->rated($f, '76B', '4306', $base(5, 150.0, 165.0), $net(5, 154.4), 27.9);
		$this->rated($f, '77B', '4307', $base(5, 165.0, 189.0), $net(5, 173.7), null);
		$this->rated($f, '78B', '4308', $base(5, 189.0, 213.0), $net(5, 197.7), 6.6);
		$this->rated($f, '79', '4258', $base(5, 228.0, 243.0), $net(5, 231.8), 1.8);
		$this->rated($f, '80', '4261', $base(5, 243.0, 266.0), $net(5, 251.1), null);
		$this->rated($f, '80A', '4337', $base(5, 267.0, 290.0), $net(5, 275.1), 15.0);
		$this->hydrocarbons($f, '84', 5, array(array(314.0, 329.0), array(329.0, 344.0), array(344.0, 359.0), array(359.0, 373.0), array(373.0, 388.0)), array(317.0, 397.0, 450.0), $net(5, 299.0));
		$this->counted($f, '88', '4294', 'DoliFiscSubHectolitres', $base(5, 388.0, 412.0), $net(5, 396.7));
		$this->counted($f, '89', '4296', 'DoliFiscSubHectolitres', $base(5, 412.0, 431.0), $net(5, 418.4));
		$this->counted($f, '90', '4295', 'DoliFiscSubHectolitres', $base(5, 432.0, 455.0), $net(5, 435.4));
		$this->mineralWaters($f, '92', 5, array(array(498.0, 512.0), array(513.0, 527.0), array(527.0, 542.0), array(542.0, 557.0), array(557.0, 571.0), array(572.0, 586.0)), array(272.0, 317.0, 397.0, 450.0), $net(5, 473.2));
		$this->taxCell($f, '93_a', '93', '4301', $this->cell(5, 272.0, 359.0, 610.0, 625.0), 'DoliFiscSubTsnMarket');
		$this->taxCell($f, '93_b', '93', '4301', $this->cell(5, 359.0, 450.0, 610.0, 625.0), 'DoliFiscSubTsnAds');
		$this->tax($f, '93', '93', '4301', $net(5, 602.2), $this->sum(array('93_a', '93_b')));
		$this->rated($f, '94', '4322', $this->cell(5, 359.0, 450.0, 625.0, 649.0), $net(5, 633.5), null);

		$f['TA'] = $this->field('amount', 'taxes', 'Total', 'DoliFiscCA12_TA', $net(5, 652.9), array('formula' => $this->sum($this->taxKeys($f))));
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

	public function printZero(): array
	{
		return array('56');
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
		return $years + $this->paymentDefaults($this->amountDue($values), $context) + $this->refundDefaults($context, (int) ($values['VII_d'] ?? 0));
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

	public function getHeaderPositions(): array
	{
		return array(
			'period' => array('page' => 1, 'baseline' => 123.0, 'centers' => array(359.5, 378.5, 405.0, 434.5, 453.5, 480.0), 'year_digits' => 2),
			'strike_calendar' => array(1, 519.0, 46.0, 546.0),
			'strike_offset' => array(1, 522.0, 36.8, 544.0),
			'company_name' => array(1, 283.0, 572.0, 197.0, 'rows' => array(-4.0, 4.0)),
			'company_address' => array(1, 283.0, 572.0, 227.0, 'L', 262.0),
			'sie_code' => array(1, 16.0, 80.0, 310.0, 'C'),
			'dossier' => array(1, 84.0, 166.0, 310.0, 'C'),
			'dossier_key' => array(1, 170.0, 197.0, 310.0, 'C'),
			'period_code' => array(1, 200.0, 274.0, 310.0, 'C'),
			'siret' => array('page' => 1, 'baseline' => 335.5, 'centers' => array(193.2, 204.2, 215.15, 226.1, 237.1, 248.05, 259.0, 270.0, 280.95, 300.65, 311.6, 322.6, 333.55, 344.5)),
			'vat_number' => array('page' => 1, 'baseline' => 350.5, 'centers' => array(193.2, 204.2, 223.9, 234.85, 254.5, 265.5, 276.5, 287.45, 298.4, 309.4, 320.4, 331.35, 342.3)),
			'sign_date' => array(1, 46.0, 125.0, 473.5),
			'sign_name' => array(1, 170.0, 229.0, 475.7, 'rows' => array(0.0, 7.0)),
			'phone' => array(1, 64.0, 125.0, 488.3)
		);
	}
}
