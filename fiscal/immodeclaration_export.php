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
 * \file        fiscal/immodeclaration_export.php
 * \ingroup     ultimateimmo
 * \brief       The exports of the declaration report of the
 *              fiscalite part 2 (SPECIFICATION.md, the year-profile
 *              reports): the rows of the open declaration tab with
 *              the justification of every case and the references
 *              of its source pieces, in PDF through the core
 *              TCPDF, in spreadsheet through the minimal xlsx
 *              writer and as the ZIP dossier of the justification:
 *              the manifest opens the directory with the exports
 *              beside it and one page per family of pieces, every
 *              piece carrying its anchor.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/pdf.lib.php';
dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immoifi.class.php');
dol_include_once('/ultimateimmo/class/fiscal/imofiscalprofile.class.php');
dol_include_once('/ultimateimmo/class/fiscal/imofiscalreport.class.php');
dol_include_once('/ultimateimmo/class/fiscal/imofiscaljustification.class.php');
dol_include_once('/ultimateimmo/fiscal/export/imofiscalxlsx.class.php');

/**
 * Refuse the export with a rendered page: the smoke run reads the
 * page without parameters, the export always opens on an owner and
 * a report.
 *
 * @param string $message The refusal message, already translated
 * @return void
 */
function immo_declaration_export_refuse($message)
{
	global $db, $langs;
	setEventMessages($message, null, 'errors');
	llxHeader('', $langs->trans("ImmoFiscalTitleDeclarations"));
	print load_fiche_titre($langs->trans("ImmoFiscalTitleDeclarations"));
	print '<div class="opacitymedium">' . $message . '</div>';
	llxFooter();
	$db->close();
	exit();
}

/**
 * Escape a text for the standalone html pages of the ZIP dossier.
 *
 * @param  string $value The raw text
 * @return string The escaped text
 */
function immo_declaration_export_htmlesc($value)
{
	return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * The PDF bytes of the declaration report: the report table, the
 * justification of every case and the references of its pieces.
 *
 * @param  string $filename  The base name of the export
 * @param  string $tabtitle   The title of the open tab
 * @param  string $ownername  The recalled owner
 * @param  int    $year       The fiscal year
 * @param  array  $blocks     The justification blocks
 * @param  array  $blocklabels The labels of the blocks
 * @return string The PDF bytes
 */
function immo_declaration_export_pdf($filename, $tabtitle, $ownername, $year, array $blocks, array $blocklabels)
{
	global $langs;

	// The PDF export through the core TCPDF: the report table, the
	// justification of every case and the references of its pieces.
	$pdf = pdf_getInstance('');
	$pdf->SetAutoPageBreak(1, 30);
	$pdf->SetTitle($langs->trans("ImmoFiscalTitleDeclarations") . ' ' . $tabtitle . ' ' . $year);
	$pdf->AddPage();
	$font = pdf_getPDFFont($langs);

	$pdf->SetFont($font, 'B', 13);
	$pdf->Write(7, $langs->trans("ImmoFiscalTitleDeclarations") . ' - ' . $tabtitle, '', false, '', 'L');
	$pdf->Ln(7);
	$pdf->SetFont($font, '', 10);
	$pdf->Write(5, $langs->trans("ImmoFiscalOwner") . ' : ' . $ownername, '', false, '', 'L');
	$pdf->Ln(5);
	$pdf->Write(5, $langs->trans("ImmoFiscalYear") . ' : ' . $year, '', false, '', 'L');
	$pdf->Ln(8);

	$pdf->SetFont($font, 'B', 9);
	$pdf->Cell(30, 5, $langs->trans("ImmoFiscalBox"), 0, 0, 'L', false, '', 0, false, 'T', 'M');
	$pdf->Cell(110, 5, $langs->trans("ImmoFiscalLabel"), 0, 0, 'L', false, '', 0, false, 'T', 'M');
	$pdf->Cell(40, 5, $langs->trans("ImmoFiscalAmount"), 0, 1, 'R', false, '', 0, false, 'T', 'M');
	$pdf->SetFont($font, '', 9);
	foreach ($blocks as $block) {
		$pdf->Cell(30, 5, (string) $block['case'], 0, 0, 'L', false, '', 0, false, 'T', 'M');
		$pdf->Cell(110, 5, ((string) $block['labelkey'] !== '' ? $langs->trans((string) $block['labelkey']) : (string) $block['label']), 0, 0, 'L', false, '', 0, false, 'T', 'M');
		$pdf->Cell(40, 5, number_format((float) $block['amount'], 2, ',', ' '), 0, 1, 'R', false, '', 0, false, 'T', 'M');
	}
	$pdf->Ln(8);

	$pdf->SetFont($font, 'B', 11);
	$pdf->Write(6, $langs->trans("ImmoFiscalJustifications"), '', false, '', 'L');
	$pdf->Ln(7);
	$pdf->SetFont($font, '', 8);
	foreach ($blocks as $index => $block) {
		$justtexts = array();
		foreach ($block['notekeys'] as $notekey) {
			$justtexts[] = $langs->trans((string) $notekey);
		}
		if (count($justtexts) > 0) {
			$pdf->SetFont($font, 'B', 8);
			$pdf->Write(4, $langs->trans("ImmoFiscalJustCase") . ' ' . (string) $block['case'] . ' - ' . $blocklabels[$index], '', false, '', 'L');
			$pdf->Ln(4);
			$pdf->SetFont($font, '', 8);
			$pdf->MultiCell(0, 4, join(' ', $justtexts), 0, 'L', false, 1, '', '', true, 0, false, true, 0, 'T', false);
		}
		$refs = array();
		foreach ($block['pieces'] as $piece) {
			if ((string) $piece['ref'] !== '' && !in_array((string) $piece['ref'], $refs, true)) {
				$refs[] = (string) $piece['ref'];
			}
		}
		if (count($refs) > 0) {
			$pdf->MultiCell(0, 4, $langs->trans("ImmoFiscalJustPieces") . ' : ' . join(', ', $refs), 0, 'L', false, 1, '', '', true, 0, false, true, 0, 'T', false);
		}
		$pdf->Ln(2);
	}

	$pdf->Close();
	return $pdf->Output($filename . '.pdf', 'S');
}

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Get parameters: the export action, the fiscal year (default: the
// previous calendar year), the owner and the declaration tab.
$nowarray = dol_getdate(dol_now());
$year = GETPOSTINT('year');
if ($year <= 0) {
	$year = (int) $nowarray['year'] - 1;
}
$fk_owner = GETPOSTINT('fk_owner');
$formkey = GETPOST('form', 'aZ09');
$action = GETPOST('action', 'aZ09');

// Security check
$permissiontoread = $user->rights->ultimateimmo->fiscal->read;
if (empty($permissiontoread)) {
	accessforbidden();
}

if ($action !== 'pdf' && $action !== 'xlsx' && $action !== 'zip') {
	immo_declaration_export_refuse($langs->trans("ImmoFiscalSelectOwner"));
}
if ($fk_owner <= 0) {
	immo_declaration_export_refuse($langs->trans("ImmoFiscalSelectOwner"));
}

// The year profile of the export, the report page refusing without
// any profile.
$profile = ImoFiscalProfile::load($year);
if ($profile === null) {
	immo_declaration_export_refuse($langs->trans("ImmoFiscalNoProfile", $year));
}

// The open declaration tab of the export, the tab list of the year
// deciding the fallback.
$forms = ImoFiscalReport::declarationForms($profile);
$current = null;
foreach ($forms as $candidate) {
	if ((string) $candidate['key'] === $formkey) {
		$current = $candidate;
	}
}
if ($current === null) {
	$current = $forms[0];
}

// The figures and the rows of the open tab, the report page reading
// the same rows.
$report = new ImoFiscalReport($db);
$figures = array();
if ((string) $current['key'] !== 'IFI') {
	$figures = $report->figures($profile, $fk_owner, $year);
}
$snapshot = null;
if ((string) $current['key'] === 'IFI') {
	if (!$current['active']) {
		immo_declaration_export_refuse($langs->trans("ImmoFiscalFamilyInactive"));
	}
	$ifiobj = new ImmoIfi($db);
	$snapshot = $ifiobj->fetchByOwnerYear($fk_owner, $year);
	if ($snapshot === null) {
		immo_declaration_export_refuse($langs->trans("ImmoFiscalNoIfiSnapshot"));
	}
}
if ((string) $current['key'] === 'MEUBLE' && !$current['active']) {
	immo_declaration_export_refuse($langs->trans("ImmoFiscalFamilyInactive"));
}
$rows = ImoFiscalReport::tabRows($profile, $figures, (string) $current['key'], $snapshot);

// The owner recalled on the export.
$owner = new ImmoOwner($db);
$ownername = (string) $fk_owner;
if ($owner->fetch($fk_owner) > 0) {
	$ownername = trim(((string) $owner->firstname) . ' ' . ((string) $owner->lastname));
}

// The justification blocks of every case, the pieces with their
// references traveling with the export.
$justification = new ImoFiscalJustification($db);
$blocks = $justification->blocks($profile, $rows, $fk_owner, $year);

$tabtitle = $langs->trans((string) $current['titlekey']);
$filename = 'declaration_' . strtolower(str_replace(array('-', 'SPE'), array('', 'spe'), (string) $current['key'])) . '_' . $year . '_' . $fk_owner;

// The label of a report row, the label key first.
$blocklabels = array();
foreach ($blocks as $block) {
	$blocklabels[] = ((string) $block['labelkey'] !== '' ? $langs->trans((string) $block['labelkey']) : (string) $block['label']);
}

if ($action === 'pdf') {
	// The PDF download: the report bytes built once, the ZIP
	// dossier reusing them.
	$pdfbytes = immo_declaration_export_pdf($filename, $tabtitle, $ownername, $year, $blocks, $blocklabels);
	header('Content-Type: application/pdf');
	header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
	header('Content-Length: ' . strlen($pdfbytes));
	print $pdfbytes;
	$db->close();
	exit();
}

// The spreadsheet export: the declaration sheet with the
// justifications and the pieces sheet with the detail of the
// computation, the references of every piece recalled.
$declrows = array();
$declrows[] = array($langs->trans("ImmoFiscalTitleDeclarations"), $tabtitle);
$declrows[] = array($langs->trans("ImmoFiscalOwner"), $ownername);
$declrows[] = array($langs->trans("ImmoFiscalYear"), $year);
$declrows[] = array('');
$declrows[] = array($langs->trans("ImmoFiscalJustCase"), $langs->trans("ImmoFiscalLabel"), $langs->trans("ImmoFiscalAmount"), $langs->trans("ImmoFiscalJustification"), $langs->trans("ImmoFiscalJustPieces"));
foreach ($blocks as $index => $block) {
	$justtexts = array();
	foreach ($block['notekeys'] as $notekey) {
		$justtexts[] = $langs->trans((string) $notekey);
	}
	$refs = array();
	foreach ($block['pieces'] as $piece) {
		if ((string) $piece['ref'] !== '' && !in_array((string) $piece['ref'], $refs, true)) {
			$refs[] = (string) $piece['ref'];
		}
	}
	$declrows[] = array((string) $block['case'], $blocklabels[$index], (float) $block['amount'], join(' ', $justtexts), join(', ', $refs));
}

$picerows = array();
$picerows[] = array($langs->trans("ImmoFiscalJustCase"), $langs->trans("ImmoFiscalPieceType"), $langs->trans("Ref"), $langs->trans("Label"), $langs->trans("Property"), $langs->trans("Date"), $langs->trans("ImmoFiscalAmount"));
foreach ($blocks as $block) {
	foreach ($block['pieces'] as $piece) {
		$picerows[] = array(
			(string) $block['case'],
			$langs->trans((string) $piece['typekey']),
			(string) $piece['ref'],
			(string) $piece['label'],
			(string) $piece['property'],
			(string) $piece['date'],
			(float) $piece['amount']
		);
	}
}

$xlsx = ImoFiscalXlsx::build(array(
	array('name' => 'Declaration', 'rows' => $declrows),
	array('name' => 'Pieces', 'rows' => $picerows)
));
if ($action === 'xlsx') {
	// The spreadsheet download.
	if ($xlsx === '') {
		immo_declaration_export_refuse($langs->trans("ImmoFiscalExportNoZip"));
	}
	header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
	header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
	header('Content-Length: ' . strlen($xlsx));
	print $xlsx;
	$db->close();
	exit();
}

// The ZIP dossier of the justification: the manifest opens the
// directory, the PDF and the spreadsheet travel beside it and
// every family of pieces reads its own page with the anchor of
// every piece, the manifest linking the references.
$pdfbytes = immo_declaration_export_pdf($filename, $tabtitle, $ownername, $year, $blocks, $blocklabels);
if ($xlsx === '' || $pdfbytes === '') {
	immo_declaration_export_refuse($langs->trans("ImmoFiscalExportZipNoZip"));
}

$exportdir = $conf->ultimateimmo->dir_output . '/temp/declaration_export/' . (int) $user->id;
if (dol_is_dir($exportdir)) {
	dol_delete_dir_recursive($exportdir);
}
dol_mkdir($exportdir);

// The pieces grouped per family page, every piece of a family
// once, the anchors of the manifest read from the same walk.
$familyfiles = array(
	'ImmoFiscalPieceReceipt' => 'receipts',
	'ImmoFiscalPieceCost' => 'costs',
	'ImmoFiscalPieceLoan' => 'loans',
	'ImmoFiscalPieceScpi' => 'scpi',
	'ImmoFiscalPieceMeuble' => 'meuble'
);
$familypieces = array();
$familylabels = array();
foreach ($blocks as $block) {
	foreach ($block['pieces'] as $piece) {
		$typekey = (string) $piece['typekey'];
		$family = array_key_exists($typekey, $familyfiles) ? $familyfiles[$typekey] : 'pieces';
		$familylabels[$family] = $langs->trans($typekey);
		$piecekey = $typekey . '|' . (string) $piece['ref'] . '|' . (string) $piece['amount'];
		if (!array_key_exists($piecekey, $familypieces)) {
			$familypieces[$piecekey] = array('family' => $family, 'piece' => $piece);
		}
	}
}

// One page per family, every piece of the family once with its
// anchor, the reference of a piece keeping the first anchor.
$pages = array();
$refanchors = array();
$familycounts = array();
if (count($familypieces) > 0) {
	dol_mkdir($exportdir . '/pieces');
}
foreach ($familypieces as $entry) {
	$family = (string) $entry['family'];
	/** @var array<string, mixed> $piece */
	$piece = $entry['piece'];
	if (!array_key_exists($family, $pages)) {
		$pages[$family] = array();
		$familycounts[$family] = 0;
		$pages[$family][] = '<!DOCTYPE html>' . "\n";
		$pages[$family][] = '<html><head><meta charset="UTF-8"><title>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalJustPieces")) . '</title></head><body>' . "\n";
		$pages[$family][] = '<h1>' . immo_declaration_export_htmlesc((string) $familylabels[$family] . ' - ' . $tabtitle . ' ' . $year) . '</h1>' . "\n";
		$pages[$family][] = '<table border="1" cellpadding="4" cellspacing="0">' . "\n";
		$pages[$family][] = '<tr><th>' . immo_declaration_export_htmlesc($langs->trans("Ref")) . '</th><th>' . immo_declaration_export_htmlesc($langs->trans("Label")) . '</th><th>' . immo_declaration_export_htmlesc($langs->trans("Property")) . '</th><th>' . immo_declaration_export_htmlesc($langs->trans("Date")) . '</th><th>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalAmount")) . '</th></tr>' . "\n";
	}
	$familycounts[$family]++;
	$anchor = 'p' . (string) $familycounts[$family];
	$pieceref = (string) $piece['ref'];
	if ($pieceref !== '' && !array_key_exists($pieceref, $refanchors)) {
		$refanchors[$pieceref] = 'pieces/' . $family . '.html#' . $anchor;
	}
	$pages[$family][] = '<tr id="' . $anchor . '"><td>' . immo_declaration_export_htmlesc($pieceref) . '</td><td>' . immo_declaration_export_htmlesc((string) $piece['label']) . '</td><td>' . immo_declaration_export_htmlesc((string) $piece['property']) . '</td><td>' . immo_declaration_export_htmlesc((string) $piece['date']) . '</td><td>' . immo_declaration_export_htmlesc(number_format((float) $piece['amount'], 2, ',', ' ')) . '</td></tr>' . "\n";
}
foreach ($pages as $family => $pagelines) {
	$pagelines[] = '</table>' . "\n" . '</body></html>' . "\n";
	file_put_contents($exportdir . '/pieces/' . $family . '.html', join('', $pagelines));
}

// The manifest of the dossier: the owner and the year, the
// exports, the justification of every case with its pieces
// linked to their anchors, then the directory of the pages.
$manifest = '<!DOCTYPE html>' . "\n";
$manifest .= '<html><head><meta charset="UTF-8"><title>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalZipManifest")) . '</title></head><body>' . "\n";
$manifest .= '<h1>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalTitleDeclarations") . ' - ' . $tabtitle) . '</h1>' . "\n";
$manifest .= '<p>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalOwner") . ' : ' . $ownername) . '</p>' . "\n";
$manifest .= '<p>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalYear") . ' : ' . $year) . '</p>' . "\n";
$manifest .= '<h2>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalZipExports")) . '</h2>' . "\n";
$manifest .= '<ul>' . "\n";
$manifest .= '<li><a href="' . immo_declaration_export_htmlesc($filename . '.pdf') . '">' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalExportPdf")) . '</a></li>' . "\n";
$manifest .= '<li><a href="' . immo_declaration_export_htmlesc($filename . '.xlsx') . '">' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalExportXlsx")) . '</a></li>' . "\n";
$manifest .= '</ul>' . "\n";
$manifest .= '<h2>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalJustifications")) . '</h2>' . "\n";
$manifest .= '<table border="1" cellpadding="4" cellspacing="0">' . "\n";
$manifest .= '<tr><th>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalJustCase")) . '</th><th>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalLabel")) . '</th><th>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalAmount")) . '</th><th>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalJustification")) . '</th><th>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalJustPieces")) . '</th></tr>' . "\n";
foreach ($blocks as $index => $block) {
	$justtexts = array();
	foreach ($block['notekeys'] as $notekey) {
		$justtexts[] = $langs->trans((string) $notekey);
	}
	$piecerefs = array();
	foreach ($block['pieces'] as $piece) {
		$pieceref = (string) $piece['ref'];
		if ($pieceref !== '' && !in_array($pieceref, $piecerefs, true)) {
			$piecerefs[] = $pieceref;
		}
	}
	$piecestd = '';
	$firstref = true;
	foreach ($piecerefs as $pieceref) {
		if (!$firstref) {
			$piecestd .= ', ';
		}
		if (array_key_exists($pieceref, $refanchors)) {
			$piecestd .= '<a href="' . immo_declaration_export_htmlesc($refanchors[$pieceref]) . '">' . immo_declaration_export_htmlesc($pieceref) . '</a>';
		} else {
			$piecestd .= immo_declaration_export_htmlesc($pieceref);
		}
		$firstref = false;
	}
	$manifest .= '<tr><td>' . immo_declaration_export_htmlesc((string) $block['case']) . '</td><td>' . immo_declaration_export_htmlesc($blocklabels[$index]) . '</td><td>' . immo_declaration_export_htmlesc(number_format((float) $block['amount'], 2, ',', ' ')) . '</td><td>' . immo_declaration_export_htmlesc(join(' ', $justtexts)) . '</td><td>' . $piecestd . '</td></tr>' . "\n";
}
$manifest .= '</table>' . "\n";
if (count($familycounts) > 0) {
	$manifest .= '<h2>' . immo_declaration_export_htmlesc($langs->trans("ImmoFiscalJustPieces")) . '</h2>' . "\n";
	$manifest .= '<ul>' . "\n";
	foreach ($familycounts as $family => $count) {
		$manifest .= '<li><a href="' . immo_declaration_export_htmlesc('pieces/' . $family . '.html') . '">' . immo_declaration_export_htmlesc((string) $familylabels[$family]) . '</a> (' . $count . ')</li>' . "\n";
	}
	$manifest .= '</ul>' . "\n";
}
$manifest .= '</body></html>' . "\n";

// The exports beside the manifest, then the compressed dossier.
file_put_contents($exportdir . '/manifest.html', $manifest);
file_put_contents($exportdir . '/' . $filename . '.pdf', $pdfbytes);
file_put_contents($exportdir . '/' . $filename . '.xlsx', $xlsx);
$zippath = $exportdir . '.zip';
$resultzip = dol_compress_dir($exportdir, $zippath, 'zip');
if ($resultzip < 1 || !dol_is_file($zippath)) {
	if (dol_is_dir($exportdir)) {
		dol_delete_dir_recursive($exportdir);
	}
	immo_declaration_export_refuse($langs->trans("ImmoFiscalExportZipNoZip"));
}
$zipbytes = file_get_contents($zippath);
unlink($zippath);
dol_delete_dir_recursive($exportdir);
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $filename . '.zip"');
header('Content-Length: ' . strlen($zipbytes));
print $zipbytes;
$db->close();
exit();
