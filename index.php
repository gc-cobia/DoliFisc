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
 * Dashboard: next declarations to prepare and list of the declarations.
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
dol_include_once('/dolifisc/class/declaration.class.php');
dol_include_once('/dolifisc/lib/dolifisc.lib.php');

$langs->loadLangs(array('dolifisc@dolifisc'));

dolifiscRestrict('lire');

$searchYear = GETPOSTINT('search_year');
$searchStatus = GETPOST('search_status', 'alphanohtml');
$searchForm = GETPOST('search_form', 'alphanohtml');
if (GETPOST('button_removefilter', 'alpha') || GETPOST('button_removefilter_x', 'alpha')) {
	$searchYear = 0;
	$searchStatus = '';
	$searchForm = '';
}
if (!in_array($searchStatus, array('0', '1', '2'), true)) {
	$searchStatus = '';
}
if (!in_array($searchForm, DoliFiscForms::codes(), true)) {
	$searchForm = '';
}

$self = dol_buildpath('/dolifisc/index.php', 1);
$cardUrl = dol_buildpath('/dolifisc/card.php', 1);
$object = new DoliFiscDeclaration($db);
$permCreate = $user->hasRight('dolifisc', 'creer');
$today = dol_print_date(dol_now(), '%Y-%m-%d', 'tzserver');
$periodicity = getDolGlobalString('DOLIFISC_PERIODICITY', 'monthly');

llxHeader('', $langs->trans('DoliFiscDashboard'), '', '', 0, 0, '', '', '', 'mod-dolifisc page-index');

$button = dolGetButtonTitle($langs->trans('DoliFiscNewDeclaration'), '', 'fa fa-plus-circle', $cardUrl.'?action=create', '', $permCreate);
print load_fiche_titre($langs->trans('DoliFiscDashboard'), $button, $object->picto);

print info_admin($langs->trans('DoliFiscNoTeletransmission'), 0, 0, 'info');
print info_admin($langs->trans('DoliFiscLegalContext'), 0, 0, 'info');
foreach (DoliFiscSettings::missingInformation() as $key) {
	$link = $user->admin ? ' <a href="'.dol_buildpath('/dolifisc/admin/setup.php', 1).'">'.$langs->trans('Setup').'</a>' : '';
	print info_admin($langs->trans($key).$link, 0, 0, 'warning');
}

$maxRows = 200;
// Next deadlines: the returns of the regime which are filed at fixed dates
$regime = DoliFiscSettings::regime();
$upcoming = array();
foreach (DoliFiscForms::forRegime($regime) as $code) {
	if ($code === '3310A' || $code === '3519') {
		continue; // Filed with another return, or on request
	}
	$definition = DoliFiscForms::get($code);
	$periods = DoliFiscPeriods::options($definition->periodKind, $periodicity, $today, DoliFiscSettings::fiscalMonth());
	foreach (array_slice($periods, 0, $definition->periodKind === 'vat' ? 3 : 2) as $period) {
		// Nothing to prepare under a regime which no longer exists
		$abolished = in_array('SimplifiedAbolished', array_column($definition->periodWarnings($period['start'], $period['end']), 'code'), true);
		if (!$abolished) {
			$upcoming[] = array('form' => $code, 'number' => $definition->number, 'start' => $period['start'], 'end' => $period['end'], 'deadline' => DoliFiscPeriods::deadline($code, $period['start'], $period['end'], getDolGlobalInt('DOLIFISC_DEADLINE_DAY', 15)));
		}
	}
}
usort($upcoming, static function ($a, $b) {
	return strcmp($a['deadline'], $b['deadline']);
});

try {
	// One row more than displayed tells that the list is truncated
	$list = $object->fetchList(array('year' => $searchYear, 'status' => $searchStatus, 'form_code' => $searchForm), $maxRows + 1);
	$existingDeclarations = $upcoming ? $object->fetchList(array('starts' => array_unique(array_column($upcoming, 'start'))), 500) : array();
	$years = $object->periodYears();
} catch (RuntimeException $exception) {
	// llxHeader() is already sent
	print info_admin($langs->trans($exception->getMessage()), 0, 0, 'error');
	llxFooter();
	$db->close();
	exit;
}
$truncated = count($list) > $maxRows;
$list = array_slice($list, 0, $maxRows);

print load_fiche_titre($langs->trans('DoliFiscNextDeadlines'), '<span class="opacitymedium">'.$langs->trans('DoliFiscRegime_'.$regime).($regime === 'normal' ? ' - '.$langs->trans($periodicity === 'quarterly' ? 'DoliFiscQuarterly' : 'DoliFiscMonthly') : '').'</span>', '');
print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('DoliFiscForm').'</td><td>'.$langs->trans('DoliFiscPeriod').'</td><td>'.$langs->trans('DoliFiscDeadline').'</td><td>'.$langs->trans('DoliFiscDeclaration').'</td><td class="right"></td></tr>';
foreach ($upcoming as $row) {
	$existing = null;
	foreach ($existingDeclarations as $declaration) {
		if ($declaration->form_code === $row['form'] && $declaration->period_start === $row['start'] && $declaration->period_end === $row['end']) {
			if ($existing === null || $declaration->status > $existing->status) {
				$existing = $declaration;
			}
		}
	}
	$filed = $existing && (int) $existing->status === DoliFiscDeclaration::STATUS_FILED;
	// A validated declaration keeps the deadline it was validated with
	if ($existing && (int) $existing->status !== DoliFiscDeclaration::STATUS_DRAFT) {
		$frozen = new DoliFiscDeclaration($db);
		if ($frozen->fetch($existing->id) > 0) {
			$row['deadline'] = $frozen->deadline();
		}
	}
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($row['number']).'</td>';
	print '<td>'.DoliFiscDeclaration::periodCode($row['start'], $row['end']).' <span class="opacitymedium">('.dolifiscDate($row['start']).' - '.dolifiscDate($row['end']).')</span></td>';
	print '<td>'.dolifiscDate($row['deadline']).(!$filed && $row['deadline'] < $today ? ' '.img_warning($langs->trans('DoliFiscLate')) : '').'</td>';
	print '<td>'.($existing ? $existing->getNomUrl(1).' '.$existing->getLibStatut(3) : '<span class="opacitymedium">'.$langs->trans('DoliFiscNotPrepared').'</span>').'</td>';
	print '<td class="right">';
	if (!$existing && $permCreate) {
		print '<a href="'.dol_escape_htmltag($cardUrl.'?action=create&form='.$row['form'].'&period='.$row['start'].'_'.$row['end']).'">'.$langs->trans('DoliFiscPrepare').'</a>';
	}
	print '</td></tr>';
}
print '</table></div>';
print '<div class="opacitymedium small marginbottomonly">'.$langs->trans('DoliFiscDeadlineHelp').'</div>';

// List
print load_fiche_titre($langs->trans('DoliFiscDeclarations'), '', '');
print '<form method="GET" action="'.dol_escape_htmltag($self).'">';
print '<div class="div-table-responsive"><table class="tagtable noborder liste centpercent">';

if ($truncated) {
	print '<tr><td colspan="7">'.info_admin($langs->trans('DoliFiscListTruncated', (string) $maxRows), 0, 0, 'warning').'</td></tr>';
}
print '<tr class="liste_titre_filter">';
print '<td class="liste_titre"></td>';
print '<td class="liste_titre"><select name="search_form" class="flat"><option value=""></option>';
foreach (DoliFiscForms::codes() as $code) {
	print '<option value="'.$code.'"'.($searchForm === $code ? ' selected' : '').'>'.dol_escape_htmltag(DoliFiscForms::get($code)->number).'</option>';
}
print '</select></td>';
print '<td class="liste_titre"><select name="search_year" class="flat"><option value=""></option>';
foreach ($years as $year) {
	print '<option value="'.$year.'"'.($searchYear === $year ? ' selected' : '').'>'.$year.'</option>';
}
print '</select></td>';
print '<td class="liste_titre"></td><td class="liste_titre"></td>';
print '<td class="liste_titre center"><select name="search_status" class="flat"><option value=""></option>';
foreach (array('0' => 'DoliFiscStatusDraft', '1' => 'DoliFiscStatusValidated', '2' => 'DoliFiscStatusFiled') as $value => $label) {
	print '<option value="'.$value.'"'.($searchStatus === (string) $value ? ' selected' : '').'>'.$langs->trans($label).'</option>';
}
print '</select></td>';
print '<td class="liste_titre right">';
print '<button type="submit" class="liste_titre button_search" name="button_search" value="x"><span class="fa fa-search"></span></button>';
print '<button type="submit" class="liste_titre button_removefilter" name="button_removefilter" value="x"><span class="fa fa-remove"></span></button>';
print '</td></tr>';

print '<tr class="liste_titre"><td>'.$langs->trans('Ref').'</td><td>'.$langs->trans('DoliFiscForm').'</td><td>'.$langs->trans('DoliFiscPeriod').'</td>';
print '<td class="right">'.$langs->trans('DoliFiscAmountDue').'</td><td class="right">'.$langs->trans('DoliFiscCredit').'</td><td class="center">'.$langs->trans('Status').'</td><td></td></tr>';

foreach ($list as $declaration) {
	print '<tr class="oddeven"><td class="nowraponall">'.$declaration->getNomUrl(1).'</td>';
	print '<td>'.dol_escape_htmltag($declaration->getForm()->number).'</td>';
	print '<td>'.dolifiscDate($declaration->period_start).' - '.dolifiscDate($declaration->period_end).'</td>';
	print '<td class="right amount">'.price($declaration->amount_due, 0, $langs, 1, -1, 0, 'EUR').'</td>';
	print '<td class="right amount">'.price($declaration->credit_amount, 0, $langs, 1, -1, 0, 'EUR').'</td>';
	print '<td class="center">'.$declaration->getLibStatut(5).'</td><td></td></tr>';
}
if (!$list) {
	print '<tr class="oddeven"><td colspan="7"><span class="opacitymedium">'.$langs->trans('NoRecordFound').'</span></td></tr>';
}
print '</table></div></form>';

llxFooter();
$db->close();
