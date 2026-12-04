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
 * \file    .ci/scripts/seed-button-data.php
 * \brief   Seeds the data of the button walk of the page smoke
 *          (.ci/scripts/smoke-pages.sh): one owner and one
 *          validated property, free of any building so the Lot
 *          fiscal button of the property card renders. Every row
 *          carries the UITESTBUTTON marker and the leftovers of a
 *          previous run are wiped first, so the walk is
 *          re-iterable. Prints OWNERID=<id> and PROPERTYID=<id> on
 *          stdout for the
 *          smoke. Reads DOLIBARR_HTDOCS from the environment (see
 *          .github/workflows/test.yml).
 */

if (PHP_SAPI !== 'cli') {
	echo "Error: this script must be run from the command line.\n";
	exit(1);
}

global $conf, $db, $langs, $user, $mysoc;

$htdocs = getenv('DOLIBARR_HTDOCS');
if (!$htdocs || !file_exists($htdocs . '/master.inc.php')) {
	fwrite(STDERR, 'DOLIBARR_HTDOCS does not point at an htdocs directory (got "' . $htdocs . '")' . "\n");
	exit(2);
}

require_once $htdocs . '/master.inc.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immoproperty.class.php');

// The CI user holds the module rights (see activate-module.php).
$user = new User($db);
if ($user->fetch(1) <= 0) {
	fwrite(STDERR, "Cannot load the CI user (id 1)\n");
	exit(2);
}

$marker = 'UITESTBUTTON';

/**
 * Exit with the message on stderr.
 *
 * @param  string $msg Failure description
 * @return void
 */
function seed_fail($msg)
{
	fwrite(STDERR, 'FAIL: ' . $msg . "\n");
	exit(1);
}

// Leftovers of a previous run are wiped first, children before
// parents: the building the Lot fiscal button of a previous walk
// created carries the label of the property, so its marker label
// is wiped the same way.
$cleanup = array(
	array('ultimateimmo_building', 'label'),
	array('ultimateimmo_immoproperty', 'label'),
	array('ultimateimmo_immoowner', 'lastname'),
	array('ultimateimmo_immoowner', 'ref'),
);
foreach ($cleanup as $spec) {
	$resql = $db->query(
		'DELETE FROM ' . MAIN_DB_PREFIX . $spec[0]
		. ' WHERE ' . $spec[1] . " LIKE '" . $db->escape($marker) . "%'"
	);
	if (!$resql) {
		seed_fail('cleanup of ' . MAIN_DB_PREFIX . $spec[0] . ': ' . $db->lasterror());
	}
}

// Prerequisite: the property type dictionary the activation loads.
$resql = $db->query(
	'SELECT rowid FROM ' . MAIN_DB_PREFIX . "c_ultimateimmo_immoproperty_type"
	. ' WHERE active = 1 ORDER BY rowid LIMIT 1'
);
$obj = $resql ? $db->fetch_object($resql) : null;
if (!$obj) {
	seed_fail('no active c_ultimateimmo_immoproperty_type row: the module data was not loaded at activation');
}
$propertytype = (int) $obj->rowid;

// The owner of the property.
$owner = new ImmoOwner($db);
$owner->ref = $marker . '-OWNER';
$owner->civility_id = 3;
$owner->firstname = 'Bouton';
$owner->lastname = $marker . '-Proprietaire';
$owner->email = strtolower($marker) . '-owner@example.com';
$owner->phone = '0102030405';
$owner->status = 1;
$ownerid = $owner->create($user);
if ($ownerid <= 0) {
	$errors = '';
	if (is_array($owner->errors) && !empty($owner->errors)) {
		$errors = ' | ' . implode(' | ', $owner->errors);
	}
	seed_fail('create ImmoOwner: ' . $owner->error . $errors);
}

// The country of the seeded address: France, from the country
// dictionary of the core, the same read the demo case carries.
$countryid = 0;
$resql = $db->query(
	'SELECT rowid FROM ' . MAIN_DB_PREFIX . "c_country"
	. " WHERE code = 'FR' ORDER BY rowid LIMIT 1"
);
if ($resql) {
	$obj = $db->fetch_object($resql);
	if ($obj) {
		$countryid = (int) $obj->rowid;
	}
}

// The validated property, free of any building: the Lot fiscal
// button renders when the status reads 1 and no building links to
// the property yet. The address is a real public street, so the
// price search sources resolve it.
$property = new ImmoProperty($db);
$property->label = $marker . '-Bien';
$property->property_type_id = $propertytype;
$property->fk_owner = $ownerid;
$property->address = 'Rue de Rivoli';
$property->zip = '75004';
$property->town = 'Paris';
$property->country_id = $countryid;
$property->area = '55';
$property->numroom = 3;
$property->status = 1;
$propertyid = $property->create($user);
if ($propertyid <= 0) {
	$errors = '';
	if (is_array($property->errors) && !empty($property->errors)) {
		$errors = ' | ' . implode(' | ', $property->errors);
	}
	seed_fail('create ImmoProperty: ' . $property->error . $errors);
}

echo 'OWNERID=' . (int) $ownerid . "\n";
echo 'PROPERTYID=' . (int) $propertyid . "\n";
