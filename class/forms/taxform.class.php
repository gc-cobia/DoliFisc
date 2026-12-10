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

/**
 * Blocks shared by the forms that carry the assimilated taxes (3310-A, CA12, CA12A): the same taxes are
 * identified by the same four digit code, only their line numbers change.
 */
abstract class DoliFiscTaxForm extends DoliFiscForm
{
	/** Heavy goods vehicle categories of the annual tax */
	const VEHICLE_ROWS = array('1a', '1b', '2a', '2b', '3');

	/**
	 * Amount of a tax. Without a formula, it is typed by the user.
	 *
	 * @param array<int|string,array<string,mixed>> $f        Fields, completed
	 * @param string                                $key      Field
	 * @param string                                $line     Line number printed on the form
	 * @param string                                $code     Four digit code
	 * @param array<string,mixed>|null              $formula  Formula
	 */
	protected function tax(array &$f, string $key, string $line, string $code, ?array $formula = null): void
	{
		$extra = array('code' => $code);
		if ($formula !== null) {
			$extra['formula'] = $formula;
		}
		$f[$key] = $this->field('amount', 'taxes', $line, 'DoliFiscTax_'.$code, $extra);
	}

	/**
	 * Cell of a tax table: base, quantity, code...
	 *
	 * @param array<int|string,array<string,mixed>> $f        Fields, completed
	 * @param string                                $key      Field
	 * @param string                                $line     Line number
	 * @param string                                $code     Four digit code
	 * @param string                                $sublabel Translation key of the column
	 * @param string                                $type     Field type
	 * @param array<string,mixed>                   $extra    Other properties
	 */
	protected function taxCell(array &$f, string $key, string $line, string $code, string $sublabel, string $type = 'amount', array $extra = array()): void
	{
		$f[$key] = $this->field($type, 'taxes', $line, 'DoliFiscTax_'.$code, array_merge(array('code' => $code, 'sublabel' => $sublabel), $extra));
	}

	/**
	 * Tax on a base at the rate printed on the form: fields "<line>_B" and "<line>".
	 *
	 * @param array<int|string,array<string,mixed>> $f       Fields, completed
	 * @param string                                $line    Line number, also the key of the amount
	 * @param string                                $code    Four digit code
	 * @param float|null                            $rate    Rate in %, null if the amount is typed
	 */
	protected function rated(array &$f, string $line, string $code, ?float $rate): void
	{
		$this->taxCell($f, $line.'_B', $line, $code, 'DoliFiscSubBase');
		$this->tax($f, $line, $line, $code, $rate === null ? null : array('plus' => array($line.'_B'), 'rate' => $rate));
	}

	/**
	 * Tax on a quantity.
	 *
	 * @param array<int|string,array<string,mixed>> $f       Fields, completed
	 * @param string                                $line    Line number
	 * @param string                                $code    Four digit code
	 * @param string                                $unit    Translation key of the quantity
	 * @param float|null                            $tariff  Tariff per unit in euros, null if the amount is typed
	 */
	protected function counted(array &$f, string $line, string $code, string $unit, ?float $tariff = null): void
	{
		$this->taxCell($f, $line.'_N', $line, $code, $unit, 'number');
		$this->tax($f, $line, $line, $code, $tariff === null ? null : array('products' => array(array($line.'_N', $tariff))));
	}

	/**
	 * Tax on two bases whose total is written: fields "<line>_a", "<line>_b", "<line>_t" and "<line>".
	 *
	 * @param array<int|string,array<string,mixed>> $f    Fields, completed
	 * @param string                                $line Line number
	 * @param string                                $code Four digit code
	 * @param float                                 $rate Rate in %
	 */
	protected function twoBases(array &$f, string $line, string $code, float $rate): void
	{
		$this->taxCell($f, $line.'_a', $line, $code, 'DoliFiscSubSubscriptions');
		$this->taxCell($f, $line.'_b', $line, $code, 'DoliFiscSubPerAct');
		$this->taxCell($f, $line.'_t', $line, $code, 'DoliFiscSubTotalAB', 'amount', array('formula' => $this->sum(array($line.'_a', $line.'_b'))));
		$this->tax($f, $line, $line, $code, array('plus' => array($line.'_t'), 'rate' => $rate));
	}

	/**
	 * Tax on plant protection products: two bases at 0.9 % and 0.1 %.
	 *
	 * @param array<int|string,array<string,mixed>> $f     Fields, completed
	 * @param string                                $line  Line number
	 */
	protected function phytopharmaceuticals(array &$f, string $line): void
	{
		$this->taxCell($f, $line.'_a', $line, '4321', 'DoliFiscSubPhytoA');
		$this->taxCell($f, $line.'_b', $line, '4321', 'DoliFiscSubPhytoB');
		$this->tax($f, $line, $line, '4321', array('products' => array(array($line.'_a', 0.009), array($line.'_b', 0.001))));
	}

	/**
	 * Annual tax on heavy goods vehicles: number, of which rail-road, and amount per category.
	 *
	 * @param array<int|string,array<string,mixed>> $f       Fields, completed
	 * @param string                                $line    Line number of the total
	 */
	protected function heavyVehicles(array &$f, string $line): void
	{
		$amounts = array();
		foreach (self::VEHICLE_ROWS as $row) {
			$category = array('row' => 'DoliFiscSubVehicle_'.$row);
			$this->taxCell($f, $line.'_'.$row.'_N', $line, '4303', 'DoliFiscSubVehicles', 'number', $category);
			$this->taxCell($f, $line.'_'.$row.'_R', $line, '4303', 'DoliFiscSubRail', 'number', $category);
			$this->taxCell($f, $line.'_'.$row.'_M', $line, '4303', 'DoliFiscSubAmount', 'amount', $category);
			$amounts[] = $line.'_'.$row.'_M';
		}
		$this->tax($f, $line, $line, '4303', $this->sum($amounts));
	}

	/**
	 * Amount of a tax followed by numbers of vehicles.
	 *
	 * @param array<int|string,array<string,mixed>> $f      Fields, completed
	 * @param string                                $line   Line number
	 * @param string                                $code   Four digit code
	 * @param string[]                              $counts Sublabel of each number
	 */
	protected function vehicleCounts(array &$f, string $line, string $code, array $counts): void
	{
		$this->tax($f, $line, $line, $code);
		$i = 1;
		foreach ($counts as $sublabel) {
			$this->taxCell($f, $line.'_N'.$i, $line, $code, $sublabel, 'number');
			$i++;
		}
	}

	/**
	 * Exploration of hydrocarbons: INSEE code and amount per local authority, then the total.
	 *
	 * @param array<int|string,array<string,mixed>> $f     Fields, completed
	 * @param string                                $line  Line number of the total
	 * @param int                                   $count Number of rows
	 */
	protected function hydrocarbons(array &$f, string $line, int $count): void
	{
		$amounts = array();
		for ($i = 1; $i <= $count; $i++) {
			$number = array('row' => (string) $i);
			$this->taxCell($f, $line.'_'.$i.'_I', $line, '4291', 'DoliFiscSubInsee', 'text', $number + array('max' => 5));
			$this->taxCell($f, $line.'_'.$i.'_M', $line, '4291', 'DoliFiscSubAmount', 'amount', $number);
			$amounts[] = $line.'_'.$i.'_M';
		}
		$this->tax($f, $line, $line, '4291', $this->sum($amounts));
	}

	/**
	 * Natural mineral waters: INSEE code, volume and amount per commune, then the total.
	 *
	 * @param array<int|string,array<string,mixed>> $f    Fields, completed
	 * @param string                                $line Line number of the total
	 * @param int                                   $count Number of rows
	 */
	protected function mineralWaters(array &$f, string $line, int $count): void
	{
		$amounts = array();
		for ($i = 1; $i <= $count; $i++) {
			$number = array('row' => (string) $i);
			$this->taxCell($f, $line.'_'.$i.'_I', $line, '4293', 'DoliFiscSubInsee', 'text', $number + array('max' => 5));
			$this->taxCell($f, $line.'_'.$i.'_H', $line, '4293', 'DoliFiscSubHectolitres', 'number', $number);
			$this->taxCell($f, $line.'_'.$i.'_M', $line, '4293', 'DoliFiscSubAmount', 'amount', $number);
			$amounts[] = $line.'_'.$i.'_M';
		}
		$this->tax($f, $line, $line, '4293', $this->sum($amounts));
	}

	/**
	 * Total of the taxes: the amounts of the taxes themselves, not the cells of their tables.
	 *
	 * @param array<int|string,array<string,mixed>> $f Fields
	 * @return string[] Keys
	 */
	protected function taxKeys(array $f): array
	{
		$keys = array();
		foreach ($f as $key => $field) {
			if ($field['section'] === 'taxes' && $field['type'] === 'amount' && !isset($field['sublabel'])) {
				$keys[] = (string) $key;
			}
		}
		return $keys;
	}

	/**
	 * Frame of the excise duties on energy, identical on the CA3, CA12 and CA12A.
	 *
	 * @param array<int|string,array<string,mixed>> $f       Fields, completed
	 */
	protected function energyFrame(array &$f): void
	{
		$rows = array(
			// line (b), code (b), line (a-b), code (a-b), line (Z), code (Z)
			array('X1', '8100', 'Y1', '8110', 'Z1', '8120'),
			array('X2', '8101', 'Y2', '8111', 'Z2', '8121'),
			array('X3', '8102', 'Y3', '8112', 'Z3', '8122'),
			array('XA', '8105', 'YA', '8115', '', ''),
			array('', '', '', '', 'ZB', '8125'),
			array('M1', '8200', 'M4', '8210', 'M7', '8220'),
			array('M2', '8201', 'M5', '8211', 'M8', '8221'),
			array('M3', '8202', 'M6', '8212', 'M9', '8222')
		);
		$totals = array('a' => array(), 'b' => array(), 'r' => array(), 'z' => array());
		$add = function (string $key, string $line, string $code, string $column) use (&$f, &$totals): void {
			$f[$key] = $this->field('amount', 'energy', $line, 'DoliFiscCA3_'.$key, array('code' => $code));
			$totals[$column][] = $key;
		};
		foreach ($rows as $row) {
			if ($row[0] !== '') {
				$add('a'.$row[0], 'a'.$row[0], '', 'a');
				$add($row[0], $row[0], $row[1], 'b');
				$add($row[2], $row[2], $row[3], 'r');
			}
			if ($row[4] !== '') {
				$add($row[4], $row[4], $row[5], 'z');
			}
		}
		foreach (array('aT' => 'a', 'X4' => 'b', 'Y4' => 'r', 'Z4' => 'z') as $line => $column) {
			$f[$line] = $this->field('amount', 'energy', $line, 'DoliFiscCA3_'.$line, array('formula' => $this->sum($totals[$column])));
		}
	}

	/**
	 * Instalments (3514) paid during a fiscal year: July for the first semester, December for the second one.
	 *
	 * @param array<int,array<string,mixed>> $history Other declarations
	 * @param string                         $start   Start of the fiscal year
	 * @param string                         $end     End of the fiscal year
	 * @return array<int,array<string,mixed>> Month of the payment (7 or 12) added to each entry
	 */
	protected function instalments(array $history, string $start, string $end): array
	{
		$entries = array();
		foreach ($this->perPeriod($history, '3514', static function (array $entry): bool {
			return true;
		}) as $entry) {
			$month = (int) substr($entry['start'], 5, 2) <= 6 ? 7 : 12;
			$paid = sprintf('%s-%02d-15', substr($entry['start'], 0, 4), $month);
			if ($paid >= $start && $paid <= $end) {
				$entries[] = $entry + array('month' => $month);
			}
		}
		return $entries;
	}
}
