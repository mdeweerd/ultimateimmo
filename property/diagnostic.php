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
 *				its occurrences (official reference, establishment
 *				date, validity computed from the legal duration of the
 *				type then editable, document file). The files live apart
 *				(ImmoDiagnosticDoc), one file serving several types, the
 *				deposit dialog opening by the + of a type line or of a
 *				section and reading a shared establishment date, the
 *				duration of every selected type edited with the core
 *				duration picker, the selected line green when its
 *				validity end reads in the future and orange otherwise.
 *				A required type (the toggle of the Required column, the
 *				same constants as the historical page) missing its
 *				document or fully expired reads in red.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/ajax.lib.php';
dol_include_once('/ultimateimmo/lib/immoproperty.lib.php');
dol_include_once('/ultimateimmo/class/immoproperty.class.php');
dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immodiagnostic.class.php');
dol_include_once('/ultimateimmo/class/immodiagnosticdoc.class.php');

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

// The required toggles of the Required column: the ajax path of the
// core component posts to core/ajax/constantonoff.php on its own,
// this handler only serves its no javascript fallback, the links of
// which read action=set_<constant> and action=del_<constant>. The
// guard keeps the toggle on the constants of the diagnostic types of
// the module only.
if ($permissiontoadd && $id > 0 && $object->id > 0) {
	if (preg_match('/^set_(ULTIMATE_IMMO_DIAGNOSTIC(?:_LESSOR)?_[A-Z0-9_]+)$/', $action, $matches)) {
		dolibarr_set_const($db, $matches[1], 1, 'chaine', 0, '', $conf->entity);
		setEventMessages($langs->trans("RecordSaved"), null);
		$action = '';
	} elseif (preg_match('/^del_(ULTIMATE_IMMO_DIAGNOSTIC(?:_LESSOR)?_[A-Z0-9_]+)$/', $action, $matches)) {
		dolibarr_del_const($db, $matches[1], $conf->entity);
		setEventMessages($langs->trans("RecordSaved"), null);
		$action = '';
	}
}

// Deposit a document through the dialog of a section: the file is
// uploaded or reused (the files live apart, one file serving several
// types), the establishment date and the official reference are
// shared by every selected type, and every selected type reads its
// own validity: the date posted by the dialog, the establishment
// date plus the posted duration in months, or the unlimited validity
// of the Definite checkbox. A type checked as replacing its current
// occurrence marks that occurrence replaced and references it.
if ($action == 'adddoc' && $permissiontoadd && $id > 0 && $object->id > 0) {
	$error = 0;

	$section = GETPOST('section', 'aZ09');
	$source = GETPOST('source', 'aZ09');
	$docref = GETPOST('doc_ref', 'alpha');
	$doclabel = GETPOST('doc_label', 'alpha');

	$estday = GETPOSTINT('dateest_' . $section . '_day');
	$estmonth = GETPOSTINT('dateest_' . $section . '_month');
	$estyear = GETPOSTINT('dateest_' . $section . '_year');
	$dateestablishment = null;
	if ($estday > 0 && $estmonth > 0 && $estyear > 0 && checkdate($estmonth, $estday, $estyear)) {
		$dateestablishment = sprintf('%04d-%02d-%02d', $estyear, $estmonth, $estday);
	}
	if ($dateestablishment === null) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->trans("ImmoDiagnosticDateEstablishment")), null, 'errors');
		$error++;
	}

	$sectiontypes = isset(ImmoDiagnostic::SECTIONS[$section]) ? ImmoDiagnostic::SECTIONS[$section] : array();

	$activetypes = array();
	foreach ($sectiontypes as $code) {
		if (GETPOSTINT('active_' . $section . '_' . $code) == 1) {
			$activetypes[] = $code;
		}
	}
	if (empty($activetypes)) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->trans("Type")), null, 'errors');
		$error++;
	}

	// Resolve the document file: a reuse of an existing one, or a
	// new upload that creates its record first so several documents
	// of the same type never overwrite each other on disk.
	$docobj = new ImmoDiagnosticDoc($db);
	if ($source == 'reuse') {
		$reuseid = GETPOSTINT('reuseid');
		if ($reuseid <= 0 || $docobj->fetch($reuseid) <= 0 || (int) $docobj->fk_property !== (int) $object->id) {
			setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
			$error++;
		}
	} else {
		if (empty($_FILES['docfile']['name'])) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->trans("ImmoDiagnosticFile")), null, 'errors');
			$error++;
		} elseif (!$error) {
			$origname = (string) $_FILES['docfile']['name'];
			$docobj->fk_property = (int) $object->id;
			$docobj->label = ($doclabel !== '' ? $doclabel : $origname);
			$docobj->status = 1;
			$docidcreated = $docobj->create($user);
			if ($docidcreated <= 0) {
				setEventMessages($docobj->error, $docobj->errors, 'errors');
				$error++;
			} else {
				$tmpname = (string) ($_FILES['docfile']['tmp_name'] ?? '');
				if (dol_mkdir($diagnosticdir) >= 0) {
					$destfile = $diagnosticdir . '/' . dol_sanitizeFileName($docobj->id . '-' . $origname);
					$resupload = dol_move_uploaded_file($tmpname, $destfile, 1, 0, 0);
					if ($resupload > 0) {
						$docobj->filename = basename($destfile);
						$docobj->update($user);
					} else {
						$langs->load("errors");
						setEventMessages($langs->trans("ErrorFileNotUploaded"), null, 'errors');
						$error++;
					}
				} else {
					$langs->load("errors");
					setEventMessages($langs->trans("ErrorCanNotCreateDir", $diagnosticdir), null, 'errors');
					$error++;
				}
			}
		}
	}

	if (!$error) {
		$nbcreated = 0;
		foreach ($activetypes as $typecode) {
			$diagnostic = new ImmoDiagnostic($db);
			$diagnostic->fk_property = (int) $object->id;
			$diagnostic->type_code = $typecode;
			$diagnostic->doc_ref = $docref;
			$diagnostic->date_establishment = $dateestablishment;
			$diagnostic->fk_doc = (int) $docobj->id;
			$diagnostic->filename = (string) ($docobj->filename ?? '');

			$definite = (GETPOSTINT('definite_' . $section . '_' . $typecode) == 1);
			$endraw = GETPOST('end_' . $section . '_' . $typecode, 'alpha');
			$end = null;
			if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $endraw, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
				$end = $endraw;
			}
			$months = GETPOSTINT('duration_' . $section . '_' . $typecode);

			if ($definite) {
				$diagnostic->validity_end = null;
			} elseif ($end !== null) {
				$diagnostic->validity_end = $end;
			} elseif ($months > 0 && $dateestablishment !== null) {
				$startdate = date_create($dateestablishment);
				if ($startdate !== false) {
					$startdate->modify('+' . $months . ' months');
					$diagnostic->validity_end = $startdate->format('Y-m-d');
				}
			}

			// The current active occurrence of the type, when the
			// line was checked as replacing it.
			$oldoccurrence = null;
			if (GETPOSTINT('replace_' . $section . '_' . $typecode) == 1) {
				$helper = new ImmoDiagnostic($db);
				$propdiags = $helper->fetchAllFromProperty((int) $object->id);
				foreach ($propdiags as $propdiag) {
					if ($propdiag->type_code === $typecode && (int) $propdiag->status === 1) {
						$oldoccurrence = $propdiag;
					}
				}
			}

			$diagnosticid = $diagnostic->create($user);
			if ($diagnosticid > 0) {
				if ($oldoccurrence !== null) {
					$oldoccurrence->status = 2;
					if ($oldoccurrence->update($user) > 0) {
						$diagnostic->fk_replaces = (int) $oldoccurrence->id;
						$diagnostic->update($user);
					}
				}
				$nbcreated++;
			} else {
				setEventMessages($diagnostic->error, $diagnostic->errors, 'errors');
				$error++;
			}
		}
		if ($nbcreated > 0) {
			setEventMessages($langs->trans("RecordSaved"), null);
		}
	}

	if (!$error) {
		$action = '';
	}
}

// Save the edit of an occurrence: the reference, the establishment date
// and the validity end (empty reads back as a definitive validity).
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

// Delete an occurrence. The file and its record of the doc table go
// away only when no occurrence references the file anymore; the rows
// written before the split (their inline file, no fk_doc) keep the
// historical behavior of taking their file with them.
if ($action == 'deletedoc' && $permissiontoadd && $id > 0 && $object->id > 0 && $docid > 0) {
	$diagnostic = new ImmoDiagnostic($db);
	if ($diagnostic->fetch($docid) > 0 && (int) $diagnostic->fk_property === (int) $object->id) {
		$fkdoc = (int) ($diagnostic->fk_doc ?? 0);
		$inlinefilename = (string) ($diagnostic->filename ?? '');
		if ($diagnostic->delete($user) > 0) {
			if ($fkdoc > 0) {
				$docobj = new ImmoDiagnosticDoc($db);
				if ($docobj->fetch($fkdoc) > 0 && $docobj->countOccurrences($fkdoc) === 0) {
					if (!empty($docobj->filename) && !empty($diagnosticdir) && is_file($diagnosticdir . '/' . $docobj->filename)) {
						dol_delete_file($diagnosticdir . '/' . $docobj->filename);
					}
					$docobj->delete($user);
				}
			} elseif ($inlinefilename !== '' && !empty($diagnosticdir) && is_file($diagnosticdir . '/' . $inlinefilename)) {
				dol_delete_file($diagnosticdir . '/' . $inlinefilename);
			}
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

// The styles of the deposit dialog: the overlay, the popup and the
// selected lines (green when the validity end reads in the future,
// orange when it passed).
print '<style>';
print 'div.diagpopup-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.35); z-index: 1090; }';
print 'div.diagpopup { position: fixed; top: 3%; left: 50%; transform: translateX(-50%); width: 94%; max-width: 1000px; max-height: 90%; overflow-y: auto; background: #fff; border: 1px solid #ccc; border-radius: 6px; padding: 12px; z-index: 1100; box-shadow: 0 4px 18px rgba(0, 0, 0, 0.25); }';
print 'tr.diag-selected-ok td { background-color: #d8f0d8; }';
print 'tr.diag-selected-warning td { background-color: #fde9c8; }';
print 'tr.diag-replaced td { opacity: 0.55; }';
print '</style>';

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

// The occurrences of the property grouped by type, the files of the
// property for the reuse selector of the dialogs.
$diagnosticobj = new ImmoDiagnostic($db);
$alldocs = $diagnosticobj->fetchAllFromProperty((int) $object->id);
$docsbytype = array();
foreach ($alldocs as $doc) {
	$docsbytype[$doc->type_code][$doc->id] = $doc;
}

$docfilesobj = new ImmoDiagnosticDoc($db);
$alldocfiles = $docfilesobj->fetchAllFromProperty((int) $object->id);

$typelabels = ImmoDiagnostic::fetchTypeLabels($db);

$today = date('Y-m-d');

// The edit form of one occurrence, when its Modify link was clicked.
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
	print '<tr class="oddeven"><td>' . $html->textwithpicto($langs->trans("ImmoDiagnosticDocRef"), $langs->trans("ImmoDiagnosticDocRefHelp"), 1, 'help') . '</td><td><input class="flat minwidth200" type="text" name="doc_ref" value="' . dol_escape_htmltag((string) ($editdoc->doc_ref ?? '')) . '"></td></tr>';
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

// The legal duration of a type as the small line under its label.
$durationtextof = array();
foreach ($sectiontitles as $sectionkey => $sectiontitle) {
	foreach (ImmoDiagnostic::SECTIONS[$sectionkey] as $code) {
		$legalmonths = ImmoDiagnostic::validityMonths($sectionkey, $code);
		$split = ($legalmonths !== null) ? ImmoDiagnostic::monthsDuration($legalmonths) : null;
		if ($split !== null) {
			$durationtextof[$sectionkey][$code] = $langs->trans("ImmoDiagnosticLegalDuration") . ' : ' . $split['value'] . ' ' . $langs->trans($split['unit'] == 'y' ? "ImmoDiagnosticYears" : "ImmoDiagnosticMonths");
		} else {
			$durationtextof[$sectionkey][$code] = $langs->trans("ImmoDiagnosticNoLegalDuration");
		}
	}
}

foreach ($sectiontitles as $section => $sectiontitle) {
	print load_fiche_titre($langs->trans($sectiontitle), '', '');
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("Code") . '</td>';
	print '<td>' . $langs->trans("Label") . '</td>';
	print '<td>' . $langs->trans("ImmoDiagnosticDocuments") . '</td>';
	print '<td class="center">' . $langs->trans("Status") . '</td>';
	print '<td class="center">' . $langs->trans("ImmoDiagnosticRequired") . '</td>';
	if ($permissiontoadd) {
		print '<td class="center">' . $langs->trans("ImmoDiagnosticAddDoc") . '</td>';
	}
	print '</tr>';

	foreach (ImmoDiagnostic::SECTIONS[$section] as $typecode) {
		$typedocs = isset($docsbytype[$typecode]) ? $docsbytype[$typecode] : array();

		// A required type reads its state from its active
		// occurrences: missing when it carries none, expired when
		// every one of them passed its validity end, both in red.
		$requiredconst = ImmoDiagnostic::requiredConstName($section, $typecode, (int) $object->id);
		$required = ($requiredconst !== null && getDolGlobalString($requiredconst) !== '');

		$activeoccurrences = array();
		$replacedoccurrences = array();
		foreach ($typedocs as $doc) {
			if ((int) $doc->status === 2) {
				$replacedoccurrences[$doc->id] = $doc;
			} else {
				$activeoccurrences[$doc->id] = $doc;
			}
		}

		$missing = count($activeoccurrences) == 0;
		$allexpired = false;
		if (!$missing) {
			$allexpired = true;
			foreach ($activeoccurrences as $doc) {
				$valend = (string) ($doc->validity_end ?? '');
				if ($valend === '' || $valend >= $today) {
					$allexpired = false;
					break;
				}
			}
		}

		$label = isset($typelabels[$typecode]) ? $typelabels[$typecode] : $langs->trans(ImmoDiagnostic::TYPE_LABELS[$typecode]);
		$typeurl = isset(ImmoDiagnostic::TYPE_URLS[$typecode]) ? ImmoDiagnostic::TYPE_URLS[$typecode] : '';

		print '<tr class="oddeven">';
		print '<td>' . dol_escape_htmltag($typecode) . '</td>';
		print '<td>';
		if ($typeurl !== '') {
			print '<a href="' . $typeurl . '" target="_blank" rel="noopener">' . dol_escape_htmltag($label) . '</a>';
		} else {
			print dol_escape_htmltag($label);
		}
		print '<br><span class="opacitymedium small">' . dol_escape_htmltag($durationtextof[$section][$typecode]) . '</span>';
		print '</td>';

		// The occurrences of the type: the active ones first, the
		// replaced ones greyed under them, every one keeping its
		// file reachable.
		print '<td>';
		if ($missing && count($replacedoccurrences) == 0) {
			print '<span class="opacitymedium">' . $langs->trans("ImmoDiagnosticNone") . '</span>';
		} else {
			print '<table class="centpercent">';
			foreach ($activeoccurrences as $doc) {
				print_diag_occurrence_row($doc, false);
			}
			foreach ($replacedoccurrences as $doc) {
				print_diag_occurrence_row($doc, true);
			}
			print '</table>';
		}
		print '</td>';

		// The status of the type.
		print '<td class="center">';
		if (!$required) {
			print '<span class="opacitymedium">' . $langs->trans("ImmoDiagnosticNotApplicable") . '</span>';
		} elseif ($missing) {
			print '<span class="error">' . $langs->trans("ImmoDiagnosticMissing") . '</span>';
		} elseif ($allexpired) {
			print '<span class="error">' . $langs->trans("ImmoDiagnosticExpired") . '</span>';
		} else {
			print $langs->trans("ImmoDiagnosticValid");
		}
		print '</td>';

		// The required toggle, the same constants as the historical
		// page so the setups made before the rewrite survive it.
		print '<td class="center">';
		if ($requiredconst !== null && $permissiontoadd) {
			print ajax_constantonoff($requiredconst);
		}
		print '</td>';

		if ($permissiontoadd) {
			print '<td class="center">';
			print '<a href="#" title="' . dol_escape_htmltag($langs->trans("ImmoDiagnosticAddDoc")) . '" onclick="diagOpen(\'' . dol_escape_js($section) . '\', \'' . dol_escape_js($typecode) . '\'); return false;">+</a>';
			print '</td>';
		}

		print '</tr>';
	}
	print '</table>';

	if ($permissiontoadd) {
		print '<div class="right"><a class="button" href="#" onclick="diagOpen(\'' . dol_escape_js($section) . '\', \'\'); return false;">+ ' . $langs->trans("ImmoDiagnosticAddDoc") . '</a></div>';
	}

	print '<br>';
}

print '</div>';

/*
 * The deposit dialogs, one per section, hidden until their + opens
 * them.
 */
if ($permissiontoadd) {
	foreach ($sectiontitles as $section => $sectiontitle) {
		print '<div class="diagpopup-overlay" id="diagoverlay_' . $section . '" style="display:none" onclick="diagClose(\'' . dol_escape_js($section) . '\')"></div>';
		print '<div class="diagpopup" id="diagpopup_' . $section . '" style="display:none">';

		print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '" enctype="multipart/form-data">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="adddoc">';
		print '<input type="hidden" name="id" value="' . $object->id . '">';
		print '<input type="hidden" name="section" value="' . $section . '">';

		print load_fiche_titre($langs->trans("ImmoDiagnosticDepositDoc") . ' - ' . $langs->trans($sectiontitle), '', '');

		// The source of the document: a new upload or a reuse of a
		// file already uploaded for the property.
		print '<table class="noborder centpercent">';
		print '<tr class="oddeven"><td>' . $langs->trans("ImmoDiagnosticSource") . '</td><td>';
		print '<label class="nowraponall"><input type="radio" name="source" id="source_' . $section . '_upload" value="upload" checked onclick="diagSourceChanged(\'' . dol_escape_js($section) . '\')"> ' . $langs->trans("ImmoDiagnosticUploadNew") . '</label> &nbsp; ';
		print '<label class="nowraponall"><input type="radio" name="source" id="source_' . $section . '_reuse" value="reuse" onclick="diagSourceChanged(\'' . dol_escape_js($section) . '\')"> ' . $langs->trans("ImmoDiagnosticReuseExisting") . '</label>';
		print '</td></tr>';
		print '<tr class="oddeven" id="uploadzone_' . $section . '"><td>' . $langs->trans("ImmoDiagnosticFile") . '</td><td><input class="flat" type="file" name="docfile"></td></tr>';
		print '<tr class="oddeven" id="reusezone_' . $section . '" style="display:none"><td>' . $langs->trans("ImmoDiagnosticReuseExisting") . '</td><td>';
		if (count($alldocfiles) > 0) {
			$reusechoices = array();
			foreach ($alldocfiles as $docfile) {
				$reusechoices[$docfile->id] = ((string) ($docfile->label ?? '') !== '' ? $docfile->label : $docfile->filename) . ' (' . dol_print_date($docfile->date_creation, 'dayhour') . ')';
			}
			print $html->selectarray('reuseid', $reusechoices);
		} else {
			print '<span class="opacitymedium">' . $langs->trans("ImmoDiagnosticNoDocReuse") . '</span>';
		}
		print '</td></tr>';
		print '<tr class="oddeven"><td>' . $langs->trans("ImmoDiagnosticDocLabel") . '</td><td><input class="flat minwidth300" type="text" name="doc_label" value=""></td></tr>';
		print '<tr class="oddeven"><td>' . $html->textwithpicto($langs->trans("ImmoDiagnosticDocRef"), $langs->trans("ImmoDiagnosticDocRefHelp"), 1, 'help') . '</td><td><input class="flat minwidth200" type="text" name="doc_ref" value=""></td></tr>';
		print '<tr class="oddeven"><td>' . $langs->trans("ImmoDiagnosticDateEstablishment") . '</td><td>' . $html->selectDate(dol_now(), 'dateest_' . $section . '_', 0, 0, 0) . '</td></tr>';
		print '</table>';

		print '<br>';

		// The table of the types of the section: the code, the
		// description, the shared establishment date, the duration
		// with the core unit picker, the computed validity end, the
		// Definite and Replace checkboxes and the activate button.
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<td>' . $langs->trans("Code") . '</td>';
		print '<td>' . $langs->trans("Description") . '</td>';
		print '<td>' . $langs->trans("ImmoDiagnosticDateEstablishment") . '</td>';
		print '<td>' . $langs->trans("ImmoDiagnosticValidityDuration") . '</td>';
		print '<td>' . $langs->trans("ImmoDiagnosticValidityEnd") . '</td>';
		print '<td class="center">' . $langs->trans("ImmoDiagnosticDefinite") . '</td>';
		print '<td class="center">' . $langs->trans("ImmoDiagnosticReplaceCurrent") . '</td>';
		print '<td class="center">' . $langs->trans("ImmoDiagnosticActivate") . '</td>';
		print '</tr>';

		foreach (ImmoDiagnostic::SECTIONS[$section] as $typecode) {
			$key = $section . '_' . $typecode;
			$label = isset($typelabels[$typecode]) ? $typelabels[$typecode] : $langs->trans(ImmoDiagnostic::TYPE_LABELS[$typecode]);

			$split = ImmoDiagnostic::monthsDuration(ImmoDiagnostic::validityMonths($section, $typecode));
			$defmonths = ($split !== null) ? $split['value'] * ($split['unit'] == 'y' ? 12 : 1) : 0;
			$defunit = ($split !== null) ? $split['unit'] : 'm';

			// The Replace checkbox reads only when the type carries
			// an active occurrence.
			$hasactive = false;
			if (isset($docsbytype[$typecode])) {
				foreach ($docsbytype[$typecode] as $doc) {
					if ((int) $doc->status === 1) {
						$hasactive = true;
					}
				}
			}

			print '<tr class="oddeven" id="diagrow_' . $key . '" data-diagrow="' . $key . '" data-active="0">';
			print '<td>' . dol_escape_htmltag($typecode) . '</td>';
			print '<td>' . dol_escape_htmltag($label) . '</td>';
			print '<td class="nowraponall" id="start_' . $key . '">&nbsp;</td>';
			print '<td class="nowraponall">';
			print '<input type="number" min="1" step="1" class="flat maxwidth50" id="durval_' . $key . '" value="' . ($split !== null ? $split['value'] : '') . '" onchange="diagDurationChanged(\'' . $key . '\')"> ';
			print $html->selectTypeDuration('durunit_' . $key . '_', $defunit, array('w', 'd', 'h', 'i', 's'));
			print '<input type="hidden" name="duration_' . $key . '" id="months_' . $key . '" value="' . $defmonths . '">';
			print '</td>';
			print '<td><input class="flat minwidth100" type="text" placeholder="YYYY-MM-DD" name="end_' . $key . '" id="end_' . $key . '" value="" onchange="diagEndChanged(\'' . $key . '\')"></td>';
			print '<td class="center"><input type="checkbox" name="definite_' . $key . '" id="definite_' . $key . '" value="1" onchange="diagDefiniteChanged(\'' . $key . '\')"></td>';
			print '<td class="center">' . ($hasactive ? '<input type="checkbox" name="replace_' . $key . '" value="1">' : '&nbsp;') . '</td>';
			print '<td class="center"><input type="hidden" name="active_' . $key . '" id="active_' . $key . '" value="0"><button type="button" class="button small" id="diagactivatebtn_' . $key . '" data-labelon="' . dol_escape_htmltag($langs->trans("ImmoDiagnosticActivate")) . '" data-labeloff="' . dol_escape_htmltag($langs->trans("ImmoDiagnosticDeactivate")) . '" onclick="diagToggle(\'' . $key . '\', this)">' . dol_escape_htmltag($langs->trans("ImmoDiagnosticActivate")) . '</button></td>';
			print '</tr>';
		}
		print '</table>';

		print '<br><div class="center">';
		print '<input type="submit" class="button" name="deposit" value="' . dol_escape_htmltag($langs->trans("ImmoDiagnosticDeposit")) . '">';
		print ' <button type="button" class="button" onclick="diagClose(\'' . dol_escape_js($section) . '\')">' . dol_escape_htmltag($langs->trans("Cancel")) . '</button>';
		print '</div>';

		print '</form>';
		print '</div>';
	}

	// The vanilla javascript of the dialogs: the bidirectional
	// duration and validity end, the green and orange selected lines,
	// the shared establishment date of every row.
	?>
<script>
function diagPad(n) { return (n < 10 ? '0' : '') + n; }
function diagStartDate(section) {
	var d = document.getElementById('dateest_' + section + '_day');
	var m = document.getElementById('dateest_' + section + '_month');
	var y = document.getElementById('dateest_' + section + '_year');
	if (!d || !m || !y) { return ''; }
	return y.value + '-' + diagPad(parseInt(m.value, 10)) + '-' + diagPad(parseInt(d.value, 10));
}
function diagUpdateStarts(section) {
	var start = diagStartDate(section);
	var spans = document.querySelectorAll('[id^="start_' + section + '_"]');
	for (var i = 0; i < spans.length; i++) { spans[i].textContent = start; }
}
function diagColor(key) {
	var row = document.getElementById('diagrow_' + key);
	if (!row) { return; }
	row.classList.remove('diag-selected-ok', 'diag-selected-warning');
	if (row.getAttribute('data-active') !== '1') { return; }
	var definite = document.getElementById('definite_' + key);
	if (definite && definite.checked) { row.classList.add('diag-selected-ok'); return; }
	var end = document.getElementById('end_' + key) ? document.getElementById('end_' + key).value : '';
	if (!/^\d{4}-\d{2}-\d{2}$/.test(end)) { return; }
	var p = end.split('-');
	var d = new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
	var today = new Date();
	today.setHours(0, 0, 0, 0);
	row.classList.add(d >= today ? 'diag-selected-ok' : 'diag-selected-warning');
}
function diagRecomputeEnd(key) {
	var months = parseInt(document.getElementById('months_' + key).value, 10);
	if (months > 0) {
		var section = key.split('_')[0];
		var start = diagStartDate(section);
		if (start !== '') {
			var p = start.split('-');
			var d = new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
			d.setMonth(d.getMonth() + months);
			document.getElementById('end_' + key).value = d.getFullYear() + '-' + diagPad(d.getMonth() + 1) + '-' + diagPad(d.getDate());
		}
	}
	diagColor(key);
}
function diagDurationChanged(key) {
	var val = parseInt(document.getElementById('durval_' + key).value, 10);
	var unit = document.getElementById('select_durunit_' + key + '_type_duration').value;
	if (!val || val <= 0) { diagColor(key); return; }
	var months = (unit === 'y') ? val * 12 : val;
	document.getElementById('months_' + key).value = months;
	diagRecomputeEnd(key);
}
function diagEndChanged(key) {
	var end = document.getElementById('end_' + key).value;
	if (!/^\d{4}-\d{2}-\d{2}$/.test(end)) { diagColor(key); return; }
	var section = key.split('_')[0];
	var start = diagStartDate(section);
	if (start === '') { diagColor(key); return; }
	var s = start.split('-'), e = end.split('-');
	var sd = new Date(parseInt(s[0], 10), parseInt(s[1], 10) - 1, parseInt(s[2], 10));
	var ed = new Date(parseInt(e[0], 10), parseInt(e[1], 10) - 1, parseInt(e[2], 10));
	var months = (ed.getFullYear() - sd.getFullYear()) * 12 + (ed.getMonth() - sd.getMonth());
	if (ed.getDate() < sd.getDate()) { months--; }
	if (months < 0) { months = 0; }
	document.getElementById('months_' + key).value = months;
	var unitSel = document.getElementById('select_durunit_' + key + '_type_duration');
	var durEl = document.getElementById('durval_' + key);
	if (months > 0 && months % 12 === 0) { durEl.value = months / 12; unitSel.value = 'y'; }
	else { durEl.value = months; unitSel.value = 'm'; }
	diagColor(key);
}
function diagDefiniteChanged(key) {
	var defEl = document.getElementById('definite_' + key);
	var durEl = document.getElementById('durval_' + key);
	var unitSel = document.getElementById('select_durunit_' + key + '_type_duration');
	var endEl = document.getElementById('end_' + key);
	if (defEl.checked) { durEl.disabled = true; unitSel.disabled = true; endEl.disabled = true; endEl.value = ''; }
	else { durEl.disabled = false; unitSel.disabled = false; endEl.disabled = false; }
	diagColor(key);
}
function diagToggle(key, btn) {
	var row = document.getElementById('diagrow_' + key);
	var active = (row.getAttribute('data-active') === '1');
	row.setAttribute('data-active', active ? '0' : '1');
	// The hidden active field of the row travels with the form: the
	// deposit reads it server side, the toggle keeps it in sync with
	// the selected state of the row.
	var activeinput = document.getElementById('active_' + key);
	if (activeinput) { activeinput.value = active ? '0' : '1'; }
	btn.textContent = active ? btn.getAttribute('data-labelon') : btn.getAttribute('data-labeloff');
	if (active) { row.classList.remove('diag-selected-ok', 'diag-selected-warning'); }
	else {
		// The end the user typed by hand wins; the duration of the
		// line fills an empty end.
		if (document.getElementById('end_' + key).value === '') { diagRecomputeEnd(key); } else { diagColor(key); }
	}
}
function diagOpen(section, precode) {
	document.getElementById('diagoverlay_' + section).style.display = 'block';
	document.getElementById('diagpopup_' + section).style.display = 'block';
	diagUpdateStarts(section);
	if (precode !== '') {
		var key = section + '_' + precode;
		var row = document.getElementById('diagrow_' + key);
		if (row && row.getAttribute('data-active') !== '1') { diagToggle(key, document.getElementById('diagactivatebtn_' + key)); }
	}
}
function diagClose(section) {
	document.getElementById('diagoverlay_' + section).style.display = 'none';
	document.getElementById('diagpopup_' + section).style.display = 'none';
}
function diagSourceChanged(section) {
	var isreuse = (document.getElementById('source_' + section + '_reuse') !== null && document.getElementById('source_' + section + '_reuse').checked);
	document.getElementById('uploadzone_' + section).style.display = isreuse ? 'none' : '';
	document.getElementById('reusezone_' + section).style.display = isreuse ? '' : 'none';
}
var diagSections = ['lessor', 'seller'];
for (var diags = 0; diags < diagSections.length; diags++) {
	(function(section) {
		var parts = ['_day', '_month', '_year'];
		for (var p = 0; p < parts.length; p++) {
			var el = document.getElementById('dateest_' + section + parts[p]);
			if (el) { el.addEventListener('change', function() { diagStartChanged(section); }); }
		}
	})(diagSections[diags]);
}
function diagStartChanged(section) {
	diagUpdateStarts(section);
	var rows = document.querySelectorAll('[data-diagrow^="' + section + '_"]');
	for (var i = 0; i < rows.length; i++) {
		var key = rows[i].getAttribute('data-diagrow');
		if (rows[i].getAttribute('data-active') === '1') { diagRecomputeEnd(key); }
	}
}
diagUpdateStarts('lessor');
diagUpdateStarts('seller');
</script>
	<?php
}

// End of page
llxFooter();
$db->close();

/**
 * Print one occurrence row of the documents cell of a type: the
 * official reference opening its file, the establishment date, the
 * validity end in red when it passed, the state of the occurrence
 * and, with the write permission, the Modify link and the Delete
 * button.
 *
 * @param ImmoDiagnostic $doc      The occurrence to print
 * @param bool           $replaced True when the occurrence was replaced by a newer one
 * @return void
 */
function print_diag_occurrence_row($doc, $replaced)
{
	global $object, $diagnosticdir, $today, $langs, $permissiontoadd;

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

	print '<tr' . ($replaced ? ' class="diag-replaced"' : '') . '>';
	print '<td>';
	if ($hasfile) {
		print '<a href="' . $fileurl . '">' . dol_escape_htmltag($shownref) . '</a>';
	} else {
		print dol_escape_htmltag($shownref);
	}
	print '</td>';
	print '<td class="nowraponall">' . ($estdate !== '' ? dol_print_date($estdate, 'day') : '&nbsp;') . '</td>';
	print '<td class="nowraponall' . ($expireddoc ? ' error' : '') . '">' . ($valend !== '' ? dol_print_date($valend, 'day') : $langs->trans("ImmoDiagnosticDefinite")) . '</td>';
	print '<td class="nowraponall">';
	if ($replaced) {
		print '<span class="opacitymedium">' . $langs->trans("ImmoDiagnosticReplaced") . '</span>';
	} elseif ($expireddoc) {
		print '<span class="error">' . $langs->trans("ImmoDiagnosticExpired") . '</span>';
	} elseif ($valend === '') {
		print $langs->trans("ImmoDiagnosticDefinite");
	} else {
		print $langs->trans("ImmoDiagnosticValid");
	}
	print '</td>';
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
