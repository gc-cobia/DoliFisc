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
 * Creation and card of a declaration.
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
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
dol_include_once('/dolifisc/class/declaration.class.php');
dol_include_once('/dolifisc/class/consistency.class.php');
dol_include_once('/dolifisc/lib/dolifisc.lib.php');

$langs->loadLangs(array('dolifisc@dolifisc', 'compta', 'bills'));

$id = GETPOSTINT('id');
$ref = GETPOST('ref', 'alpha');
$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');
$showAll = GETPOSTINT('showall');

dolifiscRestrict('lire');

$object = new DoliFiscDeclaration($db);
if ($id > 0 || $ref !== '') {
	$result = $object->fetch($id, $ref);
	if ($result < 0) {
		dolifiscFatalError($object->error);
	}
	if ($result === 0) {
		accessforbidden($langs->trans('DoliFiscNotFound'), 0, 0, 1);
	}
}
$self = dol_buildpath('/dolifisc/card.php', 1);

$permCreate = $user->hasRight('dolifisc', 'creer');
$permValidate = $user->hasRight('dolifisc', 'valider');
$permDelete = $user->hasRight('dolifisc', 'supprimer');

$askFiled = '';

$errorMessage = static function (DoliFiscDeclaration $declaration) use ($langs) {
	$message = $langs->trans($declaration->error);
	if ($declaration->errors) {
		$message .= ' '.dol_escape_htmltag(implode(', ', $declaration->errors));
	}
	setEventMessages($message, null, 'errors');
};

/*
 * Actions
 */

if ($action === 'add') {
	dolifiscRestrict('creer');
	dolifiscCheckToken();

	$object->form_code = GETPOST('form', 'alphanohtml');
	$period = GETPOST('period', 'alphanohtml');
	if ($period !== '' && $period !== 'custom') {
		$bounds = explode('_', $period);
		$object->period_start = $bounds[0];
		$object->period_end = $bounds[1] ?? '';
	} else {
		$object->period_start = GETPOST('period_start', 'alphanohtml');
		$object->period_end = GETPOST('period_end', 'alphanohtml');
	}
	$object->note = GETPOST('note', 'alphanohtml');
	$newId = $object->create($user);
	if ($newId > 0) {
		header('Location: '.$self.'?id='.$newId);
		exit;
	}
	$errorMessage($object);
	$action = 'create';
}

if ($object->id > 0 && $action !== '' && $action !== 'create' && !in_array($action, array('validate', 'unvalidate', 'delete'), true)) {
	dolifiscCheckToken();
	$done = null;
	$message = '';

	if ($action === 'recalculate' || $action === 'savevalues') {
		dolifiscRestrict('creer');
		$input = array();
		foreach ($object->getForm()->getFields() as $key => $field) {
			if (GETPOSTISSET('field_'.$key)) {
				$input[$key] = (string) GETPOST('field_'.$key, empty($field['multiline']) ? 'alphanohtml' : 'nohtml');
			}
		}
		// Values typed but not saved yet are kept by the calculation
		$done = ($input || $action === 'savevalues') ? $object->saveManual($user, $input) : 1;
		$message = 'DoliFiscSaved';
		if ($action === 'recalculate' && $done > 0) {
			$done = $object->calculate($user);
			$message = 'DoliFiscRecalculated';
		}
	} elseif ($action === 'confirm_validate' && $confirm === 'yes') {
		dolifiscRestrict('valider');
		$done = $object->validate($user);
		$message = 'DoliFiscValidated';
	} elseif ($action === 'confirm_unvalidate' && $confirm === 'yes') {
		dolifiscRestrict('valider');
		$done = $object->unvalidate($user);
		$message = 'DoliFiscUnvalidated';
	} elseif ($action === 'setfiled') {
		// Filing cannot be undone: confirmation first
		dolifiscRestrict('valider');
		if (!DoliFiscDeclaration::isValidDate(GETPOST('date_filed', 'alphanohtml'))) {
			setEventMessages($langs->trans('DoliFiscErrorDate'), null, 'errors');
		} else {
			$askFiled = GETPOST('date_filed', 'alphanohtml');
		}
	} elseif ($action === 'confirm_setfiled' && $confirm === 'yes') {
		dolifiscRestrict('valider');
		$done = $object->setFiled($user, GETPOST('date_filed', 'alphanohtml'));
		$message = 'DoliFiscFiled';
	} elseif ($action === 'confirm_delete' && $confirm === 'yes') {
		dolifiscRestrict('supprimer');
		$done = $object->delete();
		if ($done > 0) {
			setEventMessages($langs->trans('DoliFiscDeleted', dol_escape_htmltag($object->ref)), null);
			header('Location: '.dol_buildpath('/dolifisc/index.php', 1));
			exit;
		}
	}

	if ($done !== null) {
		if ($done > 0) {
			setEventMessages($langs->trans($message), null);
			if ($object->rounded) {
				$fields = $object->getForm()->getFields();
				$parts = array();
				foreach ($object->rounded as $rounded) {
					$field = $fields[$rounded['field']];
					$name = $field['line'] !== '' ? $field['line'] : $rounded['field'];
					$parts[] = dol_escape_htmltag($name.' : '.$rounded['typed'].' -> '.dolifiscAmount($rounded['value']));
				}
				setEventMessages($langs->trans('DoliFiscRounded', implode(' ; ', $parts)), null, 'warnings');
			}
			header('Location: '.$self.'?id='.((int) $object->id).($showAll ? '&showall=1' : ''));
			exit;
		}
		$errorMessage($object);
		$object->fetch($object->id);
	}
	$action = '';
}

/*
 * View
 */

// Before any output: a refusal sends HTTP headers
if ($action === 'create') {
	dolifiscRestrict('creer');
}

$form = new Form($db);
llxHeader('', $langs->trans($object->id > 0 ? 'DoliFiscDeclaration' : 'DoliFiscNewDeclaration'), '', '', 0, 0, array('/dolifisc/js/dolifisc.js'), array('/dolifisc/css/dolifisc.css'), '', 'mod-dolifisc page-card');

if ($action === 'create') {
	$regime = DoliFiscSettings::regime();
	$usual = DoliFiscForms::forRegime($regime);
	$formCode = GETPOST('form', 'alphanohtml');
	$formCode = in_array($formCode, DoliFiscForms::codes(), true) ? $formCode : $usual[0];
	$definition = DoliFiscForms::get($formCode);
	$periodicity = getDolGlobalString('DOLIFISC_PERIODICITY', 'monthly');
	$today = dol_print_date(dol_now(), '%Y-%m-%d', 'tzserver');
	$periods = DoliFiscPeriods::options($definition->periodKind, $periodicity, $today, DoliFiscSettings::fiscalMonth());
	$selected = GETPOST('period', 'alphanohtml');
	if ($selected === '') {
		$current = DoliFiscPeriods::current($definition->periodKind, $periodicity, $today, DoliFiscSettings::fiscalMonth());
		$selected = $current['start'].'_'.$current['end'];
	}

	print load_fiche_titre($langs->trans('DoliFiscNewDeclaration'), '', $object->picto);
	print '<form method="POST" action="'.dol_escape_htmltag($self).'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="add">';
	print dol_get_fiche_head(array());
	print '<table class="border centpercent tableforfieldcreate">';

	// The periods depend on the form: it is chosen by a link, the forms of the regime first
	print '<tr><td class="titlefieldcreate fieldrequired tdtop">'.$langs->trans('DoliFiscForm').'</td><td>';
	print '<input type="hidden" name="form" value="'.dol_escape_htmltag($formCode).'">';
	foreach (array_unique(array_merge($usual, DoliFiscForms::codes())) as $code) {
		$choice = DoliFiscForms::get($code);
		$text = dol_escape_htmltag($choice->number).' - '.$langs->trans($choice->label);
		if ($code === $formCode) {
			$text = '<strong>'.img_picto('', 'tick', 'class="pictofixedwidth"').$text.'</strong>';
		} else {
			$text = '<a href="'.dol_escape_htmltag($self.'?action=create&form='.$code).'">'.$text.'</a>';
		}
		if (in_array($code, $usual, true)) {
			$text .= ' <span class="badge badge-secondary">'.$langs->trans('DoliFiscOfRegime').'</span>';
		}
		print '<div>'.$text.'</div>';
	}
	print '<div class="opacitymedium small">'.$langs->trans('DoliFiscRegimeHelp', $langs->trans('DoliFiscRegime_'.$regime)).'</div>';
	print '</td></tr>';

	print '<tr><td class="fieldrequired">'.$langs->trans('DoliFiscPeriod').'</td><td><select name="period" class="flat minwidth200">';
	foreach ($periods as $period) {
		$value = $period['start'].'_'.$period['end'];
		print '<option value="'.$value.'"'.($selected === $value ? ' selected' : '').'>'.DoliFiscDeclaration::periodCode($period['start'], $period['end']).' ('.dolifiscDate($period['start']).' - '.dolifiscDate($period['end']).')</option>';
	}
	print '<option value="custom"'.($selected === 'custom' ? ' selected' : '').'>'.$langs->trans('DoliFiscPeriodCustom').'</option>';
	print '</select></td></tr>';

	print '<tr><td>'.$langs->trans('DoliFiscPeriodCustom').'</td><td>';
	print $langs->trans('From').' <input type="date" name="period_start" class="flat" value="'.dol_escape_htmltag(GETPOST('period_start', 'alphanohtml')).'"> ';
	print $langs->trans('to').' <input type="date" name="period_end" class="flat" value="'.dol_escape_htmltag(GETPOST('period_end', 'alphanohtml')).'">';
	print ' <span class="opacitymedium">'.$langs->trans('DoliFiscPeriodCustomHelp').'</span></td></tr>';

	print '<tr><td>'.$langs->trans('Note').'</td><td><input type="text" name="note" class="flat minwidth400" maxlength="255" value="'.dol_escape_htmltag(GETPOST('note', 'alphanohtml')).'"></td></tr>';
	print '</table>';
	print dol_get_fiche_end();
	print $form->buttonsSaveCancel('DoliFiscCreateAndCalculate', 'Cancel', array(), false, '', dol_buildpath('/dolifisc/index.php', 1));
	print '</form>';
	print info_admin($langs->trans('DoliFiscNoTeletransmission'), 0, 0, 'info');
	$bounds = explode('_', $selected);
	if (count($bounds) === 2 && DoliFiscDeclaration::isValidDate($bounds[0]) && DoliFiscDeclaration::isValidDate($bounds[1])) {
		foreach ($definition->periodWarnings($bounds[0], $bounds[1]) as $warning) {
			print dolifiscWarningBox($warning);
		}
	}

	llxFooter();
	$db->close();
	exit;
}

if ($object->id <= 0) {
	print info_admin($langs->trans('DoliFiscNotFound'), 0, 0, 'warning');
	llxFooter();
	$db->close();
	exit;
}

$definition = $object->getForm();
$fields = $definition->getFields();
$values = $object->computed['values'] ?? array();
$status = (int) $object->status;
$editable = $status === DoliFiscDeclaration::STATUS_DRAFT && $permCreate;
$blocking = array();
$draftSources = false;
if ($status === DoliFiscDeclaration::STATUS_DRAFT) {
	try {
		$blocking = $object->blockingErrors();
		$draftSources = $object->hasDraftSources();
	} catch (RuntimeException $exception) {
		$blocking = array(array('code' => 'Database', 'params' => array()));
	}
}
$anomalies = $object->computed['anomalies'] ?? array();
// The entry in the ledger is accounting data
$permLedger = DoliFiscEntries::isAvailable($object) && $user->hasRight('accounting', 'mouvements', 'lire');
$posted = array();
if ($status !== DoliFiscDeclaration::STATUS_DRAFT && isModEnabled('accounting')) {
	try {
		$posted = (new DoliFiscEntries($db, $object))->fetchLines();
	} catch (RuntimeException $exception) {
		$posted = array();
	}
}

print dol_get_fiche_head(dolifiscDeclarationPrepareHead($object), 'card', $langs->trans('DoliFiscDeclaration'), -1, $object->picto);

if ($action === 'validate' && $permValidate && $status === DoliFiscDeclaration::STATUS_DRAFT) {
	$question = $langs->trans('DoliFiscConfirmValidate');
	if ($anomalies) {
		$question .= '<br>'.$langs->trans('DoliFiscConfirmValidateAnomalies', (string) count($anomalies));
	}
	$dropped = count(dolifiscDroppedAmounts($object));
	if ($dropped) {
		$question .= '<br>'.$langs->trans('DoliFiscConfirmValidateDropped', (string) $dropped);
	}
	print $form->formconfirm($self.'?id='.$object->id, $langs->trans('DoliFiscValidate'), $question, 'confirm_validate', '', 0, 1);
} elseif ($action === 'unvalidate' && $permValidate && $status === DoliFiscDeclaration::STATUS_VALIDATED) {
	print $form->formconfirm($self.'?id='.$object->id, $langs->trans('DoliFiscUnvalidate'), $langs->trans('DoliFiscConfirmUnvalidate'), 'confirm_unvalidate', '', 0, 1);
} elseif ($action === 'delete' && $permDelete && $status === DoliFiscDeclaration::STATUS_DRAFT) {
	print $form->formconfirm($self.'?id='.$object->id, $langs->trans('DoliFiscDelete'), $langs->trans('DoliFiscConfirmDelete'), 'confirm_delete', '', 0, 1);
} elseif ($askFiled !== '' && $permValidate && $status === DoliFiscDeclaration::STATUS_VALIDATED) {
	print $form->formconfirm($self.'?id='.$object->id.'&date_filed='.$askFiled, $langs->trans('DoliFiscMarkFiled'), $langs->trans('DoliFiscConfirmFiled', dolifiscDate($askFiled)), 'confirm_setfiled', '', 0, 1);
}

$linkback = '<a href="'.dol_buildpath('/dolifisc/index.php', 1).'?restore_lastsearch_values=1">'.$langs->trans('BackToList').'</a>';
dol_banner_tab($object, 'id', $linkback, 0, 'rowid', 'ref');

// Summary
$tiles = array();
if ($definition->summaryFields) {
	list($gross, $deductible, $due, $credit) = $definition->summaryFields;
	$isCredit = (int) ($values[$credit] ?? 0) > 0;
	$tiles[] = array('', 'DoliFiscSummaryGross', (int) ($values[$gross] ?? 0));
	$tiles[] = array('-', 'DoliFiscSummaryDeductible', (int) ($values[$deductible] ?? 0));
	$tiles[] = array('=', $isCredit ? 'DoliFiscCredit' : 'DoliFiscSummaryDue', (int) ($values[$isCredit ? $credit : $due] ?? 0));
} else {
	$tiles[] = array('', 'DoliFiscCredit', (int) $object->credit_amount);
}
$tiles[] = array('', 'DoliFiscAmountDue', (int) $object->amount_due);
print '<div class="dolifisc-summary">';
foreach ($tiles as $index => $tile) {
	if ($tile[0] !== '') {
		print '<span class="dolifisc-sign">'.($tile[0] === '-' ? '&minus;' : '=').'</span>';
	}
	print '<div class="dolifisc-tile'.($index === count($tiles) - 1 ? ' dolifisc-total' : '').'"><span class="opacitymedium">'.$langs->trans($tile[1]).'</span>';
	print '<strong>'.price($tile[2], 0, $langs, 1, -1, 0, 'EUR').'</strong></div>';
}
print '</div>';

print '<div class="fichecenter"><div class="fichehalfleft"><div class="underbanner clearboth"></div>';
print '<table class="border centpercent tableforfield">';
print '<tr><td class="titlefield">'.$langs->trans('DoliFiscForm').'</td><td>'.dol_escape_htmltag($definition->number).' - '.$langs->trans($definition->label).' <span class="opacitymedium">('.$langs->trans('DoliFiscVintage', (string) $definition->vintage).')</span></td></tr>';
print '<tr><td>'.$langs->trans('DoliFiscPeriod').'</td><td>'.dolifiscDate($object->period_start).' - '.dolifiscDate($object->period_end).'</td></tr>';
print '<tr><td>'.$langs->trans('DoliFiscDeadline').'</td><td>'.dolifiscDate($object->deadline()).'</td></tr>';
if ($object->note) {
	print '<tr><td>'.$langs->trans('Note').'</td><td>'.dol_escape_htmltag($object->note).'</td></tr>';
}
print '<tr><td>'.$langs->trans('DoliFiscCalculatedAt').'</td><td>'.dol_print_date($object->computed['calculated_at'] ?? 0, 'dayhour', 'tzuser').'</td></tr>';
if ($status !== DoliFiscDeclaration::STATUS_DRAFT) {
	$validator = new User($db);
	$validator->fetch((int) $object->fk_user_valid);
	print '<tr><td>'.$langs->trans('DoliFiscDateValidation').'</td><td>'.dol_print_date($object->date_validation, 'dayhour', 'tzuser').' - '.dol_escape_htmltag($validator->getFullName($langs)).'</td></tr>';
}
if ($object->date_filed) {
	print '<tr><td>'.$langs->trans('DoliFiscDateFiled').'</td><td>'.dolifiscDate($object->date_filed).'</td></tr>';
}
print '</table></div>';
print '<div class="fichehalfright"><div class="underbanner clearboth"></div>';
print '<table class="border centpercent tableforfield">';
$previous = $object->previousDeclaration(false);
print '<tr><td class="titlefield">'.$langs->trans('DoliFiscPrevious').'</td><td>'.($previous ? $previous->getNomUrl(1).' '.$previous->getLibStatut(3) : '<span class="opacitymedium">'.$langs->trans('None').'</span>').'</td></tr>';
$modes = $object->computed['context']['modes'] ?? array();
if ($modes) {
	$parts = array();
	foreach ($modes as $key => $mode) {
		$parts[] = $langs->trans('DoliFiscMode_'.$key).' : '.$langs->trans($mode === 'payment' ? 'DoliFiscModePayment' : 'DoliFiscModeInvoice');
	}
	print '<tr><td class="tdtop">'.$langs->trans('DoliFiscExigibility').'</td><td class="small">'.implode('<br>', $parts).'</td></tr>';
}
print '</table></div></div>';
print '<div class="clearboth"></div>';
print dol_get_fiche_end();

// Warnings
foreach (array_merge($definition->periodWarnings($object->period_start, $object->period_end), $definition->carryWarnings($object->computed['carry'] ?? array())) as $warning) {
	print dolifiscWarningBox($warning);
}
if ($status === DoliFiscDeclaration::STATUS_DRAFT) {
	foreach ($blocking as $error) {
		print info_admin(dolifiscErrorMessage($error), 0, 0, 'error');
	}
	if ($draftSources) {
		print info_admin($langs->trans('DoliFiscWarningDraftSources'), 0, 0, 'warning');
	}
}
$errorCount = 0;
foreach ($anomalies as $anomaly) {
	$errorCount += $anomaly['level'] === 'error' ? 1 : 0;
}
if ($anomalies) {
	$link = '<a href="'.dol_buildpath('/dolifisc/anomalies.php', 1).'?id='.((int) $object->id).'">'.$langs->trans('DoliFiscSeeAnomalies').'</a>';
	print info_admin($langs->trans('DoliFiscAnomalyCount', (string) count($anomalies), (string) $errorCount).' '.$link, 0, 0, $errorCount ? 'error' : 'warning');
}
foreach ($object->computed['transfers'] ?? array() as $transfer) {
	$dropped = $transfer['to'] === '';
	$key = $dropped ? 'DoliFiscTransferDropped' : 'DoliFiscTransfer';
	print info_admin($langs->trans($key, (string) $transfer['amount'], $transfer['from'], $transfer['to']), 0, 0, $dropped ? 'error' : 'info');
}

// Action buttons
print '<div class="tabsAction">';
if ($status === DoliFiscDeclaration::STATUS_DRAFT) {
	print dolGetButtonAction($blocking ? $langs->trans('DoliFiscValidateBlocked') : '', $langs->trans('DoliFiscValidate'), 'default', $self.'?id='.$object->id.'&action=validate&token='.newToken(), '', $permValidate && !$blocking);
	print dolGetButtonAction('', $langs->trans('DoliFiscDelete'), 'delete', $self.'?id='.$object->id.'&action=delete&token='.newToken(), '', $permDelete);
} elseif ($status === DoliFiscDeclaration::STATUS_VALIDATED) {
	print dolGetButtonAction($posted ? $langs->trans('DoliFiscErrorEntriesExist') : '', $langs->trans('DoliFiscUnvalidate'), 'default', $self.'?id='.$object->id.'&action=unvalidate&token='.newToken(), '', $permValidate && !$posted);
}
if ($status !== DoliFiscDeclaration::STATUS_DRAFT && $permLedger) {
	print dolGetButtonAction('', $langs->trans($posted ? 'DoliFiscSeeEntries' : 'DoliFiscPrepareEntries'), 'default', dol_buildpath('/dolifisc/entries.php', 1).'?id='.((int) $object->id), '', true);
}
print '</div>';

if ($status === DoliFiscDeclaration::STATUS_VALIDATED && $permValidate) {
	print '<form method="POST" action="'.dol_escape_htmltag($self).'?id='.((int) $object->id).'" class="right marginbottomonly">';
	print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="setfiled">';
	print $langs->trans('DoliFiscFiledOn').' <input type="date" name="date_filed" class="flat" required value="'.dol_print_date(dol_now(), '%Y-%m-%d', 'tzuser').'"> ';
	print '<input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->transnoentities('DoliFiscMarkFiled')).'">';
	print '<br><span class="opacitymedium small">'.$langs->trans('DoliFiscMarkFiledHelp').'</span></form>';
}

// Boxes, frame by frame
$link = $showAll ? 'DoliFiscHideEmptyLines' : 'DoliFiscShowAllLines';
$toggle = '<a href="'.dol_escape_htmltag($self).'?id='.((int) $object->id).($showAll ? '' : '&showall=1').'">'.$langs->trans($link).'</a>';
print load_fiche_titre($langs->trans('DoliFiscBoxes'), $toggle, '');

if ($editable) {
	print '<form method="POST" action="'.dol_escape_htmltag($self).'?id='.((int) $object->id).($showAll ? '&showall=1' : '').'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<div class="opacitymedium marginbottomonly">'.$langs->trans('DoliFiscManualHelp').'</div>';
}

$sections = $definition->getSections();
// The two columns of frame A of the CA3
$columns = isset($sections['taxed'], $sections['untaxed']) ? array('taxed' => '<div class="dolifisc-columns">', 'untaxed' => '</div>') : array();
foreach ($sections as $section => $sectionLabel) {
	// A line of the form: one box, or a base and its tax
	$rows = array();
	$hasBase = false;
	foreach ($fields as $key => $field) {
		if ($field['section'] !== $section) {
			continue;
		}
		$last = count($rows) - 1;
		if ($field['column'] === 'tax' && $last >= 0 && isset($rows[$last]['base']) && !isset($rows[$last]['value']) && $fields[$rows[$last]['base']]['line'] === $field['line']) {
			$rows[$last]['value'] = $key;
			continue;
		}
		$hasBase = $hasBase || $field['column'] === 'base';
		$rows[] = array($field['column'] === 'base' ? 'base' : 'value' => $key);
	}

	$hidden = 0;
	$lines = '';
	foreach ($rows as $row) {
		$empty = (bool) $definition->mainFields;
		foreach ($row as $key) {
			$empty = $empty && dolifiscIsEmptyBox($object, (string) $key) && !in_array((string) $key, $definition->mainFields, true);
		}
		$hidden += $empty ? 1 : 0;
		$field = $fields[$row['base'] ?? $row['value']];
		$isTotal = !empty($field['formula']) && $field['section'] !== 'taxes';
		$lines .= '<tr class="oddeven'.($empty ? ' dolifisc-empty' : '').($isTotal ? ' dolifisc-formula' : '').'">';
		$lines .= '<td class="nowraponall"><strong>'.dol_escape_htmltag($field['line']).'</strong></td>';
		$lines .= '<td>'.dolifiscFieldLabel(isset($row['base'], $row['value']) ? array_merge($field, array('column' => '')) : $field).'</td>';
		$lines .= '<td class="center opacitymedium">'.dol_escape_htmltag($field['code']).'</td>';
		if ($hasBase) {
			$lines .= isset($row['base']) ? dolifiscBoxCell($object, (string) $row['base'], $fields[$row['base']], $editable) : '<td></td>';
		}
		$lines .= isset($row['value']) ? dolifiscBoxCell($object, (string) $row['value'], $fields[$row['value']], $editable) : '<td></td>';
		$lines .= '</tr>';
	}
	if (!$rows) {
		continue;
	}

	print isset($columns[$section]) && $section === 'taxed' ? $columns[$section] : '';
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent dolifisc-boxes'.($showAll ? ' dolifisc-all' : '').'">';
	print '<tr class="liste_titre"><td class="width50">'.$langs->trans('DoliFiscColumnLine').'</td><td>'.$langs->trans($sectionLabel).'</td>';
	print '<td class="center width50">'.$langs->trans('DoliFiscColumnCode').'</td>';
	print ($hasBase ? '<td class="right dolifisc-column">'.$langs->trans('DoliFiscColumnBase').'</td>' : '').'<td class="right dolifisc-column">'.$langs->trans($hasBase ? 'DoliFiscColumnTax' : 'DoliFiscColumnValue').'</td></tr>';
	print $lines;
	if ($hidden && !$showAll) {
		$more = $hidden === 1 ? $langs->trans('DoliFiscEmptyLine') : $langs->trans('DoliFiscEmptyLines', (string) $hidden);
		print '<tr class="dolifisc-more"><td colspan="'.($hasBase ? 5 : 4).'"><a href="'.dol_escape_htmltag($self).'?id='.((int) $object->id).'&showall=1" data-hide="'.dol_escape_htmltag($langs->transnoentities('DoliFiscHideEmptyLines')).'">'.$more.'</a></td></tr>';
	}
	print '</table></div>';
	print isset($columns[$section]) && $section === 'untaxed' ? $columns[$section] : '';
}

if ($editable) {
	// The first button is the one of the Enter key
	print '<div class="dolifisc-bar"><button type="submit" name="action" value="savevalues" class="button button-save">'.$langs->trans('DoliFiscSaveValues').'</button>';
	print '<button type="submit" name="action" value="recalculate" class="button">'.$langs->trans('DoliFiscRecalculate').'</button></div>';
	print '</form>';
}

// Consistency with the accounting
// The totals of the VAT accounts are accounting data
if (isModEnabled('accounting') && $user->hasRight('accounting', 'mouvements', 'lire')) {
	$consistency = DoliFiscConsistency::check($db, $object);
	if ($consistency !== null) {
		print load_fiche_titre($langs->trans('DoliFiscConsistency'), '', '');
		print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
		print '<tr class="liste_titre"><td></td><td class="right">'.$langs->trans('DoliFiscConsistencyDeclaration').'</td><td class="right">'.$langs->trans('DoliFiscConsistencyBooks').'</td><td class="right">'.$langs->trans('DoliFiscConsistencyGap').'</td></tr>';
		foreach (array('collected' => 'DoliFiscConsistencyCollected', 'deductible' => 'DoliFiscConsistencyDeductible') as $key => $label) {
			$gap = $consistency[$key]['declaration'] - $consistency[$key]['books'];
			print '<tr class="oddeven"><td>'.$langs->trans($label).'</td><td class="right amount">'.price($consistency[$key]['declaration']).'</td><td class="right amount">'.price($consistency[$key]['books']).'</td>';
			print '<td class="right amount'.(abs($gap) >= 1 ? ' error' : '').'">'.price($gap).'</td></tr>';
		}
		print '</table></div><div class="opacitymedium small marginbottomonly">'.$langs->trans('DoliFiscConsistencyHelp').'</div>';
	}
}

llxFooter();
$db->close();
