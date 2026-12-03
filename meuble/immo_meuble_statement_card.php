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
 * \file        meuble/immo_meuble_statement_card.php
 * \ingroup     ultimateimmo
 * \brief       Page to create/edit/view the annual platform
 *              statement of a short-term furnished rental of the
 *              fiscal lot (SPECIFICATION.md, Fiscalite section):
 *              the header of the statement and its stored lines
 *              edited in place the way the stored table of the
 *              amortissement register is. The page prints the
 *              reconciliation of the stored line sums against the
 *              totals the platform declares and against the receipts
 *              the module records.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immomeuble_statement.class.php');
dol_include_once('/ultimateimmo/class/immomeuble_statement_line.class.php');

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
$lineid = GETPOSTINT('lineid');

// Initialize technical objects
$object = new ImmoMeubleStatement($db);
$hookmanager->initHooks(array('immomeublestatementcard', 'globalcard'));

if (empty($action) && empty($id) && empty($ref)) {
	$action = 'view';
}

// Load object
include DOL_DOCUMENT_ROOT . '/core/actions_fetchobject.inc.php'; // Must be include, not include_once.

$permissiontoread = $user->rights->ultimateimmo->meuble->read;
$permissiontoadd = $user->rights->ultimateimmo->meuble->write;
$permissiontodelete = $user->rights->ultimateimmo->meuble->delete;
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

	$backurlforlist = dol_buildpath('/ultimateimmo/meuble/immo_meuble_statement_list.php', 1);

	if (empty($backtopage) || ($cancel && empty($id))) {
		if (empty($backtopage) || ($cancel && strpos($backtopage, '__ID__'))) {
			if (empty($id) && (($action != 'add' && $action != 'create') || $cancel)) {
				$backtopage = $backurlforlist;
			} else {
				$backtopage = dol_buildpath('/ultimateimmo/meuble/immo_meuble_statement_card.php', 1) . '?id=' . ($id > 0 ? $id : '__ID__');
			}
		}
	}
	$triggermodname = 'ULTIMATEIMMO_IMMOMEUBLESTATEMENT_MODIFY';

	if ($action == 'add') {
		$backtopage = $_SERVER["PHP_SELF"] . '?id=__ID__';
	}

	// The lines of the platform statement are stored data, managed
	// in place the way the stored table of the amortissement
	// register is: an add, an edit of one line at a time, a delete.
	if ($action == 'addline' && $permissiontoadd && $object->id > 0) {
		$line = new ImmoMeubleStatement_Line($db);
		$line->ref = $object->ref . '-' . ((int) $object->countLines() + 1);
		$line->label = GETPOST('linelabel', 'alphanohtml');
		$line->fk_statement = $object->id;
		$line->date_line = dol_mktime(12, 0, 0, GETPOSTINT('linedatemonth'), GETPOSTINT('linedateday'), GETPOSTINT('linedateyear'));
		$line->amount = GETPOSTFLOAT('lineamount');
		$line->commission = GETPOSTFLOAT('linecommission');
		$line->taxe_sejour = GETPOSTFLOAT('linetaxesejour');
		$line->status = 1;
		$result = $line->create($user);
		if ($result > 0) {
			setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
		} else {
			setEventMessages($line->error, $line->errors, 'errors');
		}
		$action = 'view';
	}

	if ($action == 'updateline' && $permissiontoadd && $lineid > 0 && $object->id > 0) {
		$line = new ImmoMeubleStatement_Line($db);
		if ($line->fetch($lineid) > 0 && (int) $line->fk_statement == (int) $object->id) {
			$line->label = GETPOST('linelabel', 'alphanohtml');
			$line->date_line = dol_mktime(12, 0, 0, GETPOSTINT('linedatemonth'), GETPOSTINT('linedateday'), GETPOSTINT('linedateyear'));
			$line->amount = GETPOSTFLOAT('lineamount');
			$line->commission = GETPOSTFLOAT('linecommission');
			$line->taxe_sejour = GETPOSTFLOAT('linetaxesejour');
			$result = $line->update($user);
			if ($result > 0) {
				setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
			} else {
				setEventMessages($line->error, $line->errors, 'errors');
			}
		} else {
			setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
		}
		$action = 'view';
	}

	if ($action == 'deleteline' && $permissiontoadd && $lineid > 0 && $object->id > 0) {
		$line = new ImmoMeubleStatement_Line($db);
		if ($line->fetch($lineid) > 0 && (int) $line->fk_statement == (int) $object->id) {
			$result = $line->delete($user);
			if ($result > 0) {
				setEventMessages($langs->trans("RecordDeleted"), null, 'mesgs');
			} else {
				setEventMessages($line->error, $line->errors, 'errors');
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

$title = $langs->trans("ImmoMeubleStatement");
if ($action == 'create') {
	$title = $langs->trans("MenuNewImmoMeubleStatement");
}
$help_url = '';
llxHeader('', $title, $help_url);

// Part to create
if ($action == 'create') {
	print load_fiche_titre($langs->transnoentitiesnoconv("MenuNewImmoMeubleStatement"));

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
	print load_fiche_titre($langs->transnoentitiesnoconv("ImmoMeubleStatement"), '', 'object_' . $object->picto);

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
	print dol_get_fiche_head(array(), '', $langs->trans("ImmoMeubleStatement"), -1, $object->picto);

	// Object card
	$linkback = '<a href="' . dol_buildpath('/ultimateimmo/meuble/immo_meuble_statement_list.php', 1) . '">' . $langs->trans("BackToList") . '</a>';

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

	// The stored lines of the platform statement, managed in place:
	// the sums of the stored lines are the side of the annual
	// reconciliation the page prints below.
	$lineobj = new ImmoMeubleStatement_Line($db);
	$lines = $lineobj->fetchAllFromStatement($object->id);

	print '<div class="underbanner clearboth"></div>';
	print load_fiche_titre($langs->transnoentitiesnoconv("ImmoMeubleStatementLines"), '', '');
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td class="titlefield">' . $langs->trans("Label") . '</td>';
	print '<td>' . $langs->trans("ImmoMeubleStatementLineDate") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoMeubleStatementLineAmount") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoMeubleStatementLineCommission") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoMeubleStatementLineTaxeSejour") . '</td>';
	print '<td></td>';
	print '</tr>';

	foreach ($lines as $line) {
		print '<tr class="oddeven">';
		if ($action == 'editline' && $lineid == $line->id) {
			// One line at a time, the way the stored table of the
			// amortissement register is edited in place.
			print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
			print '<input type="hidden" name="token" value="' . newToken() . '">';
			print '<input type="hidden" name="action" value="updateline">';
			print '<input type="hidden" name="lineid" value="' . $line->id . '">';
			print '<td><input type="text" name="linelabel" class="quarterwidth" value="' . dol_escape_htmltag($line->label) . '"></td>';
			print '<td>' . $form->selectDate($line->date_line, 'linedate', 0, 0, 1, 'updateline', 0, 0) . '</td>';
			print '<td class="right"><input type="text" name="lineamount" class="width75 right" value="' . price2num($line->amount) . '"></td>';
			print '<td class="right"><input type="text" name="linecommission" class="width75 right" value="' . price2num($line->commission) . '"></td>';
			print '<td class="right"><input type="text" name="linetaxesejour" class="width75 right" value="' . price2num($line->taxe_sejour) . '"></td>';
			print '<td class="right"><input type="submit" class="button small" value="' . $langs->trans("Save") . '">';
			print ' <a class="butAction" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">' . $langs->trans("Cancel") . '</a>';
			print '</td>';
			print '</form>';
		} else {
			print '<td>' . dol_escape_htmltag($line->label) . '</td>';
			print '<td>' . dol_print_date($line->date_line, 'day') . '</td>';
			print '<td class="right">' . price($line->amount) . '</td>';
			print '<td class="right">' . price($line->commission) . '</td>';
			print '<td class="right">' . price($line->taxe_sejour) . '</td>';
			print '<td class="right">';
			if ($permissiontoadd) {
				print '<a class="editfielda" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;lineid=' . $line->id . '&amp;action=editline&amp;token=' . newToken() . '">' . img_edit() . '</a> ';
				print '<a href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;lineid=' . $line->id . '&amp;action=deleteline&amp;token=' . newToken() . '">' . img_delete() . '</a>';
			}
			print '</td>';
		}
		print '</tr>';
	}

	print '<tr class="liste_total">';
	print '<td class="right" colspan="2">' . $langs->trans("ImmoMeubleStatementLinesTotal") . '</td>';
	print '<td class="right">' . price($object->getLinesTotal('amount')) . '</td>';
	print '<td class="right">' . price($object->getLinesTotal('commission')) . '</td>';
	print '<td class="right">' . price($object->getLinesTotal('taxe_sejour')) . '</td>';
	print '<td></td>';
	print '</tr>';

	// The add line form.
	if ($permissiontoadd) {
		print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="addline">';
		print '<tr class="oddeven">';
		print '<td><input type="text" name="linelabel" class="quarterwidth"></td>';
		print '<td>' . $form->selectDate('', 'linedate', 0, 0, 1, 'addline', 0, 0, 0, '', '', 1) . '</td>';
		print '<td class="right"><input type="text" name="lineamount" class="width75 right" value=""></td>';
		print '<td class="right"><input type="text" name="linecommission" class="width75 right" value=""></td>';
		print '<td class="right"><input type="text" name="linetaxesejour" class="width75 right" value=""></td>';
		print '<td class="right"><input type="submit" class="button small" value="' . $langs->trans("Add") . '"></td>';
		print '</tr>';
		print '</form>';
	}

	print '</table>';
	print '</div>';

	// The annual reconciliation of the platform statement: the
	// stored line sums against the totals the platform declares on
	// the header, and the amounts collected against the receipts
	// the module records for the lease over the civil year. Every
	// side is stored data, the block only prints the differences.
	$reconciliation = $object->getReconciliation();
	$receiptstotal = $object->getYearReceiptsTotal();

	print '<div class="underbanner clearboth"></div>';
	print load_fiche_titre($langs->transnoentitiesnoconv("ImmoMeubleStatementReconciliation"), '', '');
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td class="titlefield">' . $langs->trans("ImmoMeubleStatementColumn") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoMeubleStatementStoredLines") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoMeubleStatementDeclared") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoMeubleStatementDiff") . '</td>';
	print '</tr>';
	print '<tr class="oddeven">';
	print '<td>' . $langs->trans("ImmoMeubleStatementCollected") . '</td>';
	print '<td class="right">' . price($reconciliation['collected']) . '</td>';
	print '<td class="right">' . price($reconciliation['declared_collected']) . '</td>';
	print '<td class="right">' . price($reconciliation['diff_collected']) . '</td>';
	print '</tr>';
	print '<tr class="oddeven">';
	print '<td>' . $langs->trans("ImmoMeubleStatementCommission") . '</td>';
	print '<td class="right">' . price($reconciliation['commission']) . '</td>';
	print '<td class="right">' . price($reconciliation['declared_commission']) . '</td>';
	print '<td class="right">' . price($reconciliation['diff_commission']) . '</td>';
	print '</tr>';
	print '<tr class="oddeven">';
	print '<td>' . $langs->trans("ImmoMeubleStatementTaxeSejour") . '</td>';
	print '<td class="right">' . price($reconciliation['taxe_sejour']) . '</td>';
	print '<td class="right">' . price($reconciliation['declared_taxe_sejour']) . '</td>';
	print '<td class="right">' . price($reconciliation['diff_taxe_sejour']) . '</td>';
	print '</tr>';
	print '<tr class="liste_total">';
	print '<td>' . $langs->trans("ImmoMeubleStatementReceipts") . '</td>';
	print '<td class="right">' . price($receiptstotal) . '</td>';
	print '<td colspan="2"></td>';
	print '</tr>';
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
