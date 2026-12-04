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
 * Part of an invoice whose VAT becomes chargeable inside a period.
 *
 * Pure functions (no database, no Dolibarr object): dates are 'Y-m-d' strings.
 */
class DoliFiscExigibility
{
	/**
	 * Factor on a "debits" basis (invoice date).
	 *
	 * @param string $invoiceDate     Invoice date (Y-m-d)
	 * @param string $start           Period start (Y-m-d)
	 * @param string $end             Period end (Y-m-d)
	 * @param float  $totalTtc        Invoice total including tax
	 * @param float  $depositSettled  Amount (incl. tax) of deposits applied as a payment, already taxed with the deposit
	 * @return float Factor between 0 and 1
	 */
	public static function invoiceFactor(string $invoiceDate, string $start, string $end, float $totalTtc = 0.0, float $depositSettled = 0.0): float
	{
		if ($invoiceDate < $start || $invoiceDate > $end) {
			return 0.0;
		}
		if (abs($depositSettled) < 0.005 || abs($totalTtc) < 0.005) {
			return 1.0;
		}
		return max(0.0, min(1.0, ($totalTtc - $depositSettled) / $totalTtc));
	}

	/**
	 * Factor on a cash basis: share of the invoice collected (or paid) inside the period.
	 *
	 * The cumulated share is clamped between 0 and 1, so overpayments are not taxed twice and refunds
	 * give a negative factor.
	 *
	 * @param float                              $totalTtc Invoice total including tax (negative for a credit note)
	 * @param array<int,array{0:string,1:float}> $events   Settlements: [date (Y-m-d), amount including tax, same sign as the total]
	 * @param string                             $start    Period start (Y-m-d)
	 * @param string                             $end      Period end (Y-m-d)
	 * @return float Factor between -1 and 1
	 */
	public static function cashFactor(float $totalTtc, array $events, string $start, string $end): float
	{
		if (abs($totalTtc) < 0.005) {
			return 0.0;
		}
		$before = 0.0;
		$upTo = 0.0;
		foreach ($events as $event) {
			if ($event[0] < $start) {
				$before += $event[1];
			}
			if ($event[0] <= $end) {
				$upTo += $event[1];
			}
		}
		$factor = self::clamp($upTo / $totalTtc) - self::clamp($before / $totalTtc);
		return abs($factor) < 0.0000001 ? 0.0 : $factor;
	}

	/**
	 * @param float $ratio Ratio
	 * @return float Ratio limited to [0, 1]
	 */
	private static function clamp(float $ratio): float
	{
		// A payment of 99.99999999 % of the total is a full payment
		if ($ratio > 0.999999) {
			return 1.0;
		}
		return max(0.0, $ratio);
	}
}
