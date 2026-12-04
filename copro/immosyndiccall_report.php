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
 * \file        copro/immosyndiccall_report.php
 * \ingroup     ultimateimmo
 * \brief       Error report of the syndic calls of funds of the fiscal lot
 *              (SPECIFICATION.md, Fiscalite section). Without id: the
 *              list of the calls with their error count. With id: the
 *              printable report of one call, the two classifications of
 *              each line, the error list of the classification engine
 *              and the reconciliation of the stored total against the
 *              total invoiced by the syndic.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immosyndiccall.class.php');
dol_include_once('/ultimateimmo/class/immosyndiccall_line.class.php');
dol_include_once('/ultimateimmo/class/immosyndicclassification.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Get parameters
$id = GETPOSTINT('id');

// Security check
$permissiontoread = $user->rights->ultimateimmo->copro->read;
if (empty($permissiontoread)) {
	accessforbidden();
}

$title = $langs->trans("ImmoSyndicCallErrorReport");
llxHeader('', $title);

print load_fiche_titre($title);

if ($id > 0) {
	// The printable error report of one call of funds.
	$object = new ImmoSyndicCall($db);
	$result = $object->fetch($id);
	if ($result <= 0) {
		setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
		$id = 0;
	}
}

if ($id > 0) {
	$lineobj = new ImmoSyndicCall_Line($db);
	$lines = $lineobj->fetchAllFromCall($object->id);

	// The stored line data feeds the classification engine, the
	// engine reports the errors of the call, the reconciliation
	// compares the stored total against the invoiced total.
	$engineLines = array();
	foreach ($lines as $line) {
		$engineLines[] = array(
			'label' => (string) $line->label,
			'amount' => (float) $line->amount,
			'syndic_class' => (string) $line->syndic_class,
			'module_class' => (string) $line->module_class,
			'validated' => !empty($line->validated)
		);
	}
	$errors = ImmoSyndicClassification::errors($engineLines, (float) $object->amount_invoiced);

	print '<table class="border centpercent tableforfield">';
	print '<tr><td class="titlefield">' . $langs->trans("Ref") . '</td><td>' . dol_escape_htmltag($object->ref) . '</td></tr>';
	print '<tr><td>' . $langs->trans("Label") . '</td><td>' . dol_escape_htmltag($object->label) . '</td></tr>';
	print '<tr><td>' . $langs->trans("ImmoSyndicCallDate") . '</td><td>' . dol_print_date($object->date_call, 'day') . '</td></tr>';
	print '<tr><td>' . $langs->trans("ImmoSyndicCallStoredTotal") . '</td><td>' . price($object->getLinesTotal()) . '</td></tr>';
	print '<tr><td>' . $langs->trans("ImmoSyndicCallInvoiced") . '</td><td>' . price($object->amount_invoiced) . '</td></tr>';
	print '</table>';

	print '<div class="underbanner clearboth"></div>';
	print load_fiche_titre($langs->transnoentitiesnoconv("ImmoSyndicCallLines"), '', '');
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td class="titlefield">' . $langs->trans("Label") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoSyndicCallLineAmount") . '</td>';
	print '<td>' . $langs->trans("ImmoSyndicCallSyndicClass") . '</td>';
	print '<td>' . $langs->trans("ImmoSyndicCallModuleClass") . '</td>';
	print '<td>' . $langs->trans("ImmoSyndicCallAiProposal") . '</td>';
	print '<td class="center">' . $langs->trans("ImmoSyndicCallLineValidated") . '</td>';
	print '</tr>';

	if (count($lines) == 0) {
		print '<tr><td colspan="6"><span class="opacitymedium">' . $langs->trans("NoRecordFound") . '</span></td></tr>';
	}

	foreach ($lines as $line) {
		print '<tr class="oddeven">';
		print '<td>' . dol_escape_htmltag($line->label) . '</td>';
		print '<td class="right">' . price($line->amount) . '</td>';
		print '<td>' . dol_escape_htmltag($line->syndic_class) . '</td>';
		print '<td>' . ($line->module_class === ImmoSyndicClassification::CLASS_LOCATAIRE ? $langs->trans("ImmoSyndicCallClassLocataire") : $langs->trans("ImmoSyndicCallClassBailleur")) . '</td>';
		print '<td>' . dol_escape_htmltag($line->ai_proposal) . '</td>';
		print '<td class="center">' . (!empty($line->validated) ? img_picto($langs->trans("ImmoSyndicCallLineValidated"), 'tick') : '') . '</td>';
		print '</tr>';
	}

	print '</table>';
	print '</div>';

	print '<div class="underbanner clearboth"></div>';
	print load_fiche_titre($langs->transnoentitiesnoconv("ImmoSyndicCallErrors"), '', '');
	if (count($errors) == 0) {
		print '<span class="opacitymedium">' . $langs->trans("ImmoSyndicCallNoErrors") . '</span>';
	} else {
		print '<div class="div-table-responsive">';
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<td class="titlefield">#</td>';
		print '<td>' . $langs->trans("Description") . '</td>';
		print '</tr>';
		foreach ($errors as $i => $err) {
			print '<tr class="oddeven">';
			print '<td>' . ((int) $i + 1) . '</td>';
			print '<td>' . dol_escape_htmltag($err) . '</td>';
			print '</tr>';
		}
		print '</table>';
		print '</div>';
	}

	print '<div class="tabsAction">';
	print '<a class="butAction" href="immosyndiccall_card.php?id=' . $object->id . '">' . $langs->trans("ImmoSyndicCall") . '</a>';
	print '<a class="butAction" href="immosyndiccall_report.php">' . $langs->trans("ImmoSyndicCallList") . '</a>';
	print '</div>';
} else {
	// Without id: one row per call of funds, with the error count of
	// the classification engine and the reconciliation state.
	$object = new ImmoSyndicCall($db);
	$calls = $object->fetchAll('ASC', 't.ref');
	if (!is_array($calls)) {
		setEventMessages($object->error, $object->errors, 'errors');
		$calls = array();
	}

	$lineobj = new ImmoSyndicCall_Line($db);

	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("Ref") . '</td>';
	print '<td>' . $langs->trans("Label") . '</td>';
	print '<td>' . $langs->trans("ImmoSyndicCallDate") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoSyndicCallStoredTotal") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoSyndicCallInvoiced") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoSyndicCallErrors") . '</td>';
	print '<td></td>';
	print '</tr>';

	if (count($calls) == 0) {
		print '<tr><td colspan="6"><span class="opacitymedium">' . $langs->trans("NoRecordFound") . '</span></td></tr>';
	}

	foreach ($calls as $call) {
		$callLines = $lineobj->fetchAllFromCall($call->id);
		$engineLines = array();
		foreach ($callLines as $line) {
			$engineLines[] = array(
				'label' => (string) $line->label,
				'amount' => (float) $line->amount,
				'syndic_class' => (string) $line->syndic_class,
				'module_class' => (string) $line->module_class,
				'validated' => !empty($line->validated)
			);
		}
		$callErrors = ImmoSyndicClassification::errors($engineLines, (float) $call->amount_invoiced);

		print '<tr class="oddeven">';
		print '<td>' . dol_escape_htmltag($call->ref) . '</td>';
		print '<td>' . dol_escape_htmltag($call->label) . '</td>';
		print '<td>' . dol_print_date($call->date_call, 'day') . '</td>';
		print '<td class="right">' . price($call->getLinesTotal()) . '</td>';
		print '<td class="right">' . price($call->amount_invoiced) . '</td>';
		print '<td class="right">' . count($callErrors) . '</td>';
		print '<td class="right"><a class="editfielda" href="immosyndiccall_report.php?id=' . $call->id . '">' . img_view() . '</a></td>';
		print '</tr>';
	}

	print '</table>';
	print '</div>';
}

// End of page
llxFooter();
