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
 *              piece carrying its anchor, the PDF documents
 *              already built for the cited receipts travelling
 *              beside their family page and the manifest listing
 *              them. The amounts read as the
 *              debit and credit detail of every case closing on
 *              the value of the case, the generation checking the
 *              closing and carrying the gap when it fails, the
 *              spreadsheet cells of the pieces and of the cases
 *              carrying their defined name and the computed cases
 *              a formula over the named cells, never a literal.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/pdf.lib.php';
dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immoifi.class.php');
dol_include_once('/ultimateimmo/class/fiscal/immofiscalprofile.class.php');
dol_include_once('/ultimateimmo/class/fiscal/immofiscalreport.class.php');
dol_include_once('/ultimateimmo/class/fiscal/immofiscaljustification.class.php');
dol_include_once('/ultimateimmo/fiscal/export/immofiscalxlsx.class.php');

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
	llxHeader('', $langs->transnoentities("ImmoFiscalTitleDeclarations"));
	print load_fiche_titre($langs->transnoentities("ImmoFiscalTitleDeclarations"));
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
 * The biens of the owner in their display order: the position
 * column of the property orders the recall, the reference closing
 * the ties, so the exports and the interface present the biens in
 * the same order.
 *
 * @param  int $ownerId The owner the biens belong to
 * @return array<int, array{ref: string, label: string}> The biens of the owner
 */
function immo_declaration_export_properties($ownerId)
{
	global $db, $conf;
	$properties = array();
	$sql = "SELECT p.ref AS ref, p.label AS label";
	$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty as p";
	$sql .= " WHERE p.fk_owner = " . (int) $ownerId;
	$sql .= " AND p.entity = " . (int) $conf->entity;
	$sql .= " ORDER BY p.position, p.ref";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$properties[] = array(
				'ref' => (string) ($obj->ref !== null ? $obj->ref : ''),
				'label' => (string) ($obj->label !== null ? $obj->label : '')
			);
		}
		$db->free($resql);
	}
	return $properties;
}

/**
 * The PDF bytes of the declaration report: the report table, the
 * recall of the biens, the internal check summarised and read
 * per case, the justification of every case with its debit and
 * credit detail closing on the amount of the case, the verdict of
 * the internal check printed under the case, red when it fails.
 *
 * @param  string $filename   The base name of the export
 * @param  string $tabtitle   The title of the open tab
 * @param  string $ownername  The recalled owner
 * @param  int    $year       The fiscal year
 * @param  array  $blocks     The justification blocks
 * @param  array  $blocklabels The labels of the blocks
 * @param  array<int, array{ref: string, label: string}> $properties The biens of the owner
 * @param  array<string, float> $rowamounts The amounts of the rows keyed by rowkey
 * @param  array<int, array{state: string, value: float|null, gap: float}> $checkstates The internal check of every block
 * @param  array<string, mixed> $figures The figures of the year and owner
 * @return string The PDF bytes
 */
function immo_declaration_export_pdf($filename, $tabtitle, $ownername, $year, array $blocks, array $blocklabels, array $properties, array $rowamounts, array $checkstates, array $figures)
{
	global $langs, $db;

	// The PDF export through the core TCPDF: the report table, the
	// justification of every case and the references of its pieces.
	$pdf = pdf_getInstance('');
	$pdf->SetAutoPageBreak(1, 30);
	$pdf->SetTitle($langs->transnoentities("ImmoFiscalTitleDeclarations") . ' ' . $tabtitle . ' ' . $year);
	$pdf->AddPage();
	$font = pdf_getPDFFont($langs);

	$pdf->SetFont($font, 'B', 13);
	$pdf->Write(7, $langs->transnoentities("ImmoFiscalTitleDeclarations") . ' - ' . $tabtitle, '', false, '', 'L');
	$pdf->Ln(7);
	$pdf->SetFont($font, '', 10);
	$pdf->Write(5, $langs->transnoentities("ImmoFiscalOwner") . ' : ' . $ownername, '', false, '', 'L');
	$pdf->Ln(5);
	$pdf->Write(5, $langs->transnoentities("ImmoFiscalYear") . ' : ' . $year, '', false, '', 'L');
	$pdf->Ln(5);

	// The recall of the biens: the indices the pieces cite read
	// against the biens they name, in the display order of the
	// position column.
	if (count($properties) > 0) {
		$pdf->SetFont($font, 'B', 9);
		$pdf->Write(5, $langs->transnoentities("ImmoFiscalProperties"), '', false, '', 'L');
		$pdf->Ln(4);
		$pdf->SetFont($font, '', 8);
		foreach ($properties as $property) {
			$pdf->Write(3.5, '  ' . (string) $property['ref'] . ' - ' . (string) $property['label'], '', false, '', 'L');
			$pdf->Ln(3.5);
		}
		$pdf->Ln(3);
	}

	$pdf->SetFont($font, 'B', 9);
	$pdf->Cell(30, 5, $langs->transnoentities("ImmoFiscalBox"), 0, 0, 'L', false, '', 0, false, 'T', 'M');
	$pdf->Cell(110, 5, $langs->transnoentities("ImmoFiscalLabel"), 0, 0, 'L', false, '', 0, false, 'T', 'M');
	$pdf->Cell(40, 5, $langs->transnoentities("ImmoFiscalAmountHt"), 0, 1, 'R', false, '', 0, false, 'T', 'M');
	$pdf->SetFont($font, '', 9);
	foreach ($blocks as $block) {
		$pdf->Cell(30, 5, (string) $block['case'], 0, 0, 'L', false, '', 0, false, 'T', 'M');
		$pdf->Cell(110, 5, ((string) $block['labelkey'] !== '' ? $langs->transnoentities((string) $block['labelkey']) : (string) $block['label']), 0, 0, 'L', false, '', 0, false, 'T', 'M');
		$pdf->Cell(40, 5, number_format((float) $block['amount'], 2, ',', ' '), 0, 1, 'R', false, '', 0, false, 'T', 'M');
	}
	$pdf->Ln(8);

	$pdf->SetFont($font, 'B', 11);
	$pdf->Write(6, $langs->transnoentities("ImmoFiscalJustifications"), '', false, '', 'L');
	$pdf->Ln(7);
	$pdfcheckcounters = array(
		ImmoFiscalReport::CHECK_OK => 0,
		ImmoFiscalReport::CHECK_FAILED => 0,
		ImmoFiscalReport::CHECK_NONE => 0
	);
	foreach ($checkstates as $checkstate) {
		$pdfcheckcounters[$checkstate['state']]++;
	}
	$pdf->SetFont($font, 'B', 8);
	if ($pdfcheckcounters[ImmoFiscalReport::CHECK_FAILED] > 0) {
		$pdf->SetTextColor(255, 0, 0);
		$pdf->Write(4, $langs->transnoentities("ImmoFiscalCheckSummaryFailed", $pdfcheckcounters[ImmoFiscalReport::CHECK_FAILED]), '', false, '', 'L');
		$pdf->SetTextColor(0, 0, 0);
	} else {
		$pdf->Write(4, $langs->transnoentities("ImmoFiscalCheckSummary", count($blocks), $pdfcheckcounters[ImmoFiscalReport::CHECK_OK], $pdfcheckcounters[ImmoFiscalReport::CHECK_NONE], $pdfcheckcounters[ImmoFiscalReport::CHECK_FAILED]), '', false, '', 'L');
	}
	$pdf->Ln(5);
	$pdf->SetFont($font, '', 8);
	foreach ($blocks as $index => $block) {
		$justtexts = array();
		foreach ($block['notekeys'] as $notekey) {
			$justtexts[] = $langs->transnoentities((string) $notekey);
		}
		if (count($justtexts) > 0) {
			$pdf->SetFont($font, 'B', 8);
			$pdf->Write(4, $langs->transnoentities("ImmoFiscalJustCase") . ' ' . (string) $block['case'] . ' - ' . $blocklabels[$index], '', false, '', 'L');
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
			$pdf->MultiCell(0, 4, $langs->transnoentities("ImmoFiscalJustPieces") . ' : ' . join(', ', $refs), 0, 'L', false, 1, '', '', true, 0, false, true, 0, 'T', false);
		}

		// The debit and credit detail of the case: every piece on
		// its direction, the running total closing on the amount
		// of the case, the verdict of the internal check reading
		// under the detail, red with the gap when it fails.
		/** @var array<int, array<string, mixed>> $detailpieces */
		$detailpieces = is_array($block['pieces']) ? $block['pieces'] : array();
		if (count($detailpieces) > 0) {
			$running = 0.0;
			$pdf->SetFont($font, 'B', 7);
			$pdf->Cell(40, 4, $langs->transnoentities("Ref"), 0, 0, 'L', false, '', 0, false, 'T', 'M');
			$pdf->Cell(55, 4, $langs->transnoentities("Label"), 0, 0, 'L', false, '', 0, false, 'T', 'M');
			$pdf->Cell(25, 4, $langs->transnoentities("ImmoFiscalDebit"), 0, 0, 'R', false, '', 0, false, 'T', 'M');
			$pdf->Cell(25, 4, $langs->transnoentities("ImmoFiscalCredit"), 0, 0, 'R', false, '', 0, false, 'T', 'M');
			$pdf->Cell(30, 4, $langs->transnoentities("ImmoFiscalRunningTotal"), 0, 1, 'R', false, '', 0, false, 'T', 'M');
			$pdf->SetFont($font, '', 7);
			foreach ($detailpieces as $piece) {
				$amount = (float) $piece['amount'];
				$running += $amount;
				$pdf->Cell(40, 4, dol_trunc((string) $piece['ref'], 24, 'right'), 0, 0, 'L', false, '', 0, false, 'T', 'M');
				$pdf->Cell(55, 4, dol_trunc((string) $piece['label'], 34, 'right'), 0, 0, 'L', false, '', 0, false, 'T', 'M');
				if ((bool) $piece['credit']) {
					$pdf->Cell(25, 4, '', 0, 0, 'R', false, '', 0, false, 'T', 'M');
					$pdf->Cell(25, 4, number_format($amount, 2, ',', ' '), 0, 0, 'R', false, '', 0, false, 'T', 'M');
				} else {
					$pdf->Cell(25, 4, number_format($amount, 2, ',', ' '), 0, 0, 'R', false, '', 0, false, 'T', 'M');
					$pdf->Cell(25, 4, '', 0, 0, 'R', false, '', 0, false, 'T', 'M');
				}
				$pdf->Cell(30, 4, number_format($running, 2, ',', ' '), 0, 1, 'R', false, '', 0, false, 'T', 'M');
			}
			$pdf->SetFont($font, 'B', 7);
			$pdf->Cell(95, 4, $langs->transnoentities("ImmoFiscalCaseTotal") . ' ' . (string) $block['case'], 0, 0, 'L', false, '', 0, false, 'T', 'M');
			$pdf->Cell(50, 4, '', 0, 0, 'R', false, '', 0, false, 'T', 'M');
			$pdf->Cell(30, 4, number_format((float) $block['amount'], 2, ',', ' '), 0, 1, 'R', false, '', 0, false, 'T', 'M');
			$pdf->SetFont($font, '', 8);
		}
		// The verdict of the internal check of the case, printed for
		// every case: ok, failed (probably a bug, in red with the gap)
		// or none when the case justifies itself through a rate or a
		// stored snapshot.
		$pdfcheck = $checkstates[$index];
		$pdf->SetFont($font, '', 7);
		if ($pdfcheck['state'] === ImmoFiscalReport::CHECK_FAILED) {
			$pdf->SetTextColor(255, 0, 0);
			$pdf->Cell(0, 4, $langs->transnoentities("ImmoFiscalCheckFailed", number_format((float) $pdfcheck['gap'], 2, ',', ' ')), 0, 1, 'L', false, '', 0, false, 'T', 'M');
			$pdf->SetTextColor(0, 0, 0);
		} elseif ($pdfcheck['state'] === ImmoFiscalReport::CHECK_NONE) {
			$pdf->Cell(0, 4, $langs->transnoentities("ImmoFiscalCheckNone"), 0, 1, 'L', false, '', 0, false, 'T', 'M');
		} else {
			$pdf->Cell(0, 4, $langs->transnoentities("ImmoFiscalCheckOk"), 0, 1, 'L', false, '', 0, false, 'T', 'M');
		}
		$pdf->SetFont($font, '', 8);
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
	immo_declaration_export_refuse($langs->transnoentities("ImmoFiscalSelectOwner"));
}
if ($fk_owner <= 0) {
	immo_declaration_export_refuse($langs->transnoentities("ImmoFiscalSelectOwner"));
}

// The year profile of the export, the report page refusing without
// any profile.
$profile = ImmoFiscalProfile::load($year);
if ($profile === null) {
	immo_declaration_export_refuse($langs->transnoentities("ImmoFiscalNoProfile", $year));
}

// The open declaration tab of the export, the tab list of the year
// deciding the fallback.
$forms = ImmoFiscalReport::declarationForms($profile);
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
$report = new ImmoFiscalReport($db);
$figures = array();
if ((string) $current['key'] !== 'IFI') {
	$figures = $report->figures($profile, $fk_owner, $year);
}
$snapshot = null;
if ((string) $current['key'] === 'IFI') {
	if (!$current['active']) {
		immo_declaration_export_refuse($langs->transnoentities("ImmoFiscalFamilyInactive"));
	}
	$ifiobj = new ImmoIfi($db);
	$snapshot = $ifiobj->fetchByOwnerYear($fk_owner, $year);
	if ($snapshot === null) {
		immo_declaration_export_refuse($langs->transnoentities("ImmoFiscalNoIfiSnapshot"));
	}
}
if ((string) $current['key'] === 'MEUBLE' && !$current['active']) {
	immo_declaration_export_refuse($langs->transnoentities("ImmoFiscalFamilyInactive"));
}
$rows = ImmoFiscalReport::tabRows($profile, $figures, (string) $current['key'], $snapshot);

// The owner recalled on the export.
$owner = new ImmoOwner($db);
$ownername = (string) $fk_owner;
if ($owner->fetch($fk_owner) > 0) {
	$ownername = trim(((string) $owner->firstname) . ' ' . ((string) $owner->lastname));
}

// The justification blocks of every case, the pieces with their
// references and their debit or credit direction traveling with the
// export.
$justification = new ImmoFiscalJustification($db);
$blocks = $justification->blocks($profile, $rows, $fk_owner, $year);

// The biens of the owner recalled on the exports, the display order
// of the position column.
$properties = immo_declaration_export_properties($fk_owner);

// The stored amounts of the rows keyed by their rowkey: the
// composition terms of the computed cases read them, the internal
// check comparing the rebuilt value with the stored amount.
$rowamounts = array();
foreach ($blocks as $block) {
	$rowamounts[(string) $block['rowkey']] = (float) $block['amount'];
}

// The internal check of every case: the second computation of the
// generation against the declared amount, the verdict reading ok,
// failed (probably a bug) or none, the failures counted for the
// summary banners of the exports.
/** @var array<int, array{state: string, value: float|null, gap: float}> $checkstates */
$checkstates = array();
$failedblocks = 0;
foreach ($blocks as $block) {
	$check = ImmoFiscalReport::checkBlock($block, $figures, $rowamounts);
	$checkstates[] = $check;
	if ($check['state'] === ImmoFiscalReport::CHECK_FAILED) {
		$failedblocks++;
	}
}

$tabtitle = $langs->transnoentities((string) $current['titlekey']);
$filename = 'declaration_' . strtolower(str_replace(array('-', 'SPE'), array('', 'spe'), (string) $current['key'])) . '_' . $year . '_' . $fk_owner;

// The label of a report row, the label key first.
$blocklabels = array();
foreach ($blocks as $block) {
	$blocklabels[] = ((string) $block['labelkey'] !== '' ? $langs->transnoentities((string) $block['labelkey']) : (string) $block['label']);
}

if ($action === 'pdf') {
	// The PDF download: the report bytes built once, the ZIP
	// dossier reusing them.
	$pdfbytes = immo_declaration_export_pdf($filename, $tabtitle, $ownername, $year, $blocks, $blocklabels, $properties, $rowamounts, $checkstates, $figures);
	header('Content-Type: application/pdf');
	header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
	header('Content-Length: ' . strlen($pdfbytes));
	print $pdfbytes;
	$db->close();
	exit();
}

// The named cells of the pieces sheet: every piece once, its name
// telling what it is (the family and the direction of the source
// with the reference of the record), the declaration formulas
// citing the names so the amount of a case reads as the sum of its
// pieces instead of a literal.
$sourcetokens = array(
	'rents' => 'Receipt',
	'loan_interest' => 'Loan',
	'scpi_foncier' => 'ScpiFoncier',
	'scpi_interest' => 'ScpiInterest',
	'meuble_collected' => 'MeubleCollected',
	'meuble_commission' => 'MeubleCommission',
	'meuble_taxe_sejour' => 'MeubleTaxeSejour'
);
$picerows = array();
$picerows[] = array($langs->transnoentities("ImmoFiscalJustCase"), $langs->transnoentities("ImmoFiscalPieceType"), $langs->transnoentities("Ref"), $langs->transnoentities("Label"), $langs->transnoentities("Property"), $langs->transnoentities("Date"), $langs->transnoentities("ImmoFiscalSens"), $langs->transnoentities("ImmoFiscalAmountHt"));
$piecenames = array();
$usednames = array();
$pieceseq = 0;
foreach ($blocks as $block) {
	/** @var array<int, array<string, mixed>> $blockpieces */
	$blockpieces = is_array($block['pieces']) ? $block['pieces'] : array();
	foreach ($blockpieces as $piece) {
		$piecekey = (string) $piece['typekey'] . '|' . (string) $piece['ref'] . '|' . (string) $piece['amount'];
		if (array_key_exists($piecekey, $piecenames)) {
			continue;
		}
		$pieceseq++;
		$source = (string) $piece['source'];
		$token = 'Piece';
		if (array_key_exists($source, $sourcetokens)) {
			$token = $sourcetokens[$source];
		} elseif (strpos($source, 'category:') === 0) {
			$token = 'Cost';
		}
		$baseref = preg_replace('/[^A-Za-z0-9_]/', '', (string) $piece['ref']);
		if ($baseref === null || $baseref === '') {
			$baseref = 's' . $pieceseq;
		}
		$basename = 'P' . $token . '_' . $baseref;
		$candidatename = $basename;
		$collision = 1;
		while (array_key_exists($candidatename, $usednames)) {
			$collision++;
			$candidatename = $basename . '_' . $collision;
		}
		$usednames[$candidatename] = true;
		$piecenames[$piecekey] = $candidatename;
		$picerows[] = array(
			(string) $block['case'],
			$langs->transnoentities((string) $piece['typekey']),
			(string) $piece['ref'],
			(string) $piece['label'],
			(string) $piece['property'],
			(string) $piece['date'],
			((bool) $piece['credit'] ? $langs->transnoentities("ImmoFiscalCredit") : $langs->transnoentities("ImmoFiscalDebit")),
			array('v' => (float) $piece['amount'], 'name' => $candidatename)
		);
	}
}

// The defined names of the declaration cells: the form with the
// readable name of the row (D_2044_Rents, D_2044_TotalCharges,
// D_2044_Result), so the formulas of the computed cases read as
// what they compute.
$declnamecache = array();
$decnamebyrowkey = array();
foreach ($blocks as $block) {
	$formtoken = preg_replace('/[^A-Za-z0-9]/', '', (string) $block['form']);
	if ($formtoken === null || $formtoken === '') {
		$formtoken = 'DECL';
	}
	$camel = '';
	foreach (explode('_', (string) $block['rowkey']) as $part) {
		$camel .= ucfirst($part);
	}
	$basename = 'D_' . $formtoken . '_' . $camel;
	$candidatename = $basename;
	$collision = 1;
	while (array_key_exists($candidatename, $usednames)) {
		$collision++;
		$candidatename = $basename . '_' . $collision;
	}
	$usednames[$candidatename] = true;
	$declnamecache[] = $candidatename;
	$decnamebyrowkey[(string) $block['rowkey']] = $candidatename;
}

// The spreadsheet export: the declaration sheet with the
// justifications, the named amount cells and the formulas over the
// pieces, the pieces sheet with the detail of the computation and
// the directory of the biens.
$declrows = array();
$declrows[] = array($langs->transnoentities("ImmoFiscalTitleDeclarations"), $tabtitle);
$declrows[] = array($langs->transnoentities("ImmoFiscalOwner"), $ownername);
$declrows[] = array($langs->transnoentities("ImmoFiscalYear"), $year);
$declrows[] = array('');
$declrows[] = array($langs->transnoentities("ImmoFiscalJustCase"), $langs->transnoentities("ImmoFiscalLabel"), $langs->transnoentities("ImmoFiscalAmountHt"), $langs->transnoentities("ImmoFiscalJustification"), $langs->transnoentities("ImmoFiscalJustPieces"), $langs->transnoentities("ImmoFiscalCheck"));
foreach ($blocks as $index => $block) {
	$justtexts = array();
	foreach ($block['notekeys'] as $notekey) {
		$justtexts[] = $langs->transnoentities((string) $notekey);
	}
	$refs = array();
	foreach ($block['pieces'] as $piece) {
		if ((string) $piece['ref'] !== '' && !in_array((string) $piece['ref'], $refs, true)) {
			$refs[] = (string) $piece['ref'];
		}
	}

	// The amount cell: the defined name of the case, the formula
	// over the named piece cells when the case cites pieces, the
	// formula over the named cells of the rows when the case
	// computes itself (the terms without a row reading as their
	// figure literal), a literal only when the case justifies
	// itself through a rate or a stored snapshot.
	$amountcell = array('v' => (float) $block['amount'], 'name' => $declnamecache[$index]);
	/** @var array<int, array<string, mixed>> $casepieces */
	$casepieces = is_array($block['pieces']) ? $block['pieces'] : array();
	/** @var array<int, array{sign: int, key: string}> $casecomputes */
	$casecomputes = is_array($block['computes']) ? $block['computes'] : array();
	if (count($casepieces) > 0) {
		$sumnames = array();
		foreach ($casepieces as $piece) {
			$piecekey = (string) $piece['typekey'] . '|' . (string) $piece['ref'] . '|' . (string) $piece['amount'];
			if (array_key_exists($piecekey, $piecenames)) {
				$sumnames[] = $piecenames[$piecekey];
			}
		}
		if (count($sumnames) > 0) {
			$amountcell['f'] = '=SUM(' . join(',', $sumnames) . ')';
		}
	} elseif (count($casecomputes) > 0) {
		$formula = '';
		$cellterms = 0;
		foreach ($casecomputes as $term) {
			$key = (string) $term['key'];
			$sign = ((int) $term['sign'] >= 0 ? '+' : '-');
			if (array_key_exists($key, $decnamebyrowkey)) {
				$formula .= $sign . $decnamebyrowkey[$key];
				$cellterms++;
			} elseif (strpos($key, 'figure:') === 0) {
				$value = (float) (array_key_exists(substr($key, 7), $figures) && (is_int($figures[substr($key, 7)]) || is_float($figures[substr($key, 7)])) ? $figures[substr($key, 7)] : 0);
				if ($value != 0.0) {
					$formula .= $sign . sprintf('%.2F', $value);
				}
			} elseif (strpos($key, 'cat:') === 0) {
				/** @var array<string, mixed> $categories */
				$categories = array_key_exists('categories', $figures) && is_array($figures['categories']) ? $figures['categories'] : array();
				$catkey = substr($key, 4);
				$value = (float) (array_key_exists($catkey, $categories) && (is_int($categories[$catkey]) || is_float($categories[$catkey])) ? $categories[$catkey] : 0);
				if ($value != 0.0) {
					$formula .= $sign . sprintf('%.2F', $value);
				}
			}
		}
		if ($cellterms > 0 && $formula !== '') {
			$amountcell['f'] = '=' . ltrim($formula, '+');
		}
	}

	// The internal check of the generation: the rebuilt value of the
	// block against the stored amount, the gap of more than half a
	// cent printing in the check column.
	$rebuilt = ImmoFiscalReport::blockValue($block, $figures, $rowamounts);
	$checkcell = '';
	if ($rebuilt !== null) {
		$checkcell = round($rebuilt - (float) $block['amount'], 2);
	}

	$declrows[] = array((string) $block['case'], $blocklabels[$index], $amountcell, join(' ', $justtexts), join(', ', $refs), $checkcell);
}

$proprows = array();
$proprows[] = array($langs->transnoentities("ImmoFiscalPropertyIndex"), $langs->transnoentities("ImmoFiscalBien"));
foreach ($properties as $property) {
	$proprows[] = array((string) $property['ref'], (string) $property['label']);
}

$xlsx = ImmoFiscalXlsx::build(array(
	array('name' => $langs->transnoentities("ImmoFiscalSheetDeclaration"), 'rows' => $declrows),
	array('name' => $langs->transnoentities("ImmoFiscalSheetPieces"), 'rows' => $picerows),
	array('name' => $langs->transnoentities("ImmoFiscalSheetProperties"), 'rows' => $proprows)
));
if ($action === 'xlsx') {
	// The spreadsheet download.
	if ($xlsx === '') {
		immo_declaration_export_refuse($langs->transnoentities("ImmoFiscalExportNoZip"));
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
$pdfbytes = immo_declaration_export_pdf($filename, $tabtitle, $ownername, $year, $blocks, $blocklabels, $properties, $rowamounts, $checkstates, $figures);
if ($xlsx === '' || $pdfbytes === '') {
	immo_declaration_export_refuse($langs->transnoentities("ImmoFiscalExportZipNoZip"));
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
		$familylabels[$family] = $langs->transnoentities($typekey);
		$piecekey = $typekey . '|' . (string) $piece['ref'] . '|' . (string) $piece['amount'];
		if (!array_key_exists($piecekey, $familypieces)) {
			$familypieces[$piecekey] = array('family' => $family, 'piece' => $piece);
		}
	}
}

// The documents already generated for the cited receipts: the
// quittance or the appel de loyer built for a receipt joins the
// dossier beside the pieces page, linked from its piece line and
// the manifest. A receipt without a generated document reads its
// page line alone, the export never builds a document itself.
$receiptdocs = array();
$receiptrefs = array();
foreach ($familypieces as $entry) {
	if ((string) $entry['family'] !== 'receipts') {
		continue;
	}
	/** @var array<string, mixed> $receiptpiece */
	$receiptpiece = $entry['piece'];
	$receiptref = dol_sanitizeFileName((string) $receiptpiece['ref']);
	if ($receiptref === '' || array_key_exists($receiptref, $receiptrefs)) {
		continue;
	}
	$receiptrefs[$receiptref] = true;
	$docdir = $conf->ultimateimmo->dir_output . '/receipt/' . $receiptref;
	if (!dol_is_dir($docdir)) {
		continue;
	}
	$docfiles = dol_dir_list($docdir, 'files', 0, '', '');
	if (!is_array($docfiles)) {
		continue;
	}
	foreach ($docfiles as $docfile) {
		$docname = (string) $docfile['name'];
		if (!preg_match('/\.pdf$/i', $docname)) {
			continue;
		}
		if (!array_key_exists($receiptref, $receiptdocs)) {
			$receiptdocs[$receiptref] = array();
		}
		$receiptdocs[$receiptref][] = $docname;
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
		$pages[$family][] = '<html><head><meta charset="UTF-8"><title>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalJustPieces")) . '</title></head><body>' . "\n";
		$pages[$family][] = '<h1>' . immo_declaration_export_htmlesc((string) $familylabels[$family] . ' - ' . $tabtitle . ' ' . $year) . '</h1>' . "\n";
		$pages[$family][] = '<table border="1" cellpadding="4" cellspacing="0">' . "\n";
		$pages[$family][] = '<tr><th>' . immo_declaration_export_htmlesc($langs->transnoentities("Ref")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("Label")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("Property")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("Date")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalAmountHt")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalZipDocuments")) . '</th></tr>' . "\n";
	}
	$familycounts[$family]++;
	$anchor = 'p' . (string) $familycounts[$family];
	$pieceref = (string) $piece['ref'];
	if ($pieceref !== '' && !array_key_exists($pieceref, $refanchors)) {
		$refanchors[$pieceref] = 'pieces/' . $family . '.html#' . $anchor;
	}
	$doclinks = array();
	if ($family === 'receipts' && $pieceref !== '') {
		$docsan = dol_sanitizeFileName($pieceref);
		if (array_key_exists($docsan, $receiptdocs)) {
			foreach ($receiptdocs[$docsan] as $docname) {
				$doclinks[] = '<a href="' . immo_declaration_export_htmlesc('receipts/' . $docsan . '/' . $docname) . '">' . immo_declaration_export_htmlesc($docname) . '</a>';
			}
		}
	}
	$pages[$family][] = '<tr id="' . $anchor . '"><td>' . immo_declaration_export_htmlesc($pieceref) . '</td><td>' . immo_declaration_export_htmlesc((string) $piece['label']) . '</td><td>' . immo_declaration_export_htmlesc((string) $piece['property']) . '</td><td>' . immo_declaration_export_htmlesc((string) $piece['date']) . '</td><td>' . immo_declaration_export_htmlesc(number_format((float) $piece['amount'], 2, ',', ' ')) . '</td><td>' . join(' ', $doclinks) . '</td></tr>' . "\n";
}
foreach ($pages as $family => $pagelines) {
	$pagelines[] = '</table>' . "\n" . '</body></html>' . "\n";
	file_put_contents($exportdir . '/pieces/' . $family . '.html', join('', $pagelines));
}

// The reference of a piece linked to its anchored page, the plain
// text when the piece carries no reference.
$refanchorhtml = function ($pieceref) use ($refanchors) {
	if ((string) $pieceref !== '' && array_key_exists((string) $pieceref, $refanchors)) {
		return '<a href="' . immo_declaration_export_htmlesc($refanchors[(string) $pieceref]) . '">' . immo_declaration_export_htmlesc((string) $pieceref) . '</a>';
	}
	return immo_declaration_export_htmlesc((string) $pieceref);
};

// The manifest of the dossier: the owner and the year, the biens
// of the owner, the exports, the justification of every case with
// its pieces linked to their anchors and its debit and credit
// detail closing on the amount of the case, then the directory of
// the pages.
$manifest = '<!DOCTYPE html>' . "\n";
$manifest .= '<html><head><meta charset="UTF-8"><title>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalZipManifest")) . '</title></head><body>' . "\n";
$manifest .= '<h1>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalTitleDeclarations") . ' - ' . $tabtitle) . '</h1>' . "\n";
$manifest .= '<p>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalOwner") . ' : ' . $ownername) . '</p>' . "\n";
$manifest .= '<p>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalYear") . ' : ' . $year) . '</p>' . "\n";
if (count($properties) > 0) {
	$manifest .= '<h2>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalProperties")) . '</h2>' . "\n";
	$manifest .= '<table border="1" cellpadding="4" cellspacing="0">' . "\n";
	$manifest .= '<tr><th>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalPropertyIndex")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalBien")) . '</th></tr>' . "\n";
	foreach ($properties as $property) {
		$manifest .= '<tr><td>' . immo_declaration_export_htmlesc((string) $property['ref']) . '</td><td>' . immo_declaration_export_htmlesc((string) $property['label']) . '</td></tr>' . "\n";
	}
	$manifest .= '</table>' . "\n";
}
$manifest .= '<h2>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalZipExports")) . '</h2>' . "\n";
$manifest .= '<ul>' . "\n";
$manifest .= '<li><a href="' . immo_declaration_export_htmlesc($filename . '.pdf') . '">' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalExportPdf")) . '</a></li>' . "\n";
$manifest .= '<li><a href="' . immo_declaration_export_htmlesc($filename . '.xlsx') . '">' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalExportXlsx")) . '</a></li>' . "\n";
$manifest .= '</ul>' . "\n";
$manifest .= '<h2>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalJustifications")) . '</h2>' . "\n";
$manifestcounters = array(
	ImmoFiscalReport::CHECK_OK => 0,
	ImmoFiscalReport::CHECK_FAILED => 0,
	ImmoFiscalReport::CHECK_NONE => 0
);
foreach ($checkstates as $checkstate) {
	$manifestcounters[$checkstate['state']]++;
}
$manifest .= '<p' . ($failedblocks > 0 ? ' style="color: red"' : '') . '><b>' . ($failedblocks > 0 ? immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalCheckSummaryFailed", $failedblocks)) : immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalCheckSummary", count($blocks), $manifestcounters[ImmoFiscalReport::CHECK_OK], $manifestcounters[ImmoFiscalReport::CHECK_NONE], $manifestcounters[ImmoFiscalReport::CHECK_FAILED]))) . '</b></p>' . "\n";
$manifest .= '<table border="1" cellpadding="4" cellspacing="0">' . "\n";
$manifest .= '<tr><th>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalJustCase")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalLabel")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalAmountHt")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalJustification")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalJustPieces")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalVerdict")) . '</th></tr>' . "\n";
foreach ($blocks as $index => $block) {
	$justtexts = array();
	foreach ($block['notekeys'] as $notekey) {
		$justtexts[] = $langs->transnoentities((string) $notekey);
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
		$piecestd .= $refanchorhtml($pieceref);
		$firstref = false;
	}
	$manifestcheck = $checkstates[$index];
	$manifestverdict = '';
	if ($manifestcheck['state'] === ImmoFiscalReport::CHECK_FAILED) {
		$manifestverdict = '<span style="color: red"><b>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalCheckFailed", number_format((float) $manifestcheck['gap'], 2, ',', ' '))) . '</b></span>';
	} elseif ($manifestcheck['state'] === ImmoFiscalReport::CHECK_NONE) {
		$manifestverdict = immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalCheckNone"));
	} else {
		$manifestverdict = immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalCheckOk"));
	}
	$manifest .= '<tr><td>' . immo_declaration_export_htmlesc((string) $block['case']) . '</td><td>' . immo_declaration_export_htmlesc($blocklabels[$index]) . '</td><td>' . immo_declaration_export_htmlesc(number_format((float) $block['amount'], 2, ',', ' ')) . '</td><td>' . immo_declaration_export_htmlesc(join(' ', $justtexts)) . '</td><td>' . $piecestd . '</td><td>' . $manifestverdict . '</td></tr>' . "\n";
}
$manifest .= '</table>' . "\n";

// The debit and credit detail of every case that cites pieces: the
// running total closing on the amount of the case, the verdict of
// the internal check reading under the closing line, red with the
// gap when it fails.
$detailblocks = 0;
foreach ($blocks as $index => $block) {
	/** @var array<int, array<string, mixed>> $detailpieces */
	$detailpieces = is_array($block['pieces']) ? $block['pieces'] : array();
	if (count($detailpieces) === 0) {
		continue;
	}
	if ($detailblocks === 0) {
		$manifest .= '<h2>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalJustDetails")) . '</h2>' . "\n";
	}
	$detailblocks++;
	$manifest .= '<h3>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalJustCase") . ' ' . (string) $block['case'] . ' - ' . $blocklabels[$index]) . '</h3>' . "\n";
	$manifest .= '<table border="1" cellpadding="4" cellspacing="0">' . "\n";
	$manifest .= '<tr><th>' . immo_declaration_export_htmlesc($langs->transnoentities("Ref")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("Label")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("Property")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalDebit")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalCredit")) . '</th><th>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalRunningTotal")) . '</th></tr>' . "\n";
	$running = 0.0;
	foreach ($detailpieces as $piece) {
		$amount = (float) $piece['amount'];
		$running += $amount;
		$manifest .= '<tr><td>' . $refanchorhtml((string) $piece['ref']) . '</td><td>' . immo_declaration_export_htmlesc((string) $piece['label']) . '</td><td>' . immo_declaration_export_htmlesc((string) $piece['property']) . '</td>';
		if ((bool) $piece['credit']) {
			$manifest .= '<td></td><td>' . immo_declaration_export_htmlesc(number_format($amount, 2, ',', ' ')) . '</td>';
		} else {
			$manifest .= '<td>' . immo_declaration_export_htmlesc(number_format($amount, 2, ',', ' ')) . '</td><td></td>';
		}
		$manifest .= '<td>' . immo_declaration_export_htmlesc(number_format($running, 2, ',', ' ')) . '</td></tr>' . "\n";
	}
	$manifest .= '<tr><td colspan="3"><b>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalCaseTotal") . ' ' . (string) $block['case']) . '</b></td><td colspan="2"></td><td><b>' . immo_declaration_export_htmlesc(number_format((float) $block['amount'], 2, ',', ' ')) . '</b></td></tr>' . "\n";
	$manifestdetailcheck = $checkstates[$index];
	if ($manifestdetailcheck['state'] === ImmoFiscalReport::CHECK_FAILED) {
		$manifest .= '<tr><td colspan="6" style="color: red"><b>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalCheckFailed", number_format((float) $manifestdetailcheck['gap'], 2, ',', ' '))) . '</b></td></tr>' . "\n";
	} elseif ($manifestdetailcheck['state'] === ImmoFiscalReport::CHECK_NONE) {
		$manifest .= '<tr><td colspan="6" style="color: #888888">' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalCheckNone")) . '</td></tr>' . "\n";
	} else {
		$manifest .= '<tr><td colspan="6">' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalCheckOk")) . '</td></tr>' . "\n";
	}
	$manifest .= '</table>' . "\n";
}
if (count($familycounts) > 0) {
	$manifest .= '<h2>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalJustPieces")) . '</h2>' . "\n";
	$manifest .= '<ul>' . "\n";
	foreach ($familycounts as $family => $count) {
		$manifest .= '<li><a href="' . immo_declaration_export_htmlesc('pieces/' . $family . '.html') . '">' . immo_declaration_export_htmlesc((string) $familylabels[$family]) . '</a> (' . $count . ')</li>' . "\n";
	}
	$manifest .= '</ul>' . "\n";
}
if (count($receiptdocs) > 0) {
	$manifest .= '<h2>' . immo_declaration_export_htmlesc($langs->transnoentities("ImmoFiscalZipDocuments")) . '</h2>' . "\n";
	$manifest .= '<ul>' . "\n";
	foreach ($receiptdocs as $receiptref => $docnames) {
		foreach ($docnames as $docname) {
			$manifest .= '<li>' . immo_declaration_export_htmlesc($receiptref) . ' : <a href="' . immo_declaration_export_htmlesc('receipts/' . $receiptref . '/' . $docname) . '">' . immo_declaration_export_htmlesc($docname) . '</a></li>' . "\n";
		}
	}
	$manifest .= '</ul>' . "\n";
}
$manifest .= '</body></html>' . "\n";

// The exports beside the manifest, then the compressed dossier.
file_put_contents($exportdir . '/manifest.html', $manifest);
file_put_contents($exportdir . '/' . $filename . '.pdf', $pdfbytes);
file_put_contents($exportdir . '/' . $filename . '.xlsx', $xlsx);
foreach ($receiptdocs as $receiptref => $docnames) {
	dol_mkdir($exportdir . '/receipts/' . $receiptref);
	foreach ($docnames as $docname) {
		dol_copy($conf->ultimateimmo->dir_output . '/receipt/' . $receiptref . '/' . $docname, $exportdir . '/receipts/' . $receiptref . '/' . $docname);
	}
}
$zippath = $exportdir . '.zip';
$resultzip = dol_compress_dir($exportdir, $zippath, 'zip');
if ($resultzip < 1 || !dol_is_file($zippath)) {
	if (dol_is_dir($exportdir)) {
		dol_delete_dir_recursive($exportdir);
	}
	immo_declaration_export_refuse($langs->transnoentities("ImmoFiscalExportZipNoZip"));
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
