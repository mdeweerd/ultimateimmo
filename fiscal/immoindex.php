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

dol_include_once('/ultimateimmo/class/fiscal/imofiscalprofile.class.php');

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
$profileyears = ImoFiscalProfile::availableYears();
print load_fiche_titre($langs->trans("ImmoFiscalProfileYears"), '', '');
if (count($profileyears) == 0) {
	print '<div class="opacitymedium">' . $langs->trans("ImmoFiscalNoProfileAnyYear") . '</div>';
} else {
	print '<div class="opacitymedium">' . dol_escape_htmltag(join(', ', $profileyears)) . '</div>';
}

// The declaration families in the recorded build order of the
// SPECIFICATION: the 2042SPE of the non-resident lessors first,
// then the 2072-S of the SCI a l impot sur le revenu and the
// 2072-C-SD of the SCI a l impot sur les societes, then the other
// families in the order the profile lists them.
print load_fiche_titre($langs->trans("ImmoFiscalFamilies"), '', '');
$familyarray = array(
	array('ImmoFiscalTitle2042SPE', 'immo2042spe.php'),
	array('ImmoFiscalTitle2072S', 'immo2072s.php'),
	array('ImmoFiscalTitle2072CSD', 'immo2072csd.php'),
	array('ImmoFiscalTitle2044', 'immo2044.php'),
	array('ImmoFiscalTitle2042Zone4', 'immo2042.php'),
	array('ImmoFiscalTitleIFI', 'immoifi_report.php'),
	array('ImmoFiscalTitleMeuble', 'immomeuble.php')
);
print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("ImmoFiscalFamily") . '</td>';
print '<td>' . $langs->trans("ImmoFiscalPage") . '</td>';
print '</tr>';
foreach ($familyarray as $family) {
	$familyurl = '/ultimateimmo/fiscal/' . $family[1];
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
