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
dol_include_once('/ultimateimmo/class/immorenter.class.php');
dol_include_once('/ultimateimmo/class/immobuilding.class.php');
dol_include_once('/ultimateimmo/class/immopayment.class.php');
dol_include_once('/ultimateimmo/class/immocompteur.class.php');
dol_include_once('/ultimateimmo/class/immoowner_fiscal_class.class.php');
dol_include_once('/ultimateimmo/class/immocost.class.php');
dol_include_once('/ultimateimmo/class/immoloan.class.php');
dol_include_once('/ultimateimmo/class/immoloan_schedule.class.php');
dol_include_once('/ultimateimmo/class/immoloan_payment.class.php');
dol_include_once('/ultimateimmo/class/immoproperty.class.php');
dol_include_once('/ultimateimmo/class/immoproperty_amort.class.php');
dol_include_once('/ultimateimmo/class/immoproperty_amort_line.class.php');
dol_include_once('/ultimateimmo/class/immosyndiccall.class.php');
dol_include_once('/ultimateimmo/class/immosyndiccall_line.class.php');
dol_include_once('/ultimateimmo/class/immocoprolot.class.php');
dol_include_once('/ultimateimmo/class/immoassociate.class.php');
dol_include_once('/ultimateimmo/class/immofiscalrepartition.class.php');
dol_include_once('/ultimateimmo/class/immosyndicclassification.class.php');
dol_include_once('/ultimateimmo/class/immoproperty_transfer.class.php');
dol_include_once('/ultimateimmo/class/immomeuble_statement.class.php');
dol_include_once('/ultimateimmo/class/immomeuble_statement_line.class.php');
dol_include_once('/ultimateimmo/class/immorent.class.php');
dol_include_once('/ultimateimmo/class/immoreceipt.class.php');
dol_include_once('/ultimateimmo/class/immoscpi.class.php');
dol_include_once('/ultimateimmo/class/immoscpi_ifu.class.php');
dol_include_once('/ultimateimmo/class/immoscpicession.class.php');
dol_include_once('/ultimateimmo/class/immovaluation.class.php');
dol_include_once('/ultimateimmo/class/immoifi.class.php');
dol_include_once('/ultimateimmo/class/immoifiengine.class.php');
dol_include_once('/ultimateimmo/class/immoindicators.class.php');
dol_include_once('/ultimateimmo/class/fiscal/immofiscalprofile.class.php');
dol_include_once('/ultimateimmo/class/fiscal/immofiscalreport.class.php');
dol_include_once('/ultimateimmo/class/fiscal/immodemofiscal.class.php');
dol_include_once('/ultimateimmo/class/fiscal/immofiscaljustification.class.php');
dol_include_once('/ultimateimmo/class/immodata.class.php');
dol_include_once('/ultimateimmo/class/immodiagnostic.class.php');
dol_include_once('/ultimateimmo/class/immodiagnosticdoc.class.php');
dol_include_once('/ultimateimmo/fiscal/export/immofiscalxlsx.class.php');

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

	/**
	 * Step 4, ImmoLoan and its stored schedule (PLAN.md): the
	 * generation writes one line per month of the annuity, the
	 * stored lines close the capital at zero, and the yearly
	 * totals of interest and insurance read the stored lines
	 * only: an edit of one stored line moves the yearly total,
	 * the schedule is never recomputed by the reports. The loan
	 * plays no country role: the case runs identically on the
	 * two jobs of the matrix, the FR (24.0.4) and the IN
	 * (20.0.4) demo dumps.
	 *
	 * @return void
	 */
	public function testLoanScheduleIsStoredAndSummedAsData()
	{
		global $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Wipe the leftovers of a previous run, the schedule
		// lines first: they point at the loans of the marker.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan_schedule"
			. " WHERE fk_loan IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan
			WHERE ref LIKE '" . $db->escape($marker) . "%')";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous schedule lines must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous runs must run: ' . $db->lasterror());

		// A borrowing of 100000 over 120 months at 3.6 percent
		// yearly, insured at 0.12 percent of the capital per year,
		// started on 2026-01-01: the monthly rate is exactly
		// 0.003, the first interest is exactly 300.00 and every
		// 2026 line carries exactly 10.00 of insurance.
		$loan = new ImmoLoan($db);
		$loan->ref = $marker . '-LOAN';
		$loan->label = $marker . ' Emprunt 100000 sur 120 mois';
		$loan->capital = 100000;
		$loan->annual_rate = 3.6;
		$loan->insurance_rate = 0.12;
		$loan->duration_months = 120;
		$loan->date_start = dol_mktime(0, 0, 0, 1, 1, 2026);
		$loan->status = 1;
		$loanid = $loan->create($user);
		$this->assertGreaterThan(0, $loanid, 'The loan create must succeed: ' . $loan->error . join(',', $loan->errors));

		$nb = $loan->generateSchedule($user);
		$this->assertSame(120, $nb, 'The schedule generation must store one line per month: ' . $loan->error . join(',', $loan->errors));
		$this->assertSame(120, $loan->countScheduleLines(), 'The stored schedule must count 120 lines');

		$lineobj = new ImmoLoan_Schedule($db);
		$lines = $lineobj->fetchAllFromLoan($loanid);
		$this->assertCount(120, $lines, 'The stored schedule lines must be fetched back');

		$sumprincipal = 0.0;
		$suminterest2026 = 0.0;
		foreach ($lines as $line) {
			$sumprincipal += (float) $line->principal;
			if (dol_print_date($line->date_payment, '%Y') == '2026') {
				$suminterest2026 += (float) $line->interest;
				$this->assertSame(10.0, (float) $line->insurance, 'Every 2026 line must carry the monthly insurance of the capital');
			}
		}
		// The stored lines are rounded to two decimals: the sum of
		// the stored principal closes the capital within the rounding
		// of one hundred and twenty lines (the exact schedule of this
		// loan lands at 99999.95).
		$this->assertEqualsWithDelta(100000.0, $sumprincipal, 1.0, 'The stored principal lines must close the borrowed capital');
		$this->assertSame(300.0, (float) $lines[0]->interest, 'The first stored interest must be the capital times the monthly rate');
		$this->assertEqualsWithDelta(0.0, (float) $lines[119]->remaining_balance, 0.05, 'The last stored line must close the balance at zero');
		$this->assertSame(120, (int) $lines[119]->period, 'The last stored line must be the last period');

		// The yearly totals read the stored lines as data.
		$this->assertEqualsWithDelta($suminterest2026, $loan->getYearlyInterestTotal(2026), 0.005, 'The yearly interest total must be the sum of the stored 2026 lines');
		$this->assertEqualsWithDelta(120.0, $loan->getYearlyInsuranceTotal(2026), 0.005, 'The yearly insurance total must sum the twelve stored 2026 lines');

		// The proof the schedule is stored, never recomputed: an
		// edit of one stored line moves the yearly total by the
		// edited amount, nothing recomputes the annuity.
		$stored = $lines[0];
		$before = (float) $stored->interest;
		$stored->interest = $before + 10.0;
		$this->assertGreaterThan(0, $stored->update($user), 'The stored schedule line update must succeed: ' . $stored->error . join(',', $stored->errors));
		$this->assertEqualsWithDelta($suminterest2026 + 10.0, $loan->getYearlyInterestTotal(2026), 0.005, 'The yearly interest total must follow the edited stored line');

		$this->assertGreaterThan(0, $loan->delete($user), 'The loan delete must succeed and remove its schedule: ' . $loan->error . join(',', $loan->errors));

		$db->rollback();
	}

	/**
	 * The amortissement register of the fiscal lot: the table of the
	 * yearly deductions is stored as line objects, generated once
	 * from the parameters of the register, then read as data by the
	 * reports. The case builds a register of 200000 acquired net of
	 * fees with a land share of 50000 and 30000 of integrated works:
	 * the amortisable base is 180000 over 30 years from 2026, the
	 * stored table holds one line per year, the first opens at
	 * 180000, deducts 6000 and closes at 174000, the last (2055)
	 * closes the base at zero. The proof the table is stored, never
	 * recomputed: an edit of one stored line moves the yearly
	 * deduction total, and the delete of the register removes the
	 * stored lines. The register plays no country role: the case
	 * runs identically on the two jobs of the matrix, the FR
	 * (24.0.4) and the IN (20.0.4) demo dumps.
	 *
	 * @return void
	 */
	public function testPropertyAmortTableIsStoredAndSummedAsData()
	{
		global $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Wipe the leftovers of a previous run, the table lines
		// first: they point at the registers of the marker.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty_amort_line"
			. " WHERE fk_property_amort IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty_amort"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%')";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous table lines must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty_amort"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous runs must run: ' . $db->lasterror());

		// A register of a property acquired 200000 net of fees, with
		// a land share of 50000 and 30000 of integrated works carried
		// by the double-count guard: the base is 180000, the linear
		// yearly share over 30 years is exactly 6000.
		$register = new ImmoPropertyAmort($db);
		$register->ref = $marker . '-AMORT';
		$register->label = $marker . ' Amortissement 180000 sur 30 ans';
		$register->price_acquisition = 200000;
		$register->land_share = 50000;
		$register->duration_years = 30;
		$register->date_start = dol_mktime(0, 0, 0, 1, 1, 2026);
		$register->integrated_amount = 30000;
		$register->double_count_guard = 1;
		$register->option_date = dol_mktime(0, 0, 0, 1, 1, 2026);
		$register->status = 1;
		$registerid = $register->create($user);
		$this->assertGreaterThan(0, $registerid, 'The register create must succeed: ' . $register->error . join(',', $register->errors));

		$this->assertSame(180000.0, $register->getAmortisableBase(), 'The amortisable base must be the price net of fees minus the land share plus the integrated works');

		$nb = $register->generateTable($user);
		$this->assertSame(30, $nb, 'The table generation must store one line per year: ' . $register->error . join(',', $register->errors));
		$this->assertSame(30, $register->countTableLines(), 'The stored table must count 30 lines');

		$lineobj = new ImmoPropertyAmortLine($db);
		$lines = $lineobj->fetchAllFromAmort($registerid);
		$this->assertCount(30, $lines, 'The stored table lines must be fetched back');

		$this->assertSame(2026, (int) $lines[0]->period_year, 'The first stored line must fall on the start year');
		$this->assertSame(180000.0, (float) $lines[0]->opening_base, 'The first stored line must open at the amortisable base');
		$this->assertSame(6000.0, (float) $lines[0]->deduction, 'The first stored line must carry the linear yearly share of the base');
		$this->assertSame(174000.0, (float) $lines[0]->closing_base, 'The first stored line must close at the base minus the yearly share');
		$this->assertSame(2055, (int) $lines[29]->period_year, 'The last stored line must be the last year of the engagement');
		$this->assertSame(0.0, (float) $lines[29]->closing_base, 'The last stored line must close the base at zero');

		// The yearly total reads the stored lines as data.
		$this->assertSame(6000.0, $register->getYearlyDeductionTotal(2027), 'The yearly deduction total must be the stored share of 2027');

		// The proof the table is stored, never recomputed: an edit
		// of one stored line moves the yearly total by the edited
		// amount, nothing recomputes the annuity.
		$stored = $lines[0];
		$stored->deduction = 6010.0;
		$this->assertGreaterThan(0, $stored->update($user), 'The stored table line update must succeed: ' . $stored->error . join(',', $stored->errors));
		$this->assertSame(6010.0, $register->getYearlyDeductionTotal(2026), 'The yearly deduction total must follow the edited stored line');

		$this->assertGreaterThan(0, $register->delete($user), 'The register delete must succeed and remove its stored table: ' . $register->error . join(',', $register->errors));
		$this->assertSame(array(), $lineobj->fetchAllFromAmort($registerid), 'The stored table must be empty after the register delete');

		$db->rollback();
	}

	/**
	 * The works classification of the fiscal lot: each cost line
	 * carries its works class (1 repair deductible, 2 improvement,
	 * 3 energy renovation), the classification is data on the line,
	 * the field the detailed works table of the declarations reads.
	 * The case stores the works mix of the SPEC: a deductible repair
	 * of 1200, an amortisable improvement of 25000, an energy
	 * renovation of 8000, and an ordinary charge of 300 that carries
	 * no works class. The readback asserts the class of every line,
	 * a reclassification moves the class of the stored line, and the
	 * ordinary charge stays without a class. The classification
	 * plays no country role: the case runs identically on the two
	 * jobs of the matrix, the FR (24.0.4) and the IN (20.0.4) demo
	 * dumps.
	 *
	 * @return void
	 */
	public function testWorksClassMixIsStoredPerCostLine()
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

		// The works mix: the deductible repair, the amortisable
		// improvement, the energy renovation, and the ordinary
		// charge of the same year without any works class.
		$mix = array(
			array('ref' => $marker . '-WORKS-REPAIR', 'label' => $marker . ' Reparation deductible', 'amount' => 1200, 'works_class' => 1),
			array('ref' => $marker . '-WORKS-IMPROVE', 'label' => $marker . ' Amelioration', 'amount' => 25000, 'works_class' => 2),
			array('ref' => $marker . '-WORKS-ENERGY', 'label' => $marker . ' Renovation energetique', 'amount' => 8000, 'works_class' => 3),
			array('ref' => $marker . '-WORKS-PLAIN', 'label' => $marker . ' Charge ordinaire', 'amount' => 300, 'works_class' => null),
		);

		$ids = array();
		foreach ($mix as $entry) {
			$cost = new ImmoCost($db);
			$cost->ref = $entry['ref'];
			$cost->label = $entry['label'];
			$cost->amount = $entry['amount'];
			if ($entry['works_class'] !== null) {
				$cost->works_class = $entry['works_class'];
			}
			$cost->date_start = $datestart;
			$cost->date_end = $dateend;
			$cost->status = 1;
			$costid = $cost->create($user);
			$this->assertGreaterThan(0, $costid, 'The works cost create must succeed: ' . $cost->error . join(',', $cost->errors));
			$ids[] = $costid;
		}

		// The readback: the works class of every stored line is the
		// one the mix gave it, and the ordinary charge carries none.
		foreach ($mix as $i => $entry) {
			$check = new ImmoCost($db);
			$this->assertGreaterThan(0, $check->fetch($ids[$i]), 'The works cost must be fetched back');
			if ($entry['works_class'] !== null) {
				$this->assertSame($entry['works_class'], (int) $check->works_class, 'The stored works class must be the class of the mix');
			} else {
				$this->assertNull($check->works_class, 'An ordinary charge must stay without a works class');
			}
		}

		// The classification is data: a reclassification of the
		// repair as an improvement moves the stored line, the way
		// the reports will read the class back.
		$reclass = new ImmoCost($db);
		$this->assertGreaterThan(0, $reclass->fetch($ids[0]), 'The repair cost must be fetched back for the reclassification');
		$reclass->works_class = 2;
		$this->assertGreaterThan(0, $reclass->update($user), 'The works cost reclassification must succeed: ' . $reclass->error . join(',', $reclass->errors));
		$check = new ImmoCost($db);
		$this->assertGreaterThan(0, $check->fetch($ids[0]), 'The reclassified cost must be fetched back');
		$this->assertSame(2, (int) $check->works_class, 'The stored works class must follow the reclassification');

		// The counts the detailed works table of the declarations
		// reads: two improvements now, one energy renovation, no
		// repair left, over the costs of the marker alone.
		$sqlc = "SELECT works_class, COUNT(*) as nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocost"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%' AND works_class IS NOT NULL GROUP BY works_class";
		$resql = $db->query($sqlc);
		$this->assertTrue((bool) $resql, 'The works class count must run: ' . $db->lasterror());
		$counts = array();
		while ($obj = $db->fetch_object($resql)) {
			$counts[(int) $obj->works_class] = (int) $obj->nb;
		}
		$this->assertSame(2, $counts[2], 'The improvement class must count the stored improvement and the reclassified repair');
		$this->assertSame(1, $counts[3], 'The energy renovation class must count its stored line');
		$this->assertArrayNotHasKey(1, $counts, 'No repair deductible line must remain after the reclassification');

		// The ordinary charge never appears in the works counts.
		$sqlp = "SELECT COUNT(*) as nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocost"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%' AND works_class IS NULL";
		$resql = $db->query($sqlp);
		$this->assertTrue((bool) $resql, 'The plain charge count must run: ' . $db->lasterror());
		$obj = $db->fetch_object($resql);
		$this->assertSame(1, (int) $obj->nb, 'The ordinary charge must be the only line without a works class');

		$db->rollback();
	}

	/**
	 * Step 7, copropriete objects (PLAN.md): the syndic call of funds
	 * stores its lines, the lots store the tantiemes per owner: the
	 * stored data the repartition engine of the fiscal lot reads
	 * (the engine itself is step 8). The case stores three marker
	 * owners and three lots of 600, 250 and 150 tantiemes, reads
	 * the lots back, stores a call of funds of three lines (TEOM
	 * 400, ascenseur 300, provision 300), asserts the line count
	 * and the stored total of 1000, edits one stored line and sees
	 * the stored total follow, deletes the call and sees its
	 * stored lines go with it. The copropriete objects play no
	 * country role: the case runs identically on the two jobs of
	 * the matrix, the FR (24.0.4) and the IN (20.0.4) demo dumps.
	 *
	 * @return void
	 */
	public function testCoproCallAndLotsAreStoredPerOwner()
	{
		global $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Wipe the leftovers of a previous run, the lines first:
		// they point at the marker calls.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall_line"
			. " WHERE fk_syndiccall IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%')";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous call lines must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous calls must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocoprolot"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous lots must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous owners must run: ' . $db->lasterror());

		// Three owners of the copropriete.
		$ownerids = array();
		foreach (array('A', 'B', 'C') as $suffix) {
			$owner = new ImmoOwner($db);
			$owner->ref = $marker . '-COPRO-OWNER-' . $suffix;
			$owner->civility_id = 3;
			$owner->firstname = 'Copropriete';
			$owner->lastname = $marker . ' Proprietaire ' . $suffix;
			$owner->email = strtolower($marker) . '-copro-owner-' . strtolower($suffix) . '@example.com';
			$owner->address = '1 rue du Test';
			$owner->zip = '75001';
			$owner->town = 'Paris';
			$owner->status = 1;
			$ownerid = $owner->create($user);
			$this->assertGreaterThan(0, $ownerid, 'The owner create must succeed: ' . $owner->error . join(',', $owner->errors));
			$ownerids[$suffix] = (int) $ownerid;
		}

		// Three lots of the copropriete, 600, 250 and 150 tantiemes:
		// the thousandths of the copropriete, the repartition key.
		$shares = array('A' => 600, 'B' => 250, 'C' => 150);
		$lotids = array();
		foreach ($shares as $suffix => $tantiemes) {
			$lot = new ImmoCoproLot($db);
			$lot->ref = $marker . '-COPRO-LOT-' . $suffix;
			$lot->label = $marker . ' Lot copropriete ' . $suffix;
			$lot->fk_owner = $ownerids[$suffix];
			$lot->tantiemes = $tantiemes;
			$lot->status = 1;
			$lotid = $lot->create($user);
			$this->assertGreaterThan(0, $lotid, 'The lot create must succeed: ' . $lot->error . join(',', $lot->errors));
			$lotids[$suffix] = (int) $lotid;
		}

		// The readback of the lots: the tantiemes and the owner of
		// every stored lot.
		foreach ($shares as $suffix => $tantiemes) {
			$check = new ImmoCoproLot($db);
			$this->assertGreaterThan(0, $check->fetch($lotids[$suffix]), 'The lot must be fetched back');
			$this->assertSame($tantiemes, (int) $check->tantiemes, 'The tantiemes of the lot must be read back after create');
			$this->assertSame($ownerids[$suffix], (int) $check->fk_owner, 'The owner of the lot must be read back after create');
		}

		$lotobj = new ImmoCoproLot($db);
		$lots = $lotobj->fetchAll('ASC', 't.ref', 0, 0, array('t.label' => $marker . '%'));
		$this->assertIsArray($lots, 'The lot fetchAll must return an array');
		$this->assertCount(3, $lots, 'The fetchAll of the marker must find the three lots');
		$sum = 0;
		foreach ($lots as $lot) {
			$sum += (int) $lot->tantiemes;
		}
		$this->assertSame(1000, $sum, 'The tantiemes of the copropriete must add up to the thousandths');

		// One call of funds of the syndic.
		$call = new ImmoSyndicCall($db);
		$call->ref = $marker . '-COPRO-CALL';
		$call->label = $marker . ' Appel de fonds';
		$call->date_call = dol_mktime(0, 0, 0, 4, 1, 2026);
		$call->status = 1;
		$callid = $call->create($user);
		$this->assertGreaterThan(0, $callid, 'The call of funds create must succeed: ' . $call->error . join(',', $call->errors));

		// The three lines of the call: the TEOM, the ascenseur, the
		// provision on charges, 1000 together.
		$lineamounts = array('TEOM' => 400.0, 'Ascenseur' => 300.0, 'Provision charges' => 300.0);
		$n = 0;
		foreach ($lineamounts as $linelabel => $amount) {
			$n++;
			$line = new ImmoSyndicCall_Line($db);
			$line->ref = $call->ref . '-' . $n;
			$line->label = $marker . ' ' . $linelabel;
			$line->fk_syndiccall = (int) $callid;
			$line->amount = $amount;
			$line->status = 1;
			$lineid = $line->create($user);
			$this->assertGreaterThan(0, $lineid, 'The call line create must succeed: ' . $line->error . join(',', $line->errors));
		}

		$this->assertSame(3, $call->countLines(), 'The call of funds must count its three stored lines');
		$this->assertSame(1000.0, $call->getLinesTotal(), 'The stored total of the call must be the sum of the three lines');

		$lineobj = new ImmoSyndicCall_Line($db);
		$storedlines = $lineobj->fetchAllFromCall($callid);
		$this->assertCount(3, $storedlines, 'The stored lines of the call must be fetched back');
		$this->assertSame(400.0, (float) $storedlines[0]->amount, 'The TEOM line must be read back first');
		$this->assertSame(300.0, (float) $storedlines[1]->amount, 'The ascenseur line must be read back second');
		$this->assertSame(300.0, (float) $storedlines[2]->amount, 'The provision line must be read back third');
		$this->assertSame($marker . ' TEOM', $storedlines[0]->label, 'The label of the stored line must be read back');

		// The proof the lines are stored data: an edit of one line
		// moves the stored total, nothing recomputes it.
		$storedlines[1]->amount = 350.0;
		$this->assertGreaterThan(0, $storedlines[1]->update($user), 'The stored line update must succeed: ' . $storedlines[1]->error . join(',', $storedlines[1]->errors));
		$this->assertSame(1050.0, $call->getLinesTotal(), 'The stored total must follow the edited line');

		// The delete of the call takes its stored lines with it.
		$this->assertGreaterThan(0, $call->delete($user), 'The call delete must succeed and take its stored lines: ' . $call->error . join(',', $call->errors));
		$this->assertSame(array(), $lineobj->fetchAllFromCall($callid), 'The stored lines must be gone with the call');
		$this->assertSame(0, $call->countLines(), 'The deleted call must count no stored line');

		$db->rollback();
	}

	/**
	 * The repartition engine splits a syndic call of funds over the
	 * owners from the tantiemes (SPECIFICATION.md, Fiscalite,
	 * step 8): the exact shares of the copropriete fixture (600,
	 * 250 and 150 tantiemes of a call of 1000), then the cent-level
	 * case where the largest remainder rule gives the cent the
	 * floor dropped to the first weight in order: the sum of the
	 * shares is always exactly the total. The engine is pure
	 * computation, the case runs identically on both jobs of the
	 * matrix (the FR 24.0.4 and the IN 20.0.4 demo dumps).
	 *
	 * @return void
	 */
	public function testSyndicCallSplitByTantiemes()
	{
		$split = ImmoFiscalRepartition::splitByTantiemes(1000.0, array('a' => 600, 'b' => 250, 'c' => 150));
		$this->assertSame(600.0, $split['a'], 'The lot of 600 tantiemes carries 600 of the call of 1000');
		$this->assertSame(250.0, $split['b'], 'The lot of 250 tantiemes carries 250 of the call of 1000');
		$this->assertSame(150.0, $split['c'], 'The lot of 150 tantiemes carries 150 of the call of 1000');
		$this->assertSame(1000.0, array_sum($split), 'The shares sum back to the total of the call');

		$split = ImmoFiscalRepartition::splitByTantiemes(100.0, array('x' => 1, 'y' => 1, 'z' => 1));
		$this->assertSame(33.34, $split['x'], 'The largest remainder rule gives the dropped cent to the first weight');
		$this->assertSame(33.33, $split['y'], 'The other weights keep the floored share');
		$this->assertSame(33.33, $split['z'], 'The other weights keep the floored share');
		$this->assertSame(100.0, array_sum($split), 'The cent-level split still sums to the total');

		try {
			ImmoFiscalRepartition::splitByTantiemes(100.0, array());
			$this->fail('An empty set of tantiemes must be refused');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('at least one positive tantieme', $e->getMessage());
		}
		try {
			ImmoFiscalRepartition::splitByTantiemes(-1.0, array('a' => 600));
			$this->fail('A negative total must be refused');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('must not be negative', $e->getMessage());
		}
	}

	/**
	 * The repartition engine splits the taxe fonciere avis over a
	 * year with a mid-year tenant change (SPECIFICATION.md,
	 * Fiscalite, step 8): the avis carries the taxe fonciere
	 * (1000), the TEOM (400) and the frais de gestion (50); the
	 * residential tenant of the first half (a lease started the
	 * year before, left on the 30th of June) and the residential
	 * tenant of the second half (arrived the 1st of July, still in
	 * place) each recover their prorata of the TEOM only, the taxe
	 * fonciere and the frais de gestion stay at the bailleur. The
	 * engine is pure computation, the case runs identically on
	 * both jobs of the matrix (the FR 24.0.4 and the IN 20.0.4
	 * demo dumps).
	 *
	 * @return void
	 */
	public function testTaxeFonciereSplitMidYearTenantChange()
	{
		$this->assertSame(ImmoFiscalRepartition::CATEG_TEOM, ImmoFiscalRepartition::refToCategory('COSTTYPE004'), 'The TEOM cost type ref maps onto the TEOM category');
		$this->assertSame(ImmoFiscalRepartition::CATEG_FONCIERE, ImmoFiscalRepartition::refToCategory('COSTTYPE011'), 'The taxe fonciere cost type ref maps onto the fonciere category');
		$this->assertSame(ImmoFiscalRepartition::CATEG_GESTION, ImmoFiscalRepartition::refToCategory('COSTTYPE006'), 'The admin fees cost type ref maps onto the gestion category');
		$this->assertNull(ImmoFiscalRepartition::refToCategory('COSTTYPE001'), 'A maintenance cost type plays no role in the avis split');

		$avis = array(
			0 => array('category' => ImmoFiscalRepartition::CATEG_FONCIERE, 'amount' => 1000.0),
			1 => array('category' => ImmoFiscalRepartition::CATEG_TEOM, 'amount' => 400.0),
			2 => array('category' => ImmoFiscalRepartition::CATEG_GESTION, 'amount' => 50.0),
		);

		$first = ImmoFiscalRepartition::recoverableFromTenant($avis, array(
			'start' => '2025-09-01',
			'end' => '2026-06-30',
			'commercial' => false,
			'clause' => false,
		), 2026);
		$this->assertSame(181, $first['days'], 'The first tenancy counts its 181 days inside 2026');
		$this->assertSame(0.0, $first['lines'][0], 'The taxe fonciere never reaches a residential tenant');
		$this->assertSame(198.36, $first['lines'][1], 'The TEOM of the first tenancy is prorated on 181 of the 365 days');
		$this->assertSame(0.0, $first['lines'][2], 'The frais de gestion of the avis are never recoverable');
		$this->assertSame(198.36, $first['recoverable'], 'The first tenant recovers only its prorata of the TEOM');

		$second = ImmoFiscalRepartition::recoverableFromTenant($avis, array(
			'start' => '2026-07-01',
			'end' => null,
			'commercial' => false,
			'clause' => false,
		), 2026);
		$this->assertSame(184, $second['days'], 'The second tenancy counts its 184 days inside 2026');
		$this->assertSame(201.64, $second['lines'][1], 'The TEOM of the second tenancy is prorated on 184 of the 365 days');
		$this->assertSame(201.64, $second['recoverable'], 'The second tenant recovers only its prorata of the TEOM');

		$this->assertSame(400.0, $first['recoverable'] + $second['recoverable'], 'The two tenancies recover the TEOM of the avis between them, the rest stays at the bailleur');
	}

	/**
	 * The repartition engine reaches a commercial tenant only
	 * through the convention clause of the bail (SPECIFICATION.md,
	 * Fiscalite, step 8): the same avis, a commercial tenant in
	 * place the whole year with the clause recovers the taxe
	 * fonciere (1000) and not the TEOM, without the clause the same
	 * tenant recovers nothing, and a clause tenant arrived the 1st
	 * of April recovers the prorata of the taxe fonciere. The engine
	 * is pure computation, the case runs identically on both jobs
	 * of the matrix (the FR 24.0.4 and the IN 20.0.4 demo dumps).
	 *
	 * @return void
	 */
	public function testTaxeFonciereCommercialClauseFixture()
	{
		$avis = array(
			0 => array('category' => ImmoFiscalRepartition::CATEG_FONCIERE, 'amount' => 1000.0),
			1 => array('category' => ImmoFiscalRepartition::CATEG_TEOM, 'amount' => 400.0),
			2 => array('category' => ImmoFiscalRepartition::CATEG_GESTION, 'amount' => 50.0),
		);

		$with = ImmoFiscalRepartition::recoverableFromTenant($avis, array(
			'start' => '2026-01-01',
			'end' => null,
			'commercial' => true,
			'clause' => true,
		), 2026);
		$this->assertSame(365, $with['days'], 'The full-year tenancy counts the 365 days of 2026');
		$this->assertSame(1000.0, $with['lines'][0], 'The convention clause takes the whole taxe fonciere to the commercial tenant');
		$this->assertSame(0.0, $with['lines'][1], 'The TEOM is a residential charge, it never reaches the commercial tenant');
		$this->assertSame(0.0, $with['lines'][2], 'The frais de gestion of the avis are never recoverable');
		$this->assertSame(1000.0, $with['recoverable'], 'The clause tenant recovers the taxe fonciere only');

		$without = ImmoFiscalRepartition::recoverableFromTenant($avis, array(
			'start' => '2026-01-01',
			'end' => null,
			'commercial' => true,
			'clause' => false,
		), 2026);
		$this->assertSame(0.0, $without['recoverable'], 'Without the clause the commercial tenant recovers nothing of the avis');

		$arrived = ImmoFiscalRepartition::recoverableFromTenant($avis, array(
			'start' => '2026-04-01',
			'end' => null,
			'commercial' => true,
			'clause' => true,
		), 2026);
		$this->assertSame(275, $arrived['days'], 'The tenancy arrived the 1st of April counts its 275 days inside 2026');
		$this->assertSame(753.42, $arrived['lines'][0], 'The clause takes the prorata of the taxe fonciere to the tenant');
		$this->assertSame(753.42, $arrived['recoverable'], 'The recoverable of the clause tenancy is its prorata of the taxe fonciere');
	}

	/**
	 * The syndic classification of the fiscal lot (SPECIFICATION.md,
	 * Fiscalite, step 9): the deterministic engine proposes the
	 * default definitive classification from the designation, the
	 * classification carried by the syndic invoice stays next to it,
	 * and the error report lists the lines that need a human decision
	 * together with the reconciliation against the invoiced total.
	 * The stored lines carry their two classifications and their
	 * human validation, the validated filter of the fetch reads the
	 * validated lines only. The pure part runs identically on both
	 * jobs of the matrix, the stored part follows the copro fixture.
	 *
	 * @return void
	 */
	public function testSyndicClassificationValidatedAndErrorReport()
	{
		global $db;

		// The pure engine first: the default classification of the
		// designations, the side the syndic text carries.
		$this->assertSame(ImmoSyndicClassification::CLASS_LOCATAIRE, ImmoSyndicClassification::proposeDefaultClass('TEOM ordures menageres'), 'The TEOM designation defaults to the locataire side');
		$this->assertSame(ImmoSyndicClassification::CLASS_BAILLEUR, ImmoSyndicClassification::proposeDefaultClass('Travaux ravalement facade'), 'The works designation defaults to the bailleur side');
		$this->assertSame(ImmoSyndicClassification::CLASS_BAILLEUR, ImmoSyndicClassification::proposeDefaultClass('Quote-part divers'), 'An unknown designation safely defaults to the bailleur side');
		$this->assertSame(ImmoSyndicClassification::CLASS_LOCATAIRE, ImmoSyndicClassification::syndicClassSide('Charge locative recuperable'), 'The syndic text of the locataire side reads back');
		$this->assertSame(ImmoSyndicClassification::CLASS_BAILLEUR, ImmoSyndicClassification::syndicClassSide('Non recuperable proprietaire'), 'The syndic text of the bailleur side reads back');
		$this->assertSame(null, ImmoSyndicClassification::syndicClassSide(''), 'An empty syndic text carries no side');

		// The error report of a dirty call: the conflict between the
		// syndic classification and the designation, the duplicate
		// designation and amount, the unknown definitive
		// classification, and the reconciliation against the
		// invoiced total.
		$dirty = ImmoSyndicClassification::errors(array(
			array('label' => 'TEOM', 'amount' => 400.0, 'syndic_class' => 'charge bailleur', 'module_class' => 'locataire'),
			array('label' => 'TEOM', 'amount' => 400.0),
			array('label' => 'Ascenseur', 'amount' => 300.0, 'module_class' => 'inconnu')
		), 800.0);
		$this->assertNotEmpty($dirty, 'The dirty call must report its errors');
		$joined = join(' | ', $dirty);
		$this->assertStringContainsString('conflicts with the designation', $joined, 'The conflict between the syndic classification and the designation is reported');
		$this->assertStringContainsString('duplicate designation and amount', $joined, 'The duplicate designation and amount is reported');
		$this->assertStringContainsString('unknown definitive classification', $joined, 'The unknown definitive classification is reported');
		$this->assertStringContainsString('differs from the invoiced total', $joined, 'The reconciliation of the stored total against the invoiced total is reported');

		// A clean call reports no error.
		$clean = ImmoSyndicClassification::errors(array(
			array('label' => 'TEOM', 'amount' => 400.0, 'syndic_class' => 'charge locative', 'module_class' => 'locataire', 'validated' => 1),
			array('label' => 'Travaux ravalement', 'amount' => 600.0, 'syndic_class' => 'non recuperable', 'module_class' => 'bailleur', 'validated' => 1)
		), 1000.0);
		$this->assertSame(array(), $clean, 'A clean call with both classifications in agreement reports no error');

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Wipe the leftovers of a previous run, the lines first:
		// they point at the marker calls.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall_line"
			. " WHERE fk_syndiccall IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%')";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous call lines must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous calls must run: ' . $db->lasterror());

		// One call of funds carrying the total invoiced by the
		// syndic, the value the reconciliation compares against.
		$call = new ImmoSyndicCall($db);
		$call->ref = $marker . '-SYNDIC-CLASS-CALL';
		$call->label = $marker . ' Appel classement syndic';
		$call->date_call = dol_mktime(0, 0, 0, 4, 1, 2026);
		$call->amount_invoiced = 1000.0;
		$call->status = 1;
		$callid = $call->create($user);
		$this->assertGreaterThan(0, $callid, 'The call of funds create must succeed: ' . $call->error . join(',', $call->errors));

		// Three classified lines: the TEOM carries the locataire
		// side of both classifications and the human validation, the
		// works carry the bailleur side without the validation yet,
		// the ascenseur provision keeps the module default.
		$fixtures = array(
			array('ref' => '-TEOM', 'label' => ' TEOM', 'amount' => 400.0, 'syndic_class' => 'Charge locative', 'module_class' => 'locataire', 'validated' => 1),
			array('ref' => '-TRAVAUX', 'label' => ' Travaux ravalement', 'amount' => 300.0, 'syndic_class' => 'Non recuperable', 'module_class' => 'bailleur', 'validated' => 0),
			array('ref' => '-ASCENSEUR', 'label' => ' Provision ascenseur', 'amount' => 300.0, 'syndic_class' => '', 'module_class' => '', 'validated' => 0)
		);
		foreach ($fixtures as $fixture) {
			$line = new ImmoSyndicCall_Line($db);
			$line->ref = $call->ref . $fixture['ref'];
			$line->label = $marker . $fixture['label'];
			$line->fk_syndiccall = (int) $callid;
			$line->amount = $fixture['amount'];
			$line->syndic_class = $fixture['syndic_class'];
			$line->module_class = $fixture['module_class'];
			$line->validated = $fixture['validated'];
			$line->status = 1;
			$lineid = $line->create($user);
			$this->assertGreaterThan(0, $lineid, 'The classified line create must succeed: ' . $line->error . join(',', $line->errors));
		}

		// The classifications of the stored lines read back.
		$lineobj = new ImmoSyndicCall_Line($db);
		$storedlines = $lineobj->fetchAllFromCall($callid);
		$this->assertCount(3, $storedlines, 'The classified lines of the call must be fetched back');
		$this->assertSame('Charge locative', (string) $storedlines[0]->syndic_class, 'The syndic classification of the TEOM line must be read back');
		$this->assertSame('locataire', (string) $storedlines[0]->module_class, 'The definitive classification of the TEOM line must be read back');
		$this->assertSame(1, (int) $storedlines[0]->validated, 'The human validation of the TEOM line must be read back');
		$this->assertSame(1000.0, $call->getLinesTotal(), 'The stored total of the call must be the sum of the three classified lines');

		// The validated filter reads the validated lines only, then
		// the validation of the works line makes it two.
		$this->assertCount(1, $lineobj->fetchAllFromCall($callid, true), 'Only the TEOM line is validated yet');
		$storedlines[1]->validated = 1;
		$this->assertGreaterThan(0, $storedlines[1]->update($user), 'The works line update must succeed: ' . $storedlines[1]->error . join(',', $storedlines[1]->errors));
		$this->assertCount(2, $lineobj->fetchAllFromCall($callid, true), 'The TEOM line and the works line are validated after the update');

		// The error report of the stored call, the way the report
		// page feeds the engine: a clean call, the reconciliation
		// holds against the invoiced total.
		$engineLines = array();
		foreach ($lineobj->fetchAllFromCall($callid) as $storedline) {
			$engineLines[] = array(
				'label' => (string) $storedline->label,
				'amount' => (float) $storedline->amount,
				'syndic_class' => (string) $storedline->syndic_class,
				'module_class' => (string) $storedline->module_class,
				'validated' => !empty($storedline->validated)
			);
		}
		$this->assertSame(array(), ImmoSyndicClassification::errors($engineLines, 1000.0), 'The stored call is clean and reconciles with the invoiced total');

		// The delete of the call takes its stored lines with it.
		$this->assertGreaterThan(0, $call->delete($user), 'The call delete must succeed and take its stored lines: ' . $call->error . join(',', $call->errors));
		$this->assertSame(array(), $lineobj->fetchAllFromCall($callid), 'The stored classified lines must be gone with the call');

		$db->rollback();
	}
	/**
	 * The property transfer of the fiscal lot (SPECIFICATION.md,
	 * Fiscalite, step 10): the settlement date and the parties of
	 * a sale are stored, the pure engine splitAtTransfer splits
	 * the charges of the civil year between the seller (up to the
	 * day before the deed) and the buyer (from the deed date), and
	 * every line sums back to its amount exactly. The DB part round
	 * trips a mid year transfer of the marker fixtures. The engine
	 * is pure computation, the case runs identically on both jobs
	 * of the matrix (the FR 24.0.4 and the IN 20.0.4 demo dumps).
	 *
	 * @return void
	 */
	public function testPropertyTransferSplitsTheYearCharges()
	{
		global $db;

		// The pure engine first: a deed settled on the 1st of July
		// of 2026 leaves the seller the 181 first days of the year
		// and the buyer the 184 last ones.
		$lines = array(
			0 => array('ref' => 'TF2026', 'label' => 'Taxe fonciere 2026', 'amount' => 1000.0),
			1 => array('ref' => 'TEOM2026', 'label' => 'TEOM 2026', 'amount' => 200.0)
		);
		$split = ImmoFiscalRepartition::splitAtTransfer($lines, '2026-07-01', 2026);
		$this->assertSame(181, $split['seller_days'], 'The seller holds up to the 30th of June, 181 days');
		$this->assertSame(184, $split['buyer_days'], 'The buyer holds from the 1st of July, 184 days');
		$this->assertSame(495.89, $split['lines'][0]['seller'], 'The 1000 taxe fonciere gives the seller its 181 day share');
		$this->assertSame(504.11, $split['lines'][0]['buyer'], 'The buyer takes the exact complement of the seller share');
		$this->assertSame(99.18, $split['lines'][1]['seller'], 'The 200 TEOM gives the seller its 181 day share');
		$this->assertSame(100.82, $split['lines'][1]['buyer'], 'The buyer takes the exact complement of the seller share');
		$this->assertSame(595.07, $split['seller'], 'The seller total sums the per line shares');
		$this->assertSame(604.93, $split['buyer'], 'The buyer total sums the per line shares');
		$this->assertSame(1200.0, $split['seller'] + $split['buyer'], 'The two shares sum back to the total of the year charges');

		// A deed on the 1st of January gives the seller nothing.
		$split = ImmoFiscalRepartition::splitAtTransfer($lines, '2026-01-01', 2026);
		$this->assertSame(0, $split['seller_days'], 'A deed on the 1st of January leaves the seller no day');
		$this->assertSame(0.0, $split['lines'][0]['seller'], 'The seller share of a 1st of January deed is zero');
		$this->assertSame(1000.0, $split['lines'][0]['buyer'], 'The buyer carries the whole charge of the year');

		// A deed on the 31st of December leaves the buyer the
		// single last day.
		$split = ImmoFiscalRepartition::splitAtTransfer($lines, '2026-12-31', 2026);
		$this->assertSame(1, $split['buyer_days'], 'A deed on the 31st of December leaves the buyer one day');

		// A settlement date outside the year is refused.
		try {
			ImmoFiscalRepartition::splitAtTransfer($lines, '2025-12-31', 2026);
			$this->fail('A settlement date outside the year must be refused');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('outside the year', $e->getMessage());
		}

		// A negative amount is refused.
		try {
			ImmoFiscalRepartition::splitAtTransfer(array(0 => array('ref' => 'NEG', 'label' => 'Negative', 'amount' => -1.0)), '2026-07-01', 2026);
			$this->fail('A negative amount must be refused');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('must not be negative', $e->getMessage());
		}

		// The DB part: the transfer event of the marker fixtures.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Wipe the leftovers of a previous run, the transfers
		// first, then the parties of their deeds.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty_transfer"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous transfers must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner"
			. " WHERE ref LIKE '" . $db->escape($marker) . "-TRANSFER-%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous transfer parties must run: ' . $db->lasterror());

		// The two parties of the sale.
		$ownerids = array();
		foreach (array('seller', 'buyer') as $party) {
			$owner = new ImmoOwner($db);
			$owner->ref = $marker . '-TRANSFER-' . strtoupper($party);
			$owner->civility_id = 3;
			$owner->firstname = 'Transfer';
			$owner->lastname = $marker . ' Party ' . $party;
			$owner->email = strtolower($marker) . '-transfer-' . $party . '@example.com';
			$owner->address = '1 rue du Test';
			$owner->zip = '75001';
			$owner->town = 'Paris';
			$owner->status = 1;
			$ownerid = $owner->create($user);
			$this->assertGreaterThan(0, $ownerid, 'The owner create must succeed: ' . $owner->error . join(',', $owner->errors));
			$ownerids[$party] = (int) $ownerid;
		}

		// A transfer settled in the middle of the year.
		$transfer = new ImmoPropertyTransfer($db);
		$transfer->ref = $marker . '-TRANSFER';
		$transfer->label = $marker . ' Cession immeuble';
		$transfer->fk_property = 0;
		$transfer->fk_owner_seller = $ownerids['seller'];
		$transfer->fk_owner_buyer = $ownerids['buyer'];
		$transfer->date_transfer = dol_mktime(0, 0, 0, 7, 1, 2026);
		$transfer->price = 250000.0;
		$transfer->status = 1;
		$transferid = $transfer->create($user);
		$this->assertGreaterThan(0, $transferid, 'The transfer create must succeed: ' . $transfer->error . join(',', $transfer->errors));

		// The readback of the transfer: the ref, the parties, the
		// settlement date and the price of the deed.
		$check = new ImmoPropertyTransfer($db);
		$this->assertGreaterThan(0, $check->fetch((int) $transferid), 'The transfer must be fetched back');
		$this->assertSame($marker . '-TRANSFER', $check->ref, 'The ref of the transfer must be read back');
		$this->assertSame($ownerids['seller'], (int) $check->fk_owner_seller, 'The selling party must be read back after create');
		$this->assertSame($ownerids['buyer'], (int) $check->fk_owner_buyer, 'The buying party must be read back after create');
		$this->assertSame(dol_print_date(dol_mktime(0, 0, 0, 7, 1, 2026), 'dayinput', 'tzserver'), dol_print_date($check->date_transfer, 'dayinput', 'tzserver'), 'The settlement date must be read back after create');
		$this->assertSame(250000.0, (float) $check->price, 'The sale price must be read back after create');

		// A transfer without a property carries no year cost line.
		$this->assertSame(array(), $check->getYearCostLines(2026), 'A transfer without property carries no year cost line');

		// The price update of the deed: the stored data moves,
		// nothing recomputes it.
		$check->price = 260000.0;
		$this->assertGreaterThan(0, $check->update($user), 'The transfer update must succeed: ' . $check->error . join(',', $check->errors));
		$check2 = new ImmoPropertyTransfer($db);
		$this->assertGreaterThan(0, $check2->fetch((int) $transferid), 'The updated transfer must be fetched back');
		$this->assertSame(260000.0, (float) $check2->price, 'The updated sale price must be read back');

		// The fetchAll of the marker transfers.
		$listobj = new ImmoPropertyTransfer($db);
		$records = $listobj->fetchAll('ASC', 't.ref', 0, 0, array('t.label' => $marker . '%'));
		$this->assertIsArray($records, 'The transfer fetchAll must return an array');
		$this->assertCount(1, $records, 'The fetchAll of the marker must find the one transfer');

		// The delete of the transfer.
		$this->assertGreaterThan(0, $check2->delete($user), 'The transfer delete must succeed: ' . $check2->error . join(',', $check2->errors));

		$db->rollback();
	}

	public function testMeublePlatformStatementCarriesTheTaxeSejour()
	{
		global $db;

		// The DB part: the platform statement of the marker
		// fixtures, a meuble de tourisme lease, its annual
		// statement, the real lines of the platform and the
		// receipt the module records for the same year.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Wipe the leftovers of a previous run, the statement
		// lines first, then their statements, then the receipts
		// and the lease of the marker fixtures.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immomeuble_statement_line"
			. " WHERE fk_statement IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immomeuble_statement"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%')";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous statement lines must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immomeuble_statement"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous statements must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoreceipt"
			. " WHERE ref LIKE '" . $db->escape($marker) . "-%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous receipts must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immorent"
			. " WHERE note_private LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous leases must run: ' . $db->lasterror());

		// The lease of the meuble de tourisme the platform
		// statements and the receipts hang on.
		$rent = new ImmoRent($db);
		// The rent table carries no label column, the marker of
		// the fixture travels through its private note instead.
		$rent->note_private = $marker . ' Meuble de tourisme';
		$rent->status = 1;
		$rentid = $rent->create($user);
		$this->assertGreaterThan(0, $rentid, 'The rent create must succeed: ' . $rent->error . join(',', $rent->errors));
		$rentid = (int) $rentid;

		// A receipt the module records for the lease, inside the
		// year of the statement: the second side of the annual
		// reconciliation.
		$receipt = new ImmoReceipt($db);
		$receipt->ref = $marker . '-RECEIPT';
		$receipt->label = $marker . ' Quittance juin';
		$receipt->fk_rent = $rentid;
		// The civil year of a receipt is its echeance date, the
		// date the receipt create of the module writes.
		$receipt->date_echeance = dol_mktime(12, 0, 0, 6, 15, 2026);
		$receipt->rentamount = 1000.0;
		$receipt->chargesamount = 0.0;
		$receipt->paye = 1;
		$receiptid = $receipt->create($user);
		$this->assertGreaterThan(0, $receiptid, 'The receipt create must succeed: ' . $receipt->error . join(',', $receipt->errors));
		$this->assertSame(1000.0, (float) $receipt->total_amount, 'The receipt create computes its total from the rent and the charges');

		// The annual statement the platform declares for the
		// lease: the amounts collected, the commissions kept by
		// the platform and the taxe de sejour it collects for the
		// communes at the real rate.
		$statement = new ImmoMeubleStatement($db);
		$statement->ref = $marker . '-STATEMENT';
		$statement->label = $marker . ' Releve plateforme';
		$statement->fk_rent = $rentid;
		$statement->platform = 'Airbnb';
		$statement->statement_year = 2026;
		$statement->date_statement = dol_mktime(12, 0, 0, 7, 1, 2026);
		$statement->amount_collected = 1000.0;
		$statement->amount_commission = 150.0;
		$statement->amount_taxe_sejour = 80.0;
		$statement->status = 1;
		$statementid = $statement->create($user);
		$this->assertGreaterThan(0, $statementid, 'The statement create must succeed: ' . $statement->error . join(',', $statement->errors));
		$statementid = (int) $statementid;

		// Two real lines of the statement, June and July: the
		// amounts, the commissions and the taxe de sejour travel
		// at their real rate, the way the platform reports them.
		$line1 = new ImmoMeubleStatement_Line($db);
		$line1->label = $marker . ' Ligne juin';
		$line1->fk_statement = $statementid;
		$line1->date_line = dol_mktime(12, 0, 0, 6, 15, 2026);
		$line1->amount = 600.0;
		$line1->commission = 90.0;
		$line1->taxe_sejour = 48.0;
		$line1id = $line1->create($user);
		$this->assertGreaterThan(0, $line1id, 'The first statement line create must succeed: ' . $line1->error . join(',', $line1->errors));
		$line2 = new ImmoMeubleStatement_Line($db);
		$line2->label = $marker . ' Ligne juillet';
		$line2->fk_statement = $statementid;
		$line2->date_line = dol_mktime(12, 0, 0, 7, 1, 2026);
		$line2->amount = 400.0;
		$line2->commission = 60.0;
		$line2->taxe_sejour = 32.0;
		$line2id = $line2->create($user);
		$this->assertGreaterThan(0, $line2id, 'The second statement line create must succeed: ' . $line2->error . join(',', $line2->errors));

		// The stored lines sum column by column, and an unknown
		// column sums nothing.
		$this->assertSame(2, $statement->countLines(), 'The statement counts its two stored lines');
		$this->assertSame(1000.0, $statement->getLinesTotal('amount'), 'The stored lines sum the collected amounts');
		$this->assertSame(150.0, $statement->getLinesTotal('commission'), 'The stored lines sum the platform commissions');
		$this->assertSame(80.0, $statement->getLinesTotal('taxe_sejour'), 'The stored lines sum the taxe de sejour');
		$this->assertSame(0.0, $statement->getLinesTotal('bogus'), 'An unknown column sums nothing');

		// The reconciliation: the declared totals of the header
		// against the stored line sums, column by column.
		$reco = $statement->getReconciliation();
		$this->assertSame(2, $reco['nb_lines'], 'The reconciliation counts the stored lines');
		$this->assertSame(1000.0, $reco['collected'], 'The reconciliation sums the stored collected amounts');
		$this->assertSame(1000.0, $reco['declared_collected'], 'The reconciliation reads the declared collected total');
		$this->assertSame(150.0, $reco['declared_commission'], 'The reconciliation reads the declared commission total');
		$this->assertSame(80.0, $reco['declared_taxe_sejour'], 'The reconciliation reads the declared taxe de sejour total');
		$this->assertSame(0.0, $reco['diff_collected'], 'The collected reconciliation closes on the marker statement');
		$this->assertSame(0.0, $reco['diff_commission'], 'The commission reconciliation closes on the marker statement');
		$this->assertSame(0.0, $reco['diff_taxe_sejour'], 'The taxe de sejour reconciliation closes on the marker statement');
		$this->assertSame(1000.0, $statement->getYearReceiptsTotal(), 'The receipts of the year of the lease sum to the recorded receipt');
		$bare = new ImmoMeubleStatement($db);
		$this->assertSame(0.0, $bare->getYearReceiptsTotal(), 'A statement without lease or year reads no receipt');

		// The stored lines are data: an edit of a line moves the
		// sums, nothing recomputes them.
		$editline = new ImmoMeubleStatement_Line($db);
		$this->assertGreaterThan(0, $editline->fetch((int) $line2id), 'The second statement line must be fetched back');
		$editline->amount = 450.0;
		$this->assertGreaterThan(0, $editline->update($user), 'The statement line update must succeed: ' . $editline->error . join(',', $editline->errors));
		$this->assertSame(1050.0, $statement->getLinesTotal('amount'), 'The edit of a stored line moves the sum of its column');

		// The lines read back ordered by date, June before July.
		$lines = $editline->fetchAllFromStatement($statementid);
		$this->assertCount(2, $lines, 'The fetchAllFromStatement returns the two stored lines');
		$this->assertSame($marker . ' Ligne juin', $lines[0]->label, 'The fetchAllFromStatement orders the lines by date, June first');
		$this->assertSame($marker . ' Ligne juillet', $lines[1]->label, 'The fetchAllFromStatement orders the lines by date, July after June');

		// The delete of the statement takes its lines with it.
		$this->assertGreaterThan(0, $statement->delete($user), 'The statement delete must succeed: ' . $statement->error . join(',', $statement->errors));
		$this->assertSame(array(), $editline->fetchAllFromStatement($statementid), 'The delete of the statement empties its lines');

		$db->rollback();
	}

	/**
	 * The SCPI parts register of the fiscal lot (SPECIFICATION.md,
	 * Fiscalite, step 12): the register line of a holding stores the
	 * SCPI, the societe de gestion, the quantity, the purchase price
	 * and date and the mode of detention; the yearly IFU import and
	 * the cession record what the societe de gestion declares, the
	 * module never recomputes a quote-part nor a gain. The DB part
	 * round trips the marker fixtures of both line families and the
	 * delete cascade of the register line.
	 *
	 * @return void
	 */
	public function testScpiRegisterIfuAndCessionsAreRecordedAsData()
	{
		global $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Wipe the leftovers of a previous run, the lines first:
		// they point at the marker register lines.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoscpi_ifu"
			. " WHERE fk_scpi IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoscpi"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%')";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous IFU imports must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoscpi_cession"
			. " WHERE fk_scpi IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoscpi"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%')";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous cessions must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoscpi"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous register lines must run: ' . $db->lasterror());

		// One holding of parts: the SCPI, its societe de gestion,
		// the quantity, the purchase price and date, the mode of
		// detention.
		$register = new ImmoScpi($db);
		$register->ref = $marker . '-SCPI-REGISTER';
		$register->label = $marker . ' SCPI parts register';
		$register->societe = $marker . ' Societe de gestion';
		$register->quantity = 120.0;
		$register->purchase_price = 24000.0;
		$register->date_purchase = dol_mktime(0, 0, 0, 3, 10, 2024);
		$register->detention_mode = 'pleine';
		$register->status = 1;
		$registerid = $register->create($user);
		$this->assertGreaterThan(0, $registerid, 'The register line create must succeed: ' . $register->error . join(',', $register->errors));

		// The register line reads back with its stored fields.
		$stored = new ImmoScpi($db);
		$this->assertGreaterThan(0, $stored->fetch($registerid), 'The register line fetch must succeed');
		$this->assertSame(120.0, (float) $stored->quantity, 'The quantity of the register line must be read back');
		$this->assertSame(24000.0, (float) $stored->purchase_price, 'The purchase price of the register line must be read back');
		$this->assertSame('pleine', (string) $stored->detention_mode, 'The mode of detention of the register line must be read back');

		// The yearly IFU of 2025: the quote-parts the societe de
		// gestion declares, recorded as declared.
		$ifu = new ImmoScpiIfu($db);
		$ifu->ref = $register->ref . '-IFU-2025';
		$ifu->label = $marker . ' IFU 2025';
		$ifu->fk_scpi = (int) $registerid;
		$ifu->ifu_year = 2025;
		$ifu->foncier_amount = 1234.5;
		$ifu->financial_amount = 78.25;
		$ifu->deductible_interest = 100.0;
		$ifu->deficit_amount = 0.0;
		$ifu->status = 1;
		$ifuid = $ifu->create($user);
		$this->assertGreaterThan(0, $ifuid, 'The IFU create must succeed: ' . $ifu->error . join(',', $ifu->errors));

		// The cession of parts: the frames the societe de gestion
		// declares, the gain recorded as declared, never recomputed.
		$cession = new ImmoScpiCession($db);
		$cession->ref = $register->ref . '-CES-1';
		$cession->label = $marker . ' Cession 2026';
		$cession->fk_scpi = (int) $registerid;
		$cession->cession_date = dol_mktime(0, 0, 0, 6, 15, 2026);
		$cession->quantity = 20.0;
		$cession->sale_price = 4200.0;
		$cession->fees = 210.0;
		$cession->declared_gain = 350.0;
		$cession->status = 1;
		$cessionid = $cession->create($user);
		$this->assertGreaterThan(0, $cessionid, 'The cession create must succeed: ' . $cession->error . join(',', $cession->errors));

		// Both line families read back from the register line, the
		// figures exactly as declared.
		$ifuobj = new ImmoScpiIfu($db);
		$storedifus = $ifuobj->fetchAllFromScpi($registerid);
		$this->assertCount(1, $storedifus, 'The IFU of the register line must be fetched back');
		$this->assertSame(2025, (int) $storedifus[0]->ifu_year, 'The year of the IFU must be read back');
		$this->assertSame(1234.5, (float) $storedifus[0]->foncier_amount, 'The quote-part of revenus fonciers must be read back as declared');
		$this->assertSame(78.25, (float) $storedifus[0]->financial_amount, 'The quote-part of financial income must be read back as declared');
		$cessionobj = new ImmoScpiCession($db);
		$storedcessions = $cessionobj->fetchAllFromScpi($registerid);
		$this->assertCount(1, $storedcessions, 'The cession of the register line must be fetched back');
		$this->assertSame(20.0, (float) $storedcessions[0]->quantity, 'The quantity of the cession must be read back');
		$this->assertSame(350.0, (float) $storedcessions[0]->declared_gain, 'The declared gain must be read back as declared, never recomputed');

		// The update of the cession sale price reads back.
		$storedcessions[0]->sale_price = 4300.0;
		$this->assertGreaterThan(0, $storedcessions[0]->update($user), 'The cession update must succeed: ' . $storedcessions[0]->error . join(',', $storedcessions[0]->errors));
		$updated = new ImmoScpiCession($db);
		$this->assertGreaterThan(0, $updated->fetch($cessionid), 'The cession fetch must succeed');
		$this->assertSame(4300.0, (float) $updated->sale_price, 'The updated sale price must be read back');

		// The delete of the register line takes its IFU imports and
		// its cessions with it.
		$this->assertGreaterThan(0, $stored->delete($user), 'The register line delete must succeed and take its lines: ' . $stored->error . join(',', $stored->errors));
		$this->assertSame(array(), $ifuobj->fetchAllFromScpi($registerid), 'The IFU imports must be gone with the register line');
		$this->assertSame(array(), $cessionobj->fetchAllFromScpi($registerid), 'The cessions must be gone with the register line');

		$db->rollback();
	}

	/**
	 * The valuation, IFI and indicator case of the fiscal lot: the
	 * dated valuation records of a property (the purchase price
	 * being the first record of its series), the IFI snapshot frozen
	 * at the 1st of January from the valuations, the SCPI share
	 * values and the tracked loan balances, interests included, the
	 * gross and net yields and the TRI of the dated flows. The case
	 * stores a valuation of 250000, a borrowing of 100000 over 120
	 * months and a holding of 120 SCPI parts bought 24000, freezes
	 * the snapshot of the 1st of January 2027 through the pure
	 * engines and reads the stored parts back. The engine plays no
	 * country role: the case runs identically on the two jobs of
	 * the matrix, the FR (24.0.4) and the IN (20.0.4) demo dumps.
	 *
	 * @return void
	 */
	public function testValuationIfiAndIndicators()
	{
		global $db;

		// The pure engines first, without any database round trip.
		$this->assertSame(0.06, ImmoIndicators::grossYield(12000.0, 200000.0), 'The gross yield must be the annual rent over the value');
		$this->assertSame(0.048, ImmoIndicators::netYield(9600.0, 200000.0), 'The net yield must be the net annual rent over the value');
		$this->assertSame(0.0, ImmoIndicators::netYield(100.0, 0.0), 'A value that is not positive carries no yield');

		$t0 = 1700000000;
		$flows = array(
			array('date' => $t0, 'amount' => -1000.0),
			array('date' => $t0 + (int) (365.25 * 86400), 'amount' => 1100.0),
		);
		$tri = ImmoIndicators::irr($flows);
		$this->assertNotNull($tri, 'The TRI of a flow that changes sign must exist');
		$this->assertEqualsWithDelta(0.10, $tri, 1e-6, 'The TRI of minus 1000 then 1100 one year later must be 10 percent');
		$this->assertNull(ImmoIndicators::irr(array($flows[1], $flows[1])), 'The TRI of flows that never change sign must not exist');

		$series = array(
			array('date' => $t0, 'value' => 100.0),
			array('date' => $t0 + 86400, 'value' => 200.0),
		);
		$this->assertSame(200.0, ImmoIfiEngine::valuationAtDate($series, $t0 + 86400), 'The value at a date must be the latest valuation at or before it');
		$this->assertSame(100.0, ImmoIfiEngine::valuationAtDate($series, $t0 + 43200), 'The value between two valuations must be the earlier one');
		$this->assertSame(0.0, ImmoIfiEngine::valuationAtDate($series, $t0 - 1), 'A date before the first valuation carries the zero value');

		$parts = ImmoIfiEngine::snapshot(
			array(array(array('date' => $t0, 'value' => 300000.0))),
			array(array('value' => 20000.0)),
			array(array('balance' => 50000.0)),
			$t0 + 1
		);
		$this->assertSame(300000.0, $parts['property_part'], 'The property part must sum the valuations at the date');
		$this->assertSame(20000.0, $parts['scpi_part'], 'The SCPI part must sum the share values');
		$this->assertSame(50000.0, $parts['debt_part'], 'The debt part must sum the loan balances');
		$this->assertSame(270000.0, $parts['taxable_base'], 'The taxable base must be the assets minus the debts');

		$parts = ImmoIfiEngine::snapshot(
			array(),
			array(array('value' => 20000.0)),
			array(array('balance' => 50000.0)),
			$t0 + 1,
			0.5
		);
		$this->assertSame(10000.0, $parts['scpi_part'], 'The SCPI part must apply the fraction held');
		$this->assertSame(0.0, $parts['taxable_base'], 'The taxable base must never go below zero');

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Wipe the leftovers of a previous run, the IFI snapshots and
		// the valuations first, then the schedule lines, the loans and
		// the SCPI holdings of the marker.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoifi"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous IFI snapshots must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immovaluation"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous valuations must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan_schedule"
			. " WHERE fk_loan IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%%')";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous schedule lines must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous loans must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoscpi"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous SCPI holdings must run: ' . $db->lasterror());

		// The seeded valuation source registry: the activation of the
		// module records the open data, estimate and listing sources
		// of the SPEC when the dictionary table is still empty.
		$sqlsrc = "SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_immoval_source"
			. " WHERE code = 'DVF_FRANCE' AND countries LIKE '%%FR%%'";
		$ressrc = $db->query($sqlsrc);
		$this->assertTrue((bool) $ressrc, 'The valuation source seed query must run: ' . $db->lasterror());
		$objsrc = $db->fetch_object($ressrc);
		$this->assertSame(1, (int) $objsrc->nb, 'The seeded registry must carry the DVF source of France');

		// The first valuation record of the series: the purchase
		// price, dated, with its method and its proof.
		$valuation = new ImmoValuation($db);
		$valuation->ref = $marker . '-VALUATION';
		$valuation->label = $marker . ' Achat studio Bezons';
		$valuation->valuation_date = dol_mktime(0, 0, 0, 1, 10, 2026);
		$valuation->value = 250000.0;
		$valuation->method = 'agency_estimate';
		$valuation->proof = 'rapport-agence.pdf';
		$valuation->status = 1;
		$valuationid = $valuation->create($user);
		$this->assertGreaterThan(0, $valuationid, 'The valuation create must succeed: ' . $valuation->error . join(',', $valuation->errors));

		$storedvaluation = new ImmoValuation($db);
		$this->assertGreaterThan(0, $storedvaluation->fetch($valuationid), 'The valuation fetch must succeed');
		$this->assertSame(250000.0, (float) $storedvaluation->value, 'The value of the valuation must be read back');
		$this->assertSame('agency_estimate', (string) $storedvaluation->method, 'The method of the valuation must be read back');
		$this->assertSame('rapport-agence.pdf', (string) $storedvaluation->proof, 'The proof of the valuation must be read back');

		// The borrowing the debt part reads: 100000 over 120 months
		// started on 2026-01-01, the stored schedule of the loan test.
		$loan = new ImmoLoan($db);
		$loan->ref = $marker . '-LOAN';
		$loan->label = $marker . ' Emprunt 100000 sur 120 mois';
		$loan->capital = 100000;
		$loan->annual_rate = 3.6;
		$loan->insurance_rate = 0.12;
		$loan->duration_months = 120;
		$loan->date_start = dol_mktime(0, 0, 0, 1, 1, 2026);
		$loan->status = 1;
		$loanid = $loan->create($user);
		$this->assertGreaterThan(0, $loanid, 'The loan create must succeed: ' . $loan->error . join(',', $loan->errors));
		$this->assertSame(120, $loan->generateSchedule($user), 'The schedule generation must store one line per month');

		$scheduleobj = new ImmoLoan_Schedule($db);
		$lines = $scheduleobj->fetchAllFromLoan($loanid);
		$this->assertCount(120, $lines, 'The stored schedule lines must be fetched back');

		// The balance at the 1st of January 2027: the remaining
		// balance of the last stored payment at or before that date.
		$ts = dol_mktime(0, 0, 0, 1, 1, 2027);
		$balance = (float) $loan->capital;
		$paidat = 0;
		foreach ($lines as $line) {
			$paymentts = (int) (is_numeric($line->date_payment) ? $line->date_payment : dol_stringtotime($line->date_payment, 1));
			if ($paymentts <= $ts) {
				$paidat++;
				$balance = (float) $line->remaining_balance;
			}
		}
		$this->assertSame(13, $paidat, 'The schedule must count the payments made at or before the 1st of January 2027');
		$this->assertGreaterThan(0.0, $balance, 'The balance at the snapshot date must be positive');
		$this->assertLessThan(100000.0, $balance, 'The balance at the snapshot date must be below the borrowed capital');

		// The SCPI holding of the owner: 120 parts bought 24000.
		$register = new ImmoScpi($db);
		$register->ref = $marker . '-SCPI-REGISTER';
		$register->label = $marker . ' SCPI parts register';
		$register->societe = $marker . ' Societe de gestion';
		$register->fk_owner = 1;
		$register->quantity = 120.0;
		$register->purchase_price = 24000.0;
		$register->date_purchase = dol_mktime(0, 0, 0, 3, 10, 2024);
		$register->detention_mode = 'pleine';
		$register->status = 1;
		$registerid = $register->create($user);
		$this->assertGreaterThan(0, $registerid, 'The SCPI register line create must succeed: ' . $register->error . join(',', $register->errors));

		// The snapshot freezes the parts of the 1st of January 2027
		// through the pure engine, then stores them as data.
		$valuationts = (int) (is_numeric($storedvaluation->valuation_date) ? $storedvaluation->valuation_date : dol_stringtotime($storedvaluation->valuation_date, 1));
		$parts = ImmoIfiEngine::snapshot(
			array(array(array('date' => $valuationts, 'value' => (float) $storedvaluation->value))),
			array(array('value' => (float) $register->purchase_price)),
			array(array('balance' => $balance)),
			$ts
		);
		$this->assertSame(250000.0, $parts['property_part'], 'The property part must be the stored valuation');
		$this->assertSame(24000.0, $parts['scpi_part'], 'The SCPI part must be the stored purchase price');
		$this->assertSame($balance, $parts['debt_part'], 'The debt part must be the stored loan balance');

		$snapshot = new ImmoIfi($db);
		$snapshot->ref = $marker . '-IFI-2027';
		$snapshot->label = $marker . ' IFI 2027';
		$snapshot->fk_owner = 1;
		$snapshot->ifi_year = 2027;
		$snapshot->property_part = $parts['property_part'];
		$snapshot->scpi_part = $parts['scpi_part'];
		$snapshot->debt_part = $parts['debt_part'];
		$snapshot->taxable_base = $parts['taxable_base'];
		$snapshot->status = 1;
		$snapshotid = $snapshot->create($user);
		$this->assertGreaterThan(0, $snapshotid, 'The IFI snapshot create must succeed: ' . $snapshot->error . join(',', $snapshot->errors));

		$stored = new ImmoIfi($db);
		$stored = $stored->fetchByOwnerYear(1, 2027);
		$this->assertNotNull($stored, 'The stored IFI snapshot of the owner and year must be fetched back');
		$this->assertSame(2027, (int) $stored->ifi_year, 'The year of the stored snapshot must be read back');
		$this->assertSame(250000.0, (float) $stored->property_part, 'The property part of the stored snapshot must be read back');
		$this->assertSame(24000.0, (float) $stored->scpi_part, 'The SCPI part of the stored snapshot must be read back');
		$this->assertSame($balance, (float) $stored->debt_part, 'The debt part of the stored snapshot must be read back');
		$this->assertSame(274000.0 - $balance, (float) $stored->taxable_base, 'The taxable base of the stored snapshot must be the assets minus the debt');

		// The stored figures follow an edit, the module never
		// recomputes them after the fact.
		$stored->taxable_base = 100.0;
		$this->assertGreaterThan(0, $stored->update($user), 'The IFI snapshot update must succeed: ' . $stored->error . join(',', $stored->errors));
		$edited = new ImmoIfi($db);
		$edited = $edited->fetchByOwnerYear(1, 2027);
		$this->assertSame(100.0, (float) $edited->taxable_base, 'The edited taxable base must be read back');

		$this->assertGreaterThan(0, $edited->delete($user), 'The IFI snapshot delete must succeed: ' . $edited->error . join(',', $edited->errors));
		$deleted = new ImmoIfi($db);
		$this->assertNull($deleted->fetchByOwnerYear(1, 2027), 'The IFI snapshot of the owner and year must be gone after the delete');

		$db->rollback();
	}

	/**
	 * The year profiles of the part 2 (SPECIFICATION, the
	 * year-profile reports): the loader resolves the exact year,
	 * falls back to the closest lower profile with a warning
	 * flag and refuses to render without any profile, and a
	 * mechanism runs only for the years the profile of the year
	 * lists its stable key.
	 *
	 * @return void
	 */
	public function testYearProfilesFallbackAndMechanismActivation()
	{
		$this->assertSame(array(2024, 2025, 2026), ImmoFiscalProfile::availableYears(), 'The shipped profile years list ascending');

		$p2026 = ImmoFiscalProfile::load(2026);
		$this->assertIsArray($p2026, 'The profile of an exact year loads');
		$this->assertSame(2026, $p2026['effective_year'], 'The exact year is the effective year');
		$this->assertFalse($p2026['fallback'], 'An exact year carries no fallback flag');

		$p2027 = ImmoFiscalProfile::load(2027);
		$this->assertIsArray($p2027, 'A missing year falls back to the closest lower profile');
		$this->assertSame(2027, $p2027['requested_year'], 'The requested year stays the asked one');
		$this->assertSame(2026, $p2027['effective_year'], 'The fallback resolves to the closest lower year');
		$this->assertTrue($p2027['fallback'], 'The fallback carries the warning flag');

		$this->assertNull(ImmoFiscalProfile::load(2023), 'Without any profile at or below the year the loader refuses');

		$p2025 = ImmoFiscalProfile::load(2025);
		$this->assertIsArray($p2025, 'The profile of 2025 loads');
		$p2024 = ImmoFiscalProfile::load(2024);
		$this->assertIsArray($p2024, 'The profile of 2024 loads');

		$this->assertTrue(ImmoFiscalProfile::mechanismActive($p2025, 'meuble_tourisme_classe_micro'), 'The furnished-tourism mechanism runs for 2025');
		$this->assertTrue(ImmoFiscalProfile::mechanismActive($p2026, 'meuble_tourisme_classe_micro'), 'The furnished-tourism mechanism runs for 2026');
		$this->assertFalse(ImmoFiscalProfile::mechanismActive($p2024, 'meuble_tourisme_classe_micro'), 'The 2024 profile does not list the furnished-tourism mechanism');
		$this->assertNull(ImmoFiscalProfile::mechanism($p2024, 'meuble_tourisme_classe_micro'), 'A mechanism the year does not list carries no entry');
		$mechanism = ImmoFiscalProfile::mechanism($p2026, 'meuble_tourisme_classe_micro');
		$this->assertIsArray($mechanism, 'The mechanism entry of 2026 reads back');
		$this->assertSame(0.50, $mechanism['parameters']['abattement'], 'The mechanism parameters carry the abattement');

		$this->assertSame(0.172, ImmoFiscalProfile::rate($p2024, 'prelevements_sociaux'), 'The social levies rate reads from the 2024 profile');
		$this->assertNull(ImmoFiscalProfile::rate($p2024, 'meuble_tourisme_classe_abattement'), 'The 2024 profile records no furnished-tourism rate');
		$this->assertSame(0.50, ImmoFiscalProfile::rate($p2025, 'meuble_tourisme_classe_abattement'), 'The 2025 profile records the furnished-tourism abattement of the loi n 2024-1039');
		$this->assertNotNull(ImmoFiscalProfile::rateSource($p2024, 'prelevements_sociaux'), 'Every rate carries its source reference');

		$box = ImmoFiscalProfile::boxForCategory($p2026, 'loan_interest');
		$this->assertIsArray($box, 'The loan interest category maps to a declaration box');
		$this->assertSame('2044', $box['form'], 'The loan interest feeds the 2044');
		$this->assertSame('250', $box['box'], 'The loan interest feeds the box 250');
		$this->assertNull(ImmoFiscalProfile::boxForCategory($p2026, 'unknown_category'), 'An unmapped category carries no box');
	}

	/**
	 * Step 15, fiscalite reports (PLAN.md): the declaration rows
	 * through the year profile, every row citing the form and the
	 * box it feeds, the social levies from the profile rates, the
	 * quote-parts of the associes along their tantiemes and the
	 * figures of the SCI fixture read from the part 1 data.
	 *
	 * @return void
	 */
	public function testFiscalReportsThroughTheYearProfile()
	{
		// The pure rows first: the figures of a year through the
		// 2025 profile.
		$profile = ImmoFiscalProfile::load(2025);
		$this->assertIsArray($profile, 'The 2025 profile must load for the report rows');

		$figures = array(
			'rents' => 10000.0,
			'rented_properties' => 2,
			'categories' => array('taxe_fonciere' => 500.0, 'teom' => 100.0, 'management_fees' => 300.0, 'pno_insurance' => 200.0, 'works' => 1000.0),
			'frais_gestion_forfait' => 40.0,
			'loan_interest' => 500.0,
			'scpi_foncier' => 300.0,
			'scpi_interest' => 50.0
		);
		$result = ImmoFiscalReport::reelResult($profile, $figures);
		$this->assertSame(7610.0, $result, 'The foncier result carries the rents and the SCPI net quote-part, minus the charges, the forfait and the interests');

		$rows = ImmoFiscalReport::formRows($profile, $figures, '2044');
		$this->assertCount(9, $rows, 'The 2044 carries its charge rows, its total and its result');
		$bybox = array();
		foreach ($rows as $row) {
			$bybox[(string) $row['box']] = $row;
		}
		$this->assertSame(10000.0, (float) $bybox['211']['amount'], 'The box 211 carries the rents');
		$this->assertSame(600.0, (float) $bybox['227']['amount'], 'The box 227 carries the taxe fonciere and the TEOM');
		$this->assertSame(500.0, (float) $bybox['250']['amount'], 'The box 250 carries the stored loan interests');
		$this->assertSame(40.0, (float) $bybox['231']['amount'], 'The box 231 carries the frais de gestion forfait');
		$this->assertSame('ImmoFiscalTotalCharges', (string) $rows[7]['labelkey'], 'The charges total closes the charge rows of the 2044');
		$this->assertSame('ImmoFiscalResult', (string) $bybox['']['labelkey'], 'The result row closes the 2044');
		$this->assertSame(7610.0, (float) $bybox['']['amount'], 'The result row carries the foncier result');

		// A year free of loan interests carries no loan box: the
		// 2044 of an owner without a loan, or whose loan ended,
		// keeps the box 250 away instead of a row at zero.
		$noloanfigures = $figures;
		$noloanfigures['loan_interest'] = 0.0;
		$rowsnoloan = ImmoFiscalReport::formRows($profile, $noloanfigures, '2044');
		$this->assertCount(8, $rowsnoloan, 'The 2044 without loan interests carries no loan row');
		$noloanboxes = array();
		foreach ($rowsnoloan as $row) {
			$noloanboxes[] = (string) $row['box'];
		}
		$this->assertNotContains('250', $noloanboxes, 'A year without loan interests carries no box 250 at zero');
		$this->assertSame('ImmoFiscalResult', (string) $rowsnoloan[7]['labelkey'], 'The result row closes the 2044 without the loan row');
		$this->assertSame(8110.0, (float) $rowsnoloan[7]['amount'], 'The result row keeps its amount without the loan row');

		$rows2042 = ImmoFiscalReport::formRows($profile, $figures, '2042');
		$this->assertCount(2, $rows2042, 'The 2042 zone 4 carries the 4BA result and the 4BE micro-foncier comparison');
		$this->assertSame('4BA', (string) $rows2042[0]['box'], 'The foncier result feeds the 4BA');
		$this->assertSame(7610.0, (float) $rows2042[0]['amount'], 'The 4BA carries the foncier result');
		$this->assertSame('ImmoFiscalScpiNote', (string) $rows2042[0]['notekey'], 'The 4BA carries the SCPI note of the IFU quote-part');
		$this->assertSame('4BE', (string) $rows2042[1]['box'], 'The micro-foncier comparison feeds the 4BE');
		$this->assertSame(10000.0, (float) $rows2042[1]['amount'], 'The 4BE carries the gross rents of the comparison');

		// The SCI rows cite the annexe 1 of their form: the cadre
		// VII of the 2072-S-A1-SD and the 2072-C-A1-SD carries the
		// lines the module rows read, the total of the deductions
		// reading without the loan interests the way the cadre
		// totals them.
		$rowssci = ImmoFiscalReport::formRows($profile, $figures, '2072-S');
		$this->assertCount(4, $rowssci, 'The 2072-S carries its rents, its charges total, its interests and its result');
		foreach ($rowssci as $row) {
			$this->assertSame('2072-S-A1-SD', (string) $row['form'], 'Every row of the 2072-S cites the annexe 1 of the form');
		}
		$this->assertSame('VII-1', (string) $rowssci[0]['box'], 'The rents read the line 1 of the cadre VII');
		$this->assertSame(10000.0, (float) $rowssci[0]['amount'], 'The line 1 carries the gross rents');
		$this->assertSame('VII-16', (string) $rowssci[1]['box'], 'The charges total reads the line 16 of the cadre VII');
		$this->assertSame(2140.0, (float) $rowssci[1]['amount'], 'The charges total reads without the loan interests');
		$this->assertSame('VII-17', (string) $rowssci[2]['box'], 'The interests read the line 17 of the cadre VII');
		$this->assertSame(500.0, (float) $rowssci[2]['amount'], 'The line 17 carries the stored loan interests');
		$this->assertSame('VII-23', (string) $rowssci[3]['box'], 'The result reads the line 23 of the cadre VII');
		$this->assertSame(7610.0, (float) $rowssci[3]['amount'], 'The result carries the foncier result');
		$this->assertSame(2140.0, ImmoFiscalReport::computeTerms($rowssci[1]['computes'], $figures, array()), 'The composition terms rebuild the charges total without the interests');
		$this->assertSame(7610.0, ImmoFiscalReport::computeTerms($rowssci[3]['computes'], $figures, array('rents' => 10000.0, 'totalcharges' => 2140.0)), 'The composition terms rebuild the result from its rows');
		$rowsscic = ImmoFiscalReport::formRows($profile, $figures, '2072-C-SD');
		$this->assertCount(4, $rowsscic, 'The 2072-C-SD carries its rents, its charges total, its interests and its result');
		foreach ($rowsscic as $row) {
			$this->assertSame('2072-C-A1-SD', (string) $row['form'], 'Every row of the 2072-C-SD cites the annexe 1 of the form');
		}
		$this->assertSame('VII-17', (string) $rowsscic[1]['box'], 'The charges total reads the line 17 of the cadre VII of the 2072-C');
		$this->assertSame(2140.0, (float) $rowsscic[1]['amount'], 'The charges total of the 2072-C reads without the loan interests');
		$this->assertSame('VII-20', (string) $rowsscic[2]['box'], 'The interests read the line 20 of the cadre VII of the 2072-C');
		$this->assertSame('VII-26', (string) $rowsscic[3]['box'], 'The result reads the line 26 of the cadre VII of the 2072-C');
		$this->assertSame(7610.0, (float) $rowsscic[3]['amount'], 'The result of the 2072-C carries the foncier result');
		$rowssciloan0 = ImmoFiscalReport::formRows($profile, $noloanfigures, '2072-S');
		$this->assertCount(3, $rowssciloan0, 'The 2072-S without loan interests carries no interests line');
		$this->assertSame(8110.0, (float) $rowssciloan0[2]['amount'], 'The result without interests stays the foncier result');

		// The deficit split along the ceiling of the profile.
		$deficitfigures = array('rents' => 1000.0, 'categories' => array('taxe_fonciere' => 2000.0));
		$this->assertSame(-1000.0, ImmoFiscalReport::reelResult($profile, $deficitfigures), 'The charges over the rents leave a deficit');
		$rowsdeficit = ImmoFiscalReport::formRows($profile, $deficitfigures, '2042');
		$this->assertCount(2, $rowsdeficit, 'The deficit 2042 carries the 4BB and the 4BE comparison');
		$this->assertSame('4BB', (string) $rowsdeficit[0]['box'], 'The deficit below the ceiling is fully imputable');
		$this->assertSame(-1000.0, (float) $rowsdeficit[0]['amount'], 'The 4BB carries the imputable deficit');

		// The social levies read the rates of the profile.
		$levies = ImmoFiscalReport::socialLevies($profile, 7610.0);
		$this->assertIsArray($levies, 'The 2025 profile records the prelevements sociaux');
		$this->assertEqualsWithDelta(1308.92, (float) $levies['total'], 0.001, 'The levies total carries the profile rate');
		$this->assertEqualsWithDelta(517.48, (float) $levies['csg_deductible'], 0.001, 'The deductible CSG share carries the profile rate');
		$this->assertEqualsWithDelta(6301.08, (float) $levies['net'], 0.001, 'The net result subtracts the levies');

		// The quote-parts of the associes, the shares rounded to
		// the cent with the largest remainder rule.
		$associes = array(
			array('name' => 'Associe A', 'tantiemes' => 5),
			array('name' => 'Associe B', 'tantiemes' => 3),
			array('name' => 'Associe C', 'tantiemes' => 1)
		);
		$parts = ImmoFiscalReport::quoteParts($associes, 100.01);
		$this->assertCount(3, $parts, 'The three associes of the fixture carry a quote-part each');
		$this->assertEqualsWithDelta(55.56, (float) $parts[0]['amount'], 0.0001, 'The first associe carries five ninths');
		$this->assertEqualsWithDelta(33.34, (float) $parts[1]['amount'], 0.0001, 'The second associe carries three ninths and the largest remainder');
		$this->assertEqualsWithDelta(11.11, (float) $parts[2]['amount'], 0.0001, 'The third associe carries one ninth');
		$this->assertEqualsWithDelta(100.01, (float) ($parts[0]['amount'] + $parts[1]['amount'] + $parts[2]['amount']), 0.0001, 'The quote-parts sum back to the amount');
		$this->assertSame(array(), ImmoFiscalReport::quoteParts(array(), 100.0), 'Without associes there is no quote-part');

		// The DB side: the SCI of the IR regime, its property, its
		// three associes and the figures of the year.
		global $conf, $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Wipe the leftovers of a previous run, the lines before
		// the heads.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocoprolot"
			. " WHERE ref LIKE '" . $db->escape($marker) . "-SCI-LOT-%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous lots must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoreceipt"
			. " WHERE ref LIKE '" . $db->escape($marker) . "-SCI-RECEIPT-%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous receipts must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocost"
			. " WHERE ref LIKE '" . $db->escape($marker) . "-SCI-COST-%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous costs must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty"
			. " WHERE label LIKE '" . $db->escape($marker) . "-SCI-IMMEUBLE%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous properties must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner"
			. " WHERE ref LIKE '" . $db->escape($marker) . "-SCI-%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous owners must run: ' . $db->lasterror());

		// The SCI_IR regime of the fiscal classes, seeded by the
		// activation or created right here for a company outside
		// France (rolled back with the case).
		$classes = array();
		$sqlc = "SELECT rowid, ref FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class"
			. " WHERE entity = " . (int) $conf->entity . " AND active = 1 AND ref IN ('SCI_IR')";
		$resqlc = $db->query($sqlc);
		$this->assertTrue((bool) $resqlc, 'The fiscal class query must run: ' . $db->lasterror());
		while ($resqlc && ($obj = $db->fetch_object($resqlc))) {
			$classes[$obj->ref] = (int) $obj->rowid;
		}
		if ($resqlc) {
			$db->free($resqlc);
		}
		if (!isset($classes['SCI_IR'])) {
			$sqli = "INSERT INTO " . MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class (ref, entity, label, active)"
				. " VALUES ('SCI_IR', " . (int) $conf->entity . ", 'SCI_IR (test)', 1)";
			$this->assertTrue((bool) $db->query($sqli), 'The fixture row of the SCI_IR regime must insert: ' . $db->lasterror());
			$classes['SCI_IR'] = (int) $db->last_insert_id(MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class");
		}

		// The SCI owner of the IR regime.
		$sci = new ImmoOwner($db);
		$sci->ref = $marker . '-SCI-SOCIETE';
		$sci->civility_id = 3;
		$sci->firstname = 'SCI';
		$sci->lastname = $marker . ' Civil Immo';
		$sci->email = strtolower($marker) . '-sci@example.com';
		$sci->address = '1 rue du Test';
		$sci->zip = '75001';
		$sci->town = 'Paris';
		$sci->status = 1;
		$sci->fk_fiscal_class = $classes['SCI_IR'];
		$sciid = $sci->create($user);
		$this->assertGreaterThan(0, $sciid, 'The SCI owner create must succeed: ' . $sci->error . join(',', $sci->errors));
		$sciid = (int) $sciid;

		// The three associes of the SCI.
		$associeids = array();
		foreach (array('A', 'B', 'C') as $suffix) {
			$associe = new ImmoOwner($db);
			$associe->ref = $marker . '-SCI-ASSOCIE-' . $suffix;
			$associe->civility_id = 3;
			$associe->firstname = 'Associe ' . $suffix;
			$associe->lastname = $marker . ' Civil ' . $suffix;
			$associe->email = strtolower($marker) . '-sci-associe-' . strtolower($suffix) . '@example.com';
			$associe->address = '1 rue du Test';
			$associe->zip = '75001';
			$associe->town = 'Paris';
			$associe->status = 1;
			$associeid = $associe->create($user);
			$this->assertGreaterThan(0, $associeid, 'The associe create must succeed: ' . $associe->error . join(',', $associe->errors));
			$associeids[$suffix] = (int) $associeid;
		}

		// The property of the SCI, one local of the holding. The
		// create of the module rewrites the ref to the rowid, the
		// marker travels through the label.
		$property = new ImmoProperty($db);
		$property->ref = $marker . '-SCI-IMMEUBLE';
		$property->label = $marker . '-SCI-IMMEUBLE';
		$property->fk_owner = $sciid;
		$property->property_type_id = 1;
		$property->address = '1 rue du Test';
		$property->zip = '75001';
		$property->town = 'Paris';
		$property->status = 1;
		$propertyid = $property->create($user);
		$this->assertGreaterThan(0, $propertyid, 'The property create must succeed: ' . $property->error . join(',', $property->errors));
		$propertyid = (int) $propertyid;

		// The three lots of the associes, 600, 250 and 150
		// tantiemes of the copropriete.
		foreach (array('A' => 600, 'B' => 250, 'C' => 150) as $suffix => $tantiemes) {
			$lot = new ImmoCoprolot($db);
			$lot->ref = $marker . '-SCI-LOT-' . $suffix;
			$lot->label = $marker . ' Lot ' . $suffix;
			$lot->fk_property = $propertyid;
			$lot->fk_owner = $associeids[$suffix];
			$lot->tantiemes = $tantiemes;
			$lot->status = 1;
			$lotid = $lot->create($user);
			$this->assertGreaterThan(0, $lotid, 'The lot create must succeed: ' . $lot->error . join(',', $lot->errors));
		}

		// Two receipts of the SCI inside 2026, the civil year of a
		// receipt its echeance date.
		$receipt = new ImmoReceipt($db);
		$receipt->ref = $marker . '-SCI-RECEIPT-1';
		$receipt->label = $marker . ' Loyer janvier';
		$receipt->fk_property = $propertyid;
		$receipt->fk_owner = $sciid;
		$receipt->date_echeance = dol_mktime(12, 0, 0, 1, 31, 2026);
		$receipt->rentamount = 5000.0;
		$receipt->chargesamount = 0.0;
		$receipt->paye = 1;
		$receiptid = $receipt->create($user);
		$this->assertGreaterThan(0, $receiptid, 'The receipt create must succeed: ' . $receipt->error . join(',', $receipt->errors));

		$receipt2 = new ImmoReceipt($db);
		$receipt2->ref = $marker . '-SCI-RECEIPT-2';
		$receipt2->label = $marker . ' Loyer avril';
		$receipt2->fk_property = $propertyid;
		$receipt2->fk_owner = $sciid;
		$receipt2->date_echeance = dol_mktime(12, 0, 0, 4, 30, 2026);
		$receipt2->rentamount = 3000.0;
		$receipt2->chargesamount = 0.0;
		$receipt2->paye = 1;
		$receipt2id = $receipt2->create($user);
		$this->assertGreaterThan(0, $receipt2id, 'The second receipt create must succeed: ' . $receipt2->error . join(',', $receipt2->errors));

		// A taxe fonciere cost line of the year on the COSTTYPE011
		// the profile binds.
		$sqlct = "SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocost_type WHERE ref = 'COSTTYPE011'";
		$resqlct = $db->query($sqlct);
		$this->assertTrue((bool) $resqlct, 'The cost type query must run: ' . $db->lasterror());
		$costtypeid = 0;
		if ($resqlct) {
			$objct = $db->fetch_object($resqlct);
			if ($objct) {
				$costtypeid = (int) $objct->rowid;
			}
			$db->free($resqlct);
		}
		if ($costtypeid <= 0) {
			// A company outside France receives no French cost
			// type on activation: the fixture row is created
			// right here, rolled back with the case.
			$sqlcti = "INSERT INTO " . MAIN_DB_PREFIX . "ultimateimmo_immocost_type"
				. " (entity, ref, label, famille, fk_user_create, status, date_creation, tms)"
				. " VALUES (" . (int) $conf->entity . ", 'COSTTYPE011', '" . $db->escape($marker) . " Taxe fonciere (test)',"
				. " 'Deductible expense', 1, 1, NOW(), NOW())";
			$this->assertTrue((bool) $db->query($sqlcti), 'The fixture row of the COSTTYPE011 must insert: ' . $db->lasterror());
			$costtypeid = (int) $db->last_insert_id(MAIN_DB_PREFIX . "ultimateimmo_immocost_type");
		}
		$this->assertGreaterThan(0, $costtypeid, 'The COSTTYPE011 of the taxe fonciere must exist');

		$cost = new ImmoCost($db);
		$cost->ref = $marker . '-SCI-COST-1';
		$cost->label = $marker . ' Taxe fonciere';
		$cost->fk_property = $propertyid;
		$cost->fk_owner = $sciid;
		$cost->fk_cost_type = $costtypeid;
		$cost->amount = 1000.0;
		$cost->support = 1;
		$cost->recovery = 1;
		$cost->vat_recoverable = 0;
		$cost->date_start = dol_mktime(12, 0, 0, 10, 15, 2026);
		$cost->date_end = dol_mktime(12, 0, 0, 10, 15, 2026);
		$cost->status = 1;
		$costid = $cost->create($user);
		$this->assertGreaterThan(0, $costid, 'The cost create must succeed: ' . $cost->error . join(',', $cost->errors));

		// The figures of the SCI for 2026 read from the part 1
		// data, the report assembling the declaration rows.
		$report = new ImmoFiscalReport($db);
		$figuresdb = $report->figures($profile, $sciid, 2026);
		$this->assertSame(8000.0, (float) $figuresdb['rents'], 'The rents of the year sum the two receipts of the SCI');
		$this->assertSame(1, (int) $figuresdb['rented_properties'], 'One rented local carries the receipts');
		$this->assertSame(1000.0, (float) $figuresdb['categories']['taxe_fonciere'], 'The taxe fonciere category sums the cost line of the bound type');
		$this->assertSame(20.0, (float) $figuresdb['frais_gestion_forfait'], 'The frais de gestion forfait covers one rented local at the profile rate');
		$this->assertSame(6980.0, ImmoFiscalReport::reelResult($profile, $figuresdb), 'The foncier result of the SCI carries the rents minus the taxe fonciere and the forfait');

		// The associes of the SCI read from the lots of its
		// property and the quote-parts of the result along their
		// tantiemes.
		$associesdb = $report->associes($sciid);
		$this->assertCount(3, $associesdb, 'The three associes of the SCI read from the lots of its property');
		$totaltantiemes = 0;
		foreach ($associesdb as $associedb) {
			$totaltantiemes += (int) $associedb['tantiemes'];
		}
		$this->assertSame(1000, $totaltantiemes, 'The lots of the associes carry 1000 tantiemes');
		$partsdb = ImmoFiscalReport::quoteParts($associesdb, 6980.0);
		$this->assertCount(3, $partsdb, 'The three associes carry a quote-part of the result each');
		$this->assertEqualsWithDelta(6980.0 * 600 / 1000, (float) $partsdb[0]['amount'], 0.01, 'The first associe carries six tenth of the result');
		$this->assertEqualsWithDelta(6980.0 * 250 / 1000, (float) $partsdb[1]['amount'], 0.01, 'The second associe carries a quarter of the result');
		$this->assertEqualsWithDelta(6980.0 * 150 / 1000, (float) $partsdb[2]['amount'], 0.01, 'The third associe carries the remainder of the result');
		$this->assertEqualsWithDelta(6980.0, (float) ($partsdb[0]['amount'] + $partsdb[1]['amount'] + $partsdb[2]['amount']), 0.01, 'The quote-parts sum back to the result');

		$db->rollback();
	}

	/**
	 * Step 16, fiscalite menu regrouping (PLAN.md): the declaration
	 * forms of a year as ordered tabs of one declarations page, the
	 * 2042SPE of the non-resident lessors first, a tab the profile
	 * does not activate staying listed with its flag down so the
	 * page carries the inactive message in its body.
	 *
	 * @return void
	 */
	public function testFiscalDeclarationTabsThroughTheYearProfile()
	{
		$profile = ImmoFiscalProfile::load(2025);
		$this->assertIsArray($profile, 'The 2025 profile must load for the declaration tabs');

		$forms = ImmoFiscalReport::declarationForms($profile);
		$this->assertCount(7, $forms, 'The declarations page carries one tab per declaration family');
		$keys = array();
		$titlekeys = array();
		$formnames = array();
		foreach ($forms as $tab) {
			$keys[] = (string) $tab['key'];
			$titlekeys[] = (string) $tab['titlekey'];
			$formnames[] = (string) $tab['form'];
		}
		$this->assertSame(array('2042SPE', '2072S', '2072CSD', '2044', '2042', 'IFI', 'MEUBLE'), $keys, 'The tabs follow the recorded build order, the 2042SPE first');
		$this->assertSame(array('2042SPE', '2072-S', '2072-C-SD', '2044', '2042', '', ''), $formnames, 'Each foncier tab carries the form its rows feed');
		$this->assertSame('ImmoFiscalTitle2042SPE', $titlekeys[0], 'The first tab is the 2042SPE of the non-resident lessors');
		$this->assertSame('ImmoFiscalTitleIFI', $titlekeys[5], 'The IFI tab carries its title key');
		$this->assertSame('ImmoFiscalTitleMeuble', $titlekeys[6], 'The last tab is the furnished 2042-C');
		foreach ($forms as $tab) {
			$this->assertTrue((bool) $tab['active'], 'Every family runs for 2025');
		}

		// The 2024 profile keeps the tabs listed, its mechanisms
		// deciding the active flags.
		$p2024 = ImmoFiscalProfile::load(2024);
		$this->assertIsArray($p2024, 'The 2024 profile must load');
		$forms2024 = ImmoFiscalReport::declarationForms($p2024);
		$this->assertCount(7, $forms2024, 'The tab list stays the same whatever the year');
		$this->assertTrue((bool) $forms2024[0]['active'], 'The 2042SPE tab stays active for 2024');
		$this->assertTrue((bool) $forms2024[5]['active'], 'The IFI mechanism runs for 2024');
		$this->assertTrue((bool) $forms2024[6]['active'], 'The LMNP amortissement mechanism keeps the furnished tab active for 2024');

		// A year profile without the furnished and IFI mechanisms
		// keeps the tabs listed with their flags down, the page
		// carrying the inactive message in the body.
		$bare = array('mechanisms' => array());
		$formsbare = ImmoFiscalReport::declarationForms($bare);
		$this->assertCount(7, $formsbare, 'The tab list is a pure order, independent of the mechanisms');
		$this->assertTrue((bool) $formsbare[0]['active'], 'The foncier tabs stay active');
		$this->assertFalse((bool) $formsbare[5]['active'], 'Without the IFI mechanism the IFI tab carries its flag down');
		$this->assertFalse((bool) $formsbare[6]['active'], 'Without a furnished mechanism the furnished tab carries its flag down');
	}

	/**
	 * Step 17, the demo test case of the bo (PLAN.md): the button of
	 * the demo page creates the concrete case of the two SCI, their
	 * associes, the natural person, the valuations of the four
	 * properties, the rental chain, the meters and the calls of
	 * funds, every identifier dynamic and every record carrying
	 * the demo extrafield or the demo ref prefix, and the removals
	 * delete one entry then the whole case with their dependencies.
	 */
	public function testDemoFiscalCaseCreateAndDelete()
	{
		global $conf, $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		// The payments of the case write their own transaction, so
		// the case never runs inside a wrapping one: the cleanup of
		// the previous leftovers and the removals below leave the
		// instance without any demo row.
		$democase = new ImmoDemoFiscal($db);
		$this->assertGreaterThanOrEqual(0, $democase->deleteAll(), 'The cleanup of the previous demo cases must run: ' . $democase->error);

		// The case lands through the class the page button calls:
		// the SCI of the IR with its associes and its two properties,
		// the SCI of the IS, the natural person, the lots, the ten
		// receipts (five fiscal, five of the rental chain), the
		// four cost lines, the meters and the calls of funds, the
		// identifiers all dynamic.
		$sciid = $democase->createCase($user);
		$this->assertGreaterThan(0, $sciid, 'The demo case create must succeed: ' . $democase->error);

		// The demo markers: the six owners, the four properties,
		// the ten receipts and the four cost lines.
		$this->assertSame(6, $this->countDemoRows('ultimateimmo_immoowner'), 'The demo case marks the two SCI, their associes and the natural person');
		$this->assertSame(4, $this->countDemoRows('ultimateimmo_immoproperty'), 'The demo case marks its four properties');
		$this->assertSame(10, $this->countDemoRows('ultimateimmo_immoreceipt'), 'The demo case marks its five fiscal receipts and its five rental receipts');
		$this->assertSame(4, $this->countDemoRows('ultimateimmo_immocost'), 'The demo case marks its two taxe fonciere lines and its two rental charge lines');

		// The valuations of the four properties, three per property:
		// the purchase price and the two agency estimates, the
		// valuations carrying no extrafields table so the ref prefix
		// of the case carries the scope.
		$sqlv = "SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immovaluation"
			. " WHERE ref LIKE 'ULTIMATEIMMO-DEMO-VAL-%'";
		$resqlv = $db->query($sqlv);
		$this->assertTrue((bool) $resqlv, 'The valuation query must run: ' . $db->lasterror());
		$nbvaluations = 0;
		if ($resqlv) {
			$objv = $db->fetch_object($resqlv);
			if ($objv) {
				$nbvaluations = (int) $objv->nb;
			}
			$db->free($resqlv);
		}
		$this->assertSame(12, $nbvaluations, 'The demo case values its four properties three times each');

		// The figures of the demo SCI for the previous civil year
		// through the year profile, the closest lower applying.
		$nowarray = dol_getdate(dol_now());
		$demoyear = (int) $nowarray['year'] - 1;
		$profile = ImmoFiscalProfile::load($demoyear);
		$this->assertNotNull($profile, 'A year profile must cover the previous civil year of the demo case');
		$report = new ImmoFiscalReport($db);
		$figuresdb = $report->figures($profile, (int) $sciid, $demoyear);
		$this->assertSame(8000.0, (float) $figuresdb['rents'], 'The rents of the demo year sum the two receipts of the SCI');
		$this->assertSame(1, (int) $figuresdb['rented_properties'], 'One rented local carries the demo receipts');
		$this->assertSame(1000.0, (float) $figuresdb['categories']['taxe_fonciere'], 'The taxe fonciere category sums the demo cost line');
		$this->assertSame(20.0, (float) $figuresdb['frais_gestion_forfait'], 'The frais de gestion forfait covers the one rented local of the case');
		$this->assertSame(6980.0, ImmoFiscalReport::reelResult($profile, $figuresdb), 'The foncier result of the demo SCI carries the rents minus the taxe fonciere and the forfait');

		// The associes of the SCI read from the lots of its
		// property, the demo lots carrying 1000 tantiemes.
		$associesdb = $report->associes((int) $sciid);
		$this->assertCount(3, $associesdb, 'The three associes of the demo SCI read from the lots of its property');
		$totaltantiemes = 0;
		foreach ($associesdb as $associedb) {
			$totaltantiemes += (int) $associedb['tantiemes'];
		}
		$this->assertSame(1000, $totaltantiemes, 'The demo lots carry 1000 tantiemes');

		// The removal of one associe from the owner card button: the
		// owner and its lot go, the rest of the case stays.
		$associeid = 0;
		$sqla = "SELECT o.rowid AS rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner AS o"
			. " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoowner_extrafields AS e ON e.fk_object = o.rowid"
			. " WHERE e.demo = 1 AND o.firstname = 'Associe A'";
		$resqla = $db->query($sqla);
		$this->assertTrue((bool) $resqla, 'The associe query must run: ' . $db->lasterror());
		if ($resqla) {
			$obja = $db->fetch_object($resqla);
			if ($obja) {
				$associeid = (int) $obja->rowid;
			}
			$db->free($resqla);
		}
		$this->assertGreaterThan(0, $associeid, 'The first associe of the demo case must read through its demo flag');
		$this->assertSame(1, $democase->deleteOwner($associeid), 'The removal of the associe must succeed: ' . $democase->error);
		$this->assertSame(5, $this->countDemoRows('ultimateimmo_immoowner'), 'The removal of the associe leaves the two SCI, the two other associes and the natural person');
		$associesdb = $report->associes((int) $sciid);
		$this->assertCount(2, $associesdb, 'The removal of the associe takes its lot away from the quote-parts');
		$totaltantiemes = 0;
		foreach ($associesdb as $associedb) {
			$totaltantiemes += (int) $associedb['tantiemes'];
		}
		$this->assertSame(400, $totaltantiemes, 'The two remaining lots carry 400 tantiemes');

		// The removal of everything the case leaves, the delete all
		// button of the demo page.
		$this->assertSame(5, $democase->deleteAll(), 'The removal of the remaining demo entries must delete the two SCI, the two associes and the natural person');
		$this->assertSame(0, $this->countDemoRows('ultimateimmo_immoowner'), 'No demo owner stays after the removal of the case');
		$this->assertSame(0, $this->countDemoRows('ultimateimmo_immoproperty'), 'No demo property stays after the removal of the case');
		$this->assertSame(0, $this->countDemoRows('ultimateimmo_immoreceipt'), 'No demo receipt stays after the removal of the case');
		$this->assertSame(0, $this->countDemoRows('ultimateimmo_immocost'), 'No demo cost stays after the removal of the case');
		$sqlv0 = "SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immovaluation"
			. " WHERE ref LIKE 'ULTIMATEIMMO-DEMO-VAL-%'";
		$resqlv0 = $db->query($sqlv0);
		$this->assertTrue((bool) $resqlv0, 'The valuation cleanup query must run: ' . $db->lasterror());
		$nbvaluations0 = 0;
		if ($resqlv0) {
			$objv0 = $db->fetch_object($resqlv0);
			if ($objv0) {
				$nbvaluations0 = (int) $objv0->nb;
			}
			$db->free($resqlv0);
		}
		$this->assertSame(0, $nbvaluations0, 'No demo valuation stays after the removal of the case');

		// The lots hang on the property of the case: none stays.
		$sqll = "SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocoprolot AS l"
			. " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty AS p ON l.fk_property = p.rowid"
			. " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty_extrafields AS pe ON pe.fk_object = p.rowid"
			. " WHERE pe.demo = 1";
		$resqll = $db->query($sqll);
		$this->assertTrue((bool) $resqll, 'The lot query must run: ' . $db->lasterror());
		$nblots = 0;
		if ($resqll) {
			$objl = $db->fetch_object($resqll);
			if ($objl) {
				$nblots = (int) $objl->nb;
			}
			$db->free($resqll);
		}
		$this->assertSame(0, $nblots, 'No lot of the demo case stays after the removal');
	}

	/**
	 * Step 37, the demo families of the rental chain (PLAN.md):
	 * the case covers the renters, the leases, the receipts with
	 * their payments, the meters, the rental charges and the
	 * calls of funds with their lines, the error report of the
	 * second call listing its conflict and its reconciliation
	 * gap, and the removals take every family away.
	 *
	 * @return void
	 */
	public function testDemoCaseCoversTheRentalFamilies()
	{
		global $conf, $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		// The case runs outside any wrapping transaction: the
		// payments of the chain open their own one.
		$democase = new ImmoDemoFiscal($db);
		$this->assertGreaterThanOrEqual(0, $democase->deleteAll(), 'The cleanup of the previous demo cases must run: ' . $democase->error);

		$sciid = $democase->createCase($user);
		$this->assertGreaterThan(0, $sciid, 'The demo case create must succeed: ' . $democase->error);

		// The markers of the rental families: two renters, two
		// leases, ten receipts (five fiscal, five of the chain),
		// the four payments of the paid receipts, the seven
		// meter readings and the four cost lines.
		$this->assertSame(2, $this->countDemoRows('ultimateimmo_immorenter'), 'The demo case marks its two renters');
		$this->assertSame(2, $this->countDemoRows('ultimateimmo_immorent'), 'The demo case marks its two leases');
		$this->assertSame(10, $this->countDemoRows('ultimateimmo_immoreceipt'), 'The demo case marks its five fiscal receipts and its five rental receipts');
		$this->assertSame(4, $this->countDemoRows('ultimateimmo_immopayment'), 'The demo case marks the payments of its four paid receipts');
		$this->assertSame(7, $this->countDemoRows('ultimateimmo_immocompteur'), 'The demo case marks its seven meter readings');
		$this->assertSame(4, $this->countDemoRows('ultimateimmo_immocost'), 'The demo case marks its two taxe fonciere lines and its two rental charges');

		// The rental receipts link to their lease and their
		// renter, the chain the quittance list reads.
		$this->assertSame(5, $this->countSqlRows(
			"SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoreceipt AS r"
			. " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immorent AS t ON t.rowid = r.fk_rent"
			. " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immorenter AS n ON n.rowid = r.fk_renter"
			. " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoreceipt_extrafields AS re ON re.fk_object = r.rowid"
			. " WHERE re.demo = 1"
		), 'The five rental receipts of the case link to their lease and their renter');

		// The three demo meter types of the dictionary and the
		// two annual meter costs of the demo year.
		$this->assertSame(3, $this->countSqlRows(
			"SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type"
			. " WHERE ref LIKE 'ULTIMATEIMMO-DEMO-CPT-TYPE-%'"
		), 'The demo case keeps its three meter types in the dictionary');
		$this->assertSame(2, $this->countSqlRows(
			"SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocompteur_cost AS c"
			. " INNER JOIN " . MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type AS t ON t.rowid = c.fk_immocompteur_type"
			. " WHERE t.ref LIKE 'ULTIMATEIMMO-DEMO-CPT-TYPE-%'"
		), 'The demo case carries the annual costs of its water and electricity types');

		// The two calls of funds on the copropriete and their
		// five lines.
		$this->assertSame(2, $this->countSqlRows(
			"SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall AS c"
			. " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty AS p ON p.rowid = c.fk_property"
			. " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty_extrafields AS pe ON pe.fk_object = p.rowid"
			. " WHERE pe.demo = 1 AND c.ref LIKE 'ULTIMATEIMMO-DEMO-APPEL-%'"
		), 'The demo case carries its two calls of funds on the copropriete');
		$this->assertSame(5, $this->countSqlRows(
			"SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall_line AS l"
			. " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall AS c ON c.rowid = l.fk_syndiccall"
			. " WHERE c.ref LIKE 'ULTIMATEIMMO-DEMO-APPEL-%'"
		), 'The two calls of funds carry their two and three lines');

		// The error report of the engine reads the lines stored
		// by the case: the first call stays clean, the second one
		// lists its classification conflict and its
		// reconciliation gap.
		$sqlcalls = "SELECT c.rowid AS rowid, c.ref AS ref, c.amount_invoiced AS invoiced"
			. " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall AS c"
			. " WHERE c.ref LIKE 'ULTIMATEIMMO-DEMO-APPEL-%' ORDER BY c.ref";
		$resqlcalls = $db->query($sqlcalls);
		$this->assertTrue((bool) $resqlcalls, 'The demo call query must run: ' . $db->lasterror());
		$democalls = array();
		if ($resqlcalls) {
			while ($objcall = $db->fetch_object($resqlcalls)) {
				$democalls[] = array(
					'rowid' => (int) $objcall->rowid,
					'ref' => (string) $objcall->ref,
					'invoiced' => (float) $objcall->invoiced
				);
			}
			$db->free($resqlcalls);
		}
		$this->assertCount(2, $democalls, 'The two demo calls of funds must read');
		foreach ($democalls as $democall) {
			$demolines = array();
			$sqllines = "SELECT l.label AS label, l.amount AS amount, l.syndic_class AS syndicclass,"
				. " l.module_class AS moduleclass, l.ai_proposal AS aiproposal, l.validated AS validated"
				. " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall_line AS l"
				. " WHERE l.fk_syndiccall = " . $democall['rowid'];
			$resqllines = $db->query($sqllines);
			$this->assertTrue((bool) $resqllines, 'The demo call line query must run: ' . $db->lasterror());
			if ($resqllines) {
				while ($objline = $db->fetch_object($resqllines)) {
					$demolines[] = array(
					'label' => (string) $objline->label,
					'amount' => (float) $objline->amount,
					'syndic_class' => (string) $objline->syndicclass,
					'module_class' => (string) $objline->moduleclass,
					'ai_proposal' => (string) $objline->aiproposal,
					'validated' => (bool) $objline->validated
				);
				}
				$db->free($resqllines);
			}
			$errors = ImmoSyndicClassification::errors($demolines, $democall['invoiced']);
			if ($democall['ref'] === 'ULTIMATEIMMO-DEMO-APPEL-1') {
				$this->assertSame(array(), $errors, 'The first call of funds carries no error');
			} else {
				$this->assertCount(2, $errors, 'The second call of funds carries its classification conflict and its reconciliation gap');
				$joined = '';
				foreach ($errors as $error) {
					$joined .= ' ' . $error;
				}
				$this->assertStringContainsString('conflicts with the designation', $joined, 'The honoraires line conflicts with its syndic classification');
				$this->assertStringContainsString('differs from the invoiced total', $joined, 'The stored total of the call differs from the invoiced one');
			}
		}

		// The removal of everything the case leaves: every demo
		// family follows, the orphan renters included.
		$this->assertSame(6, $democase->deleteAll(), 'The removal of the demo entries must delete the six owners of the case');
		$this->assertSame(0, $this->countDemoRows('ultimateimmo_immorenter'), 'No demo renter stays after the removal of the case');
		$this->assertSame(0, $this->countDemoRows('ultimateimmo_immorent'), 'No demo lease stays after the removal of the case');
		$this->assertSame(0, $this->countDemoRows('ultimateimmo_immopayment'), 'No demo payment stays after the removal of the case');
		$this->assertSame(0, $this->countDemoRows('ultimateimmo_immocompteur'), 'No demo meter stays after the removal of the case');
		$this->assertSame(0, $this->countSqlRows(
			"SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocompteur_cost AS c"
			. " INNER JOIN " . MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type AS t ON t.rowid = c.fk_immocompteur_type"
			. " WHERE t.ref LIKE 'ULTIMATEIMMO-DEMO-CPT-TYPE-%'"
		), 'No demo meter cost stays after the removal of the case');
		$this->assertSame(0, $this->countSqlRows(
			"SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall AS c"
			. " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty AS p ON p.rowid = c.fk_property"
			. " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty_extrafields AS pe ON pe.fk_object = p.rowid"
			. " WHERE pe.demo = 1 AND c.ref LIKE 'ULTIMATEIMMO-DEMO-APPEL-%'"
		), 'No demo call of funds stays after the removal of the case');
		$this->assertSame(0, $this->countSqlRows(
			"SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall_line AS l"
			. " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall AS c ON c.rowid = l.fk_syndiccall"
			. " WHERE c.ref LIKE 'ULTIMATEIMMO-DEMO-APPEL-%'"
		), 'No demo call of funds line stays after the removal of the case');
	}

	/**
	 * Step 19, the owner form bo review (TODO.md): the card reads
	 * its thirdparty and country fields as core selects, the free
	 * Societe text goes away for the linked thirdparty and the
	 * note fields leave the card forms for the Note tab.
	 *
	 * @return void
	 */
	public function testOwnerCardSelectorsReadCoreLists()
	{
		global $db;

		$object = new ImmoOwner($db);

		// The thirdparty selector renders through the core
		// selectForForms on both versions of the test matrix.
		$out = $object->showInputField($object->fields['fk_soc'], 'fk_soc', '');
		$this->assertStringContainsString('<select', $out, 'The thirdparty field must render as a select');
		$this->assertStringContainsString('name="fk_soc"', $out, 'The thirdparty select must post fk_soc');

		// The country selector reads the country dictionary.
		$out = $object->showInputField($object->fields['country_id'], 'country_id', '');
		$this->assertStringContainsString('<select', $out, 'The country field must render as a select');
		$this->assertStringContainsString('name="country_id"', $out, 'The country select must post country_id');
		$this->assertStringContainsString('France', $out, 'The country select must list the dictionary rows');

		// The Societe text and the note fields leave the card
		// forms: the company reads on the linked thirdparty, the
		// notes on the Note tab.
		$this->assertSame(0, (int) $object->fields['societe']['visible'], 'The societe text must stay off the card forms');
		$this->assertSame(0, (int) $object->fields['note_public']['visible'], 'The public note must stay off the card forms');
		$this->assertSame(0, (int) $object->fields['note_private']['visible'], 'The private note must stay off the card forms');
	}

	/**
	 * Step 21 (PLAN.md): the syndic calls of funds read under the
	 * property record. The tab of immopropertyPrepareHead points at
	 * property/syndiccall.php, and the fetchAll of the call class
	 * filters the calls of one property the way the tab page reads
	 * them.
	 *
	 * @return void
	 */
	public function testSyndicCallReadsUnderThePropertyRecord()
	{
		global $db;

		dol_include_once('/ultimateimmo/lib/immoproperty.lib.php');

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Wipe the leftovers of a previous run, the lines first:
		// they point at the marker calls.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall_line"
			. " WHERE fk_syndiccall IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%')";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous call lines must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous calls must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous properties must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous owners must run: ' . $db->lasterror());

		// One owner, two properties: every property carries its own
		// calls, the tab of one record never reads the calls of
		// another.
		$owner = new ImmoOwner($db);
		$owner->ref = $marker . '-SYNDIC-OWNER';
		$owner->civility_id = 3;
		$owner->firstname = 'Syndic';
		$owner->lastname = $marker . ' Proprietaire';
		$owner->email = strtolower($marker) . '-syndic-owner@example.com';
		$owner->address = '1 rue du Test';
		$owner->zip = '75001';
		$owner->town = 'Paris';
		$owner->status = 1;
		$ownerid = $owner->create($user);
		$this->assertGreaterThan(0, $ownerid, 'The owner create must succeed: ' . $owner->error . join(',', $owner->errors));
		$ownerid = (int) $ownerid;

		$propertyids = array();
		foreach (array('A', 'B') as $suffix) {
			$record = new ImmoProperty($db);
			$record->ref = $marker . '-SYNDIC-BIEN-' . $suffix;
			$record->label = $marker . ' Bien syndic ' . $suffix;
			$record->fk_owner = $ownerid;
			$record->property_type_id = 1;
			$record->address = '1 rue du Test';
			$record->zip = '75001';
			$record->town = 'Paris';
			$record->status = 1;
			$propertyid = $record->create($user);
			$this->assertGreaterThan(0, $propertyid, 'The property create must succeed: ' . $record->error . join(',', $record->errors));
			$propertyids[$suffix] = (int) $propertyid;
		}

		// One call of funds on every property.
		$callids = array();
		foreach (array('A', 'B') as $suffix) {
			$call = new ImmoSyndicCall($db);
			$call->ref = $marker . '-SYNDIC-CALL-' . $suffix;
			$call->label = $marker . ' Appel ' . $suffix;
			$call->fk_property = $propertyids[$suffix];
			$call->date_call = dol_mktime(0, 0, 0, 4, 1, 2026);
			$call->status = 1;
			$callid = $call->create($user);
			$this->assertGreaterThan(0, $callid, 'The call of funds create must succeed: ' . $call->error . join(',', $call->errors));
			$callids[$suffix] = (int) $callid;
		}

		// The read of the tab page: the fetchAll of the call class
		// with the property filter returns the calls of this
		// property only.
		$callobj = new ImmoSyndicCall($db);
		$calls = $callobj->fetchAll('DESC', 't.date_call', 0, 0, array('t.fk_property' => $propertyids['A']));
		$this->assertIsArray($calls, 'The call fetchAll must return an array');
		$this->assertCount(1, $calls, 'The property filter must read the one call of the property A');
		$readcall = reset($calls);
		$this->assertSame($callids['A'], (int) $readcall->id, 'The filtered call must be the call of the property A');

		// The tab of the property record: the syndic calls read
		// next to the spreading tab, on a fetched record the way
		// the pages of the record read the head.
		$check = new ImmoProperty($db);
		$this->assertGreaterThan(0, $check->fetch($propertyids['A']), 'The property must be fetched back');
		$head = immopropertyPrepareHead($check);
		$tab = null;
		foreach ($head as $headentry) {
			if ($headentry[2] === 'syndiccall') {
				$tab = $headentry;
				break;
			}
		}
		$this->assertNotNull($tab, 'The property head must carry the syndiccall tab');
		$this->assertStringContainsString('/property/syndiccall.php', $tab[0], 'The syndiccall tab must point at property/syndiccall.php');
		$this->assertStringContainsString('?id=' . $propertyids['A'], $tab[0], 'The syndiccall tab must carry the property id');

		$db->rollback();
	}

	/**
	 * Step 32 (PLAN.md): the copropriete shares of the owner read
	 * under its record. The memberships query returns the owners
	 * of the properties that carry a lot of the owner (the SCI of
	 * an associe), the associes query the owners that carry a lot
	 * on its own properties.
	 *
	 * @return void
	 */
	public function testOwnerReadsItsCoproprieteShares()
	{
		global $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Wipe the leftovers of a previous run: the lots first,
		// they point at the marker properties, then the properties
		// and the owners.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocoprolot"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous lots must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous properties must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous owners must run: ' . $db->lasterror());

		// The SCI of the copropriete, one associe and one owner
		// without any lot.
		$ownerids = array();
		foreach (array('SCI' => 'Sci', 'ASSOCIE' => 'Associe', 'PLAIN' => 'Sans lot') as $suffix => $lastname) {
			$owner = new ImmoOwner($db);
			$owner->ref = $marker . '-SHARES-OWNER-' . $suffix;
			$owner->civility_id = 3;
			$owner->firstname = 'Copropriete';
			$owner->lastname = $marker . ' ' . $lastname;
			$owner->email = strtolower($marker) . '-shares-owner-' . strtolower($suffix) . '@example.com';
			$owner->address = '1 rue du Test';
			$owner->zip = '75001';
			$owner->town = 'Paris';
			$owner->status = 1;
			$ownerid = $owner->create($user);
			$this->assertGreaterThan(0, $ownerid, 'The owner create must succeed: ' . $owner->error . join(',', $owner->errors));
			$ownerids[$suffix] = (int) $ownerid;
		}

		// The property of the SCI: the copropriete.
		$property = new ImmoProperty($db);
		$property->ref = $marker . '-SHARES-BIEN';
		$property->label = $marker . ' Bien shares';
		$property->fk_owner = $ownerids['SCI'];
		$property->property_type_id = 1;
		$property->address = '1 rue du Test';
		$property->zip = '75001';
		$property->town = 'Paris';
		$property->status = 1;
		$propertyid = $property->create($user);
		$this->assertGreaterThan(0, $propertyid, 'The property create must succeed: ' . $property->error . join(',', $property->errors));
		$propertyid = (int) $propertyid;

		// The lot of the associe, 600 of the 1000 tantiemes, and
		// the lot of the SCI on its own property, 400.
		$shares = array('SCI' => 400, 'ASSOCIE' => 600);
		foreach ($shares as $suffix => $tantiemes) {
			$lot = new ImmoCoproLot($db);
			$lot->ref = $marker . '-SHARES-LOT-' . $suffix;
			$lot->label = $marker . ' Lot shares ' . $suffix;
			$lot->fk_property = $propertyid;
			$lot->fk_owner = $ownerids[$suffix];
			$lot->tantiemes = $tantiemes;
			$lot->status = 1;
			$lotid = $lot->create($user);
			$this->assertGreaterThan(0, $lotid, 'The lot create must succeed: ' . $lot->error . join(',', $lot->errors));
		}

		// The memberships of the associe: the SCI with its
		// property and the 600 of the 1000 tantiemes.
		$associe = new ImmoOwner($db);
		$this->assertGreaterThan(0, $associe->fetch($ownerids['ASSOCIE']), 'The associe owner must be fetched back');
		$memberships = $associe->fetchMemberships();
		$this->assertIsArray($memberships, 'The memberships query must return an array');
		$this->assertCount(1, $memberships, 'The associe owner must read its one membership');
		$this->assertSame($ownerids['SCI'], (int) $memberships[0]['coid'], 'The membership must read the SCI owner of the property');
		$this->assertSame($propertyid, (int) $memberships[0]['propertyid'], 'The membership must read the property of the lot');
		$this->assertSame(600, (int) $memberships[0]['tantiemes'], 'The membership must read the tantiemes of the lot');
		$this->assertSame(1000, (int) $memberships[0]['totaltantiemes'], 'The membership must read the tantiemes of the copropriete');

		// The SCI never reads its own lot as a membership.
		$sci = new ImmoOwner($db);
		$this->assertGreaterThan(0, $sci->fetch($ownerids['SCI']), 'The SCI owner must be fetched back');
		$scimemberships = $sci->fetchMemberships();
		$this->assertIsArray($scimemberships, 'The memberships query of the SCI must return an array');
		$this->assertCount(0, $scimemberships, 'The SCI must never read its own lot as a membership');

		// The owner without any lot reads no membership.
		$plain = new ImmoOwner($db);
		$this->assertGreaterThan(0, $plain->fetch($ownerids['PLAIN']), 'The plain owner must be fetched back');
		$this->assertCount(0, $plain->fetchMemberships(), 'The owner without any lot must read no membership');

		// The associes of the SCI: the associe owner with its
		// lot, never the lot of the SCI itself.
		$associes = $sci->fetchAssociates();
		$this->assertIsArray($associes, 'The associes query must return an array');
		$this->assertCount(1, $associes, 'The SCI must read its one associe');
		$this->assertSame($ownerids['ASSOCIE'], (int) $associes[0]['associeid'], 'The associe share must read the associe owner');
		$this->assertSame(600, (int) $associes[0]['tantiemes'], 'The associe share must read the tantiemes of the lot');
		$this->assertSame(1000, (int) $associes[0]['totaltantiemes'], 'The associe share must read the tantiemes of the copropriete');

		$db->rollback();
	}

	/**
	 * Step 42 (PLAN.md): the owner card reads its buildings and its
	 * renters. The owner class answers the two lists the card
	 * prints above its latest events: the buildings of the
	 * properties it owns and the renter records carrying it.
	 *
	 * @return void
	 */
	public function testOwnerReadsItsBuildingsAndRenters()
	{
		global $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// Wipe the leftovers of a previous run: the buildings and
		// the renters first, then the properties and the owners.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_building"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous buildings must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immorent"
			. " WHERE fk_renter IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immorenter WHERE ref LIKE '" . $db->escape($marker) . "%%')";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous leases must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immorenter"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous renters must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty"
			. " WHERE label LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous properties must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous owners must run: ' . $db->lasterror());

		// The owner of the case and the owner without any record.
		$ownerids = array();
		foreach (array('CARDS' => 'Cartes', 'EMPTY' => 'Sans record') as $suffix => $lastname) {
			$owner = new ImmoOwner($db);
			$owner->ref = $marker . '-CARDS-OWNER-' . $suffix;
			$owner->civility_id = 3;
			$owner->firstname = 'Fiches';
			$owner->lastname = $marker . ' ' . $lastname;
			$owner->email = strtolower($marker) . '-cards-owner-' . strtolower($suffix) . '@example.com';
			$owner->status = 1;
			$ownerid = $owner->create($user);
			$this->assertGreaterThan(0, $ownerid, 'The owner create must succeed: ' . $owner->error . join(',', $owner->errors));
			$ownerids[$suffix] = (int) $ownerid;
		}

		// The property of the owner and its building.
		$property = new ImmoProperty($db);
		$property->ref = $marker . '-CARDS-BIEN';
		$property->label = $marker . ' Bien cartes';
		$property->fk_owner = $ownerids['CARDS'];
		$property->property_type_id = 1;
		$property->address = '1 rue du Test';
		$property->zip = '75001';
		$property->town = 'Paris';
		$property->status = 1;
		$propertyid = $property->create($user);
		$this->assertGreaterThan(0, $propertyid, 'The property create must succeed: ' . $property->error . join(',', $property->errors));
		$propertyid = (int) $propertyid;

		$building = new ImmoBuilding($db);
		$building->label = $marker . ' Batiment cartes';
		$building->fk_property = $propertyid;
		$buildingid = $building->create($user);
		$this->assertGreaterThan(0, $buildingid, 'The building create must succeed: ' . $building->error . join(',', $building->errors));
		$buildingid = (int) $buildingid;

		// The renter of the owner and the renter of nobody.
		$renter = new ImmoRenter($db);
		$renter->ref = $marker . '-CARDS-RENTER';
		$renter->civility_id = 3;
		$renter->birth = 631152000;
		$renter->firstname = 'Prenom';
		$renter->lastname = $marker . ' Locataire cartes';
		$renter->email = strtolower($marker) . '-cards-renter@example.com';
		$renter->status = 1;
		$renterid = $renter->create($user);
		$this->assertGreaterThan(0, $renterid, 'The renter create must succeed: ' . $renter->error . join(',', $renter->errors));

		// The lease links the renter to the property and the
		// owner: the renters of the owner read through the
		// rentals, the fk_owner column of the renter reading
		// enabled 0, the generic layer never storing it.
		$resql = $db->query("SELECT rowid FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_immorent_type WHERE active = 1 ORDER BY rowid LIMIT 1");
		$obj = $resql ? $db->fetch_object($resql) : null;
		$this->assertNotNull($obj, 'The lease type dictionary must hold an active row (the activation seed records one)');
		$cardrent = new ImmoRent($db);
		$cardrent->fk_property = $propertyid;
		$cardrent->fk_owner = $ownerids['CARDS'];
		$cardrent->fk_renter = (int) $renterid;
		$cardrent->location_type_id = (int) $obj->rowid;
		$cardrent->rentamount = '650.00';
		$cardrent->chargesamount = '45.00';
		$cardrent->totalamount = '695.00';
		$cardrent->date_start = dol_mktime(12, 0, 0, 1, 1, 2026);
		$cardrent->date_end = dol_mktime(12, 0, 0, 12, 31, 2026);
		$cardrent->status = 1;
		$cardrentid = $cardrent->create($user);
		$this->assertGreaterThan(0, $cardrentid, 'The lease create must succeed: ' . $cardrent->error . join(',', $cardrent->errors));

		// The buildings of the owner: the one building of its
		// property, never a building of another owner.
		$cardowner = new ImmoOwner($db);
		$this->assertGreaterThan(0, $cardowner->fetch($ownerids['CARDS']), 'The owner must be fetched back');
		$ownerbuildings = $cardowner->fetchBuildings();
		$this->assertIsArray($ownerbuildings, 'The buildings query must return an array');
		$this->assertCount(1, $ownerbuildings, 'The owner must read its one building');
		$this->assertSame($buildingid, (int) $ownerbuildings[0]['buildingid'], 'The building row must read the building of the property');
		$this->assertSame($propertyid, (int) $ownerbuildings[0]['propertyid'], 'The building row must read the property of the building');

		// The renters of the owner: the renter carrying it.
		$ownerrenters = $cardowner->fetchRenters();
		$this->assertIsArray($ownerrenters, 'The renters query must return an array');
		$this->assertCount(1, $ownerrenters, 'The owner must read its one renter');
		$this->assertSame((int) $renterid, (int) $ownerrenters[0]['renterid'], 'The renter row must read the renter of the owner');
		$this->assertSame('Prenom ' . $marker . ' Locataire cartes', (string) $ownerrenters[0]['rentername'], 'The renter row must read the name of the renter');

		// The owner without any record reads empty lists.
		$emptyowner = new ImmoOwner($db);
		$this->assertGreaterThan(0, $emptyowner->fetch($ownerids['EMPTY']), 'The empty owner must be fetched back');
		$this->assertCount(0, $emptyowner->fetchBuildings(), 'The owner without any building must read no building');
		$this->assertCount(0, $emptyowner->fetchRenters(), 'The owner without any renter must read no renter');

		$db->rollback();
	}

	/**
	 * Step 42 (PLAN.md): the renter card reads its rental context.
	 * The renter class answers the lists the card prints in its
	 * right column: the buildings of the leased property, the
	 * latest receipts and payments, the account sums and the
	 * meters of the dwelling, a renter without a lease reading
	 * empty lists and zero sums.
	 *
	 * @return void
	 */
	public function testRenterReadsItsRentalContext()
	{
		global $conf, $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		// The payment create of the module opens its own
		// transaction (the same reason the demo case never runs
		// inside a wrapping one), so this case cleans its rows
		// by its marker instead of rolling a transaction back.
		$cleanups = array(
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immopayment WHERE num_payment LIKE '" . $db->escape($marker) . "%%'",
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoreceipt WHERE ref LIKE '" . $db->escape($marker) . "%%'",
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocompteur WHERE label LIKE '" . $db->escape($marker) . "%%'",
			"DELETE FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type WHERE ref LIKE '" . $db->escape($marker) . "%%'",
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immorent WHERE fk_renter IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immorenter WHERE ref LIKE '" . $db->escape($marker) . "%%')",
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immorenter WHERE ref LIKE '" . $db->escape($marker) . "%%'",
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_building WHERE label LIKE '" . $db->escape($marker) . "%%'",
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty WHERE label LIKE '" . $db->escape($marker) . "%%'",
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner WHERE ref LIKE '" . $db->escape($marker) . "%%'"
		);
		foreach ($cleanups as $sqlw) {
			$this->assertTrue((bool) $db->query($sqlw), 'The cleanup must run: ' . $db->lasterror());
		}

		// The owner, its property and the building of the lease.
		$owner = new ImmoOwner($db);
		$owner->ref = $marker . '-CONTEXT-OWNER';
		$owner->civility_id = 3;
		$owner->firstname = 'Contexte';
		$owner->lastname = $marker . ' Proprietaire';
		$owner->email = strtolower($marker) . '-context-owner@example.com';
		$owner->status = 1;
		$ownerid = $owner->create($user);
		$this->assertGreaterThan(0, $ownerid, 'The owner create must succeed: ' . $owner->error . join(',', $owner->errors));
		$ownerid = (int) $ownerid;

		$property = new ImmoProperty($db);
		$property->ref = $marker . '-CONTEXT-BIEN';
		$property->label = $marker . ' Bien contexte';
		$property->fk_owner = $ownerid;
		$property->property_type_id = 1;
		$property->address = '1 rue du Test';
		$property->zip = '75001';
		$property->town = 'Paris';
		$property->status = 1;
		$propertyid = $property->create($user);
		$this->assertGreaterThan(0, $propertyid, 'The property create must succeed: ' . $property->error . join(',', $property->errors));
		$propertyid = (int) $propertyid;

		$building = new ImmoBuilding($db);
		$building->label = $marker . ' Batiment contexte';
		$building->fk_property = $propertyid;
		$buildingid = $building->create($user);
		$this->assertGreaterThan(0, $buildingid, 'The building create must succeed: ' . $building->error . join(',', $building->errors));
		$buildingid = (int) $buildingid;

		// The renter of the case, without any thirdparty: the
		// card of a renter without societe answers its page.
		$renter = new ImmoRenter($db);
		$renter->ref = $marker . '-CONTEXT-RENTER';
		$renter->civility_id = 3;
		$renter->birth = 631152000;
		$renter->firstname = 'Prenom';
		$renter->lastname = $marker . ' Locataire contexte';
		$renter->email = strtolower($marker) . '-context-renter@example.com';
		$renter->status = 1;
		$renterid = $renter->create($user);
		$this->assertGreaterThan(0, $renterid, 'The renter create must succeed: ' . $renter->error . join(',', $renter->errors));
		$renterid = (int) $renterid;

		// The lease of the renter, on the property of the owner.
		$resql = $db->query("SELECT rowid FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_immorent_type WHERE active = 1 ORDER BY rowid LIMIT 1");
		$obj = $resql ? $db->fetch_object($resql) : null;
		$this->assertNotNull($obj, 'The lease type dictionary must hold an active row (the activation seed records one)');
		$renttypeid = (int) $obj->rowid;

		$rent = new ImmoRent($db);
		$rent->fk_property = $propertyid;
		$rent->fk_owner = $ownerid;
		$rent->fk_renter = $renterid;
		$rent->location_type_id = $renttypeid;
		$rent->rentamount = '650.00';
		$rent->chargesamount = '45.00';
		$rent->totalamount = '695.00';
		$rent->deposit = '650.00';
		$rent->date_start = dol_mktime(12, 0, 0, 1, 1, 2026);
		$rent->date_end = dol_mktime(12, 0, 0, 12, 31, 2026);
		$rent->status = 1;
		$rentid = $rent->create($user);
		$this->assertGreaterThan(0, $rentid, 'The lease create must succeed: ' . $rent->error . join(',', $rent->errors));
		$rentid = (int) $rentid;

		// The lease carries the renter (its fk_renter row), the
		// fk_rent column of the renter reading enabled 0, the
		// generic layer never storing it: the context of the
		// renter reads through the lease rows.

		// Five receipts of the lease, one per month of the first
		// half of 2026, and four payments covering the first four.
		$receiptids = array();
		for ($i = 1; $i <= 5; $i++) {
			$receipt = new ImmoReceipt($db);
			$receipt->ref = $marker . '-CONTEXT-RECEIPT-' . $i;
			$receipt->label = $marker . ' Quittance contexte ' . $i;
			$receipt->fk_property = $propertyid;
			$receipt->fk_owner = $ownerid;
			$receipt->fk_rent = $rentid;
			$receipt->fk_renter = $renterid;
			$receipt->date_echeance = dol_mktime(12, 0, 0, $i, 5, 2026);
			$receipt->rentamount = '650.00';
			$receipt->chargesamount = '45.00';
			$receipt->paye = 1;
			$receiptid = $receipt->create($user);
			$this->assertGreaterThan(0, $receiptid, 'The receipt create must succeed: ' . $receipt->error . join(',', $receipt->errors));
			$receiptids[$i] = (int) $receiptid;
		}

		$resql = $db->query("SELECT p.id AS rowid FROM " . MAIN_DB_PREFIX . "c_paiement AS p WHERE p.code = 'VIR' AND p.active = 1");
		$obj = $resql ? $db->fetch_object($resql) : null;
		$modeid = $obj ? (int) $obj->rowid : 0;

		for ($i = 1; $i <= 4; $i++) {
			$payment = new ImmoPayment($db);
			$payment->fk_receipt = $receiptids[$i];
			$payment->fk_rent = $rentid;
			$payment->fk_renter = $renterid;
			$payment->fk_property = $propertyid;
			$payment->fk_owner = $ownerid;
			$payment->date_payment = dol_mktime(12, 0, 0, $i + 1, 5, 2026);
			$payment->amount = '695.00';
			$payment->amounts = array($receiptids[$i] => 695.0);
			$payment->fk_mode_reglement = $modeid;
			$payment->num_payment = $marker . '-TRANSFER-' . $i;
			$paymentid = $payment->create($user);
			$this->assertGreaterThan(0, $paymentid, 'The payment create must succeed: ' . $payment->error . join(',', $payment->errors));
		}

		// The meter of the property with its statement.
		$resql = $db->query("SELECT rowid FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type WHERE active = 1 ORDER BY rowid LIMIT 1");
		$obj = $resql ? $db->fetch_object($resql) : null;
		if ($obj) {
			$mimetypeid = (int) $obj->rowid;
		} else {
			$this->assertTrue((bool) $db->query(
				"INSERT INTO " . MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type (ref, entity, label, active)"
				. " VALUES ('" . $db->escape($marker) . "-TYPE', " . (int) $conf->entity . ", '" . $db->escape($marker) . " Type compteur contexte', 1)"
			), 'The meter type create must run: ' . $db->lasterror());
			$mimetypeid = (int) $db->last_insert_id(MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type");
		}

		$compteur = new ImmoCompteur($db);
		$compteur->ref = $marker . '-CONTEXT-CPT';
		$compteur->compteur_type_id = $mimetypeid;
		$compteur->label = $marker . ' Compteur contexte';
		$compteur->fk_immoproperty = $propertyid;
		$compteur->date_relever = dol_mktime(12, 0, 0, 1, 31, 2026);
		$compteur->qty = 123.45;
		$compteurid = $compteur->create($user);
		$this->assertGreaterThan(0, $compteurid, 'The meter create must succeed: ' . $compteur->error . join(',', $compteur->errors));
		$compteurid = (int) $compteurid;

		// The rental context of the renter.
		$context = new ImmoRenter($db);
		$this->assertGreaterThan(0, $context->fetch($renterid), 'The renter must be fetched back');

		$contextbuildings = $context->fetchRentBuildings();
		$this->assertIsArray($contextbuildings, 'The buildings query must return an array');
		$this->assertCount(1, $contextbuildings, 'The renter must read the one building of its lease');
		$this->assertSame($buildingid, (int) $contextbuildings[0]['buildingid'], 'The building row must read the building of the leased property');

		$contextreceipts = $context->fetchLastReceipts(4);
		$this->assertCount(4, $contextreceipts, 'The renter must read its four latest receipts');
		$this->assertInstanceOf('ImmoReceipt', $contextreceipts[0], 'The latest receipt must be a receipt object');
		$this->assertSame($marker . '-CONTEXT-RECEIPT-5', (string) $contextreceipts[0]->ref, 'The latest receipt must read the most recent echeance first');
		$this->assertCount(5, $context->fetchLastReceipts(10), 'The renter must read its five receipts without the limit of the card');

		$contextpayments = $context->fetchLastPayments(4);
		$this->assertCount(4, $contextpayments, 'The renter must read its four latest payments');
		$this->assertInstanceOf('ImmoPayment', $contextpayments[0], 'The latest payment must be a payment object');

		$contexttotals = $context->getAccountTotals();
		$this->assertIsArray($contexttotals, 'The account sums must return an array');
		$this->assertEqualsWithDelta(3475.0, (float) $contexttotals['receipts'], 0.001, 'The account must sum the five receipts');
		$this->assertEqualsWithDelta(225.0, (float) $contexttotals['charges'], 0.001, 'The account must sum the charges of the receipts');
		$this->assertEqualsWithDelta(2780.0, (float) $contexttotals['payments'], 0.001, 'The account must sum the four payments');

		$contextcompteurs = $context->fetchRentCompteurs();
		$this->assertIsArray($contextcompteurs, 'The meters query must return an array');
		$this->assertCount(1, $contextcompteurs, 'The renter must read the one meter of its lease');
		$this->assertSame($compteurid, (int) $contextcompteurs[0]['compteurid'], 'The meter row must read the meter of the leased property');
		$this->assertEqualsWithDelta(123.45, (float) $contextcompteurs[0]['qty'], 0.001, 'The meter row must read the statement of the meter');

		// The renter without any lease reads empty lists and zero
		// sums, the way the card of a fresh record does.
		$free = new ImmoRenter($db);
		$free->ref = $marker . '-CONTEXT-FREE';
		$free->civility_id = 3;
		$free->birth = 631152000;
		$free->firstname = 'Libre';
		$free->lastname = $marker . ' Sans bail';
		$free->email = strtolower($marker) . '-context-free@example.com';
		$free->status = 1;
		$freerenterid = $free->create($user);
		$this->assertGreaterThan(0, $freerenterid, 'The free renter create must succeed: ' . $free->error . join(',', $free->errors));

		$freecountext = new ImmoRenter($db);
		$this->assertGreaterThan(0, $freecountext->fetch((int) $freerenterid), 'The free renter must be fetched back');
		$this->assertCount(0, $freecountext->fetchRentBuildings(), 'The renter without a lease must read no building');
		$this->assertCount(0, $freecountext->fetchLastReceipts(), 'The renter without a lease must read no receipt');
		$this->assertCount(0, $freecountext->fetchLastPayments(), 'The renter without a lease must read no payment');
		$this->assertCount(0, $freecountext->fetchRentCompteurs(), 'The renter without a lease must read no meter');
		$freetotals = $freecountext->getAccountTotals();
		$this->assertEqualsWithDelta(0.0, (float) $freetotals['receipts'], 0.001, 'The account of a renter without a lease must sum zero');
		$this->assertEqualsWithDelta(0.0, (float) $freetotals['payments'], 0.001, 'The payments of a renter without a lease must sum zero');

		// The case leaves nothing behind: the same cleanup runs
		// again, the payment create of the module commits on its
		// own.
		foreach ($cleanups as $sqlw) {
			$this->assertTrue((bool) $db->query($sqlw), 'The cleanup after the case must run: ' . $db->lasterror());
		}
	}

	/**
	 * Step 43 (PLAN.md): a counter row carries its own serial
	 * number, its localisation and the source of its reading
	 * value. The generic layer stores and reads the three
	 * columns of the meter table the way it stores the other
	 * fields, a meter without them keeping null values.
	 *
	 * @return void
	 */
	public function testCompteurCarriesItsOwnNumberAndReadingSource()
	{
		global $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		// The meter type of the reading: the dictionary holds the
		// active row of the activation seed, the case reads it
		// without writing anything of the dictionary.
		$resql = $db->query("SELECT rowid FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type WHERE active = 1 ORDER BY rowid LIMIT 1");
		$obj = $resql ? $db->fetch_object($resql) : null;
		$this->assertNotNull($obj, 'The meter type dictionary must hold an active row (the activation seed records one)');
		$mimetypeid = (int) $obj->rowid;

		// The meter with its own serial number, its localisation
		// and the tenant reading as the source of its value.
		$compteur = new ImmoCompteur($db);
		$compteur->ref = $marker . '-METER-CPT';
		$compteur->compteur_type_id = $mimetypeid;
		$compteur->label = $marker . ' Compteur numero propre';
		$compteur->num_compteur = 'SER-123456';
		$compteur->localisation = 'Cuisine, sous evier';
		$compteur->source = 2;
		$compteur->date_relever = dol_mktime(12, 0, 0, 2, 15, 2026);
		$compteur->qty = 456.78;
		$compteurid = $compteur->create($user);
		$this->assertGreaterThan(0, $compteurid, 'The meter create must succeed: ' . $compteur->error . join(',', $compteur->errors));
		$compteurid = (int) $compteurid;

		// The generic layer reads the three columns back.
		$read = new ImmoCompteur($db);
		$this->assertGreaterThan(0, $read->fetch($compteurid), 'The meter must be fetched back');
		$this->assertSame('SER-123456', (string) $read->num_compteur, 'The meter must read its own serial number');
		$this->assertSame('Cuisine, sous evier', (string) $read->localisation, 'The meter must read its localisation');
		$this->assertSame(2, (int) $read->source, 'The meter must read the source of its reading value');

		// A meter without the three columns keeps null values,
		// the sql columns carrying no default.
		$plain = new ImmoCompteur($db);
		$plain->ref = $marker . '-METER-PLAIN';
		$plain->compteur_type_id = $mimetypeid;
		$plain->label = $marker . ' Compteur sans numero';
		$plain->date_relever = dol_mktime(12, 0, 0, 2, 16, 2026);
		$plain->qty = 1.5;
		$plainid = $plain->create($user);
		$this->assertGreaterThan(0, $plainid, 'The plain meter create must succeed: ' . $plain->error . join(',', $plain->errors));
		$plainread = new ImmoCompteur($db);
		$this->assertGreaterThan(0, $plainread->fetch((int) $plainid), 'The plain meter must be fetched back');
		$this->assertNull($plainread->num_compteur, 'The plain meter must read no serial number');
		$this->assertNull($plainread->localisation, 'The plain meter must read no localisation');
		$this->assertNull($plainread->source, 'The plain meter must read no source');

		$db->rollback();
	}

	/**
	 * Step 21 (PLAN.md): the left menu of the module regroups under
	 * its families. The descriptor carries one family per working
	 * domain, the syndic entries read under the copropriete family
	 * and the fiscal data records under the fiscalite family.
	 * Step 31 (PLAN.md): the families read in the hierarchical
	 * order of the rental work, and the dictionaries read as the
	 * setup tab of the module.
	 *
	 * @return void
	 */
	public function testLeftMenuRegroupsUnderItsFamilies()
	{
		global $db;

		dol_include_once('/ultimateimmo/core/modules/modUltimateimmo.class.php');
		dol_include_once('/ultimateimmo/lib/ultimateimmo.lib.php');

		$mod = new modUltimateimmo($db);
		$this->assertNotEmpty($mod->menu, 'The descriptor must declare its menu entries');

		// The map of every entry: its titre reads its fk_menu.
		$map = array();
		$families = 0;
		foreach ($mod->menu as $menuentry) {
			$map[$menuentry['titre']] = $menuentry['fk_menu'];
			if ($menuentry['fk_menu'] === 'fk_mainmenu=properties' && $menuentry['leftmenu'] !== '') {
				$families++;
			}
		}

		// One family per working domain of the module.
		$this->assertSame(11, $families, 'The left menu must carry its 11 families');

		// The syndic calls of funds read under the copropriete
		// family.
		$expectedcopro = array('MenuNewImmoCoproLot', 'MenuImmoSyndicCall', 'MenuNewImmoSyndicCall', 'MenuImmoSyndicCallReport', 'ImmoSyndicCallStats');
		foreach ($expectedcopro as $titre) {
			$this->assertSame('fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocopro', $map[$titre], 'The entry ' . $titre . ' must read under the copropriete family');
		}

		// The fiscal data records read under the fiscalite family.
		$expectedfiscal = array('MenuStatisticsResult', 'MenuImmoLotFiscal', 'MenuImmoLoan', 'MenuImmoPropertyAmort', 'MenuImmoPropertyTransfer', 'MenuImmoMeubleStatement', 'MenuImmoScpi', 'MenuImmoValuation', 'ImmoFiscalDemoTitle', 'ImmoDataTitle');
		foreach ($expectedfiscal as $titre) {
			$this->assertSame('fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex', $map[$titre], 'The entry ' . $titre . ' must read under the fiscalite family');
		}

		// The repartition of the charges reads under the costs.
		$this->assertSame('fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocost', $map['MenuSpreadCharges'], 'The repartition entry must read under the costs family');

		// Step 31: the families read in the hierarchical order of
		// the rental work, the position of every family head the
		// ordering input of the left menu.
		$expectedorder = array(
			'MenuImmoOwner', 'MenuImmoProperty', 'MenuImmoCopro', 'MenuImmoRent',
			'MenuImmoRenter', 'MenuListImmoReceipt', 'MenuImmoPayment', 'MenuListImmoCost',
			'MenuImmoCompteur', 'MenuImmoFiscal', 'MenuImmoSetup'
		);
		$familypositions = array();
		$familyurls = array();
		foreach ($mod->menu as $menuentry) {
			if ($menuentry['fk_menu'] === 'fk_mainmenu=properties' && $menuentry['leftmenu'] !== '') {
				$familypositions[$menuentry['titre']] = (int) $menuentry['position'];
				$familyurls[$menuentry['titre']] = $menuentry['url'];
			}
		}
		asort($familypositions);
		$this->assertSame($expectedorder, array_keys($familypositions), 'The families must read in the hierarchical order of the rental work');

		// The setup family reads last and opens the dictionaries
		// page.
		$this->assertSame('/ultimateimmo/dict.php', $familyurls['MenuImmoSetup'], 'The setup family must open the dictionaries page');

		// The dictionaries read as a tab of the module setup.
		$adminhead = ultimateimmoAdminPrepareHead();
		$dicttab = null;
		foreach ($adminhead as $tab) {
			if ($tab[2] === 'dict') {
				$dicttab = $tab;
			}
		}
		$this->assertNotNull($dicttab, 'The admin head must carry the dictionaries tab');
		$this->assertStringContainsString('/ultimateimmo/dict.php', $dicttab[0], 'The dictionaries tab must point at the dictionaries page');
	}

	/**
	 * Step 22 (PLAN.md): the declarations read under the owner
	 * record. The tab of immoownerPrepareHead points at the
	 * declarations page of the fiscalite family, preselected on the
	 * record the way the property head carries the syndic calls.
	 *
	 * @return void
	 */
	public function testDeclarationsReadUnderTheOwnerRecord()
	{
		global $db;

		dol_include_once('/ultimateimmo/lib/immoowner.lib.php');

		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner"
			. " WHERE ref LIKE '" . $db->escape($marker) . "-DECL-%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous owners must run: ' . $db->lasterror());

		$owner = new ImmoOwner($db);
		$owner->ref = $marker . '-DECL-OWNER';
		$owner->civility_id = 3;
		$owner->firstname = 'Declarations';
		$owner->lastname = $marker . ' Proprietaire';
		$owner->email = strtolower($marker) . '-decl-owner@example.com';
		$owner->address = '1 rue du Test';
		$owner->zip = '75001';
		$owner->town = 'Paris';
		$owner->status = 1;
		$ownerid = $owner->create($user);
		$this->assertGreaterThan(0, $ownerid, 'The owner create must succeed: ' . $owner->error . join(',', $owner->errors));
		$ownerid = (int) $ownerid;

		$check = new ImmoOwner($db);
		$this->assertGreaterThan(0, $check->fetch($ownerid), 'The owner must be fetched back');
		$head = immoownerPrepareHead($check);
		$tab = null;
		foreach ($head as $headentry) {
			if ($headentry[2] === 'declarations') {
				$tab = $headentry;
				break;
			}
		}
		$this->assertNotNull($tab, 'The owner head must carry the declarations tab');
		$this->assertStringContainsString('/fiscal/immodeclarations.php', $tab[0], 'The declarations tab must point at the declarations page');
		$this->assertStringContainsString('fk_owner=' . $ownerid, $tab[0], 'The declarations tab must carry the owner id');

		$db->rollback();
	}

	/**
	 * Step 22 (PLAN.md): the rows of a declaration cite their sources
	 * and the tab rows read the same through the page and the
	 * exports, the IFI through the stored snapshot and the furnished
	 * through the meuble figures.
	 *
	 * @return void
	 */
	public function testDeclarationRowsCarryTheirSources()
	{
		$profile = ImmoFiscalProfile::load(2025);
		$this->assertIsArray($profile, 'The 2025 profile must load for the declaration rows');

		$figures = array(
			'rents' => 10000.0,
			'rented_properties' => 2,
			'categories' => array('taxe_fonciere' => 500.0, 'teom' => 100.0, 'management_fees' => 300.0, 'pno_insurance' => 200.0, 'works' => 1000.0),
			'frais_gestion_forfait' => 40.0,
			'loan_interest' => 500.0,
			'scpi_foncier' => 300.0,
			'scpi_interest' => 50.0
		);

		$rows = ImmoFiscalReport::formRows($profile, $figures, '2044');
		$bybox = array();
		foreach ($rows as $row) {
			$bybox[(string) $row['box']] = $row;
		}
		$this->assertSame(array('rents'), $bybox['211']['sources'], 'The rents row cites the receipts');
		$this->assertSame(array('category:taxe_fonciere', 'category:teom'), $bybox['227']['sources'], 'The taxe fonciere row cites its charge categories');
		$this->assertSame(array('loan_interest'), $bybox['250']['sources'], 'The loan row cites the stored schedule');
		$this->assertSame(array('forfait'), $bybox['231']['sources'], 'The forfait row cites the forfait');
		$this->assertSame(array(), $rows[7]['sources'], 'The computed total carries no source');
		$this->assertSame(array(), $bybox['']['sources'], 'The computed result carries no source');

		$rows2042 = ImmoFiscalReport::formRows($profile, $figures, '2042');
		$this->assertSame(array('rents'), $rows2042[1]['sources'], 'The 4BE comparison cites the receipts');

		// The tab rows read the same as the form rows.
		$this->assertSame($rows, ImmoFiscalReport::tabRows($profile, $figures, '2044'), 'The 2044 tab reads the form rows');
		$this->assertSame(array(), ImmoFiscalReport::tabRows($profile, $figures, 'IFI'), 'The IFI tab without a snapshot stays empty');
		$meublerows = ImmoFiscalReport::tabRows($profile, array('meuble_collected' => 100.0, 'meuble_commission' => 10.0, 'meuble_taxe_sejour' => 5.0), 'MEUBLE');
		$this->assertCount(3, $meublerows, 'The furnished tab carries its three figures');
		$this->assertSame(array('meuble_collected'), $meublerows[0]['sources'], 'The collected figure cites the platform statements');
		$this->assertSame(array('meuble_commission'), $meublerows[1]['sources'], 'The commission figure cites the platform statements');
		$this->assertSame(array('meuble_taxe_sejour'), $meublerows[2]['sources'], 'The taxe de sejour figure cites the platform statements');

		// The note keys the page translates.
		$this->assertSame('ImmoFiscalJustRents', ImmoFiscalJustification::noteKeyForSource('rents'), 'The receipts source carries its note key');
		$this->assertSame('ImmoFiscalJustCosts', ImmoFiscalJustification::noteKeyForSource('category:taxe_fonciere'), 'The charge category source carries its note key');
		$this->assertSame('ImmoFiscalJustForfait', ImmoFiscalJustification::noteKeyForSource('forfait'), 'The forfait source carries its note key');
		$this->assertSame('ImmoFiscalJustIfi', ImmoFiscalJustification::noteKeyForSource('ifi'), 'The IFI source carries its note key');
		$this->assertSame('', ImmoFiscalJustification::noteKeyForSource('unknown'), 'An unknown source carries no note key');
	}

	/**
	 * Step 22 (PLAN.md): the justification of every case cites the
	 * pieces that feed it, with their references, the trace a
	 * fiscal control asks for. The computed rows of a form carry
	 * no box: their case reads the form alone, so their blocks
	 * are told apart by their label key.
	 *
	 * @return void
	 */
	public function testJustificationBlocksCarryThePieceRefs()
	{
		global $conf, $db;

		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';
		$profile = ImmoFiscalProfile::load(2025);
		$this->assertIsArray($profile, 'The 2025 profile must load for the justification blocks');

		$db->begin();

		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoreceipt"
			. " WHERE ref LIKE '" . $db->escape($marker) . "-JUST-RECEIPT-%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous receipts must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocost"
			. " WHERE ref LIKE '" . $db->escape($marker) . "-JUST-COST-%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous costs must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty"
			. " WHERE label LIKE '" . $db->escape($marker) . "-JUST-BIEN%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous properties must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner"
			. " WHERE ref LIKE '" . $db->escape($marker) . "-JUST-%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous owners must run: ' . $db->lasterror());

		$owner = new ImmoOwner($db);
		$owner->ref = $marker . '-JUST-OWNER';
		$owner->civility_id = 3;
		$owner->firstname = 'Justifications';
		$owner->lastname = $marker . ' Proprietaire';
		$owner->email = strtolower($marker) . '-just-owner@example.com';
		$owner->address = '1 rue du Test';
		$owner->zip = '75001';
		$owner->town = 'Paris';
		$owner->status = 1;
		$ownerid = $owner->create($user);
		$this->assertGreaterThan(0, $ownerid, 'The owner create must succeed: ' . $owner->error . join(',', $owner->errors));
		$ownerid = (int) $ownerid;

		$property = new ImmoProperty($db);
		$property->ref = $marker . '-JUST-BIEN';
		$property->label = $marker . '-JUST-BIEN';
		$property->fk_owner = $ownerid;
		$property->property_type_id = 1;
		$property->address = '1 rue du Test';
		$property->zip = '75001';
		$property->town = 'Paris';
		$property->status = 1;
		$propertyid = $property->create($user);
		$this->assertGreaterThan(0, $propertyid, 'The property create must succeed: ' . $property->error . join(',', $property->errors));
		$propertyid = (int) $propertyid;

		$receipt = new ImmoReceipt($db);
		$receipt->ref = $marker . '-JUST-RECEIPT-1';
		$receipt->label = $marker . ' Loyer janvier';
		$receipt->fk_property = $propertyid;
		$receipt->fk_owner = $ownerid;
		$receipt->date_echeance = dol_mktime(12, 0, 0, 1, 31, 2026);
		$receipt->rentamount = 5000.0;
		$receipt->chargesamount = 0.0;
		$receipt->paye = 1;
		$receiptid = $receipt->create($user);
		$this->assertGreaterThan(0, $receiptid, 'The receipt create must succeed: ' . $receipt->error . join(',', $receipt->errors));

		$sqlct = "SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocost_type WHERE ref = 'COSTTYPE011'";
		$resqlct = $db->query($sqlct);
		$this->assertTrue((bool) $resqlct, 'The cost type query must run: ' . $db->lasterror());
		$costtypeid = 0;
		if ($resqlct) {
			$objct = $db->fetch_object($resqlct);
			if ($objct) {
				$costtypeid = (int) $objct->rowid;
			}
			$db->free($resqlct);
		}
		if ($costtypeid <= 0) {
			$sqlcti = "INSERT INTO " . MAIN_DB_PREFIX . "ultimateimmo_immocost_type"
				. " (entity, ref, label, famille, fk_user_create, status, date_creation, tms)"
				. " VALUES (" . (int) $conf->entity . ", 'COSTTYPE011', '" . $db->escape($marker) . " Taxe fonciere (test)',"
				. " 'Deductible expense', 1, 1, NOW(), NOW())";
			$this->assertTrue((bool) $db->query($sqlcti), 'The fixture row of the COSTTYPE011 must insert: ' . $db->lasterror());
			$costtypeid = (int) $db->last_insert_id(MAIN_DB_PREFIX . "ultimateimmo_immocost_type");
		}
		$this->assertGreaterThan(0, $costtypeid, 'The COSTTYPE011 of the taxe fonciere must exist');

		$cost = new ImmoCost($db);
		$cost->ref = $marker . '-JUST-COST-1';
		$cost->label = $marker . ' Taxe fonciere';
		$cost->fk_property = $propertyid;
		$cost->fk_owner = $ownerid;
		$cost->fk_cost_type = $costtypeid;
		$cost->amount = 500.0;
		$cost->support = 1;
		$cost->recovery = 1;
		$cost->vat_recoverable = 0;
		$cost->date_start = dol_mktime(12, 0, 0, 10, 15, 2026);
		$cost->date_end = dol_mktime(12, 0, 0, 10, 15, 2026);
		$cost->status = 1;
		$costid = $cost->create($user);
		$this->assertGreaterThan(0, $costid, 'The cost create must succeed: ' . $cost->error . join(',', $cost->errors));

		$justification = new ImmoFiscalJustification($db);
		$details = $justification->details($profile, $ownerid, 2026);
		$this->assertCount(1, $details['rents'], 'The rents detail carries the one receipt of the year');
		$this->assertSame($marker . '-JUST-RECEIPT-1', (string) $details['rents'][0]['ref'], 'The receipt piece carries its reference');
		$this->assertSame(5000.0, (float) $details['rents'][0]['amount'], 'The receipt piece carries its amount');
		$this->assertSame((string) $propertyid, (string) $details['rents'][0]['property'], 'The receipt piece carries the property ref');
		$this->assertSame('2026-01-31', (string) $details['rents'][0]['date'], 'The receipt piece carries its due date');
		$this->assertCount(1, $details['category:taxe_fonciere'], 'The charge category detail carries the one cost line of the year');
		$this->assertSame($marker . '-JUST-COST-1', (string) $details['category:taxe_fonciere'][0]['ref'], 'The cost piece carries its reference');
		$this->assertSame(500.0, (float) $details['category:taxe_fonciere'][0]['amount'], 'The cost piece carries its amount');

		$report = new ImmoFiscalReport($db);
		$figures = $report->figures($profile, $ownerid, 2026);
		$this->assertSame(5000.0, (float) $figures['rents'], 'The figures sum the receipt of the fixture');
		$this->assertSame(500.0, (float) $figures['categories']['taxe_fonciere'], 'The figures sum the cost line of the fixture');

		$rows = ImmoFiscalReport::formRows($profile, $figures, '2044');
		$blocks = $justification->blocks($profile, $rows, $ownerid, 2026);
		$this->assertGreaterThanOrEqual(count($rows), count($blocks), 'Every row carries its justification block');
		$blockbycase = array();
		foreach ($blocks as $block) {
			$blockbycase[(string) $block['case']] = $block;
		}
		$this->assertArrayHasKey('2044 211', $blockbycase, 'The rents box carries its block');
		$this->assertSame(array('ImmoFiscalJustRents'), $blockbycase['2044 211']['notekeys'], 'The rents block cites the receipts');
		$rentsrefs = array();
		foreach ($blockbycase['2044 211']['pieces'] as $piece) {
			$rentsrefs[] = (string) $piece['ref'];
		}
		$this->assertContains($marker . '-JUST-RECEIPT-1', $rentsrefs, 'The rents block carries the reference of the receipt piece');
		$this->assertArrayHasKey('2044 227', $blockbycase, 'The taxe fonciere box carries its block');
		$this->assertSame(array('ImmoFiscalJustCosts'), $blockbycase['2044 227']['notekeys'], 'The taxe fonciere block cites the charge lines');
		$costrefs = array();
		foreach ($blockbycase['2044 227']['pieces'] as $piece) {
			$costrefs[] = (string) $piece['ref'];
		}
		$this->assertContains($marker . '-JUST-COST-1', $costrefs, 'The taxe fonciere block carries the reference of the cost piece');
		$this->assertSame(array('ImmoFiscalJustForfait'), $blockbycase['2044 231']['notekeys'], 'The forfait block cites the rate of the profile');
		$this->assertSame(array(), $blockbycase['2044 231']['pieces'], 'The forfait carries no stored piece');

		// The computed rows of the 2044 carry no box: their case
		// reads the form alone, so the total and the result blocks
		// are told apart by their label key, each carrying its own
		// computation note.
		$totalblock = null;
		$resultblock = null;
		foreach ($blocks as $block) {
			if ((string) $block['labelkey'] === 'ImmoFiscalTotalCharges') {
				$totalblock = $block;
			}
			if ((string) $block['labelkey'] === 'ImmoFiscalResult') {
				$resultblock = $block;
			}
		}
		$this->assertNotNull($totalblock, 'The computed total carries its block');
		$this->assertSame(array('ImmoFiscalJustTotal'), $totalblock['notekeys'], 'The computed total carries its computation note');
		$this->assertNotNull($resultblock, 'The computed result carries its block');
		$this->assertSame(array('ImmoFiscalJustResult'), $resultblock['notekeys'], 'The computed result carries its computation note');

		$db->rollback();
	}

	/**
	 * Step 22 (PLAN.md): the spreadsheet export builds a workbook
	 * without any library, one sheet per entry, the string cells
	 * inline, the numeric cells as numbers and the accented sheet
	 * names kept with their defined names quoting the sheet.
	 *
	 * @return void
	 */
	public function testDeclarationExportSheets()
	{
		$sheets = array(
			array('name' => 'Declaration', 'rows' => array(
				array('Case', 'Amount'),
				array('2044 211', 10000.0)
			)),
			array('name' => 'Pieces', 'rows' => array(
				array('Reference'),
				array($marker = 'UITEST-FISCAL-JUST-RECEIPT-1')
			)),
			array('name' => 'Déclaration éè', 'rows' => array(
				array('Référence'),
				array(array('v' => 12.0, 'name' => 'PA_RE1'))
			))
		);
		if (!class_exists('ZipArchive')) {
			$this->markTestSkipped('The zip extension of PHP is off on this matrix');
		}
		$xlsx = ImmoFiscalXlsx::build($sheets);
		$this->assertNotSame('', $xlsx, 'The workbook must build');
		$this->assertStringContainsString('PK', substr($xlsx, 0, 2), 'The workbook must carry the zip signature');

		$tmpfile = tempnam(sys_get_temp_dir(), 'immoxlsxtest');
		$this->assertNotFalse($tmpfile, 'The temporary file must be created');
		file_put_contents($tmpfile, $xlsx);
		$zip = new ZipArchive();
		$this->assertTrue($zip->open($tmpfile), 'The workbook must open as a zip');
		$workbook = (string) $zip->getFromName('xl/workbook.xml');
		$this->assertStringContainsString('Declaration', $workbook, 'The workbook must list the declaration sheet');
		$this->assertStringContainsString('Pieces', $workbook, 'The workbook must list the pieces sheet');
		$sheet1 = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
		$this->assertStringContainsString('2044 211', $sheet1, 'The declaration sheet must carry the case');
		$this->assertStringContainsString('<v>10000</v>', $sheet1, 'The amount cell must read as a number');
		$sheet2 = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
		$this->assertStringContainsString('UITEST-FISCAL-JUST-RECEIPT-1', $sheet2, 'The pieces sheet must carry the piece reference');
		$this->assertStringContainsString('Déclaration éè', $workbook, 'The workbook must keep the accented sheet name');
		$this->assertStringContainsString('\'Déclaration éè\'!$A$2', $workbook, 'The defined name must cite its sheet between quotes');
		$zip->close();
		unlink($tmpfile);
	}

	/**
	 * The internal check of the declarations: every case rebuilt
	 * through its second computation, the verdict reading ok,
	 * failed (probably a bug) or none when the case justifies
	 * itself through a rate or a stored snapshot.
	 *
	 * @return void
	 */
	public function testInternalCheckRebuildsAndVerdicts()
	{
		// A case justified by its pieces: the pieces sum closes on
		// the declared amount, the verdict reads ok.
		$block = array(
			'case' => '2044 211',
			'amount' => 100.0,
			'pieces' => array(array('amount' => 60.0), array('amount' => 40.0)),
			'computes' => array()
		);
		$check = ImmoFiscalReport::checkBlock($block, array(), array());
		$this->assertSame(ImmoFiscalReport::CHECK_OK, $check['state'], 'The closing pieces must verify the case');
		$this->assertSame(100.0, $check['value'], 'The rebuilt value must close on the declared amount');
		$this->assertSame(0.0, $check['gap'], 'The gap of a verified case reads zero');

		// A case whose pieces miss the declared amount: the verdict
		// reads failed, probably a bug.
		$block = array(
			'case' => '2044 250',
			'amount' => 100.0,
			'pieces' => array(array('amount' => 50.0)),
			'computes' => array()
		);
		$check = ImmoFiscalReport::checkBlock($block, array(), array());
		$this->assertSame(ImmoFiscalReport::CHECK_FAILED, $check['state'], 'A gap of more than half a cent must fail the case');
		$this->assertSame(-50.0, $check['gap'], 'The gap must read the rebuilt value minus the declared amount');

		// A case composed of other cases: the composition terms read
		// the stored amounts of the rows they cite.
		$block = array(
			'case' => '2072 820',
			'amount' => 120.0,
			'pieces' => array(),
			'computes' => array(array('sign' => 1, 'key' => 'rents'))
		);
		$check = ImmoFiscalReport::checkBlock($block, array(), array('rents' => 120.0));
		$this->assertSame(ImmoFiscalReport::CHECK_OK, $check['state'], 'The composition of a case must verify through its terms');
		$this->assertSame(120.0, $check['value'], 'The composition terms must rebuild the declared amount');

		// A case justified by a rate or a stored snapshot: no second
		// computation exists, the verdict reads none.
		$block = array(
			'case' => '2044 210',
			'amount' => 5000.0,
			'pieces' => array(),
			'computes' => array()
		);
		$check = ImmoFiscalReport::checkBlock($block, array(), array());
		$this->assertSame(ImmoFiscalReport::CHECK_NONE, $check['state'], 'A case without pieces nor composition reads none');
		$this->assertNull($check['value'], 'The value of a case without a second computation reads null');
	}

	/**
	 * The anonymisation of the data export: the personal columns
	 * of a row blank, the pseudonym replaces the name, the
	 * references, the amounts and the categories stay.
	 *
	 * @return void
	 */
	public function testImmoDataAnonymizeBlanksThePersonalColumns()
	{
		/** @var array<string, string> $row */
		$row = array(
			'rowid' => '7',
			'ref' => 'OWNER-7',
			'firstname' => 'Marie',
			'lastname' => 'Durand',
			'address' => '1 rue du Test',
			'zip' => '75001',
			'town' => 'Paris',
			'email' => 'marie@example.com',
			'phone' => '0102030405',
			'birth' => '1980-01-01',
			'amount' => '1000.00'
		);
		$anon = ImmoData::anonymizeRow($row, 7);
		$this->assertSame('', $anon['firstname'], 'The first name must blank');
		$this->assertSame('Anonyme-7', $anon['lastname'], 'The name must read the pseudonym');
		$this->assertSame('', $anon['address'], 'The address must blank');
		$this->assertSame('', $anon['email'], 'The email must blank');
		$this->assertSame('', $anon['phone'], 'The phone must blank');
		$this->assertNull($anon['birth'], 'The birth date must null');
		$this->assertSame('OWNER-7', $anon['ref'], 'The reference must stay');
		$this->assertSame('1000.00', $anon['amount'], 'The amount must stay');
	}

	/**
	 * The data export and import round trip: the JSON of the
	 * export restores the same data through the import, the
	 * anonymised export keeps the declarations readable.
	 *
	 * @return void
	 */
	public function testImmoDataExportImportRoundTrip()
	{
		global $conf, $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-DATA';

		$db->begin();

		// Wipe the leftovers of a previous run.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous runs must run: ' . $db->lasterror());

		// An owner carrying personal data, the anonymised export
		// must blank them.
		$owner = new ImmoOwner($db);
		$owner->ref = $marker . '-OWNER';
		$owner->firstname = 'Marie';
		$owner->lastname = 'Durand';
		$owner->email = strtolower($marker) . '-owner@example.com';
		$owner->address = '1 rue du Test';
		$owner->zip = '75001';
		$owner->town = 'Paris';
		$owner->status = 1;
		$ownerid = $owner->create($user);
		$this->assertGreaterThan(0, $ownerid, 'The owner create must succeed: ' . $owner->error . join(',', $owner->errors));

		// The round trip: the export of the current data, the
		// import of its own JSON, the re-export reading the same
		// tables.
		$before = ImmoData::exportData($db, (int) $conf->entity, false);
		$json = json_encode($before);
		$this->assertNotFalse($json, 'The export must encode as JSON');
		$errormsg = '';
		$imported = ImmoData::importData($db, (int) $conf->entity, (string) $json, $errormsg);
		$this->assertGreaterThan(0, $imported, 'The import must write rows: ' . $errormsg);
		$after = ImmoData::exportData($db, (int) $conf->entity, false);
		$this->assertSame($before['tables'], $after['tables'], 'The round trip must restore the same data');

		// The anonymised export: the owner row keeps its reference,
		// its personal columns blank, its name reads the pseudonym.
		$anon = ImmoData::exportData($db, (int) $conf->entity, true);
		$this->assertTrue($anon['anonymized'], 'The export must mark itself anonymised');
		$anonowner = null;
		foreach ($anon['tables'] as $entry) {
			if ($entry['name'] !== 'ultimateimmo_immoowner') {
				continue;
			}
			foreach ($entry['rows'] as $row) {
				if ((string) $row['ref'] === $marker . '-OWNER') {
					$anonowner = $row;
				}
			}
		}
		$this->assertNotNull($anonowner, 'The anonymised export must keep the owner row');
		$this->assertSame($marker . '-OWNER', (string) $anonowner['ref'], 'The reference must stay in the anonymised export');
		$this->assertSame('', (string) $anonowner['email'], 'The email must blank in the anonymised export');
		$this->assertSame('', (string) $anonowner['firstname'], 'The first name must blank in the anonymised export');
		$this->assertSame('Anonyme-' . (string) $ownerid, (string) $anonowner['lastname'], 'The name must read the pseudonym in the anonymised export');

		$db->rollback();
	}

	/**
	 * Step 44 (PLAN.md): the property list keeps its main columns
	 * on first use. The field specs read the secondary columns
	 * visible -1 (selectable, not shown by default), the main ones
	 * staying visible, the way the owner list already reads.
	 *
	 * @return void
	 */
	public function testPropertyListKeepsItsMainColumnsByDefault()
	{
		global $db;

		dol_include_once('/ultimateimmo/class/immoproperty.class.php');

		$property = new ImmoProperty($db);

		$maincolumns = array('ref', 'label', 'fk_owner', 'address', 'zip', 'town', 'status');
		foreach ($maincolumns as $key) {
			$this->assertArrayHasKey($key, $property->fields, 'The property fields must carry the column ' . $key);
			$this->assertSame(1, (int) $property->fields[$key]['visible'], 'The main column ' . $key . ' must read visible on the list');
		}

		$secondarycolumns = array('juridique_id', 'datebuilt', 'target', 'position', 'fk_soc', 'area', 'numroom', 'numflat', 'numdoor', 'numfloor', 'staircase', 'building', 'country_id', 'section_cadastrale', 'parcelle_cadastrale', 'num_prm_edf', 'num_internet_line');
		foreach ($secondarycolumns as $key) {
			$this->assertArrayHasKey($key, $property->fields, 'The property fields must carry the column ' . $key);
			$this->assertSame(-1, (int) $property->fields[$key]['visible'], 'The secondary column ' . $key . ' must stay selectable but hidden by default');
		}
	}

	/**
	 * Step 81 (TODO.md): the lists of the owners and of the properties
	 * hide their country and thirdparty columns at first use, the four
	 * field specs stay selectable but read visible -1.
	 *
	 * @return void
	 */
	public function testOwnerAndPropertyListsHideCountryAndThirdpartyByDefault()
	{
		global $db;

		dol_include_once('/ultimateimmo/class/immoowner.class.php');
		dol_include_once('/ultimateimmo/class/immoproperty.class.php');

		$owner = new ImmoOwner($db);
		$property = new ImmoProperty($db);

		$hiddencolumns = array(
			array($owner, 'fk_soc', 'ImmoOwner'),
			array($owner, 'country_id', 'ImmoOwner'),
			array($property, 'fk_soc', 'ImmoProperty'),
			array($property, 'country_id', 'ImmoProperty'),
		);
		foreach ($hiddencolumns as $spec) {
			$this->assertArrayHasKey($spec[1], $spec[0]->fields, 'The ' . $spec[2] . ' fields must carry the column ' . $spec[1]);
			$this->assertSame(-1, (int) $spec[0]->fields[$spec[1]]['visible'], 'The ' . $spec[2] . ' column ' . $spec[1] . ' must stay selectable but hidden by default');
		}
	}

	/**
	 * Step 82 (TODO.md): the target filter of the property list keeps
	 * the module keys of its arrayofkeyval, its labels travel a
	 * single translation and never a second one through the core.
	 *
	 * @return void
	 */
	public function testPropertyTargetFilterKeepsItsModuleKeys()
	{
		global $db;

		dol_include_once('/ultimateimmo/class/immoproperty.class.php');

		$property = new ImmoProperty($db);

		$this->assertArrayHasKey('target', $property->fields, 'The property fields must carry the column target');
		$this->assertSame(
			array('1' => 'ImmoTargetRent', '2' => 'ImmoTargetSale', '3' => 'ImmoTargetOther'),
			$property->fields['target']['arrayofkeyval'],
			'The target filter must keep its ImmoTarget module keys: an already translated label travels a second time through the translator and turns into Lieu'
		);
	}

	/**
	 * Step 88 (TODO.md): the data export and import entry repairs
	 * itself on the old activations. The menu rows only write at
	 * the first activation, an instance activated with an older
	 * descriptor keeps the rows it wrote, and the rebuild of the
	 * module menus at every activation and upgrade repairs the
	 * missing entry.
	 *
	 * @return void
	 */
	public function testTheMenuRebuildRepairsTheDataEntry()
	{
		global $db;

		dol_include_once('/ultimateimmo/core/modules/modUltimateimmo.class.php');

		$mod = new modUltimateimmo($db);

		// The instance of an old activation: its menu carries the
		// rows the old descriptor wrote, the data entry missing.
		$db->query("DELETE FROM " . MAIN_DB_PREFIX . "menu WHERE url LIKE '%admin/immodata.php' AND leftmenu = 'ultimateimmo_immodata'");

		// The upgrade rebuilds the module menu rows the way init()
		// does at every activation and upgrade: delete_menus()
		// clears the rows of the descriptor the installation first
		// activated, insert_menus() writes the entries of the
		// running version.
		$mod->delete_menus();
		$mod->insert_menus();

		$sql = "SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "menu WHERE url LIKE '%admin/immodata.php' AND leftmenu = 'ultimateimmo_immodata'";
		$resql = $db->query($sql);
		$this->assertTrue((bool) $resql, 'The menu count of the data entry must answer');
		$obj = $db->fetch_object($resql);
		$this->assertSame(1, (int) $obj->nb, 'The menu rebuild must repair the data entry the old activation missed, exactly once');
	}

	/**
	 * Step 47 (PLAN.md): the owner creates and links its thirdparty
	 * from its own record. The societe reads the name and the
	 * contact columns of the owner, the free-text societe column
	 * never duplicating what the thirdparty carries.
	 *
	 * @return void
	 */
	public function testOwnerCreatesAndLinksItsThirdparty()
	{
		global $db;

		dol_include_once('/societe/class/societe.class.php');

		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		$db->begin();

		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner"
			. " WHERE ref LIKE '" . $db->escape($marker) . "-THIRDPARTY-%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous owners must run: ' . $db->lasterror());

		$owner = new ImmoOwner($db);
		$owner->ref = $marker . '-THIRDPARTY-OWNER';
		$owner->firstname = 'Thirdparty';
		$owner->lastname = $marker . ' Proprietaire';
		$owner->email = strtolower($marker) . '-thirdparty-owner@example.com';
		$owner->address = '1 rue du Test';
		$owner->zip = '75001';
		$owner->town = 'Paris';
		$owner->status = 1;
		$ownerid = $owner->create($user);
		$this->assertGreaterThan(0, $ownerid, 'The owner create must succeed: ' . $owner->error . join(',', $owner->errors));
		$ownerid = (int) $ownerid;

		// The creation of the thirdparty answers the id of the
		// societe, the owner reads its link back.
		$socid = $owner->createThirdparty($user);
		$this->assertGreaterThan(0, $socid, 'The thirdparty create must succeed: ' . $owner->error . join(',', $owner->errors));

		$check = new ImmoOwner($db);
		$this->assertGreaterThan(0, $check->fetch($ownerid), 'The owner must be fetched back');
		$this->assertSame((int) $socid, (int) $check->fk_soc, 'The owner must carry the created thirdparty');

		$soc = new Societe($db);
		$this->assertGreaterThan(0, $soc->fetch((int) $socid), 'The societe must be fetched back');
		$this->assertSame('Thirdparty ' . $marker . ' Proprietaire', (string) $soc->name, 'The societe must read the name of the owner');
		$this->assertSame('1 rue du Test', (string) $soc->address, 'The societe must read the address of the owner');
		$this->assertSame('75001', (string) $soc->zip, 'The societe must read the zip of the owner');
		$this->assertSame('Paris', (string) $soc->town, 'The societe must read the town of the owner');

		// An owner that already carries a thirdparty answers 0: the
		// button of the card reads the same guard.
		$this->assertSame(0, $check->createThirdparty($user), 'An owner with its thirdparty must answer 0');

		$db->rollback();
	}

	/**
	 * Step 48 (PLAN.md): the valuation charts read their yearly
	 * points and their base 100 through the pure helpers of the
	 * engine, without any database round trip.
	 *
	 * @return void
	 */
	public function testValuationChartSeriesHelpers()
	{
		// The entries read their dates as Unix timestamps.
		$entries = array(
			array('date' => dol_mktime(0, 0, 0, 6, 15, 2020), 'value' => 100000.0),
			array('date' => dol_mktime(0, 0, 0, 6, 15, 2022), 'value' => 120000.0)
		);

		$yearly = ImmoIfiEngine::yearlyValueSeries($entries, 2020, 2023);
		$this->assertSame(array(2020, 2021, 2022, 2023), array_keys($yearly), 'The yearly series must carry every year of the range');
		$this->assertSame(100000.0, $yearly[2020], 'The year of the first valuation must read it');
		$this->assertSame(100000.0, $yearly[2021], 'A year between two valuations must read the earlier one');
		$this->assertSame(120000.0, $yearly[2022], 'The year of the second valuation must read it');
		$this->assertSame(120000.0, $yearly[2023], 'The years after the last valuation must keep it');

		$base = ImmoIfiEngine::base100Series($yearly, 2020);
		$this->assertSame(100.0, $base[2020], 'The reference year must read 100');
		$this->assertSame(120.0, $base[2022], 'The base 100 must carry the relative evolution');
		$this->assertSame(array(), ImmoIfiEngine::base100Series($yearly, 2019), 'A reference year outside the series carries no base 100');

		// A series whose reference value is not positive answers
		// empty: the base-100 chart of a property without value at
		// the reference year does not draw.
		$zeroentries = array(array('date' => dol_mktime(0, 0, 0, 6, 15, 2021), 'value' => 0.0));
		$zeroyearly = ImmoIfiEngine::yearlyValueSeries($zeroentries, 2020, 2021);
		$this->assertSame(array(), ImmoIfiEngine::base100Series($zeroyearly, 2021), 'A reference value of zero carries no base 100');
	}

	/**
	 * Step 55 (PLAN.md): the diagnostics read their documents apart.
	 * One document file of the property serves several occurrences
	 * (types), a replacing occurrence marks the replaced one and
	 * references it, and the file and its record go away only when
	 * the last occurrence referencing them went away. The required
	 * constants keep the names of the historical page and the
	 * month durations split the way the core duration picker edits
	 * them.
	 *
	 * @return void
	 */
	public function testDiagnosticDocsCarryTheirOccurrences()
	{
		global $db;

		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		// The same constant names as the historical diagnostic page,
		// so the setups made before the rewrite survive it.
		$this->assertSame('ULTIMATE_IMMO_DIAGNOSTIC_ELECTRICITY_INSTALLATION_42', ImmoDiagnostic::requiredConstName('seller', 'ELE', 42), 'The seller constant must keep the historical name');
		$this->assertSame('ULTIMATE_IMMO_DIAGNOSTIC_LESSOR_ELECTRICITY_INSTALLATION_42', ImmoDiagnostic::requiredConstName('lessor', 'ELE', 42), 'The lessor constant must keep the historical name');
		$this->assertNull(ImmoDiagnostic::requiredConstName('unknown', 'ELE', 42), 'An unknown section carries no constant');

		// The month durations split the way the deposit dialog edits
		// them with the core duration picker.
		$this->assertNull(ImmoDiagnostic::monthsDuration(null), 'No legal duration splits into nothing');
		$this->assertSame(array('value' => 10, 'unit' => 'y'), ImmoDiagnostic::monthsDuration(120), 'A whole number of years splits into years');
		$this->assertSame(array('value' => 6, 'unit' => 'm'), ImmoDiagnostic::monthsDuration(6), 'A partial year splits into months');

		$db->begin();

		$marker = 'UITEST-FISCAL';

		// The cleanup of a previous run that would have committed.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty"
			. " WHERE label LIKE '" . $db->escape($marker) . " Bien diagnostic%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous properties must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner"
			. " WHERE ref LIKE '" . $db->escape($marker) . "-DIAG-%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous owners must run: ' . $db->lasterror());

		// The property of the deposited file: the test grows its
		// own fixture, the CI instance holding no property once
		// the earlier cases rolled back.
		$owner = new ImmoOwner($db);
		$owner->ref = $marker . '-DIAG-OWNER';
		$owner->firstname = 'Diagnostic';
		$owner->lastname = $marker . ' Proprietaire';
		$owner->email = strtolower($marker) . '-diag-owner@example.com';
		$owner->address = '1 rue du Test';
		$owner->zip = '75001';
		$owner->town = 'Paris';
		$owner->status = 1;
		$ownerid = $owner->create($user);
		$this->assertGreaterThan(0, $ownerid, 'The owner create must succeed: ' . $owner->error . join(',', $owner->errors));
		$ownerid = (int) $ownerid;

		$property = new ImmoProperty($db);
		$property->ref = $marker . '-DIAG-BIEN';
		$property->label = $marker . ' Bien diagnostic';
		$property->fk_owner = $ownerid;
		$property->property_type_id = 1;
		$property->address = '1 rue du Test';
		$property->zip = '75001';
		$property->town = 'Paris';
		$property->status = 1;
		$propertyid = $property->create($user);
		$this->assertGreaterThan(0, $propertyid, 'The property create must succeed: ' . $property->error . join(',', $property->errors));
		$propertyid = (int) $propertyid;

		// One document file of the property.
		$doc = new ImmoDiagnosticDoc($db);
		$doc->fk_property = $propertyid;
		$doc->label = 'PHPUnit diagnostic file';
		$doc->filename = 'phpunit-diagnostic.pdf';
		$doc->status = 1;
		$docid = $doc->create($user);
		$this->assertGreaterThan(0, $docid, 'The doc create must succeed: ' . $doc->error . join(',', $doc->errors));
		$docid = (int) $docid;

		$checkdoc = new ImmoDiagnosticDoc($db);
		$this->assertGreaterThan(0, $checkdoc->fetch($docid), 'The doc must be fetched back');
		$this->assertSame((string) $docid, (string) $checkdoc->ref, 'The doc ref must default to its rowid');

		// Two occurrences share the file: a DPE of the seller
		// section reads its legal ten years, a CREP reads the
		// definite validity of an empty end.
		$occurrence = new ImmoDiagnostic($db);
		$occurrence->fk_property = $propertyid;
		$occurrence->type_code = 'DPE';
		$occurrence->doc_ref = 'ADEME-PHPUNIT';
		$occurrence->date_establishment = '2026-01-15';
		$occurrence->validity_end = ImmoDiagnostic::computeValidityEnd('seller', 'DPE', '2026-01-15');
		$occurrence->fk_doc = $docid;
		$occurrence->filename = 'phpunit-diagnostic.pdf';
		$occurrence->status = 1;
		$dpeid = $occurrence->create($user);
		$this->assertGreaterThan(0, $dpeid, 'The DPE occurrence create must succeed: ' . $occurrence->error . join(',', $occurrence->errors));
		$dpeid = (int) $dpeid;
		$this->assertSame('2036-01-15', dol_print_date($occurrence->validity_end, '%Y-%m-%d', 'tzserver'), 'The DPE validity end must read its legal ten years');

		$occurrence2 = new ImmoDiagnostic($db);
		$occurrence2->fk_property = $propertyid;
		$occurrence2->type_code = 'CREP';
		$occurrence2->doc_ref = 'ADEME-PHPUNIT';
		$occurrence2->date_establishment = '2026-01-15';
		$occurrence2->validity_end = null;
		$occurrence2->fk_doc = $docid;
		$occurrence2->filename = 'phpunit-diagnostic.pdf';
		$occurrence2->status = 1;
		$crepid = $occurrence2->create($user);
		$this->assertGreaterThan(0, $crepid, 'The CREP occurrence create must succeed: ' . $occurrence2->error . join(',', $occurrence2->errors));
		$crepid = (int) $crepid;

		$this->assertSame(2, $doc->countOccurrences($docid), 'The file must be referenced by its two occurrences');

		$checkdpe = new ImmoDiagnostic($db);
		$this->assertGreaterThan(0, $checkdpe->fetch($dpeid), 'The DPE occurrence must be fetched back');
		$this->assertSame($docid, (int) $checkdpe->fk_doc, 'The DPE occurrence must reference the shared file');

		$checkcrep = new ImmoDiagnostic($db);
		$this->assertGreaterThan(0, $checkcrep->fetch($crepid), 'The CREP occurrence must be fetched back');
		$this->assertSame($docid, (int) $checkcrep->fk_doc, 'The CREP occurrence must reference the shared file');
		// The old core reads an empty date column back as '' where the
		// new one reads null: the definite validity reads empty on both.
		$this->assertEmpty($checkcrep->validity_end, 'The definite occurrence carries no validity end');

		// A replacing occurrence references the replaced one, which
		// reads the replaced status and keeps its file reachable.
		$replacement = new ImmoDiagnostic($db);
		$replacement->fk_property = $propertyid;
		$replacement->type_code = 'DPE';
		$replacement->doc_ref = 'ADEME-PHPUNIT';
		$replacement->date_establishment = '2026-12-01';
		$replacement->validity_end = ImmoDiagnostic::computeValidityEnd('seller', 'DPE', '2026-12-01');
		$replacement->fk_doc = $docid;
		$replacement->filename = 'phpunit-diagnostic.pdf';
		$replacement->status = 1;
		$replacement->fk_replaces = $dpeid;
		$replacementid = $replacement->create($user);
		$this->assertGreaterThan(0, $replacementid, 'The replacement occurrence create must succeed: ' . $replacement->error . join(',', $replacement->errors));
		$replacementid = (int) $replacementid;

		$checkdpe->status = 2;
		$this->assertGreaterThan(0, $checkdpe->update($user), 'The replaced occurrence update must succeed: ' . $checkdpe->error);

		$fetchdpe = new ImmoDiagnostic($db);
		$this->assertGreaterThan(0, $fetchdpe->fetch($dpeid), 'The replaced occurrence must be fetched back');
		$this->assertSame(2, (int) $fetchdpe->status, 'The replaced occurrence must read the replaced status');

		$fetchrepl = new ImmoDiagnostic($db);
		$this->assertGreaterThan(0, $fetchrepl->fetch($replacementid), 'The replacement occurrence must be fetched back');
		$this->assertSame($dpeid, (int) $fetchrepl->fk_replaces, 'The replacing occurrence must reference the replaced one');

		$this->assertSame(3, $doc->countOccurrences($docid), 'The file must be referenced by its three occurrences');

		// The deletion of an occurrence keeps the file while
		// another occurrence references it, the deletion of the
		// last one lets the file and its record go away.
		$this->assertGreaterThan(0, $checkcrep->delete($user), 'The CREP occurrence delete must succeed: ' . $checkcrep->error);
		$this->assertSame(2, $doc->countOccurrences($docid), 'The file must stay referenced by its two remaining occurrences');

		$stillthere = new ImmoDiagnosticDoc($db);
		$this->assertGreaterThan(0, $stillthere->fetch($docid), 'The doc must stay while an occurrence references it');

		$this->assertGreaterThan(0, $fetchdpe->delete($user), 'The replaced occurrence delete must succeed: ' . $fetchdpe->error);
		$this->assertGreaterThan(0, $fetchrepl->delete($user), 'The replacement occurrence delete must succeed: ' . $fetchrepl->error);
		$this->assertSame(0, $doc->countOccurrences($docid), 'The file must read unreferenced after its last occurrence went away');
		$this->assertGreaterThan(0, $doc->delete($user), 'The doc delete must succeed: ' . $doc->error);

		$db->rollback();
	}

	/**
	 * Step 57 (PLAN.md): the Other info tab reads the co-owners of
	 * the record, the holders of an SCI or an indivision. Every
	 * share lives in its own immoassociate row, the bare ownership
	 * and the usufruct of the holder, the usufruct defaulting to
	 * the bare ownership, and the denominator of the shares reads
	 * the tantiemes_total column of the record. The nature of the
	 * record (SCI, indivision) reads the ref of its fiscal class.
	 *
	 * @return void
	 */
	public function testOwnerOtherInfoCarriesItsCoOwners()
	{
		global $db, $conf;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		// Wipe the leftovers of a previous run: the shares first,
		// they point at the marker owners, then the owners.
		$cleanups = array(
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoassociate WHERE ref LIKE '" . $db->escape($marker) . "-OTHERINFO-COOWN-S%'",
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner WHERE ref LIKE '" . $db->escape($marker) . "-OTHERINFO-%'"
		);
		foreach ($cleanups as $sqlw) {
			$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous case must run: ' . $db->lasterror());
		}

		$db->begin();

		// The SCI_IR regime of the fiscal classes, seeded by the
		// activation or created right here for a company outside
		// France (rolled back with the case).
		$classid = 0;
		$sqlc = "SELECT rowid FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class"
			. " WHERE entity = " . (int) $conf->entity . " AND active = 1 AND ref = 'SCI_IR'";
		$resqlc = $db->query($sqlc);
		$this->assertTrue((bool) $resqlc, 'The fiscal class query must run: ' . $db->lasterror());
		$obj = $resqlc ? $db->fetch_object($resqlc) : null;
		if ($obj) {
			$classid = (int) $obj->rowid;
		}
		if ($resqlc) {
			$db->free($resqlc);
		}
		if ($classid <= 0) {
			$sqli = "INSERT INTO " . MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class (ref, entity, label, active)"
				. " VALUES ('SCI_IR', " . (int) $conf->entity . ", 'SCI_IR (test)', 1)";
			$this->assertTrue((bool) $db->query($sqli), 'The fixture row of the SCI_IR regime must insert: ' . $db->lasterror());
			$classid = (int) $db->last_insert_id(MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class");
		}

		// The SCI of the shares, its nature reads its fiscal class.
		$sci = new ImmoOwner($db);
		$sci->ref = $marker . '-OTHERINFO-SCI';
		$sci->firstname = 'SCI';
		$sci->lastname = $marker . ' Autres infos';
		$sci->email = strtolower($marker) . '-otherinfo-sci@example.com';
		$sci->address = '1 rue du Test';
		$sci->zip = '75001';
		$sci->town = 'Paris';
		$sci->status = 1;
		$sci->fk_fiscal_class = $classid;
		$sciid = $sci->create($user);
		$this->assertGreaterThan(0, $sciid, 'The SCI owner create must succeed: ' . $sci->error . join(',', $sci->errors));
		$sciid = (int) $sciid;

		$fetchsci = new ImmoOwner($db);
		$this->assertGreaterThan(0, $fetchsci->fetch($sciid), 'The SCI must be fetched back');
		$this->assertSame('SCI_IR', (string) $fetchsci->fetchFiscalClassRef(), 'The SCI must read the ref of its fiscal class');

		// The two holders of the SCI: a holder is a person, the
		// first one carries no fiscal class, the guard of the tab
		// reads an empty ref on it.
		$holderids = array();
		foreach (array('A' => 'Alpha', 'B' => 'Beta') as $suffix => $lastname) {
			$holder = new ImmoOwner($db);
			$holder->ref = $marker . '-OTHERINFO-COOWN-' . $suffix;
			$holder->firstname = 'Porteur';
			$holder->lastname = $marker . ' ' . $lastname;
			$holder->email = strtolower($marker) . '-otherinfo-coown-' . strtolower($suffix) . '@example.com';
			$holder->status = 1;
			$holderid = $holder->create($user);
			$this->assertGreaterThan(0, $holderid, 'The holder create must succeed: ' . $holder->error . join(',', $holder->errors));
			$holderids[$suffix] = (int) $holderid;
		}
		$fetchholder = new ImmoOwner($db);
		$this->assertGreaterThan(0, $fetchholder->fetch($holderids['A']), 'The holder must be fetched back');
		$this->assertSame('', (string) $fetchholder->fetchFiscalClassRef(), 'The holder without a fiscal class must read an empty ref');

		// The share of the first holder: the usufruct stays unset,
		// the create defaults it to the bare ownership. The share
		// of the second holder carries its own usufruct.
		$share1 = new ImmoAssociate($db);
		$share1->ref = $marker . '-OTHERINFO-COOWN-S1';
		$share1->fk_owner = $sciid;
		$share1->fk_associate = $holderids['A'];
		$share1->tantiemes_np = 400;
		$share1->status = 1;
		$share1id = $share1->create($user);
		$this->assertGreaterThan(0, $share1id, 'The share create must succeed: ' . $share1->error . join(',', $share1->errors));
		$share1id = (int) $share1id;

		$share2 = new ImmoAssociate($db);
		$share2->ref = $marker . '-OTHERINFO-COOWN-S2';
		$share2->fk_owner = $sciid;
		$share2->fk_associate = $holderids['B'];
		$share2->tantiemes_np = 300;
		$share2->tantiemes_usu = 250;
		$share2->status = 1;
		$share2id = $share2->create($user);
		$this->assertGreaterThan(0, $share2id, 'The share create must succeed: ' . $share2->error . join(',', $share2->errors));
		$share2id = (int) $share2id;

		$fetchs1 = new ImmoAssociate($db);
		$this->assertGreaterThan(0, $fetchs1->fetch($share1id), 'The share must be fetched back');
		$this->assertSame(400, (int) $fetchs1->tantiemes_np, 'The share must read its bare ownership');
		$this->assertSame(400, (int) $fetchs1->tantiemes_usu, 'The usufruct of a share without usufruct must default to its bare ownership');

		// The co-owners of the SCI read the two holders in the
		// lastname order of the tab.
		$coowners = $fetchsci->fetchCoOwners();
		$this->assertIsArray($coowners, 'The co-owners query must return an array');
		$this->assertCount(2, $coowners, 'The SCI must read its two holders');
		$this->assertSame($share1id, (int) $coowners[0]['associateid'], 'The first co-owner row must read the rowid of the first share');
		$this->assertSame($share2id, (int) $coowners[1]['associateid'], 'The second co-owner row must read the rowid of the second share');
		$this->assertSame($holderids['A'], (int) $coowners[0]['ownerid'], 'The first co-owner row must read the owner row of the first holder');
		$this->assertSame($holderids['B'], (int) $coowners[1]['ownerid'], 'The second co-owner row must read the owner row of the second holder');
		$this->assertSame('Porteur ' . $marker . ' Alpha', (string) $coowners[0]['ownername'], 'The co-owner row must read the name of the holder');
		$this->assertSame(400, (int) $coowners[0]['tantiemes_np'], 'The co-owner row must read the bare ownership of the holder');
		$this->assertSame(400, (int) $coowners[0]['tantiemes_usu'], 'The co-owner row must read the defaulted usufruct of the holder');
		$this->assertSame(300, (int) $coowners[1]['tantiemes_np'], 'The second co-owner row must read its bare ownership');
		$this->assertSame(250, (int) $coowners[1]['tantiemes_usu'], 'The second co-owner row must read its own usufruct');

		// The inline edit of the tab rewrites the share of the
		// first holder.
		$fetchs1->tantiemes_np = 350;
		$fetchs1->tantiemes_usu = 300;
		$this->assertGreaterThan(0, $fetchs1->update($user), 'The share update must succeed: ' . $fetchs1->error);
		$coowners = $fetchsci->fetchCoOwners();
		$this->assertCount(2, $coowners, 'The SCI must still read its two holders after the update');
		$this->assertSame(350, (int) $coowners[0]['tantiemes_np'], 'The updated co-owner row must read its new bare ownership');
		$this->assertSame(300, (int) $coowners[0]['tantiemes_usu'], 'The updated co-owner row must read its new usufruct');

		// The denominator of the shares reads the tantiemes_total
		// column of the record, the tab storing it on the SCI.
		$fetchsci->tantiemes_total = 1000;
		$this->assertGreaterThan(0, $fetchsci->update($user), 'The owner update must succeed: ' . $fetchsci->error);
		$fetchsci2 = new ImmoOwner($db);
		$this->assertGreaterThan(0, $fetchsci2->fetch($sciid), 'The SCI must be fetched back after its update');
		$this->assertSame(1000, (int) $fetchsci2->tantiemes_total, 'The SCI must read its denominator');

		// The removal of a share leaves the other one alone.
		$fetchs2 = new ImmoAssociate($db);
		$this->assertGreaterThan(0, $fetchs2->fetch($share2id), 'The second share must be fetched back');
		$this->assertGreaterThan(0, $fetchs2->delete($user), 'The share delete must succeed: ' . $fetchs2->error);
		$coowners = $fetchsci->fetchCoOwners();
		$this->assertIsArray($coowners, 'The co-owners query must return an array after the removal');
		$this->assertCount(1, $coowners, 'The SCI must read its one holder after the removal');
		$this->assertSame($holderids['A'], (int) $coowners[0]['ownerid'], 'The remaining co-owner row must read the owner row of the first holder');

		$db->rollback();
	}

	/**
	 * Step 57 (PLAN.md): the owner card merges its properties and
	 * its renters in one table, every renter of one property in the
	 * same cell, and the balance of every renter (its receipts
	 * minus its payments) in the last column.
	 *
	 * @return void
	 */
	public function testOwnerCardMergesItsRentersAndBalances()
	{
		global $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-FISCAL';

		// Wipe the leftovers of a previous run: the payments first,
		// they point at the receipts, then the receipts, the rents,
		// the renters, the properties and the owners.
		$cleanups = array(
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immopayment WHERE num_payment LIKE '" . $db->escape($marker) . "-MERGED-%'",
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoreceipt WHERE ref LIKE '" . $db->escape($marker) . "-MERGED-%'",
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immorent WHERE fk_renter IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immorenter WHERE ref LIKE '" . $db->escape($marker) . "-MERGED-%')",
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immorenter WHERE ref LIKE '" . $db->escape($marker) . "-MERGED-%'",
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty WHERE label LIKE '" . $db->escape($marker) . " Bien merged%'",
			"DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner WHERE ref LIKE '" . $db->escape($marker) . "-MERGED-%'"
		);
		foreach ($cleanups as $sqlw) {
			$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous case must run: ' . $db->lasterror());
		}

		$db->begin();

		// The owner and the property of the two leases.
		$owner = new ImmoOwner($db);
		$owner->ref = $marker . '-MERGED-OWNER';
		$owner->firstname = 'Fusion';
		$owner->lastname = $marker . ' Proprietaire';
		$owner->email = strtolower($marker) . '-merged-owner@example.com';
		$owner->address = '1 rue du Test';
		$owner->zip = '75001';
		$owner->town = 'Paris';
		$owner->status = 1;
		$ownerid = $owner->create($user);
		$this->assertGreaterThan(0, $ownerid, 'The owner create must succeed: ' . $owner->error . join(',', $owner->errors));
		$ownerid = (int) $ownerid;

		$property = new ImmoProperty($db);
		$property->ref = $marker . '-MERGED-BIEN';
		$property->label = $marker . ' Bien merged';
		$property->fk_owner = $ownerid;
		$property->property_type_id = 1;
		$property->address = '1 rue du Test';
		$property->zip = '75001';
		$property->town = 'Paris';
		$property->status = 1;
		$propertyid = $property->create($user);
		$this->assertGreaterThan(0, $propertyid, 'The property create must succeed: ' . $property->error . join(',', $property->errors));
		$propertyid = (int) $propertyid;

		// The lease type of the dictionary, seeded by the
		// activation.
		$resql = $db->query("SELECT rowid FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_immorent_type WHERE active = 1 ORDER BY rowid LIMIT 1");
		$obj = $resql ? $db->fetch_object($resql) : null;
		$this->assertNotNull($obj, 'The lease type dictionary must hold an active row (the activation seed records one)');
		$renttypeid = (int) $obj->rowid;

		// The two renters of the property, the first one pays its
		// receipt, the second one does not.
		$renterids = array();
		foreach (array('A' => 'Alpha', 'B' => 'Beta') as $suffix => $lastname) {
			$renter = new ImmoRenter($db);
			$renter->ref = $marker . '-MERGED-RENTER-' . $suffix;
			$renter->civility_id = 3;
			$renter->birth = 631152000;
			$renter->firstname = 'Locataire';
			$renter->lastname = $marker . ' ' . $lastname;
			$renter->email = strtolower($marker) . '-merged-renter-' . strtolower($suffix) . '@example.com';
			$renter->status = 1;
			$renterid = $renter->create($user);
			$this->assertGreaterThan(0, $renterid, 'The renter create must succeed: ' . $renter->error . join(',', $renter->errors));
			$renterids[$suffix] = (int) $renterid;
		}

		// The two leases of the property, one per renter.
		$rentids = array();
		foreach (array('A', 'B') as $suffix) {
			$rent = new ImmoRent($db);
			$rent->fk_property = $propertyid;
			$rent->fk_owner = $ownerid;
			$rent->fk_renter = $renterids[$suffix];
			$rent->location_type_id = $renttypeid;
			$rent->rentamount = '650.00';
			$rent->chargesamount = '45.00';
			$rent->totalamount = '695.00';
			$rent->date_start = dol_mktime(12, 0, 0, 1, 1, 2026);
			$rent->date_end = dol_mktime(12, 0, 0, 12, 31, 2026);
			$rent->status = 1;
			$rentid = $rent->create($user);
			$this->assertGreaterThan(0, $rentid, 'The lease create must succeed: ' . $rent->error . join(',', $rent->errors));
			$rentids[$suffix] = (int) $rentid;
		}

		// The receipt of every lease, its total reads its rent and
		// its charges.
		$receiptids = array();
		foreach (array('A', 'B') as $suffix) {
			$receipt = new ImmoReceipt($db);
			$receipt->ref = $marker . '-MERGED-RECEIPT-' . $suffix . '1';
			$receipt->label = $marker . ' Quittance merged ' . $suffix;
			$receipt->fk_property = $propertyid;
			$receipt->fk_owner = $ownerid;
			$receipt->fk_rent = $rentids[$suffix];
			$receipt->fk_renter = $renterids[$suffix];
			$receipt->date_echeance = dol_mktime(12, 0, 0, 1, 5, 2026);
			$receipt->rentamount = '650.00';
			$receipt->chargesamount = '45.00';
			$receipt->paye = 0;
			$receiptid = $receipt->create($user);
			$this->assertGreaterThan(0, $receiptid, 'The receipt create must succeed: ' . $receipt->error . join(',', $receipt->errors));
			$receiptids[$suffix] = (int) $receiptid;
		}

		// The payment of the first receipt: its renter reads a
		// zero balance, the second one keeps its whole receipt.
		$resql = $db->query("SELECT p.id AS rowid FROM " . MAIN_DB_PREFIX . "c_paiement AS p WHERE p.code = 'VIR' AND p.active = 1");
		$obj = $resql ? $db->fetch_object($resql) : null;
		$modeid = $obj ? (int) $obj->rowid : 0;

		$payment = new ImmoPayment($db);
		$payment->fk_receipt = $receiptids['A'];
		$payment->fk_rent = $rentids['A'];
		$payment->fk_renter = $renterids['A'];
		$payment->fk_property = $propertyid;
		$payment->fk_owner = $ownerid;
		$payment->date_payment = dol_mktime(12, 0, 0, 2, 5, 2026);
		$payment->amount = '695.00';
		$payment->amounts = array($receiptids['A'] => 695.0);
		$payment->fk_mode_reglement = $modeid;
		$payment->num_payment = $marker . '-MERGED-TRANSFER-1';
		$paymentid = $payment->create($user);
		$this->assertGreaterThan(0, $paymentid, 'The payment create must succeed: ' . $payment->error . join(',', $payment->errors));

		// The merged table reads one row per property and renter
		// pair, the two renters of the one property in the
		// lastname order, the balance of every renter in its row.
		$fetchowner = new ImmoOwner($db);
		$this->assertGreaterThan(0, $fetchowner->fetch($ownerid), 'The owner must be fetched back');
		$propertyrenters = $fetchowner->fetchPropertyRenters();
		$this->assertIsArray($propertyrenters, 'The property renters query must return an array');
		$this->assertCount(2, $propertyrenters, 'The owner must read its two property and renter pairs');
		$this->assertSame($propertyid, (int) $propertyrenters[0]['propertyid'], 'The first row must read the property of the leases');
		$this->assertSame($propertyid, (int) $propertyrenters[1]['propertyid'], 'The second row must read the property of the leases');
		$this->assertSame($renterids['A'], (int) $propertyrenters[0]['renterid'], 'The first row must read the first renter');
		$this->assertSame($renterids['B'], (int) $propertyrenters[1]['renterid'], 'The second row must read the second renter');
		$this->assertSame('Locataire ' . $marker . ' Alpha', (string) $propertyrenters[0]['rentername'], 'The first row must read the name of the first renter');
		$this->assertEqualsWithDelta(0.0, (float) $propertyrenters[0]['balance'], 0.001, 'The first renter must read the balance of its paid receipt');
		$this->assertEqualsWithDelta(695.0, (float) $propertyrenters[1]['balance'], 0.001, 'The second renter must read the balance of its unpaid receipt');

		$db->rollback();

		// The case leaves nothing behind: the same cleanup runs
		// again, the payment create of the module commits on its
		// own.
		foreach ($cleanups as $sqlw) {
			$this->assertTrue((bool) $db->query($sqlw), 'The cleanup after the case must run: ' . $db->lasterror());
		}
	}

	/**
	 * Step 56 (PLAN.md): the valuation charts open on the ten last
	 * years at most. The window helper of the IFI engine cuts the
	 * year range of the data to the ten last civil years, keeping
	 * the whole range of a series that ends before the window.
	 *
	 * @return void
	 */
	public function testValuationChartYearWindow()
	{
		// The date the current year reads from, mid 2026.
		$now = dol_mktime(0, 0, 0, 6, 15, 2026);

		// A long series reads its last ten years.
		$this->assertSame(array(2017, 2025), ImmoIfiEngine::chartYearWindow(2010, 2025, $now), 'A series older than the window reads its last ten years');

		// A series that starts inside the window keeps its own
		// range, its later years included.
		$this->assertSame(array(2020, 2030), ImmoIfiEngine::chartYearWindow(2020, 2030, $now), 'A series inside the window keeps its range');

		// A series that ends before the window keeps its range.
		$this->assertSame(array(2000, 2005), ImmoIfiEngine::chartYearWindow(2000, 2005, $now), 'A series older than the window keeps its range');
	}

	/**
	 * Step 64 (PLAN.md): the valuation charts print their DolGraph.
	 * The draw of the DolGraph of the core builds the html of the
	 * chart into a private member without printing it, so a page
	 * keeps its chart only when it prints the string its draw
	 * built (the reported charts page answered its filters without
	 * any chart). The case draws the chart the two valuation pages
	 * draw and requires the html the smoke looks for.
	 *
	 * @return void
	 */
	public function testValuationChartDrawBuildsItsShow()
	{
		include_once DOL_DOCUMENT_ROOT . '/core/class/dolgraph.class.php';

		$px = new DolGraph();
		$this->assertSame('', (string) $px->isGraphKo(), 'The bundled chart library of the core must answer available');

		$data = array(array('2024', 100.0), array('2025', 120.0));
		$px->SetData($data);
		$px->SetLegend(array('serie'));
		$px->SetType(array('lines'));
		$px->SetMaxValue($px->GetCeilMaxValue());
		$px->SetHeight('300');
		$px->draw(sys_get_temp_dir() . '/uitestvaluationchart.png', '');

		$html = $px->show();
		$this->assertStringContainsString('placeholder_', $html, 'The built html must carry the placeholder div of the chart');
		$this->assertStringContainsString('dolgraph', $html, 'The built html must carry the dolgraph class of the chart');
	}

	/**
	 * Step 65 (PLAN.md): the loan list reads its rows through their
	 * links and its remaining balance. The remaining balance of a
	 * loan is the one of its last stored schedule line, read by
	 * period, the capital when the loan carries no line yet. The
	 * case runs identically on the two jobs of the matrix, the FR
	 * (24.0.4) and the IN (20.0.4) demo dumps.
	 *
	 * @return void
	 */
	public function testLoanReadsItsRemainingBalance()
	{
		global $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-BALANCE';

		$db->begin();

		// Wipe the leftovers of a previous run, the schedule
		// lines first: they point at the loans of the marker.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan_schedule"
			. " WHERE fk_loan IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%')";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous schedule lines must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous runs must run: ' . $db->lasterror());

		$loan = new ImmoLoan($db);
		$loan->ref = $marker . '-LOAN';
		$loan->label = $marker . ' Emprunt 50000 sur 12 mois';
		$loan->capital = 50000;
		$loan->annual_rate = 3.6;
		$loan->insurance_rate = 0.12;
		$loan->duration_months = 12;
		$loan->date_start = dol_mktime(0, 0, 0, 1, 1, 2026);
		$loan->status = 1;
		$loanid = $loan->create($user);
		$this->assertGreaterThan(0, $loanid, 'The loan create must succeed: ' . $loan->error . join(',', $loan->errors));

		// A loan without any stored line keeps its capital as its
		// remaining balance.
		$this->assertSame(50000.0, $loan->getRemainingBalance(), 'A loan without any schedule line must read its capital');

		$this->assertSame(12, $loan->generateSchedule($user), 'The schedule generation must store one line per month');

		// The remaining balance reads the last stored line, the
		// one of the last period, which closes the loan.
		$this->assertEqualsWithDelta(0.0, $loan->getRemainingBalance(), 0.05, 'The remaining balance must read the last stored line');

		$this->assertGreaterThan(0, $loan->delete($user), 'The loan delete must succeed and remove its schedule: ' . $loan->error . join(',', $loan->errors));

		$db->rollback();
	}

	/**
	 * Step 66 (PLAN.md): the effective payments of a loan. A payment
	 * records what the lessor really paid against a stored schedule
	 * line: the split amounts (principal, interest, insurance) are
	 * the suggestion of the line, corrected by an update, never a
	 * recomputation. A payment also stands alone (a late penalty, an
	 * early repayment fee), its fk_schedule reading null. The case
	 * runs identically on the two jobs of the matrix, the FR (24.0.4)
	 * and the IN (20.0.4) demo dumps.
	 *
	 * @return void
	 */
	public function testLoanPaymentRecordsWhatWasReallyPaid()
	{
		global $db;

		// The admin of the CI instance (user 1) holds the module
		// rights granted by the activation step of test.yml.
		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-LOANPAY';

		$db->begin();

		// Wipe the leftovers of a previous run, the schedule
		// lines and the payments first: they point at the loans
		// of the marker.
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan_payment"
			. " WHERE fk_loan IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%')";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous payments must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan_schedule"
			. " WHERE fk_loan IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%')";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous schedule lines must run: ' . $db->lasterror());
		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous runs must run: ' . $db->lasterror());

		$loan = new ImmoLoan($db);
		$loan->ref = $marker . '-LOAN';
		$loan->label = $marker . ' Emprunt 100000 sur 120 mois';
		$loan->capital = 100000;
		$loan->annual_rate = 3.6;
		$loan->insurance_rate = 0.12;
		$loan->duration_months = 120;
		$loan->date_start = dol_mktime(0, 0, 0, 1, 1, 2026);
		$loan->status = 1;
		$loanid = $loan->create($user);
		$this->assertGreaterThan(0, $loanid, 'The loan create must succeed: ' . $loan->error . join(',', $loan->errors));
		$this->assertSame(120, $loan->generateSchedule($user), 'The schedule generation must store one line per month');

		$scheduleobj = new ImmoLoan_Schedule($db);
		$lines = $scheduleobj->fetchAllFromLoan($loanid);
		$this->assertCount(120, $lines, 'The stored schedule lines must be fetched back');

		// The payment of the first period: the split amounts are
		// the suggestion of the stored line, the paid total the
		// user records.
		$payment = new ImmoLoan_Payment($db);
		$payment->label = $marker . ' Paiement échéance 1';
		$payment->fk_loan = $loanid;
		$payment->fk_schedule = (int) $lines[0]->id;
		$payment->date_payment = dol_mktime(0, 0, 0, 1, 1, 2026);
		$payment->amount = (float) $lines[0]->principal + (float) $lines[0]->interest + (float) $lines[0]->insurance;
		$payment->principal = (float) $lines[0]->principal;
		$payment->interest = (float) $lines[0]->interest;
		$payment->insurance = (float) $lines[0]->insurance;
		$payment->payment_type = 1;
		$payment->status = 1;
		$paymentid = $payment->create($user);
		$this->assertGreaterThan(0, $paymentid, 'The payment create must succeed: ' . $payment->error . join(',', $payment->errors));

		$storedpayment = new ImmoLoan_Payment($db);
		$this->assertGreaterThan(0, $storedpayment->fetch($paymentid), 'The payment fetch must succeed');
		$this->assertSame((int) $lines[0]->id, (int) $storedpayment->fk_schedule, 'The payment must keep the schedule line it records against');
		$this->assertSame((float) $lines[0]->principal, (float) $storedpayment->principal, 'The payment must keep the suggested principal of the line');
		$this->assertSame(1, (int) $storedpayment->payment_type, 'The payment must keep its installment type');

		// A standalone payment, a late penalty: no schedule line
		// behind it, the fk_schedule reads null.
		$penalty = new ImmoLoan_Payment($db);
		$penalty->label = $marker . ' Pénalité de retard';
		$penalty->fk_loan = $loanid;
		$penalty->fk_schedule = null;
		$penalty->date_payment = dol_mktime(0, 0, 0, 2, 5, 2026);
		$penalty->amount = 25.0;
		$penalty->payment_type = 2;
		$penalty->status = 1;
		$penaltyid = $penalty->create($user);
		$this->assertGreaterThan(0, $penaltyid, 'The standalone penalty create must succeed: ' . $penalty->error . join(',', $penalty->errors));

		$paymentlist = new ImmoLoan_Payment($db);
		$payments = $paymentlist->fetchAllFromLoan($loanid);
		$this->assertCount(2, $payments, 'The stored payments of the loan must be fetched back');

		// The suggestion of the line is corrected by an update,
		// nothing recomputes: the paid total keeps what the user
		// recorded.
		$storedpayment->principal = (float) $storedpayment->principal + 10.0;
		$this->assertGreaterThan(0, $storedpayment->update($user), 'The payment update must succeed: ' . $storedpayment->error . join(',', $storedpayment->errors));
		$corrected = new ImmoLoan_Payment($db);
		$this->assertGreaterThan(0, $corrected->fetch($paymentid), 'The corrected payment fetch must succeed');
		$this->assertEqualsWithDelta((float) $lines[0]->principal + 10.0, (float) $corrected->principal, 0.005, 'The corrected payment must read the edited principal');

		$this->assertGreaterThan(0, $corrected->delete($user), 'The payment delete must succeed: ' . $corrected->error . join(',', $corrected->errors));

		$payments = $paymentlist->fetchAllFromLoan($loanid);
		$this->assertCount(1, $payments, 'The payments of the loan must count the remaining penalty alone');

		$this->assertGreaterThan(0, $loan->delete($user), 'The loan delete must succeed and remove its schedule: ' . $loan->error . join(',', $loan->errors));

		$db->rollback();
	}

	/**
	 * The bail template carries the legal mentions of the
	 * caution: the handwritten mention of the article 2297 of
	 * the code civil, the reproduction of the second to last
	 * alinea of the article 22-1 of the law of the 6 july 1989
	 * and the interdiction to ask a caution when the lessor
	 * already holds a guarantee.
	 *
	 * @return void
	 */
	public function testBailTemplateCarriesTheCautionMentions()
	{
		$template = file_get_contents(__DIR__ . '/../core/modules/ultimateimmo/doc/pdf_bail_vide.modules.php');
		$this->assertIsString($template, 'The bail template source must read');

		$this->assertStringContainsString('ACTE DE CAUTIONNEMENT', $template, 'The template must carry its caution annex page');
		$this->assertStringContainsString("En qualité de caution, je m'engage à payer au bailleur ce que lui doit le locataire en cas de défaillance de celui-ci, dans la limite d'un montant en principal et accessoires exprimé en toutes lettres et en chiffres", $template, 'The annex must carry the handwritten mention of the article 2297 of the code civil');
		$this->assertStringContainsString('la caution peut le résilier unilatéralement', $template, 'The annex must reproduce the second to last alinea of the article 22-1 of the law of the 6 july 1989');
		$this->assertStringContainsString('montant du loyer et les conditions de sa révision', $template, 'The act must show the rent and its revision terms as they read in the contract');
		$this->assertStringContainsString('1 % Logement', $template, 'The guarantee of an organism of the 1 % Logement must read as an interdiction to ask a caution');
	}

	/**
	 * The property record carries the dependency numbers the bail
	 * contract enumerates: the garage, the parking spot and the
	 * cellar numbers store and read back on the property.
	 *
	 * @return void
	 */
	public function testPropertyCarriesItsDependencyNumbers()
	{
		global $db;

		$user = new User($db);
		$this->assertGreaterThan(0, $user->fetch(1), 'The CI admin user must be loaded');
		$user->loadRights();

		$marker = 'UITEST-DEPNUM';

		// The property row needs its owner.
		$resql = $db->query("SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner ORDER BY rowid LIMIT 1");
		$this->assertNotFalse($resql, 'The owner query must run: ' . $db->lasterror());
		$obj = $db->fetch_object($resql);
		$this->assertNotNull($obj, 'The CI instance must carry an owner row for the property');
		$ownerid = (int) $obj->rowid;
		$db->free($resql);

		$db->begin();

		$sqlw = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty"
			. " WHERE ref LIKE '" . $db->escape($marker) . "%'";
		$this->assertTrue((bool) $db->query($sqlw), 'The cleanup of the previous runs must run: ' . $db->lasterror());

		$property = new ImmoProperty($db);
		$property->ref = $marker . '-PROP';
		$property->label = $marker . ' Bien avec dependances';
		$property->fk_owner = $ownerid;
		$property->property_type_id = 1;
		$property->status = 1;
		$property->garage_num = 'G-12';
		$property->parkingspot_num = 'P-34';
		$property->cellar_num = 'C-56';
		$propertyid = $property->create($user);
		$this->assertGreaterThan(0, $propertyid, 'The property create must succeed: ' . $property->error . join(',', $property->errors));

		$check = new ImmoProperty($db);
		$this->assertGreaterThan(0, $check->fetch((int) $propertyid), 'The property fetch must succeed');
		$this->assertSame('G-12', $check->garage_num, 'The garage number must read back');
		$this->assertSame('P-34', $check->parkingspot_num, 'The parking spot number must read back');
		$this->assertSame('C-56', $check->cellar_num, 'The cellar number must read back');

		// The card corrects a number the same way: the stored
		// value follows the update and nothing recomputes it.
		$check->cellar_num = 'C-78';
		$this->assertGreaterThan(0, $check->update($user), 'The property update must succeed: ' . $check->error . join(',', $check->errors));
		$check2 = new ImmoProperty($db);
		$this->assertGreaterThan(0, $check2->fetch((int) $propertyid), 'The corrected property fetch must succeed');
		$this->assertSame('C-78', $check2->cellar_num, 'The corrected cellar number must read back');

		$this->assertGreaterThan(0, $check2->delete($user), 'The property delete must succeed: ' . $check2->error . join(',', $check2->errors));

		$db->rollback();
	}

	/**
	 * The location options of the bail title stack one per line
	 * and the sender block keeps its place under them: the
	 * specimen printed its second option wrapped over the first
	 * one and over Entre les soussignes.
	 *
	 * @return void
	 */
	public function testBailTemplateStacksItsLocationOptions()
	{
		$template = file_get_contents(__DIR__ . '/../core/modules/ultimateimmo/doc/pdf_bail_vide.modules.php');
		$this->assertIsString($template, 'The bail template source must read');

		$this->assertStringContainsString("MultiCell(\$this->page_largeur - \$this->marge_gauche - \$this->marge_droite - 6, 4, \$outputlangs->convToOutputCharset('PROFESSIONNEL ET HABITATION PRINCIPALE'), 0, 'L')", $template, 'The second location option must print on its own left aligned line');
		$this->assertStringNotContainsString("convToOutputCharset('PROFESSIONNEL ET HABITATION PRINCIPALE'), 0, 'R')", $template, 'The second location option must never print right aligned on the line of the first one');
		$this->assertStringContainsString('if ($posysender < $posy + 12)', $template, 'The sender block must never start above the stacked options');
	}

	/**
	 * Count the rows of a table the demo extrafield marks.
	 *
	 * @param  string $table The table element to count
	 * @return int           The number of demo rows
	 */
	private function countDemoRows($table)
	{
		global $db;
		$sql = "SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . $table . " AS t"
			. " INNER JOIN " . MAIN_DB_PREFIX . $table . "_extrafields AS e ON e.fk_object = t.rowid"
			. " WHERE e.demo = 1";
		$resql = $db->query($sql);
		$nb = 0;
		if ($resql) {
			$obj = $db->fetch_object($resql);
			if ($obj) {
				$nb = (int) $obj->nb;
			}
			$db->free($resql);
		}
		return $nb;
	}

	/**
	 * Count the rows of one raw sql count query, the scalar its
	 * COUNT(*) AS nb column reads.
	 *
	 * @param  string $sql The count query, its column named nb
	 * @return int          The number of rows read
	 */
	private function countSqlRows($sql)
	{
		global $db;
		$resql = $db->query($sql);
		$nb = 0;
		if ($resql) {
			$obj = $db->fetch_object($resql);
			if ($obj) {
				$nb = (int) $obj->nb;
			}
			$db->free($resql);
		}
		return $nb;
	}
}
