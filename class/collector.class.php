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
require_once __DIR__.'/exigibility.class.php';

/**
 * Reads from the database the lines of customer invoices, supplier invoices and expense reports that may
 * carry VAT inside a period, with the share of each document chargeable in this period.
 *
 * Dolibarr's tax_by_rate() is deliberately not used: on a cash basis it counts the whole VAT of a line in
 * every period holding a payment.
 */
class DoliFiscCollector
{
	/** @var DoliDB */
	private $db;
	/** @var array<string,mixed> Company context (see DoliFiscClassifier) */
	private $context;

	/** @var array<int,array<string,mixed>> Collected lines */
	private $records = array();
	/** @var array<int,array<string,mixed>> Anomalies found while reading */
	private $anomalies = array();

	/**
	 * @param DoliDB              $db      Database handler
	 * @param array<string,mixed> $context Company context
	 */
	public function __construct($db, array $context)
	{
		$this->db = $db;
		$this->context = $context;
	}

	/**
	 * @param string $start Period start (Y-m-d)
	 * @param string $end   Period end (Y-m-d)
	 * @return array{records:array<int,array<string,mixed>>,anomalies:array<int,array<string,mixed>>}
	 * @throws RuntimeException On a database error
	 */
	public function collect($start, $end)
	{
		$this->records = array();
		$this->anomalies = array();

		if (isModEnabled('invoice')) {
			$this->collectInvoices('sale', $start, $end);
		}
		if (isModEnabled('supplier_invoice') || isModEnabled('fournisseur')) {
			$this->collectInvoices('purchase', $start, $end);
		}
		if (isModEnabled('expensereport')) {
			$this->collectExpenseReports($start, $end);
		}

		return array('records' => $this->records, 'anomalies' => $this->anomalies);
	}

	/**
	 * @param string $sql Query
	 * @return array<int,stdClass>
	 * @throws RuntimeException On a database error
	 */
	private function rows($sql)
	{
		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RuntimeException($this->db->lasterror());
		}
		$rows = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$rows[] = $obj;
		}
		$this->db->free($resql);
		return $rows;
	}

	/**
	 * @param string $level  Level
	 * @param string $code   Code
	 * @param string $type   Source type
	 * @param int    $id     Source id
	 * @param string $ref    Source reference
	 * @param float  $base   Base
	 * @param float  $vat    VAT
	 * @return void
	 */
	private function anomaly($level, $code, $type, $id, $ref, $base = 0.0, $vat = 0.0)
	{
		$this->anomalies[] = array('level' => $level, 'code' => $code, 'source_type' => $type, 'source_id' => (int) $id, 'source_ref' => (string) $ref, 'base' => round((float) $base, 2), 'vat' => round((float) $vat, 2));
	}

	/**
	 * A line with a service period is a service, whatever its type.
	 *
	 * @param object $line Invoice line
	 * @return bool
	 */
	private static function isService($line)
	{
		return (int) $line->product_type === 1 || $line->date_start !== null || $line->date_end !== null;
	}

	/**
	 * Sign to apply to the amounts of a document. Depending on the setup of Dolibarr, the lines of a credit
	 * note are stored negative (default) or with the sign typed by the user: a credit note whose total is
	 * positive is reversed as a whole, so that lines of opposite signs keep their relative sign.
	 *
	 * @param int   $type     Invoice type (2: credit note)
	 * @param float $totalHt  Total excluding tax of the document
	 * @param float $totalTtc Total including tax of the document
	 * @return int 1 or -1
	 */
	public static function documentSign($type, $totalHt, $totalTtc)
	{
		if ((int) $type !== 2) {
			return 1;
		}
		$total = abs((float) $totalHt) >= 0.005 ? (float) $totalHt : (float) $totalTtc;
		return $total > 0 ? -1 : 1;
	}

	/**
	 * Date of chargeability of an intra-community acquisition: the invoice date, at the latest the 15th of
	 * the month following the delivery (when the delivery date, "point of tax", is known).
	 *
	 * @param string $invoiceDate Invoice date (Y-m-d)
	 * @param string $taxPoint    Delivery date (Y-m-d) or ''
	 * @return string Date (Y-m-d)
	 */
	public static function intracomDate($invoiceDate, $taxPoint)
	{
		if ($taxPoint === '') {
			return $invoiceDate;
		}
		$latest = date('Y-m-15', (int) strtotime(substr($taxPoint, 0, 7).'-01 +1 month'));
		return min($invoiceDate, $latest);
	}

	/**
	 * @param string $direction 'sale' or 'purchase'
	 * @param string $start     Period start
	 * @param string $end       Period end
	 * @return void
	 */
	private function collectInvoices($direction, $start, $end)
	{
		$sale = $direction === 'sale';
		$p = $this->db->prefix();
		$sourceType = $sale ? 'facture' : 'facture_fourn';
		$invoiceTable = $p.($sale ? 'facture' : 'facture_fourn');
		$lineTable = $p.($sale ? 'facturedet' : 'facture_fourn_det');
		$lineParent = $sale ? 'fk_facture' : 'fk_facture_fourn';
		$payTable = $p.($sale ? 'paiement' : 'paiementfourn');
		$linkTable = $p.($sale ? 'paiement_facture' : 'paiementfourn_facturefourn');
		$linkPayment = $sale ? 'fk_paiement' : 'fk_paiementfourn';
		$linkInvoice = $sale ? 'fk_facture' : 'fk_facturefourn';
		$vatColumn = $sale ? 'total_tva' : 'tva';
		$settleInvoice = $sale ? 'fk_facture' : 'fk_invoice_supplier';
		$settleLine = $sale ? 'fk_facture_line' : 'fk_invoice_supplier_line';
		$settleSource = $sale ? 'fk_facture_source' : 'fk_invoice_supplier_source';
		$productAccount = $sale ? 'accountancy_code_sell' : 'accountancy_code_buy';
		$entity = $this->db->sanitize(getEntity($sale ? 'invoice' : 'supplier_invoice', 0));
		$depositsArePayments = getDolGlobalString($sale ? 'FACTURE_DEPOSITS_ARE_JUST_PAYMENTS' : 'FACTURE_SUPPLIER_DEPOSITS_ARE_JUST_PAYMENTS');

		$situations = $sale && getDolGlobalInt('INVOICE_USE_SITUATION') == 1;
		if ($situations) {
			require_once DOL_DOCUMENT_ROOT.'/core/lib/tax.lib.php';
			require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
		}

		$s = "'".$this->db->escape($start)."'";
		$e = "'".$this->db->escape($end)."'";
		$sTime = "'".$this->db->escape($start)." 00:00:00'";
		$eTime = "'".$this->db->escape($end)." 23:59:59'";

		// Drafts of the period are not counted: say it
		$rows = $this->rows("SELECT COUNT(f.rowid) as nb FROM ".$invoiceTable." as f WHERE f.entity IN (".$entity.") AND f.fk_statut = 0 AND f.datef >= ".$s." AND f.datef <= ".$e);
		if (!empty($rows[0]->nb)) {
			$this->anomaly(DoliFiscClassifier::LEVEL_INFO, $sale ? 'DraftInvoices' : 'DraftSupplierInvoices', '', 0, (string) $rows[0]->nb);
		}

		// Candidates: dated in the period, or paid in the period, or settled by a credit note of the period
		$sql = "SELECT f.rowid FROM ".$invoiceTable." as f";
		$sql .= " WHERE f.entity IN (".$entity.") AND f.fk_statut IN (1, 2, 3) AND f.type IN (0, 1, 2, 3, 5)";
		$sql .= " AND ((f.datef >= ".$s." AND f.datef <= ".$e.")";
		$sql .= " OR EXISTS (SELECT 1 FROM ".$linkTable." as l INNER JOIN ".$payTable." as pa ON pa.rowid = l.".$linkPayment;
		$sql .= " WHERE l.".$linkInvoice." = f.rowid AND pa.datep >= ".$sTime." AND pa.datep <= ".$eTime.")";
		$sql .= " OR EXISTS (SELECT 1 FROM ".$p."societe_remise_except as re INNER JOIN ".$invoiceTable." as src ON src.rowid = re.".$settleSource;
		$sql .= " WHERE re.".$settleInvoice." = f.rowid AND src.datef >= ".$s." AND src.datef <= ".$e.")";
		if (!$sale) {
			// Intra-community acquisitions delivered during the period or the month before, invoiced later
			$since = "'".$this->db->escape(date('Y-m-01', (int) strtotime(substr($start, 0, 7).'-01 -1 month')))."'";
			$sql .= " OR (f.date_pointoftax >= ".$since." AND f.date_pointoftax <= ".$e.")";
		}
		$sql .= ")";
		$sql .= " ORDER BY f.datef, f.rowid";

		$ids = array();
		foreach ($this->rows($sql) as $obj) {
			$ids[] = (int) $obj->rowid;
		}

		foreach (array_chunk($ids, 500) as $chunk) {
			$in = implode(',', $chunk);

			$sql = "SELECT f.rowid, f.ref, f.type, f.datef, f.fk_statut, f.close_code, f.total_ht, f.total_ttc, f.total_tva, f.fk_facture_source,";
			$sql .= $sale ? " 0 as vat_reverse_charge, NULL as date_pointoftax," : " f.vat_reverse_charge, f.date_pointoftax, f.ref_supplier,";
			$sql .= " so.zip, so.tva_intra, c.code as country_code, c.eec, origin.datef as origin_date";
			$sql .= " FROM ".$invoiceTable." as f";
			$sql .= " INNER JOIN ".$p."societe as so ON so.rowid = f.fk_soc";
			$sql .= " LEFT JOIN ".$p."c_country as c ON c.rowid = so.fk_pays";
			$sql .= " LEFT JOIN ".$invoiceTable." as origin ON origin.rowid = f.fk_facture_source";
			$sql .= " WHERE f.rowid IN (".$in.") AND f.entity IN (".$entity.") ORDER BY f.datef, f.rowid";
			$invoices = array();
			foreach ($this->rows($sql) as $obj) {
				$invoices[(int) $obj->rowid] = $obj;
			}

			$events = array();
			$sql = "SELECT l.".$linkInvoice." as invoice, l.amount, pa.datep FROM ".$linkTable." as l";
			$sql .= " INNER JOIN ".$payTable." as pa ON pa.rowid = l.".$linkPayment;
			$sql .= " WHERE l.".$linkInvoice." IN (".$in.")";
			foreach ($this->rows($sql) as $obj) {
				$events[(int) $obj->invoice][] = array(substr((string) $obj->datep, 0, 10), (float) $obj->amount);
			}

			// Credits used as a payment of an invoice (not as a line of it)
			$deposits = array();
			$sql = "SELECT re.".$settleInvoice." as invoice, re.amount_ttc, re.description, src.type as source_type, src.datef as source_date";
			$sql .= " FROM ".$p."societe_remise_except as re";
			$sql .= " INNER JOIN ".$invoiceTable." as src ON src.rowid = re.".$settleSource;
			$sql .= " WHERE re.".$settleInvoice." IN (".$in.") AND re.".$settleLine." IS NULL";
			foreach ($this->rows($sql) as $obj) {
				$id = (int) $obj->invoice;
				if (!isset($invoices[$id])) {
					continue;
				}
				if ((int) $obj->source_type === 3 && $obj->description !== '(EXCESS RECEIVED)') {
					// A deposit was already taxed: it never counts as a payment of the final invoice
					$deposits[$id] = ($deposits[$id] ?? 0) + abs((float) $obj->amount_ttc);
				} else {
					$date = max(substr((string) $invoices[$id]->datef, 0, 10), substr((string) $obj->source_date, 0, 10));
					$events[$id][] = array($date, abs((float) $obj->amount_ttc));
				}
			}

			// Credit notes turned into a credit of the third party
			$converted = array();
			$sql = "SELECT re.".$settleSource." as invoice, SUM(re.amount_ttc) as amount FROM ".$p."societe_remise_except as re";
			$sql .= " WHERE re.".$settleSource." IN (".$in.") GROUP BY re.".$settleSource;
			foreach ($this->rows($sql) as $obj) {
				$converted[(int) $obj->invoice] = abs((float) $obj->amount);
			}

			$sql = "SELECT d.rowid, d.".$lineParent." as invoice, d.product_type, d.date_start, d.date_end, d.total_ht, d.".$vatColumn." as total_vat,";
			$sql .= " d.tva_tx, d.vat_src_code, d.info_bits, pr.tva_tx as product_rate, pr.".$productAccount." as product_account,";
			$sql .= " aa.account_number, re.description as discount_label, src.type as discount_source_type, d.fk_remise_except";
			$sql .= " FROM ".$lineTable." as d";
			$sql .= " LEFT JOIN ".$p."product as pr ON pr.rowid = d.fk_product";
			$sql .= " LEFT JOIN ".$p."accounting_account as aa ON aa.rowid = d.fk_code_ventilation";
			$sql .= " LEFT JOIN ".$p."societe_remise_except as re ON re.rowid = d.fk_remise_except";
			$sql .= " LEFT JOIN ".$invoiceTable." as src ON src.rowid = re.".$settleSource;
			$sql .= " WHERE d.".$lineParent." IN (".$in.") ORDER BY d.".$lineParent.", d.rowid";
			$lines = array();
			foreach ($this->rows($sql) as $obj) {
				$lines[(int) $obj->invoice][] = $obj;
			}

			foreach ($invoices as $id => $invoice) {
				$type = (int) $invoice->type;
				$abandoned = (int) $invoice->fk_statut === 3;
				// A replaced invoice is counted through its replacement
				if ($abandoned && $invoice->close_code === 'replaced') {
					continue;
				}
				if ($type === 3 && $depositsArePayments) {
					continue;
				}

				$date = substr((string) $invoice->datef, 0, 10);
				$inPeriod = $date >= $start && $date <= $end;
				$reverseCharge = !empty($invoice->vat_reverse_charge);
				$sign = self::documentSign($type, (float) $invoice->total_ht, (float) $invoice->total_ttc);
				$total = $sign * (float) $invoice->total_ttc;
				if ($reverseCharge && abs((float) $invoice->total_tva) >= 0.005) {
					// The reverse charged VAT is not paid to the supplier (a domestic invoice charging VAT is
					// not reverse charged)
					$partner = DoliFiscClassifier::territory((string) $invoice->country_code, (string) $invoice->zip, !empty($invoice->eec));
					if (!DoliFiscClassifier::isDomestic($partner, (string) $this->context['company_territory'])) {
						$total -= $sign * (float) $invoice->total_tva;
					}
				}

				$settlements = $events[$id] ?? array();
				if ($sign < 0) {
					foreach ($settlements as $index => $settlement) {
						$settlements[$index][1] = -$settlement[1];
					}
				}
				if ($type === 2 && isset($converted[$id])) {
					$settlements[] = array($date, ($total < 0 ? -1 : 1) * $converted[$id]);
				}
				$taxPoint = $invoice->date_pointoftax ? substr((string) $invoice->date_pointoftax, 0, 10) : '';

				$factorInvoice = DoliFiscExigibility::invoiceFactor($date, $start, $end, $total, $deposits[$id] ?? 0.0);
				$factorPayment = abs($total) < 0.005 ? $factorInvoice : DoliFiscExigibility::cashFactor($total, $settlements, $start, $end);
				$factorIntracom = DoliFiscExigibility::invoiceFactor(self::intracomDate($date, $taxPoint), $start, $end, $total, $deposits[$id] ?? 0.0);
				$ref = $sale ? (string) $invoice->ref : $invoice->ref.' ('.$invoice->ref_supplier.')';

				if ($abandoned) {
					$factorInvoice = 0.0;
					$factorIntracom = 0.0;
					if ($type === 2) {
						continue;
					}
					if ($inPeriod && abs((float) $invoice->total_tva) >= 0.005) {
						$this->anomaly(DoliFiscClassifier::LEVEL_WARNING, 'AbandonedInvoice', $sourceType, $id, $ref, $total - (float) $invoice->total_tva, (float) $invoice->total_tva);
					}
				}
				if ($type === 1 && $inPeriod && !empty($invoice->origin_date) && substr((string) $invoice->origin_date, 0, 10) < $start) {
					$this->anomaly(DoliFiscClassifier::LEVEL_WARNING, 'ReplacementOfEarlierInvoice', $sourceType, $id, $ref);
				}

				// Discount lines (deposit deduction...) are stored as goods: on an invoice of services only, they
				// must follow the chargeability of the services they reduce
				$ownLines = 0;
				$serviceLines = 0;
				foreach ($lines[$id] ?? array() as $line) {
					if ((int) $line->product_type <= 1 && empty($line->fk_remise_except)) {
						$ownLines++;
						$serviceLines += self::isService($line) ? 1 : 0;
					}
				}
				$servicesOnly = $ownLines > 0 && $ownLines === $serviceLines;

				$pendingCreditNote = false;
				foreach ($lines[$id] ?? array() as $line) {
					if ((int) $line->product_type > 1) {
						continue;
					}
					if (!empty($line->fk_remise_except) && $line->discount_source_type !== null) {
						$sourceTypeOfDiscount = (int) $line->discount_source_type;
						// The credit note is already counted on its own, an excess received is a payment
						if ($sourceTypeOfDiscount === 2 || $line->discount_label === '(EXCESS RECEIVED)') {
							continue;
						}
						if ($sourceTypeOfDiscount === 3 && $depositsArePayments) {
							continue;
						}
					}
					$base = $sign * (float) $line->total_ht;
					$vat = $sign * (float) $line->total_vat;
					if ($situations && $type === 5) {
						$ratio = tax_get_situation_ratio($this->db, (int) $line->rowid);
						if ($ratio === false) {
							throw new RuntimeException('DoliFiscErrorSituation', (int) $line->rowid);
						}
						$base *= $ratio;
						$vat *= $ratio;
					}
					if (abs($base) < 0.000001 && abs($vat) < 0.000001) {
						continue;
					}

					$record = array(
						'direction' => $direction,
						'source_type' => $sourceType,
						'source_id' => $id,
						'line_id' => (int) $line->rowid,
						'source_ref' => $ref,
						'date_invoice' => $date,
						'is_credit_note' => $type === 2,
						'is_deposit' => $type === 3,
						'product_type' => (self::isService($line) || (!empty($line->fk_remise_except) && $servicesOnly)) ? 1 : 0,
						'base' => $base,
						'vat' => $vat,
						'rate' => (float) $line->tva_tx,
						'vat_src_code' => (string) $line->vat_src_code,
						'npr' => ((int) $line->info_bits & 1) === 1,
						'reverse_charge' => $reverseCharge,
						'partner_country' => (string) $invoice->country_code,
						'partner_zip' => (string) $invoice->zip,
						'partner_eec' => !empty($invoice->eec),
						'partner_vat_intra' => (string) $invoice->tva_intra,
						'account' => (string) (!empty($line->account_number) ? $line->account_number : $line->product_account),
						'product_rate' => (float) $line->product_rate,
						'factor_invoice' => $factorInvoice,
						'factor_payment' => $factorPayment,
						'factor_intracom' => $factorIntracom
					);
					if ($type === 2 && $inPeriod && empty($settlements) && DoliFiscClassifier::exigibility($record, $this->context) === 'payment') {
						$pendingCreditNote = true;
					}
					$this->records[] = $record;
				}
				if ($pendingCreditNote) {
					$this->anomaly(DoliFiscClassifier::LEVEL_WARNING, 'CreditNoteNotSettled', $sourceType, $id, $ref, $sign * (float) $invoice->total_ht, $sign * (float) $invoice->total_tva);
				}
			}
		}
	}

	/**
	 * Approved and paid expense reports: the VAT is deductible.
	 *
	 * @param string $start Period start
	 * @param string $end   Period end
	 * @return void
	 */
	private function collectExpenseReports($start, $end)
	{
		global $mysoc;

		$p = $this->db->prefix();
		$s = "'".$this->db->escape($start)."'";
		$e = "'".$this->db->escape($end)."'";

		$sql = "SELECT x.rowid, x.ref, x.total_ttc, x.fk_statut, d.rowid as lineid, d.date, d.total_ht, d.total_tva, d.tva_tx, d.vat_src_code, d.info_bits, d.product_type,";
		$sql .= " aa.account_number, tf.accountancy_code";
		$sql .= " FROM ".$p."expensereport as x";
		$sql .= " INNER JOIN ".$p."expensereport_det as d ON d.fk_expensereport = x.rowid";
		$sql .= " LEFT JOIN ".$p."accounting_account as aa ON aa.rowid = d.fk_code_ventilation";
		$sql .= " LEFT JOIN ".$p."c_type_fees as tf ON tf.id = d.fk_c_type_fees";
		$sql .= " WHERE x.entity IN (".$this->db->sanitize(getEntity('expensereport')).") AND x.fk_statut IN (5, 6) AND d.total_tva <> 0";
		$sql .= " AND ((d.date >= ".$s." AND d.date <= ".$e.")";
		$sql .= " OR EXISTS (SELECT 1 FROM ".$p."payment_expensereport as pe WHERE pe.fk_expensereport = x.rowid";
		$sql .= " AND pe.datep >= '".$this->db->escape($start)." 00:00:00' AND pe.datep <= '".$this->db->escape($end)." 23:59:59'))";
		$sql .= " ORDER BY x.rowid, d.rowid";
		$lines = $this->rows($sql);

		$ids = array();
		foreach ($lines as $line) {
			$ids[(int) $line->rowid] = (int) $line->rowid;
		}
		$events = array();
		foreach (array_chunk($ids, 500) as $chunk) {
			$sql = "SELECT fk_expensereport, amount, datep FROM ".$p."payment_expensereport WHERE fk_expensereport IN (".implode(',', $chunk).")";
			foreach ($this->rows($sql) as $obj) {
				$events[(int) $obj->fk_expensereport][] = array(substr((string) $obj->datep, 0, 10), (float) $obj->amount);
			}
		}

		$unpaid = array();
		foreach ($lines as $line) {
			$id = (int) $line->rowid;
			$date = substr((string) $line->date, 0, 10);
			$record = array(
				'direction' => 'expense',
				'source_type' => 'expensereport',
				'source_id' => $id,
				'line_id' => (int) $line->lineid,
				'source_ref' => (string) $line->ref,
				'date_invoice' => $date,
				'is_credit_note' => false,
				'is_deposit' => false,
				'product_type' => (int) $line->product_type === 0 ? 0 : 1,
				'base' => (float) $line->total_ht,
				'vat' => (float) $line->total_tva,
				'rate' => (float) $line->tva_tx,
				'vat_src_code' => (string) $line->vat_src_code,
				'npr' => ((int) $line->info_bits & 1) === 1,
				'reverse_charge' => false,
				'partner_country' => (string) $mysoc->country_code,
				'partner_zip' => (string) $mysoc->zip,
				'partner_eec' => true,
				'partner_vat_intra' => '',
				'account' => (string) (!empty($line->account_number) ? $line->account_number : $line->accountancy_code),
				'product_rate' => 0.0,
				'factor_invoice' => DoliFiscExigibility::invoiceFactor($date, $start, $end),
				'factor_payment' => DoliFiscExigibility::cashFactor((float) $line->total_ttc, $events[$id] ?? array(), $start, $end)
			);
			if (empty($events[$id]) && $date >= $start && $date <= $end && DoliFiscClassifier::exigibility($record, $this->context) === 'payment') {
				if (!isset($unpaid[$id])) {
					$unpaid[$id] = array('ref' => (string) $line->ref, 'base' => 0.0, 'vat' => 0.0);
				}
				$unpaid[$id]['base'] += (float) $line->total_ht;
				$unpaid[$id]['vat'] += (float) $line->total_tva;
			}
			$this->records[] = $record;
		}
		foreach ($unpaid as $id => $data) {
			$this->anomaly(DoliFiscClassifier::LEVEL_WARNING, 'ExpenseReportNotPaid', 'expensereport', $id, $data['ref'], $data['base'], $data['vat']);
		}
	}
}
