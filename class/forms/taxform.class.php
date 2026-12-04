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
 * identified by the same four digit code, only their line numbers and positions change.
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
	 * @param array<int,mixed>|null                 $pos      Position
	 * @param array<string,mixed>|null              $formula  Formula
	 */
	protected function tax(array &$f, string $key, string $line, string $code, ?array $pos, ?array $formula = null): void
	{
		$extra = array('code' => $code);
		if ($formula !== null) {
			$extra['formula'] = $formula;
		}
		$f[$key] = $this->field('amount', 'taxes', $line, 'DoliFiscTax_'.$code, $pos, $extra);
	}

	/**
	 * Cell of a tax table: base, quantity, code...
	 *
	 * @param array<int|string,array<string,mixed>> $f        Fields, completed
	 * @param string                                $key      Field
	 * @param string                                $line     Line number
	 * @param string                                $code     Four digit code
	 * @param array<int,mixed>|null                 $pos      Position
	 * @param string                                $sublabel Translation key of the column
	 * @param string                                $type     Field type
	 * @param array<string,mixed>                   $extra    Other properties
	 */
	protected function taxCell(array &$f, string $key, string $line, string $code, ?array $pos, string $sublabel, string $type = 'amount', array $extra = array()): void
	{
		$f[$key] = $this->field($type, 'taxes', $line, 'DoliFiscTax_'.$code, $pos, array_merge(array('code' => $code, 'sublabel' => $sublabel), $extra));
	}

	/**
	 * Tax on a base at the rate printed on the form: fields "<line>_B" and "<line>".
	 *
	 * @param array<int|string,array<string,mixed>> $f       Fields, completed
	 * @param string                                $line    Line number, also the key of the amount
	 * @param string                                $code    Four digit code
	 * @param array<int,mixed>                      $basePos Position of the base
	 * @param array<int,mixed>                      $pos     Position of the tax
	 * @param float|null                            $rate    Rate in %, null if the amount is typed
	 */
	protected function rated(array &$f, string $line, string $code, array $basePos, array $pos, ?float $rate): void
	{
		$this->taxCell($f, $line.'_B', $line, $code, $basePos, 'DoliFiscSubBase');
		$this->tax($f, $line, $line, $code, $pos, $rate === null ? null : array('plus' => array($line.'_B'), 'rate' => $rate));
	}

	/**
	 * Tax on a quantity.
	 *
	 * @param array<int|string,array<string,mixed>> $f       Fields, completed
	 * @param string                                $line    Line number
	 * @param string                                $code    Four digit code
	 * @param string                                $unit    Translation key of the quantity
	 * @param array<int,mixed>                      $unitPos Position of the quantity
	 * @param array<int,mixed>                      $pos     Position of the tax
	 * @param float|null                            $tariff  Tariff per unit in euros, null if the amount is typed
	 */
	protected function counted(array &$f, string $line, string $code, string $unit, array $unitPos, array $pos, ?float $tariff = null): void
	{
		$this->taxCell($f, $line.'_N', $line, $code, $unitPos, $unit, 'number');
		$this->tax($f, $line, $line, $code, $pos, $tariff === null ? null : array('products' => array(array($line.'_N', $tariff))));
	}

	/**
	 * Tax on two bases whose total is written: fields "<line>_a", "<line>_b", "<line>_t" and "<line>".
	 *
	 * @param array<int|string,array<string,mixed>> $f    Fields, completed
	 * @param string                                $line Line number
	 * @param string                                $code Four digit code
	 * @param array<int,array<int,mixed>>           $cells Positions of a, b and their total
	 * @param array<int,mixed>                      $pos  Position of the tax
	 * @param float                                 $rate Rate in %
	 */
	protected function twoBases(array &$f, string $line, string $code, array $cells, array $pos, float $rate): void
	{
		$this->taxCell($f, $line.'_a', $line, $code, $cells[0], 'DoliFiscSubSubscriptions');
		$this->taxCell($f, $line.'_b', $line, $code, $cells[1], 'DoliFiscSubPerAct');
		$this->taxCell($f, $line.'_t', $line, $code, $cells[2], 'DoliFiscSubTotalAB', 'amount', array('formula' => $this->sum(array($line.'_a', $line.'_b'))));
		$this->tax($f, $line, $line, $code, $pos, array('plus' => array($line.'_t'), 'rate' => $rate));
	}

	/**
	 * Tax on plant protection products: two bases at 0.9 % and 0.1 %.
	 *
	 * @param array<int|string,array<string,mixed>> $f     Fields, completed
	 * @param string                                $line  Line number
	 * @param array<int,array<int,mixed>>           $cells Positions of the bases
	 * @param array<int,mixed>                      $pos   Position of the tax
	 */
	protected function phytopharmaceuticals(array &$f, string $line, array $cells, array $pos): void
	{
		$this->taxCell($f, $line.'_a', $line, '4321', $cells[0], 'DoliFiscSubPhytoA');
		$this->taxCell($f, $line.'_b', $line, '4321', $cells[1], 'DoliFiscSubPhytoB');
		$this->tax($f, $line, $line, '4321', $pos, array('products' => array(array($line.'_a', 0.009), array($line.'_b', 0.001))));
	}

	/**
	 * Annual tax on heavy goods vehicles: number, of which rail-road, and amount per category.
	 *
	 * @param array<int|string,array<string,mixed>> $f       Fields, completed
	 * @param string                                $line    Line number of the total
	 * @param int                                   $page    Page
	 * @param array<int,array{0:float,1:float}>     $columns Left and right of: number, rail-road, amount
	 * @param array<int,array{0:float,1:float}>     $rows    Top and bottom of the five categories
	 * @param array<int,mixed>                      $pos     Position of the total
	 */
	protected function heavyVehicles(array &$f, string $line, int $page, array $columns, array $rows, array $pos): void
	{
		$amounts = array();
		foreach (self::VEHICLE_ROWS as $i => $row) {
			list($top, $bottom) = $rows[$i];
			$category = array('row' => 'DoliFiscSubVehicle_'.$row);
			$this->taxCell($f, $line.'_'.$row.'_N', $line, '4303', $this->cell($page, $columns[0][0], $columns[0][1], $top, $bottom), 'DoliFiscSubVehicles', 'number', $category);
			$this->taxCell($f, $line.'_'.$row.'_R', $line, '4303', $this->cell($page, $columns[1][0], $columns[1][1], $top, $bottom), 'DoliFiscSubRail', 'number', $category);
			$this->taxCell($f, $line.'_'.$row.'_M', $line, '4303', $this->cell($page, $columns[2][0], $columns[2][1], $top, $bottom), 'DoliFiscSubAmount', 'amount', $category);
			$amounts[] = $line.'_'.$row.'_M';
		}
		$this->tax($f, $line, $line, '4303', $pos, $this->sum($amounts));
	}

	/**
	 * Amount of a tax followed by numbers of vehicles.
	 *
	 * @param array<int|string,array<string,mixed>> $f      Fields, completed
	 * @param string                                $line   Line number
	 * @param string                                $code   Four digit code
	 * @param array<int,mixed>                      $pos    Position of the amount
	 * @param array<string,array<int,mixed>>        $counts Sublabel => position of each number
	 */
	protected function vehicleCounts(array &$f, string $line, string $code, array $pos, array $counts): void
	{
		$this->tax($f, $line, $line, $code, $pos);
		$i = 1;
		foreach ($counts as $sublabel => $position) {
			$this->taxCell($f, $line.'_N'.$i, $line, $code, $position, $sublabel, 'number');
			$i++;
		}
	}

	/**
	 * Exploration of hydrocarbons: INSEE code and amount per local authority, then the total.
	 *
	 * @param array<int|string,array<string,mixed>> $f     Fields, completed
	 * @param string                                $line  Line number of the total
	 * @param int                                   $page  Page of the table
	 * @param array<int,array{0:float,1:float}>     $rows  Top and bottom of the rows
	 * @param array{0:float,1:float,2:float}        $x     Borders of the two columns
	 * @param array<int,mixed>                      $pos   Position of the total
	 */
	protected function hydrocarbons(array &$f, string $line, int $page, array $rows, array $x, array $pos): void
	{
		$amounts = array();
		foreach ($rows as $i => $row) {
			$number = array('row' => (string) ($i + 1));
			$this->taxCell($f, $line.'_'.($i + 1).'_I', $line, '4291', $this->cell($page, $x[0], $x[1], $row[0], $row[1], 'C'), 'DoliFiscSubInsee', 'text', $number + array('max' => 5));
			$this->taxCell($f, $line.'_'.($i + 1).'_M', $line, '4291', $this->cell($page, $x[1], $x[2], $row[0], $row[1]), 'DoliFiscSubAmount', 'amount', $number);
			$amounts[] = $line.'_'.($i + 1).'_M';
		}
		$this->tax($f, $line, $line, '4291', $pos, $this->sum($amounts));
	}

	/**
	 * Natural mineral waters: INSEE code, volume and amount per commune, then the total.
	 *
	 * @param array<int|string,array<string,mixed>> $f    Fields, completed
	 * @param string                                $line Line number of the total
	 * @param int                                   $page Page of the table
	 * @param array<int,array{0:float,1:float}>     $rows Top and bottom of the rows
	 * @param array{0:float,1:float,2:float,3:float} $x   Borders of the three columns
	 * @param array<int,mixed>                      $pos  Position of the total
	 */
	protected function mineralWaters(array &$f, string $line, int $page, array $rows, array $x, array $pos): void
	{
		$amounts = array();
		foreach ($rows as $i => $row) {
			$number = array('row' => (string) ($i + 1));
			$this->taxCell($f, $line.'_'.($i + 1).'_I', $line, '4293', $this->cell($page, $x[0], $x[1], $row[0], $row[1], 'C'), 'DoliFiscSubInsee', 'text', $number + array('max' => 5));
			$this->taxCell($f, $line.'_'.($i + 1).'_H', $line, '4293', $this->cell($page, $x[1], $x[2], $row[0], $row[1]), 'DoliFiscSubHectolitres', 'number', $number);
			$this->taxCell($f, $line.'_'.($i + 1).'_M', $line, '4293', $this->cell($page, $x[2], $x[3], $row[0], $row[1]), 'DoliFiscSubAmount', 'amount', $number);
			$amounts[] = $line.'_'.($i + 1).'_M';
		}
		$this->tax($f, $line, $line, '4293', $pos, $this->sum($amounts));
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
	 * @param int                                   $page    Page
	 * @param array<string,array{0:float,1:float}>  $columns Left and right of the columns a, b, r and z
	 * @param array<int,float>                      $tops    Top of the dots of the rows 1, 2, 3, A, B, M1, M2, M3 and total
	 */
	protected function energyFrame(array &$f, int $page, array $columns, array $tops): void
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
		$add = function (string $key, string $line, string $code, string $column, float $top) use (&$f, &$totals, $page, $columns): void {
			$f[$key] = $this->field('amount', 'energy', $line, 'DoliFiscCA3_'.$key, $this->dot($page, $columns[$column][0], $columns[$column][1], $top), array('code' => $code));
			$totals[$column][] = $key;
		};
		foreach ($rows as $i => $row) {
			if ($row[0] !== '') {
				$add('a'.$row[0], 'a'.$row[0], '', 'a', $tops[$i]);
				$add($row[0], $row[0], $row[1], 'b', $tops[$i]);
				$add($row[2], $row[2], $row[3], 'r', $tops[$i]);
			}
			if ($row[4] !== '') {
				$add($row[4], $row[4], $row[5], 'z', $tops[$i]);
			}
		}
		foreach (array('aT' => 'a', 'X4' => 'b', 'Y4' => 'r', 'Z4' => 'z') as $line => $column) {
			$f[$line] = $this->field('amount', 'energy', $line, 'DoliFiscCA3_'.$line, $this->dot($page, $columns[$column][0], $columns[$column][1], $tops[8]), array('formula' => $this->sum($totals[$column])));
		}
	}

	/**
	 * Signature of the refund request of an annual return.
	 *
	 * @param array<string,mixed> $context See defaults()
	 * @param int                 $amount  Amount requested
	 * @return array<string,mixed> Default values of VII_*
	 */
	protected function refundDefaults(array $context, int $amount): array
	{
		$identity = $context['identity'] ?? array();
		$mode = (string) ($context['payment_mode'] ?? 'transfer');
		return array(
			'VII_NAME' => $amount > 0 ? (string) ($identity['sign_name_quality'] ?? '') : '',
			'VII_AMOUNT' => $amount > 0 ? number_format($amount, 0, ',', ' ') : '',
			'VII_ACCOUNT' => ($amount > 0 && $mode !== 'imputation') ? 1 : 0,
			'VII_IMPUT' => ($amount > 0 && $mode === 'imputation') ? 1 : 0,
			'VII_PLACE' => $amount > 0 ? (string) ($identity['sign_place'] ?? '') : '',
			'VII_DATE' => $amount > 0 ? (string) ($context['sign_date'] ?? '') : ''
		);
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
