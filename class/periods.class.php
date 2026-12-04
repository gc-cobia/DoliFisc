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
 * Periods of the declarations and indicative filing deadlines. Pure functions.
 */
class DoliFiscPeriods
{
	/**
	 * Periods offered for a new declaration, most recent first.
	 *
	 * @param string $kind        'vat', 'year' or 'half' (see DoliFiscForm::$periodKind)
	 * @param string $periodicity 'monthly' or 'quarterly' (for 'vat')
	 * @param string $today       Today (Y-m-d)
	 * @param int    $firstMonth  First month of the fiscal year (for 'year')
	 * @return array<int,array{start:string,end:string}>
	 */
	public static function options(string $kind, string $periodicity, string $today, int $firstMonth = 1): array
	{
		$year = (int) substr($today, 0, 4);
		$month = (int) substr($today, 5, 2);

		if ($kind === 'half') {
			$half = $month <= 6 ? 0 : 1;
			$index = $year * 2 + $half;
			$periods = array();
			for ($i = 0; $i < 6; $i++, $index--) {
				$periods[] = self::bounds(sprintf('%04d-%02d-01', intdiv($index, 2), ($index % 2) * 6 + 1), 6);
			}
			return $periods;
		}
		if ($kind === 'year') {
			$firstMonth = max(1, min(12, $firstMonth));
			$current = $month >= $firstMonth ? $year : $year - 1;
			$periods = array();
			for ($i = 0; $i < 4; $i++) {
				$periods[] = self::bounds(sprintf('%04d-%02d-01', $current - $i, $firstMonth), 12);
			}
			return $periods;
		}

		$step = $periodicity === 'quarterly' ? 3 : 1;
		$count = $periodicity === 'quarterly' ? 8 : 18;
		// First month of the current period
		$month -= ($month - 1) % $step;
		$periods = array();
		for ($i = 0; $i < $count; $i++) {
			$month -= $step;
			if ($month < 1) {
				$month += 12;
				$year--;
			}
			$periods[] = self::bounds(sprintf('%04d-%02d-01', $year, $month), $step);
		}
		return $periods;
	}

	/**
	 * Period selected by default: the one whose declaration is the next to file.
	 *
	 * @param string $kind        Kind of period
	 * @param string $periodicity Periodicity
	 * @param string $today       Today (Y-m-d)
	 * @param int    $firstMonth  First month of the fiscal year
	 * @return array{start:string,end:string}
	 */
	public static function current(string $kind, string $periodicity, string $today, int $firstMonth = 1): array
	{
		$periods = self::options($kind, $periodicity, $today, $firstMonth);
		if ($kind === 'year') {
			return $periods[1]; // Last ended fiscal year
		}
		if ($kind === 'half') {
			// Instalments are paid in July (first semester) and December (second one): the next one from
			// February to June and in December, the last one from July to November and in January
			$month = (int) substr($today, 5, 2);
			return $month === 12 || ($month >= 2 && $month <= 6) ? $periods[0] : $periods[1];
		}
		return $periods[0];
	}

	/**
	 * @param string $start  First day of a month (Y-m-d)
	 * @param int    $months Length in months
	 * @return array{start:string,end:string}
	 */
	private static function bounds(string $start, int $months): array
	{
		$next = self::addMonths((int) substr($start, 0, 4), (int) substr($start, 5, 2), $months);
		return array('start' => $start, 'end' => gmdate('Y-m-d', gmmktime(0, 0, 0, $next[1], 1, $next[0]) - 86400));
	}

	/**
	 * @return array{0:int,1:int} Year and month
	 */
	private static function addMonths(int $year, int $month, int $add): array
	{
		$index = $year * 12 + $month - 1 + $add;
		return array(intdiv($index, 12), $index % 12 + 1);
	}

	/**
	 * Period as written on a form: month, quarter, semester or dates.
	 *
	 * @param string $start Start (Y-m-d)
	 * @param string $end   End (Y-m-d)
	 * @return string
	 */
	public static function label(string $start, string $end): string
	{
		$year = substr($start, 0, 4);
		$month = (int) substr($start, 5, 2);
		if (substr($start, 8, 2) === '01') {
			foreach (array(1 => '%02d/%s', 3 => 'T%d/%s', 6 => 'S%d/%s') as $months => $format) {
				if (($month - 1) % $months === 0 && self::bounds($start, $months)['end'] === $end) {
					return sprintf($format, $months === 1 ? $month : intdiv($month - 1, $months) + 1, $year);
				}
			}
		}
		return implode('/', array_reverse(explode('-', $start))).' - '.implode('/', array_reverse(explode('-', $end)));
	}

	/**
	 * Indicative filing or payment deadline.
	 *
	 * @param string $form  Form code
	 * @param string $start Start of the period (Y-m-d)
	 * @param string $end   End of the period (Y-m-d)
	 * @param int    $day   Day of the month set up for the monthly declarations
	 * @return string Date (Y-m-d)
	 */
	public static function deadline(string $form, string $start, string $end, int $day): string
	{
		$day = max(1, min(28, $day));
		$year = (int) substr($end, 0, 4);
		$month = (int) substr($end, 5, 2);

		if ($form === 'CA12' || $form === 'CA12A') {
			if (substr($end, 5) === '12-31') {
				return self::secondWorkingDayOfMay($year + 1);
			}
			if ($form === 'CA12') {
				// Within three months of the closing
				$next = self::addMonths($year, $month, 4);
				return gmdate('Y-m-d', gmmktime(0, 0, 0, $next[1], 1, $next[0]) - 86400);
			}
			// Agriculture: before the 5th day of the fifth month following the closing
			$next = self::addMonths($year, $month, 5);
			return sprintf('%04d-%02d-05', $next[0], $next[1]);
		}
		if ($form === '3514') {
			return sprintf('%04d-%02d-%02d', (int) substr($start, 0, 4), (int) substr($start, 5, 2) <= 6 ? 7 : 12, $day);
		}
		$next = self::addMonths($year, $month, 1);
		return sprintf('%04d-%02d-%02d', $next[0], $next[1], $day);
	}

	/**
	 * Second working day following the 1st of May.
	 *
	 * @param int $year Year
	 * @return string Date (Y-m-d)
	 */
	public static function secondWorkingDayOfMay(int $year): string
	{
		// Easter Sunday (anonymous Gregorian algorithm), for Ascension Day (39 days later)
		$a = $year % 19;
		$b = intdiv($year, 100);
		$c = $year % 100;
		$h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
		$l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
		$m = intdiv($a + 11 * $h + 22 * $l, 451);
		$easter = gmmktime(0, 0, 0, intdiv($h + $l - 7 * $m + 114, 31), (($h + $l - 7 * $m + 114) % 31) + 1, $year);
		$holidays = array(sprintf('%04d-05-08', $year), gmdate('Y-m-d', $easter + 39 * 86400));

		$time = gmmktime(0, 0, 0, 5, 1, $year);
		$count = 0;
		do {
			$time += 86400;
			$date = gmdate('Y-m-d', $time);
			if ((int) gmdate('N', $time) <= 5 && !in_array($date, $holidays, true)) {
				$count++;
			}
		} while ($count < 2);
		return $date;
	}
}
