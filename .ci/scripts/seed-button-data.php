<?php
/* Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */
/**
 * \file    .ci/scripts/seed-button-data.php
 * \brief   Seeds the data of the button walk and the card walk of
 *          the page smoke (.ci/scripts/smoke-pages.sh): one owner
 *          and one validated property, free of any building so
 *          the Lot fiscal button of the property card renders, and
 *          the rental chain of the property (one renter without
 *          any thirdparty, its lease, one paid and validated
 *          receipt carrying its monthly term, one payment, one
 *          meter and one valuation of the property) so the card
 *          walk opens the cards of a fetched record, the note page
 *          of its meter, the value evolution graph of its
 *          property, the rental context the renter card reads and
 *          the quittance the receipt card builds. One loan of the
 *          property with its stored schedule joins the seed so
 *          the payment walk of the schedule page records a
 *          payment against its first period. Every row
 *          carries the UITESTBUTTON marker and the leftovers of a
 *          previous run are wiped first, so the walk is
 *          re-iterable. Prints OWNERID=<id>, PROPERTYID=<id>,
 *          RENTERID=<id>, RENTID=<id>, RECEIPTID=<id>,
 *          PAYMENTID=<id>, COMPTEURID=<id>, VALUATIONID=<id> and
 *          LOANID=<id>
 *          on stdout for the smoke. Reads DOLIBARR_HTDOCS from the environment (see
 *          .github/workflows/test.yml).
 */

if (PHP_SAPI !== 'cli') {
	echo "Error: this script must be run from the command line.\n";
	exit(1);
}

global $conf, $db, $langs, $user, $mysoc;

$htdocs = getenv('DOLIBARR_HTDOCS');
if (!$htdocs || !file_exists($htdocs . '/master.inc.php')) {
	fwrite(STDERR, 'DOLIBARR_HTDOCS does not point at an htdocs directory (got "' . $htdocs . '")' . "\n");
	exit(2);
}

require_once $htdocs . '/master.inc.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immoproperty.class.php');
dol_include_once('/ultimateimmo/class/immorenter.class.php');
dol_include_once('/ultimateimmo/class/immorent.class.php');
dol_include_once('/ultimateimmo/class/immoreceipt.class.php');
dol_include_once('/ultimateimmo/class/immopayment.class.php');
dol_include_once('/ultimateimmo/class/immocompteur.class.php');
dol_include_once('/ultimateimmo/class/immovaluation.class.php');
dol_include_once('/ultimateimmo/class/immoloan.class.php');

// The CI user holds the module rights (see activate-module.php).
$user = new User($db);
if ($user->fetch(1) <= 0) {
	fwrite(STDERR, "Cannot load the CI user (id 1)\n");
	exit(2);
}

$marker = 'UITESTBUTTON';

/**
 * Exit with the message on stderr.
 *
 * @param  string $msg Failure description
 * @return void
 */
function seed_fail($msg)
{
	fwrite(STDERR, 'FAIL: ' . $msg . "\n");
	exit(1);
}

// Leftovers of a previous run are wiped first, children before
// parents: the building the Lot fiscal button of a previous walk
// created carries the label of the property, so its marker label
// is wiped the same way.
$cleanup = array(
	array('ultimateimmo_immopayment', 'num_payment'),
	array('ultimateimmo_immoreceipt', 'ref'),
	array('ultimateimmo_immocompteur', 'label'),
	array('c_ultimateimmo_immocompteur_type', 'ref'),
	array('ultimateimmo_building', 'label'),
	array('ultimateimmo_immorenter', 'ref'),
	array('ultimateimmo_immovaluation', 'label'),
	array('ultimateimmo_immoproperty', 'label'),
	array('ultimateimmo_immoowner', 'lastname'),
	array('ultimateimmo_immoowner', 'ref'),
);
foreach ($cleanup as $spec) {
	$resql = $db->query(
		'DELETE FROM ' . MAIN_DB_PREFIX . $spec[0]
		. ' WHERE ' . $spec[1] . " LIKE '" . $db->escape($marker) . "%'"
	);
	if (!$resql) {
		seed_fail('cleanup of ' . MAIN_DB_PREFIX . $spec[0] . ': ' . $db->lasterror());
	}
}

// The leases of the marker renters leave with them: the lease
// carries no marker of its own (the create of the module rewrites
// its ref to the rowid), its renter holds the marker.
$resql = $db->query(
	'DELETE FROM ' . MAIN_DB_PREFIX . 'ultimateimmo_immorent'
	. ' WHERE fk_renter IN (SELECT rowid FROM ' . MAIN_DB_PREFIX . 'ultimateimmo_immorenter'
	. " WHERE ref LIKE '" . $db->escape($marker) . "%')"
);
if (!$resql) {
	seed_fail('cleanup of ' . MAIN_DB_PREFIX . 'ultimateimmo_immorent: ' . $db->lasterror());
}

// The schedule lines and the payments of the marker loans leave
// with them: the children carry no marker of their own, their
// loan holds it on its ref.
$resql = $db->query(
	'DELETE FROM ' . MAIN_DB_PREFIX . 'ultimateimmo_immoloan_payment'
	. ' WHERE fk_loan IN (SELECT rowid FROM ' . MAIN_DB_PREFIX . 'ultimateimmo_immoloan'
	. " WHERE ref LIKE '" . $db->escape($marker) . "%')"
);
if (!$resql) {
	seed_fail('cleanup of ' . MAIN_DB_PREFIX . 'ultimateimmo_immoloan_payment: ' . $db->lasterror());
}
$resql = $db->query(
	'DELETE FROM ' . MAIN_DB_PREFIX . 'ultimateimmo_immoloan_schedule'
	. ' WHERE fk_loan IN (SELECT rowid FROM ' . MAIN_DB_PREFIX . 'ultimateimmo_immoloan'
	. " WHERE ref LIKE '" . $db->escape($marker) . "%')"
);
if (!$resql) {
	seed_fail('cleanup of ' . MAIN_DB_PREFIX . 'ultimateimmo_immoloan_schedule: ' . $db->lasterror());
}
$resql = $db->query(
	'DELETE FROM ' . MAIN_DB_PREFIX . "ultimateimmo_immoloan"
	. " WHERE ref LIKE '" . $db->escape($marker) . "%'"
);
if (!$resql) {
	seed_fail('cleanup of ' . MAIN_DB_PREFIX . 'ultimateimmo_immoloan: ' . $db->lasterror());
}

// Prerequisite: the property type dictionary the activation loads.
$resql = $db->query(
	'SELECT rowid FROM ' . MAIN_DB_PREFIX . "c_ultimateimmo_immoproperty_type"
	. ' WHERE active = 1 ORDER BY rowid LIMIT 1'
);
$obj = $resql ? $db->fetch_object($resql) : null;
if (!$obj) {
	seed_fail('no active c_ultimateimmo_immoproperty_type row: the module data was not loaded at activation');
}
$propertytype = (int) $obj->rowid;

// The owner of the property.
$owner = new ImmoOwner($db);
$owner->ref = $marker . '-OWNER';
$owner->civility_id = 3;
$owner->firstname = 'Bouton';
$owner->lastname = $marker . '-Proprietaire';
$owner->email = strtolower($marker) . '-owner@example.com';
$owner->phone = '0102030405';
$owner->status = 1;
$ownerid = $owner->create($user);
if ($ownerid <= 0) {
	$errors = '';
	if (is_array($owner->errors) && !empty($owner->errors)) {
		$errors = ' | ' . implode(' | ', $owner->errors);
	}
	seed_fail('create ImmoOwner: ' . $owner->error . $errors);
}

// The country of the seeded address: France, from the country
// dictionary of the core, the same read the demo case carries.
$countryid = 0;
$resql = $db->query(
	'SELECT rowid FROM ' . MAIN_DB_PREFIX . "c_country"
	. " WHERE code = 'FR' ORDER BY rowid LIMIT 1"
);
if ($resql) {
	$obj = $db->fetch_object($resql);
	if ($obj) {
		$countryid = (int) $obj->rowid;
	}
}

// The validated property, free of any building: the Lot fiscal
// button renders when the status reads 1 and no building links to
// the property yet. The address is a real public street, so the
// price search sources resolve it.
$property = new ImmoProperty($db);
$property->label = $marker . '-Bien';
$property->property_type_id = $propertytype;
$property->fk_owner = $ownerid;
$property->address = 'Rue de Rivoli';
$property->zip = '75004';
$property->town = 'Paris';
$property->country_id = $countryid;
$property->area = '55';
$property->numroom = 3;
$property->status = 1;
$propertyid = $property->create($user);
if ($propertyid <= 0) {
	$errors = '';
	if (is_array($property->errors) && !empty($property->errors)) {
		$errors = ' | ' . implode(' | ', $property->errors);
	}
	seed_fail('create ImmoProperty: ' . $property->error . $errors);
}

// The renter of the property, without any thirdparty: the card
// of a renter without societe reads its banner and its rental
// context, the states the card walk judges.
$renter = new ImmoRenter($db);
$renter->ref = $marker . '-RENTER';
$renter->civility_id = 3;
$renter->birth = 631152000;
$renter->firstname = 'Bouton';
$renter->lastname = $marker . '-Locataire';
$renter->email = strtolower($marker) . '-renter@example.com';
$renter->status = 1;
$renterid = $renter->create($user);
if ($renterid <= 0) {
	$errors = '';
	if (is_array($renter->errors) && !empty($renter->errors)) {
		$errors = ' | ' . implode(' | ', $renter->errors);
	}
	seed_fail('create ImmoRenter: ' . $renter->error . $errors);
}

// The lease type of the dictionary the activation seeds.
$resql = $db->query(
	'SELECT rowid FROM ' . MAIN_DB_PREFIX . "c_ultimateimmo_immorent_type"
	. ' WHERE active = 1 ORDER BY rowid LIMIT 1'
);
$obj = $resql ? $db->fetch_object($resql) : null;
if (!$obj) {
	seed_fail('no active c_ultimateimmo_immorent_type row: the activation seed was not run');
}
$renttypeid = (int) $obj->rowid;

// The lease of the chain, on the seeded property of the seeded
// owner.
$rent = new ImmoRent($db);
$rent->fk_property = $propertyid;
$rent->fk_owner = $ownerid;
$rent->fk_renter = $renterid;
$rent->location_type_id = $renttypeid;
$rent->rentamount = '650.00';
$rent->chargesamount = '45.00';
$rent->totalamount = '695.00';
$rent->deposit = '650.00';
$rent->date_start = dol_mktime(12, 0, 0, 1, 1, 2026);
$rent->date_end = dol_mktime(12, 0, 0, 12, 31, 2026);
$rent->status = 1;
$rentid = $rent->create($user);
if ($rentid <= 0) {
	$errors = '';
	if (is_array($rent->errors) && !empty($rent->errors)) {
		$errors = ' | ' . implode(' | ', $rent->errors);
	}
	seed_fail('create ImmoRent: ' . $rent->error . $errors);
}

// The renter carries its lease, the way the records of the module
// link.
$resql = $db->query(
	'UPDATE ' . MAIN_DB_PREFIX . 'ultimateimmo_immorenter'
	. ' SET fk_rent = ' . (int) $rentid . ' WHERE rowid = ' . (int) $renterid
);
if (!$resql) {
	seed_fail('set fk_rent on the renter: ' . $db->lasterror());
}

// One paid and validated receipt of the lease, with the term of
// its month so the quittance the card builds prints its period
// and the smoke walk judges the document of a fetched record.
$receipt = new ImmoReceipt($db);
$receipt->ref = $marker . '-RECEIPT';
$receipt->label = $marker . ' Quittance bouton';
$receipt->fk_property = $propertyid;
$receipt->fk_owner = $ownerid;
$receipt->fk_rent = $rentid;
$receipt->fk_renter = $renterid;
$receipt->date_echeance = dol_mktime(12, 0, 0, 1, 5, 2026);
$receipt->date_start = dol_mktime(12, 0, 0, 1, 1, 2026);
$receipt->date_end = dol_mktime(12, 0, 0, 1, 31, 2026);
$receipt->rentamount = '650.00';
$receipt->chargesamount = '45.00';
$receipt->paye = 1;
$receipt->status = ImmoReceipt::STATUS_VALIDATED;
$receiptid = $receipt->create($user);
if ($receiptid <= 0) {
	$errors = '';
	if (is_array($receipt->errors) && !empty($receipt->errors)) {
		$errors = ' | ' . implode(' | ', $receipt->errors);
	}
	seed_fail('create ImmoReceipt: ' . $receipt->error . $errors);
}

// One receipt that stands alone, the way the demo case records the
// rent of a property without any lease or renter: its row carries
// no thirdparty and no renter, and the receipt list must read it
// the same way as the chained one.
$standalone = new ImmoReceipt($db);
$standalone->ref = $marker . '-STANDALONE';
$standalone->label = $marker . ' Quittance autonome';
$standalone->fk_property = $propertyid;
$standalone->fk_owner = $ownerid;
$standalone->date_echeance = dol_mktime(12, 0, 0, 1, 5, 2026);
$standalone->rentamount = '500.00';
$standalone->paye = 1;
$standalone->status = ImmoReceipt::STATUS_VALIDATED;
$standaloneid = $standalone->create($user);
if ($standaloneid <= 0) {
	$errors = '';
	if (is_array($standalone->errors) && !empty($standalone->errors)) {
		$errors = ' | ' . implode(' | ', $standalone->errors);
	}
	seed_fail('create standalone ImmoReceipt: ' . $standalone->error . $errors);
}

// The transfer covering the receipt, the way the demo chain
// records it.
$resql = $db->query(
	'SELECT p.id AS rowid FROM ' . MAIN_DB_PREFIX . "c_paiement AS p"
	. " WHERE p.code = 'VIR' AND p.active = 1"
);
$obj = $resql ? $db->fetch_object($resql) : null;
$modeid = $obj ? (int) $obj->rowid : 0;

$payment = new ImmoPayment($db);
$payment->fk_receipt = $receiptid;
$payment->fk_rent = $rentid;
$payment->fk_renter = $renterid;
$payment->fk_property = $propertyid;
$payment->fk_owner = $ownerid;
$payment->date_payment = dol_mktime(12, 0, 0, 2, 5, 2026);
$payment->amount = '695.00';
$payment->amounts = array($receiptid => 695.0);
$payment->fk_mode_reglement = $modeid;
$payment->num_payment = $marker . '-TRANSFER';
$paymentid = $payment->create($user);
if ($paymentid <= 0) {
	$errors = '';
	if (is_array($payment->errors) && !empty($payment->errors)) {
		$errors = ' | ' . implode(' | ', $payment->errors);
	}
	seed_fail('create ImmoPayment: ' . $payment->error . $errors);
}

// One meter of the property with its statement: the note page of
// a fetched meter reads its upload dir, the state the card walk
// judges. The type comes from the dictionary when it holds one,
// from a seeded row the cleanup wipes otherwise.
$resql = $db->query(
	'SELECT rowid FROM ' . MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type"
	. ' WHERE active = 1 ORDER BY rowid LIMIT 1'
);
$obj = $resql ? $db->fetch_object($resql) : null;
if ($obj) {
	$mimetypeid = (int) $obj->rowid;
} else {
	$resql = $db->query(
		'INSERT INTO ' . MAIN_DB_PREFIX . 'c_ultimateimmo_immocompteur_type (ref, entity, label, active)'
		. " VALUES ('" . $db->escape($marker) . "-TYPE', " . (int) $conf->entity . ", '" . $db->escape($marker) . " Type compteur', 1)"
	);
	if (!$resql) {
		seed_fail('create the compteur type: ' . $db->lasterror());
	}
	$mimetypeid = (int) $db->last_insert_id(MAIN_DB_PREFIX . 'c_ultimateimmo_immocompteur_type');
}

$compteur = new ImmoCompteur($db);
$compteur->ref = $marker . '-COMPT';
$compteur->compteur_type_id = $mimetypeid;
$compteur->label = $marker . '-Compteur';
$compteur->fk_immoproperty = $propertyid;
$compteur->date_relever = dol_mktime(12, 0, 0, 1, 31, 2026);
$compteur->qty = 123.45;
$compteurid = $compteur->create($user);
if ($compteurid <= 0) {
	$errors = '';
	if (is_array($compteur->errors) && !empty($compteur->errors)) {
		$errors = ' | ' . implode(' | ', $compteur->errors);
	}
	seed_fail('create ImmoCompteur: ' . $compteur->error . $errors);
}

// One valuation of the property: the value evolution graph of
// the card walk reads its point, the chart path a plain walk
// without any id never runs. The create rewrites an empty ref to
// the rowid, the marker travels on the ref and the label.
$valuation = new ImmoValuation($db);
$valuation->ref = $marker . '-VALUATION';
$valuation->label = $marker . '-Valuation';
$valuation->fk_property = $propertyid;
$valuation->valuation_date = dol_mktime(12, 0, 0, 1, 15, 2026);
$valuation->value = 250000.0;
$valuationid = $valuation->create($user);
if ($valuationid <= 0) {
	$errors = '';
	if (is_array($valuation->errors) && !empty($valuation->errors)) {
		$errors = ' | ' . implode(' | ', $valuation->errors);
	}
	seed_fail('create ImmoValuation: ' . $valuation->error . $errors);
}

// One loan of the property with its stored schedule: the payment
// walk of the schedule page records a payment against its first
// period, the bare walk without any id never runs it.
$loan = new ImmoLoan($db);
$loan->ref = $marker . '-LOAN';
$loan->label = $marker . '-Emprunt';
$loan->fk_property = $propertyid;
$loan->capital = 100000;
$loan->annual_rate = 3.6;
$loan->insurance_rate = 0.12;
$loan->duration_months = 24;
$loan->date_start = dol_mktime(0, 0, 0, 1, 1, 2026);
$loan->status = 1;
$loanid = $loan->create($user);
if ($loanid <= 0) {
	$errors = '';
	if (is_array($loan->errors) && !empty($loan->errors)) {
		$errors = ' | ' . implode(' | ', $loan->errors);
	}
	seed_fail('create ImmoLoan: ' . $loan->error . $errors);
}
$loanlines = $loan->generateSchedule($user);
if ($loanlines != 24) {
	seed_fail('generateSchedule of the seeded loan stored ' . (int) $loanlines . ' lines instead of 24');
}

echo 'OWNERID=' . (int) $ownerid . "\n";
echo 'PROPERTYID=' . (int) $propertyid . "\n";
echo 'RENTERID=' . (int) $renterid . "\n";
echo 'RENTID=' . (int) $rentid . "\n";
echo 'RECEIPTID=' . (int) $receiptid . "\n";
echo 'STANDALONEID=' . (int) $standaloneid . "\n";
echo 'PAYMENTID=' . (int) $paymentid . "\n";
echo 'COMPTEURID=' . (int) $compteurid . "\n";
echo 'VALUATIONID=' . (int) $valuationid . "\n";
echo 'LOANID=' . (int) $loanid . "\n";
