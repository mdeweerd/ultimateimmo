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
 * \file        valuation/immovaluation_charts.php
 * \ingroup     ultimateimmo
 * \brief       Valuation charts of the fiscal lot (SPECIFICATION.md,
 *              Valuation graphs section): the absolute values, the
 *              base 100 at a reference year and the yearly sum of
 *              the properties of a scope, the whole portfolio, one
 *              owner or one property, rendered the way the module
 *              stats pages already render.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

include_once DOL_DOCUMENT_ROOT . '/core/class/dolgraph.class.php';
include_once DOL_DOCUMENT_ROOT . '/theme/' . $conf->theme . '/theme_vars.inc.php';
dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immovaluation.class.php');
dol_include_once('/ultimateimmo/class/immoifiengine.class.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Security check
$permissiontoread = $user->rights->ultimateimmo->valuation->read;
if (empty($permissiontoread)) {
	accessforbidden();
}

// The scope of the charts: the whole portfolio, the properties of
// one owner or one property, the reference year of the base 100.
$scope = GETPOST('scope', 'aZ09');
if (!in_array($scope, array('portfolio', 'owner', 'property'), true)) {
	$scope = 'portfolio';
}
$fk_owner = GETPOSTINT('fk_owner');
$propertyid = GETPOSTINT('id');
$retyear = GETPOSTINT('retyear');

/*
 * View
 */

llxHeader();

print load_fiche_titre($langs->trans("ImmoValuationCharts"));

// The owners and the properties the scope selectors read.
$ownerarray = array();
$sql = "SELECT o.rowid AS rowid, o.firstname AS firstname, o.lastname AS lastname";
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

$propertyarray = array();
$sql = "SELECT p.rowid AS rowid, p.ref AS ref, p.label AS label";
$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty as p";
$sql .= " WHERE p.entity = " . (int) $conf->entity;
$sql .= " ORDER BY p.label, p.ref";
$resql = $db->query($sql);
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		$propertyarray[] = array('id' => (int) $obj->rowid, 'ref' => (string) $obj->ref, 'label' => (string) $obj->label);
	}
	$db->free($resql);
}

// The scope form: the selectors keep their GET values, the
// reference year applies to the base-100 chart only.
print '<form method="GET" action="' . $_SERVER["PHP_SELF"] . '">';
print '<span>' . $langs->trans("ImmoValuationChartScope") . ':</span> <select name="scope">';
foreach (array('portfolio' => 'ImmoValuationScopePortfolio', 'owner' => 'ImmoValuationScopeOwner', 'property' => 'ImmoValuationScopeProperty') as $scopekey => $scopekeylabel) {
	print '<option value="' . $scopekey . '"' . ($scope == $scopekey ? ' selected' : '') . '>' . $langs->trans($scopekeylabel) . '</option>';
}
print '</select>';
print ' <span>' . $langs->trans("ImmoFiscalOwner") . ':</span> <select name="fk_owner">';
print '<option value="0">&nbsp;</option>';
foreach ($ownerarray as $owneridopt => $ownerlabel) {
	print '<option value="' . $owneridopt . '"' . ($scope == 'owner' && $owneridopt == $fk_owner ? ' selected' : '') . '>' . dol_escape_htmltag($ownerlabel) . '</option>';
}
print '</select>';
print ' <span>' . $langs->trans("ImmoProperty") . ':</span> <select name="id">';
print '<option value="0">&nbsp;</option>';
foreach ($propertyarray as $propertyopt) {
	print '<option value="' . $propertyopt['id'] . '"' . ($scope == 'property' && $propertyopt['id'] == $propertyid ? ' selected' : '') . '">' . dol_escape_htmltag(trim((string) ($propertyopt['label'] !== '' ? $propertyopt['label'] : $propertyopt['ref']))) . '</option>';
}
print '</select>';
print ' <span>' . $langs->trans("ImmoValuationChartRefYear") . ':</span> <input type="text" class="flat maxwidth50" name="retyear" value="' . dol_escape_htmltag((string) $retyear) . '">';
print ' <input type="submit" class="button" value="' . $langs->trans("ImmoFiscalReload") . '">';
print '</form>';

// The properties of the scope with their valuation series.
$properties = array();
$sql = "SELECT p.rowid AS rowid, p.ref AS ref, p.label AS label";
$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty as p";
$sql .= " WHERE p.entity = " . (int) $conf->entity;
if ($scope == 'owner') {
	$sql .= " AND p.fk_owner = " . (int) $fk_owner;
} elseif ($scope == 'property') {
	$sql .= " AND p.rowid = " . (int) $propertyid;
}
$sql .= " ORDER BY p.label, p.ref";
$resql = $db->query($sql);
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		$properties[] = array('id' => (int) $obj->rowid, 'ref' => (string) $obj->ref, 'label' => (string) $obj->label);
	}
	$db->free($resql);
}

$valuationobj = new ImmoValuation($db);
$propertyseries = array();
foreach ($properties as $property) {
	$valuations = $valuationobj->fetchAllFromProperty($property['id']);
	if (count($valuations) == 0) {
		continue;
	}
	$entries = array();
	foreach ($valuations as $valuation) {
		$entries[] = array(
			'date' => (int) (is_numeric($valuation->valuation_date) ? $valuation->valuation_date : dol_stringtotime($valuation->valuation_date, 1)),
			'value' => (float) $valuation->value
		);
	}
	$propertyseries[] = array(
		'id' => (int) $property['id'],
		'ref' => (string) $property['ref'],
		'entries' => $entries
	);
}

if (count($propertyseries) == 0) {
	print '<div class="opacitymedium">' . $langs->trans("NoRecordFound") . '</div>';
	llxFooter();
	$db->close();
	exit();
}

// The year range of the scope: the first valuation year of its
// properties to the last one, the value of a year reading the 31st
// of December.
$firstyear = 0;
$lastyear = 0;
foreach ($propertyseries as $series) {
	foreach ($series['entries'] as $entry) {
		$entryyear = (int) dol_print_date($entry['date'], '%Y');
		if ($firstyear == 0 || $entryyear < $firstyear) {
			$firstyear = $entryyear;
		}
		if ($entryyear > $lastyear) {
			$lastyear = $entryyear;
		}
	}
}
if ($retyear < $firstyear || $retyear > $lastyear) {
	$retyear = $firstyear;
}

// The yearly series of every property, the base-100 series reading
// the reference year of the form.
$yearly = array();
foreach ($propertyseries as $series) {
	$yearly[] = ImmoIfiEngine::yearlyValueSeries($series['entries'], $firstyear, $lastyear);
}

$base100 = array();
foreach ($yearly as $seriesvalues) {
	$base100[] = ImmoIfiEngine::base100Series($seriesvalues, $retyear);
}

/**
 * Render one DolGraph of the page.
 *
 * @param string  $filename The png the graph draws into, under the temp dir of the module
 * @param string  $title    The title of the graph
 * @param array<int, array<int, string|int|float>> $data The data rows, the label first
 * @param array<int, string> $legend The legend, one entry per series
 * @param array<int, string> $types  The type of every series
 * @return void
 */
function printValuationChart($filename, $title, $data, $legend, $types)
{
	global $conf, $langs;

	if (count($data) == 0) {
		return;
	}

	$dir = $conf->ultimateimmo->dir_temp;
	dol_mkdir($dir);

	$px = new DolGraph();
	$mesg = $px->isGraphKo();
	if (!$mesg) {
		$px->SetData($data);
		$px->SetLegend($legend);
		$px->SetType($types);
		$px->SetMaxValue($px->GetCeilMaxValue());
		$px->SetHeight('300');
		$px->SetYLabel($langs->trans("Amount"));
		$px->SetTitle($title);
		$px->draw($dir . '/' . $filename, DOL_URL_ROOT . '/viewimage.php?modulepart=ultimateimmo_temp&amp;file=' . $filename);
	} else {
		print $mesg;
	}
}

// Graph 1, the absolute values: one line per property of the scope.
$data = array();
$legend = array();
$types = array();
foreach ($propertyseries as $index => $series) {
	$legend[] = $series['ref'];
	$types[] = 'lines';
}
for ($year = $firstyear; $year <= $lastyear; $year++) {
	$row = array((string) $year);
	foreach ($yearly as $seriesvalues) {
		$row[] = $seriesvalues[$year];
	}
	$data[] = $row;
}
print load_fiche_titre($langs->trans("ImmoValuationChartAbsolute"), '', '');
printValuationChart('valuationcharts-absolute.png', $langs->trans("ImmoValuationChartAbsolute"), $data, $legend, $types);

// Graph 2, the base 100 at the reference year: the properties
// whose reference value is zero carry no ratio and read out.
$data = array();
$legend = array();
$types = array();
foreach ($propertyseries as $index => $series) {
	if (count($base100[$index]) == 0) {
		continue;
	}
	$legend[] = $series['ref'];
	$types[] = 'lines';
}
for ($year = $firstyear; $year <= $lastyear; $year++) {
	$row = array((string) $year);
	$empty = true;
	foreach ($propertyseries as $index => $series) {
		if (count($base100[$index]) == 0) {
			continue;
		}
		$row[] = $base100[$index][$year];
		$empty = false;
	}
	if (!$empty) {
		$data[] = $row;
	}
}
if (count($legend) > 0) {
	print load_fiche_titre($langs->trans("ImmoValuationChartBase100") . ' - ' . $retyear, '', '');
	printValuationChart('valuationcharts-base100.png', $langs->trans("ImmoValuationChartBase100"), $data, $legend, $types);
} else {
	print '<div class="opacitymedium">' . $langs->trans("ImmoValuationChartNoBase100") . '</div>';
}

// Graph 3, the yearly sum of the scope: the DolGraph of the core
// carries no stacked multi-series type, so the sum of the
// properties reads as one bar per year.
$data = array();
for ($year = $firstyear; $year <= $lastyear; $year++) {
	$total = 0.0;
	foreach ($yearly as $seriesvalues) {
		$total += (float) $seriesvalues[$year];
	}
	$data[] = array((string) $year, $total);
}
print load_fiche_titre($langs->trans("ImmoValuationChartSum"), '', '');
printValuationChart('valuationcharts-sum.png', $langs->trans("ImmoValuationChartSum"), $data, array($langs->trans("ImmoValuationChartSum")), array('bars'));

// End of page
llxFooter();
$db->close();
