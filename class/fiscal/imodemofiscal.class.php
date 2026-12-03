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
 * \file        class/fiscal/imodemofiscal.class.php
 * \ingroup     ultimateimmo
 * \brief       Demo test case of the fiscalite part 2
 *              (SPECIFICATION.md, the fiscalite menu and the
 *              year-profile reports): the concrete test case of the
 *              declarations, a SCI at the income tax with its three
 *              associes, their copropriete lots, two receipts and
 *              the taxe fonciere of the previous civil year. Every
 *              identifier stays dynamic, it depends on the
 *              installation, and every record the case creates
 *              carries the demo extrafield so the demo page and the
 *              owner card offer the removal of the record and its
 *              dependencies.
 */

/**
 * Demo test case of the fiscalite part 2.
 *
 * The case lands through the button of the demo page
 * (fiscal/immodemo.php), never by itself: the module only records
 * what the user asks for, the removals stay explicit and the demo
 * extrafield decides what the removal touches. The dictionary rows
 * the case reads (the SCI_IR regime, the taxe fonciere cost type)
 * are the rows the activation seeds; a company outside France
 * receives them right here the way the activation seeds a French
 * company, and they stay when the case goes.
 */

dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immoproperty.class.php');
dol_include_once('/ultimateimmo/class/immocoprolot.class.php');
dol_include_once('/ultimateimmo/class/immoreceipt.class.php');
dol_include_once('/ultimateimmo/class/immocost.class.php');

class ImoDemoFiscal
{
	/**
	 * @var DoliDB Database handler
	 */
	private $db;

	/**
	 * @var string Error message, empty when the last call succeeded
	 */
	public $error = '';

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}

	/**
	 * Create the demo case: the SCI owner of the SCI_IR regime, its
	 * three associes, the lots of the associes (600, 250 and 150
	 * tantiemes), the property of the SCI, its two receipts of the
	 * previous civil year and its taxe fonciere cost line. Every
	 * record that owns an extrafields table carries the demo flag.
	 *
	 * @param  User $user The user asking for the case
	 * @return int        The rowid of the SCI owner, strictly negative on error
	 */
	public function createCase(User $user): int
	{
		global $conf;

		// The fiscal year of the case: the previous civil year, the
		// default of the declarations page.
		$nowarray = dol_getdate(dol_now());
		$year = (int) $nowarray['year'] - 1;

		// The SCI_IR regime of the fiscal classes, seeded by the
		// activation for a French company and recorded right here
		// for another country, the way the activation seeds France.
		$classid = $this->fetchFiscalClassId('SCI_IR');
		if ($classid <= 0) {
			$sqlc = "INSERT INTO " . MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class (ref, entity, label, active)"
				. " VALUES ('SCI_IR', " . (int) $conf->entity . ", 'SCI at the income tax (demo)', 1)";
			if (!$this->db->query($sqlc)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$classid = (int) $this->db->last_insert_id(MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class");
		}
		if ($classid <= 0) {
			$this->error = 'ImmoFiscalDemoNoFiscalClass';
			return -1;
		}

		// The taxe fonciere cost type the profile binds, the same
		// rule as the SCI_IR regime above.
		$costtypeid = $this->fetchCostTypeId('COSTTYPE011');
		if ($costtypeid <= 0) {
			$sqlt = "INSERT INTO " . MAIN_DB_PREFIX . "ultimateimmo_immocost_type"
				. " (entity, ref, label, famille, fk_user_create, status, date_creation, tms)"
				. " VALUES (" . (int) $conf->entity . ", 'COSTTYPE011', 'Property taxes (demo)', 'Deductible expense', 1, 1, NOW(), NOW())";
			if (!$this->db->query($sqlt)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$costtypeid = (int) $this->db->last_insert_id(MAIN_DB_PREFIX . "ultimateimmo_immocost_type");
		}
		if ($costtypeid <= 0) {
			$this->error = 'ImmoFiscalDemoNoCostType';
			return -1;
		}

		// The SCI owner of the IR regime.
		$sci = new ImmoOwner($this->db);
		$sci->ref = 'ULTIMATEIMMO-DEMO-SCI-SOCIETE';
		$sci->civility_id = '3';
		$sci->firstname = 'SCI';
		$sci->lastname = 'Demo Civil Immo';
		$sci->email = 'demo-sci@example.com';
		$sci->address = '1 rue du Test';
		$sci->zip = '75001';
		$sci->town = 'Paris';
		$sci->status = 1;
		$sci->fk_fiscal_class = $classid;
		$sciid = $sci->create($user);
		if (!$sciid || $sciid < 0) {
			$this->error = $sci->error . ($sciid < 0 ? ' (' . $sciid . ')' : '');
			return -1;
		}
		$sciid = (int) $sciid;
		if ($this->markDemo('ultimateimmo_immoowner', $sciid) < 0) {
			return -1;
		}

		// The three associes of the SCI.
		$associeids = array();
		foreach (array('A', 'B', 'C') as $suffix) {
			$associe = new ImmoOwner($this->db);
			$associe->ref = 'ULTIMATEIMMO-DEMO-SCI-ASSOCIE-' . $suffix;
			$associe->civility_id = '3';
			$associe->firstname = 'Associe ' . $suffix;
			$associe->lastname = 'Demo Civil ' . $suffix;
			$associe->email = 'demo-sci-associe-' . strtolower($suffix) . '@example.com';
			$associe->address = '1 rue du Test';
			$associe->zip = '75001';
			$associe->town = 'Paris';
			$associe->status = 1;
			$associeid = $associe->create($user);
			if (!$associeid || $associeid < 0) {
				$this->error = $associe->error . ($associeid < 0 ? ' (' . $associeid . ')' : '');
				return -1;
			}
			$associeids[$suffix] = (int) $associeid;
			if ($this->markDemo('ultimateimmo_immoowner', $associeids[$suffix]) < 0) {
				return -1;
			}
		}

		// The property of the SCI. The create of the module rewrites
		// the ref to the rowid, so the removals never rely on the
		// ref: the demo extrafield carries the marker.
		$property = new ImmoProperty($this->db);
		$property->ref = 'ULTIMATEIMMO-DEMO-SCI-IMMEUBLE';
		$property->label = 'ULTIMATEIMMO-DEMO-SCI-IMMEUBLE';
		$property->fk_owner = $sciid;
		$property->property_type_id = 1;
		$property->address = '1 rue du Test';
		$property->zip = '75001';
		$property->town = 'Paris';
		$property->status = 1;
		$propertyid = $property->create($user);
		if (!$propertyid || $propertyid < 0) {
			$this->error = $property->error . ($propertyid < 0 ? ' (' . $propertyid . ')' : '');
			return -1;
		}
		$propertyid = (int) $propertyid;
		if ($this->markDemo('ultimateimmo_immoproperty', $propertyid) < 0) {
			return -1;
		}

		// The three lots of the associes, 600, 250 and 150 tantiemes
		// of the copropriete.
		foreach (array('A' => 600, 'B' => 250, 'C' => 150) as $suffix => $tantiemes) {
			$lot = new ImmoCoproLot($this->db);
			$lot->ref = 'ULTIMATEIMMO-DEMO-SCI-LOT-' . $suffix;
			$lot->label = 'ULTIMATEIMMO-DEMO Lot ' . $suffix;
			$lot->fk_property = $propertyid;
			$lot->fk_owner = $associeids[$suffix];
			$lot->tantiemes = $tantiemes;
			$lot->status = 1;
			$lotid = $lot->create($user);
			if (!$lotid || $lotid < 0) {
				$this->error = $lot->error . ($lotid < 0 ? ' (' . $lotid . ')' : '');
				return -1;
			}
		}

		// The two receipts of the SCI inside the fiscal year, the
		// civil year of a receipt its echeance date.
		$receipts = array(
			array('1', 'Loyer janvier', 1, 31, '5000'),
			array('2', 'Loyer avril', 4, 30, '3000')
		);
		foreach ($receipts as $receiptspec) {
			$receipt = new ImmoReceipt($this->db);
			$receipt->ref = 'ULTIMATEIMMO-DEMO-SCI-RECEIPT-' . $receiptspec[0];
			$receipt->label = 'ULTIMATEIMMO-DEMO ' . $receiptspec[1];
			$receipt->fk_property = $propertyid;
			$receipt->fk_owner = $sciid;
			$receipt->date_echeance = dol_mktime(12, 0, 0, $receiptspec[2], $receiptspec[3], $year);
			$receipt->rentamount = $receiptspec[4];
			$receipt->chargesamount = '0';
			$receipt->paye = 1;
			$receiptid = $receipt->create($user);
			if (!$receiptid || $receiptid < 0) {
				$this->error = $receipt->error . ($receiptid < 0 ? ' (' . $receiptid . ')' : '');
				return -1;
			}
			if ($this->markDemo('ultimateimmo_immoreceipt', (int) $receiptid) < 0) {
				return -1;
			}
		}

		// The taxe fonciere cost line of the year on the COSTTYPE011
		// the profile binds.
		$cost = new ImmoCost($this->db);
		$cost->ref = 'ULTIMATEIMMO-DEMO-SCI-COST-1';
		$cost->label = 'ULTIMATEIMMO-DEMO Taxe fonciere';
		$cost->fk_property = $propertyid;
		$cost->fk_owner = $sciid;
		$cost->fk_cost_type = $costtypeid;
		$cost->amount = '1000';
		$cost->support = 1;
		$cost->recovery = 1;
		$cost->vat_recoverable = 0;
		$cost->date_start = dol_mktime(12, 0, 0, 10, 15, $year);
		$cost->date_end = dol_mktime(12, 0, 0, 10, 15, $year);
		$cost->status = 1;
		$costid = $cost->create($user);
		if (!$costid || $costid < 0) {
			$this->error = $cost->error . ($costid < 0 ? ' (' . $costid . ')' : '');
			return -1;
		}
		if ($this->markDemo('ultimateimmo_immocost', (int) $costid) < 0) {
			return -1;
		}

		return $sciid;
	}

	/**
	 * Remove every demo entry of the module and its dependencies:
	 * the costs, the receipts, the copropriete lots, the properties
	 * and the owners the demo flag marks, dictionary rows staying.
	 *
	 * @return int The number of demo owners removed, strictly negative on error
	 */
	public function deleteAll(): int
	{
		$ownerids = array();
		$sql = "SELECT o.rowid AS rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner AS o";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoowner_extrafields AS e ON e.fk_object = o.rowid";
		$sql .= " WHERE e.demo = 1";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$ownerids[] = (int) $obj->rowid;
		}
		$this->db->free($resql);

		$removed = 0;
		foreach ($ownerids as $ownerid) {
			$result = $this->deleteOwner($ownerid);
			if ($result < 0) {
				return -1;
			}
			$removed++;
		}
		return $removed;
	}

	/**
	 * Remove one demo owner and its dependencies: its demo costs,
	 * its demo receipts, the copropriete lots it owns or that hang
	 * on its demo properties, its demo properties, then the owner
	 * row itself with its demo marker.
	 *
	 * @param  int $ownerId The demo owner to remove
	 * @return int          1 on success, strictly negative on error
	 */
	public function deleteOwner(int $ownerId): int
	{
		// Only a demo entry goes: the demo flag of the owner, and
		// never a record the users recorded themselves.
		$markerrowid = 0;
		$sql = "SELECT e.rowid AS rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner_extrafields AS e";
		$sql .= " WHERE e.fk_object = " . $ownerId . " AND e.demo = 1";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		if ($obj) {
			$markerrowid = (int) $obj->rowid;
		}
		$this->db->free($resql);
		if ($markerrowid <= 0) {
			$this->error = 'ImmoFiscalDemoNotDemo';
			return -1;
		}

		// The demo properties of the owner, read before the
		// removals: the lots of the case hang on them.
		$propertyids = array();
		$sql = "SELECT p.rowid AS rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty AS p";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty_extrafields AS pe ON pe.fk_object = p.rowid";
		$sql .= " WHERE p.fk_owner = " . $ownerId . " AND pe.demo = 1";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$propertyids[] = (int) $obj->rowid;
		}
		$this->db->free($resql);

		// The demo costs and receipts of the owner.
		if ($this->deleteDemoRows('ultimateimmo_immocost', 'fk_owner', $ownerId) < 0) {
			return -1;
		}
		if ($this->deleteDemoRows('ultimateimmo_immoreceipt', 'fk_owner', $ownerId) < 0) {
			return -1;
		}

		// The copropriete lots of the case: the lots the owner owns
		// and the lots that hang on its demo properties. The lots
		// carry no extrafields table, the case scoping stays the
		// owner and its properties.
		$sqll = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocoprolot";
		$sqll .= " WHERE fk_owner = " . $ownerId;
		if (count($propertyids) > 0) {
			$sqll .= " OR fk_property IN (" . join(',', $propertyids) . ")";
		}
		if (!$this->db->query($sqll)) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		// The demo properties of the owner, then the owner row with
		// its demo marker.
		if ($this->deleteDemoRows('ultimateimmo_immoproperty', 'fk_owner', $ownerId) < 0) {
			return -1;
		}
		$sqlo = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner WHERE rowid = " . $ownerId;
		if (!$this->db->query($sqlo)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$sqlm = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner_extrafields WHERE rowid = " . $markerrowid;
		if (!$this->db->query($sqlm)) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		return 1;
	}

	/**
	 * Fetch the rowid of a fiscal class dictionary row by its ref.
	 *
	 * @param  string $ref The ref of the fiscal class (SCI_IR)
	 * @return int         The rowid, 0 when the ref is not recorded
	 */
	private function fetchFiscalClassId(string $ref): int
	{
		$sql = "SELECT c.rowid AS rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class AS c";
		$sql .= " WHERE c.ref = '" . $this->db->escape($ref) . "' AND c.active = 1";
		$resql = $this->db->query($sql);
		if (!$resql) {
			return 0;
		}
		$obj = $this->db->fetch_object($resql);
		$rowid = ($obj ? (int) $obj->rowid : 0);
		$this->db->free($resql);
		return $rowid;
	}

	/**
	 * Fetch the rowid of a cost type by its ref.
	 *
	 * @param  string $ref The ref of the cost type (COSTTYPE011)
	 * @return int         The rowid, 0 when the ref is not recorded
	 */
	private function fetchCostTypeId(string $ref): int
	{
		$sql = "SELECT t.rowid AS rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocost_type AS t";
		$sql .= " WHERE t.ref = '" . $this->db->escape($ref) . "'";
		$resql = $this->db->query($sql);
		if (!$resql) {
			return 0;
		}
		$obj = $this->db->fetch_object($resql);
		$rowid = ($obj ? (int) $obj->rowid : 0);
		$this->db->free($resql);
		return $rowid;
	}

	/**
	 * Set the demo flag of a record: the extrafields row exists when
	 * a former create or the module itself wrote it, the flag then
	 * lands in an UPDATE, otherwise in a new row of the table.
	 *
	 * @param  string $table    The table element of the record (ultimateimmo_immoowner, ...)
	 * @param  int    $objectId The rowid of the record
	 * @return int              1 on success, strictly negative on error
	 */
	private function markDemo(string $table, int $objectId): int
	{
		$rowid = 0;
		$sql = "SELECT e.rowid AS rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . $table . "_extrafields AS e";
		$sql .= " WHERE e.fk_object = " . $objectId;
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		if ($obj) {
			$rowid = (int) $obj->rowid;
		}
		$this->db->free($resql);

		if ($rowid > 0) {
			$sqlu = "UPDATE " . MAIN_DB_PREFIX . $table . "_extrafields SET demo = 1 WHERE rowid = " . $rowid;
			if (!$this->db->query($sqlu)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
		} else {
			$sqli = "INSERT INTO " . MAIN_DB_PREFIX . $table . "_extrafields (fk_object, demo)";
			$sqli .= " VALUES (" . $objectId . ", 1)";
			if (!$this->db->query($sqli)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
		}
		return 1;
	}

	/**
	 * Remove the demo rows of a table under one owner column, with
	 * their extrafields rows: only the rows the demo flag mark, the
	 * records of the users never leave.
	 *
	 * @param  string $table  The table element (ultimateimmo_immocost, ...)
	 * @param  string $column The owner column of the table (fk_owner)
	 * @param  int    $value  The rowid of the owner
	 * @return int            1 on success, strictly negative on error
	 */
	private function deleteDemoRows(string $table, string $column, int $value): int
	{
		$rowids = array();
		$sql = "SELECT t.rowid AS rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . $table . " AS t";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . $table . "_extrafields AS e ON e.fk_object = t.rowid";
		$sql .= " WHERE t." . $column . " = " . $value . " AND e.demo = 1";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$rowids[] = (int) $obj->rowid;
		}
		$this->db->free($resql);
		if (count($rowids) == 0) {
			return 1;
		}

		$idlist = join(',', $rowids);
		$sqld = "DELETE FROM " . MAIN_DB_PREFIX . $table . " WHERE rowid IN (" . $idlist . ")";
		if (!$this->db->query($sqld)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$sqle = "DELETE FROM " . MAIN_DB_PREFIX . $table . "_extrafields WHERE fk_object IN (" . $idlist . ")";
		if (!$this->db->query($sqle)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}
}
