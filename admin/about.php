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
 * About page.
 */

$res = 0;
if (!empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
	$res = @include str_replace('..', '', $_SERVER['CONTEXT_DOCUMENT_ROOT']).'/main.inc.php';
}
if (!$res && file_exists('../../main.inc.php')) {
	$res = @include '../../main.inc.php';
}
if (!$res && file_exists('../../../main.inc.php')) {
	$res = @include '../../../main.inc.php';
}
if (!$res) {
	die('Include of main fails');
}
dol_include_once('/dolifisc/class/forms/registry.class.php');
dol_include_once('/dolifisc/core/modules/modDoliFisc.class.php');
dol_include_once('/dolifisc/lib/dolifisc.lib.php');

$langs->loadLangs(array('admin', 'dolifisc@dolifisc'));

if (!$user->admin || !isModEnabled('dolifisc')) {
	accessforbidden();
}

llxHeader('', $langs->trans('About'), '', '', 0, 0, '', '', '', 'mod-dolifisc page-admin-about');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('DoliFiscSetup'), $linkback, 'title_setup');
print dol_get_fiche_head(dolifiscAdminPrepareHead(), 'about', $langs->trans('DoliFiscMenu'), -1, 'fa-file-invoice');

$module = new modDoliFisc($db);
print '<p>'.$langs->trans('ModuleDoliFiscDescLong').'</p>';
print '<table class="noborder centpercent">';
print '<tr class="oddeven"><td class="titlefield">'.$langs->trans('Version').'</td><td>'.dol_escape_htmltag($module->version).'</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('License').'</td><td>GPL v3+</td></tr>';
foreach (DoliFiscForms::codes() as $code) {
	$form = DoliFiscForms::get($code);
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($form->number).'</td><td>'.$langs->trans($form->label).' - '.$langs->trans('DoliFiscVintage', (string) $form->vintage).'</td></tr>';
}
print '</table>';
print info_admin($langs->trans('DoliFiscNoTeletransmission'), 0, 0, 'info');
print info_admin($langs->trans('DoliFiscLegalContext'), 0, 0, 'info');
print info_admin($langs->trans('DoliFiscDisclaimer'), 0, 0, 'warning');

print dol_get_fiche_end();
llxFooter();
$db->close();
