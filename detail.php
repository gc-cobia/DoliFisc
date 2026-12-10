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
 * Documents behind a line of a declaration.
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
$line = GETPOST('line', 'aZ09');

// Fields of the form fed by this line
$boxes = array();
foreach ($object->getForm()->getFields() as $key => $field) {
	if (!empty($field['source']) && $field['source'][0] === $line) {
		$boxes[$key] = $field;
	}
}
if (!$boxes) {
	accessforbidden($langs->trans('DoliFiscNotFound'), 0, 0, 1);
}
try {
	$lines = $object->getLines($line);
} catch (RuntimeException $exception) {
	dolifiscFatalError($object->error);
}

llxHeader('', $langs->trans('DoliFiscDetailTitle', $line), '', '', 0, 0, '', '', '', 'mod-dolifisc page-detail');

print dol_get_fiche_head(dolifiscDeclarationPrepareHead($object), 'card', $langs->trans('DoliFiscDeclaration'), -1, $object->picto);
$linkback = '<a href="'.dol_buildpath('/dolifisc/card.php', 1).'?id='.((int) $object->id).'">'.$langs->trans('DoliFiscBackToDeclaration').'</a>';
dol_banner_tab($object, 'id', $linkback, 0, 'rowid', 'ref');
print dol_get_fiche_end();

$first = reset($boxes);
print load_fiche_titre($langs->trans('DoliFiscDetailTitle', $line).' - '.$langs->trans($first['label']), '', '');

print '<table class="border centpercent tableforfield marginbottomonly">';
foreach ($boxes as $key => $field) {
	print '<tr><td class="titlefield">'.dolifiscFieldLabel($field).'</td><td>';
	print $langs->trans('DoliFiscColumnComputed').' : <strong>'.DoliFiscPdf::formatAmount((int) ($object->computed['computed'][$key] ?? 0)).'</strong>';
	print ' - '.$langs->trans('DoliFiscColumnValue').' : <strong>'.DoliFiscPdf::formatAmount((int) ($object->computed['values'][$key] ?? 0)).'</strong>';
	print '</td></tr>';
}
print '</table>';

print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('DoliFiscSource').'</td><td>'.$langs->trans('ThirdParty').'</td><td>'.$langs->trans('Date').'</td>';
print '<td class="right">'.$langs->trans('DoliFiscRate').'</td><td class="right">'.$langs->trans('DoliFiscFactor').'</td>';
print '<td class="right">'.$langs->trans('DoliFiscColumnBase').'</td><td class="right">'.$langs->trans('DoliFiscColumnTax').'</td></tr>';

// Third parties of the invoices, read once, and only for a user allowed to see them
$thirdparties = array();
$permThirdparty = $user->hasRight('societe', 'lire');
foreach ($permThirdparty ? array('facture' => 'facture', 'facture_fourn' => 'facture_fourn') : array() as $type => $table) {
	$ids = array();
	foreach ($lines as $row) {
		if ($row->source_type === $type) {
			$ids[(int) $row->fk_source] = (int) $row->fk_source;
		}
	}
	if (!$ids) {
		continue;
	}
	$sql = "SELECT f.rowid, s.rowid as socid, s.nom FROM ".$db->prefix().$table." as f";
	$sql .= " INNER JOIN ".$db->prefix()."societe as s ON s.rowid = f.fk_soc";
	$sql .= " WHERE f.rowid IN (".$db->sanitize(implode(',', $ids)).")";
	$sql .= " AND f.entity IN (".$db->sanitize(getEntity($type === 'facture' ? 'invoice' : 'supplier_invoice', 0)).")";
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog('dolifisc detail.php: unable to read the third parties', LOG_ERR);
	}
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$thirdparties[$type][(int) $obj->rowid] = array((int) $obj->socid, $obj->nom);
	}
}

$totalBase = 0.0;
$totalVat = 0.0;
foreach ($lines as $row) {
	$totalBase += (float) $row->base_ht;
	$totalVat += (float) $row->vat;
	$thirdparty = $thirdparties[$row->source_type][(int) $row->fk_source] ?? null;
	print '<tr class="oddeven"><td class="nowraponall">'.dolifiscSourceLink($row->source_type, (int) $row->fk_source, (string) $row->source_ref).'</td>';
	print '<td>';
	if ($thirdparty) {
		print '<a href="'.DOL_URL_ROOT.'/societe/card.php?socid='.$thirdparty[0].'">'.dol_escape_htmltag($thirdparty[1]).'</a>';
	} elseif (!$permThirdparty) {
		print '<span class="opacitymedium">'.$langs->trans('DoliFiscThirdpartyHidden').'</span>';
	}
	print '</td><td>'.dolifiscDate((string) $row->date_source).'</td>';
	print '<td class="right">'.vatrate((string) (float) $row->rate, true).'</td>';
	print '<td class="right">'.price((float) $row->factor * 100, 0, $langs, 1, -1, 2).' %</td>';
	print '<td class="right amount">'.price((float) $row->base_ht, 0, $langs, 1, -1, 2).'</td>';
	print '<td class="right amount">'.price((float) $row->vat, 0, $langs, 1, -1, 2).'</td></tr>';
}
if (!$lines) {
	print '<tr class="oddeven"><td colspan="7"><span class="opacitymedium">'.$langs->trans('NoRecordFound').'</span></td></tr>';
} else {
	print '<tr class="liste_total"><td colspan="5">'.$langs->trans('Total').'</td><td class="right amount">'.price($totalBase, 0, $langs, 1, -1, 2).'</td><td class="right amount">'.price($totalVat, 0, $langs, 1, -1, 2).'</td></tr>';
}
print '</table></div>';
print '<div class="opacitymedium small">'.$langs->trans('DoliFiscDetailHelp').'</div>';

llxFooter();
$db->close();
