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
 * \file    test/phpunit/UltimateimmoFiscalTest.php
 * \brief   PHPUnit cases of the fiscalite lot (SPECIFICATION.md,
 *          Fiscalite section): one case family per implementation
 *          step, every scenario of the specification landing with the
 *          step that makes it possible (PLAN.md, fixture rule). The
 *          file bootstraps itself against the htdocs of the CI
 *          instance (DOLIBARR_HTDOCS, see .github/workflows/test.yml)
 *          the way the api test file does, so the cases run on both
 *          Dolibarr versions of the test matrix.
 */

use PHPUnit\Framework\TestCase;

if (PHP_SAPI !== 'cli') {
	echo "Error: this test must be run from the command line.\n";
	exit(1);
}

// PHPUnit includes this file from a method of its own, so the file
// scope here is a function scope: the Dolibarr globals are bound by
// hand before the master include, which then writes into the real
// globals instead of into local variables of the loader.
global $conf, $db, $langs, $user;

$htdocs = getenv('DOLIBARR_HTDOCS');
if (!$htdocs || !file_exists($htdocs . '/master.inc.php')) {
	fwrite(STDERR, 'DOLIBARR_HTDOCS does not point at an htdocs directory (got "' . $htdocs . '")' . "\n");
	exit(2);
}

require_once $htdocs . '/master.inc.php';

dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immoowner_fiscal_class.class.php');

/**
 * PHPUnit cases of the fiscalite lot.
 *
 * @backupGlobals disabled
 * @remarks backupGlobals must be disabled to keep db, conf and user.
 */
final class UltimateimmoFiscalTest extends TestCase
{
	/**
	 * Step 1, lessor charge categories (PLAN.md): the activation
	 * seed of the module records the four lessor categories the
	 * fiscal lot adds, active, for every country.
	 *
	 * @return void
	 */
	public function testLessorCostCategoriesAreSeeded()
	{
		global $conf, $db;

		$expected = array('COSTTYPE019', 'COSTTYPE020', 'COSTTYPE021', 'COSTTYPE022');
		$found = array();
		$sql = "SELECT ref FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocost_type"
			. " WHERE entity = " . (int) $conf->entity
			. " AND ref IN ('" . join("','", $expected) . "') AND status = 1";
		$resql = $db->query($sql);
		$this->assertTrue((bool) $resql, 'The cost type query must run: ' . $db->lasterror());
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$found[] = $obj->ref;
		}
		if ($resql) {
			$db->free($resql);
		}
		sort($found);
		$this->assertSame($expected, $found, 'The four lessor categories of the fiscal lot must be seeded at activation');
	}

	/**
	 * Step 2, owner fiscal class (PLAN.md): the activation seed
	 * records the seven French lessor regimes of the
	 * ImmoOwnerFiscalClass dictionary for a company that declares
	 * France, and the owner table carries the fk_fiscal_class
	 * column the migration of init() adds to an existing
	 * installation.
	 *
	 * @return void
	 */
	public function testOwnerFiscalClassDictionarySeeded()
	{
		global $conf, $db;

		$expected = array('MICRO_FONCIER', 'REEL', 'LMNP', 'SCI_IR', 'SCI_IS', 'SOCIETE', 'INDIVISION');
		$found = array();
		$sql = "SELECT ref FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class"
			. " WHERE entity = " . (int) $conf->entity
			. " AND ref IN ('" . join("','", $expected) . "') AND active = 1";
		$resql = $db->query($sql);
		$this->assertTrue((bool) $resql, 'The fiscal class query must run: ' . $db->lasterror());
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$found[] = $obj->ref;
		}
		if ($resql) {
			$db->free($resql);
		}
		sort($found);
		$this->assertSame($expected, $found, 'The seven French lessor regimes must be seeded at activation');
	}

	/**
	 * Step 2, owner fiscal class (PLAN.md): the fk_fiscal_class
	 * value of an owner survives create, fetch and update, so the
	 * fiscal reports can read the regime of a lessor from the
	 * owner record. The rows of a previous run are wiped first.
	 *
	 * @return void
	 */
	public function testOwnerFiscalClassRoundTrip()
	{
		global $conf, $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Pick two active fiscal classes (LMNP then REEL).
		$classes = array();
		$sqlc = "SELECT rowid, ref FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class"
			. " WHERE entity = " . (int) $conf->entity . " AND active = 1 AND ref IN ('LMNP', 'REEL')"
			. " ORDER BY ref";
		$resqlc = $db->query($sqlc);
		$this->assertTrue((bool) $resqlc, 'The fiscal class query must run: ' . $db->lasterror());
		while ($resqlc && ($obj = $db->fetch_object($resqlc))) {
			$classes[$obj->ref] = (int) $obj->rowid;
		}
		if ($resqlc) {
			$db->free($resqlc);
		}
		$this->assertCount(2, $classes, 'The seeded LMNP and REEL fiscal classes must exist');

		// Wipe the leftovers of a previous run.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous runs must run: ' . $db->lasterror());

		$owner = new ImmoOwner($db);
		$owner->ref = $marker . '-OWNER';
		$owner->civility_id = 3;
		$owner->firstname = 'Marie';
		$owner->lastname = $marker . '-Proprietaire';
		$owner->email = strtolower($marker) . '-owner@example.com';
		$owner->address = '1 rue du Test';
		$owner->zip = '75001';
		$owner->town = 'Paris';
		$owner->status = 1;
		$owner->fk_fiscal_class = $classes['LMNP'];
		$ownerid = $owner->create($user);
		$this->assertGreaterThan(0, $ownerid, 'The owner create must succeed: ' . $owner->error . join(',', $owner->errors));

		$check = new ImmoOwner($db);
		$this->assertGreaterThan(0, $check->fetch($ownerid), 'The owner must be fetched back');
		$this->assertSame($classes['LMNP'], (int) $check->fk_fiscal_class, 'The fiscal class must be read back after create');

		$check->fk_fiscal_class = $classes['REEL'];
		$this->assertGreaterThan(0, $check->update($user), 'The owner update must succeed: ' . $check->error . join(',', $check->errors));

		$check2 = new ImmoOwner($db);
		$this->assertGreaterThan(0, $check2->fetch($ownerid), 'The owner must be fetched back after update');
		$this->assertSame($classes['REEL'], (int) $check2->fk_fiscal_class, 'The fiscal class must be read back after update');

		$this->assertGreaterThan(0, $check2->delete($user), 'The owner delete must succeed: ' . $check2->error . join(',', $check2->errors));

		$db->rollback();
	}
}
