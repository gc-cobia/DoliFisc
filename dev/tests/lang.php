<?php
/*
 * DoliFisc: every translation key used by the module is defined, once, and can be formatted.
 * Usage: dev/tests/run.sh lang
 */

require __DIR__.'/lib/assert.php';

$root = dirname(__DIR__, 2);
require $root.'/class/classifier.class.php';
require $root.'/class/forms/registry.class.php';
require $root.'/class/entries.class.php';

$defined = array();
foreach (file($root.'/langs/fr_FR/dolifisc.lang', FILE_IGNORE_NEW_LINES) as $number => $line) {
	if ($line === '' || $line[0] === '#') {
		continue;
	}
	list($key, $value) = array_pad(explode('=', $line, 2), 2, null);
	check($value !== null, 'line '.($number + 1).' without value');
	check(!isset($defined[$key]), 'key defined twice: '.$key);
	$defined[$key] = (string) $value;
	// A lone percent sign breaks the sprintf() of Translate::trans()
	check(!preg_match('/%(?![s%])/', str_replace('%%', '', (string) $value)), 'percent sign to double in '.$key);
}

// Keys written literally in the code
$used = array();
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
	$path = substr($file->getPathname(), strlen($root) + 1);
	if (substr($path, -4) !== '.php' || preg_match('#^(dev|\.agents|\.claude|\.git)/#', $path)) {
		continue;
	}
	$code = file_get_contents($file->getPathname());
	preg_match_all("/'((?:DoliFisc|ModuleDoliFisc)[A-Za-z0-9_]*)'/", $code, $matches);
	foreach ($matches[1] as $key) {
		$used[$key] = $path;
	}
}
// Class names, and prefixes completed at run time (listed below)
$ignored = '/^(DoliFisc|DoliFisc(Actions|Aggregator|Calculator|Classifier|Collector|Consistency|Declaration_?|Exigibility|Form|Form3310A|Form3514|Form3519|FormCA3|FormCA12|FormCA12A|TaxForm|Entries|Forms|Periods|Settings)|DoliFisc(Anomaly|Error|Warning|Level_|Mode_|Target_|Direction_|Entry_|RuleType_|IfDirection_|Regime_|Tax_|Sub|SubVehicle_|(3310A|3514|3519|CA3|CA12|CA12A)_|CA3_C))$/';
foreach ($used as $key => $path) {
	if (!preg_match($ignored, $key) || $key === 'DoliFiscDeclaration' || $key === 'DoliFiscForm') {
		check(isset($defined[$key]), 'missing key '.$key.' ('.$path.')');
	}
}

// Keys built at run time
$expected = array();
foreach (DoliFiscForms::codes() as $code) {
	$form = DoliFiscForms::get($code);
	$fields = $form->getFields();
	$expected = array_merge($expected, array($form->label), array_values($form->getSections()), array_column($fields, 'label'), array_column($fields, 'sublabel'));
	foreach (array_column($fields, 'row') as $row) {
		if (strpos((string) $row, 'DoliFisc') === 0) {
			$expected[] = $row;
		}
	}
}
foreach (array('classifier', 'collector') as $name) {
	preg_match_all("/(?:'code' => |LEVEL_[A-Z]+, )(?:\\\$sale \? )?'([A-Z][A-Za-z]+)'(?: : '([A-Z][A-Za-z]+)')?/", file_get_contents($root.'/class/'.$name.'.class.php'), $matches);
	foreach (array_filter(array_merge($matches[1], $matches[2])) as $code) {
		$expected[] = 'DoliFiscAnomaly'.$code;
	}
}
array_push($expected, 'DoliFiscAnomalyUnknownRate', 'DoliFiscAnomalyImportNotSimplified');
// Blocking errors ($errors[] or returned by check()) and warnings of the forms
foreach (array_merge(glob($root.'/class/forms/*.class.php'), array($root.'/class/declaration.class.php', $root.'/class/entries.class.php')) as $path) {
	$code = file_get_contents($path);
	preg_match_all("/\\\$(errors|warnings)\[[^\n]*\] = array\('code' => '([A-Za-z0-9]+)'/", $code, $matches, PREG_SET_ORDER);
	preg_match_all("/return array\(array\('code' => '([A-Za-z0-9]+)'/", $code, $returned);
	foreach ($matches as $match) {
		$expected[] = ($match[1] === 'errors' ? 'DoliFiscError' : 'DoliFiscWarning').$match[2];
	}
	foreach ($returned[1] as $found) {
		$expected[] = (in_array($found, array('NoRefundAmount'), true) ? 'DoliFiscError' : 'DoliFiscWarning').$found;
	}
}
foreach (array_keys(DoliFiscEntries::ROLES) as $role) {
	$expected[] = 'DoliFiscEntry_'.$role;
}
$expected = array_merge($expected, array_keys(DoliFiscSettings::ACCOUNTS));
foreach (array('normal', 'simplified', 'agricultural') as $regime) {
	$expected[] = 'DoliFiscRegime_'.$regime;
}
foreach (array('error', 'warning', 'info') as $level) {
	$expected[] = 'DoliFiscLevel_'.$level;
}
foreach (array('sale_goods', 'sale_service', 'buy_goods', 'buy_service') as $mode) {
	$expected[] = 'DoliFiscMode_'.$mode;
}
foreach (array_merge(DoliFiscClassifier::saleRuleTargets(), DoliFiscClassifier::purchaseRuleTargets()) as $target) {
	$expected[] = 'DoliFiscTarget_'.$target;
}
array_push($expected, 'DoliFiscDirection_sale', 'DoliFiscDirection_purchase', 'DoliFiscRuleType_account', 'DoliFiscRuleType_vatcode', 'DoliFiscIfDirection_sale', 'DoliFiscIfDirection_purchase');
foreach (array_unique($expected) as $key) {
	check(isset($defined[$key]), 'missing key '.$key);
}

finish();
