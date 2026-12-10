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
 * Accounting entry of a declaration: preview, then lines of the ledger.
 */

$res = 0;
if (!empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
	$res = @include str_replace('..', '', $_SERVER['CONTEXT_DOCUMENT_ROOT']).'/main.inc.php';
}
if (!$res && file_exists('../main.inc.php')) {
	$res = @include '../main.inc.php';
}
if (!$res && file_exists('../../main.inc.php')) {
	$res = @include '../../main.inc.php';
}
if (!$res) {
	die('Include of main fails');
}
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/accounting.lib.php';
dol_include_once('/dolifisc/class/declaration.class.php');
dol_include_once('/dolifisc/lib/dolifisc.lib.php');

$langs->loadLangs(array('dolifisc@dolifisc', 'accountancy', 'compta'));

$action = GETPOST('action', 'aZ09');

dolifiscRestrict('lire');

$object = new DoliFiscDeclaration($db);
$result = GETPOSTINT('id') > 0 ? $object->fetch(GETPOSTINT('id')) : 0;
if ($result < 0) {
	dolifiscFatalError($object->error);
}
if ($result === 0) {
	accessforbidden($langs->trans('DoliFiscNotFound'), 0, 0, 1);
}
// The ledger is accounting data
if (!DoliFiscEntries::isAvailable($object) || !$user->hasRight('accounting', 'mouvements', 'lire')) {
	accessforbidden();
}
$self = dol_buildpath('/dolifisc/entries.php', 1).'?id='.((int) $object->id);
$permCreate = $user->hasRight('dolifisc', 'valider') && $user->hasRight('accounting', 'mouvements', 'creer');
$permDelete = $user->hasRight('dolifisc', 'valider') && $user->hasRight('accounting', 'mouvements', 'supprimer');

/*
 * Actions
 */

if ($action === 'createentries' || ($action === 'confirm_deleteentries' && GETPOST('confirm', 'alpha') === 'yes')) {
	$isCreation = $action === 'createentries';
	if (!($isCreation ? $permCreate : $permDelete)) {
		accessforbidden();
	}
	dolifiscCheckToken();
	$done = $isCreation ? $object->createEntries($user) : $object->deleteEntries();
	if ($done > 0) {
		setEventMessages($langs->trans($isCreation ? 'DoliFiscEntriesCreated' : 'DoliFiscEntriesDeleted'), null);
	} else {
		setEventMessages($langs->trans($object->error), null, 'errors');
	}
	header('Location: '.$self);
	exit;
}

/*
 * View
 */

$entries = new DoliFiscEntries($db, $object);
try {
	$posted = $entries->fetchLines();
	$prepared = $posted ? array('lines' => array(), 'errors' => array()) : $entries->prepare();
} catch (RuntimeException $exception) {
	dolifiscFatalError('DoliFiscErrorDatabase');
}
$isDraft = (int) $object->status === DoliFiscDeclaration::STATUS_DRAFT;

$form = new Form($db);
llxHeader('', $langs->trans('DoliFiscTabEntries'), '', '', 0, 0, '', '', '', 'mod-dolifisc page-entries');

print dol_get_fiche_head(dolifiscDeclarationPrepareHead($object), 'entries', $langs->trans('DoliFiscDeclaration'), -1, $object->picto);
if ($action === 'deleteentries' && $permDelete && $posted) {
	print $form->formconfirm($self, $langs->trans('DoliFiscDeleteEntries'), $langs->trans('DoliFiscConfirmDeleteEntries'), 'confirm_deleteentries', '', 0, 1);
}
$linkback = '<a href="'.dol_buildpath('/dolifisc/index.php', 1).'">'.$langs->trans('BackToList').'</a>';
dol_banner_tab($object, 'id', $linkback, 0, 'rowid', 'ref');
print dol_get_fiche_end();

// Lines to display: the ones of the ledger, else the ones to write
$rows = array();
foreach ($posted as $line) {
	$rows[] = array('account' => (string) $line->numero_compte, 'account_label' => (string) $line->label_compte, 'label' => (string) $line->label_operation, 'debit' => (float) $line->debit, 'credit' => (float) $line->credit);
}
if (!$posted) {
	$rows = $prepared['lines'];
}

if ($posted) {
	$locked = $entries->isLocked($posted);
	print load_fiche_titre($langs->trans('DoliFiscEntriesPosted'), '', '');
	$pieces = array();
	foreach ($posted as $line) {
		$pieces[(int) $line->piece_num] = '<a href="'.DOL_URL_ROOT.'/accountancy/bookkeeping/card.php?piece_num='.((int) $line->piece_num).'">'.((int) $line->piece_num).'</a>';
	}
	print '<div class="marginbottomonly">'.$langs->trans('DoliFiscEntriesPiece', implode(', ', $pieces)).' - '.$langs->trans('DoliFiscEntriesJournal', dol_escape_htmltag((string) $posted[0]->code_journal), dolifiscDate((string) $posted[0]->doc_date)).'</div>';
} else {
	$locked = false;
	print load_fiche_titre($langs->trans('DoliFiscEntriesPreview'), '', '');
	print '<div class="marginbottomonly">'.$langs->trans('DoliFiscEntriesJournal', dol_escape_htmltag(DoliFiscSettings::journal()), dolifiscDate($object->period_end)).'</div>';
	foreach ($prepared['errors'] as $error) {
		print info_admin(dolifiscErrorMessage($error), 0, 0, 'warning');
	}
	if ($isDraft) {
		print info_admin($langs->trans('DoliFiscErrorEntriesDraft'), 0, 0, 'info');
	}
}

if ($rows) {
	$debit = 0;
	$credit = 0;
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans('AccountAccounting').'</td><td>'.$langs->trans('Label').'</td><td class="right">'.$langs->trans('AccountingDebit').'</td><td class="right">'.$langs->trans('AccountingCredit').'</td></tr>';
	foreach ($rows as $line) {
		$debit += $line['debit'];
		$credit += $line['credit'];
		print '<tr class="oddeven"><td>'.dol_escape_htmltag(length_accountg($line['account'])).' <span class="opacitymedium">'.dol_escape_htmltag($line['account_label']).'</span></td>';
		print '<td>'.dol_escape_htmltag($line['label']).'</td>';
		print '<td class="right nowraponall amount">'.($line['debit'] ? price($line['debit']) : '').'</td><td class="right nowraponall amount">'.($line['credit'] ? price($line['credit']) : '').'</td></tr>';
	}
	print '<tr class="liste_total"><td colspan="2">'.$langs->trans('Total').'</td><td class="right nowraponall amount">'.price($debit).'</td><td class="right nowraponall amount">'.price($credit).'</td></tr>';
	print '</table></div>';
}
print '<div class="opacitymedium small marginbottomonly">'.$langs->trans('DoliFiscEntriesHelp').'</div>';

print '<div class="tabsAction">';
if ($posted) {
	print dolGetButtonAction($locked ? $langs->trans('DoliFiscErrorEntriesLocked') : '', $langs->trans('DoliFiscDeleteEntries'), 'delete', $self.'&action=deleteentries&token='.newToken(), '', $permDelete && !$locked);
} elseif (!$isDraft && !$prepared['errors'] && $permCreate) {
	print '<form method="POST" action="'.dol_escape_htmltag($self).'" class="inline-block">';
	print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="createentries">';
	print '<input type="submit" class="butAction" value="'.dol_escape_htmltag($langs->transnoentities('DoliFiscCreateEntries')).'"></form>';
}
print '</div>';

llxFooter();
$db->close();
