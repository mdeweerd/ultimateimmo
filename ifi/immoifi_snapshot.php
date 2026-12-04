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
 * \file        ifi/immoifi_snapshot.php
 * \ingroup     ultimateimmo
 * \brief       IFI snapshot page of the fiscal lot (SPECIFICATION.md,
 *              IFI and valuation section): freezes the valuations of
 *              an owner at the 1st of January, adds the immobilier
 *              fraction of the SCPI share values, deducts the tracked
 *              loan balances, interests included, and stores the parts
 *              of the taxable base. The module stores the frozen
 *              figures, it never recomputes them after the fact; the
 *              fractions and the abattements stay in the year profile.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immoproperty.class.php');
dol_include_once('/ultimateimmo/class/immovaluation.class.php');
dol_include_once('/ultimateimmo/class/immoscpi.class.php');
dol_include_once('/ultimateimmo/class/immoloan.class.php');
dol_include_once('/ultimateimmo/class/immoloan_schedule.class.php');
dol_include_once('/ultimateimmo/class/immoifi.class.php');
dol_include_once('/ultimateimmo/class/immoifiengine.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Get parameters
$ownerid = GETPOSTINT('ownerid');
$ifiyear = GETPOSTINT('ifiyear');
if (empty($ifiyear)) {
	$ifiyear = (int) dol_print_date(dol_now(), '%Y');
}
$action = GETPOST('action', 'aZ09');

// Security check
$permissiontoread = $user->rights->ultimateimmo->valuation->read;
$permissiontoadd = $user->rights->ultimateimmo->valuation->write;
if (empty($permissiontoread)) {
	accessforbidden();
}


/*
 * Actions
 */

if ($action == 'generate' && $ownerid > 0 && $ifiyear > 0) {
	if (empty($permissiontoadd)) {
		accessforbidden();
	}

	// The snapshot freezes the valuations at the 1st of January.
	$ts = dol_mktime(0, 0, 0, 1, 1, $ifiyear);

	// The properties of the owner and their valuation series.
	$propertyids = array();
	$sqlp = "SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty"
		. " WHERE fk_owner = " . ((int) $ownerid)
		. " AND entity IN (" . getEntity('immoproperty') . ")";
	$resqlp = $db->query($sqlp);
	if ($resqlp) {
		while ($objp = $db->fetch_object($resqlp)) {
			$propertyids[(int) $objp->rowid] = (int) $objp->rowid;
		}
		$db->free($resqlp);
	}

	$valuationobj = new ImmoValuation($db);
	$series = array();
	foreach ($propertyids as $propertyid) {
		$entries = array();
		$records = $valuationobj->fetchAllFromProperty($propertyid);
		foreach ($records as $record) {
			$entries[] = array(
				'date' => (int) (is_numeric($record->valuation_date) ? $record->valuation_date : dol_stringtotime($record->valuation_date, 1)),
				'value' => (float) $record->value
			);
		}
		if (count($entries) > 0) {
			$series[] = $entries;
		}
	}

	// The SCPI share values held by the owner: the module records
	// the purchase price of the parts, the market value of a share
	// joins through the year profile of the later steps.
	$scpiobj = new ImmoScpi($db);
	$holdings = $scpiobj->fetchAll('', '', 0, 0, array('t.fk_owner' => $ownerid));
	if (!is_array($holdings)) {
		$holdings = array();
	}
	$scpiHoldings = array();
	foreach ($holdings as $holding) {
		$scpiHoldings[] = array('value' => (float) $holding->purchase_price);
	}

	// The tracked loan balances existing at that date, interests
	// included: the remaining balance of the last stored payment at
	// or before it, the capital until the first payment.
	$loanbalances = array();
	if (count($propertyids) > 0) {
		$loanobj = new ImmoLoan($db);
		$loans = $loanobj->fetchAll('', '', 0, 0, array('customsql' => 't.fk_property IN (' . join(',', $propertyids) . ')'));
		if (!is_array($loans)) {
			$loans = array();
		}
		$scheduleobj = new ImmoLoan_Schedule($db);
		foreach ($loans as $loan) {
			$balance = (float) $loan->capital;
			$schedules = $scheduleobj->fetchAllFromLoan($loan->id);
			foreach ($schedules as $schedule) {
				$paymentts = (int) (is_numeric($schedule->date_payment) ? $schedule->date_payment : dol_stringtotime($schedule->date_payment, 1));
				if ($paymentts <= $ts) {
					$balance = (float) $schedule->remaining_balance;
				}
			}
			$loanbalances[] = array('balance' => $balance);
		}
	}

	$parts = ImmoIfiEngine::snapshot($series, $scpiHoldings, $loanbalances, $ts);

	// One stored snapshot per owner and year: the existing one goes,
	// the figures stay the frozen ones of the generation.
	$existing = new ImmoIfi($db);
	$existing = $existing->fetchByOwnerYear($ownerid, $ifiyear);
	if ($existing !== null) {
		if ($existing->delete($user) <= 0) {
			setEventMessages($existing->error, $existing->errors, 'errors');
		}
	}

	$snapshot = new ImmoIfi($db);
	$snapshot->ref = 'IFI-' . $ownerid . '-' . $ifiyear;
	$snapshot->label = $langs->trans("ImmoIfiSnapshot") . ' ' . $ifiyear;
	$snapshot->fk_owner = $ownerid;
	$snapshot->ifi_year = $ifiyear;
	$snapshot->property_part = $parts['property_part'];
	$snapshot->scpi_part = $parts['scpi_part'];
	$snapshot->debt_part = $parts['debt_part'];
	$snapshot->taxable_base = $parts['taxable_base'];
	$snapshot->status = 1;
	$result = $snapshot->create($user);
	if ($result > 0) {
		setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
	} else {
		setEventMessages($snapshot->error, $snapshot->errors, 'errors');
	}
	$action = 'view';
}


/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImmoIfiSnapshot");
llxHeader('', $title);

print load_fiche_titre($title);

// The selector of the page: an owner, an IFI year.
$ownerobj = new ImmoOwner($db);
$owners = $ownerobj->fetchAll('ASC', 't.ref');
if (!is_array($owners)) {
	$owners = array();
}

print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="generate">';
print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("ImmoOwner") . '</td>';
print '<td>' . $langs->trans("ImmoIfiYear") . '</td>';
print '<td></td>';
print '</tr>';
print '<tr class="oddeven">';
print '<td>';
$ownerselect = array();
foreach ($owners as $owner) {
	$ownerselect[$owner->id] = $owner->ref;
}
print $form->selectarray('ownerid', $ownerselect, $ownerid, 1, 0, 0, '', 0, 0, 0, '', 'maxwidth300');
print '</td>';
print '<td><input type="text" name="ifiyear" class="width50" value="' . $ifiyear . '"></td>';
print '<td class="right">';
if ($permissiontoadd) {
	print '<input type="submit" class="button" value="' . $langs->trans("ImmoIfiGenerate") . '">';
}
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</form>';

// The stored snapshot of the selected owner and year.
if ($ownerid > 0 && $ifiyear > 0) {
	$stored = new ImmoIfi($db);
	$stored = $stored->fetchByOwnerYear($ownerid, $ifiyear);

	print '<div class="underbanner clearboth"></div>';
	print load_fiche_titre($langs->transnoentitiesnoconv("ImmoIfi") . ' ' . $ifiyear, '', '');

	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td class="titlefield">' . $langs->trans("Label") . '</td>';
	print '<td class="right">' . $langs->trans("Amount") . '</td>';
	print '</tr>';
	if ($stored === null) {
		print '<tr><td colspan="2"><span class="opacitymedium">' . $langs->trans("NoRecordFound") . '</span></td></tr>';
	} else {
		print '<tr class="oddeven"><td>' . $langs->trans("ImmoIfiPropertyPart") . '</td><td class="right">' . price($stored->property_part) . '</td></tr>';
		print '<tr class="oddeven"><td>' . $langs->trans("ImmoIfiScpiPart") . '</td><td class="right">' . price($stored->scpi_part) . '</td></tr>';
		print '<tr class="oddeven"><td>' . $langs->trans("ImmoIfiDebtPart") . '</td><td class="right">' . price($stored->debt_part) . '</td></tr>';
		print '<tr class="oddeven"><td class="liste_total">' . $langs->trans("ImmoIfiTaxableBase") . '</td><td class="right liste_total">' . price($stored->taxable_base) . '</td></tr>';
	}
	print '</table>';
	print '</div>';
}

// End of page
llxFooter();
$db->close();
