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
 *              TCPDF and in spreadsheet through the minimal xlsx
 *              writer, the pieces sheet carrying the detail of
 *              the computation.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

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

if ($action !== 'pdf' && $action !== 'xlsx') {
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
	$pdf->Output($filename . '.pdf', 'D');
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
if ($xlsx === '') {
	immo_declaration_export_refuse($langs->trans("ImmoFiscalExportNoZip"));
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
header('Content-Length: ' . strlen($xlsx));
print $xlsx;
$db->close();
exit();
