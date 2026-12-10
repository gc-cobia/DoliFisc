<?php
/*
 * Copyright (C) 2026 DoliFisc
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once __DIR__.'/calculator.class.php';
require_once __DIR__.'/settings.class.php';
require_once __DIR__.'/periods.class.php';

/**
 * Accounting entry of a VAT return (CA3), at the amounts declared, in whole euros: the cents of the VAT accounts
 * stay on them. It is written in the ledger of Dolibarr and found there again by its document type and id.
 * The status of the declaration and the permissions are checked by the caller.
 */
class DoliFiscEntries
{
	/** Document type of the lines in the ledger */
	const DOC_TYPE = 'dolifisc';

	/** Boxes with an amount the module has no account for: the entry must be typed by the user */
	const UNSUPPORTED = array('5B', '2C', 'AA', 'AB', 'X5', 'Z5', '29', 'Y5', 'Y6');

	/** Line of the entry => setting of its account */
	const ROLES = array(
		'collected' => 'DOLIFISC_ACCOUNT_COLLECTED',
		'reverse' => 'DOLIFISC_ACCOUNT_REVERSE',
		'reversal' => 'DOLIFISC_ACCOUNT_DEDUCTIBLE',
		'asset' => 'DOLIFISC_ACCOUNT_ASSET',
		'deductible' => 'DOLIFISC_ACCOUNT_DEDUCTIBLE',
		'other_collected' => 'DOLIFISC_ACCOUNT_COLLECTED',
		'other_reverse' => 'DOLIFISC_ACCOUNT_REVERSE',
		'other_deductible' => 'DOLIFISC_ACCOUNT_DEDUCTIBLE',
		'brought' => 'DOLIFISC_ACCOUNT_CREDIT',
		'refund' => 'DOLIFISC_ACCOUNT_REFUND',
		'carried' => 'DOLIFISC_ACCOUNT_CREDIT',
		'due' => 'DOLIFISC_ACCOUNT_DUE'
	);

	/** @var DoliDB */
	private $db;
	/** @var DoliFiscDeclaration */
	private $declaration;
	/** @var string Translation key of the last error */
	public $error = '';

	/**
	 * @param DoliDB              $db          Database handler
	 * @param DoliFiscDeclaration $declaration Declaration
	 */
	public function __construct($db, $declaration)
	{
		$this->db = $db;
		$this->declaration = $declaration;
	}

	/**
	 * @param DoliFiscDeclaration $declaration Declaration
	 * @return bool True if the module can write the entry of this form
	 */
	public static function isAvailable($declaration)
	{
		return $declaration->form_code === 'CA3' && isModEnabled('accounting');
	}

	/**
	 * Lines of the entry of a CA3.
	 *
	 * @param array<int|string,mixed>                                  $values        Declared values
	 * @param array<int|string,mixed>                                  $computed      Computed values
	 * @param array<int,array{from:string,to:string,amount:int}>       $transfers     Amounts moved by the calculation
	 * @param array<int|string,float>                                  $reverse       Self-assessed VAT per rate line
	 * @param float                                                    $reverseCredit Self-assessed VAT cancelled, on line 21
	 * @return array<int,array{role:string,debit:int,credit:int}> Lines with an amount
	 */
	public static function split(array $values, array $computed, array $transfers, array $reverse, float $reverseCredit): array
	{
		$v = static function (string $key) use ($values): int {
			return (int) ($values[$key] ?? 0);
		};

		// Gross VAT: the self-assessed part is on the account of the reverse charge
		$selfAssessed = 0;
		$collected = 0;
		foreach (array_keys(DoliFiscFormCA3::RATE_LINES) as $line) {
			$tax = $v($line.'_T');
			$part = max(0, min($tax, DoliFiscCalculator::roundEuro((float) ($reverse[$line] ?? 0))));
			$selfAssessed += $part;
			$collected += $tax - $part;
		}

		// Line 21: VAT of the credit notes to customers, unless it comes from elsewhere
		$moved = 0;
		foreach ($transfers as $transfer) {
			$moved += ((string) $transfer['from'] === '15' && (string) $transfer['to'] === '21') ? (int) $transfer['amount'] : 0;
		}
		$otherDeductible = min($v('21'), $moved + max(0, $v('21') - (int) ($computed['21'] ?? 0)));
		$otherReverse = min($v('21') - $otherDeductible, max(0, DoliFiscCalculator::roundEuro($reverseCredit)));

		$amounts = array(
			'collected' => $collected,
			'reverse' => $selfAssessed,
			'reversal' => $v('15'),
			'asset' => -$v('19'),
			'deductible' => -$v('20'),
			'other_collected' => -($v('21') - $otherDeductible - $otherReverse),
			'other_reverse' => -$otherReverse,
			'other_deductible' => -$otherDeductible,
			'brought' => -$v('22'),
			'refund' => $v('26'),
			'carried' => $v('27'),
			'due' => -$v('32')
		);
		$lines = array();
		foreach ($amounts as $role => $amount) {
			if ($amount !== 0) {
				$lines[] = array('role' => $role, 'debit' => max(0, $amount), 'credit' => max(0, -$amount));
			}
		}
		return $lines;
	}

	/**
	 * Entry to write, and the reasons forbidding it.
	 *
	 * @return array{lines:array<int,array{account:string,account_label:string,label:string,debit:int,credit:int}>,errors:array<int,array{code:string,params:array<int,string>}>}
	 * @throws RuntimeException On a database error
	 */
	public function prepare()
	{
		global $conf, $langs;

		$computed = $this->declaration->computed;
		$values = $computed['values'] ?? array();
		$errors = array();

		// Self-assessed VAT: the one of the purchases
		$reverse = array();
		$reverseCredit = 0.0;
		foreach ($this->declaration->getLines() as $line) {
			if ($line->source_type === 'facture') {
				continue;
			}
			if (isset(DoliFiscFormCA3::RATE_LINES[$line->bucket])) {
				$reverse[$line->bucket] = ($reverse[$line->bucket] ?? 0.0) + (float) $line->vat;
			} elseif ((string) $line->bucket === '21') {
				$reverseCredit += (float) $line->vat;
			}
		}

		$lines = array();
		$debit = 0;
		$credit = 0;
		foreach (self::split($values, $computed['computed'] ?? array(), $computed['transfers'] ?? array(), $reverse, $reverseCredit) as $line) {
			$account = DoliFiscSettings::account(self::ROLES[$line['role']]);
			$label = $langs->transnoentitiesnoconv('DoliFiscEntry_'.$line['role']);
			$debit += $line['debit'];
			$credit += $line['credit'];
			// Same account and same box: one line
			$key = $account.'|'.$label;
			if (isset($lines[$key])) {
				$lines[$key]['debit'] += $line['debit'];
				$lines[$key]['credit'] += $line['credit'];
			} else {
				$lines[$key] = array('account' => $account, 'account_label' => '', 'label' => $label, 'debit' => $line['debit'], 'credit' => $line['credit']);
			}
		}
		$lines = array_values($lines);

		$unsupported = array();
		foreach (self::UNSUPPORTED as $key) {
			if (!empty($values[$key])) {
				$unsupported[] = $key;
			}
		}
		if ($unsupported) {
			$errors[] = array('code' => 'EntriesUnsupported', 'params' => array(implode(', ', $unsupported)));
		} elseif ($debit !== $credit) {
			$errors[] = array('code' => 'EntriesUnbalanced', 'params' => array((string) $debit, (string) $credit));
		} elseif (!$lines) {
			$errors[] = array('code' => 'EntriesEmpty', 'params' => array());
		}

		// Accounts of the chart in use
		$known = $this->accountLabels(array_column($lines, 'account'));
		foreach ($lines as $index => $line) {
			if (isset($known[$line['account']])) {
				$lines[$index]['account_label'] = $known[$line['account']];
			} else {
				$errors[$line['account']] = array('code' => 'EntriesAccount', 'params' => array($line['account']));
			}
		}
		if ($this->journalLabel() === null) {
			$errors[] = array('code' => 'EntriesJournal', 'params' => array(DoliFiscSettings::journal()));
		}
		// Needed by BookKeeping, which does not load it
		require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
		require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeeping.class.php';
		$bookkeeping = new BookKeeping($this->db);
		if ((int) $this->declaration->entity !== (int) $conf->entity || $bookkeeping->validBookkeepingDate($this->date()) <= 0) {
			$errors[] = array('code' => 'EntriesPeriod', 'params' => array(dol_print_date($this->date(), 'day', 'tzserver')));
		}
		return array('lines' => $lines, 'errors' => array_values($errors));
	}

	/**
	 * @return int Date of the entry: the end of the period
	 */
	public function date()
	{
		return (int) $this->db->jdate($this->declaration->period_end);
	}

	/**
	 * @return array<int,stdClass> Lines already in the ledger
	 * @throws RuntimeException On a database error
	 */
	public function fetchLines()
	{
		$sql = "SELECT rowid, piece_num, doc_date, numero_compte, label_compte, label_operation, debit, credit, code_journal, date_validated, lettering_code";
		$sql .= " FROM ".$this->db->prefix()."accounting_bookkeeping";
		$sql .= " WHERE entity = ".((int) $this->declaration->entity)." AND doc_type = '".$this->db->escape(self::DOC_TYPE)."' AND fk_doc = ".((int) $this->declaration->id);
		$sql .= " ORDER BY piece_num, rowid";
		return $this->rows($sql);
	}

	/**
	 * Dolibarr refuses to delete most of these lines, but not the lettered ones, nor the ones of a closed period when
	 * no other period is open.
	 *
	 * @param array<int,stdClass> $lines Lines of fetchLines()
	 * @return bool True if a line is validated, lettered or out of the open accounting periods
	 */
	public function isLocked(array $lines)
	{
		// Needed by BookKeeping, which does not load it
		require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
		require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeeping.class.php';

		$bookkeeping = new BookKeeping($this->db);
		foreach ($lines as $line) {
			if (!empty($line->date_validated) || !empty($line->lettering_code) || $bookkeeping->validBookkeepingDate((int) $this->db->jdate($line->doc_date)) <= 0) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Writes the entry, inside the transaction of the caller.
	 *
	 * @param User $user User
	 * @return int 1 or -1 on error
	 */
	public function create($user)
	{
		global $conf, $langs;

		try {
			if ($this->fetchLines()) {
				$this->error = 'DoliFiscErrorEntriesExist';
				return -1;
			}
			$prepared = $this->prepare();
			$journal = (string) $this->journalLabel();
		} catch (RuntimeException $exception) {
			$this->error = 'DoliFiscErrorDatabase';
			return -1;
		}
		if ($prepared['errors']) {
			$this->error = 'DoliFiscErrorEntriesBlocked';
			return -1;
		}

		$langs->load('accountancy');
		$title = $langs->transnoentitiesnoconv('DoliFiscEntryLabel', (string) $this->declaration->form_code, DoliFiscPeriods::label($this->declaration->period_start, $this->declaration->period_end));
		foreach ($prepared['lines'] as $line) {
			$bookkeeping = new BookKeeping($this->db);
			$bookkeeping->doc_date = $this->date();
			$bookkeeping->doc_type = self::DOC_TYPE;
			$bookkeeping->doc_ref = (string) $this->declaration->ref;
			$bookkeeping->fk_doc = (int) $this->declaration->id;
			$bookkeeping->fk_docdet = 0;
			$bookkeeping->numero_compte = $line['account'];
			$bookkeeping->label_compte = $line['account_label'];
			$bookkeeping->label_operation = dol_trunc($title.' - '.$line['label'], 250, 'right', 'UTF-8', 1);
			$bookkeeping->debit = $line['debit'];
			$bookkeeping->credit = $line['credit'];
			$bookkeeping->montant = max($line['debit'], $line['credit']);
			$bookkeeping->sens = $line['debit'] > 0 ? 'D' : 'C';
			$bookkeeping->code_journal = DoliFiscSettings::journal();
			$bookkeeping->journal_label = $langs->transnoentities($journal);
			$bookkeeping->fk_user_author = (int) $user->id;
			$bookkeeping->entity = (int) $conf->entity;
			if ($bookkeeping->create($user) < 0) {
				dol_syslog(__METHOD__.': entry refused by the accounting module', LOG_ERR);
				$this->error = 'DoliFiscErrorEntriesCreate';
				return -1;
			}
		}
		return 1;
	}

	/**
	 * Deletes the entry, inside the transaction of the caller: the whole of it, or nothing.
	 *
	 * @return int 1 or -1 on error
	 */
	public function remove()
	{
		try {
			$lines = $this->fetchLines();
			if (!$lines) {
				$this->error = 'DoliFiscErrorEntriesNone';
				return -1;
			}
			if ($this->isLocked($lines)) {
				$this->error = 'DoliFiscErrorEntriesLocked';
				return -1;
			}
			foreach (array_unique(array_map('intval', array_column($lines, 'piece_num'))) as $piece) {
				$bookkeeping = new BookKeeping($this->db);
				if ($bookkeeping->deleteMvtNum($piece) < 0) {
					dol_syslog(__METHOD__.': deletion refused by the accounting module', LOG_ERR);
					$this->error = 'DoliFiscErrorEntriesLocked';
					return -1;
				}
			}
			if ($this->fetchLines()) {
				$this->error = 'DoliFiscErrorEntriesLocked';
				return -1;
			}
		} catch (RuntimeException $exception) {
			$this->error = 'DoliFiscErrorDatabase';
			return -1;
		}
		return 1;
	}

	/**
	 * @param string[] $accounts Account numbers
	 * @return array<int|string,string> Label of the active accounts of the chart in use, by number
	 * @throws RuntimeException On a database error
	 */
	private function accountLabels(array $accounts)
	{
		global $conf;

		if (!$accounts) {
			return array();
		}
		$list = array();
		foreach (array_unique($accounts) as $account) {
			$list[] = "'".$this->db->escape($account)."'";
		}
		$sql = "SELECT a.account_number, a.label FROM ".$this->db->prefix()."accounting_account as a";
		$sql .= " INNER JOIN ".$this->db->prefix()."accounting_system as s ON s.pcg_version = a.fk_pcg_version AND s.rowid = ".getDolGlobalInt('CHARTOFACCOUNTS');
		$sql .= " WHERE a.entity = ".((int) $conf->entity)." AND a.active = 1 AND a.account_number IN (".implode(', ', $list).")";
		$labels = array();
		foreach ($this->rows($sql) as $row) {
			$labels[$row->account_number] = (string) $row->label;
		}
		return $labels;
	}

	/**
	 * @return string|null Label of the journal, null if it does not exist or is disabled
	 * @throws RuntimeException On a database error
	 */
	private function journalLabel()
	{
		global $conf;

		$sql = "SELECT label FROM ".$this->db->prefix()."accounting_journal";
		$sql .= " WHERE entity = ".((int) $conf->entity)." AND active = 1 AND code = '".$this->db->escape(DoliFiscSettings::journal())."'";
		$rows = $this->rows($sql);
		return $rows ? (string) $rows[0]->label : null;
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
			dol_syslog(__METHOD__.': unable to read the accounting data', LOG_ERR);
			throw new RuntimeException('DoliFiscErrorDatabase');
		}
		$rows = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$rows[] = $obj;
		}
		$this->db->free($resql);
		return $rows;
	}
}
