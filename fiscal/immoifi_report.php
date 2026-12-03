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
 * \file        fiscal/immoifi_report.php
 * \ingroup     ultimateimmo
 * \brief       The IFI (2725) report of the fiscalite part 2 (SPECIFICATION.md,
 *              the fiscalite menu and the year-profile reports): the
 *              stored IFI snapshot of the owner and year, the seuil
 *              read from the year profile, the page active only when
 *              the profile lists the IFI mechanism.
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

$title = $langs->trans("ImmoFiscalTitleIFI");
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

// A family the profile of the year does not list stays out of the
// menu rather than half-rendered.
if (!ImmoFiscalProfile::mechanismActive($profile, 'ifi_annual')) {
	print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalFamilyInactive") . '</div>';
	llxFooter();
	$db->close();
	exit();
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

// The stored IFI snapshot of the owner and year, the figures frozen
// at the 1st of January, the seuil read from the year profile.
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

// End of page
llxFooter();
$db->close();
