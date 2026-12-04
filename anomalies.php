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
 * Anomalies of a declaration: what was not counted, and what must be checked.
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

$langs->loadLangs(array('dolifisc@dolifisc', 'bills'));

dolifiscRestrict('lire');

$object = new DoliFiscDeclaration($db);
$result = GETPOSTINT('id') > 0 ? $object->fetch(GETPOSTINT('id')) : 0;
if ($result < 0) {
	dolifiscFatalError($object->error);
}
if ($result === 0) {
	accessforbidden($langs->trans('DoliFiscNotFound'), 0, 0, 1);
}

llxHeader('', $langs->trans('DoliFiscTabAnomalies'), '', '', 0, 0, '', '', '', 'mod-dolifisc page-anomalies');

print dol_get_fiche_head(dolifiscDeclarationPrepareHead($object), 'anomalies', $langs->trans('DoliFiscDeclaration'), -1, $object->picto);
$linkback = '<a href="'.dol_buildpath('/dolifisc/index.php', 1).'">'.$langs->trans('BackToList').'</a>';
dol_banner_tab($object, 'id', $linkback, 0, 'rowid', 'ref');
print dol_get_fiche_end();

$anomalies = $object->computed['anomalies'] ?? array();
$order = array('error' => 0, 'warning' => 1, 'info' => 2);
usort($anomalies, static function ($a, $b) use ($order) {
	return ($order[$a['level']] <=> $order[$b['level']]) ?: strcmp($a['code'].$a['source_ref'], $b['code'].$b['source_ref']);
});

print '<div class="opacitymedium marginbottomonly">'.$langs->trans('DoliFiscAnomaliesHelp').'</div>';
print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('DoliFiscLevel').'</td><td>'.$langs->trans('DoliFiscSource').'</td><td>'.$langs->trans('Description').'</td>';
print '<td class="right">'.$langs->trans('DoliFiscColumnBase').'</td><td class="right">'.$langs->trans('DoliFiscColumnTax').'</td></tr>';

$badges = array('error' => 'badge-danger', 'warning' => 'badge-warning', 'info' => 'badge-info');
$dropped = dolifiscDroppedAmounts($object);
foreach ($dropped as $transfer) {
	print '<tr class="oddeven" data-code="NegativeDropped">';
	print '<td><span class="badge badge-danger">'.$langs->trans('DoliFiscLevel_error').'</span></td><td></td>';
	print '<td>'.$langs->trans('DoliFiscTransferDropped', (string) $transfer['amount'], dol_escape_htmltag($transfer['from'])).'</td>';
	print '<td></td><td></td></tr>';
}
foreach ($anomalies as $anomaly) {
	// Without a source document, the reference holds a number of documents
	$isCount = $anomaly['source_type'] === '';
	print '<tr class="oddeven" data-code="'.dol_escape_htmltag($anomaly['code']).'">';
	print '<td><span class="badge '.($badges[$anomaly['level']] ?? 'badge-info').'">'.$langs->trans('DoliFiscLevel_'.$anomaly['level']).'</span></td>';
	print '<td class="nowraponall">'.($isCount ? '' : dolifiscSourceLink($anomaly['source_type'], (int) $anomaly['source_id'], (string) $anomaly['source_ref'])).'</td>';
	print '<td>'.$langs->trans('DoliFiscAnomaly'.$anomaly['code'], $isCount ? (string) (int) $anomaly['source_ref'] : '').'</td>';
	print '<td class="right amount">'.($isCount ? '' : price((float) $anomaly['base'], 0, $langs, 1, -1, 2)).'</td>';
	print '<td class="right amount">'.($isCount ? '' : price((float) $anomaly['vat'], 0, $langs, 1, -1, 2)).'</td></tr>';
}
if (!$anomalies && !$dropped) {
	print '<tr class="oddeven"><td colspan="5"><span class="opacitymedium">'.$langs->trans('DoliFiscNoAnomaly').'</span></td></tr>';
}
print '</table></div>';

llxFooter();
$db->close();
