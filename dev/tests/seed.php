<?php
/*
 * DoliFisc lab: data set of the integration tests (March 2026 in detail, one purchase in February, deposits and
 * credit notes used on invoices of April and May).
 *
 * Usage (lab started with dev/lab/up.sh):  dev/tests/run.sh seed
 * Only runs against the disposable lab of dev/lab/var/. Does nothing if the data is already there.
 * The expected values of the declarations are computed by hand in dev/tests/integration.php.
 */

require __DIR__.'/lib/lab.php';

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';
require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/fourn/class/paiementfourn.class.php';
require_once DOL_DOCUMENT_ROOT.'/expensereport/class/expensereport.class.php';
require_once DOL_DOCUMENT_ROOT.'/expensereport/class/paymentexpensereport.class.php';

check(isModEnabled('dolifisc') && isModEnabled('invoice'), 'DoliFisc and invoices enabled by dev/lab/up.sh');
if (!isModEnabled('dolifisc')) {
	finish();
}
foreach (array('modFournisseur', 'modProduct', 'modService', 'modExpenseReport') as $module) {
	$result = activateModule($module);
	check(empty($result['errors']), 'activate '.$module.' '.implode(', ', array_filter((array) ($result['errors'] ?? array()))));
}
$conf->setValues($db);
$user->clearrights();
$user->loadRights('', 1);

// Company identification printed on the forms
$constants = array(
	'MAIN_INFO_SOCIETE_NOM' => 'DoliFisc Lab SARL',
	'MAIN_INFO_SOCIETE_ADDRESS' => '12 rue des Essais',
	'MAIN_INFO_SOCIETE_ZIP' => '75001',
	'MAIN_INFO_SOCIETE_TOWN' => 'Paris',
	'MAIN_INFO_SIRET' => '12345678900012',
	'MAIN_INFO_TVAINTRA' => 'FR32123456789',
	'DOLIFISC_SIE_ADDRESS' => "SIE de démonstration\n1 place des Finances\n75001 Paris",
	'DOLIFISC_SIGNER_NAME' => 'A. Dupont',
	'DOLIFISC_SIGNER_PHONE' => '01 02 03 04 05'
);
foreach ($constants as $name => $value) {
	dolibarr_set_const($db, $name, $value, 'chaine', 0, '', $conf->entity);
}

/**
 * Country id from its ISO code.
 */
function countryId($code)
{
	global $db;
	$obj = $db->fetch_object($db->query("SELECT rowid FROM ".$db->prefix()."c_country WHERE code = '".$db->escape($code)."'"));
	return (int) $obj->rowid;
}

function thirdparty($name, $country, $vatNumber = '', $supplier = false)
{
	global $db, $user;
	$soc = new Societe($db);
	$soc->name = $name;
	$soc->country_id = countryId($country);
	$soc->zip = $country === 'FR' ? '69001' : '10000';
	$soc->tva_intra = $vatNumber;
	$soc->client = $supplier ? 0 : 1;
	$soc->fournisseur = $supplier ? 1 : 0;
	$soc->code_client = $supplier ? '' : '-1';
	$soc->code_fournisseur = $supplier ? '-1' : '';
	$id = $soc->create($user);
	check($id > 0, 'third party '.$name.' '.$soc->error.' '.implode(', ', $soc->errors));
	return $id;
}

function day($date)
{
	list($y, $m, $d) = array_map('intval', explode('-', $date));
	return dol_mktime(12, 0, 0, $m, $d, $y);
}

/**
 * @param array<int,array{0:float,1:float,2:int}> $lines [unit price excl. tax, VAT rate, product type]
 */
function invoice($socid, $date, array $lines, $type = Facture::TYPE_STANDARD, $source = 0, $validate = true)
{
	global $db, $user;
	$invoice = new Facture($db);
	$invoice->socid = $socid;
	$invoice->type = $type;
	$invoice->date = day($date);
	$invoice->fk_facture_source = $source;
	$id = $invoice->create($user);
	check($id > 0, 'invoice '.$date.' '.$invoice->error.' '.implode(', ', $invoice->errors));
	foreach ($lines as $line) {
		$result = $invoice->addline('Ligne de test', $line[0], 1, $line[1], 0, 0, 0, 0, '', '', 0, 0, 0, 'HT', 0, $line[2]);
		check($result > 0, 'invoice line '.$invoice->error);
	}
	if ($validate) {
		$invoice->fetch($id);
		check($invoice->validate($user) > 0, 'validate invoice '.$invoice->error.' '.implode(', ', $invoice->errors));
	}
	$invoice->fetch($id);
	return $invoice;
}

function payInvoice($invoice, $date, $amount)
{
	global $db, $user;
	$payment = new Paiement($db);
	$payment->datepaye = day($date);
	$payment->amounts = array($invoice->id => $amount);
	$payment->multicurrency_amounts = array();
	$payment->paiementid = 4;
	check($payment->create($user) > 0, 'customer payment '.$payment->error);
}

/**
 * @param array<int,array{0:float,1:float,2:int,3?:int}> $lines [unit price excl. tax, VAT rate, product type, product id]
 */
function supplierInvoice($socid, $date, array $lines, array $options = array())
{
	global $db, $user;
	static $number = 0;
	$number++;
	$invoice = new FactureFournisseur($db);
	$invoice->socid = $socid;
	$invoice->type = $options['type'] ?? FactureFournisseur::TYPE_STANDARD;
	$invoice->fk_facture_source = $options['source'] ?? 0;
	$invoice->ref_supplier = 'FOURN-'.$date.'-'.$number;
	$invoice->date = day($date);
	$invoice->libelle = 'Achat de test';
	$invoice->vat_reverse_charge = $options['reverse_charge'] ?? 0;
	$id = $invoice->create($user);
	check($id > 0, 'supplier invoice '.$date.' '.$invoice->error.' '.implode(', ', $invoice->errors));
	foreach ($lines as $line) {
		$result = $invoice->addline('Ligne achat', $line[0], $line[1], 0, 0, 1, $line[3] ?? 0, 0, 0, 0, 0, 0, 'HT', $line[2]);
		check($result > 0, 'supplier line '.$invoice->error);
	}
	$invoice->fetch($id);
	check($invoice->validate($user) > 0, 'validate supplier invoice '.$invoice->error.' '.implode(', ', $invoice->errors));
	$invoice->fetch($id);
	return $invoice;
}

function paySupplier($invoice, $date, $amount)
{
	global $db, $user;
	$payment = new PaiementFourn($db);
	$payment->datepaye = day($date);
	$payment->amounts = array($invoice->id => $amount);
	$payment->multicurrency_amounts = array();
	$payment->paiementid = 4;
	check($payment->create($user) > 0, 'supplier payment '.$payment->error);
}

/**
 * Credit of the customer made from a deposit or a credit note, as the invoice card does.
 */
function credit($source, $description, $amountHt)
{
	global $db, $user;
	$discount = new DiscountAbsolute($db);
	$discount->socid = $source->socid;
	$discount->fk_soc = $source->socid;
	$discount->discount_type = 0;
	$discount->description = $description;
	$discount->amount_ht = $discount->total_ht = $amountHt;
	$discount->amount_tva = $discount->total_tva = $amountHt * 0.2;
	$discount->amount_ttc = $discount->total_ttc = $amountHt * 1.2;
	$discount->multicurrency_amount_ht = $discount->multicurrency_total_ht = $amountHt;
	$discount->multicurrency_amount_tva = $discount->multicurrency_total_tva = $amountHt * 0.2;
	$discount->multicurrency_amount_ttc = $discount->multicurrency_total_ttc = $amountHt * 1.2;
	$discount->tva_tx = 20;
	$discount->vat_src_code = '';
	$discount->fk_facture_source = $source->id;
	$id = $discount->create($user);
	check($id > 0, 'credit from '.$source->ref.' '.$discount->error);
	$discount->fetch($id);
	return $discount;
}

/**
 * Adds a credit as a line of a draft invoice, then validates the invoice.
 */
function useAsLine($invoice, $discount)
{
	global $user;
	check($invoice->insert_discount($discount->id) > 0, 'discount line '.$invoice->error);
	$invoice->fetch($invoice->id);
	check($invoice->validate($user) > 0, 'validate invoice '.$invoice->error);
	$invoice->fetch($invoice->id);
	return $invoice;
}

$resql = $db->query("SELECT rowid FROM ".$db->prefix()."societe WHERE nom = 'DFT Client France'");
if ($db->num_rows($resql) > 0) {
	echo "Données de test déjà présentes.\n";
	finish();
}

$db->begin();

// Customers
$client = thirdparty('DFT Client France', 'FR', 'FR40303265045');
$german = thirdparty('DFT Kunde Deutschland', 'DE', 'DE123456789');
$american = thirdparty('DFT Customer USA', 'US');
$belgian = thirdparty('DFT Client Belgique', 'BE', 'BE0123456789');

// Suppliers
$french = thirdparty('DFT Fournisseur France', 'FR', 'FR83404833048', true);
$italian = thirdparty('DFT Fornitore Italia', 'IT', 'IT01234567890', true);
$irish = thirdparty('DFT Supplier Ireland', 'IE', 'IE1234567T', true);
$chinese = thirdparty('DFT Supplier China', 'CN', '', true);
$builder = thirdparty('DFT Sous-traitant BTP', 'FR', 'FR23334175221', true);

// A fixed asset: a product whose purchase account is a class 2 account
$asset = new Product($db);
$asset->ref = 'DFT-IMMO';
$asset->label = 'Machine immobilisée';
$asset->type = Product::TYPE_PRODUCT;
$asset->status = 1;
$asset->status_buy = 1;
$asset->accountancy_code_buy = '2183000';
$assetId = $asset->create($user);
check($assetId > 0, 'product '.$asset->error.' '.implode(', ', $asset->errors));

// Sales
$v1 = invoice($client, '2026-03-05', array(array(1000, 20, 0)));
invoice($client, '2026-03-06', array(array(500, 10, 0), array(200, 5.5, 0), array(100, 2.1, 0)));
invoice($client, '2026-03-08', array(array(600, 20, 1))); // service, not paid
$v4 = invoice($client, '2026-02-10', array(array(2000, 20, 1)));
payInvoice($v4, '2026-03-20', 1200); // half of 2400
$creditNote = invoice($client, '2026-03-10', array(array(100, 20, 0)), Facture::TYPE_CREDIT_NOTE, $v1->id);
$deposit = invoice($client, '2026-03-12', array(array(300, 20, 0)), Facture::TYPE_DEPOSIT);
payInvoice($deposit, '2026-03-12', 360);
invoice($german, '2026-03-15', array(array(3000, 0, 0)));
invoice($american, '2026-03-16', array(array(4000, 0, 0)));
invoice($belgian, '2026-03-17', array(array(700, 0, 1)));
invoice($client, '2026-03-18', array(array(999, 20, 0)), Facture::TYPE_STANDARD, 0, false); // draft

// April and May: deposits and credit notes used on later invoices
$final = invoice($client, '2026-04-02', array(array(1000, 20, 0)), Facture::TYPE_STANDARD, 0, false);
useAsLine($final, credit($deposit, '(DEPOSIT)', 300));
$other = invoice($client, '2026-04-03', array(array(500, 20, 0)), Facture::TYPE_STANDARD, 0, false);
useAsLine($other, credit($creditNote, '(CREDIT_NOTE)', 100));
$deposit2 = invoice($client, '2026-04-08', array(array(200, 20, 0)), Facture::TYPE_DEPOSIT);
payInvoice($deposit2, '2026-04-10', 240);
$service = invoice($client, '2026-04-20', array(array(600, 20, 1)), Facture::TYPE_STANDARD, 0, false);
$service = useAsLine($service, credit($deposit2, '(DEPOSIT)', 200));
payInvoice($service, '2026-05-15', 240); // half of (600 - 200) x 1.2
$deposit3 = invoice($client, '2026-04-12', array(array(100, 20, 0)), Facture::TYPE_DEPOSIT);
payInvoice($deposit3, '2026-04-12', 120);
$settled = invoice($client, '2026-05-05', array(array(600, 20, 0)));
$discount = credit($deposit3, '(DEPOSIT)', 100);
check($discount->link_to_invoice(0, $settled->id) > 0, 'deposit used as a payment '.$discount->error);

// Purchases
supplierInvoice($french, '2026-02-15', array(array(100, 20, 0)));
$a1 = supplierInvoice($french, '2026-03-03', array(array(500, 20, 0)));
supplierInvoice($french, '2026-03-04', array(array(1000, 20, 0, $assetId)));
supplierInvoice($french, '2026-03-05', array(array(300, 20, 1))); // service, not paid
$a4 = supplierInvoice($french, '2026-03-06', array(array(400, 20, 1)));
paySupplier($a4, '2026-03-26', 480);
supplierInvoice($italian, '2026-03-09', array(array(1000, 0, 0)));
supplierInvoice($irish, '2026-03-11', array(array(500, 0, 1)));
supplierInvoice($chinese, '2026-03-13', array(array(800, 0, 0)));
$a8 = supplierInvoice($builder, '2026-03-14', array(array(1500, 0, 1)), array('reverse_charge' => 1));
paySupplier($a8, '2026-03-25', 1500);
supplierInvoice($french, '2026-03-20', array(array(50, 20, 0)), array('type' => FactureFournisseur::TYPE_CREDIT_NOTE, 'source' => $a1->id));

// Expense report: 120 incl. tax at 20 %, approved and paid
$report = new ExpenseReport($db);
$report->date_debut = day('2026-03-07');
$report->date_fin = day('2026-03-07');
$report->fk_user_author = $user->id;
$report->fk_user_validator = $user->id;
$report->fk_user_creat = $user->id;
$reportId = $report->create($user);
check($reportId > 0, 'expense report '.$report->error.' '.implode(', ', $report->errors));
$report->fetch($reportId);
$fees = (int) $db->fetch_object($db->query("SELECT id FROM ".$db->prefix()."c_type_fees WHERE code = 'TF_TRIP'"))->id;
check($report->addline(1, 120, $fees, 20, day('2026-03-07'), 'Transport') > 0, 'expense line '.$report->error);
$report->fetch($reportId);
check($report->setValidate($user) > 0, 'validate expense report '.$report->error);
check($report->setApproved($user) > 0, 'approve expense report '.$report->error);
$payment = new PaymentExpenseReport($db);
$payment->fk_expensereport = $reportId;
$payment->datep = day('2026-03-28');
$payment->amounts = array($reportId => 120);
$payment->fk_typepayment = 4;
check($payment->create($user) > 0, 'expense payment '.$payment->error.' '.implode(', ', $payment->errors));
$report->setPaid($reportId, $user);

// Users of the permission tests (lab only)
function labUser($login, array $rights, $socid = 0)
{
	global $db, $user;
	$new = new User($db);
	if ($new->fetch(0, $login) > 0) {
		return;
	}
	$new->login = $login;
	$new->lastname = $login;
	$new->socid = $socid;
	$new->employee = $socid ? 0 : 1;
	$id = $new->create($user);
	check($id > 0, 'user '.$login.' '.$new->error);
	$new->fetch($id);
	check($new->setPassword($user, LAB_PASSWORD) !== -1, 'password '.$login);
	// User::create() does not store the third party of an external user
	if ($socid) {
		check((bool) $db->query("UPDATE ".$db->prefix()."user SET fk_soc = ".((int) $socid)." WHERE rowid = ".((int) $id)), 'external user '.$login);
	}
	foreach ($rights as $right) {
		check($new->addrights($right) > 0, 'right '.$right.' '.$new->error);
	}
}
labUser('dflecteur', array(51260001));
labUser('dfsans', array());
labUser('dfexterne', array(51260001), $client);

$db->commit();
echo "Données de test créées.\n";
finish();
