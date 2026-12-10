<?php
/*
 * Copyright (C) 2026 DoliFisc
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once __DIR__.'/classifier.class.php';

/**
 * Reads the settings of the module and of the company.
 */
class DoliFiscSettings
{
	/** Constant => allowed values */
	const CHOICES = array(
		'DOLIFISC_REGIME' => array('normal', 'simplified', 'agricultural'),
		'DOLIFISC_PERIODICITY' => array('monthly', 'quarterly')
	);

	/** Account of the entries => setting of Dolibarr giving its default value ('' if none), account of the French chart */
	const ACCOUNTS = array(
		'DOLIFISC_ACCOUNT_COLLECTED' => array('ACCOUNTING_VAT_SOLD_ACCOUNT', '44571'),
		'DOLIFISC_ACCOUNT_DEDUCTIBLE' => array('ACCOUNTING_VAT_BUY_ACCOUNT', '44566'),
		// Dolibarr posts the VAT of the assets on the same account as the one of the other purchases
		'DOLIFISC_ACCOUNT_ASSET' => array('ACCOUNTING_VAT_BUY_ACCOUNT', '44566'),
		'DOLIFISC_ACCOUNT_REVERSE' => array('ACCOUNTING_VAT_BUY_REVERSE_CHARGES_CREDIT', '4452'),
		'DOLIFISC_ACCOUNT_DUE' => array('ACCOUNTING_VAT_PAY_ACCOUNT', '44551'),
		'DOLIFISC_ACCOUNT_CREDIT' => array('', '44567'),
		'DOLIFISC_ACCOUNT_REFUND' => array('', '44583')
	);

	/** Constant => maximum number of characters */
	const LENGTHS = array(
		'DOLIFISC_IMMO_ACCOUNT_PREFIXES' => 64, 'DOLIFISC_ASSET_SALE_ACCOUNT_PREFIXES' => 64
	);

	/** Constant => expected format of a non empty value */
	const FORMATS = array(
		'DOLIFISC_IMMO_ACCOUNT_PREFIXES' => '/^[A-Za-z0-9]+( *, *[A-Za-z0-9]+)*$/',
		'DOLIFISC_ASSET_SALE_ACCOUNT_PREFIXES' => '/^[A-Za-z0-9]+( *, *[A-Za-z0-9]+)*$/'
	);

	/**
	 * @param string $name Constant of ACCOUNTS
	 * @return string Account number
	 */
	public static function account($name)
	{
		list($dolibarr, $default) = self::ACCOUNTS[$name];
		foreach (array($name, $dolibarr) as $constant) {
			$account = $constant === '' ? '' : getDolGlobalString($constant);
			// Dolibarr stores -1 for a list without choice
			if ($account !== '' && $account !== '-1') {
				return $account;
			}
		}
		return $default;
	}

	/**
	 * @return string Code of the journal of the entries
	 */
	public static function journal()
	{
		return getDolGlobalString('DOLIFISC_JOURNAL', 'OD');
	}

	/**
	 * Checks a value typed in the setup: nothing is corrected silently.
	 *
	 * @param string $name  Constant
	 * @param string $value Typed value, trimmed
	 * @return string Translation key of the error, '' if the value is accepted
	 */
	public static function settingError($name, $value)
	{
		if (isset(self::CHOICES[$name])) {
			return in_array($value, self::CHOICES[$name], true) ? '' : 'DoliFiscSetupErrorChoice';
		}
		if ($name === 'DOLIFISC_DEADLINE_DAY') {
			return (preg_match('/^\d{1,2}$/', $value) && (int) $value >= 1 && (int) $value <= 28) ? '' : 'DoliFiscSetupErrorDay';
		}
		if ($name === 'DOLIFISC_RC_DEFAULT_RATE') {
			$rate = str_replace(',', '.', $value);
			return (preg_match('/^\d{1,3}(\.\d{1,3})?$/', $rate) && (float) $rate > 0 && (float) $rate <= 100) ? '' : 'DoliFiscSetupErrorRate';
		}
		if ($name === 'DOLIFISC_JOURNAL' || isset(self::ACCOUNTS[$name])) {
			return preg_match('/^[A-Za-z0-9_\-]{0,32}$/D', $value) ? '' : 'DoliFiscSetupErrorFormat';
		}
		if (isset(self::LENGTHS[$name]) && mb_strlen($value, 'UTF-8') > self::LENGTHS[$name]) {
			return 'DoliFiscSetupErrorLength';
		}
		if ($value !== '' && isset(self::FORMATS[$name]) && !preg_match(self::FORMATS[$name], $value)) {
			return 'DoliFiscSetupErrorFormat';
		}
		return '';
	}

	/**
	 * @param string $value Comma separated list
	 * @return string[]
	 */
	public static function prefixes($value)
	{
		return array_values(array_filter(array_map('trim', explode(',', (string) $value)), static function ($prefix) {
			return $prefix !== '';
		}));
	}

	/**
	 * Mapping rules entered in the setup: invalid ones are dropped.
	 *
	 * @return array<int,array{direction:string,type:string,value:string,target:string}>
	 */
	public static function rules()
	{
		$rules = array();
		$decoded = json_decode(getDolGlobalString('DOLIFISC_MAPPING_RULES'), true);
		foreach (is_array($decoded) ? $decoded : array() as $rule) {
			if (!is_array($rule) || !isset($rule['direction'], $rule['type'], $rule['value'], $rule['target'])) {
				continue;
			}
			if (self::isValidRule($rule['direction'], $rule['type'], (string) $rule['value'], $rule['target'])) {
				$rules[] = array('direction' => $rule['direction'], 'type' => $rule['type'], 'value' => (string) $rule['value'], 'target' => $rule['target']);
			}
		}
		return $rules;
	}

	/**
	 * @param string $direction 'sale' or 'purchase'
	 * @param string $type      'account' or 'vatcode'
	 * @param string $value     Account prefix or VAT code
	 * @param string $target    Category
	 * @return bool
	 */
	public static function isValidRule($direction, $type, $value, $target)
	{
		if (!in_array($direction, array('sale', 'purchase'), true) || !in_array($type, array('account', 'vatcode'), true)) {
			return false;
		}
		if (!preg_match('/^[A-Za-z0-9_\-]{1,32}$/', $value)) {
			return false;
		}
		$targets = $direction === 'sale' ? DoliFiscClassifier::saleRuleTargets() : DoliFiscClassifier::purchaseRuleTargets();
		return in_array($target, $targets, true);
	}

	/**
	 * Company context used by the collector and the classifier.
	 *
	 * @return array<string,mixed>
	 */
	public static function context()
	{
		global $mysoc;

		$territory = DoliFiscClassifier::territory($mysoc->country_code ? $mysoc->country_code : 'FR', (string) $mysoc->zip, true);
		if ($territory === 'unknown' || $territory === 'eu' || $territory === 'world') {
			$territory = 'metro';
		}
		$rate = (float) price2num(getDolGlobalString('DOLIFISC_RC_DEFAULT_RATE', '20'));

		return array(
			'company_territory' => $territory,
			'modes' => array(
				'sale_goods' => getDolGlobalString('TAX_MODE_SELL_PRODUCT', 'invoice'),
				'sale_service' => getDolGlobalString('TAX_MODE_SELL_SERVICE', 'payment'),
				'buy_goods' => getDolGlobalString('TAX_MODE_BUY_PRODUCT', 'invoice'),
				'buy_service' => getDolGlobalString('TAX_MODE_BUY_SERVICE', 'payment')
			),
			'immo_prefixes' => self::prefixes(getDolGlobalString('DOLIFISC_IMMO_ACCOUNT_PREFIXES', '2')),
			'asset_sale_prefixes' => self::prefixes(getDolGlobalString('DOLIFISC_ASSET_SALE_ACCOUNT_PREFIXES', '775')),
			'rc_default_rate' => $rate > 0 ? $rate : 20.0,
			'rules' => self::rules()
		);
	}

	/**
	 * @return string VAT regime: 'normal', 'simplified' or 'agricultural'
	 */
	public static function regime()
	{
		$regime = getDolGlobalString('DOLIFISC_REGIME', 'normal');
		return in_array($regime, array('normal', 'simplified', 'agricultural'), true) ? $regime : 'normal';
	}

	/**
	 * @return int First month of the fiscal year of the company (setup of Dolibarr)
	 */
	public static function fiscalMonth()
	{
		return max(1, min(12, getDolGlobalInt('SOCIETE_FISCAL_MONTH_START', 1)));
	}
}
