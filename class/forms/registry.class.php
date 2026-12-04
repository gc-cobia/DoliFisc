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

require_once __DIR__.'/formca3.class.php';
require_once __DIR__.'/form3310a.class.php';
require_once __DIR__.'/formca12.class.php';
require_once __DIR__.'/formca12a.class.php';
require_once __DIR__.'/form3514.class.php';
require_once __DIR__.'/form3519.class.php';

/**
 * List of the supported forms.
 *
 * To add a form: write a DoliFiscForm subclass and declare it below. To add a vintage of an existing form:
 * put the blank PDF in assets/cerfa/<year>/, write a subclass overriding $vintage and the positions that
 * moved, and add it to the same entry.
 */
class DoliFiscForms
{
	/** Form code => classes, one per vintage */
	const CLASSES = array(
		'CA3' => array('DoliFiscFormCA3'),
		'3310A' => array('DoliFiscForm3310A'),
		'CA12' => array('DoliFiscFormCA12'),
		'3514' => array('DoliFiscForm3514'),
		'CA12A' => array('DoliFiscFormCA12A'),
		'3519' => array('DoliFiscForm3519')
	);

	/** Setting DOLIFISC_REGIME => forms the company files under this regime */
	const REGIMES = array(
		'normal' => array('CA3', '3310A', '3519'),
		'simplified' => array('CA12', '3514', '3519'),
		'agricultural' => array('CA12A')
	);

	/** @return string[] Codes of the supported forms */
	public static function codes(): array
	{
		// PHP turns the keys '3514' and '3519' into integers
		return array_map('strval', array_keys(self::CLASSES));
	}

	/**
	 * @param string $regime Regime
	 * @return string[] Codes of the forms of the regime, the usual one first
	 */
	public static function forRegime(string $regime): array
	{
		return self::REGIMES[$regime] ?? self::REGIMES['normal'];
	}

	/**
	 * Definition to use for a period: the latest vintage not later than the year of the period, else the oldest.
	 *
	 * @param string $code Form code
	 * @param int    $year Year of the period (0: latest vintage)
	 * @return DoliFiscForm|null
	 */
	public static function get(string $code, int $year = 0): ?DoliFiscForm
	{
		if (!isset(self::CLASSES[$code])) {
			return null;
		}
		$best = null;
		foreach (self::CLASSES[$code] as $class) {
			$form = new $class();
			if ($best === null || $year === 0 || $form->vintage <= $year) {
				if ($best === null || $form->vintage > $best->vintage) {
					$best = $form;
				}
			}
		}
		return $best;
	}
}
