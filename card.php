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
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
dol_include_once('/dolifisc/class/declaration.class.php');
dol_include_once('/dolifisc/class/consistency.class.php');
dol_include_once('/dolifisc/lib/dolifisc.lib.php');

$langs->loadLangs(array('dolifisc@dolifisc', 'compta', 'bills'));

$id = GETPOSTINT('id');
$ref = GETPOST('ref', 'alpha');
$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');
$hideEmpty = GETPOSTINT('hideempty');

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

	if ($action === 'recalculate') {
		dolifiscRestrict('creer');
		$done = $object->calculate($user);
		$message = 'DoliFiscRecalculated';
	} elseif ($action === 'savevalues') {
		dolifiscRestrict('creer');
		$input = array();
		foreach ($object->getForm()->getFields() as $key => $field) {
			if (GETPOSTISSET('field_'.$key)) {
				$input[$key] = (string) GETPOST('field_'.$key, empty($field['multiline']) ? 'alphanohtml' : 'nohtml');
			}
		}
		$done = $object->saveManual($user, $input);
		$message = 'DoliFiscSaved';
	} elseif ($action === 'confirm_validate' && $confirm === 'yes') {
		dolifiscRestrict('valider');
		$done = $object->validate($user, $langs);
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
	} elseif ($action === 'builddoc') {
		dolifiscRestrict('creer');
		$done = $object->generatePdf($langs);
		$message = 'DoliFiscPdfGenerated';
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
					$parts[] = dol_escape_htmltag($name.' : '.$rounded['typed'].' -> '.DoliFiscPdf::formatAmount($rounded['value']));
				}
				setEventMessages($langs->trans('DoliFiscRounded', implode(' ; ', $parts)), null, 'warnings');
			}
			header('Location: '.$self.'?id='.((int) $object->id).($hideEmpty ? '&hideempty=1' : ''));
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
llxHeader('', $langs->trans($object->id > 0 ? 'DoliFiscDeclaration' : 'DoliFiscNewDeclaration'), '', '', 0, 0, '', '', '', 'mod-dolifisc page-card');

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
$computed = $object->computed['computed'] ?? array();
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
print '<tr><td class="titlefield">'.$langs->trans('DoliFiscAmountDue').'</td><td class="amount"><strong>'.price($object->amount_due, 0, $langs, 1, -1, 0, 'EUR').'</strong></td></tr>';
print '<tr><td>'.$langs->trans('DoliFiscCredit').'</td><td class="amount">'.price($object->credit_amount, 0, $langs, 1, -1, 0, 'EUR').'</td></tr>';
$previous = $object->previousDeclaration(false);
print '<tr><td>'.$langs->trans('DoliFiscPrevious').'</td><td>'.($previous ? $previous->getNomUrl(1).' '.$previous->getLibStatut(3) : '<span class="opacitymedium">'.$langs->trans('None').'</span>').'</td></tr>';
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
	foreach (DoliFiscSettings::missingInformation() as $key) {
		print info_admin($langs->trans($key), 0, 0, 'warning');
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
	if ($permCreate) {
		foreach (array('recalculate' => 'DoliFiscRecalculate', 'builddoc' => 'DoliFiscBuildDraftPdf') as $name => $label) {
			print '<form method="POST" action="'.dol_escape_htmltag($self).'?id='.((int) $object->id).'" class="inline-block">';
			print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="'.$name.'">';
			print '<input type="submit" class="butAction" value="'.dol_escape_htmltag($langs->transnoentities($label)).'"></form>';
		}
	}
	print dolGetButtonAction($blocking ? $langs->trans('DoliFiscValidateBlocked') : '', $langs->trans('DoliFiscValidate'), 'default', $self.'?id='.$object->id.'&action=validate&token='.newToken(), '', $permValidate && !$blocking);
	print dolGetButtonAction('', $langs->trans('DoliFiscDelete'), 'delete', $self.'?id='.$object->id.'&action=delete&token='.newToken(), '', $permDelete);
} elseif ($status === DoliFiscDeclaration::STATUS_VALIDATED) {
	print dolGetButtonAction('', $langs->trans('DoliFiscUnvalidate'), 'default', $self.'?id='.$object->id.'&action=unvalidate&token='.newToken(), '', $permValidate);
}
print '</div>';

if ($status === DoliFiscDeclaration::STATUS_VALIDATED && $permValidate) {
	print '<form method="POST" action="'.dol_escape_htmltag($self).'?id='.((int) $object->id).'" class="right marginbottomonly">';
	print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="setfiled">';
	print $langs->trans('DoliFiscFiledOn').' <input type="date" name="date_filed" class="flat" required value="'.dol_print_date(dol_now(), '%Y-%m-%d', 'tzuser').'"> ';
	print '<input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->transnoentities('DoliFiscMarkFiled')).'">';
	print '<br><span class="opacitymedium small">'.$langs->trans('DoliFiscMarkFiledHelp').'</span></form>';
}

// Document
print load_fiche_titre($langs->trans('DoliFiscPdfDocument'), '', '');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
$file = $object->pdfPath();
if (is_file($file)) {
	$relative = dol_sanitizeFileName($object->ref).'/'.basename($file);
	$url = DOL_URL_ROOT.'/document.php?modulepart=dolifisc&entity='.((int) $object->entity).'&file='.urlencode($relative);
	print '<tr class="oddeven"><td>'.img_mime($file).' <a href="'.dol_escape_htmltag($url).'">'.dol_escape_htmltag(basename($file)).'</a>';
	print ' <a href="'.dol_escape_htmltag($url.'&attachment=0').'" target="_blank" rel="noopener">'.img_picto($langs->trans('Preview'), 'eye').'</a></td>';
	print '<td class="right">'.dol_print_size((int) dol_filesize($file)).'</td><td class="right">'.dol_print_date(dol_filemtime($file), 'dayhour', 'tzuser').'</td></tr>';
} else {
	print '<tr class="oddeven"><td><span class="opacitymedium">'.$langs->trans('DoliFiscNoPdf').'</span></td></tr>';
}
print '</table></div>';
print '<div class="opacitymedium small marginbottomonly">'.$langs->trans('DoliFiscNoTeletransmission').'</div>';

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

// Boxes, frame by frame
$toggle = '<a href="'.dol_escape_htmltag($self).'?id='.((int) $object->id).($hideEmpty ? '' : '&hideempty=1').'">'.$langs->trans($hideEmpty ? 'DoliFiscShowAllLines' : 'DoliFiscHideEmptyLines').'</a>';
print load_fiche_titre($langs->trans('DoliFiscBoxes'), $toggle, '');

if ($editable) {
	print '<form method="POST" action="'.dol_escape_htmltag($self).'?id='.((int) $object->id).($hideEmpty ? '&hideempty=1' : '').'">';
	print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="savevalues">';
	print '<div class="opacitymedium marginbottomonly">'.$langs->trans('DoliFiscManualHelp').'</div>';
}

$detailUrl = dol_buildpath('/dolifisc/detail.php', 1).'?id='.((int) $object->id).'&line=';
foreach ($definition->getSections() as $section => $sectionLabel) {
	$rows = '';
	foreach ($fields as $key => $field) {
		if ($field['section'] !== $section) {
			continue;
		}
		$key = (string) $key;
		$type = $field['type'];
		$manual = DoliFiscCalculator::hasManual($object->manual, $key) ? $object->manual[$key] : null;
		$isString = $type === 'text' || $type === 'number';
		$value = $values[$key] ?? ($isString ? '' : 0);
		$auto = $computed[$key] ?? ($isString ? '' : 0);
		if ($hideEmpty && $type !== 'check' && empty($value) && empty($auto) && $manual === null) {
			continue;
		}

		$rows .= '<tr class="oddeven" data-field="'.dol_escape_htmltag($key).'">';
		$rows .= '<td class="nowraponall"><strong>'.dol_escape_htmltag($field['line']).'</strong></td>';
		$rows .= '<td>'.dolifiscFieldLabel($field).'</td>';
		$rows .= '<td class="center opacitymedium">'.dol_escape_htmltag($field['code']).'</td>';

		// Computed value
		$rows .= '<td class="right nowraponall">';
		if ($type === 'amount') {
			$text = DoliFiscPdf::formatAmount((int) $auto);
			if (!empty($field['source'])) {
				$text = '<a href="'.dol_escape_htmltag($detailUrl.urlencode((string) $field['source'][0])).'" title="'.dol_escape_htmltag($langs->trans('DoliFiscSeeDetail')).'">'.$text.'</a>';
			}
			$rows .= $text;
		} elseif ($type === 'check') {
			$rows .= $langs->trans($auto ? 'Yes' : 'No');
		} elseif ($type === 'number') {
			$rows .= dol_escape_htmltag(DoliFiscPdf::formatNumber((string) $auto));
		} else {
			$rows .= dol_escape_htmltag((string) $auto);
		}
		$rows .= '</td>';

		// Manual entry
		$rows .= '<td class="right">';
		if ($editable) {
			$name = 'field_'.dol_escape_htmltag($key);
			if ($type === 'check') {
				$rows .= '<select name="'.$name.'" class="flat">';
				foreach (array('' => 'DoliFiscAutomatic', '1' => 'Yes', '0' => 'No') as $option => $optionLabel) {
					$isSelected = $manual === null ? (string) $option === '' : (string) $option === (string) (int) $manual;
					$rows .= '<option value="'.$option.'"'.($isSelected ? ' selected' : '').'>'.$langs->trans($optionLabel).'</option>';
				}
				$rows .= '</select>';
			} elseif (!empty($field['multiline'])) {
				$rows .= '<textarea name="'.$name.'" class="flat quatrevingtpercent" rows="3" maxlength="1000">'.dol_escape_htmltag((string) $manual, 0, 1).'</textarea>';
			} elseif ($type === 'text') {
				$max = (int) ($field['max'] ?? 20);
				$rows .= '<input type="text" name="'.$name.'" class="flat '.($max > 20 ? 'minwidth200' : 'maxwidth100').'" maxlength="'.$max.'" value="'.dol_escape_htmltag((string) $manual).'">';
			} else {
				$rows .= '<input type="text" name="'.$name.'" class="flat maxwidth100 right" value="'.dol_escape_htmltag((string) $manual).'" inputmode="decimal">';
			}
		} elseif ($manual !== null) {
			$rows .= $type === 'check' ? $langs->trans($manual ? 'Yes' : 'No') : dol_escape_htmltag((string) $manual);
		}
		$rows .= '</td>';

		// Value written on the form
		$rows .= '<td class="right nowraponall'.($manual !== null ? ' warning' : '').'">';
		if ($type === 'amount') {
			$rows .= '<strong class="dolifisc-value">'.DoliFiscPdf::formatAmount((int) $value).'</strong>';
		} elseif ($type === 'check') {
			$rows .= $langs->trans($value ? 'Yes' : 'No');
		} elseif ($type === 'number') {
			$rows .= dol_escape_htmltag(DoliFiscPdf::formatNumber((string) $value));
		} else {
			$rows .= dol_nl2br(dol_escape_htmltag((string) $value, 0, 1));
		}
		$rows .= '</td></tr>';
	}
	if ($rows === '') {
		continue;
	}
	print '<div class="div-table-responsive"><table class="noborder centpercent">';
	print '<tr class="liste_titre"><td class="width50">'.$langs->trans('DoliFiscColumnLine').'</td><td>'.$langs->trans($sectionLabel).'</td>';
	print '<td class="center width50">'.$langs->trans('DoliFiscColumnCode').'</td><td class="right width100">'.$langs->trans('DoliFiscColumnComputed').'</td>';
	print '<td class="right width150">'.$langs->trans('DoliFiscColumnManual').'</td><td class="right width100">'.$langs->trans('DoliFiscColumnValue').'</td></tr>';
	print $rows;
	print '</table></div>';
}

if ($editable) {
	print '<div class="center margintoponly"><input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->transnoentities('DoliFiscSaveValues')).'"></div>';
	print '</form>';
}

llxFooter();
$db->close();
