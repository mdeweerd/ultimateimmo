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
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file        property/syndiccall.php
 * \ingroup     ultimateimmo
 * \brief       Syndic calls of funds of one property, the tab of the
 *              property record (SPECIFICATION.md, Fiscalite section):
 *              the same list as copro/immosyndiccall_list.php, scoped
 *              to the record, the page of every property stays one
 *              click away.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
dol_include_once('/ultimateimmo/lib/immoproperty.lib.php');
dol_include_once('/ultimateimmo/class/immoproperty.class.php');
dol_include_once('/ultimateimmo/class/immosyndiccall.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Parameters
$id = GETPOSTINT('id');

// Security check
$permissiontoread = $user->rights->ultimateimmo->copro->read;
if (empty($permissiontoread)) {
	accessforbidden();
}

/*
 * View
 */

$form = new Form($db);

$object = new ImmoProperty($db);
$result = $object->fetch($id);
if ($id > 0 && $result < 0) {
	setEventMessages($object->error, $object->errors, 'errors');
}

$title = $langs->trans("MenuImmoSyndicCall");
llxHeader('', $title);

if ($id <= 0 || $result <= 0) {
	// No property in the request: the page stays renderable, the
	// smoke run and the menu entry read it the same way.
	setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'warnings');
	print load_fiche_titre($title);
	llxFooter();
	$db->close();
	return;
}

// Configuration header
$head = immopropertyPrepareHead($object);

print dol_get_fiche_head($head, 'syndiccall', $langs->trans("Property"), -1, 'company');

// Subheader
$linkback = '<a href="' . dol_buildpath('/ultimateimmo/property/immoproperty_list.php', 1) . '?restore_lastsearch_values=1">' . $langs->trans("BackToList") . '</a>';
dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', '');

print '<div class="fichecenter">';
print '<div class="underbanner clearboth"></div>';

// The syndic calls of funds of this property only.
$call = new ImmoSyndicCall($db);
$calls = $call->fetchAll('DESC', 't.date_call', 0, 0, array('t.fk_property' => (int) $object->id));
if (!is_array($calls)) {
	setEventMessages($call->error, $call->errors, 'errors');
	$calls = array();
}

$newcardbutton = '';
if ($user->rights->ultimateimmo->copro->write) {
	$newcardbutton .= dolGetButtonTitle($langs->trans('MenuNewImmoSyndicCall'), '', 'fa fa-plus-circle', dol_buildpath('/ultimateimmo/copro/immosyndiccall_card.php', 1) . '?action=create&fk_property=' . ((int) $object->id), '', $user->rights->ultimateimmo->copro->write);
}
$newcardbutton .= dolGetButtonTitle($langs->trans('ImmoSyndicCallEveryProperty'), '', 'fa fa-list', dol_buildpath('/ultimateimmo/copro/immosyndiccall_list.php', 1), '', 1);

print load_fiche_titre($langs->trans("ImmoSyndicCallList"), $newcardbutton, '');

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("Ref") . '</td>';
print '<td>' . $langs->trans("Label") . '</td>';
print '<td>' . $langs->trans("ThirdParty") . '</td>';
print '<td>' . $langs->trans("ImmoSyndicCallDate") . '</td>';
print '<td class="right">' . $langs->trans("ImmoSyndicCallLines") . '</td>';
print '<td class="right">' . $langs->trans("ImmoSyndicCallLinesTotal") . '</td>';
print '<td class="right">' . $langs->trans("ImmoSyndicCallAmountInvoiced") . '</td>';
print '<td class="center">' . $langs->trans("Status") . '</td>';
print '<td></td>';
print '</tr>';

if (count($calls) == 0) {
	print '<tr><td colspan="9"><span class="opacitymedium">' . $langs->trans("NoRecordFound") . '</span></td></tr>';
}

$thirdparty = new Societe($db);
foreach ($calls as $callrecord) {
	// The syndic reads as its thirdparty link when the fetch of
	// the stored thirdparty succeeds.
	$soclink = '';
	if (!empty($callrecord->fk_soc) && (int) $thirdparty->fetch($callrecord->fk_soc) > 0) {
		$soclink = $thirdparty->getNomUrl(1);
	}
	print '<tr class="oddeven">';
	print '<td>' . $callrecord->getNomUrl(1) . '</td>';
	print '<td>' . dol_escape_htmltag($callrecord->label) . '</td>';
	print '<td>' . $soclink . '</td>';
	print '<td>' . dol_print_date($callrecord->date_call, 'day') . '</td>';
	print '<td class="right">' . (int) $callrecord->countLines() . '</td>';
	print '<td class="right">' . price($callrecord->getLinesTotal()) . '</td>';
	print '<td class="right">' . price($callrecord->amount_invoiced) . '</td>';
	print '<td class="center">' . ($callrecord->status > 0 ? $langs->trans("Enabled") : $langs->trans("Disabled")) . '</td>';
	print '<td class="right">';
	if ($user->rights->ultimateimmo->copro->write) {
		print '<a class="editfielda" href="' . dol_buildpath('/ultimateimmo/copro/immosyndiccall_card.php', 1) . '?id=' . ((int) $callrecord->id) . '&amp;action=edit&amp;token=' . newToken() . '">' . img_edit() . '</a>';
	}
	print '</td>';
	print '</tr>';
}

print '</table>';
print '</div>';

print '</div>';

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
