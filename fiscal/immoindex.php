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
 * \file        fiscal/immoindex.php
 * \ingroup     ultimateimmo
 * \brief       Home of the fiscalite family of the part 2
 *              (SPECIFICATION.md, the fiscalite menu and the
 *              year-profile reports): the declaration families in
 *              their recorded build order and the profile years the
 *              loader reads.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

dol_include_once('/ultimateimmo/class/fiscal/immofiscalprofile.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Security check
$permissiontoread = $user->rights->ultimateimmo->fiscal->read;
if (empty($permissiontoread)) {
	accessforbidden();
}

$title = $langs->trans("ImmoFiscalIndex");
llxHeader('', $title);
print load_fiche_titre($title);

// The year profiles the loader reads: one data file per year, the
// closest lower fallback and the no-profile refusal living in the
// report pages.
$profileyears = ImmoFiscalProfile::availableYears();
print load_fiche_titre($langs->trans("ImmoFiscalProfileYears"), '', '');
if (count($profileyears) == 0) {
	print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalNoProfileAnyYear") . '</div>';
} else {
	print '<div class="opacitymedium">' . dol_escape_htmltag(join(', ', $profileyears)) . '</div>';
}

// The entries under Fiscalite of the menu: the declarations page
// (one tab per declaration type, the 2042SPE of the non-resident
// lessors first, then the 2072-S, the 2072-C-SD, the 2044, the 2042
// zone 4, the IFI and the furnished) and the IFI snapshot, the
// frozen figures of the 1st of January. The fiscal data records
// read under the same family in the left menu: the statistics
// results, the fiscal lots, the loans, the amortissements, the
// transfers, the furnished rental statements, the SCPI and the
// valuations; the index page lists them the same way. The demo
// test case stays out of the index: it reads through its menu
// entry and its own page, never as a family of the fiscalite.
print load_fiche_titre($langs->trans("ImmoFiscalFamilies"), '', '');
$familyarray = array(
	array('ImmoFiscalTitleDeclarations', '/ultimateimmo/fiscal/immodeclarations.php'),
	array('MenuImmoIfiSnapshot', '/ultimateimmo/ifi/immoifi_snapshot.php'),
	array('MenuStatisticsResult', '/ultimateimmo/result/result.php'),
	array('MenuImmoLotFiscal', '/ultimateimmo/building/immobuilding_list.php'),
	array('MenuImmoLoan', '/ultimateimmo/loan/immoloan_list.php'),
	array('MenuImmoPropertyAmort', '/ultimateimmo/amort/immoproperty_amort_list.php'),
	array('MenuImmoPropertyTransfer', '/ultimateimmo/transfer/immoproperty_transfer_list.php'),
	array('MenuImmoMeubleStatement', '/ultimateimmo/meuble/immo_meuble_statement_list.php'),
	array('MenuImmoScpi', '/ultimateimmo/scpi/immoscpi_list.php'),
	array('MenuImmoValuation', '/ultimateimmo/valuation/immovaluation_list.php'),
	array('MenuImmoValuationCharts', '/ultimateimmo/valuation/immovaluation_charts.php')
);
print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("ImmoFiscalFamily") . '</td>';
print '<td>' . $langs->trans("ImmoFiscalPage") . '</td>';
print '</tr>';
foreach ($familyarray as $family) {
	$familyurl = $family[1];
	print '<tr class="oddeven">';
	print '<td><a href="' . dol_buildpath($familyurl, 1) . '">' . $langs->trans($family[0]) . '</a></td>';
	print '<td>' . dol_escape_htmltag($familyurl) . '</td>';
	print '</tr>';
}
print '</table>';
print '</div>';

// End of page
llxFooter();
$db->close();
