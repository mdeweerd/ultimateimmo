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
 * \file        loan/immoloan_list.php
 * \ingroup     ultimateimmo
 * \brief       List of the loans of the fiscal lot
 *              (SPECIFICATION.md, Fiscalite section)
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immoloan.class.php');
dol_include_once('/ultimateimmo/class/immoproperty.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Security check
$permissiontoread = $user->rights->ultimateimmo->loan->read;
if (empty($permissiontoread)) {
	accessforbidden();
}


/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImmoLoanList");
llxHeader('', $title);

print load_fiche_titre($title);

$object = new ImmoLoan($db);
$loans = $object->fetchAll('ASC', 't.ref');
if (!is_array($loans)) {
	setEventMessages($object->error, $object->errors, 'errors');
	$loans = array();
}

$newcardbutton = '';
if ($user->rights->ultimateimmo->loan->write) {
	$newcardbutton = dolGetButtonTitle($langs->trans('MenuNewImmoLoan'), '', 'fa fa-plus-circle', dol_buildpath('/ultimateimmo/loan/immoloan_card.php', 1) . '?action=create', '', $user->rights->ultimateimmo->loan->write);
}

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("Ref") . '</td>';
print '<td>' . $langs->trans("Label") . '</td>';
print '<td>' . $langs->trans("ImmoProperty") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanCapital") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanRemainingBalance") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanAnnualRate") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanInsuranceRate") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanDurationMonths") . '</td>';
print '<td>' . $langs->trans("ImmoLoanDateStart") . '</td>';
print '<td class="right">' . $langs->trans("ImmoLoanScheduleLines") . '</td>';
print '<td class="center">' . $langs->trans("Status") . '</td>';
print '<td></td>';
print '</tr>';

if (count($loans) == 0) {
	print '<tr><td colspan="12"><span class="opacitymedium">' . $langs->trans("NoRecordFound") . '</span></td></tr>';
}

foreach ($loans as $loan) {
	print '<tr class="oddeven">';
	print '<td>' . $loan->getNomUrl(1) . '</td>';
	// The label and the property of a row read as the links to
	// their cards, the way the ref of the row already does.
	print '<td><a href="' . dol_buildpath('/ultimateimmo/loan/immoloan_card.php', 1) . '?id=' . (int) $loan->id . '">' . dol_escape_htmltag($loan->label) . '</a></td>';
	$propertyname = '';
	if (!empty($loan->fk_property)) {
		$property = new ImmoProperty($db);
		if ($property->fetch($loan->fk_property) > 0) {
			$propertyname = $property->getNomUrl(1);
		}
	}
	print '<td>' . $propertyname . '</td>';
	print '<td class="right">' . price($loan->capital) . '</td>';
	// The remaining balance of the last stored schedule line, the
	// capital when the loan carries no line yet.
	print '<td class="right">' . price($loan->getRemainingBalance()) . '</td>';
	print '<td class="right">' . price($loan->annual_rate) . ' %</td>';
	print '<td class="right">' . price($loan->insurance_rate) . ' %</td>';
	print '<td class="right">' . (int) $loan->duration_months . '</td>';
	print '<td>' . dol_print_date($loan->date_start, 'day') . '</td>';
	print '<td class="right">' . (int) $loan->countScheduleLines() . '</td>';
	print '<td class="center">' . ($loan->status > 0 ? $langs->trans("Enabled") : $langs->trans("Disabled")) . '</td>';
	print '<td class="right">';
	if ($user->rights->ultimateimmo->loan->write) {
		print '<a class="editfielda" href="immoloan_card.php?id=' . $loan->id . '&amp;action=edit&amp;token=' . newToken() . '">' . img_edit() . '</a>';
	}
	print '</td>';
	print '</tr>';
}

print '</table>';
print '</div>';

print ($newcardbutton ? '<div class="tabsAction">' . $newcardbutton . '</div>' : '');

// End of page
llxFooter();
$db->close();
