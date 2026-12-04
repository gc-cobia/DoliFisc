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

/**
 * Definition of one tax form for one vintage. Pure data and rules: no database, no Dolibarr object.
 *
 * Positions are in PDF points, origin at the top left corner of the page:
 *   - amount, number : array(page, x left, x right, baseline), value right aligned;
 *   - check          : array(page, x center, y center);
 *   - text           : array(page, x left, x right, baseline, [align]), or with a sixth value (bottom) for a
 *                      multiline area whose fourth value is then the top.
 * A null position is an option of the module which is not printed on the form.
 *
 * Field definition: type ('amount' whole euros|'number' quantity with decimals|'check'|'text'), section,
 * label (translation key), sublabel (translation key of the column), line (number printed on the form), code
 * (4 digit code printed on the form), column ('base'|'tax'|''), source (bucket, 'base'|'vat'), formula
 * ('plus' => fields, 'minus' => fields, 'products' => array(array(field, factor)), 'rate' => percentage
 * applied to the sum, 'constant' => amount added after the rate, 'min' => result below which the box stays empty), multiline, max (length of a
 * text), centers (a text printed one character per box).
 *
 * A history is the list of the other declarations of the company: array(form, start, end, status, values,
 * id, ref).
 */
abstract class DoliFiscForm
{
	/** Distance between the top of a dotted line and the baseline of the value written on it */
	const DOT_BASELINE = 5.5;

	/** @var string Form code, as stored in the database */
	public $code = '';
	/** @var string Official number of the form */
	public $number = '';
	/** @var int Vintage of the official PDF */
	public $vintage = 0;
	/** @var string File name of the blank official PDF in assets/cerfa/<vintage>/ */
	public $pdfFile = '';
	/** @var string Translation key of the form name */
	public $label = '';
	/** @var string Short prefix of the declaration references */
	public $refPrefix = '';
	/** @var array{0:int,1:int} First and last year of the period ends this PDF is meant for */
	public $validYears = array(2026, 2026);
	/** @var bool True if the form is filled from the invoices */
	public $collects = true;
	/** @var string Kind of period: 'vat' (month or quarter), 'year' (fiscal year) or 'half' (civil semester) */
	public $periodKind = 'vat';
	/** @var string[] Codes of the forms carryOver() reads */
	public $sources = array();

	/** @var array<int|string,array<string,mixed>>|null Cache of the field definitions */
	private $fieldCache = null;

	/**
	 * Fields, in an order where a formula only uses fields defined before it.
	 *
	 * @return array<int|string,array<string,mixed>> Numeric keys ('15') are integers for PHP
	 */
	abstract protected function defineFields(): array;

	/**
	 * Sections in display order: section => translation key.
	 *
	 * @return array<string,string>
	 */
	abstract public function getSections(): array;

	/**
	 * Positions of the identification data (period, company, signature). A key may carry a "#n" suffix to
	 * print the same data twice; an entry with 'centers' is written one character per box.
	 *
	 * @return array<string,array<int|string,mixed>>
	 */
	abstract public function getHeaderPositions(): array;

	/**
	 * @param array<int|string,mixed> $values Final values
	 * @return int Amount to pay
	 */
	abstract public function amountDue(array $values): int;

	/**
	 * @param array<int|string,mixed> $values Final values
	 * @return int VAT credit
	 */
	abstract public function creditAmount(array $values): int;

	/**
	 * @return array<int|string,array<string,mixed>>
	 */
	public function getFields(): array
	{
		if ($this->fieldCache === null) {
			$this->fieldCache = $this->defineFields();
		}
		return $this->fieldCache;
	}

	/**
	 * Buckets (lines of the form) that receive an allocation of the classifier.
	 *
	 * @param array{category:string,base:float,vat:float,rate:float,import:bool,origin:string} $allocation Allocation
	 * @param string $territory Company territory
	 * @return string[]|null Empty if the form does not use this amount, null if it has no line for it
	 */
	public function bucketsFor(array $allocation, string $territory): ?array
	{
		return array();
	}

	/**
	 * @param array<string,mixed> $allocation Allocation without a line (bucketsFor() returned null)
	 * @return string Code of the anomaly
	 */
	public function unsupportedAnomaly(array $allocation): string
	{
		return 'UnknownRate';
	}

	/**
	 * Field receiving the absolute value of a field that turned out negative.
	 *
	 * @param string $field Field key
	 * @return string Target field key, or '' if the amount is only set to zero
	 */
	public function negativeTarget(string $field): string
	{
		return '';
	}

	/**
	 * Blocking errors of the final values.
	 *
	 * @param array<int|string,mixed> $values    Final values
	 * @param string                  $periodEnd End of the period (Y-m-d)
	 * @param array<int|string,mixed> $carry     Values taken from other declarations
	 * @return array<int,array{code:string,params:array<int,string>}>
	 */
	public function check(array $values, string $periodEnd, array $carry = array()): array
	{
		return array();
	}

	/**
	 * Key of the check box of a "nil" declaration, '' if the form has none.
	 *
	 * @return string
	 */
	public function nilField(): string
	{
		return '';
	}

	/**
	 * Amount boxes printed even when they are zero, except on a "nil" declaration.
	 *
	 * @return string[]
	 */
	public function printZero(): array
	{
		return array();
	}

	/**
	 * Values taken from other declarations.
	 *
	 * @param array<int,array<string,mixed>> $history Other declarations
	 * @param string                         $start   Start of the period (Y-m-d)
	 * @param string                         $end     End of the period (Y-m-d)
	 * @return array<int|string,mixed> Field => value
	 */
	public function carryOver(array $history, string $start, string $end): array
	{
		return array();
	}

	/**
	 * Warnings about the values taken from other declarations.
	 *
	 * @param array<int|string,mixed> $carry Result of carryOver()
	 * @return array<int,array{code:string,params:array<int,string>}>
	 */
	public function carryWarnings(array $carry): array
	{
		return array();
	}

	/**
	 * Rules applying to the computed values before the formulas.
	 *
	 * @param array<int|string,mixed> $computed Computed values
	 * @return array<int|string,mixed>
	 */
	public function adjust(array $computed): array
	{
		return $computed;
	}

	/**
	 * Default values of the payment and signature boxes, applied after the calculation.
	 *
	 * @param array<int|string,mixed> $values  Final values
	 * @param array<string,mixed>     $context payment_mode, identity, period_start, period_end, sign_date
	 * @return array<int|string,mixed> Field => value
	 */
	public function defaults(array $values, array $context): array
	{
		return array();
	}

	/**
	 * Amounts to compare with the VAT accounts of the bookkeeping.
	 *
	 * @param array<int|string,mixed> $values   Final values
	 * @param array<int|string,mixed> $computed Computed values
	 * @return array{collected:float,deductible:float}|null Null if the comparison has no meaning
	 */
	public function consistency(array $values, array $computed): ?array
	{
		return null;
	}

	/**
	 * @param string $start Start of the period (Y-m-d)
	 * @param string $end   End of the period (Y-m-d)
	 * @return array<int,array{code:string,params:array<int,string>}> Warnings about the period
	 */
	public function periodWarnings(string $start, string $end): array
	{
		$year = (int) substr($end, 0, 4);
		if ($year < $this->validYears[0] || $year > $this->validYears[1]) {
			return array(array('code' => 'Vintage', 'params' => array((string) $this->vintage)));
		}
		return array();
	}

	/**
	 * @param string             $type    Type of the field
	 * @param string             $section Section
	 * @param string             $line    Line number printed on the form
	 * @param string             $label   Translation key
	 * @param array<int,mixed>|null $pos  Position
	 * @param array<string,mixed> $extra  Other properties
	 * @return array<string,mixed>
	 */
	protected function field(string $type, string $section, string $line, string $label, ?array $pos, array $extra = array()): array
	{
		return array_merge(array('type' => $type, 'section' => $section, 'line' => $line, 'code' => '', 'column' => '', 'label' => $label, 'pos' => $pos), $extra);
	}

	/**
	 * Position of a value written on a dotted line.
	 *
	 * @param int   $page  Page
	 * @param float $left  Left
	 * @param float $right Right
	 * @param float $top   Top of the dots
	 * @return array<int,mixed>
	 */
	protected function dot(int $page, float $left, float $right, float $top): array
	{
		return array($page, $left, $right, $top + static::DOT_BASELINE);
	}

	/**
	 * Position of a value written in a table cell.
	 *
	 * @param int    $page   Page
	 * @param float  $left   Left border
	 * @param float  $right  Right border
	 * @param float  $top    Top border
	 * @param float  $bottom Bottom border
	 * @param string $align  Alignment of a text ('' for an amount or a number)
	 * @return array<int,mixed>
	 */
	protected function cell(int $page, float $left, float $right, float $top, float $bottom, string $align = ''): array
	{
		$position = array($page, $left + 2, $right - 2, ($top + $bottom) / 2 + 3);
		if ($align !== '') {
			$position[] = $align;
		}
		return $position;
	}

	/**
	 * @param array<int,int|string> $plus  Fields added
	 * @param array<int,int|string> $minus Fields subtracted
	 * @return array<string,array<int,int|string>> Formula
	 */
	protected function sum(array $plus, array $minus = array()): array
	{
		return array('plus' => $plus, 'minus' => $minus);
	}

	/**
	 * Latest declaration of a form satisfying a condition; a filed one wins over a validated one.
	 *
	 * @param array<int,array<string,mixed>> $history Other declarations
	 * @param string                         $code    Form code
	 * @param callable                       $accept  Condition on an entry
	 * @return array<string,mixed>|null
	 */
	protected function latest(array $history, string $code, callable $accept): ?array
	{
		$best = null;
		foreach ($history as $entry) {
			if ($entry['form'] !== $code || !$accept($entry)) {
				continue;
			}
			if ($best === null || array($entry['end'], $entry['status'], $entry['id']) > array($best['end'], $best['status'], $best['id'])) {
				$best = $entry;
			}
		}
		return $best;
	}

	/**
	 * One declaration per period of a form: the most advanced, then the latest.
	 *
	 * @param array<int,array<string,mixed>> $history Other declarations
	 * @param string                         $code    Form code
	 * @param callable                       $accept  Condition on an entry
	 * @return array<int,array<string,mixed>>
	 */
	protected function perPeriod(array $history, string $code, callable $accept): array
	{
		$periods = array();
		foreach ($history as $entry) {
			if ($entry['form'] !== $code || !$accept($entry)) {
				continue;
			}
			$key = $entry['start'].'_'.$entry['end'];
			if (!isset($periods[$key]) || array($entry['status'], $entry['id']) > array($periods[$key]['status'], $periods[$key]['id'])) {
				$periods[$key] = $entry;
			}
		}
		return array_values($periods);
	}

	/**
	 * Payment boxes ticked from the setup when there is something to pay.
	 *
	 * @param int                 $due     Amount to pay
	 * @param array<string,mixed> $context See defaults()
	 * @return array<string,mixed>
	 */
	protected function paymentDefaults(int $due, array $context): array
	{
		$mode = (string) ($context['payment_mode'] ?? 'transfer');
		return array(
			'PAY_VIR' => ($due > 0 && $mode === 'transfer') ? 1 : 0,
			'PAY_IMP' => ($due > 0 && $mode === 'imputation') ? 1 : 0
		);
	}

	/**
	 * @param array<int|string,mixed> $values Final values
	 * @return bool True if no amount box is filled
	 */
	protected function hasNoAmount(array $values): bool
	{
		foreach ($this->getFields() as $key => $field) {
			if ($field['type'] === 'amount' && (int) ($values[$key] ?? 0) !== 0) {
				return false;
			}
		}
		return true;
	}
}
