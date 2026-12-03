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
 * \file        transfer/immoproperty_transfer_card.php
 * \ingroup     ultimateimmo
 * \brief       Page to create/edit/view a property transfer event
 *              of the fiscal lot (SPECIFICATION.md, Fiscalite
 *              section): the settlement date and the parties of a
 *              sale. The view computes the split of the taxes, the
 *              provisions and the charges of the civil year between
 *              the seller and the buyer at the settlement date,
 *              from the cost lines the module already stores.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immoproperty_transfer.class.php');
dol_include_once('/ultimateimmo/class/immocost.class.php');
dol_include_once('/ultimateimmo/class/immofiscalrepartition.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Get parameters
$id = GETPOSTINT('id');
$ref = GETPOST('ref', 'alpha');
$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');
$cancel = GETPOST('cancel', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');
$backtopageforcancel = GETPOST('backtopageforcancel', 'alpha');

// Initialize technical objects
$object = new ImmoPropertyTransfer($db);
$hookmanager->initHooks(array('immopropertytransfercard', 'globalcard'));

if (empty($action) && empty($id) && empty($ref)) {
	$action = 'view';
}

// Load object
include DOL_DOCUMENT_ROOT . '/core/actions_fetchobject.inc.php'; // Must be include, not include_once.

$permissiontoread = $user->rights->ultimateimmo->transfer->read;
$permissiontoadd = $user->rights->ultimateimmo->transfer->write;
$permissiontodelete = $user->rights->ultimateimmo->transfer->delete;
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

	$backurlforlist = dol_buildpath('/ultimateimmo/transfer/immoproperty_transfer_list.php', 1);

	if (empty($backtopage) || ($cancel && empty($id))) {
		if (empty($backtopage) || ($cancel && strpos($backtopage, '__ID__'))) {
			if (empty($id) && (($action != 'add' && $action != 'create') || $cancel)) {
				$backtopage = $backurlforlist;
			} else {
				$backtopage = dol_buildpath('/ultimateimmo/transfer/immoproperty_transfer_card.php', 1) . '?id=' . ($id > 0 ? $id : '__ID__');
			}
		}
	}
	$triggermodname = 'ULTIMATEIMMO_IMMOPROPERTYTRANSFER_MODIFY';

	if ($action == 'add') {
		$backtopage = $_SERVER["PHP_SELF"] . '?id=__ID__';
	}

	// Actions cancel, add, update, confirm_delete...
	include DOL_DOCUMENT_ROOT . '/core/actions_addupdatedelete.inc.php';
}


/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImmoPropertyTransfer");
if ($action == 'create') {
	$title = $langs->trans("MenuNewImmoPropertyTransfer");
}
$help_url = '';
llxHeader('', $title, $help_url);

// Part to create
if ($action == 'create') {
	print load_fiche_titre($langs->transnoentitiesnoconv("MenuNewImmoPropertyTransfer"));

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
	print load_fiche_titre($langs->transnoentitiesnoconv("ImmoPropertyTransfer"), '', 'object_' . $object->picto);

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
	print dol_get_fiche_head(array(), '', $langs->trans("ImmoPropertyTransfer"), -1, $object->picto);

	// Object card
	$linkback = '<a href="' . dol_buildpath('/ultimateimmo/transfer/immoproperty_transfer_list.php', 1) . '">' . $langs->trans("BackToList") . '</a>';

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

	// The repartition engine splits the taxes, the provisions and
	// the charges of the civil year of the settlement date between
	// the seller and the buyer, from the cost lines the module
	// already stores for the property: the computation is pure, the
	// seller share of a line is rounded to the cent and the buyer
	// share takes what is left, so both shares sum back to the line.
	$costlines = array();
	$splitlines = array();
	$transferdate = '';
	if (!empty($object->date_transfer)) {
		$transferdate = dol_print_date($object->date_transfer, '%Y-%m-%d');
	}
	if ($transferdate !== '' && $object->fk_property > 0) {
		$transferyear = (int) dol_print_date($object->date_transfer, '%Y');
		$costlines = $object->getYearCostLines($transferyear);
		$splitlines = ImmoFiscalRepartition::splitAtTransfer($costlines, $transferdate, $transferyear);
	}

	print '<div class="underbanner clearboth"></div>';
	print load_fiche_titre($langs->transnoentitiesnoconv("ImmoPropertyTransferSplit"), '', '');
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td class="titlefield">' . $langs->trans("Label") . '</td>';
	print '<td class="right">' . $langs->trans("Amount") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoPropertyTransferSellerShare") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoPropertyTransferBuyerShare") . '</td>';
	print '</tr>';

	if (empty($splitlines) || empty($splitlines['lines'])) {
		print '<tr><td colspan="4"><span class="opacitymedium">' . $langs->trans("ImmoPropertyTransferNoSplit") . '</span></td></tr>';
	} else {
		foreach ($splitlines['lines'] as $i => $shares) {
			$linelabel = isset($costlines[$i]['label']) ? $costlines[$i]['label'] : '';
			$lineamount = isset($costlines[$i]['amount']) ? $costlines[$i]['amount'] : 0.0;
			print '<tr class="oddeven">';
			print '<td>' . dol_escape_htmltag($linelabel) . '</td>';
			print '<td class="right">' . price($lineamount) . '</td>';
			print '<td class="right">' . price($shares['seller']) . '</td>';
			print '<td class="right">' . price($shares['buyer']) . '</td>';
			print '</tr>';
		}
		print '<tr class="liste_total">';
		print '<td class="right">' . $langs->trans("Total") . '</td>';
		print '<td></td>';
		print '<td class="right">' . price($splitlines['seller']) . '</td>';
		print '<td class="right">' . price($splitlines['buyer']) . '</td>';
		print '</tr>';
	}

	print '</table>';
	print '</div>';
	if (!empty($splitlines)) {
		print '<div class="opacitymedium">' . $langs->trans("ImmoPropertyTransferSplitDays", $splitlines['seller_days'], $splitlines['buyer_days']) . '</div>';
	}

	print dol_get_fiche_end();

	// Buttons
	print '<div class="tabsAction">';
	if ($permissiontoadd) {
		print '<a class="butAction" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;action=edit&amp;token=' . newToken() . '">' . $langs->trans("Modify") . '</a>';
	}
	if ($permissiontodelete) {
		print '<a class="butActionDelete" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;action=delete&amp;token=' . newToken() . '">' . $langs->trans("Delete") . '</a>';
	}
	print '</div>';
}

// End of page
llxFooter();
$db->close();
