<?php
/*
 * DoliFisc lab: CA3 of 2026-02 and 2026-03 computed from the data of seed.php, checked box by box against
 * values computed by hand, the life cycle of a declaration, then the other forms and the carry overs between them.
 *
 * Usage:  dev/tests/run.sh integration   (after "seed"). Deletes the declarations of the lab first.
 */

require __DIR__.'/lib/lab.php';

require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
dol_include_once('/dolifisc/class/declaration.class.php');
dol_include_once('/dolifisc/class/consistency.class.php');
$langs->load('dolifisc@dolifisc');
$conf->setValues($db);
$user->clearrights();
$user->loadRights('', 1);

// Child process of the concurrent creation test: waits for the start signal, creates, prints the outcome
if (($argv[1] ?? '') === '--create') {
	$object = new DoliFiscDeclaration($db);
	$object->form_code = 'CA3';
	$object->period_start = $argv[2];
	$object->period_end = $argv[3];
	while (microtime(true) < (float) $argv[4]) {
		usleep(1000);
	}
	echo $object->create($user) > 0 ? 'created' : $object->error;
	exit(0);
}

// Fixed settings: the expected values depend on them
foreach (array('DOLIFISC_MAPPING_RULES' => '', 'TAX_MODE_SELL_PRODUCT' => 'invoice', 'TAX_MODE_SELL_SERVICE' => 'payment', 'TAX_MODE_BUY_PRODUCT' => 'invoice', 'TAX_MODE_BUY_SERVICE' => 'payment') as $name => $value) {
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	dolibarr_set_const($db, $name, $value, 'chaine', 0, '', $conf->entity);
}
$db->query("DELETE FROM ".$db->prefix()."dolifisc_declaration_line");
$db->query("DELETE FROM ".$db->prefix()."dolifisc_declaration");
if (is_dir($conf->dolifisc->dir_output)) {
	foreach (glob($conf->dolifisc->dir_output.'/*', GLOB_ONLYDIR) as $directory) {
		dol_delete_dir_recursive($directory);
	}
}

function declaration($start, $end, $form = 'CA3')
{
	global $db, $user;
	$object = new DoliFiscDeclaration($db);
	$object->form_code = $form;
	$object->period_start = $start;
	$object->period_end = $end;
	check($object->create($user) > 0, 'create '.$start.' '.$object->error);
	$object->fetch($object->id);
	return $object;
}

/**
 * Every amount box of the declaration must hold the expected value, 0 when not listed.
 */
function boxes($object, array $expected, $label)
{
	$wrong = array();
	foreach ($object->getForm()->getFields() as $key => $field) {
		if ($field['type'] !== 'amount') {
			continue;
		}
		$want = $expected[$key] ?? 0;
		$got = $object->computed['values'][$key] ?? null;
		if ($got !== $want) {
			$wrong[] = $key.' attendu '.$want.', obtenu '.var_export($got, true);
		}
	}
	check(!$wrong, $label.' : '.implode(' ; ', $wrong));
}

// February: one purchase of goods, 100 excl. tax at 20 %. The service sale of 10/02 is not paid in February.
$february = declaration('2026-02-01', '2026-02-28');
same('CA3-2026-02', $february->ref, 'reference of February');
boxes($february, array('20' => 20, '23' => 20, '25' => 20, '27' => 20), 'February boxes');
same(20.0, $february->credit_amount, 'February credit');

// March before February is validated: no carry over yet
$march = declaration('2026-03-01', '2026-03-31');
same(0, $march->computed['values']['22'], 'no carry over from a draft');

check($february->validate($user) > 0, 'validate February '.$february->error);
$march->fetch($march->id);
$codes = array_column($march->blockingErrors(), 'code');
check(in_array('CarryOverOutdated', $codes, true), 'March must be recalculated after the validation of February');
same(-1, $march->validate($user), 'validation of an outdated March is refused');
check($march->calculate($user) > 0, 'recalculate March '.$march->error);
$march->fetch($march->id);

/*
 * March, computed by hand.
 * Sales: A1 = 1000 (20 %) + 800 (500 at 10 %, 200 at 5.5 %, 100 at 2.1 %) + 1000 (service of 2000, half paid)
 *             + 300 (deposit paid) = 3100 ; unpaid service of 600: nothing.
 *        Credit note of 100: B5, its VAT of 20 on lines 21 and 21c.
 *        F2 = 3000 (goods to Germany), E1 = 4000 (goods to the USA), E2 = 700 (service to Belgium).
 * Reverse charge: B2 = 1000 (goods from Italy), A3 = 500 (Irish service), A4 = 800 (goods from China),
 *        A2 = 1500 (subcontracting, paid). All at the default rate of 20 %.
 * Line 08: base 1000 + 1000 + 300 + 1000 + 500 + 1500 = 5300, VAT 1060. Line I1: 800 / 160.
 *        9B 500/50, 09 200/11, T6 100/2 (2.10).
 * Line 15: VAT of the supplier credit note = 10. Line 16 = 1060 + 50 + 11 + 2 + 160 + 10 = 1293.
 * Deductible: line 19 = asset 200 ; line 20 = 100 (goods) + 80 (paid service) + 200 (Italy) + 100 (Ireland)
 *        + 160 (China) + 300 (subcontracting) + 20 (expense report) = 960 ; line 21 = 20 ; line 22 = 20.
 *        Unpaid service of 300: nothing. Line 23 = 200 + 960 + 20 + 20 = 1200. Due = 1293 - 1200 = 93.
 */
$expected = array(
	'A1' => 3100, 'A2' => 1500, 'A3' => 500, 'A4' => 800, 'B2' => 1000, 'B5' => 100, 'E1' => 4000, 'E2' => 700, 'F2' => 3000,
	'08_B' => 5300, '08_T' => 1060, '9B_B' => 500, '9B_T' => 50, '09_B' => 200, '09_T' => 11, 'T6_B' => 100, 'T6_T' => 2,
	'I1_B' => 800, 'I1_T' => 160, '15' => 10, '16' => 1293, '17' => 200, '19' => 200, '20' => 960, '21' => 20, '21c' => 20,
	'22' => 20, '23' => 1200, '24' => 160, 'TD' => 93, '28' => 93, '32' => 93
);
boxes($march, $expected, 'March boxes');
same(93.0, $march->amount_due, 'March amount due');
same(0.0, $march->credit_amount, 'March credit');
same(0, $march->computed['values']['0010'], 'not a nil declaration');
same(array(), $march->blockingErrors(), 'no blocking error');

$anomalies = array_map(static function ($a) {
	return $a['level'].':'.$a['code'].':'.$a['source_ref'];
}, $march->computed['anomalies']);
same(array('info:DraftInvoices:1'), $anomalies, 'March anomalies');

// Credit notes whose lines are stored positive (Dolibarr setup dependent) give the same boxes
$flip = static function () use ($db) {
	$p = $db->prefix();
	$totals = array();
	foreach (array(array('facture', 'facturedet', 'fk_facture', 'total_tva', '2026-03-10'), array('facture_fourn', 'facture_fourn_det', 'fk_facture_fourn', 'tva', '2026-03-20')) as $t) {
		$where = " WHERE type = 2 AND datef = '".$t[4]."'";
		$db->query("UPDATE ".$p.$t[1]." SET total_ht = -total_ht, ".$t[3]." = -".$t[3].", total_ttc = -total_ttc WHERE ".$t[2]." IN (SELECT rowid FROM ".$p.$t[0].$where.")");
		$db->query("UPDATE ".$p.$t[0]." SET total_ht = -total_ht, total_tva = -total_tva, total_ttc = -total_ttc".$where);
		$totals[] = (float) $db->fetch_object($db->query("SELECT total_ht FROM ".$p.$t[0].$where))->total_ht;
	}
	return $totals;
};
same(array(100.0, 50.0), $flip(), 'credit notes turned positive');
check($march->calculate($user) > 0, 'recalculate with positive credit notes');
$march->fetch($march->id);
boxes($march, $expected, 'March boxes with credit notes stored positive');
same(array(-100.0, -50.0), $flip(), 'credit notes restored');
check($march->calculate($user) > 0, 'recalculate after the restore');
$march->fetch($march->id);

// Audit trail
$sum = 0.0;
$lines = $march->getLines('A1');
foreach ($lines as $line) {
	$sum += (float) $line->base_ht;
}
same(6, count($lines), 'documents lines behind A1');
same(3100.0, round($sum, 2), 'detail of A1 adds up');

// Comparison with the books: one sales entry on a VAT account of March (shown to accounting users only, see http_test.py)
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
$activation = activateModule('modAccounting');
check(empty($activation['errors']), 'activate the accounting module');
$conf->setValues($db);
$db->query("DELETE FROM ".$db->prefix()."accounting_bookkeeping WHERE doc_ref = 'DFT-CONSISTENCY'");
check((bool) $db->query("INSERT INTO ".$db->prefix()."accounting_bookkeeping (entity, piece_num, doc_date, doc_type, doc_ref, fk_doc, fk_docdet, numero_compte, label_compte, label_operation, debit, credit, montant, sens, fk_user_author, code_journal, date_creation) VALUES (".((int) $conf->entity).", 999001, '2026-03-15', 'customer_invoice', 'DFT-CONSISTENCY', 0, 0, '445710', 'TVA', 'DFT', 0, 100, 100, 'C', ".((int) $user->id).", 'VT', '".$db->idate(dol_now())."')"), 'bookkeeping entry '.$db->lasterror());
same(100.0, DoliFiscConsistency::check($db, $march)['collected']['books'] ?? null, 'VAT collected according to the books');

// Debit basis for services: the unpaid services count, the partially paid one of February does not
dolibarr_set_const($db, 'TAX_MODE_SELL_SERVICE', 'invoice', 'chaine', 0, '', $conf->entity);
check($march->calculate($user) > 0, 'recalculate on debits');
same(3100 - 1000 + 600, $march->computed['values']['A1'], 'A1 with services on the invoice date');
dolibarr_set_const($db, 'TAX_MODE_SELL_SERVICE', 'payment', 'chaine', 0, '', $conf->entity);
check($march->calculate($user) > 0, 'recalculate on payments');
same(3100, $march->computed['values']['A1'], 'A1 back on payments');

// Mapping rules: the asset account forced to "other goods and services"
dolibarr_set_const($db, 'DOLIFISC_MAPPING_RULES', json_encode(array(array('direction' => 'purchase', 'type' => 'account', 'value' => '2183', 'target' => 'deduct_other'))), 'chaine', 0, '', $conf->entity);
check($march->calculate($user) > 0, 'recalculate with a rule');
same(0, $march->computed['values']['19'], 'rule: nothing left on line 19');
same(1160, $march->computed['values']['20'], 'rule: asset moved to line 20');
dolibarr_set_const($db, 'DOLIFISC_MAPPING_RULES', '', 'chaine', 0, '', $conf->entity);
check($march->calculate($user) > 0, 'recalculate without rule');

// Manual entries
check($march->saveManual($user, array('29' => '1 234', '22A' => '95')) > 0, 'manual entries');
same(1234, $march->computed['values']['29'], 'manual value of line 29');
same(93 + 1234, $march->computed['values']['32'], 'total follows the manual entry');
same(-1, $march->saveManual($user, array('29' => '-5')), 'negative entry refused');
check($march->saveManual($user, array('26' => '500', '29' => '', '22A' => '')) > 0, 'refund request without credit is stored');
$codes = array_column($march->blockingErrors(), 'code');
check(in_array('RefundBelowThreshold', $codes, true) && in_array('RefundAboveCredit', $codes, true), 'refund errors block');
same(-1, $march->validate($user), 'blocked validation');
check($march->saveManual($user, array('26' => '')) > 0, 'remove the entry');
$march->fetch($march->id);
boxes($march, $expected, 'March boxes after removing the entries');

// Life cycle
same(-1, $march->unvalidate($user), 'a draft cannot be unvalidated');
same(-1, $march->setFiled($user, '2026-04-10'), 'a draft cannot be filed');
check($march->validate($user) > 0, 'validate March '.$march->error);
same(DoliFiscDeclaration::STATUS_VALIDATED, $march->status, 'validated');
same(-1, $march->calculate($user), 'a validated declaration is not recalculated');
same(-1, $march->saveManual($user, array('29' => '5')), 'a validated declaration is not modified');
same(-1, $march->delete(), 'a validated declaration is not deleted');
check($march->unvalidate($user) > 0, 'unvalidate');
check($march->validate($user) > 0, 'validate again');

/*
 * Accounting entry of March, at the declared amounts: gross VAT of 1293 = 523 collected (460 on line 08, 50 on 9B, 11
 * on 09, 2 on T6) + 760 self-assessed (Italy 200, Ireland 100, subcontracting 300, China 160) + 10 on line 15.
 */
$p = $db->prefix();
$accounts = array('44571' => 'TVA collectée', '4452' => 'TVA intracommunautaire', '44566' => 'TVA déductible', '44567' => 'Crédit de TVA', '44551' => 'TVA à décaisser');
foreach ($accounts as $number => $name) {
	$db->query("DELETE FROM ".$p."accounting_account WHERE account_number = '".$number."' AND entity = ".((int) $conf->entity));
}
$db->query("DELETE FROM ".$p."accounting_bookkeeping WHERE doc_type = '".DoliFiscEntries::DOC_TYPE."'");
$db->query("DELETE FROM ".$p."accounting_fiscalyear WHERE entity = ".((int) $conf->entity));
$codes = static function () use ($db, $march) {
	return array_column((new DoliFiscEntries($db, $march))->prepare()['errors'], 'code');
};
same(array('EntriesAccount', 'EntriesAccount', 'EntriesAccount', 'EntriesAccount', 'EntriesAccount', 'EntriesPeriod'), $codes(), 'no account, no accounting period');
same(-1, $march->createEntries($user), 'entry refused without accounts');
same('DoliFiscErrorEntriesBlocked', $march->error, 'error of the refused entry');
foreach ($accounts as $number => $name) {
	check((bool) $db->query("INSERT INTO ".$p."accounting_account (entity, datec, fk_pcg_version, pcg_type, account_number, account_parent, label, fk_accounting_category, active) SELECT ".((int) $conf->entity).", '".$db->idate(dol_now())."', pcg_version, 'THIRDPARTY', '".$number."', 0, '".$db->escape($name)."', 0, 1 FROM ".$p."accounting_system WHERE rowid = ".getDolGlobalInt('CHARTOFACCOUNTS')), 'account '.$number.' '.$db->lasterror());
}
check((bool) $db->query("INSERT INTO ".$p."accounting_fiscalyear (label, date_start, date_end, statut, entity, datec, fk_user_author) VALUES ('DFT-2026', '2026-01-01', '2026-12-31', 0, ".((int) $conf->entity).", '".$db->idate(dol_now())."', ".((int) $user->id).")"), 'accounting period '.$db->lasterror());
(new BookKeeping($db))->loadFiscalPeriods(true);
same(array(), $codes(), 'nothing forbids the entry');
check($march->createEntries($user) > 0, 'create the entry '.$march->error);
$posted = (new DoliFiscEntries($db, $march))->fetchLines();
$moves = array();
foreach ($posted as $line) {
	$moves[] = $line->numero_compte.' '.(float) $line->debit.' '.(float) $line->credit;
	same('OD', $line->code_journal, 'journal of the entry');
	same('2026-03-31', substr($line->doc_date, 0, 10), 'date of the entry');
}
sort($moves);
same(array('4452 760 0', '44551 0 93', '44566 0 200', '44566 0 960', '44566 10 0', '44567 0 20', '44571 0 20', '44571 523 0'), $moves, 'lines of the entry');
same(1, count(array_unique(array_column($posted, 'piece_num'))), 'one piece');
same(100.0, DoliFiscConsistency::check($db, $march)['collected']['books'] ?? null, 'the entry is not among the movements compared');
same(-1, $march->createEntries($user), 'second entry refused');
same('DoliFiscErrorEntriesExist', $march->error, 'error of the second entry');
same(-1, $march->unvalidate($user), 'not unvalidated while its entry exists');
same('DoliFiscErrorEntriesExist', $march->error, 'error of the refused unvalidation');
$march->fetch($march->id);
same(DoliFiscDeclaration::STATUS_VALIDATED, $march->status, 'still validated');

// A validated or lettered line, or a closed accounting period, keeps the whole entry
$one = (int) $posted[0]->rowid;
$db->query("UPDATE ".$p."accounting_bookkeeping SET date_validated = '".$db->idate(dol_now())."' WHERE rowid = ".$one);
same(-1, $march->deleteEntries(), 'entry with a validated line not deleted');
same('DoliFiscErrorEntriesLocked', $march->error, 'error of the refused deletion');
same(8, count((new DoliFiscEntries($db, $march))->fetchLines()), 'no line deleted');
$db->query("UPDATE ".$p."accounting_bookkeeping SET date_validated = NULL, lettering_code = 'AAA' WHERE rowid = ".$one);
same(-1, $march->deleteEntries(), 'entry with a lettered line not deleted');
$db->query("UPDATE ".$p."accounting_bookkeeping SET lettering_code = NULL WHERE rowid = ".$one);
$db->query("UPDATE ".$p."accounting_fiscalyear SET statut = 1 WHERE label = 'DFT-2026'");
(new BookKeeping($db))->loadFiscalPeriods(true);
same(-1, $march->deleteEntries(), 'entry of a closed period not deleted');
same(8, count((new DoliFiscEntries($db, $march))->fetchLines()), 'no line deleted in a closed period');
$db->query("UPDATE ".$p."accounting_fiscalyear SET statut = 0 WHERE label = 'DFT-2026'");
(new BookKeeping($db))->loadFiscalPeriods(true);
check($march->deleteEntries() > 0, 'delete the entry '.$march->error);
same(array(), (new DoliFiscEntries($db, $march))->fetchLines(), 'entry deleted');
same(-1, $march->deleteEntries(), 'nothing left to delete');
check($march->unvalidate($user) > 0, 'unvalidate once the entry is deleted');
same(-1, $march->createEntries($user), 'no entry of a draft');
same('DoliFiscErrorEntriesDraft', $march->error, 'error of the entry of a draft');
check($march->validate($user) > 0, 'validate a third time');

// February: the credit to carry over
$moves = array();
foreach ((new DoliFiscEntries($db, $february))->prepare()['lines'] as $line) {
	$moves[] = $line['account'].' '.$line['debit'].' '.$line['credit'];
}
same(array('44566 0 20', '44567 20 0'), $moves, 'entry of a credit');

same(-1, $march->setFiled($user, '2026-13-40'), 'invalid filing date');
check($march->setFiled($user, '2026-04-10') > 0, 'mark as filed');
$march->fetch($march->id);
same(DoliFiscDeclaration::STATUS_FILED, $march->status, 'filed');
same('2026-04-10', $march->date_filed, 'filing date');
same(-1, $march->delete(), 'a filed declaration is not deleted');
same(-1, $march->unvalidate($user), 'a filed declaration is not unvalidated');

// A second declaration of the same period gets a suffix and can be deleted as a draft
$second = declaration('2026-03-01', '2026-03-31');
same('CA3-2026-03-2', $second->ref, 'second reference');
check($second->delete() > 0, 'delete a draft');
same(0, (new DoliFiscDeclaration($db))->fetch($second->id), 'deleted');

// Quarter: February and March purchases and sales add up; the February service paid in March counts once
$quarter = declaration('2026-01-01', '2026-03-31');
same('CA3-2026-T1', $quarter->ref, 'quarterly reference');
same(3100, $quarter->computed['values']['A1'], 'quarterly A1');
same(980, $quarter->computed['values']['20'], 'quarterly line 20 (960 + 20)');
check($quarter->delete() > 0, 'delete the quarter');

/*
 * April: 1000 less the March deposit used as a line (700), 500 whose credit note line is not counted again
 * (500), two deposits paid (200 + 100). The unpaid service invoice, and its deposit line, give nothing.
 * May: service of 600 less its deposit of 200, half paid (200) ; invoice of 600 partly settled by a deposit
 * of 100 used as a payment (500).
 */
$april = declaration('2026-04-01', '2026-04-30');
boxes($april, array('A1' => 1500, '08_B' => 1500, '08_T' => 300, '16' => 300, 'TD' => 300, '28' => 300, '32' => 300), 'April boxes');
check($april->delete() > 0, 'delete April');
$may = declaration('2026-05-01', '2026-05-31');
boxes($may, array('A1' => 700, '08_B' => 700, '08_T' => 140, '16' => 140, 'TD' => 140, '28' => 140, '32' => 140), 'May boxes');
check($may->delete() > 0, 'delete May');

// A period without anything is a nil declaration
$nil = declaration('2026-07-01', '2026-07-31');
same(1, $nil->computed['values']['0010'], 'nil box ticked');
check($nil->delete() > 0, 'delete the nil declaration');

/*
 * 3310-A of July, filled by hand: 1 % of 10000 and 3 acts at 14.89 (44.67): 145. Taken over on line 29 of
 * the CA3 of the same period once validated.
 */
$annex = declaration('2026-07-01', '2026-07-31', '3310A');
same('3310A-2026-07', $annex->ref, 'reference of the annex');
check($annex->saveManual($user, array('47_B' => '10 000', '64_N' => '3')) > 0, 'entries of the annex '.$annex->error);
same(145.0, (float) $annex->amount_due, 'total of the annex');
$july = declaration('2026-07-01', '2026-07-31');
same(0, $july->computed['values']['29'], 'a draft annex is not taken over');
check($july->hasDraftSources(), 'the draft annex is signalled');
check($annex->validate($user) > 0, 'validate the annex '.$annex->error);
check($july->calculate($user) > 0, 'recalculate July');
same(145, $july->computed['values']['29'], 'line 29 from the annex');
same(145, $july->computed['values']['32'], 'July total to pay');

/*
 * CA12 of a short first fiscal year, March 2026 alone, from the data of the March CA3. The import of 800 has
 * no line in the simplified regime: neither its tax nor its deduction (160) is taken.
 * 5A = 2300 of sales + 1000 of Italian goods = 3300 / 660 ; 6C 500/50 ; 06 200/11 ; 09 100/2 ;
 * AC 500/100 (Irish service) ; 13 1500/300 (subcontracting). 16 = 1123. 18 = 10 ; 19 = 1133.
 * 20 = 960 - 160 = 800 ; 23 = 200 ; 25 = 20 (sales credit note). 26 = 1020. 28 = 33 = 56 = 113.
 * 57 = 16 - 22 = 323.
 */
$march12 = declaration('2026-03-01', '2026-03-31', 'CA12');
boxes($march12, array(
	'02' => 4000, '03' => 700, '04' => 3000, '5A_B' => 3300, '5A_T' => 660, '6C_B' => 500, '6C_T' => 50, '06_B' => 200, '06_T' => 11,
	'09_B' => 100, '09_T' => 2, 'AC_B' => 500, 'AC_T' => 100, '13_B' => 1500, '13_T' => 300, '16' => 1123, '18' => 10, '19' => 1133,
	'20' => 800, '22' => 800, '23' => 200, '25' => 20, '26' => 1020, '28' => 113, '33' => 113, '49' => 0, '54' => 113, '56' => 113, '57' => 323
), 'CA12 of March');
$codes = array_column($march12->computed['anomalies'], 'code');
check(in_array('ImportNotSimplified', $codes, true), 'import signalled on the CA12');

// CA12A of the same month: the import has its own line, 15 = 1293 as the CA3, 21 = 1180, 23 = 113
$farm = declaration('2026-03-01', '2026-03-31', 'CA12A');
boxes($farm, array(
	'01' => 4000, '02' => 700, '03' => 3000, '04_B' => 2300, '04_T' => 460, '5A_B' => 500, '5A_T' => 50, '5C_B' => 200, '5C_T' => 11,
	'09_B' => 100, '09_T' => 2, 'I1_B' => 800, 'I1_T' => 160, '9C_B' => 500, '9C_T' => 100, '12_B' => 1500, '12_T' => 300,
	'13_B' => 1000, '13_T' => 200, '14' => 10, '15' => 1293, '17' => 200, '18' => 960, '20' => 20, '21' => 1180, '23' => 113, '28' => 113,
	'39' => 113, '41' => 113
), 'CA12A of March');
check($farm->delete() > 0, 'delete the CA12A');

// Base of the instalments forced to 4000, then December instalment: 40 % = 1600
check($march12->saveManual($user, array('57' => '4000')) > 0, 'manual base of the instalments');
check($march12->validate($user) > 0, 'validate the CA12 '.$march12->error);
$instalment = declaration('2026-07-01', '2026-12-31', '3514');
same('3514-2026-S2', $instalment->ref, 'reference of the instalment');
same(1600, $instalment->computed['values']['01'], '40 % of the base');
same(1600, $instalment->computed['values']['03'], 'instalment to pay');
check($instalment->validate($user) > 0, 'validate the instalment '.$instalment->error);

/*
 * CA12 of April to December: sales of 2200 (April 1500, May 700) / 440. Instalment of December 1600 on 30.
 * 34 = 1600 - 440 = 1160 = 35. Refund of 1000 asked: 49 = 1160, 50 = 1000, 51 = 160.
 */
$annual = declaration('2026-04-01', '2026-12-31', 'CA12');
same(1600, $annual->computed['values']['30A2_P'], 'December instalment taken over');
same(0, $annual->computed['values']['30A1_P'], 'no July instalment');
same('2026', $annual->computed['values']['58D'], 'year of the December instalment');
same('', $annual->computed['values']['58J'], 'no July year');
check($annual->saveManual($user, array('VII_d' => '1 000')) > 0, 'refund asked '.$annual->error);
boxes($annual, array(
	'5A_B' => 2200, '5A_T' => 440, '16' => 440, '19' => 440, '28' => 440, '30A2_P' => 1600, '30T1' => 1600, '30' => 1600, '34' => 1160,
	'35' => 1160, 'VII_b' => 1160, 'VII_c' => 1160, 'VII_d' => 1000, 'VII_e' => 160, '49' => 1160, '50' => 1000, '51' => 160, '57' => 440
), 'CA12 of April to December');
same(1160.0, (float) $annual->credit_amount, 'CA12 credit');
check($annual->validate($user) > 0, 'validate the second CA12 '.$annual->error);

$request = declaration('2026-04-01', '2026-12-31', '3519');
same(1000, $request->computed['values']['R'], 'refund taken from frame VII');
same(array('RefundOnAnnualReturn'), array_column($request->getForm()->carryWarnings($request->computed['carry']), 'code'), 'warning of the annual regime');
same(array(), $request->blockingErrors(), 'refund request valid');
check($request->validate($user) > 0, 'validate the request '.$request->error);

// The next CA12 takes the credit carried forward
$next = declaration('2027-01-01', '2027-12-31', 'CA12');
same(160, $next->computed['values']['24'], 'credit of the previous CA12 carried over');
check($next->delete() > 0, 'delete the 2027 draft');

// Periods refused
$wrong = new DoliFiscDeclaration($db);
$wrong->form_code = '3514';
$wrong->period_start = '2026-03-01';
$wrong->period_end = '2026-08-31';
same(-1, $wrong->create($user), 'an instalment period is a civil semester');
same('DoliFiscErrorSemester', $wrong->error, 'semester error');
$wrong->form_code = 'CA12';
$wrong->period_start = '2024-01-01';
$wrong->period_end = '2026-12-31';
same(-1, $wrong->create($user), 'a fiscal year of three years is refused');
same('DoliFiscErrorFiscalYear', $wrong->error, 'fiscal year error');

/*
 * Integrity: no accidental second draft, no change from an outdated object, a validated declaration is frozen.
 */
$draft = declaration('2026-10-01', '2026-10-31');
$again = new DoliFiscDeclaration($db);
$again->form_code = 'CA3';
$again->period_start = '2026-10-01';
$again->period_end = '2026-10-31';
same(-1, $again->create($user), 'a second draft of the same period is refused');
same('DoliFiscErrorDraftExists', $again->error, 'draft exists');
same(array($draft->ref), $again->errors, 'the existing draft is named');

// Amounts typed with decimals: rounded, and told
check($draft->saveManual($user, array('29' => '1 234,6', '22A' => '95')) > 0, 'decimal entry '.$draft->error);
same(array(array('field' => '29', 'typed' => '1 234,6', 'value' => 1235)), $draft->rounded, 'the rounding is reported');
check($draft->saveManual($user, array('29' => '', '22A' => '')) > 0, 'remove the entries');
same(array(), $draft->rounded, 'nothing rounded');

// Two objects of the same draft: one validates, the other still believes in a draft
$stale = new DoliFiscDeclaration($db);
$stale->fetch($draft->id);
check($draft->validate($user) > 0, 'validate October '.$draft->error);
foreach (array('calculate', 'saveManual', 'validate', 'delete') as $method) {
	$stale->error = '';
	$arguments = array('calculate' => array($user), 'saveManual' => array($user, array('29' => '5')), 'validate' => array($user), 'delete' => array());
	same(-1, $stale->$method(...$arguments[$method]), 'outdated draft: '.$method.' refused');
	same('DoliFiscErrorConcurrent', $stale->error, 'outdated draft: '.$method.' error');
}
$draft->fetch($draft->id);
same(DoliFiscDeclaration::STATUS_VALIDATED, $draft->status, 'still validated');
same(0, $draft->computed['values']['29'], 'values unchanged');

// The deadline no longer follows the setup
$deadline = $draft->deadline();
$day = getDolGlobalString('DOLIFISC_DEADLINE_DAY', '15');
$otherDay = $day === '24' ? '23' : '24';
dolibarr_set_const($db, 'DOLIFISC_DEADLINE_DAY', $otherDay, 'chaine', 0, '', $conf->entity);
$conf->setValues($db);
same($deadline, $draft->deadline(), 'frozen deadline');

// An amending return follows the validated one; once it exists, no further draft
$amending = declaration('2026-10-01', '2026-10-31');
same('CA3-2026-10-2', $amending->ref, 'reference of the amending return');
check($amending->delete() > 0, 'delete the amending draft');

// Outdated validated object: the declaration has been unvalidated meanwhile
$stale->fetch($draft->id);
check($draft->unvalidate($user) > 0, 'unvalidate October '.$draft->error);
same(-1, $stale->setFiled($user, '2026-11-10'), 'outdated validated object: filing refused');
same('DoliFiscErrorConcurrent', $stale->error, 'outdated filing error');
same(-1, $stale->unvalidate($user), 'outdated validated object: unvalidation refused');
check($draft->deadline() !== $deadline && substr($draft->deadline(), 8, 2) >= '23', 'a draft follows the setup again: '.$draft->deadline());
dolibarr_set_const($db, 'DOLIFISC_DEADLINE_DAY', $day, 'chaine', 0, '', $conf->entity);
$conf->setValues($db);

// The list reads no calculation data
$list = (new DoliFiscDeclaration($db))->fetchList(array('starts' => array('2026-10-01')));
same(array($draft->ref), array_column($list, 'ref'), 'list filtered on the period start');
same(array(), $list[0]->computed, 'list without the JSON columns');
check(in_array(2026, (new DoliFiscDeclaration($db))->periodYears(), true), 'years of the declarations');
check($draft->delete() > 0, 'delete October');

// An unknown form in the database is an error message, not a fatal error
check((bool) $db->query("INSERT INTO ".$db->prefix()."dolifisc_declaration (entity, ref, form_code, period_start, period_end, status, date_creation, fk_user_creat) VALUES (".((int) $conf->entity).", 'ZZZ-TEST', 'ZZZ', '2026-10-01', '2026-10-31', 0, '".$db->idate(dol_now())."', ".((int) $user->id).")"), 'insert an unknown form');
$unknown = new DoliFiscDeclaration($db);
same(-1, $unknown->fetch(0, 'ZZZ-TEST'), 'unknown form refused');
same('DoliFiscErrorUnknownForm', $unknown->error, 'unknown form error');
$db->query("DELETE FROM ".$db->prefix()."dolifisc_declaration WHERE ref = 'ZZZ-TEST'");

// Simultaneous creations of the same period leave exactly one draft
for ($round = 0; $round < 3; $round++) {
	$at = sprintf('%.4F', microtime(true) + 2);
	$processes = array();
	$pipes = array();
	for ($i = 0; $i < 4; $i++) {
		$processes[$i] = proc_open(array(PHP_BINARY, __FILE__, '--create', '2026-11-01', '2026-11-30', $at), array(1 => array('pipe', 'w')), $pipes[$i]);
	}
	$outcomes = array();
	foreach ($processes as $i => $process) {
		$outcomes[] = trim((string) stream_get_contents($pipes[$i][1]));
		proc_close($process);
	}
	$count = (int) $db->fetch_object($db->query("SELECT COUNT(*) as nb FROM ".$db->prefix()."dolifisc_declaration WHERE period_start = '2026-11-01'"))->nb;
	same(1, $count, 'one draft after simultaneous creations: '.implode(', ', $outcomes));
	check(!array_diff($outcomes, array('created', 'DoliFiscErrorDraftExists', 'DoliFiscErrorRefTaken', 'DoliFiscErrorDatabase')), 'outcomes: '.implode(', ', $outcomes));
	$db->query("DELETE FROM ".$db->prefix()."dolifisc_declaration_line WHERE fk_declaration IN (SELECT rowid FROM ".$db->prefix()."dolifisc_declaration WHERE period_start = '2026-11-01')");
	$db->query("DELETE FROM ".$db->prefix()."dolifisc_declaration WHERE period_start = '2026-11-01'");
}

// Every form can be prepared
foreach (DoliFiscForms::codes() as $code) {
	$any = $code === '3514' ? declaration('2026-01-01', '2026-06-30', $code) : declaration('2026-08-01', '2026-08-31', $code);
	check($any->delete() > 0, 'delete the draft of '.$code);
}

finish();
