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
 * \file        valuation/immovaluation_graph.php
 * \ingroup     ultimateimmo
 * \brief       Value evolution graph of a property of the fiscal lot
 *              (SPECIFICATION.md, IFI and valuation section): the
 *              valuation points and the remaining loan balances on
 *              the same timeline, rendered the way the module stats
 *              pages already render.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

include_once DOL_DOCUMENT_ROOT . '/core/class/dolgraph.class.php';
include_once DOL_DOCUMENT_ROOT . '/theme/' . $conf->theme . '/theme_vars.inc.php';
dol_include_once('/ultimateimmo/class/immoproperty.class.php');
dol_include_once('/ultimateimmo/class/immovaluation.class.php');
dol_include_once('/ultimateimmo/class/immoloan.class.php');
dol_include_once('/ultimateimmo/class/immoloan_schedule.class.php');
dol_include_once('/ultimateimmo/class/immoifiengine.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Security check
$permissiontoread = $user->rights->ultimateimmo->valuation->read;
if (empty($permissiontoread)) {
	accessforbidden();
}

$id = GETPOSTINT('id');


/*
 * View
 */

llxHeader();

$property = new ImmoProperty($db);

$title = $langs->trans("ImmoValueGraph");
if ($id > 0 && $property->fetch($id) > 0) {
	$title .= ' - ' . $property->ref;
}
print load_fiche_titre($title);

if ($id <= 0 || $property->id <= 0) {
	print '<div class="opacitymedium">' . $langs->trans("NoRecordFound") . '</div>';
	llxFooter();
	$db->close();
	exit;
}

// The valuation series of the property, ordered by valuation date.
$valuationobj = new ImmoValuation($db);
$valuations = $valuationobj->fetchAllFromProperty($property->id);

// The loans of the property, with their stored schedules: the
// balance of a date is the remaining balance of the last stored
// payment at or before it, the capital until the first payment.
$loanobj = new ImmoLoan($db);
$loans = $loanobj->fetchAll('', '', 0, 0, array('t.fk_property' => $property->id));
if (!is_array($loans)) {
	$loans = array();
}

$scheduleobj = new ImmoLoan_Schedule($db);
$loanschedules = array();
foreach ($loans as $loan) {
	$loanschedules[$loan->id] = $scheduleobj->fetchAllFromLoan($loan->id);
}

// The timeline merges the valuation dates and the payment dates.
$dates = array();
foreach ($valuations as $valuation) {
	$dates[(int) (is_numeric($valuation->valuation_date) ? $valuation->valuation_date : dol_stringtotime($valuation->valuation_date, 1))] = 1;
}
foreach ($loanschedules as $schedules) {
	foreach ($schedules as $schedule) {
		$dates[(int) (is_numeric($schedule->date_payment) ? $schedule->date_payment : dol_stringtotime($schedule->date_payment, 1))] = 1;
	}
}
ksort($dates);

$entries = array();
foreach ($valuations as $valuation) {
	$entries[] = array(
		'date' => (int) (is_numeric($valuation->valuation_date) ? $valuation->valuation_date : dol_stringtotime($valuation->valuation_date, 1)),
		'value' => (float) $valuation->value
	);
}

$data = array();
foreach (array_keys($dates) as $ts) {
	$balance = 0.0;
	foreach ($loanschedules as $loanid => $schedules) {
		$loanbalance = (float) $loans[$loanid]->capital;
		foreach ($schedules as $schedule) {
			$paymentts = (int) (is_numeric($schedule->date_payment) ? $schedule->date_payment : dol_stringtotime($schedule->date_payment, 1));
			if ($paymentts <= $ts) {
				$loanbalance = (float) $schedule->remaining_balance;
			}
		}
		$balance += $loanbalance;
	}
	$data[] = array(dol_print_date($ts, 'day'), ImmoIfiEngine::valuationAtDate($entries, $ts), $balance);
}

print '<div class="fichecenter">';
print '<table class="border centpercent">';
print '<tr><td class="titlefield">' . $langs->trans("ImmoProperty") . '</td><td>' . $property->getNomUrl(1) . '</td></tr>';
$latest = ImmoIfiEngine::valuationAtDate($entries, PHP_INT_MAX);
print '<tr><td>' . $langs->trans("ImmoValuationValue") . '</td><td>' . price($latest) . '</td></tr>';
print '</table>';
print '</div>';

if (count($data) == 0) {
	print '<div class="opacitymedium">' . $langs->trans("NoRecordFound") . '</div>';
} else {
	// The chart rendering the module stats pages already use.
	$dir = $conf->ultimateimmo->dir_temp;
	dol_mkdir($dir);

	$filename = $dir . '/valuationevolution-' . $property->id . '.png';
	$fileurl = DOL_URL_ROOT . '/viewimage.php?modulepart=ultimateimmo_temp&amp;file=valuationevolution-' . $property->id . '.png';

	$px = new DolGraph();
	$mesg = $px->isGraphKo();
	if (!$mesg) {
		$px->SetData($data);
		$px->SetLegend(array($langs->trans("ImmoValuation"), $langs->trans("ImmoLoanRemainingBalance")));
		$px->SetType(array('lines', 'lines'));
		$px->SetMaxValue($px->GetCeilMaxValue());
		$px->SetHeight('300');
		$px->SetYLabel($langs->trans("Amount"));
		$px->SetTitle($langs->trans("ImmoValueGraph"));
		$px->draw($filename, $fileurl);
		// The draw builds the html of the chart without printing
		// it (the contract of the DolGraph of the core), the page
		// prints what its draw built the way the stats pages do.
		print $px->show();
	} else {
		print $mesg;
	}
}

// End of page
llxFooter();
$db->close();
