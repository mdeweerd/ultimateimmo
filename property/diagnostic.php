<?php
/* Copyright (C) 2013			Olivier Geffroy		<jeff@jeffinfo.com>
 * Copyright (C) 2015-2016	Alexandre Spangaro	<aspangaro@zendsi.com>
 * Copyright (C) 2018-2021	Philippe GRAND		<philippe.grand@atoo-net.com>
 * Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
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
 * \file		ultimateimmo/property/diagnostic.php
 * \ingroup	ultimateimmo
 * \brief		Diagnostic tab of the property card (SPECIFICATION.md,
 *				diagnostics section): the obligations of the lessor read
 *				first, then the ones of the seller, every type carrying
 *				its documents (official reference, establishment date,
 *				validity computed from the legal duration of the type
 *				then editable, uploaded file), the types missing a
 *				document or fully expired in red, the code of the type
 *				in the first column and the label opening the official
 *				reference of the diagnostic.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
dol_include_once('/ultimateimmo/lib/immoproperty.lib.php');
dol_include_once('/ultimateimmo/class/immoproperty.class.php');
dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immodiagnostic.class.php');

// Load translation files requiredby by page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Parameters
$id = GETPOSTINT('rowid') ? GETPOSTINT('rowid') : GETPOSTINT('id');
$action = GETPOST('action', 'aZ09');
$docid = GETPOSTINT('doc');

// Security check
$permissiontoread = $user->rights->ultimateimmo->property->read;
if (empty($permissiontoread)) {
	accessforbidden();
}
$permissiontoadd = $user->rights->ultimateimmo->property->write;

$object = new ImmoProperty($db);
$result = $object->fetch($id);
if ($result < 0) {
	setEventMessages(null, $object->errors, 'errors');
}

// The directory of the uploaded diagnostic files, under the property
// documents of the module: the first directory of the relative path
// reads the property rights in document.php, the download link of a
// file stays a plain core document.php URL.
$diagnosticdir = '';
if ($id > 0 && $object->id > 0) {
	$entity = $object->entity > 0 ? (int) $object->entity : (int) $conf->entity;
	$entitydir = '';
	if (!empty($conf->ultimateimmo->multidir_output[$entity])) {
		$entitydir = $conf->ultimateimmo->multidir_output[$entity];
	} elseif (!empty($conf->ultimateimmo->dir_output)) {
		$entitydir = $conf->ultimateimmo->dir_output;
	}
	$diagnosticdir = $entitydir . '/property/' . dol_sanitizeFileName($object->ref) . '/diagnostic';
}

/*
 * Actions
 */

// Add a document of one type of the section the form posted: the
// record first (its validity end computed from the legal duration of
// the type), the uploaded file next, named after the rowid so several
// documents of the same type never overwrite each other.
if ($action == 'adddoc' && $permissiontoadd && $id > 0 && $object->id > 0) {
	$error = 0;

	$section = GETPOST('section', 'aZ09');
	$typecode = GETPOST('type_code', 'aZ09');
	$docref = GETPOST('doc_ref', 'alpha');

	$estday = GETPOSTINT('dateestday');
	$estmonth = GETPOSTINT('dateestmonth');
	$estyear = GETPOSTINT('dateestyear');
	$dateestablishment = null;
	if ($estday > 0 && $estmonth > 0 && $estyear > 0 && checkdate($estmonth, $estday, $estyear)) {
		$dateestablishment = sprintf('%04d-%02d-%02d', $estyear, $estmonth, $estday);
	}

	$sectiontypes = isset(ImmoDiagnostic::SECTIONS[$section]) ? ImmoDiagnostic::SECTIONS[$section] : array();
	if (!in_array($typecode, $sectiontypes, true)) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->trans("Type")), null, 'errors');
		$error++;
	}

	if (!$error) {
		$diagnostic = new ImmoDiagnostic($db);
		$diagnostic->fk_property = (int) $object->id;
		$diagnostic->type_code = $typecode;
		$diagnostic->doc_ref = $docref;
		$diagnostic->date_establishment = $dateestablishment;
		$diagnostic->validity_end = ImmoDiagnostic::computeValidityEnd($section, $typecode, $dateestablishment);

		$diagnosticid = $diagnostic->create($user);
		if ($diagnosticid > 0) {
			if (!empty($_FILES['docfile']['name'])) {
				$tmpname = (string) ($_FILES['docfile']['tmp_name'] ?? '');
				$origname = (string) $_FILES['docfile']['name'];
				if (dol_mkdir($diagnosticdir) >= 0) {
					$destfile = $diagnosticdir . '/' . dol_sanitizeFileName($diagnosticid . '-' . $origname);
					$resupload = dol_move_uploaded_file($tmpname, $destfile, 1, 0, 0);
					if ($resupload > 0) {
						$diagnostic->filename = basename($destfile);
						$diagnostic->update($user);
					} else {
						$langs->load("errors");
						setEventMessages($langs->trans("ErrorFileNotUploaded"), null, 'errors');
					}
				} else {
					$langs->load("errors");
					setEventMessages($langs->trans("ErrorCanNotCreateDir", $diagnosticdir), null, 'errors');
				}
			}
			setEventMessages($langs->trans("RecordSaved"), null);
			$action = '';
		} else {
			setEventMessages($diagnostic->error, $diagnostic->errors, 'errors');
		}
	}
}

// Save the edit of a document: the reference, the establishment date
// and the validity end (empty reads back as an unlimited validity).
if ($action == 'savedoc' && $permissiontoadd && $id > 0 && $object->id > 0 && $docid > 0) {
	$diagnostic = new ImmoDiagnostic($db);
	if ($diagnostic->fetch($docid) > 0 && (int) $diagnostic->fk_property === (int) $object->id) {
		$diagnostic->doc_ref = GETPOST('doc_ref', 'alpha');

		$estday = GETPOSTINT('dateestday');
		$estmonth = GETPOSTINT('dateestmonth');
		$estyear = GETPOSTINT('dateestyear');
		$diagnostic->date_establishment = ($estday > 0 && $estmonth > 0 && $estyear > 0 && checkdate($estmonth, $estday, $estyear)) ? sprintf('%04d-%02d-%02d', $estyear, $estmonth, $estday) : null;

		$valday = GETPOSTINT('valendday');
		$valmonth = GETPOSTINT('valendmonth');
		$valyear = GETPOSTINT('valendyear');
		$diagnostic->validity_end = ($valday > 0 && $valmonth > 0 && $valyear > 0 && checkdate($valmonth, $valday, $valyear)) ? sprintf('%04d-%02d-%02d', $valyear, $valmonth, $valday) : null;

		$resultupdate = $diagnostic->update($user);
		if ($resultupdate > 0) {
			setEventMessages($langs->trans("RecordSaved"), null);
		} else {
			setEventMessages($diagnostic->error, $diagnostic->errors, 'errors');
		}
	}
	$action = '';
}

// Delete a document and its uploaded file.
if ($action == 'deletedoc' && $permissiontoadd && $id > 0 && $object->id > 0 && $docid > 0) {
	$diagnostic = new ImmoDiagnostic($db);
	if ($diagnostic->fetch($docid) > 0 && (int) $diagnostic->fk_property === (int) $object->id) {
		if (!empty($diagnostic->filename) && !empty($diagnosticdir) && file_exists($diagnosticdir . '/' . $diagnostic->filename)) {
			dol_delete_file($diagnosticdir . '/' . $diagnostic->filename);
		}
		if ($diagnostic->delete($user) > 0) {
			setEventMessages($langs->trans("RecordDeleted"), null);
		} else {
			setEventMessages($diagnostic->error, $diagnostic->errors, 'errors');
		}
	}
	$action = '';
}

/*
 * View
 */

$html = new Form($db);

$page_name = $langs->trans("Property") . '|' . $langs->trans("Diagnostic");
llxHeader('', $page_name, '');

$title = $langs->trans("TheTechnicalDiagnosticFileDDT");
if ($id > 0 && $object->id > 0) {
	$title .= ' - ' . $object->ref;
}
print load_fiche_titre($title);

if ($id <= 0 || $object->id <= 0) {
	print '<div class="opacitymedium">' . $langs->trans("NoRecordFound") . '</div>';
	llxFooter();
	$db->close();
	exit;
}

// Configuration header
$head = immopropertyPrepareHead($object);

print dol_get_fiche_head($head, 'diagnostic', $langs->trans("Property"), -1, 'company');

// Subheader
$linkback = '<a href="' . dol_buildpath('/ultimateimmo/property/immoproperty_list.php', 1) . '?restore_lastsearch_values=1">' . $langs->trans("BackToList") . '</a>';

$morehtmlref = '<div class="refidno">';
// Ref owner
$staticImmoowner = new ImmoOwner($db);
$staticImmoowner->fetch($object->fk_owner);
$morehtmlref .= $html->editfieldkey("RefOwner", 'ref_owner', $staticImmoowner->ref, $object, $permissiontoadd, 'string', '', 0, 1);
$morehtmlref .= $html->editfieldval("RefOwner", 'ref_owner', $staticImmoowner->ref . ' - ' . $staticImmoowner->getFullName($langs), $object, $permissiontoadd, 'string', '', null, null, '', 1);

$morehtmlref .= '</div>';

dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', $morehtmlref);

print '<div class="fichecenter">';
print '<div class="underbanner clearboth"></div>';

// The documents of the property grouped by type.
$diagnosticobj = new ImmoDiagnostic($db);
$alldocs = $diagnosticobj->fetchAllFromProperty((int) $object->id);
$docsbytype = array();
foreach ($alldocs as $doc) {
	$docsbytype[$doc->type_code][$doc->id] = $doc;
}

$typelabels = ImmoDiagnostic::fetchTypeLabels($db);

$today = date('Y-m-d');

// The edit form of one document, when its Modify link was clicked.
$editdoc = null;
if ($action == 'edit' && $docid > 0) {
	$candidate = new ImmoDiagnostic($db);
	if ($candidate->fetch($docid) > 0 && (int) $candidate->fk_property === (int) $object->id) {
		$editdoc = $candidate;
	}
}

if ($editdoc !== null) {
	print load_fiche_titre($langs->trans("ImmoDiagnosticEditDoc"), '', '');

	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="savedoc">';
	print '<input type="hidden" name="doc" value="' . $editdoc->id . '">';
	print '<input type="hidden" name="id" value="' . $object->id . '">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><td colspan="2">' . dol_escape_htmltag($editdoc->type_code . ' - ' . ($editdoc->doc_ref !== null && $editdoc->doc_ref !== '' ? $editdoc->doc_ref : $editdoc->ref)) . '</td></tr>';
	print '<tr class="oddeven"><td>' . $langs->trans("ImmoDiagnosticDocRef") . '</td><td><input class="flat minwidth200" type="text" name="doc_ref" value="' . dol_escape_htmltag((string) ($editdoc->doc_ref ?? '')) . '"></td></tr>';
	$estts = !empty($editdoc->date_establishment) ? dol_stringtotime($editdoc->date_establishment, 1) : dol_now();
	print '<tr class="oddeven"><td>' . $langs->trans("ImmoDiagnosticDateEstablishment") . '</td><td>' . $html->selectDate($estts, 'dateest', 0, 0, 0) . '</td></tr>';
	$valts = !empty($editdoc->validity_end) ? dol_stringtotime($editdoc->validity_end, 1) : '';
	print '<tr class="oddeven"><td>' . $langs->trans("ImmoDiagnosticValidityEnd") . '</td><td>' . $html->selectDate($valts, 'valend', 0, 0, 1) . '</td></tr>';
	print '<tr class="oddeven"><td colspan="2" class="right"><input type="submit" class="button" name="save" value="' . dol_escape_htmltag($langs->trans("Save")) . '"></td></tr>';
	print '</table>';
	print '</form>';
	print '<br>';
}

// The sections: the obligations of the lessor read first, then the
// ones of the seller.
$sectiontitles = array('lessor' => 'ObligationsOfTheLessor', 'seller' => 'ObligationsOfTheSeller');
foreach ($sectiontitles as $section => $sectiontitle) {
	print load_fiche_titre($langs->trans($sectiontitle), '', '');
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("Code") . '</td>';
	print '<td>' . $langs->trans("Label") . '</td>';
	print '<td>' . $langs->trans("ImmoDiagnosticDocuments") . '</td>';
	print '<td class="center">' . $langs->trans("Status") . '</td>';
	print '</tr>';

	foreach (ImmoDiagnostic::SECTIONS[$section] as $typecode) {
		$typedocs = isset($docsbytype[$typecode]) ? $docsbytype[$typecode] : array();

		// A type is missing when it carries no document, expired
		// when every one of its documents passed its validity end:
		// both read in red on the page.
		$missing = count($typedocs) == 0;
		$allexpired = false;
		if (!$missing) {
			$allexpired = true;
			foreach ($typedocs as $doc) {
				$valend = (string) ($doc->validity_end ?? '');
				if ($valend === '' || $valend >= $today) {
					$allexpired = false;
					break;
				}
			}
		}

		$label = isset($typelabels[$typecode]) ? $typelabels[$typecode] : $langs->trans(isset(ImmoDiagnostic::TYPE_LABELS[$typecode]) ? ImmoDiagnostic::TYPE_LABELS[$typecode] : $typecode);
		$typeurl = isset(ImmoDiagnostic::TYPE_URLS[$typecode]) ? ImmoDiagnostic::TYPE_URLS[$typecode] : '';

		print '<tr class="oddeven">';
		print '<td>' . dol_escape_htmltag($typecode) . '</td>';
		print '<td>';
		if ($typeurl !== '') {
			print '<a href="' . $typeurl . '" target="_blank" rel="noopener">' . dol_escape_htmltag($label) . '</a>';
		} else {
			print dol_escape_htmltag($label);
		}
		print '</td>';

		// The documents of the type.
		print '<td>';
		if ($missing) {
			print '<span class="opacitymedium">' . $langs->trans("ImmoDiagnosticNone") . '</span>';
		} else {
			print '<table class="centpercent">';
			foreach ($typedocs as $doc) {
				$docref = (string) ($doc->doc_ref ?? '');
				$shownref = ($docref !== '' ? $docref : (string) $doc->ref);
				$hasfile = false;
				$fileurl = '';
				if (!empty($doc->filename) && !empty($diagnosticdir) && is_file($diagnosticdir . '/' . $doc->filename)) {
					$hasfile = true;
					$fileurl = DOL_URL_ROOT . '/document.php?modulepart=ultimateimmo&attachment=1&file=' . urlencode('property/' . dol_sanitizeFileName($object->ref) . '/diagnostic/' . $doc->filename);
				}
				$estdate = (string) ($doc->date_establishment ?? '');
				$valend = (string) ($doc->validity_end ?? '');
				$expireddoc = ($valend !== '' && $valend < $today);

				print '<tr>';
				print '<td>';
				if ($hasfile) {
					print '<a href="' . $fileurl . '">' . dol_escape_htmltag($shownref) . '</a>';
				} else {
					print dol_escape_htmltag($shownref);
				}
				print '</td>';
				print '<td class="nowraponall">' . ($estdate !== '' ? dol_print_date($estdate, 'day') : '&nbsp;') . '</td>';
				print '<td class="nowraponall' . ($expireddoc ? ' error' : '') . '">' . ($valend !== '' ? dol_print_date($valend, 'day') : $langs->trans("ImmoDiagnosticValidityUnlimited")) . '</td>';
				if ($permissiontoadd) {
					print '<td class="right nowraponall"><a href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;action=edit&amp;doc=' . $doc->id . '">' . $langs->trans("Modify") . '</a></td>';
					print '<td class="right">';
					print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
					print '<input type="hidden" name="token" value="' . newToken() . '">';
					print '<input type="hidden" name="action" value="deletedoc">';
					print '<input type="hidden" name="doc" value="' . $doc->id . '">';
					print '<input type="submit" name="deletedoc" class="button small" value="' . dol_escape_htmltag($langs->trans("Delete")) . '">';
					print '</form>';
					print '</td>';
				}
				print '</tr>';
			}
			print '</table>';
		}
		print '</td>';

		// The status of the type.
		print '<td class="center">';
		if ($missing) {
			print '<span class="error">' . $langs->trans("ImmoDiagnosticMissing") . '</span>';
		} elseif ($allexpired) {
			print '<span class="error">' . $langs->trans("ImmoDiagnosticExpired") . '</span>';
		} else {
			print $langs->trans("ImmoDiagnosticValid");
		}
		print '</td>';

		print '</tr>';
	}
	print '</table>';

	// The form adding a document to the section.
	if ($permissiontoadd) {
		$choices = array();
		foreach (ImmoDiagnostic::SECTIONS[$section] as $code) {
			$choices[$code] = $code . ' - ' . (isset($typelabels[$code]) ? $typelabels[$code] : $langs->trans(ImmoDiagnostic::TYPE_LABELS[$code] ?? $code));
		}

		print '<br>';
		print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '" enctype="multipart/form-data">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="adddoc">';
		print '<input type="hidden" name="id" value="' . $object->id . '">';
		print '<input type="hidden" name="section" value="' . $section . '">';
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre"><td colspan="2">' . $langs->trans("ImmoDiagnosticAddDoc") . '</td></tr>';
		print '<tr class="oddeven"><td>' . $langs->trans("Type") . '</td><td>' . $html->selectarray('type_code', $choices) . '</td></tr>';
		print '<tr class="oddeven"><td>' . $langs->trans("ImmoDiagnosticDocRef") . '</td><td><input class="flat minwidth200" type="text" name="doc_ref" value=""></td></tr>';
		print '<tr class="oddeven"><td>' . $langs->trans("ImmoDiagnosticDateEstablishment") . '</td><td>' . $html->selectDate(dol_now(), 'dateest', 0, 0, 0) . '</td></tr>';
		print '<tr class="oddeven"><td>' . $langs->trans("ImmoDiagnosticFile") . '</td><td><input class="flat" type="file" name="docfile"></td></tr>';
		print '<tr class="oddeven"><td colspan="2" class="right"><input type="submit" class="button" name="create" value="' . dol_escape_htmltag($langs->trans("Create")) . '"></td></tr>';
		print '</table>';
		print '</form>';
	}

	print '<br>';
}

print '</div>';

// End of page
llxFooter();
$db->close();
