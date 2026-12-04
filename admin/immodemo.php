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
 * \file        admin/immodemo.php
 * \ingroup     ultimateimmo
 * \brief       Demo data page of the module setup, the Demo tab
 *              of the admin head: the regeneration and the removal
 *              of the demo test case of the fiscalite family, the
 *              demo entries the case leaves and the buttons that
 *              manage them. Every operation reuses ImmoDemoFiscal
 *              and stays under the write and delete rights next
 *              to the admin access of the module.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/lib/ultimateimmo.lib.php');
dol_include_once('/ultimateimmo/class/fiscal/immodemofiscal.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Get parameters: the demo owner of a single removal.
$id = GETPOSTINT('id');
$action = GETPOST('action', 'aZ09');

// Security check: an admin page of the module, the demo operations
// also need the write and delete rights of the module.
if (!$user->admin) {
	accessforbidden();
}
$permissiontoedit = $user->rights->ultimateimmo->write && $user->rights->ultimateimmo->delete;

$democase = new ImmoDemoFiscal($db);

/**
 * The message of a failed demo operation: the class records either
 * a translation key of its own or the raw database error, the raw
 * error never printed alone.
 *
 * @param  Translate $langs The translator of the page
 * @param  string    $error The error the class recorded
 * @return string           The message to show
 */
function demoErrorMessage(Translate $langs, $error)
{
	if (preg_match('/^[A-Za-z0-9_]+$/', $error)) {
		return $langs->trans($error);
	}
	$message = $langs->trans("ImmoFiscalDemoError");
	if ($error !== '') {
		$message .= ' (' . dol_escape_htmltag($error) . ')';
	}
	return $message;
}

// The create of the case, asked by the button of the page.
if ($action == 'createdemo' && $permissiontoedit && GETPOST('token', 'alpha') == newToken()) {
	$sciid = $democase->createCase($user);
	if ($sciid < 0) {
		setEventMessages(demoErrorMessage($langs, $democase->error), null, 'errors');
	} else {
		setEventMessages($langs->trans("ImmoFiscalDemoCreated", $sciid), null);
	}
	header('Location: ' . $_SERVER['PHP_SELF']);
	exit;
}

// The recreation of the case: the removal of every demo entry
// then the create of the case again, asked when the entries of
// an installed case stay behind a code change of the generator.
if ($action == 'recreatedemo' && $permissiontoedit && GETPOST('token', 'alpha') == newToken()) {
	$result = $democase->deleteAll();
	if ($result < 0) {
		setEventMessages(demoErrorMessage($langs, $democase->error), null, 'errors');
	} else {
		$sciid = $democase->createCase($user);
		if ($sciid < 0) {
			setEventMessages(demoErrorMessage($langs, $democase->error), null, 'errors');
		} else {
			setEventMessages($langs->trans("ImmoFiscalDemoRecreated", $sciid), null);
		}
	}
	header('Location: ' . $_SERVER['PHP_SELF']);
	exit;
}

// The removal of one demo owner, confirmed by its dialog: the
// owner card button and the entry list land here.
if ($action == 'confirm_deletedemo' && $permissiontoedit && GETPOST('confirm') == 'yes' && $id > 0) {
	$result = $democase->deleteOwner($id);
	if ($result < 0) {
		setEventMessages(demoErrorMessage($langs, $democase->error), null, 'errors');
	} else {
		setEventMessages($langs->trans("ImmoFiscalDemoDeleted"), null);
	}
	header('Location: ' . $_SERVER['PHP_SELF']);
	exit;
}

// The removal of every demo entry, confirmed by its dialog.
if ($action == 'confirm_deletealldemo' && $permissiontoedit && GETPOST('confirm') == 'yes') {
	$result = $democase->deleteAll();
	if ($result < 0) {
		setEventMessages(demoErrorMessage($langs, $democase->error), null, 'errors');
	} else {
		setEventMessages($langs->trans("ImmoFiscalDemoAllDeleted"), null);
	}
	header('Location: ' . $_SERVER['PHP_SELF']);
	exit;
}

// The confirmations of the two removals.
$form = new Form($db);
$formconfirm = '';
if ($action == 'deletedemo' && $id > 0) {
	$formconfirm = $form->formconfirm($_SERVER['PHP_SELF'] . '?id=' . $id, $langs->trans("ImmoFiscalDemoDelete"), $langs->trans("ImmoFiscalDemoDeleteConfirm"), 'confirm_deletedemo', '', 0, 1);
}
if ($action == 'deletealldemo') {
	$formconfirm = $form->formconfirm($_SERVER['PHP_SELF'], $langs->trans("ImmoFiscalDemoDeleteAll"), $langs->trans("ImmoFiscalDemoDeleteAllConfirm"), 'confirm_deletealldemo', '', 0, 1);
}

$title = $langs->trans("ImmoFiscalDemoTitle");
llxHeader('', $title);

$linkback = '<a href="' . DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1">' . $langs->trans("BackToModuleList") . '</a>';
print load_fiche_titre($title, $linkback, 'title_setup');

// Configuration header, the Demo tab selected second.
$head = ultimateimmoAdminPrepareHead();
print dol_get_fiche_head($head, 'demo', $langs->trans("ModuleUltimateimmoName"), -1, "building@ultimateimmo");

print $formconfirm;

// What the case builds, in one line, before the buttons.
print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalDemoIntro") . '</div>';
print '<br>';

// The create button: the case never lands by itself.
print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="createdemo">';
print '<input type="submit" class="button" value="' . $langs->trans("ImmoFiscalDemoCreate") . '"' . (empty($permissiontoedit) ? ' disabled' : '') . '>';
print '</form>';
print '<br>';

// The demo entries of the case: the owners the demo flag marks,
// each with the removal of its record and its dependencies.
print load_fiche_titre($langs->trans("ImmoFiscalDemoEntries"), '', '');
$ownerarray = array();
$sql = "SELECT o.rowid as rowid, TRIM(CONCAT_WS(' ', o.firstname, o.lastname)) AS name";
$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner as o";
$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoowner_extrafields as e ON e.fk_object = o.rowid";
$sql .= " WHERE e.demo = 1";
$sql .= " ORDER BY o.lastname, o.firstname";
$resql = $db->query($sql);
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		$ownerarray[(int) $obj->rowid] = trim((string) $obj->name);
	}
	$db->free($resql);
}

if (count($ownerarray) == 0) {
	print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalDemoNone") . '</div>';
} else {
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("ImmoFiscalOwner") . '</td>';
	print '<td>&nbsp;</td>';
	print '</tr>';
	foreach ($ownerarray as $ownerid => $ownername) {
		print '<tr class="oddeven">';
		print '<td><a href="' . dol_buildpath('/ultimateimmo/owner/immoowner_card.php', 1) . '?id=' . $ownerid . '">' . dol_escape_htmltag($ownername) . '</a></td>';
		print '<td class="right">';
		print dolGetButtonAction($langs->trans("ImmoFiscalDemoDelete"), '', 'delete', $_SERVER['PHP_SELF'] . '?id=' . $ownerid . '&action=deletedemo&token=' . newToken(), '', $permissiontoedit);
		print '</td>';
		print '</tr>';
	}
	print '</table>';
	print '</div>';
	print '<br>';
	print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="recreatedemo">';
	print '<input type="submit" class="button" value="' . $langs->trans("ImmoFiscalDemoRecreate") . '"' . (empty($permissiontoedit) ? ' disabled' : '') . '>';
	print '</form>';
	print dolGetButtonAction($langs->trans("ImmoFiscalDemoDeleteAll"), '', 'delete', $_SERVER['PHP_SELF'] . '?action=deletealldemo&token=' . newToken(), '', $permissiontoedit);
}

// End of page
llxFooter();
$db->close();
