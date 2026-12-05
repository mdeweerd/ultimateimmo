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
 * \file        fiscal/immodeclarations.php
 * \ingroup     ultimateimmo
 * \brief       The declarations page of the fiscalite part 2
 *              (SPECIFICATION.md, the fiscalite menu and the
 *              year-profile reports): the fiscal year and owner
 *              selectors read as GET so the reload keeps them in
 *              the URL, the tabs of the declaration types render
 *              through the Dolibarr tab bar, the owner and the
 *              year recalled above the report, every case carries
 *              its justification and the references of its source
 *              pieces, every piece keeping the link of its card, and
 *              the exports land in PDF, spreadsheet and the ZIP
 *              dossier of the justification.
 *              With an owner selected, the fiscal class of the
 *              owner keeps only the tabs of its regime plus the
 *              IFI. The biens of the owner read recalled under
 *              the owner (the indices the pieces cite), the
 *              amounts read as the amounts excluding VAT and every
 *              case that cites pieces opens its debit and credit
 *              detail with its running total closing on the amount
 *              of the case, the internal check printing the gap in
 *              red when the closing fails.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immoifi.class.php');
dol_include_once('/ultimateimmo/class/fiscal/immofiscalprofile.class.php');
dol_include_once('/ultimateimmo/class/fiscal/immofiscalreport.class.php');
dol_include_once('/ultimateimmo/class/fiscal/immofiscaljustification.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Get parameters: the fiscal year (default: the previous calendar
// year), the owner the figures belong to and the declaration tab.
$nowarray = dol_getdate(dol_now());
$year = GETPOSTINT('year');
if ($year <= 0) {
	$year = (int) $nowarray['year'] - 1;
}
$fk_owner = GETPOSTINT('fk_owner');
$formkey = GETPOST('form', 'aZ09');

// Security check
$permissiontoread = $user->rights->ultimateimmo->fiscal->read;
if (empty($permissiontoread)) {
	accessforbidden();
}

$title = $langs->trans("ImmoFiscalTitleDeclarations");
llxHeader('', $title);
print load_fiche_titre($title);

// The year profile of the fiscalite part 2 (SPECIFICATION.md): the
// exact year, the closest lower profile with a warning banner, and
// no page at all without any profile.
$profile = ImmoFiscalProfile::load($year);
if ($profile === null) {
	setEventMessages($langs->trans("ImmoFiscalNoProfile", $year), null, 'errors');
	llxFooter();
	$db->close();
	exit();
}
if (!empty($profile['fallback'])) {
	print '<div class="warning">' . $langs->trans("ImmoFiscalProfileFallback", $year, $profile['effective_year']) . '</div>';
}

// The declaration tabs of the year in the recorded build order, the
// 2042SPE first, a tab the profile does not activate staying listed
// with its flag down.
$forms = ImmoFiscalReport::declarationForms($profile);

// Only the declarations the selected owner needs: without an owner
// the page keeps every tab, with an owner the fiscal class of the
// owner keeps the tabs of its regime plus the IFI. The map reads
// the dictionary ref live, so a class change of the owner applies
// at once, without any stored activation.
if ($fk_owner > 0) {
	$regimetabs = array(
		'SCI_IR' => array('2072S', 'IFI'),
		'SCI_IS' => array('2072CSD', 'IFI'),
		'SOCIETE' => array('2072CSD', 'IFI'),
		'MICRO_FONCIER' => array('2042', 'IFI'),
		'LMNP' => array('MEUBLE', 'IFI'),
		'REEL' => array('2044', '2042', 'IFI'),
		'INDIVISION' => array('2044', '2042', 'IFI')
	);
	$regimekeys = null;
	$sql = "SELECT c.ref AS ref";
	$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner as o";
	$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class as c";
	$sql .= " ON c.rowid = o.fk_fiscal_class";
	$sql .= " WHERE o.rowid = " . (int) $fk_owner;
	$resql = $db->query($sql);
	if ($resql) {
		$obj = $db->fetch_object($resql);
		if ($obj !== false && !is_null($obj)) {
			$regimeref = strtoupper(trim((string) $obj->ref));
			if (isset($regimetabs[$regimeref])) {
				$regimekeys = $regimetabs[$regimeref];
			}
		}
		$db->free($resql);
	}
	if (!is_array($regimekeys)) {
		// An owner without a known regime reads the foncier forms of
		// a resident lessor.
		$regimekeys = array('2044', '2042', 'IFI');
	}
	$filtered = array();
	foreach ($forms as $candidate) {
		if (in_array((string) $candidate['key'], $regimekeys, true)) {
			$filtered[] = $candidate;
		}
	}
	if (count($filtered) > 0) {
		$forms = $filtered;
	}
}

$current = null;
foreach ($forms as $candidate) {
	if ((string) $candidate['key'] === $formkey) {
		$current = $candidate;
	}
}
if ($current === null) {
	$current = $forms[0];
}

// The year and owner selectors the SPEC asks for: the form reads as
// GET so the reload keeps the year, the owner and the open tab in
// the URL instead of losing the query string of the POST.
$pageurl = $_SERVER["PHP_SELF"];
$ownerarray = array();
$sql = "SELECT o.rowid as rowid, o.firstname as firstname, o.lastname as lastname";
$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner as o";
$sql .= " WHERE o.status = 1 AND o.entity = " . (int) $conf->entity;
$sql .= " ORDER BY o.lastname, o.firstname";
$resql = $db->query($sql);
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		$ownerarray[(int) $obj->rowid] = trim(((string) $obj->firstname) . ' ' . ((string) $obj->lastname));
	}
	$db->free($resql);
}

print '<form method="GET" action="' . $pageurl . '">';
print '<input type="hidden" name="form" value="' . dol_escape_htmltag((string) $current['key']) . '">';
print '<span>' . $langs->trans("ImmoFiscalYear") . ':</span> <select name="year">';
foreach (ImmoFiscalProfile::availableYears() as $profileyear) {
	print '<option value="' . $profileyear . '"' . ($profileyear == $year ? ' selected' : '') . '>' . $profileyear . '</option>';
}
print '</select>';
print ' <span>' . $langs->trans("ImmoFiscalOwner") . ':</span> <select name="fk_owner">';
print '<option value="0">&nbsp;</option>';
foreach ($ownerarray as $owneridopt => $ownerlabel) {
	print '<option value="' . $owneridopt . '"' . ($owneridopt == $fk_owner ? ' selected' : '') . '">' . dol_escape_htmltag($ownerlabel) . '</option>';
}
print '</select>';
print ' <input type="submit" class="button" value="' . $langs->trans("ImmoFiscalReload") . '">';
print '</form>';

// The tab bar of the declaration types through the Dolibarr tab
// head, the open tab keeping the year and the selected owner.
$head = array();
foreach ($forms as $tab) {
	$head[] = array(
		$pageurl . '?form=' . dol_escape_htmltag((string) $tab['key']) . '&year=' . $year . '&fk_owner=' . $fk_owner,
		$langs->trans((string) $tab['titlekey']),
		(string) $tab['key']
	);
}
print dol_get_fiche_head($head, (string) $current['key'], $title, -1, '');

if ($fk_owner <= 0) {
	print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalSelectOwner") . '</div>';
	print dol_get_fiche_end();
	llxFooter();
	$db->close();
	exit();
}

// The owner and the year recalled above the report.
$owner = new ImmoOwner($db);
$ownerlink = (string) $fk_owner;
if ($owner->fetch($fk_owner) > 0) {
	$ownerlink = $owner->getNomUrl(1);
}
print '<div class="centpercent">' . $langs->trans("ImmoFiscalOwner") . ' : ' . $ownerlink . ' - ' . $langs->trans("ImmoFiscalYear") . ' : ' . $year . '</div>';

// The recall of the biens of the owner: the pieces cite the
// indices (the references of the properties), the recall names
// the biens behind them, in the display order of the position
// column of the property the interface and the declaration share.
$ownerproperties = array();
$sql = "SELECT p.ref AS ref, p.label AS label";
$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty as p";
$sql .= " WHERE p.fk_owner = " . (int) $fk_owner;
$sql .= " AND p.entity = " . (int) $conf->entity;
$sql .= " ORDER BY p.position, p.ref";
$resql = $db->query($sql);
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		$ownerproperties[] = array(
			'ref' => (string) ($obj->ref !== null ? $obj->ref : ''),
			'label' => (string) ($obj->label !== null ? $obj->label : '')
		);
	}
	$db->free($resql);
}
if (count($ownerproperties) > 0) {
	print load_fiche_titre($langs->trans("ImmoFiscalProperties"), '', '');
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("ImmoFiscalPropertyIndex") . '</td>';
	print '<td>' . $langs->trans("ImmoFiscalBien") . '</td>';
	print '</tr>';
	foreach ($ownerproperties as $ownerproperty) {
		print '<tr class="oddeven">';
		print '<td>' . dol_escape_htmltag((string) $ownerproperty['ref']) . '</td>';
		print '<td>' . dol_escape_htmltag((string) $ownerproperty['label']) . '</td>';
		print '</tr>';
	}
	print '</table>';
	print '</div>';
}

// The exports of the open report: the PDF and the spreadsheet, the
// justification of every case and its pieces travel with them.
$exporturl = dol_buildpath('/ultimateimmo/fiscal/immodeclaration_export.php', 1) . '?form=' . dol_escape_htmltag((string) $current['key']) . '&year=' . $year . '&fk_owner=' . $fk_owner;
print '<div class="centpercent">';
print '<a class="butAction" href="' . $exporturl . '&amp;action=pdf&amp;token=' . newToken() . '">' . $langs->trans("ImmoFiscalExportPdf") . '</a>';
print ' <a class="butAction" href="' . $exporturl . '&amp;action=xlsx&amp;token=' . newToken() . '">' . $langs->trans("ImmoFiscalExportXlsx") . '</a>';
print ' <a class="butAction" href="' . $exporturl . '&amp;action=zip&amp;token=' . newToken() . '">' . $langs->trans("ImmoFiscalExportZip") . '</a>';
print '</div>';

// The place of the drafts: the exports of this page produce the
// declaration of the open year and owner, the IFI snapshot reads
// its own page (request #98 of demandes.md).
print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalDraftsWhere") . '</div>';

// The rows of the open tab: every row cites the form and the box it
// feeds, the sources stay the cards and the lists of the part 1.
$report = new ImmoFiscalReport($db);
$figures = array();
if ((string) $current['key'] !== 'IFI') {
	$figures = $report->figures($profile, $fk_owner, $year);
}
$rows = array();

if ((string) $current['key'] === 'IFI') {
	// The IFI tab: a family the profile of the year does not list
	// stays visible with the inactive message rather than half
	// rendered.
	if (!$current['active']) {
		print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalFamilyInactive") . '</div>';
	} else {
		// The stored IFI snapshot of the owner and year, the figures
		// frozen at the 1st of January.
		$ifiobj = new ImmoIfi($db);
		$snapshot = $ifiobj->fetchByOwnerYear($fk_owner, $year);
		if ($snapshot === null) {
			print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalNoIfiSnapshot") . '</div>';
			print '<a class="butAction" href="' . dol_buildpath('/ultimateimmo/ifi/immoifi_snapshot.php', 1) . '?ownerid=' . $fk_owner . '&ifiyear=' . $year . '">' . $langs->trans("ImmoIfiGenerate") . '</a>';
		} else {
			$rows = ImmoFiscalReport::tabRows($profile, $figures, 'IFI', $snapshot);
		}
	}
} elseif ((string) $current['key'] === 'MEUBLE') {
	// The furnished tab: a family the profile of the year does not
	// list stays visible with the inactive message.
	if (!$current['active']) {
		print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalFamilyInactive") . '</div>';
	} else {
		$rows = ImmoFiscalReport::tabRows($profile, $figures, 'MEUBLE');
	}
} else {
	// The foncier tabs.
	$rows = ImmoFiscalReport::tabRows($profile, $figures, (string) $current['key']);
}

// The justification blocks of every case and the internal check:
// every case rebuilt through its second computation (its piece
// detail or its composition terms, a path quite different from
// the SQL aggregates that produced the declared amount), the
// verdict reading ok, failed (probably a bug) or none when the
// case justifies itself through a rate or a stored snapshot.
$justification = new ImmoFiscalJustification($db);
$blocks = $justification->blocks($profile, $rows, $fk_owner, $year);
$rowamounts = array();
foreach ($blocks as $block) {
	$rowamounts[(string) $block['rowkey']] = (float) $block['amount'];
}
$checkstates = array();
$checkcounters = array(
	ImmoFiscalReport::CHECK_OK => 0,
	ImmoFiscalReport::CHECK_FAILED => 0,
	ImmoFiscalReport::CHECK_NONE => 0
);
foreach ($blocks as $block) {
	$check = ImmoFiscalReport::checkBlock($block, $figures, $rowamounts);
	$checkstates[] = $check;
	$checkcounters[$check['state']]++;
}
if (count($blocks) > 0) {
	if ($checkcounters[ImmoFiscalReport::CHECK_FAILED] > 0) {
		print '<div class="error">' . $langs->trans("ImmoFiscalCheckSummaryFailed", $checkcounters[ImmoFiscalReport::CHECK_FAILED]) . '</div>';
	} else {
		print '<div class="ok">' . $langs->trans("ImmoFiscalCheckSummary", count($blocks), $checkcounters[ImmoFiscalReport::CHECK_OK], $checkcounters[ImmoFiscalReport::CHECK_NONE], $checkcounters[ImmoFiscalReport::CHECK_FAILED]) . '</div>';
	}
}

if (count($rows) > 0) {
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("ImmoFiscalBox") . '</td>';
	print '<td>' . $langs->trans("ImmoFiscalLabel") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoFiscalAmountHt") . '</td>';
	print '<td>' . $langs->trans("ImmoFiscalNote") . '</td>';
	print '</tr>';
	foreach ($rows as $row) {
		if ((string) $row['labelkey'] !== '') {
			$rowlabel = $langs->trans((string) $row['labelkey']);
		} else {
			$rowlabel = (string) $row['label'];
		}
		print '<tr class="oddeven">';
		print '<td>' . dol_escape_htmltag(trim(((string) $row['form']) . ' ' . ((string) $row['box']))) . '</td>';
		print '<td>' . dol_escape_htmltag($rowlabel) . '</td>';
		print '<td class="right">' . price((float) $row['amount']) . '</td>';
		print '<td>' . ((string) $row['notekey'] !== '' ? $langs->trans((string) $row['notekey']) : '&nbsp;') . '</td>';
		print '</tr>';
	}
	print '</table>';
	print '</div>';
}

if ((string) $current['key'] === '2044' || (string) $current['key'] === '2042') {
	// The social levies on a positive result, the rates and the
	// deductible CSG share read from the year profile.
	$foncierresult = ImmoFiscalReport::reelResult($profile, $figures);
	if ($foncierresult > 0.0) {
		$levies = ImmoFiscalReport::socialLevies($profile, $foncierresult);
		if ($levies !== null) {
			print load_fiche_titre($langs->trans("ImmoFiscalSocialLevies"), '', '');
			print '<div class="div-table-responsive">';
			print '<table class="noborder centpercent">';
			print '<tr class="liste_titre">';
			print '<td>' . $langs->trans("ImmoFiscalLabel") . '</td>';
			print '<td class="right">' . $langs->trans("ImmoFiscalAmount") . '</td>';
			print '</tr>';
			print '<tr class="oddeven"><td>' . $langs->trans("ImmoFiscalSocialLeviesTotal") . '</td><td class="right">' . price((float) $levies['total']) . '</td></tr>';
			print '<tr class="oddeven"><td>' . $langs->trans("ImmoFiscalCsgDeductible") . '</td><td class="right">' . price((float) $levies['csg_deductible']) . '</td></tr>';
			print '<tr class="oddeven"><td>' . $langs->trans("ImmoFiscalNetAfterLevies") . '</td><td class="right">' . price((float) $levies['net']) . '</td></tr>';
			print '</table>';
			print '</div>';
		}
	}
}

if ((string) $current['key'] === '2072S') {
	// The quote-parts of the associes: the owners of the
	// copropriete lots of the properties of the SCI with their
	// tantiemes, the shares rounded to the cent with the
	// largest remainder rule.
	$associes = $report->associes($fk_owner);
	$sciresult = ImmoFiscalReport::reelResult($profile, $figures);
	$parts = ImmoFiscalReport::quoteParts($associes, $sciresult);
	print load_fiche_titre($langs->trans("ImmoFiscalAssocies"), '', '');
	if (count($associes) == 0) {
		print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalNoAssocies") . '</div>';
	} else {
		print '<div class="div-table-responsive">';
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<td>' . $langs->trans("ImmoFiscalAssocie") . '</td>';
		print '<td class="right">' . $langs->trans("ImmoFiscalTantiemes") . '</td>';
		print '<td class="right">' . $langs->trans("ImmoFiscalFraction") . '</td>';
		print '<td class="right">' . $langs->trans("ImmoFiscalQuotePart") . '</td>';
		print '</tr>';
		foreach ($parts as $i => $part) {
			print '<tr class="oddeven">';
			print '<td>' . dol_escape_htmltag((string) $part['name']) . '</td>';
			print '<td class="right">' . price((float) $associes[$i]['tantiemes']) . '</td>';
			print '<td class="right">' . price2num($part['fraction'] * 100, 2) . '%</td>';
			print '<td class="right">' . price((float) $part['amount']) . '</td>';
			print '</tr>';
		}
		print '</table>';
		print '</div>';
	}
}

// The justification of every case of the open tab: the trace a
// fiscal control asks for, the note keys explaining the figure and
// the source pieces carrying their references.
if (count($blocks) > 0) {
	print load_fiche_titre($langs->trans("ImmoFiscalJustifications"), '', '');
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("ImmoFiscalJustCase") . '</td>';
	print '<td>' . $langs->trans("ImmoFiscalJustification") . '</td>';
	print '<td>' . $langs->trans("ImmoFiscalJustPieces") . '</td>';
	print '</tr>';
	foreach ($blocks as $block) {
		$justtexts = array();
		foreach ($block['notekeys'] as $notekey) {
			$justtexts[] = $langs->trans((string) $notekey);
		}
		$refurls = array();
		foreach ($block['pieces'] as $piece) {
			$pieceref = (string) $piece['ref'];
			if ($pieceref !== '' && !array_key_exists($pieceref, $refurls)) {
				$refurls[$pieceref] = (string) ($piece['url'] ?? '');
			}
		}
		print '<tr class="oddeven">';
		print '<td>' . dol_escape_htmltag((string) $block['case']) . '</td>';
		print '<td>' . dol_escape_htmltag(join(' ', $justtexts)) . '</td>';
		if (count($refurls) > 0) {
			$reflinks = array();
			foreach ($refurls as $pieceref => $pieceurl) {
				if ($pieceurl !== '') {
					$reflinks[] = '<a href="' . dol_escape_htmltag($pieceurl) . '">' . dol_escape_htmltag($pieceref) . '</a>';
				} else {
					$reflinks[] = dol_escape_htmltag($pieceref);
				}
			}
			print '<td>' . join(', ', $reflinks) . '</td>';
		} else {
			print '<td>&nbsp;</td>';
		}
		print '</tr>';
	}
	print '</table>';
	print '</div>';

	// The debit and credit detail of every case that cites pieces:
	// every piece on its direction column, the running total
	// closing on the amount of the case, the verdict of the internal
	// check reading under the closing line, the failures carrying
	// their gap in red.
	$blocksdetails = 0;
	foreach ($blocks as $blockindex => $block) {
		$blockdetail = is_array($block['pieces']) ? $block['pieces'] : array();
		if (count($blockdetail) === 0) {
			continue;
		}
		if ($blocksdetails === 0) {
			print load_fiche_titre($langs->trans("ImmoFiscalJustDetails"), '', '');
		}
		$blocksdetails++;
		print '<div class="div-table-responsive">';
		print '<table class="noborder centpercent">';
		$blocklabeltext = ((string) $block['labelkey'] !== '' ? $langs->trans((string) $block['labelkey']) : (string) $block['label']);
		print '<tr class="liste_titre">';
		print '<td>' . $langs->trans("ImmoFiscalJustCase") . ' : ' . dol_escape_htmltag((string) $block['case']) . ' - ' . dol_escape_htmltag($blocklabeltext) . '</td>';
		print '<td class="right">' . $langs->trans("ImmoFiscalDebit") . '</td>';
		print '<td class="right">' . $langs->trans("ImmoFiscalCredit") . '</td>';
		print '<td class="right">' . $langs->trans("ImmoFiscalRunningTotal") . '</td>';
		print '</tr>';
		$running = 0.0;
		foreach ($blockdetail as $piece) {
			$amount = (float) $piece['amount'];
			$running += $amount;
			$pieceref = (string) $piece['ref'];
			$pieceurl = (string) ($piece['url'] ?? '');
			print '<tr class="oddeven">';
			if ($pieceref !== '' && $pieceurl !== '') {
				print '<td><a href="' . dol_escape_htmltag($pieceurl) . '">' . dol_escape_htmltag($pieceref) . '</a> - ' . dol_escape_htmltag((string) $piece['label']) . '</td>';
			} else {
				print '<td>' . dol_escape_htmltag($pieceref . (($pieceref !== '' && (string) $piece['label'] !== '') ? ' - ' : '') . (string) $piece['label']) . '</td>';
			}
			if ((bool) $piece['credit']) {
				print '<td class="right">&nbsp;</td>';
				print '<td class="right">' . price($amount) . '</td>';
			} else {
				print '<td class="right">' . price($amount) . '</td>';
				print '<td class="right">&nbsp;</td>';
			}
			print '<td class="right">' . price($running) . '</td>';
			print '</tr>';
		}
		print '<tr class="liste_titre">';
		print '<td>' . $langs->trans("ImmoFiscalCaseTotal") . ' ' . dol_escape_htmltag((string) $block['case']) . '</td>';
		print '<td class="right">&nbsp;</td>';
		print '<td class="right">&nbsp;</td>';
		print '<td class="right">' . price((float) $block['amount']) . '</td>';
		print '</tr>';
		$check = $checkstates[$blockindex];
		if ($check['state'] === ImmoFiscalReport::CHECK_FAILED) {
			print '<tr class="oddeven"><td colspan="4" class="error">' . $langs->trans("ImmoFiscalCheckFailed", price($check['gap'])) . '</td></tr>';
		} else {
			print '<tr class="oddeven"><td colspan="4" class="opacitymedium">' . $langs->trans("ImmoFiscalCheckOk") . '</td></tr>';
		}
		print '</table>';
		print '</div>';
	}

	// The internal check of every case of the open tab: the declared
	// amount against the value the second computation rebuilds, the
	// verdict reading ok, failed (probably a bug) or none when the
	// case justifies itself through a rate or a stored snapshot, the
	// failures carrying their gap in red.
	print load_fiche_titre($langs->trans("ImmoFiscalInternalCheck"), '', '');
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("ImmoFiscalJustCase") . '</td>';
	print '<td>' . $langs->trans("ImmoFiscalLabel") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoFiscalAmountHt") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoFiscalRebuilt") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoFiscalCheck") . '</td>';
	print '<td>' . $langs->trans("ImmoFiscalVerdict") . '</td>';
	print '</tr>';
	foreach ($blocks as $blockindex => $block) {
		$check = $checkstates[$blockindex];
		$blocklabeltext = ((string) $block['labelkey'] !== '' ? $langs->trans((string) $block['labelkey']) : (string) $block['label']);
		print '<tr class="oddeven">';
		print '<td>' . dol_escape_htmltag((string) $block['case']) . '</td>';
		print '<td>' . dol_escape_htmltag($blocklabeltext) . '</td>';
		print '<td class="right">' . price((float) $block['amount']) . '</td>';
		print '<td class="right">' . ($check['value'] !== null ? price($check['value']) : '-') . '</td>';
		print '<td class="right">' . ($check['value'] !== null ? price($check['gap']) : '-') . '</td>';
		if ($check['state'] === ImmoFiscalReport::CHECK_FAILED) {
			print '<td class="error">' . $langs->trans("ImmoFiscalCheckFailed", price($check['gap'])) . '</td>';
		} elseif ($check['state'] === ImmoFiscalReport::CHECK_NONE) {
			print '<td class="opacitymedium">' . $langs->trans("ImmoFiscalCheckNone") . '</td>';
		} else {
			print '<td>' . $langs->trans("ImmoFiscalCheckOk") . '</td>';
		}
		print '</tr>';
	}
	print '</table>';
	print '</div>';
}

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
