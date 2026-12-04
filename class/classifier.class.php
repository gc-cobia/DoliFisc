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
 * VAT classification of one invoice (or expense report) line.
 *
 * Pure functions: no database, no Dolibarr object. The result uses categories that do not depend on a
 * given tax form; each form definition (class/forms/) maps them to its own lines.
 *
 * A "record" is an array with: direction ('sale'|'purchase'|'expense'), is_credit_note, is_deposit,
 * product_type (0 goods, 1 service), base (total excl. tax, signed), vat (signed), rate, vat_src_code,
 * npr, reverse_charge, partner_country (ISO code, '' if unknown), partner_zip, partner_eec,
 * partner_vat_intra, account (accounting account or ''), product_rate.
 *
 * A "context" is an array with: company_territory, modes (sale_goods, sale_service, buy_goods,
 * buy_service: 'invoice'|'payment'), immo_prefixes, asset_sale_prefixes, rc_default_rate, rules.
 */
class DoliFiscClassifier
{
	// Sales bases
	const SALE_TAXED = 'sale_taxed';
	const SALE_TAXED_OTHER = 'sale_taxed_other';
	const SALE_EXPORT = 'sale_export';
	const SALE_EXEMPT = 'sale_exempt';
	const SALE_DISTANCE_EU = 'sale_distance_eu';
	const SALE_INTRACOM = 'sale_intracom';
	const SALE_ENERGY_ABROAD = 'sale_energy_abroad';
	const SALE_NON_ESTABLISHED = 'sale_non_established';
	// Purchase bases
	const ACQ_UNTAXED = 'acq_untaxed';
	const PURCHASE_FRANCHISE = 'purchase_franchise';
	const RC_DOMESTIC = 'rc_domestic';
	const RC_SERVICES = 'rc_services';
	const RC_IMPORT = 'rc_import';
	const RC_ENERGY = 'rc_energy';
	const RC_NON_ESTABLISHED = 'rc_non_established';
	const RC_INTRACOM = 'rc_intracom';
	// Corrections
	const REGUL_SALE_TAXED = 'regul_sale_taxed';
	const REGUL_SALE_UNTAXED = 'regul_sale_untaxed';
	// Taxes
	const TAX_COLLECTED = 'tax_collected';
	const TAX_CREDIT_NOTE_SALE = 'tax_creditnote_sale';
	const TAX_CREDIT_NOTE_RC = 'tax_creditnote_rc'; // Self-assessed VAT cancelled by a supplier credit note
	const TAX_INTRACOM_PART = 'tax_intracom_part';
	const TAX_MONACO_PART = 'tax_monaco_part';
	const DEDUCT_ASSET = 'deduct_asset';
	const DEDUCT_OTHER = 'deduct_other';
	const DEDUCT_IMPORT_PART = 'deduct_import_part';
	const DEDUCT_REVERSAL = 'deduct_reversal';

	// Targets of the user mapping rules which are not categories
	const TARGET_IGNORE = 'ignore';
	const TARGET_NO_DEDUCTION = 'no_deduction';

	const LEVEL_ERROR = 'error'; // The amount is NOT in the declaration
	const LEVEL_WARNING = 'warning'; // The amount is in the declaration, to be checked
	const LEVEL_INFO = 'info';

	/** @return string[] Categories a mapping rule may force for a sale */
	public static function saleRuleTargets(): array
	{
		return array(
			self::SALE_TAXED, self::SALE_TAXED_OTHER, self::SALE_EXPORT, self::SALE_EXEMPT, self::SALE_DISTANCE_EU,
			self::SALE_INTRACOM, self::SALE_ENERGY_ABROAD, self::SALE_NON_ESTABLISHED, self::TARGET_IGNORE
		);
	}

	/** @return string[] Categories a mapping rule may force for a purchase or an expense report */
	public static function purchaseRuleTargets(): array
	{
		return array(
			self::DEDUCT_ASSET, self::DEDUCT_OTHER, self::TARGET_NO_DEDUCTION, self::RC_DOMESTIC, self::RC_SERVICES,
			self::RC_IMPORT, self::RC_INTRACOM, self::RC_ENERGY, self::RC_NON_ESTABLISHED, self::ACQ_UNTAXED,
			self::PURCHASE_FRANCHISE, self::TARGET_IGNORE
		);
	}

	/**
	 * Tax territory of a partner or of the company.
	 *
	 * @param string $country ISO country code
	 * @param string $zip     Zip code
	 * @param bool   $eec     True if the country is in the European Union (llx_c_country.eec)
	 * @return string metro|corsica|monaco|gp|mq|re|gf|yt|com|eu|world|unknown
	 */
	public static function territory(string $country, string $zip, bool $eec): string
	{
		$country = strtoupper(trim($country));
		$zip = str_replace(' ', '', $zip);
		$overseas = array('GP' => 'gp', 'MQ' => 'mq', 'RE' => 're', 'GF' => 'gf', 'YT' => 'yt', 'PM' => 'com', 'BL' => 'com', 'MF' => 'com', 'NC' => 'com', 'PF' => 'com', 'WF' => 'com', 'TF' => 'com');
		if ($country === '') {
			return 'unknown';
		}
		if (isset($overseas[$country])) {
			return $overseas[$country];
		}
		if ($country === 'MC') {
			return 'monaco';
		}
		if ($country === 'FR') {
			$byZip = array('971' => 'gp', '972' => 'mq', '973' => 'gf', '974' => 're', '976' => 'yt', '975' => 'com', '977' => 'com', '978' => 'com', '986' => 'com', '987' => 'com', '988' => 'com');
			$prefix = substr($zip, 0, 3);
			if (strlen($zip) === 5 && isset($byZip[$prefix])) {
				return $byZip[$prefix];
			}
			if (strlen($zip) === 5 && substr($zip, 0, 3) === '980') {
				return 'monaco';
			}
			if (strlen($zip) === 5 && substr($zip, 0, 2) === '20') {
				return 'corsica';
			}
			return 'metro';
		}
		return $eec ? 'eu' : 'world';
	}

	/**
	 * Is a supply to or from this territory a domestic one for the company?
	 *
	 * @param string $partner Partner territory
	 * @param string $company Company territory
	 * @return bool
	 */
	public static function isDomestic(string $partner, string $company): bool
	{
		$mainland = array('metro', 'corsica', 'monaco');
		if (in_array($company, $mainland, true)) {
			return in_array($partner, $mainland, true);
		}
		if ($partner === $company) {
			return true;
		}
		// Guadeloupe and Martinique form a single territory
		return in_array($company, array('gp', 'mq'), true) && in_array($partner, array('gp', 'mq'), true);
	}

	/**
	 * Basis of chargeability of a line: invoice date ('invoice'), payments ('payment') or, for an
	 * intra-community acquisition, invoice date capped by the 15th of the month following the delivery
	 * ('intracom').
	 *
	 * @param array<string,mixed> $record  Line
	 * @param array<string,mixed> $context Company context
	 * @return string 'invoice', 'payment' or 'intracom'
	 */
	public static function exigibility(array $record, array $context): string
	{
		$isService = ((int) $record['product_type']) === 1;
		$side = $record['direction'] === 'sale' ? 'sale' : 'buy';
		$mode = $context['modes'][$side.($isService ? '_service' : '_goods')] ?? 'invoice';
		// A sale without French VAT (export, intra-community supply, service reverse charged abroad...) does
		// not wait for the payment: it is reported with its invoice
		if ($record['direction'] === 'sale' && abs((float) ($record['vat'] ?? 0)) < 0.005 && (float) ($record['rate'] ?? 0) <= 0) {
			return 'invoice';
		}
		if ($record['direction'] === 'expense') {
			$mode = $context['modes']['buy_service'] ?? 'payment';
		}

		if ($record['direction'] === 'purchase') {
			// Intra-community acquisitions, imports and services bought from abroad are chargeable on the
			// operation itself (CGI art. 269-2), never on the payment.
			$kind = self::reverseChargeKind($record, $context);
			if ($kind === self::RC_INTRACOM) {
				return 'intracom';
			}
			if ($kind !== '' && $kind !== self::RC_DOMESTIC) {
				return 'invoice';
			}
		}
		// Since 2023, the VAT on a deposit is chargeable when it is cashed in (services: unless the "debits" option is used)
		if (!empty($record['is_deposit']) && !($isService && $mode === 'invoice')) {
			return 'payment';
		}

		return $mode === 'payment' ? 'payment' : 'invoice';
	}

	/**
	 * Does the buyer owe the VAT of this purchase line, and as which operation?
	 *
	 * @param array<string,mixed> $record  Purchase line
	 * @param array<string,mixed> $context Company context
	 * @return string Reverse charge category, or '' if the line is not reverse charged
	 */
	public static function reverseChargeKind(array $record, array $context): string
	{
		if ($record['direction'] !== 'purchase') {
			return '';
		}
		$rule = self::matchRule($record, $context);
		if ($rule !== null) {
			if (in_array($rule, array(self::RC_DOMESTIC, self::RC_SERVICES, self::RC_IMPORT, self::RC_INTRACOM, self::RC_ENERGY, self::RC_NON_ESTABLISHED), true)) {
				return $rule;
			}
			if (in_array($rule, array(self::TARGET_IGNORE, self::ACQ_UNTAXED, self::PURCHASE_FRANCHISE), true)) {
				return '';
			}
		}

		$company = (string) $context['company_territory'];
		$partner = self::territory((string) $record['partner_country'], (string) $record['partner_zip'], !empty($record['partner_eec']));
		$flagged = !empty($record['reverse_charge']);
		if ($partner === 'unknown') {
			return '';
		}
		if (self::isDomestic($partner, $company)) {
			// A domestic invoice that charges VAT is not reverse charged, whatever its flag
			return $flagged && abs((float) $record['vat']) < 0.005 ? self::RC_DOMESTIC : '';
		}
		if (!$flagged && (abs((float) $record['vat']) >= 0.005 || (float) $record['rate'] > 0)) {
			return ''; // VAT charged by the supplier
		}
		$isService = ((int) $record['product_type']) === 1;
		$mainland = in_array($company, array('metro', 'corsica', 'monaco'), true);
		if ($partner === 'eu') {
			if ($isService) {
				return self::RC_SERVICES;
			}
			return $mainland ? self::RC_INTRACOM : self::RC_IMPORT;
		}
		if ($partner === 'world') {
			return $isService ? self::RC_SERVICES : self::RC_IMPORT;
		}
		// Overseas departments and collectivities: goods are imports, services are not decided automatically
		if (!$isService) {
			return self::RC_IMPORT;
		}
		return $flagged ? self::RC_SERVICES : '';
	}

	/**
	 * Classify one line. Amounts are returned for the whole line: the caller applies the chargeability factor.
	 *
	 * @param array<string,mixed> $record  Line
	 * @param array<string,mixed> $context Company context
	 * @return array{allocations:array<int,array{category:string,base:float,vat:float,rate:float,import:bool,origin:string}>,anomalies:array<int,array{level:string,code:string}>}
	 */
	public static function classify(array $record, array $context): array
	{
		if ($record['direction'] === 'sale') {
			return self::classifySale($record, $context);
		}
		return self::classifyPurchase($record, $context);
	}

	/**
	 * First user mapping rule matching the line.
	 *
	 * @param array<string,mixed> $record  Line
	 * @param array<string,mixed> $context Company context
	 * @return string|null Target of the rule
	 */
	public static function matchRule(array $record, array $context): ?string
	{
		$direction = $record['direction'] === 'sale' ? 'sale' : 'purchase';
		foreach (($context['rules'] ?? array()) as $rule) {
			if ($rule['direction'] !== $direction || (string) $rule['value'] === '') {
				continue;
			}
			if ($rule['type'] === 'account' && (string) $record['account'] !== '' && strpos((string) $record['account'], (string) $rule['value']) === 0) {
				return (string) $rule['target'];
			}
			if ($rule['type'] === 'vatcode' && strcasecmp((string) $record['vat_src_code'], (string) $rule['value']) === 0) {
				return (string) $rule['target'];
			}
		}
		return null;
	}

	/**
	 * @param float $rate VAT rate
	 * @return bool True for a rate that exists, or has existed, in French law
	 */
	public static function isFrenchRate(float $rate): bool
	{
		foreach (array(20, 10, 5.5, 2.1, 8.5, 1.75, 1.05, 0.9, 13, 19.6, 7, 20.6, 18.6) as $known) {
			if (abs($rate - $known) < 0.001) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Flagged as reverse charged, but the domestic supplier charged VAT.
	 *
	 * @param array<string,mixed> $record  Purchase line
	 * @param array<string,mixed> $context Company context
	 * @return bool
	 */
	public static function isDomesticReverseChargeWithVat(array $record, array $context): bool
	{
		if ($record['direction'] !== 'purchase' || empty($record['reverse_charge']) || abs((float) $record['vat']) < 0.005) {
			return false;
		}
		$partner = self::territory((string) $record['partner_country'], (string) $record['partner_zip'], !empty($record['partner_eec']));
		return $partner !== 'unknown' && self::isDomestic($partner, (string) $context['company_territory']);
	}

	/**
	 * @param string   $account  Accounting account
	 * @param string[] $prefixes Prefixes
	 * @return bool
	 */
	private static function accountStartsWith(string $account, array $prefixes): bool
	{
		foreach ($prefixes as $prefix) {
			if ($prefix !== '' && $account !== '' && strpos($account, (string) $prefix) === 0) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $category Category
	 * @param float  $base     Base excluding tax
	 * @param float  $vat      VAT
	 * @param float  $rate     Rate
	 * @param bool   $import   True for an import
	 * @param string $origin   For collected VAT: category of the operation that bears it
	 * @return array{category:string,base:float,vat:float,rate:float,import:bool,origin:string}
	 */
	private static function allocation(string $category, float $base, float $vat, float $rate = 0.0, bool $import = false, string $origin = ''): array
	{
		return array('category' => $category, 'base' => $base, 'vat' => $vat, 'rate' => $rate, 'import' => $import, 'origin' => $origin);
	}

	/**
	 * @param array<string,mixed> $record  Line
	 * @param array<string,mixed> $context Company context
	 * @return array{allocations:array<int,array{category:string,base:float,vat:float,rate:float,import:bool,origin:string}>,anomalies:array<int,array{level:string,code:string}>}
	 */
	private static function classifySale(array $record, array $context): array
	{
		$allocations = array();
		$anomalies = array();

		$base = (float) $record['base'];
		$vat = (float) $record['vat'];
		$rate = (float) $record['rate'];
		$isService = ((int) $record['product_type']) === 1;
		$company = (string) $context['company_territory'];
		$partner = self::territory((string) $record['partner_country'], (string) $record['partner_zip'], !empty($record['partner_eec']));
		$taxed = $rate > 0 || abs($vat) >= 0.005;
		$npr = !empty($record['npr']);

		$rule = self::matchRule($record, $context);
		if ($rule === self::TARGET_IGNORE) {
			return array('allocations' => array(), 'anomalies' => array());
		}

		$category = '';
		if ($npr) {
			// VAT "non perçue récupérable": nothing is collected by the seller
			$category = self::SALE_EXEMPT;
			$taxed = false;
			$anomalies[] = array('level' => self::LEVEL_WARNING, 'code' => 'NprSale');
		} elseif ($rule !== null) {
			$category = $rule;
			if ($taxed && $category !== self::SALE_TAXED && $category !== self::SALE_TAXED_OTHER) {
				$anomalies[] = array('level' => self::LEVEL_WARNING, 'code' => 'VatOnUntaxedTarget');
			}
		} elseif ($taxed && $partner === 'eu' && trim((string) $record['partner_vat_intra']) === '' && $rate > 0 && !self::isFrenchRate($rate)) {
			// Foreign VAT charged to a private individual of another member state (one stop shop)
			$category = self::SALE_DISTANCE_EU;
			$taxed = false;
			$anomalies[] = array('level' => self::LEVEL_WARNING, 'code' => 'DistanceSaleForeignRate');
		} elseif ($taxed) {
			$category = self::accountStartsWith((string) $record['account'], $context['asset_sale_prefixes']) ? self::SALE_TAXED_OTHER : self::SALE_TAXED;
			if ($partner === 'unknown') {
				$anomalies[] = array('level' => self::LEVEL_WARNING, 'code' => 'NoCountryTaxedSale');
			}
		} elseif ($partner === 'unknown') {
			return array('allocations' => array(), 'anomalies' => array(array('level' => self::LEVEL_ERROR, 'code' => 'NoCountryUntaxedSale')));
		} elseif (self::isDomestic($partner, $company)) {
			$category = self::SALE_EXEMPT;
		} elseif ($partner === 'eu' && in_array($company, array('metro', 'corsica', 'monaco'), true)) {
			$vatNumber = strtoupper(str_replace(' ', '', (string) $record['partner_vat_intra']));
			if ($vatNumber === '' || strpos($vatNumber, 'FR') === 0) {
				$category = self::SALE_EXEMPT;
				$anomalies[] = array('level' => self::LEVEL_WARNING, 'code' => 'EuCustomerNoVatNumber');
			} else {
				$category = $isService ? self::SALE_EXEMPT : self::SALE_INTRACOM;
			}
		} else {
			// Outside the VAT territory of the company
			$category = $isService ? self::SALE_EXEMPT : self::SALE_EXPORT;
		}

		$collects = $taxed;
		$taxedCategory = ($category === self::SALE_TAXED || $category === self::SALE_TAXED_OTHER);

		if (!empty($record['is_credit_note'])) {
			// Corrections have their own lines: the notice forbids reducing the other lines of frame A
			if ($taxedCategory || $collects) {
				$allocations[] = self::allocation(self::REGUL_SALE_TAXED, -$base, 0.0, $rate);
			} else {
				$allocations[] = self::allocation(self::REGUL_SALE_UNTAXED, -$base, 0.0, $rate);
			}
			if ($collects && abs($vat) >= 0.000001) {
				$allocations[] = self::allocation(self::TAX_CREDIT_NOTE_SALE, 0.0, -$vat, $rate);
			}
			return array('allocations' => $allocations, 'anomalies' => $anomalies);
		}

		$allocations[] = self::allocation($category, $base, 0.0, $rate);
		if ($collects) {
			$allocations[] = self::allocation(self::TAX_COLLECTED, $base, $vat, $rate, false, $category);
			if ($partner === 'monaco' && $company !== 'monaco') {
				$allocations[] = self::allocation(self::TAX_MONACO_PART, 0.0, $vat, $rate);
			}
		}

		return array('allocations' => $allocations, 'anomalies' => $anomalies);
	}

	/**
	 * @param array<string,mixed> $record  Line of a supplier invoice or of an expense report
	 * @param array<string,mixed> $context Company context
	 * @return array{allocations:array<int,array{category:string,base:float,vat:float,rate:float,import:bool,origin:string}>,anomalies:array<int,array{level:string,code:string}>}
	 */
	private static function classifyPurchase(array $record, array $context): array
	{
		$allocations = array();
		$anomalies = array();

		$base = (float) $record['base'];
		$vat = (float) $record['vat'];
		$rate = (float) $record['rate'];
		$isExpense = $record['direction'] === 'expense';
		$company = (string) $context['company_territory'];
		$partner = self::territory((string) $record['partner_country'], (string) $record['partner_zip'], !empty($record['partner_eec']));
		$hasVat = abs($vat) >= 0.005;

		$rule = self::matchRule($record, $context);
		if ($rule === self::TARGET_IGNORE) {
			return array('allocations' => array(), 'anomalies' => array());
		}
		if ($rule === self::ACQ_UNTAXED || $rule === self::PURCHASE_FRANCHISE) {
			$allocations[] = self::allocation($rule, $base, 0.0, $rate);
			return array('allocations' => $allocations, 'anomalies' => $anomalies);
		}

		$deductCategory = self::accountStartsWith((string) $record['account'], $context['immo_prefixes']) ? self::DEDUCT_ASSET : self::DEDUCT_OTHER;
		if ($rule === self::DEDUCT_ASSET || $rule === self::DEDUCT_OTHER) {
			$deductCategory = $rule;
		}
		$noDeduction = $rule === self::TARGET_NO_DEDUCTION;

		$kind = self::reverseChargeKind($record, $context);
		if ($kind !== '') {
			$rcRate = $rate;
			if ($rcRate <= 0) {
				$rcRate = (float) $record['product_rate'];
			}
			if ($rcRate <= 0) {
				$rcRate = (float) $context['rc_default_rate'];
			}
			$self = $base * $rcRate / 100;
			$import = $kind === self::RC_IMPORT;

			if ($partner === 'eu' && trim((string) $record['partner_vat_intra']) === '') {
				$anomalies[] = array('level' => self::LEVEL_WARNING, 'code' => 'EuSupplierNoVatNumber');
			}
			if (!empty($record['is_credit_note'])) {
				// Frame A has no line for a correction of a purchase (B5 is for credit notes to customers):
				// only the VAT is cancelled, on the lines of the adjustments, and the base is signalled
				$anomalies[] = array('level' => self::LEVEL_WARNING, 'code' => 'RcCreditNote');
				$allocations[] = self::allocation(self::TAX_CREDIT_NOTE_RC, 0.0, -$self, $rcRate, $import);
				if (!$noDeduction) {
					$allocations[] = self::allocation(self::DEDUCT_REVERSAL, -$base, -$self, $rcRate, $import);
				}
				return array('allocations' => $allocations, 'anomalies' => $anomalies);
			}
			$allocations[] = self::allocation($kind, $base, 0.0, $rcRate, $import);
			$allocations[] = self::allocation(self::TAX_COLLECTED, $base, $self, $rcRate, $import, $kind);
			if ($kind === self::RC_INTRACOM) {
				$allocations[] = self::allocation(self::TAX_INTRACOM_PART, 0.0, $self, $rcRate);
			}
			if (!$noDeduction) {
				$allocations[] = self::allocation($deductCategory, $base, $self, $rcRate, $import);
				if ($import) {
					$allocations[] = self::allocation(self::DEDUCT_IMPORT_PART, 0.0, $self, $rcRate, true);
				}
			}
			return array('allocations' => $allocations, 'anomalies' => $anomalies);
		}

		if (!$hasVat) {
			if (!$isExpense && $partner === 'unknown') {
				$anomalies[] = array('level' => self::LEVEL_ERROR, 'code' => 'NoCountryUntaxedPurchase');
			} elseif (!$isExpense && !self::isDomestic($partner, $company)) {
				$anomalies[] = array('level' => self::LEVEL_ERROR, 'code' => 'OverseasServiceNoVat');
			}
			return array('allocations' => array(), 'anomalies' => $anomalies);
		}

		// VAT charged by the supplier
		if (!$isExpense && ($partner === 'eu' || $partner === 'world')) {
			$vatNumber = strtoupper(str_replace(' ', '', (string) $record['partner_vat_intra']));
			if (strpos($vatNumber, 'FR') !== 0 && $rule === null) {
				return array('allocations' => array(), 'anomalies' => array(array('level' => self::LEVEL_ERROR, 'code' => 'ForeignVatNotDeductible')));
			}
		}
		if (!$isExpense && $partner === 'unknown') {
			$anomalies[] = array('level' => self::LEVEL_WARNING, 'code' => 'NoCountryTaxedPurchase');
		}
		if (self::isDomesticReverseChargeWithVat($record, $context)) {
			$anomalies[] = array('level' => self::LEVEL_WARNING, 'code' => 'ReverseChargeWithVat');
		}
		if ($noDeduction) {
			return array('allocations' => array(), 'anomalies' => $anomalies);
		}
		if (!empty($record['is_credit_note'])) {
			$allocations[] = self::allocation(self::DEDUCT_REVERSAL, -$base, -$vat, $rate);
		} else {
			$allocations[] = self::allocation($deductCategory, $base, $vat, $rate);
		}

		return array('allocations' => $allocations, 'anomalies' => $anomalies);
	}
}
