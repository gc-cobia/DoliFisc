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

require_once __DIR__.'/forms/form.class.php';

/**
 * Values of the boxes of a form from the aggregated amounts, the other declarations and the manual entries.
 * Pure functions: no database, no Dolibarr object.
 */
class DoliFiscCalculator
{
	/**
	 * Rounding to the nearest euro, 0.50 counting for 1.
	 *
	 * @param float $amount Amount
	 * @return int
	 */
	public static function roundEuro(float $amount): int
	{
		// The first rounding removes the binary noise of the sum (2.4999999999 is 2.50)
		return (int) round(round($amount, 4));
	}

	/**
	 * Amount typed by a user: "1 234", "1234,50"...
	 *
	 * @param string $input Input
	 * @return int|null Whole euros, null if the input is empty or not a positive amount
	 */
	public static function parseAmount(string $input): ?int
	{
		$input = str_replace(array(' ', "\xc2\xa0", "\xe2\x80\xaf"), '', trim($input));
		$input = str_replace(',', '.', $input);
		if ($input === '' || !preg_match('/^\d{1,13}(\.\d+)?$/', $input)) {
			return null;
		}
		return self::roundEuro((float) $input);
	}

	/**
	 * @param string $input Amount accepted by parseAmount()
	 * @return bool True if rounding to the euro changes it
	 */
	public static function hasCents(string $input): bool
	{
		return (bool) preg_match('/[.,]\d*[1-9]\d*\s*$/', $input);
	}

	/**
	 * Quantity typed by a user (decimals allowed).
	 *
	 * @param string $input Input
	 * @return string|null Number written with a dot, null if the input is empty or not a positive number
	 */
	public static function parseNumber(string $input): ?string
	{
		$input = str_replace(array(' ', "\xc2\xa0", "\xe2\x80\xaf"), '', trim($input));
		$input = str_replace(',', '.', $input);
		if (!preg_match('/^\d{1,11}(\.\d{1,4})?$/', $input)) {
			return null;
		}
		return strpos($input, '.') === false ? $input : rtrim(rtrim($input, '0'), '.');
	}

	/**
	 * @param DoliFiscForm                              $form    Form definition
	 * @param array<int|string,array{base:float,vat:float}> $buckets Amounts per line of the form, not rounded
	 * @param array<int|string,mixed>                   $manual  Manual entries: field => value
	 * @param array<int|string,mixed>                   $carry   Values coming from other declarations
	 * @return array{computed:array<int|string,mixed>,values:array<int|string,mixed>,transfers:array<int,array{from:string,to:string,amount:int}>}
	 */
	public static function calculate(DoliFiscForm $form, array $buckets, array $manual = array(), array $carry = array()): array
	{
		$fields = $form->getFields();
		$computed = array();
		$transfers = array();

		// 1. Amounts coming from the invoices, rounded box by box
		foreach ($fields as $key => $field) {
			if ($field['type'] !== 'amount') {
				$computed[$key] = $field['type'] === 'check' ? 0 : '';
				continue;
			}
			$computed[$key] = 0;
			if (!empty($field['source'])) {
				$bucket = $field['source'][0];
				$column = $field['source'][1];
				$computed[$key] = isset($buckets[$bucket]) ? self::roundEuro((float) $buckets[$bucket][$column]) : 0;
			}
		}

		// 2. A box is never negative: the amount moves to the line provided by the form
		for ($pass = 0; $pass < 2; $pass++) {
			foreach ($fields as $key => $field) {
				if ($field['type'] !== 'amount' || $computed[$key] >= 0) {
					continue;
				}
				$target = $form->negativeTarget((string) $key);
				$amount = -$computed[$key];
				$computed[$key] = 0;
				if ($target !== '' && isset($fields[$target])) {
					$computed[$target] += $amount;
				}
				$transfers[] = array('from' => (string) $key, 'to' => $target, 'amount' => $amount);
			}
		}

		// 3. Other declarations, then the rules of the form
		foreach ($carry as $key => $value) {
			if (isset($fields[$key])) {
				$computed[$key] = self::manualValue($fields[$key], $value);
			}
		}
		$computed = $form->adjust($computed);

		// 4. Manual entries and formulas, in the order of the definition
		$values = array();
		foreach ($fields as $key => $field) {
			if (!empty($field['formula'])) {
				$computed[$key] = self::formula($field['formula'], $values);
			}
			$values[$key] = self::hasManual($manual, $key) ? self::manualValue($field, $manual[$key]) : $computed[$key];
		}

		// 5. "Nil" declaration: no amount at all
		$nil = $form->nilField();
		if ($nil !== '') {
			$empty = 1;
			foreach ($fields as $key => $field) {
				if ($field['type'] === 'amount' && (int) $values[$key] !== 0) {
					$empty = 0;
					break;
				}
			}
			$computed[$nil] = $empty;
			if (!self::hasManual($manual, $nil)) {
				$values[$nil] = $empty;
			}
		}

		return array('computed' => $computed, 'values' => $values, 'transfers' => $transfers);
	}

	/**
	 * @param array<string,mixed>     $formula Formula of a field
	 * @param array<int|string,mixed> $values  Values already known
	 * @return int Never negative
	 */
	public static function formula(array $formula, array $values): int
	{
		$total = 0.0;
		foreach ($formula['plus'] ?? array() as $source) {
			$total += (float) ($values[$source] ?? 0);
		}
		foreach ($formula['minus'] ?? array() as $source) {
			$total -= (float) ($values[$source] ?? 0);
		}
		foreach ($formula['products'] ?? array() as $product) {
			$total += (float) ($values[$product[0]] ?? 0) * (float) $product[1];
		}
		if (isset($formula['rate'])) {
			$total = $total * (float) $formula['rate'] / 100;
		}
		// A fixed amount subtracted by the form, for instance an exempted part
		$total += (float) ($formula['constant'] ?? 0);
		$result = max(0, self::roundEuro($total));
		return (isset($formula['min']) && $result < (int) $formula['min']) ? 0 : $result;
	}

	/**
	 * @param array<int|string,mixed> $manual Manual entries
	 * @param int|string              $key    Field
	 * @return bool
	 */
	public static function hasManual(array $manual, $key): bool
	{
		return array_key_exists($key, $manual) && $manual[$key] !== '' && $manual[$key] !== null;
	}

	/**
	 * @param array<string,mixed> $field Field definition
	 * @param mixed               $value Stored manual value
	 * @return mixed
	 */
	private static function manualValue(array $field, $value)
	{
		if ($field['type'] === 'amount') {
			return max(0, (int) $value);
		}
		if ($field['type'] === 'check') {
			return empty($value) ? 0 : 1;
		}
		if ($field['type'] === 'number') {
			return (string) self::parseNumber((string) $value);
		}
		return (string) $value;
	}
}
