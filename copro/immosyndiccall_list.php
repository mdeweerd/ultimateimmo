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
 * \file        copro/immosyndiccall_list.php
 * \ingroup     ultimateimmo
 * \brief       List of the syndic calls of funds of the copropriete
 *              of the fiscal lot (SPECIFICATION.md, Fiscalite section)
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
dol_include_once('/ultimateimmo/class/immosyndiccall.class.php');
dol_include_once('/ultimateimmo/class/immoproperty.class.php');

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

$title = $langs->trans("ImmoSyndicCallList");
llxHeader('', $title);

print load_fiche_titre($title);

$object = new ImmoSyndicCall($db);
$calls = $object->fetchAll('ASC', 't.ref');
if (!is_array($calls)) {
	setEventMessages($object->error, $object->errors, 'errors');
	$calls = array();
}

$newcardbutton = '';
if ($user->rights->ultimateimmo->copro->write) {
	$newcardbutton = dolGetButtonTitle($langs->trans('MenuNewImmoSyndicCall'), '', 'fa fa-plus-circle', dol_buildpath('/ultimateimmo/copro/immosyndiccall_card.php', 1) . '?action=create', '', $user->rights->ultimateimmo->copro->write);
}
// The error report of the classification engine reads next to the
// list of every property.
$newcardbutton .= dolGetButtonTitle($langs->trans('MenuImmoSyndicCallReport'), '', 'fa fa-exclamation-triangle', dol_buildpath('/ultimateimmo/copro/immosyndiccall_report.php', 1), '', 1);

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("Ref") . '</td>';
print '<td>' . $langs->trans("Label") . '</td>';
print '<td>' . $langs->trans("ImmoProperty") . '</td>';
print '<td>' . $langs->trans("ThirdParty") . '</td>';
print '<td>' . $langs->trans("ImmoSyndicCallDate") . '</td>';
print '<td class="right">' . $langs->trans("ImmoSyndicCallLines") . '</td>';
print '<td class="right">' . $langs->trans("ImmoSyndicCallLinesTotal") . '</td>';
print '<td class="center">' . $langs->trans("Status") . '</td>';
print '<td></td>';
print '</tr>';

if (count($calls) == 0) {
	print '<tr><td colspan="9"><span class="opacitymedium">' . $langs->trans("NoRecordFound") . '</span></td></tr>';
}

$property = new ImmoProperty($db);
$thirdparty = new Societe($db);
foreach ($calls as $call) {
	// The property of the call reads as its record link, the
	// syndic as its thirdparty link, when their fetch succeeds.
	$propertylink = '';
	if (!empty($call->fk_property) && (int) $property->fetch($call->fk_property) > 0) {
		$propertylink = $property->getNomUrl(1);
	}
	$soclink = '';
	if (!empty($call->fk_soc) && (int) $thirdparty->fetch($call->fk_soc) > 0) {
		$soclink = $thirdparty->getNomUrl(1);
	}
	print '<tr class="oddeven">';
	print '<td>' . $call->getNomUrl(1) . '</td>';
	print '<td>' . dol_escape_htmltag($call->label) . '</td>';
	print '<td>' . $propertylink . '</td>';
	print '<td>' . $soclink . '</td>';
	print '<td>' . dol_print_date($call->date_call, 'day') . '</td>';
	print '<td class="right">' . (int) $call->countLines() . '</td>';
	print '<td class="right">' . price($call->getLinesTotal()) . '</td>';
	print '<td class="center">' . ($call->status > 0 ? $langs->trans("Enabled") : $langs->trans("Disabled")) . '</td>';
	print '<td class="right">';
	if ($user->rights->ultimateimmo->copro->write) {
		print '<a class="editfielda" href="immosyndiccall_card.php?id=' . $call->id . '&amp;action=edit&amp;token=' . newToken() . '">' . img_edit() . '</a>';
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
