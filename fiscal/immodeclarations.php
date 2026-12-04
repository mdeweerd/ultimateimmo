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
 *              selectors, then one tab per declaration type in the
 *              recorded build order, the 2042SPE of the
 *              non-resident lessors first. A tab the profile of
 *              the year does not activate stays listed and carries
 *              the inactive message in its body. With an owner
 *              selected, the fiscal class of the owner keeps only
 *              the tabs of its regime plus the IFI.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immoifi.class.php');
dol_include_once('/ultimateimmo/class/fiscal/imofiscalprofile.class.php');
dol_include_once('/ultimateimmo/class/fiscal/imofiscalreport.class.php');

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
$profile = ImoFiscalProfile::load($year);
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
$forms = ImoFiscalReport::declarationForms($profile);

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

// The year and owner selectors the SPEC asks for, the page keeping
// the open tab through the reload.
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

print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="form" value="' . dol_escape_htmltag((string) $current['key']) . '">';
print '<span>' . $langs->trans("ImmoFiscalYear") . ':</span> <select name="year">';
foreach (ImoFiscalProfile::availableYears() as $profileyear) {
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

// The tab bar: one tab per declaration type, the open tab keeping
// the year and the selected owner.
$pageurl = $_SERVER["PHP_SELF"];
print '<div class="tabs">';
foreach ($forms as $tab) {
	$taburl = $pageurl . '?form=' . dol_escape_htmltag((string) $tab['key']) . '&year=' . $year . '&fk_owner=' . $fk_owner;
	print '<a class="tab' . ((string) $tab['key'] === (string) $current['key'] ? ' tabactive' : '') . '" href="' . $taburl . '">';
print dol_escape_htmltag($langs->trans((string) $tab['titlekey']));
print '</a>';
}
print '</div>';

if ($fk_owner <= 0) {
	print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalSelectOwner") . '</div>';
	llxFooter();
	$db->close();
	exit();
}

if ((string) $current['key'] === 'IFI') {
	// The IFI tab: a family the profile of the year does not list
	// stays visible with the inactive message rather than half
	// rendered.
	if (!$current['active']) {
		print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalFamilyInactive") . '</div>';
		llxFooter();
		$db->close();
		exit();
	}

	// The stored IFI snapshot of the owner and year, the figures
	// frozen at the 1st of January, the seuil read from the year
	// profile.
	$ifiobj = new ImmoIfi($db);
	$snapshot = $ifiobj->fetchByOwnerYear($fk_owner, $year);
	if ($snapshot === null) {
		print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalNoIfiSnapshot") . '</div>';
		print '<a class="butAction" href="' . dol_buildpath('/ultimateimmo/ifi/imoifi_snapshot.php', 1) . '?ownerid=' . $fk_owner . '&ifiyear=' . $year . '">' . $langs->trans("ImmoIfiGenerate") . '</a>';
	} else {
		$rows = array();
		$rows[] = array('form' => '2725', 'box' => '', 'label' => '', 'labelkey' => 'ImmoIfiPropertyPart', 'amount' => (float) $snapshot->property_part, 'notekey' => '');
		$rows[] = array('form' => '2725', 'box' => '', 'label' => '', 'labelkey' => 'ImmoIfiScpiPart', 'amount' => (float) $snapshot->scpi_part, 'notekey' => '');
		$rows[] = array('form' => '2725', 'box' => '', 'label' => '', 'labelkey' => 'ImmoIfiDebtPart', 'amount' => (float) $snapshot->debt_part, 'notekey' => '');
		$rows[] = array('form' => '2725', 'box' => '', 'label' => '', 'labelkey' => 'ImmoIfiTaxableBase', 'amount' => (float) $snapshot->taxable_base, 'notekey' => '');
		$seuil = ImoFiscalProfile::rate($profile, 'ifi_seuil');
		if ($seuil !== null) {
			$rows[] = array('form' => '2725', 'box' => '', 'label' => '', 'labelkey' => 'ImmoFiscalIfiSeuil', 'amount' => $seuil, 'notekey' => '');
		}

		// The read-only rows: every figure cites the form and the box
		// it feeds, the sources stay the cards and the lists of the
		// part 1.
		print '<div class="div-table-responsive">';
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<td>' . $langs->trans("ImmoFiscalBox") . '</td>';
		print '<td>' . $langs->trans("ImmoFiscalLabel") . '</td>';
		print '<td class="right">' . $langs->trans("ImmoFiscalAmount") . '</td>';
		print '<td>' . $langs->trans("ImmoFiscalNote") . '</td>';
		print '</tr>';
		foreach ($rows as $row) {
			print '<tr class="oddeven">';
			print '<td>' . dol_escape_htmltag(trim(((string) $row['form']) . ' ' . ((string) $row['box']))) . '</td>';
			print '<td>' . dol_escape_htmltag($langs->trans((string) $row['labelkey'])) . '</td>';
			print '<td class="right">' . price((float) $row['amount']) . '</td>';
			print '<td>' . ((string) $row['notekey'] !== '' ? $langs->trans((string) $row['notekey']) : '&nbsp;') . '</td>';
			print '</tr>';
		}
		print '</table>';
		print '</div>';
	}
} elseif ((string) $current['key'] === 'MEUBLE') {
	// The furnished tab: a family the profile of the year does not
	// list stays visible with the inactive message.
	if (!$current['active']) {
		print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalFamilyInactive") . '</div>';
		llxFooter();
		$db->close();
		exit();
	}

	$report = new ImoFiscalReport($db);
	$figures = $report->figures($profile, $fk_owner, $year);
	$lmnpbox = ImoFiscalProfile::boxForCategory($profile, 'lmnp_micro');
	$rows = array();
	$rows[] = array('form' => ($lmnpbox !== null ? $lmnpbox['form'] : '2042-C'), 'box' => ($lmnpbox !== null ? $lmnpbox['box'] : ''), 'label' => '', 'labelkey' => 'ImmoFiscalCollected', 'amount' => $figures['meuble_collected'], 'notekey' => '');
	$rows[] = array('form' => ($lmnpbox !== null ? $lmnpbox['form'] : '2042-C'), 'box' => '', 'label' => '', 'labelkey' => 'ImmoFiscalCommission', 'amount' => $figures['meuble_commission'], 'notekey' => '');
	$rows[] = array('form' => ($lmnpbox !== null ? $lmnpbox['form'] : '2042-C'), 'box' => '', 'label' => '', 'labelkey' => 'ImmoFiscalTaxeSejour', 'amount' => $figures['meuble_taxe_sejour'], 'notekey' => '');

	// The read-only rows of the form: every figure cites the form
	// and the box it feeds, the sources stay the cards and the
	// lists of the part 1.
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("ImmoFiscalBox") . '</td>';
	print '<td>' . $langs->trans("ImmoFiscalLabel") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoFiscalAmount") . '</td>';
	print '<td>' . $langs->trans("ImmoFiscalNote") . '</td>';
	print '</tr>';
	foreach ($rows as $row) {
		print '<tr class="oddeven">';
		print '<td>' . dol_escape_htmltag(trim(((string) $row['form']) . ' ' . ((string) $row['box']))) . '</td>';
		print '<td>' . dol_escape_htmltag($langs->trans((string) $row['labelkey'])) . '</td>';
		print '<td class="right">' . price((float) $row['amount']) . '</td>';
		print '<td>' . ((string) $row['notekey'] !== '' ? $langs->trans((string) $row['notekey']) : '&nbsp;') . '</td>';
		print '</tr>';
	}
	print '</table>';
	print '</div>';
} else {
	// The foncier tabs: the rows of the open form, every figure
	// citing the form and the box it feeds.
	$report = new ImoFiscalReport($db);
	$figures = $report->figures($profile, $fk_owner, $year);
	$rows = ImoFiscalReport::formRows($profile, $figures, (string) $current['form']);

	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("ImmoFiscalBox") . '</td>';
	print '<td>' . $langs->trans("ImmoFiscalLabel") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoFiscalAmount") . '</td>';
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

	if ((string) $current['key'] === '2044' || (string) $current['key'] === '2042') {
		// The social levies on a positive result, the rates and the
		// deductible CSG share read from the year profile.
		$foncierresult = ImoFiscalReport::reelResult($profile, $figures);
		if ($foncierresult > 0.0) {
			$levies = ImoFiscalReport::socialLevies($profile, $foncierresult);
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
		$sciresult = ImoFiscalReport::reelResult($profile, $figures);
		$parts = ImoFiscalReport::quoteParts($associes, $sciresult);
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
}

// End of page
llxFooter();
$db->close();
