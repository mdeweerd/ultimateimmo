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
 *              year-profile reports): the concrete test case of
 *              the declarations, a SCI at the income tax with
 *              its three associes, a SCI at the corporate tax,
 *              a natural person at the micro foncier, four
 *              properties at real addresses with their
 *              valuations, and the receipts and the property
 *              taxes of the previous civil year.
 *              Every identifier stays dynamic, it depends on the
 *              installation, and every record the case creates
 *              carries the demo extrafield so the demo page and
 *              the owner card offer the removal of the record
 *              and its dependencies.
 */

/**
 * Demo test case of the fiscalite part 2.
 *
 * The case lands through the button of the demo page
 * (fiscal/immodemo.php), never by itself: the module only records
 * what the user asks for, the removals stay explicit and the demo
 * extrafield decides what the removal touches. The dictionary rows
 * the case reads (the SCI_IR, SCI_IS and MICRO_FONCIER regimes, the
 * taxe fonciere cost type) are the rows the activation seeds; a
 * company outside France receives them right here the way the
 * activation seeds a French company, and they stay when the case
 * goes.
 */

dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immoproperty.class.php');
dol_include_once('/ultimateimmo/class/immocoprolot.class.php');
dol_include_once('/ultimateimmo/class/immoreceipt.class.php');
dol_include_once('/ultimateimmo/class/immocost.class.php');
dol_include_once('/ultimateimmo/class/immovaluation.class.php');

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
	 * Create the demo case: the SCI owner of the SCI_IR regime with
	 * its three associes and two properties (the copropriete of the
	 * rue de Rivoli and a second building at Olivet), the SCI owner
	 * of the SCI_IS regime with its commercial building of Nice, the
	 * natural person owner of the MICRO_FONCIER regime with its
	 * lodging at the Jardin du Luxembourg, the lots of the associes
	 * (600, 250 and 150 tantiemes), the five receipts and the two
	 * taxe fonciere cost lines of the previous civil year, and the
	 * valuations of its four properties: the purchase price and
	 * the yearly agency estimates, every proof clearly fictive.
	 * The addresses are real public places (public streets without a
	 * number, the public park and the seat of the Dolibarr
	 * association at Olivet, a public registry address) so the price
	 * search sources of the specification resolve them, the
	 * fictional names carry the fictif marker and every record that
	 * owns an extrafields table carries the demo flag.
	 *
	 * @param  User $user The user asking for the case
	 * @return int        The rowid of the SCI owner of the IR regime, strictly negative on error
	 */
	public function createCase(User $user): int
	{
		global $conf;

		// The fiscal year of the case: the previous civil year, the
		// default of the declarations page.
		$nowarray = dol_getdate(dol_now());
		$year = (int) $nowarray['year'] - 1;

		// The fiscal classes of the owners of the case, seeded by
		// the activation for a French company and recorded right
		// here for another country, the way the activation seeds
		// France.
		$classirid = $this->ensureFiscalClass('SCI_IR', 'SCI at the income tax (demo)');
		if ($classirid <= 0) {
			return -1;
		}
		$classisid = $this->ensureFiscalClass('SCI_IS', 'SCI at the corporate tax (demo)');
		if ($classisid <= 0) {
			return -1;
		}
		$classppid = $this->ensureFiscalClass('MICRO_FONCIER', 'Natural person micro foncier (demo)');
		if ($classppid <= 0) {
			return -1;
		}

		// The taxe fonciere cost type the profile binds, the same
		// rule as the fiscal classes above.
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

		// The country of every address of the case: France, read
		// from the country dictionary of the core, so the cards
		// show a country instead of the empty placeholder and the
		// price search sources of the specification resolve it.
		$countryid = $this->fetchCountryId('FR');

		// The SCI of the income tax, the owner of the copropriete
		// and of a second building.
		$sciirid = $this->createDemoOwner($user, array(
			'ref' => 'ULTIMATEIMMO-DEMO-SCI-SOCIETE',
			'firstname' => 'SCI',
			'lastname' => 'Fictive Demo Immo IR',
			'email' => 'demo-sci@example.com',
			'address' => 'Rue de Rivoli',
			'zip' => '75004',
			'town' => 'Paris',
			'countryid' => $countryid,
			'classid' => $classirid,
		));
		if ($sciirid <= 0) {
			return -1;
		}

		// The three associes of the SCI, fictional natural persons
		// without any address: a fictional person never sits at a
		// real dwelling.
		$associeids = array();
		foreach (array('A', 'B', 'C') as $suffix) {
			$associeids[$suffix] = $this->createDemoOwner($user, array(
				'ref' => 'ULTIMATEIMMO-DEMO-SCI-ASSOCIE-' . $suffix,
				'firstname' => 'Associe ' . $suffix,
				'lastname' => 'Fictif Demo ' . $suffix,
				'email' => 'demo-sci-associe-' . strtolower($suffix) . '@example.com',
				'countryid' => $countryid,
			));
			if ($associeids[$suffix] <= 0) {
				return -1;
			}
		}

		// The SCI of the corporate tax, the owner of the commercial
		// building of Nice.
		$sciisid = $this->createDemoOwner($user, array(
			'ref' => 'ULTIMATEIMMO-DEMO-SCI-IS',
			'firstname' => 'SCI',
			'lastname' => 'Fictive Demo Immo IS',
			'email' => 'demo-sci-is@example.com',
			'address' => 'Avenue Jean Medecin',
			'zip' => '06000',
			'town' => 'Nice',
			'countryid' => $countryid,
			'classid' => $classisid,
		));
		if ($sciisid <= 0) {
			return -1;
		}

		// The natural person of the micro foncier, the owner of the
		// lodging at the Jardin du Luxembourg.
		$proprioid = $this->createDemoOwner($user, array(
			'ref' => 'ULTIMATEIMMO-DEMO-PROPRIETAIRE',
			'firstname' => 'Proprietaire',
			'lastname' => 'Fictif Demo Micro',
			'email' => 'demo-proprietaire@example.com',
			'countryid' => $countryid,
			'classid' => $classppid,
		));
		if ($proprioid <= 0) {
			return -1;
		}

		// The properties of the case, at real addresses so the
		// price search sources of the specification resolve them:
		// public streets without a number, the public park and the
		// seat of the Dolibarr association at Olivet, never the
		// dwelling of a real person.
		$propertyirid = $this->createDemoProperty($user, array(
			'ref' => 'ULTIMATEIMMO-DEMO-SCI-IMMEUBLE',
			'fk_owner' => $sciirid,
			'address' => 'Rue de Rivoli',
			'zip' => '75004',
			'town' => 'Paris',
			'countryid' => $countryid,
			'area' => '300',
		));
		if ($propertyirid <= 0) {
			return -1;
		}
		$propertyir2id = $this->createDemoProperty($user, array(
			'ref' => 'ULTIMATEIMMO-DEMO-SCI-IMMEUBLE-OLIVET',
			'fk_owner' => $sciirid,
			'address' => '265 rue de la Vallee',
			'zip' => '45160',
			'town' => 'Olivet',
			'countryid' => $countryid,
			'area' => '150',
		));
		if ($propertyir2id <= 0) {
			return -1;
		}
		$propertyisid = $this->createDemoProperty($user, array(
			'ref' => 'ULTIMATEIMMO-DEMO-SCI-IS-IMMEUBLE',
			'fk_owner' => $sciisid,
			'address' => 'Avenue Jean Medecin',
			'zip' => '06000',
			'town' => 'Nice',
			'countryid' => $countryid,
			'area' => '90',
		));
		if ($propertyisid <= 0) {
			return -1;
		}
		$propertypid = $this->createDemoProperty($user, array(
			'ref' => 'ULTIMATEIMMO-DEMO-PROPRIETAIRE-LOGEMENT',
			'fk_owner' => $proprioid,
			'address' => 'Jardin du Luxembourg',
			'zip' => '75006',
			'town' => 'Paris',
			'countryid' => $countryid,
			'area' => '35',
		));
		if ($propertypid <= 0) {
			return -1;
		}

		// The three lots of the associes, 600, 250 and 150 tantiemes
		// of the copropriete.
		foreach (array('A' => 600, 'B' => 250, 'C' => 150) as $suffix => $tantiemes) {
			$lot = new ImmoCoproLot($this->db);
			$lot->ref = 'ULTIMATEIMMO-DEMO-SCI-LOT-' . $suffix;
			$lot->label = 'ULTIMATEIMMO-DEMO Lot ' . $suffix;
			$lot->fk_property = $propertyirid;
			$lot->fk_owner = $associeids[$suffix];
			$lot->tantiemes = $tantiemes;
			$lot->status = 1;
			$lotid = $lot->create($user);
			if (!$lotid || $lotid < 0) {
				$this->error = $lot->error . ($lotid < 0 ? ' (' . $lotid . ')' : '');
				return -1;
			}
		}

		// The receipts of the case inside the fiscal year, the
		// civil year of a receipt its echeance date: the two of the
		// SCI IR on its copropriete, the two of the SCI IS on its
		// commercial building and the one of the natural person.
		$receiptspecs = array(
			array('ULTIMATEIMMO-DEMO-SCI-RECEIPT-1', 'Loyer janvier', $propertyirid, $sciirid, 1, 31, '5000'),
			array('ULTIMATEIMMO-DEMO-SCI-RECEIPT-2', 'Loyer avril', $propertyirid, $sciirid, 4, 30, '3000'),
			array('ULTIMATEIMMO-DEMO-SCI-IS-RECEIPT-1', 'Loyer fevrier', $propertyisid, $sciisid, 2, 28, '2000'),
			array('ULTIMATEIMMO-DEMO-SCI-IS-RECEIPT-2', 'Loyer aout', $propertyisid, $sciisid, 8, 31, '2000'),
			array('ULTIMATEIMMO-DEMO-PROPRIETAIRE-RECEIPT-1', 'Loyer octobre', $propertypid, $proprioid, 10, 31, '950'),
		);
		foreach ($receiptspecs as $receiptspec) {
			$receiptid = $this->createDemoReceipt(
				$user,
				$receiptspec[0],
				$receiptspec[1],
				$receiptspec[2],
				$receiptspec[3],
				$receiptspec[4],
				$receiptspec[5],
				$receiptspec[6],
				$year
			);
			if ($receiptid <= 0) {
				return -1;
			}
		}

		// The taxe fonciere cost lines of the year on the
		// COSTTYPE011 the profile binds.
		$costirid = $this->createDemoCost($user, 'ULTIMATEIMMO-DEMO-SCI-COST-1', 'ULTIMATEIMMO-DEMO Taxe fonciere', $propertyirid, $sciirid, $costtypeid, '1000', $year);
		if ($costirid <= 0) {
			return -1;
		}
		$costisid = $this->createDemoCost($user, 'ULTIMATEIMMO-DEMO-SCI-IS-COST-1', 'ULTIMATEIMMO-DEMO Taxe fonciere SCI IS', $propertyisid, $sciisid, $costtypeid, '800', $year);
		if ($costisid <= 0) {
			return -1;
		}

		// The valuations of the four properties, three per property:
		// the purchase price and the two yearly agency estimates,
		// the values the valuation charts read. The valuations carry
		// no extrafields table, the ref prefix of the case carries
		// the scope of the removals.
		$valspecs = array(
			array('A1', $propertyirid, 'Achat fictif Rue de Rivoli (demo)', 'purchase_price', 2019, 3, 12, '2400000'),
			array('A2', $propertyirid, 'Estimation fictive 2024 Rue de Rivoli (demo)', 'agency_estimate', 2024, 1, 1, '2600000'),
			array('A3', $propertyirid, 'Estimation fictive 2025 Rue de Rivoli (demo)', 'agency_estimate', 2025, 1, 1, '2700000'),
			array('B1', $propertyir2id, 'Achat fictif Olivet (demo)', 'purchase_price', 2018, 5, 20, '180000'),
			array('B2', $propertyir2id, 'Estimation fictive 2024 Olivet (demo)', 'agency_estimate', 2024, 1, 1, '190000'),
			array('B3', $propertyir2id, 'Estimation fictive 2025 Olivet (demo)', 'agency_estimate', 2025, 1, 1, '195000'),
			array('C1', $propertyisid, 'Achat fictif Nice (demo)', 'purchase_price', 2021, 2, 10, '450000'),
			array('C2', $propertyisid, 'Estimation fictive 2024 Nice (demo)', 'agency_estimate', 2024, 1, 1, '480000'),
			array('C3', $propertyisid, 'Estimation fictive 2025 Nice (demo)', 'agency_estimate', 2025, 1, 1, '495000'),
			array('D1', $propertypid, 'Achat fictif Jardin du Luxembourg (demo)', 'purchase_price', 2017, 6, 15, '320000'),
			array('D2', $propertypid, 'Estimation fictive 2024 Jardin du Luxembourg (demo)', 'agency_estimate', 2024, 1, 1, '340000'),
			array('D3', $propertypid, 'Estimation fictive 2025 Jardin du Luxembourg (demo)', 'agency_estimate', 2025, 1, 1, '350000')
		);
		foreach ($valspecs as $valspec) {
			$valuationid = $this->createDemoValuation(
				$user,
				'ULTIMATEIMMO-DEMO-VAL-' . $valspec[0],
				$valspec[2],
				$valspec[1],
				$valspec[3],
				$valspec[4],
				$valspec[5],
				$valspec[6],
				$valspec[7]
			);
			if ($valuationid <= 0) {
				return -1;
			}
		}

		return $sciirid;
	}

	/**
	 * Remove every demo entry of the module and its dependencies:
	 * the costs, the receipts, the valuations, the copropriete
	 * lots, the properties and the owners the demo flag marks,
	 * dictionary rows staying.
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
	 * its demo receipts, the valuations of its demo properties,
	 * the copropriete lots it owns or that hang on its demo
	 * properties, its demo properties, then the owner row itself
	 * with its demo marker.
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

		// The valuations of the demo properties: no extrafields
		// table, the ref prefix of the case carries the scope.
		if (count($propertyids) > 0) {
			$sqlv = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immovaluation"
				. " WHERE ref LIKE 'ULTIMATEIMMO-DEMO-VAL-%' AND fk_property IN (" . join(',', $propertyids) . ")";
			if (!$this->db->query($sqlv)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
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
	 * Fetch the rowid of a fiscal class dictionary row, recording
	 * the row when the installation holds none: the rows the
	 * activation seeds for a French company land right here for
	 * another country, the way the activation seeds France.
	 *
	 * @param  string $ref   The ref of the fiscal class (SCI_IR)
	 * @param  string $label The label of the row a fresh insert carries
	 * @return int           The rowid, 0 or strictly negative on error
	 */
	private function ensureFiscalClass(string $ref, string $label): int
	{
		global $conf;

		$classid = $this->fetchFiscalClassId($ref);
		if ($classid > 0) {
			return $classid;
		}
		$sqlc = "INSERT INTO " . MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class (ref, entity, label, active)"
			. " VALUES ('" . $this->db->escape($ref) . "', " . (int) $conf->entity . ", '" . $this->db->escape($label) . "', 1)";
		if (!$this->db->query($sqlc)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$classid = (int) $this->db->last_insert_id(MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class");
		if ($classid <= 0) {
			$this->error = 'ImmoFiscalDemoNoFiscalClass';
			return -1;
		}
		return $classid;
	}

	/**
	 * Fetch the rowid of a country of the core dictionary by its
	 * ISO code.
	 *
	 * @param  string $code The ISO code of the country (FR)
	 * @return int          The rowid, 0 when the code is not recorded
	 */
	private function fetchCountryId(string $code): int
	{
		$sql = "SELECT c.rowid AS rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . "c_country AS c";
		$sql .= " WHERE c.code = '" . $this->db->escape($code) . "'";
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
	 * Create one owner of the case and set its demo flag: the
	 * fictional names carry the fictif marker, the SCIs sit at a
	 * real public address and the fictional natural persons carry
	 * none, a fictional person never sits at a real dwelling.
	 *
	 * @param  User                      $user The user asking for the case
	 * @param  array<string, string|int> $spec The fields of the owner (ref, firstname, lastname, email, address, zip, town, countryid, classid)
	 * @return int         The rowid of the owner, strictly negative on error
	 */
	private function createDemoOwner(User $user, array $spec): int
	{
		$owner = new ImmoOwner($this->db);
		$owner->ref = $spec['ref'];
		$owner->civility_id = '3';
		$owner->firstname = $spec['firstname'];
		$owner->lastname = $spec['lastname'];
		$owner->email = $spec['email'];
		if (!empty($spec['address'])) {
			$owner->address = $spec['address'];
			$owner->zip = $spec['zip'];
			$owner->town = $spec['town'];
		}
		if (!empty($spec['countryid'])) {
			$owner->country_id = (int) $spec['countryid'];
		}
		if (!empty($spec['classid'])) {
			$owner->fk_fiscal_class = (int) $spec['classid'];
		}
		$owner->status = 1;
		$ownerid = $owner->create($user);
		if (!$ownerid || $ownerid < 0) {
			$this->error = $owner->error . ($ownerid < 0 ? ' (' . $ownerid . ')' : '');
			return -1;
		}
		$ownerid = (int) $ownerid;
		if ($this->markDemo('ultimateimmo_immoowner', $ownerid) < 0) {
			return -1;
		}
		return $ownerid;
	}

	/**
	 * Create one property of the case and set its demo flag. The
	 * create of the module rewrites the ref to the rowid, so the
	 * removals never rely on the ref: the demo extrafield carries
	 * the marker.
	 *
	 * @param  User                      $user The user asking for the case
	 * @param  array<string, string|int> $spec The fields of the property (ref, fk_owner, address, zip, town, countryid, area)
	 * @return int         The rowid of the property, strictly negative on error
	 */
	private function createDemoProperty(User $user, array $spec): int
	{
		$property = new ImmoProperty($this->db);
		$property->ref = $spec['ref'];
		$property->label = $spec['ref'];
		$property->fk_owner = (int) $spec['fk_owner'];
		$property->property_type_id = 1;
		$property->address = $spec['address'];
		$property->zip = $spec['zip'];
		$property->town = $spec['town'];
		if (!empty($spec['countryid'])) {
			$property->country_id = (int) $spec['countryid'];
		}
		if (!empty($spec['area'])) {
			$property->area = $spec['area'];
		}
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
		return $propertyid;
	}

	/**
	 * Create one receipt of the case and set its demo flag, the
	 * civil year of a receipt its echeance date.
	 *
	 * @param  User    $user       The user asking for the case
	 * @param  string  $ref        The ref of the receipt
	 * @param  string  $label      The label of the receipt, the DEMO prefix added
	 * @param  int     $propertyid The rowid of the property the receipt rents
	 * @param  int     $ownerid    The rowid of the owner the receipt pays
	 * @param  int     $month      The month of the echeance date
	 * @param  int     $day        The day of the echeance date
	 * @param  string  $amount     The rent amount
	 * @param  int     $year       The civil year of the case
	 * @return int                 The rowid of the receipt, strictly negative on error
	 */
	private function createDemoReceipt(User $user, string $ref, string $label, int $propertyid, int $ownerid, int $month, int $day, string $amount, int $year): int
	{
		$receipt = new ImmoReceipt($this->db);
		$receipt->ref = $ref;
		$receipt->label = 'ULTIMATEIMMO-DEMO ' . $label;
		$receipt->fk_property = $propertyid;
		$receipt->fk_owner = $ownerid;
		$receipt->date_echeance = dol_mktime(12, 0, 0, $month, $day, $year);
		$receipt->rentamount = $amount;
		$receipt->chargesamount = '0';
		$receipt->paye = 1;
		$receiptid = $receipt->create($user);
		if (!$receiptid || $receiptid < 0) {
			$this->error = $receipt->error . ($receiptid < 0 ? ' (' . $receiptid . ')' : '');
			return -1;
		}
		$receiptid = (int) $receiptid;
		if ($this->markDemo('ultimateimmo_immoreceipt', $receiptid) < 0) {
			return -1;
		}
		return $receiptid;
	}

	/**
	 * Create one taxe fonciere cost line of the case and set its
	 * demo flag.
	 *
	 * @param  User   $user       The user asking for the case
	 * @param  string $ref        The ref of the cost line
	 * @param  string $label      The label of the cost line
	 * @param  int    $propertyid The rowid of the property the cost weighs on
	 * @param  int    $ownerid    The rowid of the owner the cost weighs on
	 * @param  int    $costtypeid The rowid of the taxe fonciere cost type
	 * @param  string $amount     The amount of the cost
	 * @param  int    $year       The civil year of the case
	 * @return int                The rowid of the cost, strictly negative on error
	 */
	private function createDemoCost(User $user, string $ref, string $label, int $propertyid, int $ownerid, int $costtypeid, string $amount, int $year): int
	{
		$cost = new ImmoCost($this->db);
		$cost->ref = $ref;
		$cost->label = $label;
		$cost->fk_property = $propertyid;
		$cost->fk_owner = $ownerid;
		$cost->fk_cost_type = $costtypeid;
		$cost->amount = $amount;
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
		$costid = (int) $costid;
		if ($this->markDemo('ultimateimmo_immocost', $costid) < 0) {
			return -1;
		}
		return $costid;
	}

	/**
	 * Create one valuation of the case: the valuations carry no
	 * extrafields table, the ref prefix of the case carries the
	 * scope of the removals, every proof clearly fictive.
	 *
	 * @param  User   $user       The user asking for the case
	 * @param  string $ref        The ref of the valuation
	 * @param  string $label      The label of the valuation
	 * @param  int    $propertyid The rowid of the valued property
	 * @param  string $method     The valuation method
	 * @param  int    $year       The year of the valuation date
	 * @param  int    $month      The month of the valuation date
	 * @param  int    $day        The day of the valuation date
	 * @param  string $value      The valued amount
	 * @return int                The rowid of the valuation, strictly negative on error
	 */
	private function createDemoValuation(User $user, string $ref, string $label, int $propertyid, string $method, int $year, int $month, int $day, string $value): int
	{
		$valuation = new ImmoValuation($this->db);
		$valuation->ref = $ref;
		$valuation->label = $label;
		$valuation->fk_property = $propertyid;
		$valuation->valuation_date = dol_mktime(12, 0, 0, $month, $day, $year);
		$valuation->value = (float) $value;
		$valuation->method = $method;
		$valuation->proof = 'Fictif (demo)';
		$valuation->status = 1;
		$valuationid = $valuation->create($user);
		if (!$valuationid || $valuationid < 0) {
			$this->error = $valuation->error . ($valuationid < 0 ? ' (' . $valuationid . ')' : '');
			return -1;
		}
		return (int) $valuationid;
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
