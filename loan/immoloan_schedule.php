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
 *              only when the user runs it. The effective payments
 *              of the loan record themselves against a line (the
 *              Pay button prefills the split of the line, the
 *              amounts stay a suggestion the user corrects) or
 *              stand alone below the schedule.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immoloan.class.php');
dol_include_once('/ultimateimmo/class/immoloan_schedule.class.php');
dol_include_once('/ultimateimmo/class/immoloan_payment.class.php');
dol_include_once('/ultimateimmo/lib/ultimateimmo_immoloan.lib.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Get parameters
$id = GETPOSTINT('id');
$lineid = GETPOSTINT('lineid');
$paymentid = GETPOSTINT('paymentid');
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

// The record of an effective payment: the form prefills the
// split of the schedule line it records against, the user
// corrects the amounts before the record (the paid total may
// differ from the called amounts, the suggestion stays a
// suggestion) and the stored payment stays editable after. A
// payment without any line stands alone: a late penalty, an
// early repayment fee, mortgage fees or another type of charge.
if ($action == 'addpayment' && $permissiontoadd && $id > 0) {
	$payment = new ImmoLoan_Payment($db);
	$payment->label = GETPOST('label', 'restricthtml');
	$payment->fk_loan = $object->id;
	$scheduleid = GETPOSTINT('lineid');
	$payment->fk_schedule = null;
	if ($scheduleid > 0) {
		$scheduleline = new ImmoLoan_Schedule($db);
		if ($scheduleline->fetch($scheduleid) > 0 && $scheduleline->fk_loan == $object->id) {
			$payment->fk_schedule = (int) $scheduleid;
		} else {
			setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
		}
	}
	$payment->date_payment = dol_mktime(0, 0, 0, GETPOSTINT('date_paymentmonth'), GETPOSTINT('date_paymentday'), GETPOSTINT('date_paymentyear'));
	$payment->amount = GETPOSTFLOAT('amount');
	$payment->principal = GETPOSTFLOAT('principal');
	$payment->interest = GETPOSTFLOAT('interest');
	$payment->insurance = GETPOSTFLOAT('insurance');
	$paymenttype = GETPOSTINT('payment_type');
	$payment->payment_type = ($paymenttype >= 1 && $paymenttype <= 6 ? $paymenttype : 1);
	$payment->status = 1;
	$result = $payment->create($user);
	if ($result > 0) {
		setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
	} else {
		setEventMessages($payment->error, $payment->errors, 'errors');
	}
	$action = '';
}

// The correction of a stored payment: the paid amounts are data,
// the edit updates the payment object, nothing recomputes.
if ($action == 'updatepayment' && $permissiontoadd && $paymentid > 0) {
	$payment = new ImmoLoan_Payment($db);
	if ($payment->fetch($paymentid) > 0 && $payment->fk_loan == $object->id) {
		$payment->label = GETPOST('label', 'restricthtml');
		$payment->date_payment = dol_mktime(0, 0, 0, GETPOSTINT('date_paymentmonth'), GETPOSTINT('date_paymentday'), GETPOSTINT('date_paymentyear'));
		$payment->amount = GETPOSTFLOAT('amount');
		$payment->principal = GETPOSTFLOAT('principal');
		$payment->interest = GETPOSTFLOAT('interest');
		$payment->insurance = GETPOSTFLOAT('insurance');
		$paymenttype = GETPOSTINT('payment_type');
		$payment->payment_type = ($paymenttype >= 1 && $paymenttype <= 6 ? $paymenttype : $payment->payment_type);
		$result = $payment->update($user);
		if ($result > 0) {
			setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
		} else {
			setEventMessages($payment->error, $payment->errors, 'errors');
		}
	} else {
		setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
	}
	$action = '';
}

if ($action == 'deletepayment' && $permissiontoadd && $paymentid > 0) {
	$payment = new ImmoLoan_Payment($db);
	if ($payment->fetch($paymentid) > 0 && $payment->fk_loan == $object->id) {
		$result = $payment->delete($user);
		if ($result > 0) {
			setEventMessages($langs->trans("RecordDeleted"), null, 'mesgs');
		} else {
			setEventMessages($payment->error, $payment->errors, 'errors');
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

// The effective payments of the loan: the paid status of a line
// reads them (a payment records itself against the line), and
// the payments table below renders them as data.
$paymenthandler = new ImmoLoan_Payment($db);
$payments = $paymenthandler->fetchAllFromLoan($object->id);
$paidlines = array();
foreach ($payments as $payment) {
	if (!empty($payment->fk_schedule)) {
		$paidlines[(int) $payment->fk_schedule] = true;
	}
}
$lineperiods = array();
foreach ($lines as $line) {
	$lineperiods[(int) $line->id] = (int) $line->period;
}

$totprincipal = 0.0;
$totinterest = 0.0;
$totinsurance = 0.0;
foreach ($lines as $line) {
	$totprincipal += (float) $line->principal;
	$totinterest += (float) $line->interest;
	$totinsurance += (float) $line->insurance;
}

// A standalone payment (a late penalty, an early repayment fee)
// records through its own button, the way the core opens the
// payment forms of its objects.
if ($permissiontoadd) {
	print '<div class="tabsAction"><a class="butAction" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;action=payment&amp;token=' . newToken() . '">' . $langs->trans("ImmoLoanPaymentAdd") . '</a></div>';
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
print '<td>' . $langs->trans("ImmoLoanPayments") . '</td>';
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
		// The paid status of the period reads the payments that
		// record themselves against the line, the suggestion of
		// the Pay form staying a suggestion the user corrects.
		if (isset($paidlines[(int) $line->id])) {
			print '<td>' . $langs->trans("ImmoLoanSchedulePaid") . '</td>';
		} else {
			print '<td class="opacitymedium">' . $langs->trans("ImmoLoanScheduleUnpaid") . '</td>';
		}
		print '<td class="right">';
		if ($permissiontoadd) {
			if (!isset($paidlines[(int) $line->id])) {
				print '<a class="butAction" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;lineid=' . $line->id . '&amp;action=payline&amp;token=' . newToken() . '">' . $langs->trans("ImmoLoanPayScheduleLine") . '</a> ';
			}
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
print '<td colspan="3"></td>';
print '</tr>';

print '</table>';
print '</div>';

// The payment form: the Pay button of a line prefills the split
// of the line and its date, the user corrects the amounts before
// the record (the paid total may differ from the called amounts,
// the montants appelés stay a suggestion the stored payment
// never recomputes), and the Record a payment button opens the
// same form empty for a standalone payment.
if ($permissiontoadd && ($action == 'payment' || $action == 'payline')) {
	$paylineobj = null;
	if ($action == 'payline' && $lineid > 0) {
		$candidate = new ImmoLoan_Schedule($db);
		if ($candidate->fetch($lineid) > 0 && $candidate->fk_loan == $object->id) {
			$paylineobj = $candidate;
		}
	}
	$paymenttypes = array();
	for ($typeindex = 1; $typeindex <= 6; $typeindex++) {
		$paymenttypes[$typeindex] = $langs->trans("ImmoLoanPaymentType" . $typeindex);
	}
	$defaultdate = ($paylineobj !== null ? $paylineobj->date_payment : dol_now());
	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="addpayment">';
	print '<input type="hidden" name="lineid" value="' . ($paylineobj !== null ? (int) $paylineobj->id : 0) . '">';
	print load_fiche_titre($langs->trans("ImmoLoanPaymentAdd"), '', '');
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("ImmoLoanDatePayment") . '</td>';
	print '<td>' . $langs->trans("ImmoLoanPaymentType") . '</td>';
	print '<td>' . $langs->trans("Label") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoLoanPaymentAmount") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoLoanPrincipal") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoLoanInterest") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoLoanInsurance") . '</td>';
	print '<td></td>';
	print '</tr>';
	print '<tr class="oddeven">';
	print '<td>' . $form->selectDate($defaultdate, 'date_payment', 0, 0, 1, '', 1, 0) . '</td>';
	print '<td>' . $form->selectarray('payment_type', $paymenttypes, ($paylineobj !== null ? 1 : 6), 0, 0, 0, '', 1) . '</td>';
	print '<td><input type="text" name="label" class="minwidth200" value="' . dol_escape_htmltag(GETPOST('label', 'restricthtml')) . '"></td>';
	$suggestamount = ($paylineobj !== null ? (float) $paylineobj->principal + (float) $paylineobj->interest + (float) $paylineobj->insurance : '');
	print '<td class="right"><input type="text" name="amount" class="width75 right" value="' . price2num($suggestamount) . '"></td>';
	print '<td class="right"><input type="text" name="principal" class="width50 right" value="' . ($paylineobj !== null ? price2num($paylineobj->principal) : '') . '"></td>';
	print '<td class="right"><input type="text" name="interest" class="width50 right" value="' . ($paylineobj !== null ? price2num($paylineobj->interest) : '') . '"></td>';
	print '<td class="right"><input type="text" name="insurance" class="width50 right" value="' . ($paylineobj !== null ? price2num($paylineobj->insurance) : '') . '"></td>';
	print '<td class="right"><input type="submit" class="button small" value="' . $langs->trans("Save") . '">';
	print ' <a class="butAction" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">' . $langs->trans("Cancel") . '</a></td>';
	print '</tr>';
	print '</table>';
	print '</div>';
	print '</form>';
}

// The payments table: the effective payments of the loan, the
// paid totals reading what the lessor really paid. The stored
// amounts are data: a row edits in place the way a schedule line
// does, nothing recomputes.
$totpaid = 0.0;
foreach ($payments as $payment) {
	$totpaid += (float) $payment->amount;
}

print load_fiche_titre($langs->trans("ImmoLoanPayments"), '', '');

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("ImmoLoanDatePayment") . '</td>';
print '<td>' . $langs->trans("ImmoLoanPaymentType") . '</td>';
print '<td>' . $langs->trans("Label") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanPeriod") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanPaymentAmount") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanPrincipal") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanInterest") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanInsurance") . '</td>';
print '<td></td>';
print '</tr>';

if (count($payments) == 0) {
	print '<tr><td colspan="9"><span class="opacitymedium">' . $langs->trans("NoRecordFound") . '</span></td></tr>';
}

foreach ($payments as $payment) {
	$paymentperiod = '';
	if (!empty($payment->fk_schedule) && isset($lineperiods[(int) $payment->fk_schedule])) {
		$paymentperiod = $lineperiods[(int) $payment->fk_schedule];
	}
	print '<tr class="oddeven">';
	if ($action == 'editpayment' && $paymentid == $payment->id) {
		// The correction of a stored payment, in place the way
		// the schedule lines edit.
		print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="updatepayment">';
		print '<input type="hidden" name="paymentid" value="' . $payment->id . '">';
		print '<td>' . $form->selectDate($payment->date_payment, 'date_payment', 0, 0, 1, '', 1, 0) . '</td>';
		$paymenttypes = array();
		for ($typeindex = 1; $typeindex <= 6; $typeindex++) {
			$paymenttypes[$typeindex] = $langs->trans("ImmoLoanPaymentType" . $typeindex);
		}
		print '<td>' . $form->selectarray('payment_type', $paymenttypes, (int) $payment->payment_type, 0, 0, 0, '', 1) . '</td>';
		print '<td><input type="text" name="label" class="minwidth200" value="' . dol_escape_htmltag($payment->label) . '"></td>';
		print '<td class="right">' . $paymentperiod . '</td>';
		print '<td class="right"><input type="text" name="amount" class="width75 right" value="' . price2num($payment->amount) . '"></td>';
		print '<td class="right"><input type="text" name="principal" class="width50 right" value="' . price2num($payment->principal) . '"></td>';
		print '<td class="right"><input type="text" name="interest" class="width50 right" value="' . price2num($payment->interest) . '"></td>';
		print '<td class="right"><input type="text" name="insurance" class="width50 right" value="' . price2num($payment->insurance) . '"></td>';
		print '<td class="right"><input type="submit" class="button small" value="' . $langs->trans("Save") . '">';
		print ' <a class="butAction" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">' . $langs->trans("Cancel") . '</a></td>';
		print '</form>';
	} else {
		print '<td>' . dol_print_date($payment->date_payment, 'day') . '</td>';
		print '<td>' . $langs->trans("ImmoLoanPaymentType" . (int) $payment->payment_type) . '</td>';
		print '<td>' . dol_escape_htmltag($payment->label) . '</td>';
		print '<td class="right">' . $paymentperiod . '</td>';
		print '<td class="right">' . price($payment->amount) . '</td>';
		print '<td class="right">' . price($payment->principal) . '</td>';
		print '<td class="right">' . price($payment->interest) . '</td>';
		print '<td class="right">' . price($payment->insurance) . '</td>';
		print '<td class="right">';
		if ($permissiontoadd) {
			print '<a class="editfielda" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;paymentid=' . $payment->id . '&amp;action=editpayment&amp;token=' . newToken() . '">' . img_edit() . '</a> ';
			print '<a href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;paymentid=' . $payment->id . '&amp;action=deletepayment&amp;token=' . newToken() . '">' . img_delete() . '</a>';
		}
		print '</td>';
	}
	print '</tr>';
}

print '<tr class="liste_total">';
print '<td colspan="4" class="right">' . $langs->trans("Total") . '</td>';
print '<td class="right">' . price($totpaid) . '</td>';
print '<td colspan="4"></td>';
print '</tr>';

print '</table>';
print '</div>';

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
