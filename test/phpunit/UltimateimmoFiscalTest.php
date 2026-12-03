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
}
