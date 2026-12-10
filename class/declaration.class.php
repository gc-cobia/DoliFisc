<?php
/*
 * Copyright (C) 2026 DoliFisc
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';
require_once __DIR__.'/forms/registry.class.php';
require_once __DIR__.'/calculator.class.php';
require_once __DIR__.'/aggregator.class.php';
require_once __DIR__.'/collector.class.php';
require_once __DIR__.'/settings.class.php';
require_once __DIR__.'/pdf.class.php';
require_once __DIR__.'/periods.class.php';

/**
 * A tax declaration prepared by the module. Permissions are checked by the calling page.
 */
class DoliFiscDeclaration extends CommonObject
{
	const STATUS_DRAFT = 0;
	const STATUS_VALIDATED = 1;
	const STATUS_FILED = 2;

	/** @var string */
	public $element = 'dolifisc_declaration';
	/** @var string */
	public $table_element = 'dolifisc_declaration';
	/** @var string */
	public $module = 'dolifisc';
	/** @var string */
	public $picto = 'fa-file-invoice';

	/** @var string */
	public $ref;
	/** @var int */
	public $entity;
	/** @var string */
	public $form_code;
	/** @var string Period start (Y-m-d) */
	public $period_start;
	/** @var string Period end (Y-m-d) */
	public $period_end;
	/** @var int */
	public $status;
	/** @var array<string,mixed> Result of the last calculation */
	public $computed = array();
	/** @var array<int|string,mixed> Manual entries: field => value */
	public $manual = array();
	/** @var float */
	public $amount_due = 0;
	/** @var float */
	public $credit_amount = 0;
	/** @var string */
	public $note;
	/** @var int */
	public $date_creation;
	/** @var int|''|null */
	public $date_validation;
	/** @var string|null Filing date (Y-m-d) */
	public $date_filed;
	/** @var int */
	public $fk_user_creat;
	/** @var int|null */
	public $fk_user_valid;

	/** @var array<int,array{field:string,typed:string,value:int}> Amounts rounded to the euro by the last saveManual() */
	public $rounded = array();

	/** @var array<int,array<string,mixed>>|null Declarations read by the carry overs */
	private $historyCache = null;

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * The user gets a translated message. The detail of the error is not logged here: Dolibarr's query()
	 * already does it.
	 *
	 * @param string $method Calling method
	 * @return int -1
	 */
	private function databaseError($method)
	{
		dol_syslog($method.': database error', LOG_ERR);
		$this->error = 'DoliFiscErrorDatabase';
		return -1;
	}

	/**
	 * Locks the row until the end of the transaction and reads it again. Every change starts here: the
	 * status checked and the data used are the current ones, whatever happened since the object was read.
	 *
	 * @return int 1, or -1 if the declaration changed status or disappeared meanwhile
	 */
	private function lock()
	{
		$expected = (int) $this->status;
		$sql = "SELECT * FROM ".$this->db->prefix()."dolifisc_declaration";
		$sql .= " WHERE rowid = ".((int) $this->id)." AND entity = ".((int) $this->entity)." FOR UPDATE";
		$resql = $this->db->query($sql);
		if (!$resql) {
			return $this->databaseError(__METHOD__);
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		if (!$obj || (int) $obj->status !== $expected) {
			$this->error = 'DoliFiscErrorConcurrent';
			return -1;
		}
		$this->setFromRow($obj);
		return 1;
	}

	/**
	 * @return DoliFiscForm Definition of the form of this declaration
	 * @throws RuntimeException For an unknown form
	 */
	public function getForm()
	{
		$form = DoliFiscForms::get((string) $this->form_code, (int) substr((string) $this->period_start, 0, 4));
		if ($form === null) {
			throw new RuntimeException('Unknown form '.$this->form_code);
		}
		return $form;
	}

	/**
	 * @param int    $id  Row id
	 * @param string $ref Reference
	 * @return int 1 if found, 0 if not, -1 on error
	 */
	public function fetch($id, $ref = '')
	{
		$sql = "SELECT * FROM ".$this->db->prefix()."dolifisc_declaration";
		$sql .= " WHERE entity IN (".$this->db->sanitize(getEntity('dolifisc_declaration', 0)).")";
		if ($id > 0) {
			$sql .= " AND rowid = ".((int) $id);
		} else {
			$sql .= " AND ref = '".$this->db->escape($ref)."'";
		}
		$resql = $this->db->query($sql);
		if (!$resql) {
			return $this->databaseError(__METHOD__);
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		if (!$obj) {
			return 0;
		}
		$this->setFromRow($obj);
		if (!in_array($this->form_code, DoliFiscForms::codes(), true)) {
			$this->error = 'DoliFiscErrorUnknownForm';
			return -1;
		}
		return 1;
	}

	/**
	 * @param object $obj Database row
	 * @return void
	 */
	private function setFromRow($obj)
	{
		$this->id = (int) $obj->rowid;
		$this->ref = $obj->ref;
		$this->entity = (int) $obj->entity;
		$this->form_code = $obj->form_code;
		$this->period_start = substr((string) $obj->period_start, 0, 10);
		$this->period_end = substr((string) $obj->period_end, 0, 10);
		$this->status = (int) $obj->status;
		// The lists read a few columns only
		$computed = json_decode((string) ($obj->computed ?? ''), true);
		$this->computed = is_array($computed) ? $computed : array();
		$manual = json_decode((string) ($obj->manual ?? ''), true);
		$this->manual = is_array($manual) ? $manual : array();
		$this->amount_due = (float) $obj->amount_due;
		$this->credit_amount = (float) $obj->credit_amount;
		$this->note = $obj->note ?? null;
		$this->date_creation = $this->db->jdate($obj->date_creation ?? null);
		$this->date_validation = $this->db->jdate($obj->date_validation ?? null);
		$this->date_filed = !empty($obj->date_filed) ? substr((string) $obj->date_filed, 0, 10) : null;
		$this->fk_user_creat = (int) ($obj->fk_user_creat ?? 0);
		$this->fk_user_valid = isset($obj->fk_user_valid) ? (int) $obj->fk_user_valid : null;
		$this->historyCache = null;
	}

	/**
	 * List without the calculation data: only what a table displays.
	 *
	 * @param array<string,mixed> $filters Optional filters: year, status, form_code, starts (period starts)
	 * @param int                 $limit   Maximum number of rows
	 * @return DoliFiscDeclaration[]
	 * @throws RuntimeException On a database error
	 */
	public function fetchList(array $filters = array(), $limit = 200)
	{
		$sql = "SELECT rowid, ref, entity, form_code, period_start, period_end, status, amount_due, credit_amount, date_filed";
		$sql .= " FROM ".$this->db->prefix()."dolifisc_declaration";
		$sql .= " WHERE entity IN (".$this->db->sanitize(getEntity('dolifisc_declaration', 0)).")";
		if (!empty($filters['year'])) {
			$year = (int) $filters['year'];
			$sql .= " AND period_start >= '".$year."-01-01' AND period_start <= '".$year."-12-31'";
		}
		if (isset($filters['status']) && $filters['status'] !== '') {
			$sql .= " AND status = ".((int) $filters['status']);
		}
		if (!empty($filters['form_code'])) {
			$sql .= " AND form_code = '".$this->db->escape($filters['form_code'])."'";
		}
		if (!empty($filters['starts'])) {
			$starts = array();
			foreach ($filters['starts'] as $start) {
				$starts[] = "'".$this->db->escape($start)."'";
			}
			$sql .= " AND period_start IN (".implode(', ', $starts).")";
		}
		$sql .= " ORDER BY period_start DESC, rowid DESC";
		$sql .= $this->db->plimit((int) $limit);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->databaseError(__METHOD__);
			throw new RuntimeException($this->error);
		}
		$list = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$declaration = new self($this->db);
			$declaration->setFromRow($obj);
			$list[] = $declaration;
		}
		$this->db->free($resql);
		return $list;
	}

	/**
	 * @return int[] Years in which a declared period starts, the latest first
	 * @throws RuntimeException On a database error
	 */
	public function periodYears()
	{
		$sql = "SELECT DISTINCT period_start FROM ".$this->db->prefix()."dolifisc_declaration";
		$sql .= " WHERE entity IN (".$this->db->sanitize(getEntity('dolifisc_declaration', 0)).")";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->databaseError(__METHOD__);
			throw new RuntimeException($this->error);
		}
		$years = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$year = (int) substr((string) $obj->period_start, 0, 4);
			$years[$year] = $year;
		}
		$this->db->free($resql);
		rsort($years);
		return $years;
	}

	/**
	 * @param string $start Period start
	 * @param string $end   Period end
	 * @return string Label of the period: 2026-03, 2026-T1, 2026-S1, 2026 or the two dates
	 */
	public static function periodCode($start, $end)
	{
		$year = substr($start, 0, 4);
		$month = (int) substr($start, 5, 2);
		if (substr($start, 8, 2) === '01') {
			$monthEnd = date('Y-m-d', (int) strtotime($start.' +1 month -1 day'));
			if ($end === $monthEnd) {
				return $year.'-'.sprintf('%02d', $month);
			}
			$quarterEnd = date('Y-m-d', (int) strtotime($start.' +3 month -1 day'));
			if ($end === $quarterEnd && ($month - 1) % 3 === 0) {
				return $year.'-T'.(intdiv($month - 1, 3) + 1);
			}
			if ($month === 1 && $end === $year.'-12-31') {
				return $year;
			}
			if (($month === 1 && $end === $year.'-06-30') || ($month === 7 && $end === $year.'-12-31')) {
				return $year.'-S'.($month === 1 ? 1 : 2);
			}
		}
		return str_replace('-', '', $start).'-'.str_replace('-', '', $end);
	}

	/**
	 * @param string $date Date
	 * @return bool True for a real date written Y-m-d
	 */
	public static function isValidDate($date)
	{
		return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
	}

	/**
	 * Creates the draft and calculates it.
	 *
	 * @param User $user User
	 * @return int Row id, or -1 on error
	 */
	public function create($user)
	{
		global $conf;

		if (!in_array($this->form_code, DoliFiscForms::codes(), true) || !self::isValidDate($this->period_start) || !self::isValidDate($this->period_end) || $this->period_start > $this->period_end) {
			$this->error = 'DoliFiscErrorPeriod';
			return -1;
		}
		$kind = DoliFiscForms::get($this->form_code)->periodKind;
		if ($kind === 'half' && !preg_match('/^(\d{4})-S[12]$/', self::periodCode($this->period_start, $this->period_end))) {
			$this->error = 'DoliFiscErrorSemester';
			return -1;
		}
		// A fiscal year may exceed twelve months (first one), never two years
		if ($kind === 'year' && $this->period_end >= date('Y-m-d', (int) strtotime($this->period_start.' +2 year'))) {
			$this->error = 'DoliFiscErrorFiscalYear';
			return -1;
		}

		$this->db->begin();

		$this->errors = array();
		$this->entity = (int) $conf->entity;
		$base = $this->getForm()->refPrefix.'-'.self::periodCode($this->period_start, $this->period_end);
		$ref = $base;
		for ($i = 2; $this->refExists($ref); $i++) {
			$ref = $base.'-'.$i;
		}
		$this->ref = $ref;
		$this->status = self::STATUS_DRAFT;

		// A second draft of the same return is an accident (double click); an amending return follows a
		// validated one. The reference is chosen before: a creation committed in between makes the insert fail
		$draft = $this->existingDraftRef();
		if ($draft !== '') {
			$this->db->rollback();
			$this->error = $draft === '?' ? 'DoliFiscErrorDatabase' : 'DoliFiscErrorDraftExists';
			$this->errors = $draft === '?' ? array() : array($draft);
			return -1;
		}

		$sql = "INSERT INTO ".$this->db->prefix()."dolifisc_declaration (entity, ref, form_code, period_start, period_end, status, date_creation, fk_user_creat, note)";
		$sql .= " VALUES (".((int) $this->entity).", '".$this->db->escape($this->ref)."', '".$this->db->escape($this->form_code)."',";
		$sql .= " '".$this->db->escape($this->period_start)."', '".$this->db->escape($this->period_end)."', 0, '".$this->db->idate(dol_now())."', ".((int) $user->id).",";
		$sql .= " ".($this->note ? "'".$this->db->escape($this->note)."'" : "NULL").")";
		if (!$this->db->query($sql)) {
			$duplicate = $this->db->lasterrno() === 'DB_ERROR_RECORD_ALREADY_EXISTS';
			$this->databaseError(__METHOD__);
			if ($duplicate) {
				$this->error = 'DoliFiscErrorRefTaken';
			}
			$this->db->rollback();
			return -1;
		}
		$this->id = (int) $this->db->last_insert_id($this->db->prefix().'dolifisc_declaration');

		if ($this->calculate($user) < 0) {
			$this->db->rollback();
			return -1;
		}
		$this->db->commit();
		return $this->id;
	}

	/**
	 * @param string $ref Reference
	 * @return bool
	 */
	private function refExists($ref)
	{
		global $conf;

		$resql = $this->db->query("SELECT rowid FROM ".$this->db->prefix()."dolifisc_declaration WHERE entity = ".((int) $conf->entity)." AND ref = '".$this->db->escape($ref)."'");
		return $resql && $this->db->num_rows($resql) > 0;
	}

	/**
	 * @return string Reference of a draft of the same form and period, '' if none, '?' on error
	 */
	private function existingDraftRef()
	{
		$sql = "SELECT ref FROM ".$this->db->prefix()."dolifisc_declaration";
		$sql .= " WHERE entity = ".((int) $this->entity)." AND form_code = '".$this->db->escape($this->form_code)."'";
		$sql .= " AND period_start = '".$this->db->escape($this->period_start)."' AND period_end = '".$this->db->escape($this->period_end)."'";
		$sql .= " AND status = ".self::STATUS_DRAFT;
		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog(__METHOD__.': unable to look for an existing draft', LOG_ERR);
			return '?';
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		return $obj ? (string) $obj->ref : '';
	}

	/**
	 * Latest declaration of the same form ending before this period.
	 *
	 * @param bool $onlyFinal True: validated or filed declarations only
	 * @return DoliFiscDeclaration|null
	 */
	public function previousDeclaration($onlyFinal = true)
	{
		$sql = "SELECT * FROM ".$this->db->prefix()."dolifisc_declaration";
		$sql .= " WHERE entity = ".((int) $this->entity)." AND form_code = '".$this->db->escape($this->form_code)."'";
		$sql .= " AND period_end < '".$this->db->escape($this->period_start)."'";
		if ($onlyFinal) {
			$sql .= " AND status IN (".self::STATUS_VALIDATED.", ".self::STATUS_FILED.")";
		}
		$sql .= " ORDER BY period_end DESC, status DESC, rowid DESC";
		$sql .= $this->db->plimit(1);
		$resql = $this->db->query($sql);
		if (!$resql || !($obj = $this->db->fetch_object($resql))) {
			return null;
		}
		$declaration = new self($this->db);
		$declaration->setFromRow($obj);
		return $declaration;
	}

	/**
	 * The other declarations the form takes values from, read once per object.
	 *
	 * @param bool $onlyFinal True: validated or filed declarations only
	 * @return array<int,array<string,mixed>>
	 * @throws RuntimeException On a database error
	 */
	private function history($onlyFinal = true)
	{
		if ($this->historyCache === null) {
			$this->historyCache = array();
			$codes = array();
			foreach ($this->getForm()->sources as $code) {
				$codes[] = "'".$this->db->escape($code)."'";
			}
			if ($codes) {
				// A period starting after this one is never a source
				$sql = "SELECT rowid, ref, form_code, period_start, period_end, status, computed FROM ".$this->db->prefix()."dolifisc_declaration";
				$sql .= " WHERE entity = ".((int) $this->entity)." AND rowid <> ".((int) $this->id);
				$sql .= " AND form_code IN (".implode(', ', $codes).") AND period_start <= '".$this->db->escape($this->period_end)."'";
				$sql .= " ORDER BY period_end, rowid";
				$resql = $this->db->query($sql);
				if (!$resql) {
					$this->historyCache = null;
					$this->databaseError(__METHOD__);
					throw new RuntimeException($this->error);
				}
				while ($obj = $this->db->fetch_object($resql)) {
					$computed = json_decode((string) $obj->computed, true);
					$this->historyCache[] = array(
						'form' => (string) $obj->form_code,
						'start' => substr((string) $obj->period_start, 0, 10),
						'end' => substr((string) $obj->period_end, 0, 10),
						'status' => (int) $obj->status,
						'values' => is_array($computed) ? ($computed['values'] ?? array()) : array(),
						'id' => (int) $obj->rowid,
						'ref' => (string) $obj->ref
					);
				}
				$this->db->free($resql);
			}
		}
		if (!$onlyFinal) {
			return $this->historyCache;
		}
		return array_values(array_filter($this->historyCache, static function ($entry) {
			return $entry['status'] !== self::STATUS_DRAFT;
		}));
	}

	/**
	 * Values taken from the other declarations.
	 *
	 * @param bool $onlyFinal True: validated or filed declarations only
	 * @return array<int|string,mixed>
	 * @throws RuntimeException On a database error
	 */
	private function carryOverValues($onlyFinal = true)
	{
		return $this->getForm()->carryOver($this->history($onlyFinal), $this->period_start, $this->period_end);
	}

	/**
	 * @return bool True if declarations still in draft would change the values taken over
	 * @throws RuntimeException On a database error
	 */
	public function hasDraftSources()
	{
		return $this->carryOverValues(false) != $this->carryOverValues(true);
	}

	/**
	 * @param User $user User
	 * @return int 1 or -1 on error
	 */
	public function calculate($user)
	{
		if ((int) $this->status !== self::STATUS_DRAFT) {
			$this->error = 'DoliFiscErrorNotDraft';
			return -1;
		}
		$this->db->begin();
		if ($this->lock() < 0 || $this->recalculate($user) < 0) {
			$this->db->rollback();
			return -1;
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * Calculation of a locked draft, inside the transaction of the caller.
	 *
	 * @param User $user User
	 * @return int 1 or -1 on error
	 */
	private function recalculate($user)
	{
		$form = $this->getForm();
		$context = DoliFiscSettings::context();
		$collected = array('records' => array(), 'anomalies' => array());
		$this->errors = array();
		try {
			if ($form->collects) {
				$collector = new DoliFiscCollector($this->db, $context);
				$collected = $collector->collect($this->period_start, $this->period_end);
			}
			$carry = $this->carryOverValues();
		} catch (RuntimeException $exception) {
			// A translation key, with an optional number, or the text of a database error, which is not logged
			$known = preg_match('/^DoliFiscError[A-Za-z]+$/D', $exception->getMessage()) === 1;
			dol_syslog(__METHOD__.': '.($known ? $exception->getMessage().' '.((int) $exception->getCode()) : 'unable to collect the data'), LOG_ERR);
			$this->error = $known ? $exception->getMessage() : 'DoliFiscErrorDatabase';
			$this->errors = ($known && $exception->getCode()) ? array((string) $exception->getCode()) : array();
			return -1;
		}
		$aggregated = DoliFiscAggregator::aggregate($collected['records'], $context, $form);

		$buckets = array();
		foreach ($aggregated['buckets'] as $bucket => $amounts) {
			$buckets[$bucket] = array('base' => round($amounts['base'], 4), 'vat' => round($amounts['vat'], 4));
		}

		$this->computed = array(
			'calculated_at' => dol_now(),
			'vintage' => $form->vintage,
			'context' => array('company_territory' => $context['company_territory'], 'modes' => $context['modes']),
			'buckets' => $buckets,
			'carry' => $carry,
			'anomalies' => array_merge($collected['anomalies'], $aggregated['anomalies'])
		);
		$this->computeValues();

		if (!$this->db->query("DELETE FROM ".$this->db->prefix()."dolifisc_declaration_line WHERE fk_declaration = ".((int) $this->id)." AND entity = ".((int) $this->entity))) {
			return $this->databaseError(__METHOD__);
		}
		foreach (array_chunk($aggregated['audit'], 200) as $chunk) {
			$values = array();
			foreach ($chunk as $line) {
				$values[] = "(".((int) $this->entity).", ".((int) $this->id).", '".$this->db->escape($line['bucket'])."', '".$this->db->escape($line['source_type'])."', ".((int) $line['fk_source']).", ".((int) $line['fk_source_line']).", '".$this->db->escape(dol_trunc($line['source_ref'], 180, 'right', 'UTF-8', 1))."', '".$this->db->escape($line['date_source'])."', ".((float) $line['base_ht']).", ".((float) $line['vat']).", ".((float) $line['rate']).", ".((float) $line['factor']).")";
			}
			$sql = "INSERT INTO ".$this->db->prefix()."dolifisc_declaration_line (entity, fk_declaration, bucket, source_type, fk_source, fk_source_line, source_ref, date_source, base_ht, vat, rate, factor) VALUES ".implode(', ', $values);
			if (!$this->db->query($sql)) {
				return $this->databaseError(__METHOD__);
			}
		}
		return $this->save($user);
	}

	/**
	 * Recomputes the boxes from the stored amounts, the other declarations and the manual entries.
	 *
	 * @return void
	 */
	private function computeValues()
	{
		$form = $this->getForm();
		$carry = $this->computed['carry'] ?? array();
		$result = DoliFiscCalculator::calculate($form, $this->computed['buckets'] ?? array(), $this->manual, $carry);

		// Payment and signature boxes
		$values = $result['values'];
		$computed = $result['computed'];
		$defaults = $form->defaults($values, array(
			'payment_mode' => getDolGlobalString('DOLIFISC_PAYMENT_MODE', 'transfer'),
			'identity' => !empty($this->computed['identity']) ? $this->computed['identity'] : DoliFiscSettings::identity(),
			'period_start' => $this->period_start,
			'period_end' => $this->period_end,
			'sign_date' => (string) ($this->computed['sign_date'] ?? '')
		));
		foreach ($defaults as $field => $default) {
			if (array_key_exists($field, $values)) {
				$computed[$field] = $default;
				if (!DoliFiscCalculator::hasManual($this->manual, $field)) {
					$values[$field] = $default;
				}
			}
		}

		$this->computed['computed'] = $computed;
		$this->computed['values'] = $values;
		$this->computed['transfers'] = $result['transfers'];
		$this->computed['errors'] = $form->check($values, $this->period_end, $carry);
		$this->amount_due = $form->amountDue($values);
		$this->credit_amount = $form->creditAmount($values);
	}

	/**
	 * @param User $user User
	 * @return int 1 or -1 on error
	 */
	private function save($user)
	{
		$sql = "UPDATE ".$this->db->prefix()."dolifisc_declaration SET";
		$sql .= " status = ".((int) $this->status).",";
		$sql .= " computed = '".$this->db->escape((string) json_encode($this->computed))."',";
		$sql .= " manual = '".$this->db->escape((string) json_encode($this->manual))."',";
		$sql .= " amount_due = ".((float) $this->amount_due).",";
		$sql .= " credit_amount = ".((float) $this->credit_amount).",";
		$sql .= " note = ".($this->note ? "'".$this->db->escape($this->note)."'" : "NULL").",";
		$sql .= " date_validation = ".($this->date_validation ? "'".$this->db->idate($this->date_validation)."'" : "NULL").",";
		$sql .= " fk_user_valid = ".($this->fk_user_valid ? (int) $this->fk_user_valid : "NULL").",";
		$sql .= " date_filed = ".($this->date_filed ? "'".$this->db->escape($this->date_filed)."'" : "NULL").",";
		$sql .= " fk_user_modif = ".((int) $user->id);
		$sql .= " WHERE rowid = ".((int) $this->id)." AND entity = ".((int) $this->entity);
		if (!$this->db->query($sql)) {
			return $this->databaseError(__METHOD__);
		}
		$this->historyCache = null;
		return 1;
	}

	/**
	 * Stores the manual entries of a draft. An empty entry removes the override.
	 *
	 * @param User                  $user  User
	 * @param array<int|string,string> $input Field => typed value (fields not given are left unchanged)
	 * @return int 1, or -1 on error ($this->errors holds the refused fields). $this->rounded holds the
	 *             amounts typed with decimals.
	 */
	public function saveManual($user, array $input)
	{
		if ((int) $this->status !== self::STATUS_DRAFT) {
			$this->error = 'DoliFiscErrorNotDraft';
			return -1;
		}
		$this->db->begin();
		if ($this->lock() < 0) {
			$this->db->rollback();
			return -1;
		}
		$manual = $this->manual;
		$this->errors = array();
		$this->rounded = array();
		foreach ($this->getForm()->getFields() as $key => $field) {
			if (!array_key_exists($key, $input)) {
				continue;
			}
			$value = trim((string) $input[$key]);
			if ($value === '') {
				unset($manual[$key]);
			} elseif ($field['type'] === 'amount') {
				$amount = DoliFiscCalculator::parseAmount($value);
				if ($amount === null) {
					$this->errors[] = (string) $key;
				} else {
					$manual[$key] = $amount;
					if (DoliFiscCalculator::hasCents($value)) {
						$this->rounded[] = array('field' => (string) $key, 'typed' => $value, 'value' => $amount);
					}
				}
			} elseif ($field['type'] === 'number') {
				$number = DoliFiscCalculator::parseNumber($value);
				if ($number === null) {
					$this->errors[] = (string) $key;
				} else {
					$manual[$key] = $number;
				}
			} elseif ($field['type'] === 'check') {
				$manual[$key] = $value === '1' ? 1 : 0;
			} else {
				$manual[$key] = dol_substr($value, 0, (int) ($field['max'] ?? (empty($field['multiline']) ? 20 : 1000)));
			}
		}
		if ($this->errors) {
			$this->db->rollback();
			$this->rounded = array();
			$this->error = 'DoliFiscErrorAmounts';
			return -1;
		}
		$this->manual = $manual;
		$this->computeValues();
		if ($this->save($user) < 0) {
			$this->db->rollback();
			return -1;
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * Reasons forbidding the validation.
	 *
	 * @return array<int,array{code:string,params:array<int,string>}>
	 * @throws RuntimeException On a database error
	 */
	public function blockingErrors()
	{
		$errors = $this->computed['errors'] ?? array();
		if ((int) $this->status === self::STATUS_DRAFT && ($this->computed['carry'] ?? array()) != $this->carryOverValues()) {
			$errors[] = array('code' => 'CarryOverOutdated', 'params' => array());
		}
		return $errors;
	}

	/**
	 * Validates the declaration: it is frozen, and its final PDF is generated.
	 *
	 * @param User      $user  User
	 * @param Translate $langs Language of the messages
	 * @return int 1 or -1 on error
	 */
	public function validate($user, $langs)
	{
		if ((int) $this->status !== self::STATUS_DRAFT) {
			$this->error = 'DoliFiscErrorNotDraft';
			return -1;
		}
		$this->db->begin();
		if ($this->lock() < 0) {
			$this->db->rollback();
			return -1;
		}
		try {
			$blocking = $this->blockingErrors();
		} catch (RuntimeException $exception) {
			$this->db->rollback();
			return -1;
		}
		if ($blocking) {
			$this->db->rollback();
			$this->error = 'DoliFiscErrorBlocking';
			return -1;
		}
		$this->status = self::STATUS_VALIDATED;
		$this->date_validation = dol_now();
		$this->fk_user_valid = (int) $user->id;
		// The identification and the deadline of a validated declaration no longer follow the setup
		$this->computed['identity'] = DoliFiscSettings::identity();
		$this->computed['sign_date'] = dol_print_date($this->date_validation, '%d/%m/%Y');
		$this->computed['deadline'] = $this->setupDeadline();
		$this->computeValues();
		if ($this->save($user) < 0 || $this->writePdf($langs) < 0) {
			$this->db->rollback();
			$this->status = self::STATUS_DRAFT;
			unset($this->computed['identity'], $this->computed['sign_date'], $this->computed['deadline']);
			return -1;
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * @param User $user User
	 * @return int 1 or -1 on error
	 */
	public function unvalidate($user)
	{
		if ((int) $this->status !== self::STATUS_VALIDATED) {
			$this->error = 'DoliFiscErrorNotValidated';
			return -1;
		}
		$this->db->begin();
		if ($this->lock() < 0) {
			$this->db->rollback();
			return -1;
		}
		$this->status = self::STATUS_DRAFT;
		$this->date_validation = '';
		$this->fk_user_valid = null;
		unset($this->computed['identity'], $this->computed['sign_date'], $this->computed['deadline']);
		$this->computeValues();
		if ($this->save($user) < 0) {
			$this->db->rollback();
			return -1;
		}
		// The PDF without watermark must not survive: removed while the row is still locked
		$this->deletePdf();
		$this->db->commit();
		return 1;
	}

	/**
	 * @param User   $user User
	 * @param string $date Filing date (Y-m-d)
	 * @return int 1 or -1 on error
	 */
	public function setFiled($user, $date)
	{
		if ((int) $this->status !== self::STATUS_VALIDATED) {
			$this->error = 'DoliFiscErrorNotValidated';
			return -1;
		}
		if (!self::isValidDate($date)) {
			$this->error = 'DoliFiscErrorDate';
			return -1;
		}
		$this->db->begin();
		if ($this->lock() < 0) {
			$this->db->rollback();
			return -1;
		}
		$this->status = self::STATUS_FILED;
		$this->date_filed = $date;
		if ($this->save($user) < 0) {
			$this->db->rollback();
			return -1;
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * Deletes a draft.
	 *
	 * @return int 1 or -1 on error
	 */
	public function delete()
	{
		if ((int) $this->status !== self::STATUS_DRAFT) {
			$this->error = 'DoliFiscErrorNotDraft';
			return -1;
		}
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		$this->db->begin();
		if ($this->lock() < 0) {
			$this->db->rollback();
			return -1;
		}
		$ok = $this->db->query("DELETE FROM ".$this->db->prefix()."dolifisc_declaration_line WHERE fk_declaration = ".((int) $this->id)." AND entity = ".((int) $this->entity));
		$ok = $ok && $this->db->query("DELETE FROM ".$this->db->prefix()."dolifisc_declaration WHERE rowid = ".((int) $this->id)." AND entity = ".((int) $this->entity)." AND status = ".self::STATUS_DRAFT);
		if (!$ok) {
			$this->databaseError(__METHOD__);
			$this->db->rollback();
			return -1;
		}
		$dir = $this->documentDir();
		if ($dir !== '' && dol_is_dir($dir)) {
			dol_delete_dir_recursive($dir);
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * @return string Indicative filing deadline (Y-m-d): frozen by the validation
	 */
	public function deadline()
	{
		if ((int) $this->status !== self::STATUS_DRAFT && !empty($this->computed['deadline'])) {
			return (string) $this->computed['deadline'];
		}
		return $this->setupDeadline();
	}

	/**
	 * @return string Deadline according to the current setup (Y-m-d)
	 */
	private function setupDeadline()
	{
		return DoliFiscPeriods::deadline((string) $this->form_code, (string) $this->period_start, (string) $this->period_end, getDolGlobalInt('DOLIFISC_DEADLINE_DAY', 15));
	}

	/**
	 * @param string $bucket Line of the form ('' for all)
	 * @return array<int,stdClass> Detail of the amounts
	 * @throws RuntimeException On a database error
	 */
	public function getLines($bucket = '')
	{
		$sql = "SELECT rowid, bucket, source_type, fk_source, fk_source_line, source_ref, date_source, base_ht, vat, rate, factor";
		$sql .= " FROM ".$this->db->prefix()."dolifisc_declaration_line";
		$sql .= " WHERE fk_declaration = ".((int) $this->id)." AND entity = ".((int) $this->entity);
		if ($bucket !== '') {
			$sql .= " AND bucket = '".$this->db->escape($bucket)."'";
		}
		$sql .= " ORDER BY date_source, source_ref, rowid";
		$lines = array();
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->databaseError(__METHOD__);
			throw new RuntimeException($this->error);
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$lines[] = $obj;
		}
		$this->db->free($resql);
		return $lines;
	}

	/**
	 * @return string Directory of the documents of this declaration
	 */
	public function documentDir()
	{
		global $conf;

		$root = $conf->dolifisc->multidir_output[$this->entity] ?? $conf->dolifisc->dir_output;
		$name = dol_sanitizeFileName((string) $this->ref);
		return ($root && $name !== '') ? $root.'/'.$name : '';
	}

	/**
	 * @return string Full path of the PDF
	 */
	public function pdfPath()
	{
		return $this->documentDir().'/'.dol_sanitizeFileName((string) $this->ref).'.pdf';
	}

	/**
	 * @return void
	 */
	private function deletePdf()
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		if (is_file($this->pdfPath())) {
			dol_delete_file($this->pdfPath(), 0, 0, 0, null, false, 0);
		}
	}

	/**
	 * Generates again the PDF of a draft, with its watermark. The final PDF is only written by the
	 * validation: it can never be rewritten afterwards.
	 *
	 * @param Translate $langs Language
	 * @return int 1 or -1 on error
	 */
	public function generatePdf($langs)
	{
		if ((int) $this->status !== self::STATUS_DRAFT) {
			$this->error = 'DoliFiscErrorNotDraft';
			return -1;
		}
		$this->db->begin();
		if ($this->lock() < 0 || $this->writePdf($langs) < 0) {
			$this->db->rollback();
			return -1;
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * Writes the filled CERFA. A draft carries a watermark.
	 *
	 * @param Translate $langs Language
	 * @return int 1 or -1 on error
	 */
	private function writePdf($langs)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		$dir = $this->documentDir();
		if ($dir === '' || dol_mkdir($dir) < 0) {
			$this->error = 'DoliFiscErrorDirectory';
			return -1;
		}
		$draft = (int) $this->status === self::STATUS_DRAFT;
		$identity = (!$draft && !empty($this->computed['identity'])) ? $this->computed['identity'] : DoliFiscSettings::identity();
		try {
			$pdf = new DoliFiscPdf($this->getForm());
			$pdf->generate(
				$this->pdfPath(),
				$this->computed['values'] ?? array(),
				$identity,
				array(
					'start' => $this->period_start,
					'end' => $this->period_end,
					'sign_date' => $draft ? '' : (string) ($this->computed['sign_date'] ?? ''),
					'period_code' => self::periodCode($this->period_start, $this->period_end),
					'period_label' => DoliFiscPeriods::label($this->period_start, $this->period_end),
					'deadline' => implode('/', array_reverse(explode('-', $this->deadline())))
				),
				$draft ? $langs->transnoentitiesnoconv('DoliFiscDraftWatermark') : ''
			);
		} catch (Exception $exception) {
			// Free text: no line break or control character (C0, C1, U+2028, U+2029), limited length
			$reason = preg_replace('/(?:[\x00-\x1F\x7F]|\xC2[\x80-\x9F]|\xE2\x80[\xA8\xA9])+/', ' ', $exception->getMessage());
			dol_syslog(__METHOD__.': '.dol_substr((string) $reason, 0, 200), LOG_ERR);
			$this->error = 'DoliFiscErrorPdf';
			return -1;
		}
		dolChmod($this->pdfPath());
		return 1;
	}

	/**
	 * @param int    $withpicto  1 to add the picto
	 * @param string $option     Unused
	 * @param int    $notooltip  Unused
	 * @return string Link to the card
	 */
	public function getNomUrl($withpicto = 0, $option = '', $notooltip = 0)
	{
		$url = dol_buildpath('/dolifisc/card.php', 1).'?id='.((int) $this->id);
		$out = '<a href="'.dol_escape_htmltag($url).'">';
		if ($withpicto) {
			$out .= img_picto('', $this->picto, 'class="pictofixedwidth"');
		}
		return $out.dol_escape_htmltag((string) $this->ref).'</a>';
	}

	/**
	 * @param int $mode Display mode
	 * @return string Badge of the status
	 */
	public function getLibStatut($mode = 0)
	{
		return $this->LibStatut((int) $this->status, $mode);
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 * @param int $status Status
	 * @param int $mode   Display mode
	 * @return string
	 */
	public function LibStatut($status, $mode = 0)
	{
		// phpcs:enable
		global $langs;

		$labels = array(self::STATUS_DRAFT => 'DoliFiscStatusDraft', self::STATUS_VALIDATED => 'DoliFiscStatusValidated', self::STATUS_FILED => 'DoliFiscStatusFiled');
		$classes = array(self::STATUS_DRAFT => 'status0', self::STATUS_VALIDATED => 'status1', self::STATUS_FILED => 'status4');
		$label = $langs->transnoentitiesnoconv($labels[$status] ?? 'Unknown');
		return dolGetStatus($label, $label, '', $classes[$status] ?? 'status0', $mode);
	}
}
