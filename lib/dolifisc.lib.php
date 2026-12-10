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
	global $langs, $user;

	$count = count($declaration->computed['anomalies'] ?? array()) + count(dolifiscDroppedAmounts($declaration));
	$label = $langs->trans('DoliFiscTabAnomalies').($count ? '<span class="badge marginleftonlyshort">'.((int) $count).'</span>' : '');

	$head = array(
		array(dol_buildpath('/dolifisc/card.php', 1).'?id='.((int) $declaration->id), $langs->trans('DoliFiscTabDeclaration'), 'card'),
		array(dol_buildpath('/dolifisc/anomalies.php', 1).'?id='.((int) $declaration->id), $label, 'anomalies')
	);
	if (DoliFiscEntries::isAvailable($declaration) && $user->hasRight('accounting', 'mouvements', 'lire')) {
		$head[] = array(dol_buildpath('/dolifisc/entries.php', 1).'?id='.((int) $declaration->id), $langs->trans('DoliFiscTabEntries'), 'entries');
	}
	return $head;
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
 * @param int $amount Amount
 * @return string Whole euros with a space between thousands
 */
function dolifiscAmount($amount)
{
	return number_format((int) $amount, 0, ',', ' ');
}

/**
 * @param string $number Number written with a dot
 * @return string Number with the French decimal comma
 */
function dolifiscNumber($number)
{
	return str_replace('.', ',', (string) $number);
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
 * Tells whether a box of a declaration holds nothing: no amount, no typed value.
 *
 * @param DoliFiscDeclaration $declaration Declaration
 * @param string              $key         Box
 * @return bool
 */
function dolifiscIsEmptyBox($declaration, $key)
{
	return empty($declaration->computed['values'][$key]) && empty($declaration->computed['computed'][$key]) && !DoliFiscCalculator::hasManual($declaration->manual, $key);
}

/**
 * Cell of a box: its value, and the only field where it can be replaced. An empty field keeps the computed value,
 * shown inside it.
 *
 * @param DoliFiscDeclaration $declaration Declaration
 * @param string              $key         Box
 * @param array<string,mixed> $field       Definition of the box
 * @param bool                $editable    True to show the field
 * @return string HTML
 */
function dolifiscBoxCell($declaration, $key, array $field, $editable)
{
	global $langs;

	$type = $field['type'];
	$isString = $type === 'text' || $type === 'number';
	$manual = DoliFiscCalculator::hasManual($declaration->manual, $key) ? (string) $declaration->manual[$key] : null;
	$value = (string) ($declaration->computed['values'][$key] ?? ($isString ? '' : 0));
	$auto = (string) ($declaration->computed['computed'][$key] ?? ($isString ? '' : 0));

	// Value shown to the user
	$show = static function ($text) use ($type, $langs) {
		if ($type === 'amount') {
			return dolifiscAmount((int) $text);
		}
		if ($type === 'check') {
			return $langs->transnoentities($text ? 'Yes' : 'No');
		}
		return $type === 'number' ? dolifiscNumber($text) : $text;
	};

	$out = '';
	$bucket = (string) ($field['source'][0] ?? '');
	if ($bucket !== '' && isset($declaration->computed['buckets'][$bucket])) {
		$url = dol_buildpath('/dolifisc/detail.php', 1).'?id='.((int) $declaration->id).'&line='.urlencode($bucket);
		$out .= '<a class="paddingright" href="'.dol_escape_htmltag($url).'">'.img_picto($langs->trans('DoliFiscSeeDetail'), 'fa-search').'</a>';
	}
	if ($manual !== null && $type !== 'text') {
		$out .= '<span class="opacitymedium small paddingright">'.$langs->trans('DoliFiscComputedValue', dol_escape_htmltag($show($auto))).'</span>';
	}

	if (!$editable) {
		$out .= '<strong class="dolifisc-value'.($manual !== null ? ' dolifisc-typed' : '').'">'.dol_nl2br(dol_escape_htmltag($show($value), 0, 1)).'</strong>';
	} else {
		$name = 'field_'.dol_escape_htmltag($key);
		$class = 'flat dolifisc-field'.($manual !== null ? ' dolifisc-typed' : '').($auto === '0' ? ' dolifisc-zero' : '');
		if ($type === 'check') {
			$out .= '<select name="'.$name.'" class="'.$class.'">';
			$options = array('' => $langs->trans('DoliFiscAutomatic').' ('.$langs->trans($auto ? 'Yes' : 'No').')', '1' => $langs->trans('Yes'), '0' => $langs->trans('No'));
			foreach ($options as $option => $label) {
				$selected = $manual === null ? (string) $option === '' : (string) $option === $manual;
				$out .= '<option value="'.$option.'"'.($selected ? ' selected' : '').'>'.$label.'</option>';
			}
			$out .= '</select>';
		} elseif (!empty($field['multiline'])) {
			$out .= '<textarea name="'.$name.'" class="'.$class.' quatrevingtpercent" rows="3" maxlength="1000" placeholder="'.dol_escape_htmltag($auto).'">'.dol_escape_htmltag((string) $manual, 0, 1).'</textarea>';
		} else {
			$max = (int) ($field['max'] ?? 20);
			$size = $type === 'text' ? ($max > 20 ? 'minwidth200' : 'maxwidth100') : 'dolifisc-amount';
			$out .= '<input type="text" name="'.$name.'" class="'.$class.' '.$size.'" value="'.dol_escape_htmltag($type === 'number' ? dolifiscNumber((string) $manual) : (string) $manual).'"';
			$out .= ' placeholder="'.dol_escape_htmltag($show($auto)).'"'.($type === 'text' ? ' maxlength="'.$max.'"' : ' inputmode="decimal"').'>';
		}
	}
	return '<td class="right nowraponall" data-field="'.dol_escape_htmltag($key).'" data-value="'.dol_escape_htmltag($type === 'text' ? '' : $value).'">'.$out.'</td>';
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
