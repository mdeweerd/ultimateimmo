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
 * \file        fiscal/immo2072s.php
 * \ingroup     ultimateimmo
 * \brief       The 2072-S report of the fiscalite part 2 (SPECIFICATION.md,
 *              the fiscalite menu and the year-profile reports): the
 *              aggregates of the SCI holdings and the quote-parts of
 *              the associes from the tantiemes, read-only derived
 *              data through the year profile.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';

dol_include_once('/ultimateimmo/class/fiscal/imofiscalprofile.class.php');
dol_include_once('/ultimateimmo/class/fiscal/imofiscalreport.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Get parameters: the fiscal year (default: the previous calendar
// year) and the owner the figures belong to.
$nowarray = dol_getdate(dol_now());
$year = GETPOSTINT('year');
if ($year <= 0) {
	$year = (int) $nowarray['year'] - 1;
}
$fk_owner = GETPOSTINT('fk_owner');

// Security check
$permissiontoread = $user->rights->ultimateimmo->fiscal->read;
if (empty($permissiontoread)) {
	accessforbidden();
}

$title = $langs->trans("ImmoFiscalTitle2072S");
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

// The year and owner selectors the SPEC asks for, every page of the
// family carrying them.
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
print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("ImmoFiscalYear") . '</td>';
print '<td>' . $langs->trans("ImmoFiscalOwner") . '</td>';
print '<td>&nbsp;</td>';
print '</tr>';
print '<tr class="oddeven">';
print '<td><select name="year">';
foreach (ImoFiscalProfile::availableYears() as $profileyear) {
	print '<option value="' . $profileyear . '"' . ($profileyear == $year ? ' selected' : '') . '>' . $profileyear . '</option>';
}
print '</select></td>';
print '<td><select name="fk_owner">';
print '<option value="0">&nbsp;</option>';
foreach ($ownerarray as $owneridopt => $ownerlabel) {
	print '<option value="' . $owneridopt . '"' . ($owneridopt == $fk_owner ? ' selected' : '') . '">' . dol_escape_htmltag($ownerlabel) . '</option>';
}
print '</select></td>';
print '<td><input type="submit" class="button" value="' . $langs->trans("ImmoFiscalReload") . '"></td>';
print '</tr>';
print '</table>';
print '</div>';
print '</form>';

if ($fk_owner <= 0) {
	print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalSelectOwner") . '</div>';
	llxFooter();
	$db->close();
	exit();
}

$report = new ImoFiscalReport($db);
$figures = $report->figures($profile, $fk_owner, $year);
$rows = ImoFiscalReport::formRows($profile, $figures, '2072-S');

// The read-only rows of the form: every figure cites the form and
// the box it feeds, the sources stay the cards and the lists of the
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

// The quote-parts of the associes: the owners of the copropriete
// lots of the properties of the SCI with their tantiemes, the
// shares rounded to the cent with the largest remainder rule.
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
	foreach ($parts as $part) {
		print '<tr class="oddeven">';
		print '<td>' . dol_escape_htmltag((string) $part['name']) . '</td>';
		print '<td class="right">' . price((float) $part['fraction']) . '</td>';
		print '<td class="right">' . price2num($part['fraction'] * 100, 2) . '%</td>';
		print '<td class="right">' . price((float) $part['amount']) . '</td>';
		print '</tr>';
	}
	print '</table>';
	print '</div>';
}

// End of page
llxFooter();
$db->close();
