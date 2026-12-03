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
 * \file        loan/immoloan_schedule.php
 * \ingroup     ultimateimmo
 * \brief       Stored schedule of a loan of the fiscal lot
 *              (SPECIFICATION.md, Fiscalite section): the lines are
 *              data, one per period, editable line by line, and the
 *              fiscal pages render them as data. The schedule is
 *              stored, never recomputed: the reports read what is
 *              here, the generation of ImmoLoan rewrites the table
 *              only when the user runs it.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immoloan.class.php');
dol_include_once('/ultimateimmo/class/immoloan_schedule.class.php');
dol_include_once('/ultimateimmo/lib/ultimateimmo_immoloan.lib.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Get parameters
$id = GETPOSTINT('id');
$lineid = GETPOSTINT('lineid');
$action = GETPOST('action', 'aZ09');

$object = new ImmoLoan($db);

$permissiontoread = $user->rights->ultimateimmo->loan->read;
$permissiontoadd = $user->rights->ultimateimmo->loan->write;
if (empty($permissiontoread)) {
	accessforbidden();
}

if ($id > 0) {
	$result = $object->fetch($id);
	if ($result <= 0) {
		setEventMessages($object->error, $object->errors, 'errors');
		$id = 0;
	}
}


/*
 * Actions
 */

// The edit of a line: the stored schedule is data, the correction of
// a line is an update of the line object, never a recomputation.
if ($action == 'updateline' && $permissiontoadd && $lineid > 0) {
	$line = new ImmoLoan_Schedule($db);
	if ($line->fetch($lineid) > 0 && $line->fk_loan == $object->id) {
		$line->date_payment = dol_mktime(0, 0, 0, GETPOSTINT('date_paymentmonth'), GETPOSTINT('date_paymentday'), GETPOSTINT('date_paymentyear'));
		$line->principal = GETPOSTFLOAT('principal');
		$line->interest = GETPOSTFLOAT('interest');
		$line->insurance = GETPOSTFLOAT('insurance');
		$line->remaining_balance = GETPOSTFLOAT('remaining_balance');
		$result = $line->update($user);
		if ($result > 0) {
			setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
		} else {
			setEventMessages($line->error, $line->errors, 'errors');
		}
	} else {
		setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
	}
	$action = '';
}

if ($action == 'deleteline' && $permissiontoadd && $lineid > 0) {
	$line = new ImmoLoan_Schedule($db);
	if ($line->fetch($lineid) > 0 && $line->fk_loan == $object->id) {
		$result = $line->delete($user);
		if ($result > 0) {
			setEventMessages($langs->trans("RecordDeleted"), null, 'mesgs');
		} else {
			setEventMessages($line->error, $line->errors, 'errors');
		}
	} else {
		setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
	}
	$action = '';
}


/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImmoLoanSchedule") . ' - ' . $object->ref;
llxHeader('', $title);

$head = immoloanPrepareHead($object);
print dol_get_fiche_head($head, 'schedule', $langs->trans("ImmoLoan"), -1, $object->picto);

$schedule = new ImmoLoan_Schedule($db);
$lines = $schedule->fetchAllFromLoan($object->id);

$totprincipal = 0.0;
$totinterest = 0.0;
$totinsurance = 0.0;
foreach ($lines as $line) {
	$totprincipal += (float) $line->principal;
	$totinterest += (float) $line->interest;
	$totinsurance += (float) $line->insurance;
}

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td class="right">' . $langs->trans("ImmoLoanPeriod") . '</td>';
print '<td>' . $langs->trans("ImmoLoanDatePayment") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanPrincipal") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanInterest") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanInsurance") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanRemainingBalance") . '</td>';
print '<td></td>';
print '</tr>';

foreach ($lines as $line) {
	print '<tr class="oddeven">';
	if ($action == 'editline' && $lineid == $line->id) {
		// One line at a time: the stored schedule is edited in place,
		// the way the core edits the lines of its objects.
		print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="updateline">';
		print '<input type="hidden" name="lineid" value="' . $line->id . '">';
		print '<td class="right">' . (int) $line->period . '</td>';
		print '<td>' . $form->selectDate($line->date_payment, 'date_payment', 0, 0, 1, '', 1, 0) . '</td>';
		print '<td class="right"><input type="text" name="principal" class="width50 right" value="' . price2num($line->principal) . '"></td>';
		print '<td class="right"><input type="text" name="interest" class="width50 right" value="' . price2num($line->interest) . '"></td>';
		print '<td class="right"><input type="text" name="insurance" class="width50 right" value="' . price2num($line->insurance) . '"></td>';
		print '<td class="right"><input type="text" name="remaining_balance" class="width75 right" value="' . price2num($line->remaining_balance) . '"></td>';
		print '<td class="right"><input type="submit" class="button small" value="' . $langs->trans("Save") . '">';
		print ' <a class="butAction" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">' . $langs->trans("Cancel") . '</a>';
		print '</td>';
		print '</form>';
	} else {
		print '<td class="right">' . (int) $line->period . '</td>';
		print '<td>' . dol_print_date($line->date_payment, 'day') . '</td>';
		print '<td class="right">' . price($line->principal) . '</td>';
		print '<td class="right">' . price($line->interest) . '</td>';
		print '<td class="right">' . price($line->insurance) . '</td>';
		print '<td class="right">' . price($line->remaining_balance) . '</td>';
		print '<td class="right">';
		if ($permissiontoadd) {
			print '<a class="editfielda" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;lineid=' . $line->id . '&amp;action=editline&amp;token=' . newToken() . '">' . img_edit() . '</a> ';
			print '<a href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;lineid=' . $line->id . '&amp;action=deleteline&amp;token=' . newToken() . '">' . img_delete() . '</a>';
		}
		print '</td>';
	}
	print '</tr>';
}

print '<tr class="liste_total">';
print '<td colspan="2" class="right">' . $langs->trans("Total") . '</td>';
print '<td class="right">' . price($totprincipal) . '</td>';
print '<td class="right">' . price($totinterest) . '</td>';
print '<td class="right">' . price($totinsurance) . '</td>';
print '<td colspan="2"></td>';
print '</tr>';

print '</table>';
print '</div>';

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
