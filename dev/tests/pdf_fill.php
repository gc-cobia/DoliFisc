<?php
/*
 * Visual check of the positions: every form with EVERY box and header field filled.
 *
 * Usage:  dev/tests/run.sh pdf [output folder]      (needs the lab: dev/lab/up.sh)
 * Then render and read every page:  python3 -I dev/tests/render.py <output folder>
 *
 * The amount written in a box is its 4 digit code written twice (9790979 for code 0979), plus 1 for the tax
 * column, so that each value can be matched with the code printed next to its box. Boxes without a code get
 * 9000000 plus their rank. Form codes after the output folder restrict the generation.
 */

require __DIR__.'/lib/lab.php';

dol_include_once('/dolifisc/class/declaration.class.php');

$output = $argv[1] ?? dirname(__DIR__).'/.tmp-tests';
if (!is_dir($output) && !mkdir($output, 0700, true)) {
	exit(1);
}

$identity = array(
	'company_name' => 'SOCIÉTÉ DE VÉRIFICATION DES POSITIONS SARL',
	'company_address' => "123 avenue des Cases Bien Remplies\nBâtiment B - 3e étage\n97400 Saint-Denis Cedex",
	'company_block' => "SOCIÉTÉ DE VÉRIFICATION DES POSITIONS SARL\n123 avenue des Cases Bien Remplies\nBâtiment B - 3e étage\n97400 Saint-Denis Cedex",
	'siret' => '12345678900012',
	'siren' => '123456789',
	'vat_number' => 'FR32123456789',
	'vat_siret' => 'FR3212345678900012',
	'key_siret' => '3212345678900012',
	'dossier_full' => '12345647',
	'sie_address' => "SERVICE DES IMPÔTS DES ENTREPRISES\n6 rue Paganini - Pôle professionnel\n75972 Paris Cedex 20",
	'sie_code' => '7501234',
	'dossier' => '987654321012',
	'dossier_key' => '47',
	'sign_name' => 'M. Signataire',
	'sign_name_quality' => 'M. Jean Signataire, gérant',
	'sign_place' => 'Saint-Denis',
	'activity' => 'Travaux de vérification des formulaires officiels',
	'phone' => '01 23 45 67 89'
);

// Periods per kind: the second one is an offset fiscal year or another semester
$periods = array(
	'vat' => array(array('2026-03-01', '2026-03-31'), array('2026-01-02', '2026-03-31')),
	'year' => array(array('2026-01-01', '2026-12-31'), array('2025-04-01', '2026-03-31')),
	'half' => array(array('2026-07-01', '2026-12-31'), array('2026-01-01', '2026-06-30'))
);
$wanted = array_slice($argv, 2);

foreach (DoliFiscForms::codes() as $code) {
	if ($wanted && !in_array($code, $wanted, true)) {
		continue;
	}
	$form = DoliFiscForms::get($code);
	$values = array();
	$rank = 0;
	foreach ($form->getFields() as $key => $field) {
		$rank++;
		if ($field['type'] === 'check') {
			$values[$key] = 1;
		} elseif ($field['type'] === 'number') {
			$values[$key] = '12345.5';
		} elseif ($field['type'] === 'text') {
			if (!empty($field['multiline'])) {
				$values[$key] = "Correspondance : première ligne de test, assez longue pour vérifier que le texte reste dans le cadre prévu à cet effet sur le formulaire officiel.\nDeuxième ligne : éàçèù € 1234567890.\nTroisième ligne.";
			} elseif (isset($field['centers'])) {
				$values[$key] = substr('2026123456789', 0, count($field['centers']));
			} else {
				$sample = array('22A' => '95', 'NB_VIR' => '2', 'AMOUNT' => '123 456', 'VII_AMOUNT' => '123 456');
				$values[$key] = $sample[$key] ?? mb_substr('Texte de test é 123456789 abcdefghij', 0, (int) ($field['max'] ?? 12));
			}
		} else {
			$values[$key] = $field['code'] !== '' ? (int) ($field['code'].$field['code']) + ($field['column'] === 'tax' ? 1 : 0) : 9000000 + $rank;
		}
	}
	$pdf = new DoliFiscPdf($form);
	// Realistic amounts too, in particular in the narrow "of which" areas
	$usual = $values;
	foreach ($form->getFields() as $key => $field) {
		if ($field['type'] === 'amount') {
			$usual[$key] = 12345;
		}
	}
	$data = array();
	foreach ($periods[$form->periodKind] as $i => $bounds) {
		$data[$i] = array(
			'start' => $bounds[0], 'end' => $bounds[1], 'sign_date' => '15/04/2026',
			'period_code' => DoliFiscDeclaration::periodCode($bounds[0], $bounds[1]),
			'period_label' => DoliFiscPeriods::label($bounds[0], $bounds[1]),
			'deadline' => implode('/', array_reverse(explode('-', DoliFiscPeriods::deadline($code, $bounds[0], $bounds[1], 19))))
		);
	}
	$file = $output.'/'.$code.'-courant.pdf';
	$pdf->generate($file, $usual, $identity, $data[0]);
	check(is_file($file), 'generated '.$file);
	$langs->load('dolifisc@dolifisc');
	foreach (array('' => '', '-brouillon' => $langs->transnoentities('DoliFiscDraftWatermark')) as $suffix => $watermark) {
		$file = $output.'/'.$code.$suffix.'.pdf';
		$pdf->generate($file, $values, $identity, $data[1], $watermark);
		check(is_file($file) && filesize($file) > 10000, 'generated '.$file);
		echo $file."\n";
	}

	// Much too long texts: nothing may leave its place
	$long = array();
	foreach ($identity as $key => $value) {
		$long[$key] = $value;
	}
	foreach (array('company_name', 'sign_name', 'sign_name_quality', 'sign_place', 'activity') as $key) {
		$long[$key] = str_repeat('Établissements Interminables et Compagnie ', 5);
	}
	$long['company_address'] = str_repeat('Zone artisanale des Très Longues Adresses, ', 6)."\n".$identity['company_address'];
	$long['company_block'] = $long['company_name']."\n".$long['company_address'];
	$long['sie_address'] = str_repeat('Service des impôts des entreprises à rallonge ', 8);
	$longValues = $values;
	foreach ($form->getFields() as $key => $field) {
		if ($field['type'] === 'text' && !isset($field['centers'])) {
			$max = (int) ($field['max'] ?? (empty($field['multiline']) ? 20 : 1000));
			$longValues[$key] = mb_substr(str_repeat('WMWM texte très long 0123456789 ', 40), 0, $max);
		}
	}
	$file = $output.'/'.$code.'-long.pdf';
	$pdf->generate($file, $longValues, $long, $data[0]);
	check(is_file($file), 'generated '.$file);
}

finish();
