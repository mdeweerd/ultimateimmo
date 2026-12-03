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
 * \file        amort/immoproperty_amort_list.php
 * \ingroup     ultimateimmo
 * \brief       List of the amortissement registers of the fiscal
 *              lot (SPECIFICATION.md, Fiscalite section)
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immoproperty_amort.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Security check
$permissiontoread = $user->rights->ultimateimmo->amort->read;
if (empty($permissiontoread)) {
	accessforbidden();
}


/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImmoPropertyAmortList");
llxHeader('', $title);

print load_fiche_titre($title);

$object = new ImmoPropertyAmort($db);
$registers = $object->fetchAll('ASC', 't.ref');
if (!is_array($registers)) {
	setEventMessages($object->error, $object->errors, 'errors');
	$registers = array();
}

$newcardbutton = '';
if ($user->rights->ultimateimmo->amort->write) {
	$newcardbutton = dolGetButtonTitle($langs->trans('MenuNewImmoPropertyAmort'), '', 'fa fa-plus-circle', dol_buildpath('/ultimateimmo/amort/immoproperty_amort_card.php', 1) . '?action=create', '', $user->rights->ultimateimmo->amort->write);
}

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("Ref") . '</td>';
print '<td>' . $langs->trans("Label") . '</td>';
print '<td>' . $langs->trans("ImmoProperty") . '</td>';
print '<td class="right">' . $langs->trans("ImmoPropertyAmortPrice") . '</td>';
print '<td class="right">' . $langs->trans("ImmoPropertyAmortLandShare") . '</td>';
print '<td class="right">' . $langs->trans("ImmoPropertyAmortDurationYears") . '</td>';
print '<td>' . $langs->trans("ImmoPropertyAmortDateStart") . '</td>';
print '<td class="right">' . $langs->trans("ImmoPropertyAmortIntegratedAmount") . '</td>';
print '<td class="center">' . $langs->trans("ImmoPropertyAmortDoubleCountGuard") . '</td>';
print '<td class="right">' . $langs->trans("ImmoPropertyAmortTableLines") . '</td>';
print '<td class="center">' . $langs->trans("Status") . '</td>';
print '<td></td>';
print '</tr>';

if (count($registers) == 0) {
	print '<tr><td colspan="12"><span class="opacitymedium">' . $langs->trans("NoRecordFound") . '</span></td></tr>';
}

foreach ($registers as $register) {
	print '<tr class="oddeven">';
	print '<td>' . $register->getNomUrl(1) . '</td>';
	print '<td>' . dol_escape_htmltag($register->label) . '</td>';
	print '<td>' . (empty($register->fk_property) ? '' : (int) $register->fk_property) . '</td>';
	print '<td class="right">' . price($register->price_acquisition) . '</td>';
	print '<td class="right">' . price($register->land_share) . '</td>';
	print '<td class="right">' . (int) $register->duration_years . '</td>';
	print '<td>' . dol_print_date($register->date_start, 'day') . '</td>';
	print '<td class="right">' . price($register->integrated_amount) . '</td>';
	print '<td class="center">' . ($register->double_count_guard ? $langs->trans("Yes") : $langs->trans("No")) . '</td>';
	print '<td class="right">' . (int) $register->countTableLines() . '</td>';
	print '<td class="center">' . ($register->status > 0 ? $langs->trans("Enabled") : $langs->trans("Disabled")) . '</td>';
	print '<td class="right">';
	if ($user->rights->ultimateimmo->amort->write) {
		print '<a class="editfielda" href="immoproperty_amort_card.php?id=' . $register->id . '&amp;action=edit&amp;token=' . newToken() . '">' . img_edit() . '</a>';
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
