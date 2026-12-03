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
 * \file        meuble/immo_meuble_statement_list.php
 * \ingroup     ultimateimmo
 * \brief       List of the annual platform statements of the
 *              short-term furnished rentals of the fiscal lot
 *              (SPECIFICATION.md, Fiscalite section)
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immomeuble_statement.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Security check
$permissiontoread = $user->rights->ultimateimmo->meuble->read;
if (empty($permissiontoread)) {
	accessforbidden();
}


/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImmoMeubleStatementList");
llxHeader('', $title);

print load_fiche_titre($title);

$object = new ImmoMeubleStatement($db);
$statements = $object->fetchAll('ASC', 't.ref');
if (!is_array($statements)) {
	setEventMessages($object->error, $object->errors, 'errors');
	$statements = array();
}

$newcardbutton = '';
if ($user->rights->ultimateimmo->meuble->write) {
	$newcardbutton = dolGetButtonTitle($langs->trans('MenuNewImmoMeubleStatement'), '', 'fa fa-plus-circle', dol_buildpath('/ultimateimmo/meuble/immo_meuble_statement_card.php', 1) . '?action=create', '', $user->rights->ultimateimmo->meuble->write);
}

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("Ref") . '</td>';
print '<td>' . $langs->trans("Label") . '</td>';
print '<td>' . $langs->trans("ImmoRent") . '</td>';
print '<td>' . $langs->trans("ImmoMeublePlatform") . '</td>';
print '<td class="right">' . $langs->trans("ImmoMeubleStatementYear") . '</td>';
print '<td class="right">' . $langs->trans("ImmoMeubleStatementCollected") . '</td>';
print '<td class="right">' . $langs->trans("ImmoMeubleStatementTaxeSejour") . '</td>';
print '<td class="center">' . $langs->trans("Status") . '</td>';
print '<td></td>';
print '</tr>';

if (count($statements) == 0) {
	print '<tr><td colspan="9"><span class="opacitymedium">' . $langs->trans("NoRecordFound") . '</span></td></tr>';
}

foreach ($statements as $statement) {
	print '<tr class="oddeven">';
	print '<td>' . $statement->getNomUrl(1) . '</td>';
	print '<td>' . dol_escape_htmltag($statement->label) . '</td>';
	print '<td>' . (empty($statement->fk_rent) ? '' : (int) $statement->fk_rent) . '</td>';
	print '<td>' . dol_escape_htmltag($statement->platform) . '</td>';
	print '<td class="right">' . (int) $statement->statement_year . '</td>';
	print '<td class="right">' . price($statement->amount_collected) . '</td>';
	print '<td class="right">' . price($statement->amount_taxe_sejour) . '</td>';
	print '<td class="center">' . ($statement->status > 0 ? $langs->trans("Enabled") : $langs->trans("Disabled")) . '</td>';
	print '<td class="right">';
	if ($user->rights->ultimateimmo->meuble->write) {
		print '<a class="editfielda" href="immo_meuble_statement_card.php?id=' . $statement->id . '&amp;action=edit&amp;token=' . newToken() . '">' . img_edit() . '</a>';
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
