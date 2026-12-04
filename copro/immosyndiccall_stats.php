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
 * \file        copro/immosyndiccall_stats.php
 * \ingroup     ultimateimmo
 * \brief       History of the copropriete charges (SPECIFICATION.md,
 *              Fiscalite section): the lines of the syndic calls of
 *              funds read per year with their tenant or lessor
 *              classification, the absolute shares and the shares in
 *              percent of the total, the chart drawing the stacked
 *              shares of every year next to the table. The lines
 *              without a classification read as their own share, the
 *              property filter narrowing the history to one bien.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

dol_include_once('/ultimateimmo/class/immosyndicclassification.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Get parameters: the optional property filter.
$fk_property = GETPOSTINT('fk_property');

// Security check
$permissiontoread = $user->rights->ultimateimmo->copro->read;
if (empty($permissiontoread)) {
	accessforbidden();
}

$title = $langs->trans("ImmoSyndicCallStats");
llxHeader('', $title);
print load_fiche_titre($title);

print '<div class="opacitymedium">' . $langs->trans("ImmoSyndicCallStatsIntro") . '</div>';
print '<br>';

// The property filter: every bien of the instance in its display
// order, the history reading every call without a filter.
$propertyarray = array();
$sql = "SELECT p.rowid AS rowid, p.ref AS ref, p.label AS label";
$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty as p";
$sql .= " WHERE p.entity = " . (int) $conf->entity;
$sql .= " ORDER BY p.position, p.ref";
$resql = $db->query($sql);
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		$propertyarray[(int) $obj->rowid] = trim((string) $obj->ref . ' - ' . (string) $obj->label);
	}
	$db->free($resql);
}
print '<form method="GET" action="' . $_SERVER['PHP_SELF'] . '">';
print '<span>' . $langs->trans("ImmoSyndicCallStatsProperty") . ' :</span> <select name="fk_property">';
print '<option value="0"' . ($fk_property == 0 ? ' selected' : '') . '>' . $langs->trans("ImmoSyndicCallStatsAll") . '</option>';
foreach ($propertyarray as $propertyid => $propertylabel) {
	print '<option value="' . $propertyid . '"' . ($propertyid == $fk_property ? ' selected' : '') . '>' . dol_escape_htmltag($propertylabel) . '</option>';
}
print '</select>';
print ' <input type="submit" class="button" value="' . $langs->trans("ImmoFiscalReload") . '">';
print '</form>';
print '<br>';

// The lines of the calls of funds with their classification, read
// per year of the call, the shares accumulated in PHP from the
// stored lines, never recomputed.
$years = array();
$sql = "SELECT YEAR(c.date_call) AS callyear, l.module_class AS module_class, l.amount AS amount";
$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall_line as l";
$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall as c ON l.fk_syndiccall = c.rowid";
$sql .= " WHERE c.date_call IS NOT NULL AND c.date_call <> '0000-00-00'";
if ($fk_property > 0) {
	$sql .= " AND c.fk_property = " . (int) $fk_property;
}
$resql = $db->query($sql);
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		$callyear = $obj->callyear !== null ? (string) $obj->callyear : '';
		if ($callyear === '' || $callyear === '0') {
			continue;
		}
		if (!array_key_exists($callyear, $years)) {
			$years[$callyear] = array(
				'bailleur' => 0.0,
				'locataire' => 0.0,
				'unclassed' => 0.0
			);
		}
		$amount = (float) ($obj->amount !== null ? $obj->amount : 0);
		$moduleclass = $obj->module_class !== null ? (string) $obj->module_class : '';
		if ($moduleclass === ImmoSyndicClassification::CLASS_BAILLEUR) {
			$years[$callyear]['bailleur'] += $amount;
		} elseif ($moduleclass === ImmoSyndicClassification::CLASS_LOCATAIRE) {
			$years[$callyear]['locataire'] += $amount;
		} else {
			$years[$callyear]['unclassed'] += $amount;
		}
	}
	$db->free($resql);
}
ksort($years);

if (count($years) === 0) {
	print '<div class="opacitymedium">' . $langs->trans("ImmoSyndicCallStatsNone") . '</div>';
} else {
	// The chart: one stacked bar per year, the lessor share, the
	// tenant share and the unclassified share of the total, the
	// widths of the segments carrying the proportions of the year.
	$chartwidth = 560.0;
	$labelwidth = 50.0;
	$barheight = 22.0;
	$bargap = 10.0;
	$barcount = count($years);
	$svgheight = (int) ($barcount * ($barheight + $bargap) + $bargap);
	$svg = '<svg viewBox="0 0 ' . (int) ($labelwidth + $chartwidth + 10) . ' ' . $svgheight . '" width="100%" height="' . $svgheight . '" xmlns="http://www.w3.org/2000/svg" role="img">';
	$y = $bargap;
	foreach ($years as $callyear => $shares) {
		$total = $shares['bailleur'] + $shares['locataire'] + $shares['unclassed'];
		$svg .= '<text x="' . (int) ($labelwidth - 6) . '" y="' . (int) ($y + $barheight * 0.72) . '" text-anchor="end" font-size="12" fill="#000">' . dol_escape_htmltag($callyear) . '</text>';
		$x = $labelwidth;
		$segments = array(
			array('width' => $total > 0.0 ? $shares['bailleur'] / $total * $chartwidth : 0.0, 'color' => '#C19875'),
			array('width' => $total > 0.0 ? $shares['locataire'] / $total * $chartwidth : 0.0, 'color' => '#96BBBB'),
			array('width' => $total > 0.0 ? $shares['unclassed'] / $total * $chartwidth : 0.0, 'color' => '#999999')
		);
		foreach ($segments as $segment) {
			if ($segment['width'] > 0.01) {
				$svg .= '<rect x="' . sprintf('%.2F', $x) . '" y="' . (int) $y . '" width="' . sprintf('%.2F', $segment['width']) . '" height="' . (int) $barheight . '" fill="' . $segment['color'] . '"></rect>';
			}
			$x += $segment['width'];
		}
		$y += $barheight + $bargap;
	}
	$svg .= '</svg>';
	print $svg;
	print '<br><span class="opacitymedium">' . $langs->trans("ImmoSyndicCallStatsLegend") . '</span>';
	print '<br><br>';

	// The table: every year with its total, the three shares in the
	// absolute and the two classified shares in percent of the
	// total.
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("ImmoSyndicCallStatsYear") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoSyndicCallStatsTotal") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoSyndicCallStatsBailleur") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoSyndicCallStatsLocataire") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoSyndicCallStatsUnclassed") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoSyndicCallStatsShareBailleur") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoSyndicCallStatsShareLocataire") . '</td>';
	print '</tr>';
	foreach ($years as $callyear => $shares) {
		$total = $shares['bailleur'] + $shares['locataire'] + $shares['unclassed'];
		$sharebailleur = $total > 0.0 ? $shares['bailleur'] / $total * 100.0 : 0.0;
		$sharelocataire = $total > 0.0 ? $shares['locataire'] / $total * 100.0 : 0.0;
		print '<tr class="oddeven">';
		print '<td>' . dol_escape_htmltag((string) $callyear) . '</td>';
		print '<td class="right">' . price($total) . '</td>';
		print '<td class="right">' . price($shares['bailleur']) . '</td>';
		print '<td class="right">' . price($shares['locataire']) . '</td>';
		print '<td class="right">' . price($shares['unclassed']) . '</td>';
		print '<td class="right">' . price2num($sharebailleur, 2) . '%</td>';
		print '<td class="right">' . price2num($sharelocataire, 2) . '%</td>';
		print '</tr>';
	}
	print '</table>';
	print '</div>';
}

// End of page
llxFooter();
$db->close();
