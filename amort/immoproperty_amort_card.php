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
 * \file        amort/immoproperty_amort_card.php
 * \ingroup     ultimateimmo
 * \brief       Page to create/edit/view an amortissement register
 *              of the fiscal lot (SPECIFICATION.md, Fiscalite
 *              section): the parameters of the depreciation, and
 *              the stored table generated once from them, then data
 *              the reports read.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immoproperty_amort.class.php');
dol_include_once('/ultimateimmo/lib/ultimateimmo_immoproperty_amort.lib.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo", "other"));

// Get parameters
$id = GETPOSTINT('id');
$ref = GETPOST('ref', 'alpha');
$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');
$cancel = GETPOST('cancel', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');
$backtopageforcancel = GETPOST('backtopageforcancel', 'alpha');

// Initialize technical objects
$object = new ImmoPropertyAmort($db);
$hookmanager->initHooks(array('immopropertyamortcard', 'globalcard'));

if (empty($action) && empty($id) && empty($ref)) {
	$action = 'view';
}

// Load object
include DOL_DOCUMENT_ROOT . '/core/actions_fetchobject.inc.php'; // Must be include, not include_once.

$permissiontoread = $user->rights->ultimateimmo->amort->read;
$permissiontoadd = $user->rights->ultimateimmo->amort->write;
$permissiontodelete = $user->rights->ultimateimmo->amort->delete;
if (empty($permissiontoread)) {
	accessforbidden();
}


/*
 * Actions
 */

$parameters = array();
$reshook = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($reshook)) {
	$error = 0;

	$backurlforlist = dol_buildpath('/ultimateimmo/amort/immoproperty_amort_list.php', 1);

	if (empty($backtopage) || ($cancel && empty($id))) {
		if (empty($backtopage) || ($cancel && strpos($backtopage, '__ID__'))) {
			if (empty($id) && (($action != 'add' && $action != 'create') || $cancel)) {
				$backtopage = $backurlforlist;
			} else {
				$backtopage = dol_buildpath('/ultimateimmo/amort/immoproperty_amort_card.php', 1) . '?id=' . ($id > 0 ? $id : '__ID__');
			}
		}
	}
	$triggermodname = 'ULTIMATEIMMO_IMMOPROPERTYAMORT_MODIFY';

	if ($action == 'add') {
		$backtopage = $_SERVER["PHP_SELF"] . '?id=__ID__';
	}

	// The table is stored, never recomputed: the generation is an
	// explicit action of the user, it wipes the lines and writes them
	// again from the current parameters of the register.
	if ($action == 'generate' && $permissiontoadd) {
		$result = $object->generateTable($user);
		if ($result > 0) {
			setEventMessages($langs->trans("ImmoPropertyAmortTableGenerated", $result), null, 'mesgs');
		} else {
			setEventMessages($object->error, $object->errors, 'errors');
		}
		$action = 'view';
	}

	// Actions cancel, add, update, confirm_delete...
	include DOL_DOCUMENT_ROOT . '/core/actions_addupdatedelete.inc.php';
}


/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImmoPropertyAmort");
if ($action == 'create') {
	$title = $langs->trans("MenuNewImmoPropertyAmort");
}
$help_url = '';
llxHeader('', $title, $help_url);

// Part to create
if ($action == 'create') {
	print load_fiche_titre($langs->transnoentitiesnoconv("MenuNewImmoPropertyAmort"));

	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="add">';
	print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';

	print dol_get_fiche_head(array(), '');

	print '<table class="border centpercent tableforfieldcreate">' . "\n";

	// Common attributes
	include DOL_DOCUMENT_ROOT . '/core/tpl/commonfields_add.tpl.php';

	print '</table>' . "\n";

	print dol_get_fiche_end();

	print $form->buttonsSaveCancel("Create");

	print '</form>';
}

// Part to edit
if ($action == 'edit' && $object->id > 0) {
	print load_fiche_titre($langs->transnoentitiesnoconv("ImmoPropertyAmort"), '', 'object_' . $object->picto);

	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="update">';
	print '<input type="hidden" name="id" value="' . $object->id . '">';
	if ($backtopage) {
		print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
	}
	if ($backtopageforcancel) {
		print '<input type="hidden" name="backtopageforcancel" value="' . $backtopageforcancel . '">';
	}

	print dol_get_fiche_head();

	print '<table class="border centpercent tableforfieldedit">' . "\n";

	// Common attributes
	include DOL_DOCUMENT_ROOT . '/core/tpl/commonfields_edit.tpl.php';

	print '</table>' . "\n";

	print dol_get_fiche_end();

	print $form->buttonsSaveCancel();

	print '</form>';
}

// Part to show
if ($action != 'create' && $action != 'edit' && $object->id > 0) {
	$head = immopropertyamortPrepareHead($object);
	print dol_get_fiche_head($head, 'card', $langs->trans("ImmoPropertyAmort"), -1, $object->picto);

	// Object card
	$linkback = '<a href="' . dol_buildpath('/ultimateimmo/amort/immoproperty_amort_list.php', 1) . '">' . $langs->trans("BackToList") . '</a>';

	$morehtmlref = '<div class="refidno">';
	$morehtmlref .= '</div>';

	dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', $morehtmlref);

	print '<div class="fichecenter">';
	print '<div class="fichehalfleft">';
	print '<div class="underbanner clearboth"></div>';
	print '<table class="border centpercent tableforfield">' . "\n";

	// Common attributes
	include DOL_DOCUMENT_ROOT . '/core/tpl/commonfields_view.tpl.php';

	print '</table>';
	print '</div>';
	print '</div>';

	print '<div class="clearboth"></div>';

	// The stored table: the count and the yearly deduction are the
	// figures the fiscal pages read from the lines as data.
	$nblines = $object->countTableLines();
	print '<div class="underbanner clearboth"></div>';
	print '<table class="border centpercent">';
	print '<tr class="liste_titre"><td class="titlefield">' . $langs->trans("ImmoPropertyAmortTable") . '</td><td>' . $langs->trans("Value") . '</td></tr>';
	print '<tr><td>' . $langs->trans("ImmoPropertyAmortTableLines") . '</td><td>' . (int) $nblines . '</td></tr>';
	$year = (int) dol_print_date(dol_now(), '%Y');
	print '<tr><td>' . $langs->trans("ImmoPropertyAmortYearlyDeductionTotal", $year) . '</td><td>' . price($object->getYearlyDeductionTotal($year)) . '</td></tr>';
	print '</table>';

	print dol_get_fiche_end();

	// Buttons
	print '<div class="tabsAction">';
	if ($permissiontoadd) {
		print '<a class="butAction" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;action=edit&amp;token=' . newToken() . '">' . $langs->trans("Modify") . '</a>';
		// The generation is a POST on purpose: it rewrites the stored
		// lines of the register, a hardened user must confirm it
		// through the CSRF token of the form.
		print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '" style="display: inline-block">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="generate">';
		print '<input type="submit" class="butAction" name="generate" value="' . $langs->trans("ImmoPropertyAmortGenerateTable") . '">';
		print '</form>';
	}
	if ($permissiontodelete) {
		print '<a class="butActionDelete" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;action=delete&amp;token=' . newToken() . '">' . $langs->trans("Delete") . '</a>';
	}
	print '</div>';
}

// End of page
llxFooter();
$db->close();
