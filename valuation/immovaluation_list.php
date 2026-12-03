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
 * \file        valuation/immovaluation_list.php
 * \ingroup     ultimateimmo
 * \brief       List of the dated valuation records of the fiscal lot
 *              (SPECIFICATION.md, IFI and valuation section): the
 *              value history of the properties, the target of the
 *              menu entry of the module.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immovaluation.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Security check
$permissiontoread = $user->rights->ultimateimmo->valuation->read;
if (empty($permissiontoread)) {
	accessforbidden();
}


/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImmoValuationList");
llxHeader('', $title);

print load_fiche_titre($title);

$object = new ImmoValuation($db);
$valuations = $object->fetchAll('DESC', 't.valuation_date');
if (!is_array($valuations)) {
	setEventMessages($object->error, $object->errors, 'errors');
	$valuations = array();
}

$newcardbutton = '';
if ($user->rights->ultimateimmo->valuation->write) {
	$newcardbutton = dolGetButtonTitle($langs->trans('MenuNewImmoValuation'), '', 'fa fa-plus-circle', dol_buildpath('/ultimateimmo/valuation/immovaluation_card.php', 1) . '?action=create', '', $user->rights->ultimateimmo->valuation->write);
}

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("Ref") . '</td>';
print '<td>' . $langs->trans("Label") . '</td>';
print '<td>' . $langs->trans("ImmoProperty") . '</td>';
print '<td class="center">' . $langs->trans("ImmoValuationDate") . '</td>';
print '<td class="right">' . $langs->trans("ImmoValuationValue") . '</td>';
print '<td class="center">' . $langs->trans("ImmoValuationMethod") . '</td>';
print '<td>' . $langs->trans("ImmoValuationProof") . '</td>';
print '<td class="center">' . $langs->trans("Status") . '</td>';
print '<td></td>';
print '</tr>';

if (count($valuations) == 0) {
	print '<tr><td colspan="9"><span class="opacitymedium">' . $langs->trans("NoRecordFound") . '</span></td></tr>';
}

foreach ($valuations as $valuation) {
	print '<tr class="oddeven">';
	print '<td>' . $valuation->getNomUrl(1) . '</td>';
	print '<td>' . dol_escape_htmltag($valuation->label) . '</td>';
	print '<td>' . (empty($valuation->fk_property) ? '' : (int) $valuation->fk_property) . '</td>';
	print '<td class="center">' . dol_print_date($valuation->valuation_date, 'day') . '</td>';
	print '<td class="right">' . price($valuation->value) . '</td>';
	$methodlabel = (string) $valuation->method;
	if (!empty($valuation->method) && !empty($object->fields['method']['arrayofkeyval'][$valuation->method])) {
		$methodlabel = $langs->trans($object->fields['method']['arrayofkeyval'][$valuation->method]);
	}
	print '<td class="center">' . dol_escape_htmltag($methodlabel) . '</td>';
	print '<td>' . dol_escape_htmltag($valuation->proof) . '</td>';
	print '<td class="center">' . ($valuation->status > 0 ? $langs->trans("Enabled") : $langs->trans("Disabled")) . '</td>';
	print '<td class="right">';
	if ($user->rights->ultimateimmo->valuation->write) {
		print '<a class="editfielda" href="immovaluation_card.php?id=' . $valuation->id . '&amp;action=edit&amp;token=' . newToken() . '">' . img_edit() . '</a> ';
	}
	if ($valuation->fk_property > 0) {
		print '<a href="' . dol_buildpath('/ultimateimmo/valuation/immovaluation_graph.php', 1) . '?id=' . $valuation->fk_property . '">' . img_picto($langs->trans("ImmoValueGraph"), 'chart') . '</a>';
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
