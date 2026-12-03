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
 * \file        scpi/immoscpi_list.php
 * \ingroup     ultimateimmo
 * \brief       List of the holdings of SCPI parts of the fiscal lot
 *              (SPECIFICATION.md, Fiscalite section): the parts
 *              register, one line per holding, the target of the menu
 *              entry of the module.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immoscpi.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Security check
$permissiontoread = $user->rights->ultimateimmo->scpi->read;
if (empty($permissiontoread)) {
	accessforbidden();
}


/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImmoScpiList");
llxHeader('', $title);

print load_fiche_titre($title);

$object = new ImmoScpi($db);
$registers = $object->fetchAll('ASC', 't.ref');
if (!is_array($registers)) {
	setEventMessages($object->error, $object->errors, 'errors');
	$registers = array();
}

$newcardbutton = '';
if ($user->rights->ultimateimmo->scpi->write) {
	$newcardbutton = dolGetButtonTitle($langs->trans('MenuNewImmoScpi'), '', 'fa fa-plus-circle', dol_buildpath('/ultimateimmo/scpi/immoscpi_card.php', 1) . '?action=create', '', $user->rights->ultimateimmo->scpi->write);
}

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("Ref") . '</td>';
print '<td>' . $langs->trans("Label") . '</td>';
print '<td>' . $langs->trans("ImmoScpiSociete") . '</td>';
print '<td>' . $langs->trans("ImmoOwner") . '</td>';
print '<td class="right">' . $langs->trans("ImmoScpiQuantity") . '</td>';
print '<td class="right">' . $langs->trans("ImmoScpiPurchasePrice") . '</td>';
print '<td class="center">' . $langs->trans("ImmoScpiDatePurchase") . '</td>';
print '<td class="right">' . $langs->trans("ImmoScpiIfus") . '</td>';
print '<td class="right">' . $langs->trans("ImmoScpiCessions") . '</td>';
print '<td class="center">' . $langs->trans("Status") . '</td>';
print '<td></td>';
print '</tr>';

if (count($registers) == 0) {
	print '<tr><td colspan="11"><span class="opacitymedium">' . $langs->trans("NoRecordFound") . '</span></td></tr>';
}

foreach ($registers as $register) {
	print '<tr class="oddeven">';
	print '<td>' . $register->getNomUrl(1) . '</td>';
	print '<td>' . dol_escape_htmltag($register->label) . '</td>';
	print '<td>' . dol_escape_htmltag($register->societe) . '</td>';
	print '<td>' . (empty($register->fk_owner) ? '' : (int) $register->fk_owner) . '</td>';
	print '<td class="right">' . price($register->quantity) . '</td>';
	print '<td class="right">' . price($register->purchase_price) . '</td>';
	print '<td class="center">' . dol_print_date($register->date_purchase, 'day') . '</td>';
	print '<td class="right">' . (int) $register->countIfus() . '</td>';
	print '<td class="right">' . (int) $register->countCessions() . '</td>';
	print '<td class="center">' . ($register->status > 0 ? $langs->trans("Enabled") : $langs->trans("Disabled")) . '</td>';
	print '<td class="right">';
	if ($user->rights->ultimateimmo->scpi->write) {
		print '<a class="editfielda" href="immoscpi_card.php?id=' . $register->id . '&amp;action=edit&amp;token=' . newToken() . '">' . img_edit() . '</a>';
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
