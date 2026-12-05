<?php
/* Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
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
 * \file        admin/immodata.php
 * \ingroup     ultimateimmo
 * \brief       Data transfer page of the module (SPECIFICATION.md):
 *              the export writes every record of the module into a
 *              JSON file, with or without anonymization of the
 *              personal columns, so a test case reproduces on
 *              another instance; the import replaces the module
 *              data of this environment with the content of a file,
 *              inside one transaction, a failure changing nothing.
 *              The covered tables and their row counts read on the
 *              page, the import needs the write and delete rights
 *              and an explicit confirmation.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

dol_include_once('/ultimateimmo/class/immodata.class.php');

// The admin tab bar of the module builds through its lib
require_once __DIR__ . '/../lib/ultimateimmo.lib.php';

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Get parameters: the transfer action and the anonymization choice.
$action = GETPOST('action', 'aZ09');

// Security check: the page reads the data of the module, the
// transfers also need the write and delete rights next to the read.
$permissiontoread = $user->rights->ultimateimmo->read;
if (empty($permissiontoread)) {
	accessforbidden();
}
$permissiontodata = !empty($user->rights->ultimateimmo->write) && !empty($user->rights->ultimateimmo->delete);

// The export: the file downloads with or without the anonymization
// of the personal columns, the fiscal reading of the rows staying
// identical in both forms.
if ($action == 'export' && $permissiontodata && GETPOST('token', 'alpha') == newToken()) {
	$anonymize = (GETPOST('anonymize', 'aZ09') === 'yes');
	$data = ImmoData::exportData($db, (int) $conf->entity, $anonymize);
	/** @var string|false $json */
	$json = json_encode($data);
	if ($json === false || $json === '') {
		setEventMessages($langs->trans("ImmoDataErrorFile"), null, 'errors');
	} else {
		$filename = 'ultimateimmo_data_' . date('Ymd-His') . ($anonymize ? '_anonymized' : '') . '.json';
		header('Content-Type: application/json');
		header('Content-Disposition: attachment; filename="' . $filename . '"');
		header('Content-Length: ' . strlen($json));
		print $json;
		$db->close();
		exit();
	}
	header('Location: ' . $_SERVER['PHP_SELF']);
	exit;
}

// The import: the uploaded file replaces every record of the module
// inside one transaction, the confirmation checkbox read with it, a
// failure rolling the data back to the state of before.
if ($action == 'import' && $permissiontodata && GETPOST('token', 'alpha') == newToken() && GETPOST('confirm', 'aZ09') == 'yes') {
	$uploadfile = '';
	if (isset($_FILES['immodatafile']['tmp_name'])) {
		/** @var mixed $uploaddtmp */
		$uploaddtmp = $_FILES['immodatafile']['tmp_name'];
		if (is_string($uploaddtmp)) {
			$uploadfile = $uploaddtmp;
		}
	}
	$json = '';
	if ($uploadfile !== '' && is_uploaded_file($uploadfile)) {
		/** @var string|false $uploadcontent */
		$uploadcontent = file_get_contents($uploadfile);
		if (is_string($uploadcontent)) {
			$json = $uploadcontent;
		}
	}
	if ($json === '') {
		setEventMessages($langs->trans("ImmoDataErrorFile"), null, 'errors');
	} else {
		$error = '';
		$db->begin();
		$nrows = ImmoData::importData($db, (int) $conf->entity, $json, $error);
		if ($nrows < 0) {
			$db->rollback();
			$message = $langs->trans("ImmoDataImportFailed");
			if ($error !== '') {
				if (preg_match('/^[A-Za-z0-9_]+$/', $error)) {
					$message = $langs->trans($error);
				} else {
					$message .= ' (' . dol_escape_htmltag($error) . ')';
				}
			}
			setEventMessages($message, null, 'errors');
		} else {
			$db->commit();
			setEventMessages($langs->trans("ImmoDataImported", $nrows, count(ImmoData::TABLES)), null);
		}
	}
	header('Location: ' . $_SERVER['PHP_SELF']);
	exit;
}

$title = $langs->trans("ImmoDataTitle");
llxHeader('', $title);
print load_fiche_titre($title, '', 'ultimateimmo@ultimateimmo');

// The data page renders as one of the module setup tabs, so the
// export and the import stay reachable even when the left menu
// entry of the descriptor never wrote itself (the instances
// activated before the entry existed).
$head = ultimateimmoAdminPrepareHead();
print dol_get_fiche_head($head, 'data', '', 0, 'ultimateimmo@ultimateimmo');

// What the transfer covers and what it asks.
print '<div class="opacitymedium">' . $langs->trans("ImmoDataIntro") . '</div>';
print '<br>';

if (empty($permissiontodata)) {
	print '<div class="warning">' . $langs->trans("ImmoDataNoRight") . '</div>';
}

// The export: one button with or without the anonymization.
print load_fiche_titre($langs->trans("ImmoDataExport"), '', '');
print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="export">';
print '<label><input type="checkbox" name="anonymize" value="yes"' . (empty($permissiontodata) ? ' disabled' : '') . '> ' . $langs->trans("ImmoDataExportAnonymize") . '</label>';
print '<br><br>';
print '<input type="submit" class="button" value="' . $langs->trans("ImmoDataExport") . '"' . (empty($permissiontodata) ? ' disabled' : '') . '>';
print '</form>';
print '<br>';

// The import: the file and the explicit confirmation of the
// replacement, every record of the module changing at once.
print load_fiche_titre($langs->trans("ImmoDataImport"), '', '');
print '<form method="POST" enctype="multipart/form-data" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="import">';
print '<input type="file" name="immodatafile" accept=".json,application/json"' . (empty($permissiontodata) ? ' disabled' : '') . '>';
print '<br><br>';
print '<label><input type="checkbox" name="confirm" value="yes"' . (empty($permissiontodata) ? ' disabled' : '') . '> ' . $langs->trans("ImmoDataImportConfirm") . '</label>';
print '<br><br>';
print '<input type="submit" class="button" value="' . $langs->trans("ImmoDataImport") . '"' . (empty($permissiontodata) ? ' disabled' : '') . '>';
print '</form>';
print '<br>';

// The covered tables and their row counts, the transfer reading
// the data of the module as it stands.
print load_fiche_titre($langs->trans("ImmoDataTables"), '', '');
print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("ImmoDataTables") . '</td>';
print '<td class="right">' . $langs->trans("ImmoDataRows") . '</td>';
print '</tr>';
foreach (ImmoData::TABLES as $table) {
	$nb = 0;
	$sql = "SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . $table;
	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		if ($obj) {
			$nb = (int) $obj->nb;
		}
		$db->free($resql);
	}
	print '<tr class="oddeven">';
	print '<td>' . dol_escape_htmltag(MAIN_DB_PREFIX . $table) . '</td>';
	print '<td class="right">' . $nb . '</td>';
	print '</tr>';
}
print '</table>';
print '</div>';

// End of page
llxFooter();
$db->close();
