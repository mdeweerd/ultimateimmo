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
 * \file        scpi/immoscpi_card.php
 * \ingroup     ultimateimmo
 * \brief       Page to create/edit/view a holding of SCPI parts of the
 *              fiscal lot (SPECIFICATION.md, Fiscalite section): the
 *              register line of the holding, and its yearly IFU imports
 *              and cessions edited in place the way the stored lines of
 *              the syndic call of funds are. The module records the
 *              figures the societe de gestion declares, it never
 *              recomputes a quote-part nor a gain.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immoscpi.class.php');
dol_include_once('/ultimateimmo/class/immoscpi_ifu.class.php');
dol_include_once('/ultimateimmo/class/immoscpicession.class.php');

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
$ifuid = GETPOSTINT('ifuid');
$cessionid = GETPOSTINT('cessionid');

// Initialize technical objects
$object = new ImmoScpi($db);
$hookmanager->initHooks(array('immoscpicard', 'globalcard'));

if (empty($action) && empty($id) && empty($ref)) {
	$action = 'view';
}

// Load object
include DOL_DOCUMENT_ROOT . '/core/actions_fetchobject.inc.php'; // Must be include, not include_once.

$permissiontoread = $user->rights->ultimateimmo->scpi->read;
$permissiontoadd = $user->rights->ultimateimmo->scpi->write;
$permissiontodelete = $user->rights->ultimateimmo->scpi->delete;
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

	$backurlforlist = dol_buildpath('/ultimateimmo/scpi/immoscpi_list.php', 1);

	if (empty($backtopage) || ($cancel && empty($id))) {
		if (empty($backtopage) || ($cancel && strpos($backtopage, '__ID__'))) {
			if (empty($id) && (($action != 'add' && $action != 'create') || $cancel)) {
				$backtopage = $backurlforlist;
			} else {
				$backtopage = dol_buildpath('/ultimateimmo/scpi/immoscpi_card.php', 1) . '?id=' . ($id > 0 ? $id : '__ID__');
			}
		}
	}
	$triggermodname = 'ULTIMATEIMMO_IMMOSCPI_MODIFY';

	if ($action == 'add') {
		$backtopage = $_SERVER["PHP_SELF"] . '?id=__ID__';
	}

	// The IFU imports of the holding are stored data, managed in
	// place the way the stored lines of the syndic call of funds
	// are: an add, an edit of one line at a time, a delete.
	if ($action == 'addifu' && $permissiontoadd && $object->id > 0) {
		$ifu = new ImmoScpiIfu($db);
		$ifu->ref = $object->ref . '-IFU-' . ((int) $object->countIfus() + 1);
		$ifu->label = GETPOST('ifulabel', 'alphanohtml');
		$ifu->fk_scpi = $object->id;
		$ifu->ifu_year = GETPOSTINT('ifufiscalyear');
		$ifu->foncier_amount = GETPOSTFLOAT('ifufoncier');
		$ifu->financial_amount = GETPOSTFLOAT('ifufinancial');
		$ifu->deductible_interest = GETPOSTFLOAT('ifuinterest');
		$ifu->deficit_amount = GETPOSTFLOAT('ifudeficit');
		$ifu->status = 1;
		$result = $ifu->create($user);
		if ($result > 0) {
			setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
		} else {
			setEventMessages($ifu->error, $ifu->errors, 'errors');
		}
		$action = 'view';
	}

	if ($action == 'updateifu' && $permissiontoadd && $ifuid > 0 && $object->id > 0) {
		$ifu = new ImmoScpiIfu($db);
		if ($ifu->fetch($ifuid) > 0 && (int) $ifu->fk_scpi == (int) $object->id) {
			$ifu->label = GETPOST('ifulabel', 'alphanohtml');
			$ifu->ifu_year = GETPOSTINT('ifufiscalyear');
			$ifu->foncier_amount = GETPOSTFLOAT('ifufoncier');
			$ifu->financial_amount = GETPOSTFLOAT('ifufinancial');
			$ifu->deductible_interest = GETPOSTFLOAT('ifuinterest');
			$ifu->deficit_amount = GETPOSTFLOAT('ifudeficit');
			$result = $ifu->update($user);
			if ($result > 0) {
				setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
			} else {
				setEventMessages($ifu->error, $ifu->errors, 'errors');
			}
		} else {
			setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
		}
		$action = 'view';
	}

	if ($action == 'deleteifu' && $permissiontoadd && $ifuid > 0 && $object->id > 0) {
		$ifu = new ImmoScpiIfu($db);
		if ($ifu->fetch($ifuid) > 0 && (int) $ifu->fk_scpi == (int) $object->id) {
			$result = $ifu->delete($user);
			if ($result > 0) {
				setEventMessages($langs->trans("RecordDeleted"), null, 'mesgs');
			} else {
				setEventMessages($ifu->error, $ifu->errors, 'errors');
			}
		} else {
			setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
		}
		$action = 'view';
	}

	// The cessions of parts are stored data too, same in place
	// management as the IFU imports.
	if ($action == 'addcession' && $permissiontoadd && $object->id > 0) {
		$cession = new ImmoScpiCession($db);
		$cession->ref = $object->ref . '-CES-' . ((int) $object->countCessions() + 1);
		$cession->label = GETPOST('cessionlabel', 'alphanohtml');
		$cession->fk_scpi = $object->id;
		$cession->cession_date = dol_mktime(0, 0, 0, GETPOSTINT('cession_datemonth'), GETPOSTINT('cession_dateday'), GETPOSTINT('cession_dateyear'));
		$cession->quantity = GETPOSTFLOAT('cessionquantity');
		$cession->sale_price = GETPOSTFLOAT('cessionsaleprice');
		$cession->fees = GETPOSTFLOAT('cessionfees');
		$cession->declared_gain = GETPOSTFLOAT('cessiongain');
		$cession->status = 1;
		$result = $cession->create($user);
		if ($result > 0) {
			setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
		} else {
			setEventMessages($cession->error, $cession->errors, 'errors');
		}
		$action = 'view';
	}

	if ($action == 'updatecession' && $permissiontoadd && $cessionid > 0 && $object->id > 0) {
		$cession = new ImmoScpiCession($db);
		if ($cession->fetch($cessionid) > 0 && (int) $cession->fk_scpi == (int) $object->id) {
			$cession->label = GETPOST('cessionlabel', 'alphanohtml');
			$cession->cession_date = dol_mktime(0, 0, 0, GETPOSTINT('cession_datemonth'), GETPOSTINT('cession_dateday'), GETPOSTINT('cession_dateyear'));
			$cession->quantity = GETPOSTFLOAT('cessionquantity');
			$cession->sale_price = GETPOSTFLOAT('cessionsaleprice');
			$cession->fees = GETPOSTFLOAT('cessionfees');
			$cession->declared_gain = GETPOSTFLOAT('cessiongain');
			$result = $cession->update($user);
			if ($result > 0) {
				setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
			} else {
				setEventMessages($cession->error, $cession->errors, 'errors');
			}
		} else {
			setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
		}
		$action = 'view';
	}

	if ($action == 'deletecession' && $permissiontoadd && $cessionid > 0 && $object->id > 0) {
		$cession = new ImmoScpiCession($db);
		if ($cession->fetch($cessionid) > 0 && (int) $cession->fk_scpi == (int) $object->id) {
			$result = $cession->delete($user);
			if ($result > 0) {
				setEventMessages($langs->trans("RecordDeleted"), null, 'mesgs');
			} else {
				setEventMessages($cession->error, $cession->errors, 'errors');
			}
		} else {
			setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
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

$title = $langs->trans("ImmoScpi");
if ($action == 'create') {
	$title = $langs->trans("MenuNewImmoScpi");
}
$help_url = '';
llxHeader('', $title, $help_url);

// Part to create
if ($action == 'create') {
	print load_fiche_titre($langs->transnoentitiesnoconv("MenuNewImmoScpi"));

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
	print load_fiche_titre($langs->transnoentitiesnoconv("ImmoScpi"), '', 'object_' . $object->picto);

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
	print dol_get_fiche_head(array(), '', $langs->trans("ImmoScpi"), -1, $object->picto);

	// Object card
	$linkback = '<a href="' . dol_buildpath('/ultimateimmo/scpi/immoscpi_list.php', 1) . '">' . $langs->trans("BackToList") . '</a>';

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

	// The yearly IFU imports of the holding, managed in place: the
	// figures the societe de gestion declares, recorded as declared.
	$ifuobj = new ImmoScpiIfu($db);
	$ifus = $ifuobj->fetchAllFromScpi($object->id);

	print '<div class="underbanner clearboth"></div>';
	print load_fiche_titre($langs->transnoentitiesnoconv("ImmoScpiIfus"), '', '');
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td class="titlefield">' . $langs->trans("Label") . '</td>';
	print '<td class="center">' . $langs->trans("ImmoScpiIfuYear") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoScpiIfuFoncier") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoScpiIfuFinancial") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoScpiIfuInterest") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoScpiIfuDeficit") . '</td>';
	print '<td></td>';
	print '</tr>';

	foreach ($ifus as $ifu) {
		print '<tr class="oddeven">';
		if ($action == 'editifu' && $ifuid == $ifu->id) {
			// One line at a time, the way the stored lines of the
			// syndic call of funds are edited in place.
			print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
			print '<input type="hidden" name="token" value="' . newToken() . '">';
			print '<input type="hidden" name="action" value="updateifu">';
			print '<input type="hidden" name="ifuid" value="' . $ifu->id . '">';
			print '<td><input type="text" name="ifulabel" class="quarterwidth" value="' . dol_escape_htmltag($ifu->label) . '"></td>';
			print '<td class="center"><input type="text" name="ifufiscalyear" class="width50 center" value="' . price2num($ifu->ifu_year) . '"></td>';
			print '<td class="right"><input type="text" name="ifufoncier" class="width75 right" value="' . price2num($ifu->foncier_amount) . '"></td>';
			print '<td class="right"><input type="text" name="ifufinancial" class="width75 right" value="' . price2num($ifu->financial_amount) . '"></td>';
			print '<td class="right"><input type="text" name="ifuinterest" class="width75 right" value="' . price2num($ifu->deductible_interest) . '"></td>';
			print '<td class="right"><input type="text" name="ifudeficit" class="width75 right" value="' . price2num($ifu->deficit_amount) . '"></td>';
			print '<td class="right"><input type="submit" class="button small" value="' . $langs->trans("Save") . '">';
			print ' <a class="butAction" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">' . $langs->trans("Cancel") . '</a>';
			print '</td>';
			print '</form>';
		} else {
			print '<td>' . dol_escape_htmltag($ifu->label) . '</td>';
			print '<td class="center">' . (int) $ifu->ifu_year . '</td>';
			print '<td class="right">' . price($ifu->foncier_amount) . '</td>';
			print '<td class="right">' . price($ifu->financial_amount) . '</td>';
			print '<td class="right">' . price($ifu->deductible_interest) . '</td>';
			print '<td class="right">' . price($ifu->deficit_amount) . '</td>';
			print '<td class="right">';
			if ($permissiontoadd) {
				print '<a class="editfielda" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;ifuid=' . $ifu->id . '&amp;action=editifu&amp;token=' . newToken() . '">' . img_edit() . '</a> ';
				print '<a href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;ifuid=' . $ifu->id . '&amp;action=deleteifu&amp;token=' . newToken() . '">' . img_delete() . '</a>';
			}
			print '</td>';
		}
		print '</tr>';
	}

	// The add IFU form.
	if ($permissiontoadd) {
		print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="addifu">';
		print '<tr class="oddeven">';
		print '<td><input type="text" name="ifulabel" class="quarterwidth"></td>';
		print '<td class="center"><input type="text" name="ifufiscalyear" class="width50 center" value=""></td>';
		print '<td class="right"><input type="text" name="ifufoncier" class="width75 right" value=""></td>';
		print '<td class="right"><input type="text" name="ifufinancial" class="width75 right" value=""></td>';
		print '<td class="right"><input type="text" name="ifuinterest" class="width75 right" value=""></td>';
		print '<td class="right"><input type="text" name="ifudeficit" class="width75 right" value=""></td>';
		print '<td class="right"><input type="submit" class="button small" value="' . $langs->trans("Add") . '"></td>';
		print '</tr>';
		print '</form>';
	}

	print '</table>';
	print '</div>';

	// The cessions of parts of the holding, managed in place too.
	$cessionobj = new ImmoScpiCession($db);
	$cessions = $cessionobj->fetchAllFromScpi($object->id);

	print '<div class="underbanner clearboth"></div>';
	print load_fiche_titre($langs->transnoentitiesnoconv("ImmoScpiCessions"), '', '');
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td class="titlefield">' . $langs->trans("Label") . '</td>';
	print '<td class="center">' . $langs->trans("ImmoScpiCessionDate") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoScpiCessionQuantity") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoScpiCessionPrice") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoScpiCessionFees") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoScpiCessionGain") . '</td>';
	print '<td></td>';
	print '</tr>';

	foreach ($cessions as $cession) {
		print '<tr class="oddeven">';
		if ($action == 'editcession' && $cessionid == $cession->id) {
			print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
			print '<input type="hidden" name="token" value="' . newToken() . '">';
			print '<input type="hidden" name="action" value="updatecession">';
			print '<input type="hidden" name="cessionid" value="' . $cession->id . '">';
			print '<td><input type="text" name="cessionlabel" class="quarterwidth" value="' . dol_escape_htmltag($cession->label) . '"></td>';
			print '<td class="center">' . $form->selectDate($cession->cession_date, 'cession_date', 0, 0, 1, '', 1, 0) . '</td>';
			print '<td class="right"><input type="text" name="cessionquantity" class="width75 right" value="' . price2num($cession->quantity) . '"></td>';
			print '<td class="right"><input type="text" name="cessionsaleprice" class="width75 right" value="' . price2num($cession->sale_price) . '"></td>';
			print '<td class="right"><input type="text" name="cessionfees" class="width75 right" value="' . price2num($cession->fees) . '"></td>';
			print '<td class="right"><input type="text" name="cessiongain" class="width75 right" value="' . price2num($cession->declared_gain) . '"></td>';
			print '<td class="right"><input type="submit" class="button small" value="' . $langs->trans("Save") . '">';
			print ' <a class="butAction" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">' . $langs->trans("Cancel") . '</a>';
			print '</td>';
			print '</form>';
		} else {
			print '<td>' . dol_escape_htmltag($cession->label) . '</td>';
			print '<td class="center">' . dol_print_date($cession->cession_date, 'day') . '</td>';
			print '<td class="right">' . price($cession->quantity) . '</td>';
			print '<td class="right">' . price($cession->sale_price) . '</td>';
			print '<td class="right">' . price($cession->fees) . '</td>';
			print '<td class="right">' . price($cession->declared_gain) . '</td>';
			print '<td class="right">';
			if ($permissiontoadd) {
				print '<a class="editfielda" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;cessionid=' . $cession->id . '&amp;action=editcession&amp;token=' . newToken() . '">' . img_edit() . '</a> ';
				print '<a href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;cessionid=' . $cession->id . '&amp;action=deletecession&amp;token=' . newToken() . '">' . img_delete() . '</a>';
			}
			print '</td>';
		}
		print '</tr>';
	}

	// The add cession form.
	if ($permissiontoadd) {
		print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="addcession">';
		print '<tr class="oddeven">';
		print '<td><input type="text" name="cessionlabel" class="quarterwidth"></td>';
		print '<td class="center">' . $form->selectDate('', 'cession_date', 0, 0, 1, '', 1, 0) . '</td>';
		print '<td class="right"><input type="text" name="cessionquantity" class="width75 right" value=""></td>';
		print '<td class="right"><input type="text" name="cessionsaleprice" class="width75 right" value=""></td>';
		print '<td class="right"><input type="text" name="cessionfees" class="width75 right" value=""></td>';
		print '<td class="right"><input type="text" name="cessiongain" class="width75 right" value=""></td>';
		print '<td class="right"><input type="submit" class="button small" value="' . $langs->trans("Add") . '"></td>';
		print '</tr>';
		print '</form>';
	}

	print '</table>';
	print '</div>';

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
