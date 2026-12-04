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
 * Helpers of the pages of the module.
 */

/**
 * Common access control of the pages: module enabled, internal user, permission.
 *
 * @param string $right 'lire', 'creer', 'valider' or 'supprimer'
 * @return void
 */
function dolifiscRestrict($right = 'lire')
{
	global $user;

	if (!isModEnabled('dolifisc') || !empty($user->socid) || !$user->hasRight('dolifisc', 'lire') || !$user->hasRight('dolifisc', $right)) {
		accessforbidden();
	}
}

/**
 * Every action changing data needs the session token.
 *
 * @return void
 */
function dolifiscCheckToken()
{
	global $langs;

	if (currentToken() === '' || GETPOST('token', 'alpha') !== currentToken()) {
		accessforbidden($langs->trans('DoliFiscErrorToken'));
	}
}

/**
 * Page showing only a translated error: the detail is in the log.
 *
 * @param string $key Translation key
 * @return never
 */
function dolifiscFatalError($key)
{
	global $db, $langs;

	llxHeader('', $langs->trans('Error'), '', '', 0, 0, '', '', '', 'mod-dolifisc page-error');
	print info_admin($langs->trans($key), 0, 0, 'error');
	llxFooter();
	$db->close();
	exit;
}

/**
 * @return array<int,array{0:string,1:string,2:string}> Tabs of the setup
 */
function dolifiscAdminPrepareHead()
{
	global $langs;

	return array(
		array(dol_buildpath('/dolifisc/admin/setup.php', 1), $langs->trans('Settings'), 'settings'),
		array(dol_buildpath('/dolifisc/admin/about.php', 1), $langs->trans('About'), 'about')
	);
}

/**
 * @param DoliFiscDeclaration $declaration Declaration
 * @return array<int,array{from:string,to:string,amount:int}> Negative totals the form has no correction line for
 */
function dolifiscDroppedAmounts($declaration)
{
	return array_values(array_filter($declaration->computed['transfers'] ?? array(), static function ($transfer) {
		return $transfer['to'] === '';
	}));
}

/**
 * @param DoliFiscDeclaration $declaration Declaration
 * @return array<int,array{0:string,1:string,2:string}> Tabs of a declaration
 */
function dolifiscDeclarationPrepareHead($declaration)
{
	global $langs;

	$count = count($declaration->computed['anomalies'] ?? array()) + count(dolifiscDroppedAmounts($declaration));
	$label = $langs->trans('DoliFiscTabAnomalies').($count ? '<span class="badge marginleftonlyshort">'.((int) $count).'</span>' : '');

	return array(
		array(dol_buildpath('/dolifisc/card.php', 1).'?id='.((int) $declaration->id), $langs->trans('DoliFiscTabDeclaration'), 'card'),
		array(dol_buildpath('/dolifisc/anomalies.php', 1).'?id='.((int) $declaration->id), $label, 'anomalies')
	);
}

/**
 * @param string $date Date Y-m-d
 * @return string Date in the format of the user
 */
function dolifiscDate($date)
{
	if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $date, $m)) {
		return '';
	}
	return dol_print_date(dol_mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]), 'day');
}

/**
 * Label of a box of a form.
 *
 * @param array<string,mixed> $field Field definition
 * @return string Escaped label
 */
function dolifiscFieldLabel(array $field)
{
	global $langs;

	$label = $langs->trans($field['label']);
	$details = array();
	if ($field['column'] === 'base') {
		$details[] = $langs->trans('DoliFiscColumnBase');
	} elseif ($field['column'] === 'tax') {
		$details[] = $langs->trans('DoliFiscColumnTax');
	}
	// Row of a table: a category (translation key) or its number
	if (isset($field['row'])) {
		$row = (string) $field['row'];
		$details[] = strpos($row, 'DoliFisc') === 0 ? $langs->trans($row) : $langs->trans('DoliFiscTableRow', $row);
	}
	if (isset($field['sublabel'])) {
		$details[] = $langs->trans($field['sublabel']);
	}
	if ($details) {
		$label .= ' <span class="opacitymedium">('.implode(', ', $details).')</span>';
	}
	return $label;
}

/**
 * @param array{code:string,params:array<int,string>} $error Blocking error
 * @return string Translated message
 */
function dolifiscErrorMessage(array $error)
{
	global $langs;

	$params = array_pad($error['params'], 2, '');
	return $langs->trans('DoliFiscError'.$error['code'], dol_escape_htmltag($params[0]), dol_escape_htmltag($params[1]));
}

/**
 * @param array{code:string,params:array<int,string>} $warning Warning of a form about a period or a value
 * @return string HTML box
 */
function dolifiscWarningBox(array $warning)
{
	global $langs;

	$params = array_pad($warning['params'], 1, '');
	$level = $warning['code'] === 'SimplifiedLastYear' ? 'info' : 'warning';
	return info_admin($langs->trans('DoliFiscWarning'.$warning['code'], dol_escape_htmltag($params[0])), 0, 0, $level);
}

/**
 * Link to the document behind an amount or an anomaly.
 *
 * @param string $type Source type
 * @param int    $id   Source id
 * @param string $ref  Reference
 * @return string HTML
 */
function dolifiscSourceLink($type, $id, $ref)
{
	global $user, $langs;

	$map = array(
		'facture' => array('/compta/facture/card.php?facid=', 'bill', $user->hasRight('facture', 'lire'), 'DoliFiscSourceInvoice'),
		'facture_fourn' => array('/fourn/facture/card.php?facid=', 'supplier_invoice', $user->hasRight('fournisseur', 'facture', 'lire'), 'DoliFiscSourceSupplierInvoice'),
		'expensereport' => array('/expensereport/card.php?id=', 'trip', $user->hasRight('expensereport', 'lire'), 'DoliFiscSourceExpenseReport')
	);
	if (!isset($map[$type]) || $id <= 0) {
		return dol_escape_htmltag($ref);
	}
	list($url, $picto, $allowed, $label) = $map[$type];
	$out = img_picto($langs->trans($label), $picto, 'class="pictofixedwidth"');
	if (!$allowed) {
		return $out.dol_escape_htmltag($ref);
	}
	return '<a href="'.DOL_URL_ROOT.$url.((int) $id).'">'.$out.dol_escape_htmltag($ref).'</a>';
}
