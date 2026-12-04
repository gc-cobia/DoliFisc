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
 * Setup of the module.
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
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/dolifisc/class/settings.class.php');
dol_include_once('/dolifisc/lib/dolifisc.lib.php');

$langs->loadLangs(array('admin', 'dolifisc@dolifisc'));

if (!$user->admin || !isModEnabled('dolifisc')) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$self = dol_buildpath('/dolifisc/admin/setup.php', 1);

// Constant => input filter
$settings = array(
	'DOLIFISC_REGIME' => 'aZ09',
	'DOLIFISC_PERIODICITY' => 'aZ09',
	'DOLIFISC_DEADLINE_DAY' => 'alphanohtml',
	'DOLIFISC_SIE_ADDRESS' => 'nohtml',
	'DOLIFISC_SIE_CODE' => 'alphanohtml',
	'DOLIFISC_DOSSIER_NUMBER' => 'alphanohtml',
	'DOLIFISC_DOSSIER_KEY' => 'alphanohtml',
	'DOLIFISC_SIGNER_NAME' => 'alphanohtml',
	'DOLIFISC_SIGNER_PHONE' => 'alphanohtml',
	'DOLIFISC_SIGNER_QUALITY' => 'alphanohtml',
	'DOLIFISC_SIGN_PLACE' => 'alphanohtml',
	'DOLIFISC_ACTIVITY' => 'alphanohtml',
	'DOLIFISC_PAYMENT_MODE' => 'aZ09',
	'DOLIFISC_IMMO_ACCOUNT_PREFIXES' => 'alphanohtml',
	'DOLIFISC_ASSET_SALE_ACCOUNT_PREFIXES' => 'alphanohtml',
	'DOLIFISC_RC_DEFAULT_RATE' => 'alphanohtml'
);

if ($action === 'update') {
	dolifiscCheckToken();
	$errors = 0;
	$refused = array();
	foreach ($settings as $name => $filter) {
		if (!GETPOSTISSET($name)) {
			continue;
		}
		$value = trim((string) GETPOST($name, $filter));
		// A refused value keeps the previous one
		$error = DoliFiscSettings::settingError($name, $value);
		if ($error !== '') {
			$refused[] = $langs->trans($error, $langs->transnoentitiesnoconv($name), (string) (DoliFiscSettings::LENGTHS[$name] ?? ''));
			continue;
		}
		if ($name === 'DOLIFISC_RC_DEFAULT_RATE') {
			$value = str_replace(',', '.', $value);
		}
		if (dolibarr_set_const($db, $name, $value, 'chaine', 0, '', $conf->entity) < 0) {
			$errors++;
		}
	}
	if ($refused) {
		setEventMessages('', $refused, 'errors');
	}

	// Mapping rules: the kept ones, then the new one
	$rules = array();
	$removed = GETPOST('delete_rule', 'array');
	foreach (DoliFiscSettings::rules() as $index => $rule) {
		if (!in_array((string) $index, (array) $removed, true)) {
			$rules[] = $rule;
		}
	}
	$value = trim((string) GETPOST('new_value', 'alphanohtml'));
	if ($value !== '') {
		$direction = GETPOST('new_direction', 'aZ09');
		$type = GETPOST('new_type', 'aZ09');
		$target = $direction === 'sale' ? GETPOST('new_target_sale', 'aZ09') : GETPOST('new_target_purchase', 'aZ09');
		if (DoliFiscSettings::isValidRule($direction, $type, $value, $target)) {
			$rules[] = array('direction' => $direction, 'type' => $type, 'value' => $value, 'target' => $target);
		} else {
			setEventMessages($langs->trans('DoliFiscErrorRule'), null, 'errors');
		}
	}
	if (dolibarr_set_const($db, 'DOLIFISC_MAPPING_RULES', (string) json_encode($rules), 'chaine', 0, '', $conf->entity) < 0) {
		$errors++;
	}

	if ($errors) {
		setEventMessages($langs->trans('Error'), null, 'errors');
	} else {
		setEventMessages($langs->trans($refused ? 'DoliFiscSetupPartiallySaved' : 'SetupSaved'), null, $refused ? 'warnings' : 'mesgs');
	}
	header('Location: '.$self);
	exit;
}

llxHeader('', $langs->trans('DoliFiscSetup'), '', '', 0, 0, '', '', '', 'mod-dolifisc page-admin');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('DoliFiscSetup'), $linkback, 'title_setup');
print dol_get_fiche_head(dolifiscAdminPrepareHead(), 'settings', $langs->trans('DoliFiscMenu'), -1, 'fa-file-invoice');

print '<form method="POST" action="'.dol_escape_htmltag($self).'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="update">';

$row = static function ($name, $input, $help = true) use ($langs) {
	print '<tr class="oddeven"><td class="titlefieldmiddle">'.$langs->trans($name).($help ? '<br><span class="opacitymedium small">'.$langs->trans($name.'Help').'</span>' : '').'</td><td>'.$input.'</td></tr>';
};
$text = static function ($name, $default = '', $size = 'minwidth200', $max = 64) {
	return '<input type="text" class="flat '.$size.'" maxlength="'.((int) $max).'" name="'.$name.'" value="'.dol_escape_htmltag(getDolGlobalString($name, $default)).'">';
};
$select = static function ($name, array $options, $default) use ($langs) {
	$out = '<select class="flat minwidth200" name="'.$name.'">';
	foreach ($options as $value => $label) {
		$out .= '<option value="'.$value.'"'.(getDolGlobalString($name, $default) === $value ? ' selected' : '').'>'.$langs->trans($label).'</option>';
	}
	return $out.'</select>';
};

print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td colspan="2">'.$langs->trans('DoliFiscSetupDeclaration').'</td></tr>';
$row('DOLIFISC_REGIME', $select('DOLIFISC_REGIME', array('normal' => 'DoliFiscRegime_normal', 'simplified' => 'DoliFiscRegime_simplified', 'agricultural' => 'DoliFiscRegime_agricultural'), 'normal'));
$row('DOLIFISC_PERIODICITY', $select('DOLIFISC_PERIODICITY', array('monthly' => 'DoliFiscMonthly', 'quarterly' => 'DoliFiscQuarterly'), 'monthly'));
$row('DOLIFISC_DEADLINE_DAY', '<input type="number" min="1" max="28" class="flat width75" name="DOLIFISC_DEADLINE_DAY" value="'.getDolGlobalInt('DOLIFISC_DEADLINE_DAY', 15).'">');
$row('DOLIFISC_PAYMENT_MODE', $select('DOLIFISC_PAYMENT_MODE', array('transfer' => 'DoliFiscPaymentTransfer', 'imputation' => 'DoliFiscPaymentImputation', 'none' => 'DoliFiscPaymentNone'), 'transfer'));

print '<tr class="liste_titre"><td colspan="2">'.$langs->trans('DoliFiscSetupIdentity').'</td></tr>';
$row('DOLIFISC_SIE_ADDRESS', '<textarea class="flat quatrevingtpercent" rows="4" maxlength="300" name="DOLIFISC_SIE_ADDRESS">'.dol_escape_htmltag(getDolGlobalString('DOLIFISC_SIE_ADDRESS'), 0, 1).'</textarea>');
$row('DOLIFISC_SIE_CODE', $text('DOLIFISC_SIE_CODE', '', 'width150', 12));
$row('DOLIFISC_DOSSIER_NUMBER', $text('DOLIFISC_DOSSIER_NUMBER', '', 'width150', 16), false);
$row('DOLIFISC_DOSSIER_KEY', $text('DOLIFISC_DOSSIER_KEY', '', 'width50', 2));
$row('DOLIFISC_SIGNER_NAME', $text('DOLIFISC_SIGNER_NAME', '', 'minwidth200', 40));
$row('DOLIFISC_SIGNER_PHONE', $text('DOLIFISC_SIGNER_PHONE', '', 'minwidth200', 24));
$row('DOLIFISC_SIGNER_QUALITY', $text('DOLIFISC_SIGNER_QUALITY', '', 'minwidth200', 40));
$row('DOLIFISC_SIGN_PLACE', $text('DOLIFISC_SIGN_PLACE', '', 'minwidth200', 40));
$row('DOLIFISC_ACTIVITY', $text('DOLIFISC_ACTIVITY', '', 'minwidth400', 80));

print '<tr class="liste_titre"><td colspan="2">'.$langs->trans('DoliFiscSetupCalculation').'</td></tr>';
$row('DOLIFISC_IMMO_ACCOUNT_PREFIXES', $text('DOLIFISC_IMMO_ACCOUNT_PREFIXES', '2'));
$row('DOLIFISC_ASSET_SALE_ACCOUNT_PREFIXES', $text('DOLIFISC_ASSET_SALE_ACCOUNT_PREFIXES', '775'));
$row('DOLIFISC_RC_DEFAULT_RATE', $text('DOLIFISC_RC_DEFAULT_RATE', '20', 'width75', 6));

$modes = array();
foreach (array('sale_goods' => array('TAX_MODE_SELL_PRODUCT', 'invoice'), 'sale_service' => array('TAX_MODE_SELL_SERVICE', 'payment'), 'buy_goods' => array('TAX_MODE_BUY_PRODUCT', 'invoice'), 'buy_service' => array('TAX_MODE_BUY_SERVICE', 'payment')) as $key => $constant) {
	$modes[] = $langs->trans('DoliFiscMode_'.$key).' : '.$langs->trans(getDolGlobalString($constant[0], $constant[1]) === 'payment' ? 'DoliFiscModePayment' : 'DoliFiscModeInvoice');
}
print '<tr class="oddeven"><td>'.$langs->trans('DoliFiscExigibility').'<br><span class="opacitymedium small">'.$langs->trans('DoliFiscExigibilityHelp').'</span></td>';
print '<td>'.implode('<br>', $modes).'<br><a href="'.DOL_URL_ROOT.'/admin/taxes.php">'.$langs->trans('DoliFiscChangeInTaxSetup').'</a></td></tr>';
print '</table>';

// Mapping rules
$targetLabel = static function ($target) use ($langs) {
	return $langs->trans('DoliFiscTarget_'.$target);
};
print '<br><div class="opacitymedium marginbottomonly">'.$langs->trans('DoliFiscRulesHelp').'</div>';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('DoliFiscRuleDirection').'</td><td>'.$langs->trans('DoliFiscRuleType').'</td><td>'.$langs->trans('DoliFiscRuleValue').'</td><td>'.$langs->trans('DoliFiscRuleTarget').'</td><td class="center">'.$langs->trans('Delete').'</td></tr>';
foreach (DoliFiscSettings::rules() as $index => $rule) {
	print '<tr class="oddeven"><td>'.$langs->trans('DoliFiscDirection_'.$rule['direction']).'</td><td>'.$langs->trans('DoliFiscRuleType_'.$rule['type']).'</td>';
	print '<td>'.dol_escape_htmltag($rule['value']).'</td><td>'.$targetLabel($rule['target']).'</td>';
	print '<td class="center"><input type="checkbox" name="delete_rule[]" value="'.((int) $index).'"></td></tr>';
}
print '<tr class="oddeven"><td><select class="flat" name="new_direction"><option value="sale">'.$langs->trans('DoliFiscDirection_sale').'</option><option value="purchase">'.$langs->trans('DoliFiscDirection_purchase').'</option></select></td>';
print '<td><select class="flat" name="new_type"><option value="account">'.$langs->trans('DoliFiscRuleType_account').'</option><option value="vatcode">'.$langs->trans('DoliFiscRuleType_vatcode').'</option></select></td>';
print '<td><input type="text" class="flat width100" maxlength="32" name="new_value"></td><td>';
foreach (array('sale' => DoliFiscClassifier::saleRuleTargets(), 'purchase' => DoliFiscClassifier::purchaseRuleTargets()) as $direction => $targets) {
	print '<div>'.$langs->trans('DoliFiscIfDirection_'.$direction).' <select class="flat maxwidth400" name="new_target_'.$direction.'">';
	foreach ($targets as $target) {
		print '<option value="'.$target.'">'.$targetLabel($target).'</option>';
	}
	print '</select></div>';
}
print '</td><td></td></tr>';
print '</table>';

print '<div class="center margintoponly"><input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->transnoentities('Save')).'"></div>';
print '</form>';
print dol_get_fiche_end();

llxFooter();
$db->close();
