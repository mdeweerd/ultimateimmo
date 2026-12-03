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
 * \file        copro/immocoprolot_list.php
 * \ingroup     ultimateimmo
 * \brief       List of the lots of the coproprietes of the fiscal lot
 *              (SPECIFICATION.md, Fiscalite section)
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immocoprolot.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Security check
$permissiontoread = $user->rights->ultimateimmo->copro->read;
if (empty($permissiontoread)) {
	accessforbidden();
}


/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImmoCoproLotList");
llxHeader('', $title);

print load_fiche_titre($title);

$object = new ImmoCoproLot($db);
$lots = $object->fetchAll('ASC', 't.ref');
if (!is_array($lots)) {
	setEventMessages($object->error, $object->errors, 'errors');
	$lots = array();
}

$newcardbutton = '';
if ($user->rights->ultimateimmo->copro->write) {
	$newcardbutton = dolGetButtonTitle($langs->trans('MenuNewImmoCoproLot'), '', 'fa fa-plus-circle', dol_buildpath('/ultimateimmo/copro/immocoprolot_card.php', 1) . '?action=create', '', $user->rights->ultimateimmo->copro->write);
}

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("Ref") . '</td>';
print '<td>' . $langs->trans("Label") . '</td>';
print '<td>' . $langs->trans("ImmoProperty") . '</td>';
print '<td>' . $langs->trans("ImmoOwner") . '</td>';
print '<td class="right">' . $langs->trans("ImmoCoproLotTantiemes") . '</td>';
print '<td class="center">' . $langs->trans("Status") . '</td>';
print '<td></td>';
print '</tr>';

if (count($lots) == 0) {
	print '<tr><td colspan="7"><span class="opacitymedium">' . $langs->trans("NoRecordFound") . '</span></td></tr>';
}

foreach ($lots as $lot) {
	print '<tr class="oddeven">';
	print '<td>' . $lot->getNomUrl(1) . '</td>';
	print '<td>' . dol_escape_htmltag($lot->label) . '</td>';
	print '<td>' . (empty($lot->fk_property) ? '' : (int) $lot->fk_property) . '</td>';
	print '<td>' . (empty($lot->fk_owner) ? '' : (int) $lot->fk_owner) . '</td>';
	print '<td class="right">' . (int) $lot->tantiemes . '</td>';
	print '<td class="center">' . ($lot->status > 0 ? $langs->trans("Enabled") : $langs->trans("Disabled")) . '</td>';
	print '<td class="right">';
	if ($user->rights->ultimateimmo->copro->write) {
		print '<a class="editfielda" href="immocoprolot_card.php?id=' . $lot->id . '&amp;action=edit&amp;token=' . newToken() . '">' . img_edit() . '</a>';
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
