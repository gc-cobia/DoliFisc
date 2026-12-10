<?php
/*
 * Copyright (C) 2026 DoliFisc
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Informative comparison between a declaration and the VAT accounts of the double entry bookkeeping.
 */
class DoliFiscConsistency
{
	/**
	 * @param DoliDB              $db          Database handler
	 * @param DoliFiscDeclaration $declaration Declaration
	 * @return array{collected:array{declaration:float,books:float},deductible:array{declaration:float,books:float}}|null
	 *         Null if the form has no comparison, or if no invoice movement is on the VAT accounts for the period
	 */
	public static function check($db, $declaration)
	{
		// Only the returns built from the invoices can be compared with the books
		$amounts = $declaration->getForm()->consistency($declaration->computed['values'] ?? array(), $declaration->computed['computed'] ?? array());
		if ($amounts === null) {
			return null;
		}

		// Only the entries coming from the documents: the settlement of the previous return must not be counted
		$sql = "SELECT numero_compte as account, SUM(debit) as debit, SUM(credit) as credit";
		$sql .= " FROM ".$db->prefix()."accounting_bookkeeping";
		$sql .= " WHERE entity = ".((int) $declaration->entity);
		$sql .= " AND doc_date >= '".$db->escape($declaration->period_start)."' AND doc_date <= '".$db->escape($declaration->period_end)."'";
		$sql .= " AND doc_type IN ('customer_invoice', 'supplier_invoice', 'expense_report')";
		$sql .= " AND (numero_compte LIKE '4452%' OR numero_compte LIKE '4456%' OR numero_compte LIKE '4457%')";
		$sql .= " GROUP BY numero_compte";
		$resql = $db->query($sql);
		if (!$resql) {
			dol_syslog(__METHOD__.': unable to read the accounting entries', LOG_ERR);
			return null;
		}
		$collected = 0.0;
		$deductible = 0.0;
		$found = false;
		while ($obj = $db->fetch_object($resql)) {
			$account = (string) $obj->account;
			if (strpos($account, '44567') === 0) {
				continue; // Credit carried forward, not a deduction of the period
			}
			$found = true;
			if (strpos($account, '4456') === 0) {
				$deductible += (float) $obj->debit - (float) $obj->credit;
			} else {
				$collected += (float) $obj->credit - (float) $obj->debit;
			}
		}
		$db->free($resql);
		if (!$found) {
			return null;
		}

		return array(
			'collected' => array('declaration' => $amounts['collected'], 'books' => $collected),
			'deductible' => array('declaration' => $amounts['deductible'], 'books' => $deductible)
		);
	}
}
