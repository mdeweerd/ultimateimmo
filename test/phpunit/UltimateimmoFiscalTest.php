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
dol_include_once('/ultimateimmo/class/immocost.class.php');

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
	 * of the ImmoOwnerFiscalClass dictionary is French by design,
	 * so a company that declares France receives the seven lessor
	 * regimes and a company of another country receives none
	 * (its users record their own regimes through the dict.php
	 * tab). The CI matrix covers both cases: the demo dump of the
	 * 24.0.4 job declares France, the one of the 20.0.4 job
	 * declares India, and the migration of init() adds the
	 * fk_fiscal_class column to the owner table of an existing
	 * installation on both.
	 *
	 * @return void
	 */
	public function testOwnerFiscalClassDictionarySeedFollowsCountry()
	{
		global $conf, $db, $mysoc;

		$expected = array('INDIVISION', 'LMNP', 'MICRO_FONCIER', 'REEL', 'SCI_IR', 'SCI_IS', 'SOCIETE');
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

		if (is_object($mysoc) && $mysoc->country_code == 'FR') {
			$this->assertSame($expected, $found, 'A company that declares France must receive the seven lessor regimes at activation');
		} else {
			$this->assertSame(array(), $found, 'The French regimes must not be seeded for a company outside France');
		}
	}

	/**
	 * Step 2, owner fiscal class (PLAN.md): the fk_fiscal_class
	 * value of an owner survives create, fetch and update, so the
	 * fiscal reports can read the regime of a lessor from the
	 * owner record. The two regimes the round trip switches
	 * between are created first when the activation seed recorded
	 * none (a company outside France receives none), inside the
	 * transaction the case rolls back at the end, and the rows of
	 * a previous run are wiped before.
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

		// Pick the two regimes of the round trip, seeded by the
		// activation or created right here for a company outside
		// France (rolled back with the case).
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
		foreach (array('LMNP', 'REEL') as $regime) {
			if (isset($classes[$regime])) {
				continue;
			}
			$sqli = "INSERT INTO " . MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class (ref, entity, label, active)"
				. " VALUES ('" . $regime . "', " . (int) $conf->entity . ", '" . $regime . " (test)', 1)";
			$this->assertTrue((bool) $db->query($sqli), 'The fixture row of the ' . $regime . ' regime must insert: ' . $db->lasterror());
			$classes[$regime] = (int) $db->last_insert_id(MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class");
		}
		$this->assertCount(2, $classes, 'The LMNP and REEL regimes must exist for the round trip');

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

	/**
	 * Step 3, ImmoCost line additions (PLAN.md): the support of the
	 * charge (direct invoice, copro call of funds, provision
	 * regularisation), its recovery (bailleur, locataire, shared)
	 * with the bail clause reference and the recoverable VAT flag
	 * survive create, fetch, update and fetch again, so the fiscal
	 * reports can read them from the cost line. The fields play no
	 * country role: the case runs identically on the two jobs of the
	 * matrix, the FR (24.0.4) and the IN (20.0.4) demo dumps.
	 *
	 * @return void
	 */
	public function testCostLineFiscalFieldsRoundTrip()
	{
		global $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Wipe the leftovers of a previous run.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocost"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous runs must run: ' . $db->lasterror());

		$datestart = dol_mktime(0, 0, 0, 1, 1, 2026);
		$dateend = dol_mktime(0, 0, 0, 12, 31, 2026);

		// A copro call of funds shared between the landlord and the
		// tenant, its VAT recoverable, the recovery carried by a
		// clause of the bail.
		$cost = new ImmoCost($db);
		$cost->ref = $marker . '-COST';
		$cost->label = $marker . ' Charge copropriete';
		$cost->amount = 240;
		$cost->support = 2;
		$cost->recovery = 3;
		$cost->recovery_clause = 'Article 12 du bail';
		$cost->vat_recoverable = 1;
		$cost->date_start = $datestart;
		$cost->date_end = $dateend;
		$cost->status = 1;
		$costid = $cost->create($user);
		$this->assertGreaterThan(0, $costid, 'The cost create must succeed: ' . $cost->error . join(',', $cost->errors));

		$check = new ImmoCost($db);
		$this->assertGreaterThan(0, $check->fetch($costid), 'The cost must be fetched back');
		$this->assertSame(2, (int) $check->support, 'The support must be read back after create');
		$this->assertSame(3, (int) $check->recovery, 'The recovery must be read back after create');
		$this->assertSame('Article 12 du bail', (string) $check->recovery_clause, 'The bail clause must be read back after create');
		$this->assertSame(1, (int) $check->vat_recoverable, 'The recoverable VAT flag must be read back after create');

		// Switch every fiscal field: a direct invoice borne by the
		// landlord, no clause, a VAT the company does not recover.
		$check->support = 1;
		$check->recovery = 1;
		$check->recovery_clause = '';
		$check->vat_recoverable = 0;
		$this->assertGreaterThan(0, $check->update($user), 'The cost update must succeed: ' . $check->error . join(',', $check->errors));

		$check2 = new ImmoCost($db);
		$this->assertGreaterThan(0, $check2->fetch($costid), 'The cost must be fetched back after update');
		$this->assertSame(1, (int) $check2->support, 'The support must be read back after update');
		$this->assertSame(1, (int) $check2->recovery, 'The recovery must be read back after update');
		$this->assertSame('', (string) $check2->recovery_clause, 'The bail clause must be empty after update');
		$this->assertSame(0, (int) $check2->vat_recoverable, 'The recoverable VAT flag must be read back after update');

		$this->assertGreaterThan(0, $check2->delete($user), 'The cost delete must succeed: ' . $check2->error . join(',', $check2->errors));

		$db->rollback();
	}
}