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
 *              stats pages already render. The scope select drives
 *              the reload (the RECHARGER keeps the same scope and
 *              the same selectors), the filter recap reads above
 *              the absolute values, and the owner and the property
 *              cards open the page under their valuation tab, the
 *              scope of the record preselected and its charts drawn
 *              over the ten last years at most.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

include_once DOL_DOCUMENT_ROOT . '/core/class/dolgraph.class.php';
include_once DOL_DOCUMENT_ROOT . '/theme/' . $conf->theme . '/theme_vars.inc.php';
dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immoproperty.class.php');
dol_include_once('/ultimateimmo/class/immovaluation.class.php');
dol_include_once('/ultimateimmo/class/immoifiengine.class.php');
dol_include_once('/ultimateimmo/lib/immoowner.lib.php');
dol_include_once('/ultimateimmo/lib/immoproperty.lib.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Security check
$permissiontoread = $user->rights->ultimateimmo->valuation->read;
if (empty($permissiontoread)) {
	accessforbidden();
}

// The scope of the charts: the whole portfolio, the properties of
// one owner or one property, the reference year of the base 100.
// The scope select drives: a reload of the form keeps the scope it
// reads whatever the selectors carry, and a link without its scope
// keeps the record inference (a lone property or owner param).
$scope = GETPOST('scope', 'aZ09');
if (!in_array($scope, array('portfolio', 'owner', 'property'), true)) {
	if (GETPOSTINT('id') > 0) {
		$scope = 'property';
	} elseif (GETPOSTINT('fk_owner') > 0) {
		$scope = 'owner';
	} else {
		$scope = 'portfolio';
	}
}
$fk_owner = GETPOSTINT('fk_owner');
$propertyid = GETPOSTINT('id');
$retyear = GETPOSTINT('retyear');

// The record of the scope when the page opens under the tab of a
// card: the head and the banner of the record frame the charts,
// one concrete variable per family so the prepareHead of each
// reads its own class.
/** @var ImmoOwner|null $cardowner */
$cardowner = null;
/** @var ImmoProperty|null $cardproperty */
$cardproperty = null;
if ($scope == 'owner' && $fk_owner > 0) {
	$cardowner = new ImmoOwner($db);
	if ($cardowner->fetch($fk_owner) <= 0) {
		$cardowner = null;
	}
} elseif ($scope == 'property' && $propertyid > 0) {
	$cardproperty = new ImmoProperty($db);
	if ($cardproperty->fetch($propertyid) <= 0) {
		$cardproperty = null;
	}
}

/*
 * View
 */

llxHeader();

// The card of the record frames the charts, the standalone page
// keeps its own title.
$iscardcontext = false;
if ($cardowner !== null) {
	$head = immoownerPrepareHead($cardowner);
	print dol_get_fiche_head($head, 'valuation', $langs->trans("ImmoOwner"), -1, 'user');
	$linkback = '<a href="' . dol_buildpath('/ultimateimmo/owner/immoowner_list.php', 1) . '?restore_lastsearch_values=1">' . $langs->trans("BackToList") . '</a>';
	dol_banner_tab($cardowner, 'ref', $linkback, 1, 'ref', 'ref');
	$iscardcontext = true;
}
if (!$iscardcontext && $cardproperty !== null) {
	$head = immopropertyPrepareHead($cardproperty);
	print dol_get_fiche_head($head, 'valuation', $langs->trans("ImmoProperty"), -1, $cardproperty->picto);
	$linkback = '<a href="' . dol_buildpath('/ultimateimmo/property/immoproperty_list.php', 1) . '?restore_lastsearch_values=1">' . $langs->trans("BackToList") . '</a>';
	dol_banner_tab($cardproperty, 'ref', $linkback, 1, 'ref', 'ref');
	$iscardcontext = true;
}
if (!$iscardcontext) {
	print load_fiche_titre($langs->trans("ImmoValuationCharts"));
}

// The owners and the properties the scope selectors read, the
// property selector constrained to the properties of the chosen
// owner.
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
if ($fk_owner > 0) {
	$sql .= " AND p.fk_owner = " . (int) $fk_owner;
}
$sql .= " ORDER BY p.label, p.ref";
$resql = $db->query($sql);
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		$propertyarray[] = array('id' => (int) $obj->rowid, 'ref' => (string) $obj->ref, 'label' => (string) $obj->label);
	}
	$db->free($resql);
}

// The properties of the scope with their valuation series.
$properties = array();
$sql = "SELECT p.rowid AS rowid, p.ref AS ref, p.label AS label";
$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty as p";
$sql .= " WHERE p.entity = " . (int) $conf->entity;
if ($scope == 'owner' && $fk_owner > 0) {
	$sql .= " AND p.fk_owner = " . (int) $fk_owner;
} elseif ($scope == 'property' && $propertyid > 0) {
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

// The year range of the scope: the first valuation year of its
// properties to the last one, the value of a year reading the 31st
// of December, the whole range cut to the ten last years at most
// so the charts open on the recent history of the record.
$firstyear = 0;
$lastyear = 0;
if (count($propertyseries) > 0) {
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
	list($firstyear, $lastyear) = ImmoIfiEngine::chartYearWindow($firstyear, $lastyear, (int) dol_now());

	// The reference year of the base 100 defaults to the first year
	// of the window, the input of the form reads it back.
	if ($retyear < $firstyear || $retyear > $lastyear) {
		$retyear = $firstyear;
	}
}

// The scope form: it reads whatever the scope carries, so a scope
// without any valuation keeps its selectors and reloads on another
// one, the selects preselected with the values of the request.
print '<form method="GET" action="' . $_SERVER["PHP_SELF"] . '">';
print '<span>' . $langs->trans("ImmoValuationChartScope") . ':</span> <select name="scope">';
foreach (array('portfolio' => 'ImmoValuationScopePortfolio', 'owner' => 'ImmoValuationScopeOwner', 'property' => 'ImmoValuationScopeProperty') as $scopekey => $scopekeylabel) {
	print '<option value="' . $scopekey . '"' . ($scope == $scopekey ? ' selected' : '') . '>' . $langs->trans($scopekeylabel) . '</option>';
}
print '</select>';
print ' <span>' . $langs->trans("ImmoFiscalOwner") . ':</span> <select name="fk_owner">';
print '<option value="0"' . ($fk_owner == 0 ? ' selected' : '') . '>&nbsp;</option>';
foreach ($ownerarray as $owneridopt => $ownerlabel) {
	print '<option value="' . $owneridopt . '"' . ($fk_owner == $owneridopt ? ' selected' : '') . '>' . dol_escape_htmltag($ownerlabel) . '</option>';
}
print '</select>';
print ' <span>' . $langs->trans("ImmoProperty") . ':</span> <select name="id">';
print '<option value="0"' . ($propertyid == 0 ? ' selected' : '') . '>&nbsp;</option>';
foreach ($propertyarray as $propertyopt) {
	print '<option value="' . $propertyopt['id'] . '"' . ($propertyid == $propertyopt['id'] ? ' selected' : '') . '">' . dol_escape_htmltag(trim((string) ($propertyopt['label'] !== '' ? $propertyopt['label'] : $propertyopt['ref']))) . '</option>';
}
print '</select>';
print ' <span>' . $langs->trans("ImmoValuationChartRefYear") . ':</span> <input type="text" class="flat maxwidth50" name="retyear" value="' . dol_escape_htmltag((string) $retyear) . '">';
print ' <input type="submit" class="button" value="' . $langs->trans("ImmoFiscalReload") . '">';
print '</form>';
print '<br>';

if (count($propertyseries) == 0) {
	// The scope carries no valuation: the message reads what the
	// charts need instead of the bare record not found, the form
	// above stays the way out.
	print '<div class="opacitymedium">' . $langs->trans("ImmoValuationChartNoData") . '</div>';
	if ($iscardcontext) {
		print dol_get_fiche_end();
	}
	llxFooter();
	$db->close();
	exit();
}

// The filter recap above the charts: the scope of the page, the
// record it reads, the window of its years and the reference year
// of the base 100, so the printed charts answer their filters
// without scrolling back to the form.
if ($cardowner !== null) {
	$scoperecord = trim(((string) $cardowner->firstname) . ' ' . ((string) $cardowner->lastname));
	if ($scoperecord === '') {
		$scoperecord = (string) $cardowner->ref;
	}
	$scopelabel = $langs->trans("ImmoValuationScopeOwner") . ' : ' . $scoperecord;
} elseif ($cardproperty !== null) {
	$scoperecord = (string) $cardproperty->label;
	if ($scoperecord === '') {
		$scoperecord = (string) $cardproperty->ref;
	}
	$scopelabel = $langs->trans("ImmoValuationScopeProperty") . ' : ' . $scoperecord;
} else {
	$scopelabel = $langs->trans("ImmoValuationScopePortfolio");
}
print '<div class="opacitymedium">' . dol_escape_htmltag($scopelabel . ' - ' . $langs->trans("ImmoValuationChartWindow", $firstyear, $lastyear) . ' - ' . $langs->trans("ImmoValuationChartRefYear") . ' ' . (int) $retyear) . '</div>';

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
		// DolGraph::draw builds the html of its chart into a
		// private member and prints nothing: the page keeps its
		// charts only when it prints what its draw built (the
		// reported page answered its filters without any chart,
		// the draw alone leaving the built html unread).
		print $px->show();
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
// The three charts share one row on a wide screen: their width allows
// the three side by side, the flex row keeps them on one line and lets
// them stack when the screen narrows (the maintenance chat of the
// 2026-12-06). Every chart keeps its title in its own cell.
print '<div class="valuationcharts-row" style="display: flex; flex-wrap: wrap; align-items: flex-start; gap: 8px;">';
print '<div style="flex: 1 1 320px; min-width: 300px;">';
print load_fiche_titre($langs->trans("ImmoValuationChartAbsolute"), '', '');
printValuationChart('valuationcharts-absolute.png', $langs->trans("ImmoValuationChartAbsolute"), $data, $legend, $types);
print '</div>';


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
print '<div style="flex: 1 1 320px; min-width: 300px;">';
if (count($legend) > 0) {
	print load_fiche_titre($langs->trans("ImmoValuationChartBase100") . ' - ' . $retyear, '', '');
	printValuationChart('valuationcharts-base100.png', $langs->trans("ImmoValuationChartBase100"), $data, $legend, $types);
} else {
	print '<div class="opacitymedium">' . $langs->trans("ImmoValuationChartNoBase100") . '</div>';
}
print '</div>';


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
print '<div style="flex: 1 1 320px; min-width: 300px;">';
print load_fiche_titre($langs->trans("ImmoValuationChartSum"), '', '');
printValuationChart('valuationcharts-sum.png', $langs->trans("ImmoValuationChartSum"), $data, array($langs->trans("ImmoValuationChartSum")), array('bars'));
print '</div>';
print '</div>';


if ($iscardcontext) {
	print dol_get_fiche_end();
}

// End of page
llxFooter();
$db->close();
