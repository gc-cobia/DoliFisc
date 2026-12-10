<?php
/*
 * DoliFisc: tests of the pure functions (no database, no Dolibarr).  Usage: dev/tests/run.sh unit
 */

require __DIR__.'/lib/assert.php';

$root = dirname(__DIR__, 2);
require $root.'/class/exigibility.class.php';
require $root.'/class/classifier.class.php';
require $root.'/class/calculator.class.php';
require $root.'/class/aggregator.class.php';
require $root.'/class/forms/registry.class.php';
require $root.'/class/periods.class.php';
require $root.'/class/collector.class.php';

function near($expected, $actual, $message)
{
	check(abs($expected - $actual) < 0.00001, $message.' - attendu '.$expected.', obtenu '.$actual);
}

// Chargeability on the invoice date
near(1.0, DoliFiscExigibility::invoiceFactor('2026-03-31', '2026-03-01', '2026-03-31'), 'invoice of the last day');
near(0.0, DoliFiscExigibility::invoiceFactor('2026-04-01', '2026-03-01', '2026-03-31'), 'invoice after the period');
near(0.7, DoliFiscExigibility::invoiceFactor('2026-03-15', '2026-03-01', '2026-03-31', 1200, 360), 'final invoice less its deposit');

// Chargeability on payments
$march = array('2026-03-01', '2026-03-31');
near(0.5, DoliFiscExigibility::cashFactor(1200, array(array('2026-03-10', 600.0)), ...$march), 'half paid');
near(0.0, DoliFiscExigibility::cashFactor(1200, array(array('2026-02-10', 1200.0)), ...$march), 'paid before');
near(0.25, DoliFiscExigibility::cashFactor(1200, array(array('2026-02-10', 900.0), array('2026-03-10', 900.0)), ...$march), 'overpayment is not taxed twice');
near(-0.5, DoliFiscExigibility::cashFactor(1200, array(array('2026-02-10', 1200.0), array('2026-03-10', -600.0)), ...$march), 'refund');
near(1.0, DoliFiscExigibility::cashFactor(-120, array(array('2026-03-10', -120.0)), ...$march), 'refunded credit note');
near(0.0, DoliFiscExigibility::cashFactor(0, array(), ...$march), 'zero total');

// Territories
$territory = array('DoliFiscClassifier', 'territory');
same('metro', $territory('FR', '69001', true), 'mainland');
same('corsica', $territory('FR', '20000', true), 'Corsica');
same('re', $territory('FR', '97400', true), 'Reunion by zip code');
same('gp', $territory('GP', '', false), 'Guadeloupe by country');
same('monaco', $territory('MC', '98000', false), 'Monaco');
same('eu', $territory('DE', '10115', true), 'Germany');
same('world', $territory('US', '', false), 'USA');
same('unknown', $territory('', '75001', true), 'no country');

$context = array(
	'company_territory' => 'metro',
	'modes' => array('sale_goods' => 'invoice', 'sale_service' => 'payment', 'buy_goods' => 'invoice', 'buy_service' => 'payment'),
	'immo_prefixes' => array('2'),
	'asset_sale_prefixes' => array('775'),
	'rc_default_rate' => 20.0,
	'rules' => array()
);

function record(array $values)
{
	return $values + array(
		'direction' => 'sale', 'source_type' => 'facture', 'source_id' => 1, 'line_id' => 1, 'source_ref' => 'X', 'date_invoice' => '2026-03-01',
		'is_credit_note' => false, 'is_deposit' => false, 'product_type' => 0, 'base' => 100.0, 'vat' => 20.0, 'rate' => 20.0,
		'vat_src_code' => '', 'npr' => false, 'reverse_charge' => false, 'partner_country' => 'FR', 'partner_zip' => '69001',
		'partner_eec' => true, 'partner_vat_intra' => '', 'account' => '', 'product_rate' => 0.0, 'factor_invoice' => 1.0, 'factor_payment' => 0.0
	);
}

function categories($record, $context)
{
	$result = DoliFiscClassifier::classify($record, $context);
	return implode(',', array_column($result['allocations'], 'category'));
}

function codes($record, $context)
{
	return implode(',', array_column(DoliFiscClassifier::classify($record, $context)['anomalies'], 'code'));
}

$german = array('partner_country' => 'DE', 'partner_vat_intra' => 'DE123456789', 'vat' => 0.0, 'rate' => 0.0);
$american = array('partner_country' => 'US', 'partner_eec' => false, 'vat' => 0.0, 'rate' => 0.0);

// Sales
same('sale_taxed,tax_collected', categories(record(array()), $context), 'domestic taxed sale');
same('sale_taxed_other,tax_collected', categories(record(array('account' => '775000')), $context), 'asset disposal');
same('sale_intracom', categories(record($german), $context), 'goods to the EU');
same('sale_exempt', categories(record($german + array('product_type' => 1)), $context), 'service to the EU');
same('sale_export', categories(record($american), $context), 'export of goods');
same('sale_exempt', categories(record(array('vat' => 0.0, 'rate' => 0.0)), $context), 'domestic untaxed sale');
same('EuCustomerNoVatNumber', codes(record(array('partner_vat_intra' => '') + $german), $context), 'EU customer without VAT number');
same('NoCountryUntaxedSale', codes(record(array('partner_country' => '', 'vat' => 0.0, 'rate' => 0.0)), $context), 'untaxed sale without country');
same('sale_distance_eu', categories(record(array('partner_country' => 'DE', 'vat' => 19.0, 'rate' => 19.0)), $context), 'distance sale at a foreign rate');
same('regul_sale_taxed,tax_creditnote_sale', categories(record(array('is_credit_note' => true, 'base' => -100.0, 'vat' => -20.0)), $context), 'credit note');
same('regul_sale_untaxed', categories(record(array('is_credit_note' => true) + $american), $context), 'credit note of an export');
same('sale_taxed,tax_collected,tax_monaco_part', categories(record(array('partner_country' => 'MC')), $context), 'sale to Monaco');

// Purchases
$supplier = array('direction' => 'purchase', 'source_type' => 'facture_fourn');
same('deduct_other', categories(record($supplier), $context), 'domestic purchase');
same('deduct_asset', categories(record($supplier + array('account' => '2183000')), $context), 'asset purchase');
same('deduct_reversal', categories(record($supplier + array('is_credit_note' => true, 'base' => -100.0, 'vat' => -20.0)), $context), 'supplier credit note');
same('rc_intracom,tax_collected,tax_intracom_part,deduct_other', categories(record($supplier + $german), $context), 'intra-community acquisition');
same('rc_services,tax_collected,deduct_other', categories(record($supplier + $german + array('product_type' => 1)), $context), 'EU service');
same('rc_import,tax_collected,deduct_other,deduct_import_part', categories(record($supplier + $american), $context), 'import');
same('rc_domestic,tax_collected,deduct_other', categories(record($supplier + array('reverse_charge' => true, 'vat' => 0.0, 'rate' => 0.0, 'product_type' => 1)), $context), 'subcontracting');
same('ForeignVatNotDeductible', codes(record($supplier + array('partner_country' => 'DE', 'vat' => 19.0, 'rate' => 19.0)), $context), 'foreign VAT');
same('', categories(record($supplier + array('vat' => 0.0, 'rate' => 0.0)), $context), 'domestic purchase without VAT');

$rules = $context;
$rules['rules'] = array(
	array('direction' => 'purchase', 'type' => 'account', 'value' => '625', 'target' => 'no_deduction'),
	array('direction' => 'sale', 'type' => 'vatcode', 'value' => 'EXO', 'target' => 'sale_exempt'),
	array('direction' => 'purchase', 'type' => 'vatcode', 'value' => 'FRAN', 'target' => 'purchase_franchise')
);
same('', categories(record($supplier + array('account' => '625100')), $rules), 'rule: no deduction');
same('sale_exempt', categories(record(array('vat_src_code' => 'exo', 'vat' => 0.0, 'rate' => 0.0)), $rules), 'rule on a VAT code');
same('purchase_franchise', categories(record($supplier + array('vat_src_code' => 'FRAN', 'vat' => 0.0, 'rate' => 0.0)), $rules), 'rule: franchise');

// Reverse charge: credit notes, domestic flag with VAT charged
$rcNote = record($supplier + $german + array('is_credit_note' => true, 'base' => -100.0));
same('tax_creditnote_rc,deduct_reversal', categories($rcNote, $context), 'reverse charge credit note: no base, VAT cancelled');
same('RcCreditNote', codes($rcNote, $context), 'reverse charge credit note signalled');
$result = DoliFiscClassifier::classify($rcNote, $context);
near(20.0, $result['allocations'][0]['vat'], 'VAT collected cancelled as a deduction');
near(20.0, $result['allocations'][1]['vat'], 'VAT deducted paid back');
$charged = record($supplier + array('reverse_charge' => true));
same('deduct_other', categories($charged, $context), 'flagged domestic purchase with VAT: the VAT charged is deducted');
same('ReverseChargeWithVat', codes($charged, $context), 'and signalled');

// Sign of the lines of a credit note, whatever the Dolibarr configuration
same(1, DoliFiscCollector::documentSign(0, 100, 120), 'invoice');
same(1, DoliFiscCollector::documentSign(0, -100, -120), 'negative invoice kept');
same(1, DoliFiscCollector::documentSign(2, -100, -120), 'negative credit note kept');
same(-1, DoliFiscCollector::documentSign(2, 100, 120), 'credit note entered with positive lines');
same(-1, DoliFiscCollector::documentSign(2, 0, 20), 'sign of the total including tax');

// Intra-community acquisitions: at the latest the 15th of the month following the delivery
same('2026-03-20', DoliFiscCollector::intracomDate('2026-03-20', ''), 'no delivery date: invoice date');
same('2026-03-15', DoliFiscCollector::intracomDate('2026-05-02', '2026-02-10'), 'late invoice');
same('2026-03-05', DoliFiscCollector::intracomDate('2026-03-05', '2026-02-10'), 'invoice before the limit');
same('2027-01-15', DoliFiscCollector::intracomDate('2027-03-01', '2026-12-31'), 'December delivery');

// Basis of chargeability
$basis = static function ($values) use ($context) {
	return DoliFiscClassifier::exigibility(record($values), $context);
};
same('invoice', $basis(array()), 'goods sale');
same('payment', $basis(array('product_type' => 1)), 'service sale');
same('invoice', $basis(array('product_type' => 1, 'vat' => 0.0, 'rate' => 0.0)), 'untaxed service sale');
same('payment', $basis(array('is_deposit' => true)), 'deposit on goods');
same('invoice', $basis($supplier + $german + array('product_type' => 1)), 'EU service bought');
same('intracom', $basis($supplier + $german), 'EU goods bought');
same('payment', $basis($supplier + array('product_type' => 1)), 'service bought');
same('payment', $basis(array('direction' => 'expense')), 'expense report');

// Rounding and typed amounts
same(3, DoliFiscCalculator::roundEuro(2.5), 'half up');
same(2, DoliFiscCalculator::roundEuro(2.49), 'down');
same(3, DoliFiscCalculator::roundEuro(0.7 + 0.7 + 1.1), 'binary noise');
same(1235, DoliFiscCalculator::parseAmount('1 234,50'), 'typed amount');
same(null, DoliFiscCalculator::parseAmount('-1'), 'negative refused');
same(null, DoliFiscCalculator::parseAmount('1e5'), 'not a number');

// Calculation of the CA3
$form = DoliFiscForms::get('CA3', 2026);
check($form !== null, 'CA3 form');
same('08', $form->rateLine(20.0, false, 'metro'), '20 %');
same('T3', $form->rateLine(10.0, false, 'corsica'), '10 % in Corsica');
same('11', $form->rateLine(2.1, false, 're'), '2.1 % overseas');
same('I4', $form->rateLine(5.5, true, 'metro'), 'import at 5.5 %');
same(null, $form->rateLine(19.0, false, 'metro'), 'unknown rate');

$result = DoliFiscCalculator::calculate($form, array('08' => array('base' => 1000.4, 'vat' => 200.5), '20' => array('base' => 0.0, 'vat' => 50.0)));
same(1000, $result['values']['08_B'], 'base rounded');
same(201, $result['values']['16'], 'total of gross VAT');
same(151, $result['values']['TD'], 'VAT due');
same(151, $result['values']['32'], 'total to pay');
same(0, $result['values']['25'], 'no credit');
same(0, $result['values']['0010'], 'not nil');

$result = DoliFiscCalculator::calculate($form, array('A1' => array('base' => -30.0, 'vat' => 0.0), '08' => array('base' => -30.0, 'vat' => -6.0), '20' => array('base' => 0.0, 'vat' => -10.0)));
same(0, $result['values']['A1'], 'no negative box');
same(30, $result['values']['B5'], 'negative sales to corrections');
same(6, $result['values']['21'], 'negative gross VAT recovered');
same(10, $result['values']['15'], 'negative deduction paid back');

$result = DoliFiscCalculator::calculate($form, array('20' => array('base' => 0.0, 'vat' => 100.0)), array('26' => 40), array('22' => 900));
same(1000, $result['values']['25'], 'credit with carry over');
same(960, $result['values']['27'], 'credit carried forward after the refund');
same(900, $result['computed']['22'], 'carry over');

$result = DoliFiscCalculator::calculate($form, array(), array('29' => 12, '22A' => '95'));
same(12, $result['values']['32'], 'manual line added to the total');
same('95', $result['values']['22A'], 'manual text');
same(0, $result['values']['0010'], 'manual amount: not nil');
same(1, DoliFiscCalculator::calculate($form, array())['values']['0010'], 'nil declaration');

// Blocking checks
$errors = static function (array $values, $end = '2026-03-31') use ($form) {
	return implode(',', array_column($form->check($values, $end), 'code'));
};
same('RefundBelowThreshold', $errors(array('25' => 1000, '26' => 700)), 'refund below 760');
same('', $errors(array('25' => 1000, '26' => 200), '2026-12-31'), 'refund of 200 in December');
same('RefundAboveCredit', $errors(array('25' => 800, '26' => 900)), 'refund above the credit');
same('Y5Y6Exclusive', $errors(array('Y5' => 1, 'Y6' => 1)), 'Y5 and Y6');
same('ExciseAboveVatDue', $errors(array('X5' => 5, 'TD' => 2)), 'excise above the VAT due');
same('NilWithAmounts', $errors(array('0010' => 1, 'A1' => 3)), 'nil with amounts');

// A box is never negative: a line of frame A without correction line is reported as dropped
$result = DoliFiscCalculator::calculate($form, array('A3' => array('base' => -50.0, 'vat' => 0.0)));
same(0, $result['values']['A3'], 'A3 not negative');
same(array(array('from' => 'A3', 'to' => '', 'amount' => 50)), $result['transfers'], 'dropped amount reported');

// Aggregation: factors, unknown rate, one anomaly per document
$aggregated = DoliFiscAggregator::aggregate(array(
	record(array()),
	record(array('product_type' => 1, 'factor_payment' => 0.5, 'line_id' => 2)),
	record(array('rate' => 19.0, 'vat' => 19.0, 'source_id' => 2, 'line_id' => 3)),
	record(array('rate' => 19.0, 'vat' => 19.0, 'source_id' => 2, 'line_id' => 4))
), $context, $form);
near(150.0, $aggregated['buckets']['A1']['base'], 'A1 aggregated with the factors');
near(30.0, $aggregated['buckets']['08']['vat'], 'VAT aggregated');
same(1, count($aggregated['anomalies']), 'one anomaly for the document');
same('UnknownRate', $aggregated['anomalies'][0]['code'], 'unknown rate reported');
near(38.0, $aggregated['anomalies'][0]['vat'], 'amounts of the anomaly');

// Every field of every form is consistent
foreach (DoliFiscForms::codes() as $code) {
	$definition = DoliFiscForms::get($code);
	$seen = array();
	foreach ($definition->getFields() as $key => $field) {
		$formula = $field['formula'] ?? array();
		foreach (array_merge($formula['plus'] ?? array(), $formula['minus'] ?? array(), array_column($formula['products'] ?? array(), 0)) as $source) {
			check(isset($seen[$source]), $code.': formula of '.$key.' uses '.$source.' before its definition');
		}
		$seen[$key] = true;
		check(isset($field['label'], $field['section']), $code.': definition of '.$key);
		check(isset($definition->getSections()[$field['section']]), $code.': section of '.$key);
		check(in_array($field['type'], array('amount', 'number', 'check', 'text'), true), $code.': type of '.$key);
		check(!isset($field['source']) || $field['type'] === 'amount', $code.': only amounts are collected, '.$key);
	}
	foreach (array_merge($definition->mainFields, $definition->summaryFields, array_filter(array($definition->nilField()))) as $key) {
		check(isset($seen[$key]), $code.': unknown box '.$key);
	}
	foreach ($definition->getFields() as $key => $field) {
		$target = $definition->negativeTarget((string) $key);
		check($target === '' || isset($seen[$target]), $code.': target of '.$key);
	}
}
same(array('CA3', '3310A', 'CA12', '3514', 'CA12A', '3519'), DoliFiscForms::codes(), 'form codes');
same(array('CA3', '3310A', '3519'), DoliFiscForms::forRegime('normal'), 'forms of the normal regime');
same(array('CA12', '3514', '3519'), DoliFiscForms::forRegime('simplified'), 'forms of the simplified regime');
same(array('CA12A'), DoliFiscForms::forRegime('agricultural'), 'forms of the agricultural regime');

// Formulas
$formula = static function (array $formula, array $values = array()) {
	return DoliFiscCalculator::formula($formula, $values);
};
same(0, $formula(array('plus' => array('a'), 'minus' => array('b')), array('a' => 1, 'b' => 5)), 'never negative');
same(15, $formula(array('products' => array(array('n', 14.89))), array('n' => '1')), 'product, rounded');
same(27, $formula(array('products' => array(array('a', 0.009), array('b', 0.001))), array('a' => 2000, 'b' => 9000)), 'two products');
same(180, $formula(array('plus' => array('a'), 'rate' => 1.8025), array('a' => 10000)), 'rate');
same(1000000, $formula(array('plus' => array('a'), 'minus' => array('b'), 'constant' => -5000000), array('a' => 6500000, 'b' => 500000)), 'allowance');
same(0, $formula(array('plus' => array('a'), 'min' => 100), array('a' => 99)), 'below the minimum');
same('1234.5', DoliFiscCalculator::parseNumber('1 234,50'), 'typed quantity');
same(null, DoliFiscCalculator::parseNumber('-2'), 'negative quantity');

// Periods
$periods = DoliFiscPeriods::options('vat', 'monthly', '2026-01-10');
same(array('start' => '2025-12-01', 'end' => '2025-12-31'), $periods[0], 'last month');
same(18, count($periods), '18 months');
same(array('start' => '2025-10-01', 'end' => '2025-12-31'), DoliFiscPeriods::options('vat', 'quarterly', '2026-01-10')[0], 'last quarter');
same(array('start' => '2026-07-01', 'end' => '2026-12-31'), DoliFiscPeriods::current('half', '', '2026-12-04'), 'December instalment');
same(array('start' => '2026-01-01', 'end' => '2026-06-30'), DoliFiscPeriods::current('half', '', '2026-03-01'), 'July instalment');
same(array('start' => '2026-01-01', 'end' => '2026-06-30'), DoliFiscPeriods::current('half', '', '2026-09-01'), 'July just passed');
same(array('start' => '2025-07-01', 'end' => '2025-12-31'), DoliFiscPeriods::current('half', '', '2026-01-15'), 'January: last December');
same(array('start' => '2025-01-01', 'end' => '2025-12-31'), DoliFiscPeriods::current('year', '', '2026-12-04'), 'last ended fiscal year');
same(array('start' => '2025-04-01', 'end' => '2026-03-31'), DoliFiscPeriods::current('year', '', '2026-12-04', 4), 'offset fiscal year');
same('03/2026', DoliFiscPeriods::label('2026-03-01', '2026-03-31'), 'month label');
same('T2/2026', DoliFiscPeriods::label('2026-04-01', '2026-06-30'), 'quarter label');
same('S2/2026', DoliFiscPeriods::label('2026-07-01', '2026-12-31'), 'semester label');
same('01/04/2025 - 31/03/2026', DoliFiscPeriods::label('2025-04-01', '2026-03-31'), 'offset year label');
// May 2027: Saturday 1, then Monday 3 and Tuesday 4. May 2026: Monday 4 and Tuesday 5
same('2027-05-04', DoliFiscPeriods::secondWorkingDayOfMay(2027), 'second working day of May 2027');
same('2026-05-05', DoliFiscPeriods::secondWorkingDayOfMay(2026), 'second working day of May 2026');
// 2024: Thursday 2 and Friday 3 May
same('2024-05-03', DoliFiscPeriods::secondWorkingDayOfMay(2024), 'second working day of May 2024');
same('2027-05-04', DoliFiscPeriods::deadline('CA12', '2026-01-01', '2026-12-31', 15), 'CA12 of a calendar year');
same('2026-06-30', DoliFiscPeriods::deadline('CA12', '2025-04-01', '2026-03-31', 15), 'CA12 of an offset year');
same('2026-08-05', DoliFiscPeriods::deadline('CA12A', '2025-04-01', '2026-03-31', 15), 'CA12A of an offset year');
same('2026-07-19', DoliFiscPeriods::deadline('3514', '2026-01-01', '2026-06-30', 19), 'July instalment');
same('2026-12-19', DoliFiscPeriods::deadline('3514', '2026-07-01', '2026-12-31', 19), 'December instalment');
same('2027-01-15', DoliFiscPeriods::deadline('CA3', '2026-12-01', '2026-12-31', 15), 'CA3 of December');

// Warnings of the periods
$warnings = static function (string $code, string $start, string $end) {
	return implode(',', array_column(DoliFiscForms::get($code)->periodWarnings($start, $end), 'code'));
};
same('', $warnings('CA12', '2025-01-01', '2025-12-31'), 'CA12 2025');
same('NextVintage', $warnings('CA12', '2026-01-01', '2026-12-31'), 'CA12 closing in December 2026');
same('Vintage,SimplifiedAbolished', $warnings('CA12', '2027-01-01', '2027-12-31'), 'CA12 starting in 2027');
same('Vintage,SimplifiedLastYear', $warnings('CA12', '2026-04-01', '2027-03-31'), 'CA12 over 1 January 2027');
same('Vintage,SimplifiedAbolished', $warnings('3514', '2027-01-01', '2027-06-30'), 'instalment of 2027');
same('', $warnings('CA3', '2026-03-01', '2026-03-31'), 'CA3 2026');
same('Vintage', $warnings('CA3', '2027-03-01', '2027-03-31'), 'CA3 2027');

// One declaration of another form in a history
function entry($form, $start, $end, array $values, $id = 1, $status = 1)
{
	return array('form' => $form, 'start' => $start, 'end' => $end, 'status' => $status, 'values' => $values, 'id' => $id, 'ref' => $form.'-'.$id);
}
function errorCodes(DoliFiscForm $form, array $values, $end, array $carry = array())
{
	return implode(',', array_column($form->check($values, $end, $carry), 'code'));
}

// CA3: carry over of the credit and of the 3310-A of the same period
$ca3 = DoliFiscForms::get('CA3');
$history = array(
	entry('CA3', '2026-01-01', '2026-01-31', array('27' => 100), 1),
	entry('CA3', '2026-02-01', '2026-02-28', array('27' => 250), 2),
	entry('3310A', '2026-03-01', '2026-03-31', array('TOTAL' => 77), 3),
	entry('3310A', '2026-02-01', '2026-02-28', array('TOTAL' => 11), 4)
);
same(array('22' => 250, '29' => 77), $ca3->carryOver($history, '2026-03-01', '2026-03-31'), 'credit and 3310-A taken over');
$history[2]['values']['ALONE'] = 1;
same(0, $ca3->carryOver($history, '2026-03-01', '2026-03-31')['29'], 'a 3310-A filed alone is not taken over');

// 3310-A
$annex = DoliFiscForms::get('3310A');
$result = DoliFiscCalculator::calculate($annex, array(), array(), array(
	'47_B' => 10000, '64_N' => '3', '90A_a' => 20000, '90A_b' => 5000, '65_ra' => 7000000, '65_rb' => 1000000, '65_re' => 3000, '59_a' => 600, '59_b' => 400
));
same(100, $result['values']['47'], '1 %');
same(45, $result['values']['64'], '3 acts at 14.89');
same(185, $result['values']['90A'], 'phytopharmaceutical products');
same(1000000, $result['values']['65_rc'], 'telecoms: base above 5 million');
same(13000, $result['values']['65_rd'], 'telecoms: 1.3 %');
same(10000, $result['values']['65_rg'], 'telecoms: balance after the instalments');
same(10000, $result['values']['65_d'], 'telecoms: balance carried to the instalment table');
same(1000, $result['values']['59_t'], 'subscriptions and acts');
same(52, $result['values']['59'], '5.15 %');
same(100 + 45 + 185 + 10000 + 52, $result['values']['TOTAL'], 'total of the annex');
same($result['values']['TOTAL'], $annex->amountDue($result['values']), 'amount due');

// CA12
$annual = DoliFiscForms::get('CA12');
$allocation = static function (string $category, float $rate, string $origin = '') {
	return array('category' => $category, 'base' => 0.0, 'vat' => 0.0, 'rate' => $rate, 'import' => false, 'origin' => $origin);
};
same(array('5A'), $annual->bucketsFor($allocation(DoliFiscClassifier::TAX_COLLECTED, 20.0, 'sale_taxed'), 'metro'), '20 % on line 5A');
same(array('11'), $annual->bucketsFor($allocation(DoliFiscClassifier::TAX_COLLECTED, 20.0, 'sale_taxed_other'), 'metro'), 'asset disposal on line 11');
same(array('AC'), $annual->bucketsFor($allocation(DoliFiscClassifier::TAX_COLLECTED, 20.0, 'rc_services'), 'metro'), 'foreign service');
same(null, $annual->bucketsFor($allocation(DoliFiscClassifier::TAX_COLLECTED, 20.0, 'rc_import'), 'metro'), 'no line for an import');
same('ImportNotSimplified', $annual->unsupportedAnomaly($allocation(DoliFiscClassifier::TAX_COLLECTED, 20.0, 'rc_import')), 'import signalled');
$import = DoliFiscAggregator::aggregate(array(record($supplier + $american)), $context, $annual);
same(array(), $import['buckets'], 'import: neither tax nor deduction in a CA12');
same('ImportNotSimplified', $import['anomalies'][0]['code'] ?? '', 'import reported');
same('UnknownRate', $annual->unsupportedAnomaly($allocation(DoliFiscClassifier::TAX_COLLECTED, 19.0, 'sale_taxed')), 'unknown rate signalled');

$history = array(
	entry('CA12', '2025-01-01', '2025-12-31', array('51' => 120, '52' => 300, '57' => 4000), 1, 2),
	entry('3514', '2026-01-01', '2026-06-30', array('01' => 2200, '02' => 300, '03' => 1900, '08' => 0), 2, 2),
	entry('3514', '2026-07-01', '2026-12-31', array('01' => 1600, '02' => 0, '03' => 1600, '08' => 800), 3)
);
$carry = $annual->carryOver($history, '2026-01-01', '2026-12-31');
same(120, $carry['24'], 'credit of the previous CA12');
same(1900, $carry['30A1_P'], 'July instalment');
same(1600, $carry['30A2_P'], 'December instalment');
same(800, $carry['17'], 'refunds requested during the year');
same(300, $carry['AE'], 'credit used on the instalments');
$years = static function (array $values, string $end) use ($annual) {
	$defaults = $annual->defaults($values, array('period_end' => $end));
	return $defaults['58J'].'/'.$defaults['58D'];
};
same('2026/2026', $years(array('30A1_P' => 1, '30A2_R' => 1), '2026-12-31'), 'years of the instalments');
same('2026/2025', $years(array('30A1_P' => 1, '30A2_P' => 1), '2026-09-30'), 'years of an offset fiscal year');
same('/', $years(array(), '2026-12-31'), 'no instalment, no year');
$offset = $annual->carryOver($history, '2025-10-01', '2026-09-30');
same(1900, $offset['30A1_P'], 'offset year: July instalment inside');
same(0, $offset['30A2_P'], 'offset year: December instalment outside');

$result = DoliFiscCalculator::calculate($annual, array(
	'5A' => array('base' => 50000.0, 'vat' => 10000.0), '20' => array('base' => 0.0, 'vat' => 2000.0), '23' => array('base' => 0.0, 'vat' => 500.0),
	'11' => array('base' => 1000.0, 'vat' => 200.0)
), array(), $carry);
same(10200, $result['values']['16'], 'total tax');
same(11000, $result['values']['19'], 'gross VAT with the provisional refunds');
same(2000 + 500 + 120 + 300, $result['values']['26'], 'deductible VAT');
same(8080, $result['values']['28'], 'VAT due');
same(3500, $result['values']['30'], 'instalments');
same(4580, $result['values']['33'], 'balance due');
same(0, $result['values']['35'], 'no credit');
same(4580, $result['values']['56'], 'total to pay');
same(10200 - 200 - 2000, $result['values']['57'], 'base of the next instalments');
same(4580, $annual->amountDue($result['values']), 'amount due');

// Credit: instalments above the VAT due, refund asked
$result = DoliFiscCalculator::calculate($annual, array('5A' => array('base' => 5000.0, 'vat' => 1000.0), '20' => array('base' => 0.0, 'vat' => 1400.0)), array('VII_d' => 500, '52' => 100), array('30A1_P' => 200));
same(400, $result['values']['29'], 'credit of the year');
same(200, $result['values']['34'], 'excess payment');
same(600, $result['values']['35'], 'credit balance');
same(600, $result['values']['VII_c'], 'refundable');
same(100, $result['values']['VII_e'], 'not refunded');
same(0, $result['values']['51'], 'credit carried forward: 600 - 500 - 100');
same('', errorCodes($annual, $result['values'], '2026-12-31'), 'valid refund');
same('AnnualRefundBelow', errorCodes($annual, array('VII_d' => 100, 'VII_c' => 200, '49' => 200), '2026-12-31'), 'refund below 150');
same('', errorCodes($annual, array('VII_d' => 100, 'VII_c' => 200, '49' => 200, 'CESSATION' => 1), '2026-12-31'), 'cessation: no minimum');
same('AnnualRefundAboveMax,CreditUseAboveCredit', errorCodes($annual, array('VII_d' => 300, 'VII_c' => 200, '50' => 300, '49' => 200), '2026-12-31'), 'refund above the credit');

// CA12A
$farm = DoliFiscForms::get('CA12A');
same(array('04'), $farm->bucketsFor($allocation(DoliFiscClassifier::TAX_COLLECTED, 20.0, 'sale_taxed'), 'metro'), 'farm: 20 %');
same(array('I1'), $farm->bucketsFor($allocation(DoliFiscClassifier::TAX_COLLECTED, 20.0, 'rc_import'), 'metro'), 'farm: import');
same(array('13'), $farm->bucketsFor($allocation(DoliFiscClassifier::TAX_COLLECTED, 20.0, 'rc_intracom'), 'metro'), 'farm: acquisition');
$carry = $farm->carryOver(array(entry('CA12A', '2025-01-01', '2025-12-31', array('38' => 90), 1)), '2026-01-01', '2026-12-31');
same(90, $carry['19'], 'farm: credit carried');
$result = DoliFiscCalculator::calculate($farm, array('04' => array('base' => 1000.0, 'vat' => 200.0), '18' => array('base' => 0.0, 'vat' => 50.0)), array('25' => 30), $carry);
same(200, $result['values']['15'], 'farm: gross VAT');
same(140, $result['values']['21'], 'farm: deductible');
same(60, $result['values']['23'], 'farm: due');
same(30, $result['values']['41'], 'farm: after the instalments');
same('AnnualRefundBelow,AnnualRefundAboveMax', errorCodes($farm, array('45' => 100, '44' => 50, '36' => 500, '37' => 100), '2026-12-31'), 'farm: refund checks');

// 3514
$instalment = DoliFiscForms::get('3514');
$history = array(entry('CA12', '2025-01-01', '2025-12-31', array('52' => 300, '57' => 4001), 1, 2));
$carry = $instalment->carryOver($history, '2026-01-01', '2026-06-30');
same(2201, $carry['01'], '55 % in July');
same(300, $carry['02'], 'credit to use');
$history[] = entry('3514', '2026-01-01', '2026-06-30', array('01' => 2201, '02' => 300), 2);
$carry = $instalment->carryOver($history, '2026-07-01', '2026-12-31');
same(1600, $carry['01'], '40 % in December');
same(0, $carry['02'], 'credit already used in July');
$carry = $instalment->carryOver(array(entry('CA12', '2025-01-01', '2025-12-31', array('57' => 999), 1)), '2026-01-01', '2026-06-30');
same(0, $carry['01'], 'no instalment below 1000');
same(DoliFiscForm3514::EXEMPTION_MENTION, $carry['CORR'], 'exemption mentioned');
same(array('01' => 0, '02' => 0), $instalment->carryOver(array(), '2026-01-01', '2026-06-30'), 'no CA12 known');
$result = DoliFiscCalculator::calculate($instalment, array('05' => array('base' => 0.0, 'vat' => 100.0), '06' => array('base' => 0.0, 'vat' => 90.0)), array(), array('01' => 500, '02' => 100));
same(400, $result['values']['03'], 'instalment less the credit');
same(0, $result['values']['05'], 'part 2 empty without credit');
$result = DoliFiscCalculator::calculate($instalment, array('05' => array('base' => 0.0, 'vat' => 100.0), '06' => array('base' => 0.0, 'vat' => 1000.0)), array('08' => 800));
same(900, $result['values']['07'], 'credit of the semester');
same('', errorCodes($instalment, $result['values'], '2026-06-30'), 'refund of 800');
same('InstalmentRefundBelow,InstalmentRefundAboveCredit,InstalmentWithRefund', errorCodes($instalment, array('08' => 700, '07' => 600, '01' => 1), '2026-06-30'), 'refund checks');

// 3519
$request = DoliFiscForms::get('3519');
$history = array(
	entry('CA3', '2026-03-01', '2026-03-31', array('26' => 900), 1),
	entry('3514', '2026-01-01', '2026-06-30', array('08' => 780), 2),
	entry('CA12', '2025-01-01', '2025-12-31', array('VII_d' => 200), 3)
);
same(array('R' => 900, 'SOURCE' => 'CA3'), $request->carryOver($history, '2026-03-01', '2026-03-31'), 'from the CA3');
same(array('R' => 780, 'SOURCE' => '3514'), $request->carryOver($history, '2026-01-01', '2026-06-30'), 'from the instalment');
same(array('R' => 200, 'SOURCE' => 'CA12'), $request->carryOver($history, '2025-01-01', '2025-12-31'), 'from the CA12');
same(array('R' => 0, 'SOURCE' => ''), $request->carryOver($history, '2026-04-01', '2026-04-30'), 'no source');
same('NoRefundAmount', errorCodes($request, array(), '2026-03-31'), 'no amount');
same('RefundRequestBelow', errorCodes($request, array('R' => 700), '2026-03-31'), 'below 760');
same('', errorCodes($request, array('R' => 200), '2026-12-31', array('R' => 200, 'SOURCE' => 'CA3')), '200 in December');
same('RefundRequestBelow', errorCodes($request, array('R' => 200), '2026-12-31', array('R' => 200, 'SOURCE' => '3514')), 'instalment: 760');
same('RefundMismatch', errorCodes($request, array('R' => 900), '2026-03-31', array('R' => 800, 'SOURCE' => 'CA3')), 'differs from the return');
same(array(array('code' => 'RefundNoSource', 'params' => array())), $request->carryWarnings(array('SOURCE' => '')), 'warning without source');

// A negative total: only the sales of A1 have the correction line B5. A2 also holds reverse charged purchases
$ca3 = DoliFiscForms::get('CA3');
same('B5', $ca3->negativeTarget('A1'), 'negative A1 goes to B5');
same('', $ca3->negativeTarget('A2'), 'negative A2 is not moved');
$result = DoliFiscCalculator::calculate($ca3, array('A2' => array('base' => -250.0, 'vat' => 0.0)));
same(array(0, 0), array($result['values']['A2'], $result['values']['B5']), 'negative A2: neither A2 nor B5');
same(array(array('from' => 'A2', 'to' => '', 'amount' => 250)), $result['transfers'], 'negative A2 reported as dropped');

// Amounts typed with decimals are accepted, rounded and signalled
foreach (array('12,5' => true, '1 234.40' => true, '0,01' => true, '12' => false, '12,00' => false, '1 000.0' => false, '' => false) as $typed => $expected) {
	same($expected, DoliFiscCalculator::hasCents((string) $typed), 'decimals in "'.$typed.'"');
}

// Setup values refused by the server
require $root.'/class/settings.class.php';
foreach (array(
	array('DOLIFISC_REGIME', 'normal', ''), array('DOLIFISC_REGIME', 'xx', 'DoliFiscSetupErrorChoice'),
	array('DOLIFISC_PERIODICITY', '', 'DoliFiscSetupErrorChoice'), array('DOLIFISC_DEADLINE_DAY', '1', ''), array('DOLIFISC_DEADLINE_DAY', '28', ''),
	array('DOLIFISC_DEADLINE_DAY', '0', 'DoliFiscSetupErrorDay'), array('DOLIFISC_DEADLINE_DAY', '29', 'DoliFiscSetupErrorDay'),
	array('DOLIFISC_DEADLINE_DAY', '15x', 'DoliFiscSetupErrorDay'), array('DOLIFISC_RC_DEFAULT_RATE', '5,5', ''),
	array('DOLIFISC_RC_DEFAULT_RATE', '0', 'DoliFiscSetupErrorRate'), array('DOLIFISC_RC_DEFAULT_RATE', '101', 'DoliFiscSetupErrorRate'),
	array('DOLIFISC_IMMO_ACCOUNT_PREFIXES', str_repeat('2', 65), 'DoliFiscSetupErrorLength'),
	array('DOLIFISC_ACCOUNT_DUE', '44551', ''), array('DOLIFISC_ACCOUNT_DUE', '', ''), array('DOLIFISC_ACCOUNT_DUE', '445 51', 'DoliFiscSetupErrorFormat'),
	array('DOLIFISC_JOURNAL', 'OD', ''), array('DOLIFISC_JOURNAL', 'O;D', 'DoliFiscSetupErrorFormat'),
	array('DOLIFISC_IMMO_ACCOUNT_PREFIXES', '2, 205', ''), array('DOLIFISC_IMMO_ACCOUNT_PREFIXES', '2;205', 'DoliFiscSetupErrorFormat')
) as $case) {
	same($case[2], DoliFiscSettings::settingError($case[0], $case[1]), 'setting '.$case[0].' = '.$case[1]);
}

// The forms name every form they take values from
same(array(), DoliFiscForms::get('3310A')->sources, '3310-A takes nothing over');
same(array('CA3', '3310A'), $ca3->sources, 'sources of the CA3');

// Accounting entry of the CA3
require $root.'/class/entries.class.php';
$entry = static function (array $values, array $reverse = array(), $reverseCredit = 0.0, array $computed = array(), array $transfers = array()) {
	$out = array();
	foreach (DoliFiscEntries::split($values, $computed + $values, $transfers, $reverse, $reverseCredit) as $line) {
		$out[$line['role']] = $line['debit'] - $line['credit'];
	}
	return $out;
};
same(array('collected' => 300, 'deductible' => -120, 'due' => -180), $entry(array('08_T' => 300, '20' => 120, '32' => 180)), 'VAT due');
same(array('deductible' => -20, 'brought' => -50, 'carried' => 70), $entry(array('20' => 20, '22' => 50, '25' => 70, '27' => 70)), 'credit carried forward');
same(array('asset' => -900, 'refund' => 800, 'carried' => 100), $entry(array('19' => 900, '26' => 800, '27' => 100)), 'credit partly refunded');
same(array('collected' => 40, 'reverse' => 60, 'deductible' => -60, 'due' => -40), $entry(array('08_T' => 100, '20' => 60, '32' => 40), array('08' => 59.7)), 'reverse charge on its account, in euros');
same(array('reverse' => 50), $entry(array('08_T' => 50), array('08' => 80.0)), 'self-assessed part limited to the box');
same(array('collected' => 100, 'other_collected' => -20, 'due' => -80), $entry(array('08_T' => 100, '21' => 20, '32' => 80)), 'customer credit note');
same(array('reversal' => 12, 'other_reverse' => -12), $entry(array('15' => 12, '21' => 12), array(), 12.0), 'supplier credit note of a reverse charge');
same(array('other_collected' => -20, 'other_deductible' => -15), $entry(array('21' => 35), array(), 0.0, array('21' => 20)), 'line 21 increased by hand');
same(array('other_deductible' => -9), $entry(array('21' => 9), array(), 0.0, array(), array(array('from' => '15', 'to' => '21', 'amount' => 9))), 'negative line 15 moved to line 21');
same(array(), $entry(array()), 'nil declaration');

finish();
