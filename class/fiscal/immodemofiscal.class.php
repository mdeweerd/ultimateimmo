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
 * \file        class/fiscal/immodemofiscal.class.php
 * \ingroup     ultimateimmo
 * \brief       Demo test case of the fiscalite part 2
 *              (SPECIFICATION.md, the fiscalite menu and the
 *              year-profile reports): the concrete test case of
 *              the declarations, a SCI at the income tax with
 *              its three associes, a SCI at the corporate tax,
 *              a natural person at the micro foncier, four
 *              properties at real addresses with their
 *              valuations, the receipts and the property taxes
 *              of the previous civil year, the amortization
 *              registers and the loans of the buildings, and
 *              every receipt paid reading validated.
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
dol_include_once('/ultimateimmo/class/immoassociate.class.php');
dol_include_once('/ultimateimmo/class/immoreceipt.class.php');
dol_include_once('/ultimateimmo/class/immocost.class.php');
dol_include_once('/ultimateimmo/class/immovaluation.class.php');
dol_include_once('/ultimateimmo/class/immorenter.class.php');
dol_include_once('/ultimateimmo/class/immorent.class.php');
dol_include_once('/ultimateimmo/class/immopayment.class.php');
dol_include_once('/ultimateimmo/class/immocompteur.class.php');
dol_include_once('/ultimateimmo/class/immocompteur_cost.class.php');
dol_include_once('/ultimateimmo/class/immosyndiccall.class.php');
dol_include_once('/ultimateimmo/class/immosyndiccall_line.class.php');
dol_include_once('/ultimateimmo/class/immoproperty_amort.class.php');
dol_include_once('/ultimateimmo/class/immoloan.class.php');

class ImmoDemoFiscal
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

		// The co-owner shares of the SCI: the record stands for its
		// three holders, the shares of bare ownership and of usufruct
		// equal (the full ownership of the case) and summing to the
		// millieme denominator of the record (1000).
		foreach (array('A' => 400, 'B' => 300, 'C' => 300) as $suffix => $tantiemes) {
			$coownershareid = $this->createDemoCoOwner($user, $sciirid, $associeids[$suffix], $tantiemes);
			if ($coownershareid <= 0) {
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
		// lodging at the Jardin du Luxembourg. The person carries
		// an address at a public street, the quittance of its
		// receipts reading the address of the bailleur, the way
		// the SCI carry theirs.
		$proprioid = $this->createDemoOwner($user, array(
			'ref' => 'ULTIMATEIMMO-DEMO-PROPRIETAIRE',
			'firstname' => 'Proprietaire',
			'lastname' => 'Fictif Demo Micro',
			'email' => 'demo-proprietaire@example.com',
			'address' => 'Rue de Vaugirard',
			'zip' => '75006',
			'town' => 'Paris',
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

		// The rental chain of the case: two fictional renters (a
		// natural person and the gerant of a fictional company),
		// a residential lease on the lodging of the natural
		// person and a commercial lease on the building of the SCI
		// IS, five linked receipts with the payments of the paid
		// ones, the december receipt staying unpaid. The
		// properties of the SCI IR stay out of the chain: the
		// figures of its declarations keep their asserted rents
		// and costs.
		$renterpid = $this->createDemoRenter($user, array(
			'ref' => 'ULTIMATEIMMO-DEMO-LOCATAIRE-LOGEMENT',
			'firstname' => 'Locataire',
			'lastname' => 'Fictif Demo Logement',
			'email' => 'demo-locataire-logement@example.com',
			'birth' => array(1990, 6, 12),
		));
		if ($renterpid <= 0) {
			return -1;
		}
		$renterisid = $this->createDemoRenter($user, array(
			'ref' => 'ULTIMATEIMMO-DEMO-LOCATAIRE-COMMERCE',
			'firstname' => 'Gerant',
			'lastname' => 'Fictif Demo Commerce',
			'email' => 'demo-locataire-commerce@example.com',
			'birth' => array(1985, 3, 25),
			'societe' => 'Societe Fictive Demo SARL',
		));
		if ($renterisid <= 0) {
			return -1;
		}

		// The two leases of the chain, one residential and one
		// commercial.
		$rentpid = $this->createDemoRent($user, array(
			'fk_property' => $propertypid,
			'fk_owner' => $proprioid,
			'fk_renter' => $renterpid,
			'location_type_id' => 1,
			'rentamount' => '950',
			'chargesamount' => '120',
			'deposit' => '950',
			'date_start' => array($year, 1, 5),
			'date_end' => array($year + 3, 1, 4),
		));
		if ($rentpid <= 0) {
			return -1;
		}
		$rentisid = $this->createDemoRent($user, array(
			'fk_property' => $propertyisid,
			'fk_owner' => $sciisid,
			'fk_renter' => $renterisid,
			'location_type_id' => 1,
			'rentamount' => '2000',
			'chargesamount' => '300',
			'deposit' => '4000',
			'date_start' => array($year, 2, 1),
			'date_end' => array($year + 9, 1, 31),
		));
		if ($rentisid <= 0) {
			return -1;
		}

		// The linked receipts of the two leases inside the civil
		// year of the case, with the payments of the paid ones:
		// a payment comes the month after the echeance of its
		// receipt, by transfer, the whole receipt (the rent and
		// the charges).
		$paymentmodeid = $this->fetchPaymentModeId('VIR');
		if ($paymentmodeid < 0) {
			return -1;
		}
		$numpayment = 0;
		$rentreceiptspecs = array(
			array('ULTIMATEIMMO-DEMO-LOCATION-RECEIPT-1', 'Loyer octobre logement', $propertypid, $proprioid, 10, 31, '950', '120', $rentpid, $renterpid, 1),
			array('ULTIMATEIMMO-DEMO-LOCATION-RECEIPT-2', 'Loyer novembre logement', $propertypid, $proprioid, 11, 30, '950', '120', $rentpid, $renterpid, 1),
			array('ULTIMATEIMMO-DEMO-LOCATION-RECEIPT-3', 'Loyer decembre logement', $propertypid, $proprioid, 12, 31, '950', '120', $rentpid, $renterpid, 0),
			array('ULTIMATEIMMO-DEMO-COMMERCE-RECEIPT-1', 'Loyer mars commerce', $propertyisid, $sciisid, 3, 31, '2000', '300', $rentisid, $renterisid, 1),
			array('ULTIMATEIMMO-DEMO-COMMERCE-RECEIPT-2', 'Loyer septembre commerce', $propertyisid, $sciisid, 9, 30, '2000', '300', $rentisid, $renterisid, 1),
		);
		foreach ($rentreceiptspecs as $rentreceiptspec) {
			$receiptid = $this->createDemoReceipt(
				$user,
				$rentreceiptspec[0],
				$rentreceiptspec[1],
				$rentreceiptspec[2],
				$rentreceiptspec[3],
				$rentreceiptspec[4],
				$rentreceiptspec[5],
				$rentreceiptspec[6],
				$year,
				$rentreceiptspec[8],
				$rentreceiptspec[9],
				$rentreceiptspec[7],
				$rentreceiptspec[10]
			);
			if ($receiptid <= 0) {
				return -1;
			}
			if ($rentreceiptspec[10] == 1) {
				$numpayment++;
				$paymentid = $this->createDemoPayment(
					$user,
					$receiptid,
					$rentreceiptspec[8],
					$rentreceiptspec[9],
					$rentreceiptspec[2],
					$rentreceiptspec[3],
					$rentreceiptspec[6],
					$rentreceiptspec[7],
					$rentreceiptspec[4],
					$year,
					$paymentmodeid,
					'VIR-DEMO-' . $numpayment
				);
				if ($paymentid <= 0) {
					return -1;
				}
			}
		}

		// The meters of the case: three demo types of the compteur
		// dictionary, seven dated readings on three properties
		// (the water and the electricity of the lodging, the
		// electricity of the commercial building, the water of the
		// Olivet building) and the annual cost rows of the demo
		// year. The types stay when the case goes, the way the
		// fiscal classes stay.
		$cpteautypeid = $this->ensureCompteurType('ULTIMATEIMMO-DEMO-CPT-TYPE-EAU', 'Eau (demo)');
		if ($cpteautypeid <= 0) {
			return -1;
		}
		$cptelectypeid = $this->ensureCompteurType('ULTIMATEIMMO-DEMO-CPT-TYPE-ELEC', 'Electricite (demo)');
		if ($cptelectypeid <= 0) {
			return -1;
		}
		$cptchautypeid = $this->ensureCompteurType('ULTIMATEIMMO-DEMO-CPT-TYPE-CHAUFFAGE', 'Chauffage (demo)');
		if ($cptchautypeid <= 0) {
			return -1;
		}
		$compteurspecs = array(
			array($cpteautypeid, $propertypid, 'Compteur eau logement (demo)', array($year, 1, 15), '96'),
			array($cpteautypeid, $propertypid, 'Compteur eau logement (demo)', array($year, 12, 15), '138'),
			array($cptelectypeid, $propertypid, 'Compteur electricite logement (demo)', array($year, 1, 15), '2104'),
			array($cptelectypeid, $propertypid, 'Compteur electricite logement (demo)', array($year, 12, 15), '2462'),
			array($cptelectypeid, $propertyisid, 'Compteur electricite commerce (demo)', array($year, 1, 20), '5310'),
			array($cptelectypeid, $propertyisid, 'Compteur electricite commerce (demo)', array($year, 12, 20), '6188'),
			array($cpteautypeid, $propertyir2id, 'Compteur eau Olivet (demo)', array($year, 6, 30), '52'),
		);
		foreach ($compteurspecs as $compteurspec) {
			$compteurid = $this->createDemoCompteur($user, $compteurspec[0], $compteurspec[1], $compteurspec[2], $compteurspec[3], $compteurspec[4]);
			if ($compteurid <= 0) {
				return -1;
			}
		}
		$compteurcostid = $this->createDemoCompteurCost($user, $cpteautypeid, $year, '180');
		if ($compteurcostid <= 0) {
			return -1;
		}
		$compteurcostid = $this->createDemoCompteurCost($user, $cptelectypeid, $year, '950');
		if ($compteurcostid <= 0) {
			return -1;
		}

		// The rental charges of the case: the teom of the lodging
		// recovered on the tenant, the entretien of the commercial
		// building carried by the call of funds of the copro, its
		// recovery split shared. The cost types read from the
		// dictionary the activation seeds, recorded here the way
		// the fiscal classes are recorded.
		$teomtypeid = $this->ensureCostType('COSTTYPE004', 'Teom (demo)');
		if ($teomtypeid <= 0) {
			return -1;
		}
		$teomcostid = $this->createDemoCost($user, 'ULTIMATEIMMO-DEMO-CHARGE-TEOM', 'ULTIMATEIMMO-DEMO Teom logement', $propertypid, $proprioid, $teomtypeid, '180', $year, 1, 2);
		if ($teomcostid <= 0) {
			return -1;
		}
		$entretientypeid = $this->ensureCostType('COSTTYPE001', 'Entretien (demo)');
		if ($entretientypeid <= 0) {
			return -1;
		}
		$entretiencostid = $this->createDemoCost($user, 'ULTIMATEIMMO-DEMO-CHARGE-ENTRETIEN', 'ULTIMATEIMMO-DEMO Entretien commerce', $propertyisid, $sciisid, $entretientypeid, '350', $year, 2, 3);
		if ($entretiencostid <= 0) {
			return -1;
		}

		// The calls of funds of the copropriete, two calls of the
		// demo year on the building of the SCI IR: the first one
		// clean and validated, the second one carrying the errors
		// the error report lists (one classification conflict and
		// one reconciliation gap).
		$call1id = $this->createDemoSyndicCall($user, 'ULTIMATEIMMO-DEMO-APPEL-1', 'Appel de fonds T1 (demo)', $propertyirid, array($year, 3, 31), '1500', array(
			array('Entretien ascenseur (demo)', '600', 'Recuperable locataire', 'locataire', 'locataire', 1),
			array('Travaux ravalement facade (demo)', '900', 'Non recuperable bailleur', 'bailleur', 'bailleur', 1),
		));
		if ($call1id <= 0) {
			return -1;
		}
		$call2id = $this->createDemoSyndicCall($user, 'ULTIMATEIMMO-DEMO-APPEL-2', 'Appel de fonds T3 (demo)', $propertyirid, array($year, 9, 30), '2000', array(
			array('Entretien immeuble (demo)', '800', 'Recuperable locataire', 'locataire', 'locataire', 0),
			array('Honoraires syndic (demo)', '700', 'Recuperable locataire', '', 'bailleur', 0),
			array('Provision chauffage (demo)', '400', 'Provision', '', 'locataire', 0),
		));
		if ($call2id <= 0) {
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

		// The amortization registers of the case, one on the
		// lodging of the natural person and one on the commercial
		// building of the SCI IS (its 2072-C-SD already carries
		// the depreciation, so its register reads its double count
		// guard): the registers store no computed line, the list
		// states the registers, and the fiscal figures read the
		// receipts and the costs only, the registers change
		// nothing of the asserted declarations.
		$amortid = $this->createDemoAmort($user, 'Amortissement logement', $propertypid, $proprioid, '320000', '0.15', 25, array(2017, 6, 15), 0);
		if ($amortid <= 0) {
			return -1;
		}
		$amortid = $this->createDemoAmort($user, 'Amortissement commerce Nice', $propertyisid, $sciisid, '450000', '0.10', 25, array(2021, 2, 10), 1);
		if ($amortid <= 0) {
			return -1;
		}

		// The loans of the case, two on the commercial building of
		// the SCI IS the way a property carries its principal loan
		// and its works loan (the maintenance chat of the
		// 2026-12-05): no schedule line is stored, the list states
		// the loans, and the interests of the declarations read
		// the stored schedules only, so the asserted figures of
		// the case stay.
		$loanid = $this->createDemoLoan($user, 'Pret principal Nice', $propertyisid, $sciisid, '300000', '3.5', '0.12', 240, array(2021, 3, 1));
		if ($loanid <= 0) {
			return -1;
		}
		$loanid = $this->createDemoLoan($user, 'Pret travaux Nice', $propertyisid, $sciisid, '50000', '4.2', '0.10', 120, array(2023, 1, 5));
		if ($loanid <= 0) {
			return -1;
		}

		return $sciirid;
	}

	/**
	 * Remove every demo entry of the module and its dependencies:
	 * the costs, the receipts, the valuations, the amortization
	 * registers and the loans with their stored lines, the
	 * copropriete lots, the properties and the owners the demo
	 * flag marks, dictionary rows staying.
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

		// The annual meter costs of the case: they hang on the
		// demo meter types of the dictionary, the types staying the
		// way the fiscal classes stay.
		$sqlc = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocompteur_cost"
			. " WHERE fk_immocompteur_type IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type"
			. " WHERE ref LIKE 'ULTIMATEIMMO-DEMO-CPT-TYPE-%')";
		if (!$this->db->query($sqlc)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return $removed;
	}

	/**
	 * Remove one demo owner and its dependencies: its demo costs,
	 * its demo receipts, the valuations of its demo properties,
	 * the amortization registers and the loans of its demo
	 * properties with their stored lines, the copropriete lots it
	 * owns or that hang on its demo properties, its demo
	 * properties, then the owner row itself with its demo marker.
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
		$sql .= " WHERE e.fk_object = " . ((int) $ownerId) . " AND e.demo = 1";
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
		$sql .= " WHERE p.fk_owner = " . ((int) $ownerId) . " AND pe.demo = 1";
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

		// The demo payments and the demo leases of the owner: the
		// rental chain goes before the renters, the orphans the
		// cleanup below takes.
		if ($this->deleteDemoRows('ultimateimmo_immopayment', 'fk_owner', $ownerId) < 0) {
			return -1;
		}
		if ($this->deleteDemoRows('ultimateimmo_immorent', 'fk_owner', $ownerId) < 0) {
			return -1;
		}

		// The valuations of the demo properties: no extrafields
		// table, the ref prefix of the case carries the scope.
		if (count($propertyids) > 0) {
			$sqlv = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immovaluation"
				. " WHERE ref LIKE 'ULTIMATEIMMO-DEMO-VAL-%' AND fk_property IN (" . $this->db->sanitize(join(',', $propertyids)) . ")";
			if (!$this->db->query($sqlv)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
		}

		// The meters of the demo properties: the readings carry
		// the demo flag, the properties scope them.
		if ($this->deleteDemoRowsIn('ultimateimmo_immocompteur', 'fk_immoproperty', $propertyids) < 0) {
			return -1;
		}

		// The copropriete lots of the case: the lots the owner owns
		// and the lots that hang on its demo properties. The lots
		// carry no extrafields table, the case scoping stays the
		// owner and its properties.
		$sqll = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocoprolot";
		$sqll .= " WHERE fk_owner = " . ((int) $ownerId);
		if (count($propertyids) > 0) {
			$sqll .= " OR fk_property IN (" . $this->db->sanitize(join(',', $propertyids)) . ")";
		}
		if (!$this->db->query($sqll)) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		// The co-owner shares of the case: no extrafields table, the
		// ref prefix of the case carries the scope, the rows reading
		// the record or one of its holders.
		$sqla = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoassociate";
		$sqla .= " WHERE ref LIKE 'ULTIMATEIMMO-DEMO-COOWN%'";
		$sqla .= " AND (fk_owner = " . ((int) $ownerId) . " OR fk_associate = " . ((int) $ownerId) . ")";
		if (!$this->db->query($sqla)) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		// The calls of funds on the demo properties of the owner
		// and their lines: no extrafields table, the ref prefix of
		// the case carries the scope.
		if ($this->deleteDemoSyndicCalls($propertyids) < 0) {
			return -1;
		}

		// The amortization registers and the loans of the demo
		// properties, with their stored lines: no extrafields
		// table, the properties scope them the way the valuations
		// read, the lines through their register or their loan.
		if (count($propertyids) > 0) {
			$propertylist = join(',', $propertyids);
			$sqla1 = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty_amort_line"
				. " WHERE fk_property_amort IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty_amort"
				. " WHERE fk_property IN (" . $this->db->sanitize($propertylist) . "))";
			if (!$this->db->query($sqla1)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$sqla2 = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty_amort"
				. " WHERE fk_property IN (" . $this->db->sanitize($propertylist) . ")";
			if (!$this->db->query($sqla2)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$sqll1 = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan_schedule"
				. " WHERE fk_loan IN (SELECT rowid FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan"
				. " WHERE fk_property IN (" . $this->db->sanitize($propertylist) . "))";
			if (!$this->db->query($sqll1)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			$sqll2 = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan"
				. " WHERE fk_property IN (" . $this->db->sanitize($propertylist) . ")";
			if (!$this->db->query($sqll2)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
		}

		// The demo properties of the owner, then the owner row with
		// its demo marker.
		if ($this->deleteDemoRows('ultimateimmo_immoproperty', 'fk_owner', $ownerId) < 0) {
			return -1;
		}
		$sqlo = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner WHERE rowid = " . ((int) $ownerId);
		if (!$this->db->query($sqlo)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$sqlm = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner_extrafields WHERE rowid = " . ((int) $markerrowid);
		if (!$this->db->query($sqlm)) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		// The demo renters no lease reads anymore: the rental chain
		// of the owner went, the renters of the case without any
		// remaining lease follow.
		if ($this->deleteOrphanDemoRenters() < 0) {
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
	/**
	 * Create one co-owner share of the case: the share row of a
	 * holder of the SCI, its bare ownership and usufruct tantiemes
	 * equal (the full ownership of the case), the row marked by its
	 * ref prefix the removal reads, no extrafields table.
	 *
	 * @param  User $user        The user asking the creation
	 * @param  int  $sciId       The owner record several holders share
	 * @param  int  $associateId The owner row of the holder
	 * @param  int  $tantiemes   The share of the holder
	 * @return int               The rowid of the share, strictly negative on error
	 */
	private function createDemoCoOwner(User $user, int $sciId, int $associateId, int $tantiemes): int
	{
		$associate = new ImmoAssociate($this->db);
		$associate->ref = 'ULTIMATEIMMO-DEMO-COOWN-' . $associateId;
		$associate->fk_owner = $sciId;
		$associate->fk_associate = $associateId;
		$associate->tantiemes_np = $tantiemes;
		$associate->tantiemes_usu = $tantiemes;
		$associate->status = 1;
		$associateid = $associate->create($user);
		if (!$associateid || $associateid < 0) {
			$this->error = $associate->error . ($associateid < 0 ? ' (' . $associateid . ')' : '');
			return -1;
		}
		return (int) $associateid;
	}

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
	 * civil year of a receipt its echeance date. A paid receipt
	 * reads validated, the unpaid one stays a draft.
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
	 * @param  int     $rentid     The rowid of the lease of the receipt, 0 when the receipt stands alone
	 * @param  int     $renterid   The rowid of the renter of the receipt, 0 when the receipt stands alone
	 * @param  string  $charges    The charges amount of the receipt
	 * @param  int     $paye       The paid flag of the receipt, 1 paid and 0 unpaid
	 * @return int                 The rowid of the receipt, strictly negative on error
	 */
	private function createDemoReceipt(User $user, string $ref, string $label, int $propertyid, int $ownerid, int $month, int $day, string $amount, int $year, int $rentid = 0, int $renterid = 0, string $charges = '0', int $paye = 1): int
	{
		$receipt = new ImmoReceipt($this->db);
		$receipt->ref = $ref;
		$receipt->label = 'ULTIMATEIMMO-DEMO ' . $label;
		$receipt->fk_property = $propertyid;
		$receipt->fk_owner = $ownerid;
		if ($rentid > 0) {
			$receipt->fk_rent = $rentid;
		}
		if ($renterid > 0) {
			$receipt->fk_renter = $renterid;
		}
		$receipt->date_echeance = dol_mktime(12, 0, 0, $month, $day, $year);
		$receipt->rentamount = $amount;
		$receipt->chargesamount = $charges;
		$receipt->paye = $paye;
		// A paid receipt reads validated, the unpaid december appel
		// stays a draft (the maintenance chat of the 2026-12-05:
		// most receipts of the case never stay in brouillon).
		$receipt->status = $paye == 1 ? ImmoReceipt::STATUS_VALIDATED : ImmoReceipt::STATUS_DRAFT;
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
	 * Create one cost line of the case (a taxe fonciere line or a
	 * rental charge) and set its demo flag.
	 *
	 * @param  User   $user       The user asking for the case
	 * @param  string $ref        The ref of the cost line
	 * @param  string $label      The label of the cost line
	 * @param  int    $propertyid The rowid of the property the cost weighs on
	 * @param  int    $ownerid    The rowid of the owner the cost weighs on
	 * @param  int    $costtypeid The rowid of the taxe fonciere cost type
	 * @param  string $amount     The amount of the cost
	 * @param  int    $year       The civil year of the case
	 * @param  int    $support    The support of the charge (1 invoice, 2 copro call, 3 provision)
	 * @param  int    $recovery   The recovery of the charge (1 bailleur, 2 locataire, 3 shared)
	 * @return int                The rowid of the cost, strictly negative on error
	 */
	private function createDemoCost(User $user, string $ref, string $label, int $propertyid, int $ownerid, int $costtypeid, string $amount, int $year, int $support = 1, int $recovery = 1): int
	{
		$cost = new ImmoCost($this->db);
		$cost->ref = $ref;
		$cost->label = $label;
		$cost->fk_property = $propertyid;
		$cost->fk_owner = $ownerid;
		$cost->fk_cost_type = $costtypeid;
		$cost->amount = $amount;
		$cost->support = $support;
		$cost->recovery = $recovery;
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
	 * Create one amortization register of the case. The create of
	 * the module rewrites the ref to the rowid and the register
	 * carries no extrafields table, so the removals scope it
	 * through its property the way they scope the valuations; no
	 * computed line is stored, the register states its parameters.
	 *
	 * @param  User           $user       The user asking for the case
	 * @param  string         $label      The label of the register, the DEMO prefix added
	 * @param  int            $propertyid The rowid of the property the register amortizes
	 * @param  int            $ownerid    The rowid of the owner of the property
	 * @param  string         $price      The acquisition price of the property
	 * @param  string         $landshare  The share of the price the land carries
	 * @param  int            $duration   The duration of the amortization, in years
	 * @param  array<int, int> $date      The start date (year, month, day)
	 * @param  int            $guard      The double count guard, 1 when another declaration already carries the same depreciation
	 * @return int                         The rowid of the register, strictly negative on error
	 */
	private function createDemoAmort(User $user, string $label, int $propertyid, int $ownerid, string $price, string $landshare, int $duration, array $date, int $guard = 0): int
	{
		$amort = new ImmoPropertyAmort($this->db);
		$amort->label = 'ULTIMATEIMMO-DEMO ' . $label;
		$amort->fk_property = $propertyid;
		$amort->fk_owner = $ownerid;
		$amort->price_acquisition = $price;
		$amort->land_share = $landshare;
		$amort->duration_years = $duration;
		$amort->date_start = dol_mktime(12, 0, 0, $date[1], $date[2], $date[0]);
		$amort->double_count_guard = $guard;
		$amort->status = 1;
		$amortid = $amort->create($user);
		if (!$amortid || $amortid < 0) {
			$this->error = $amort->error . ($amortid < 0 ? ' (' . $amortid . ')' : '');
			return -1;
		}
		return (int) $amortid;
	}

	/**
	 * Create one loan of the case. The create of the module
	 * rewrites the ref to the rowid and the loan carries no
	 * extrafields table, so the removals scope it through its
	 * property the way they scope the valuations; no schedule
	 * line is stored, the loan states its parameters and the
	 * interests of the declarations read the stored schedules
	 * only.
	 *
	 * @param  User           $user           The user asking for the case
	 * @param  string         $label          The label of the loan, the DEMO prefix added
	 * @param  int            $propertyid     The rowid of the property the loan finances
	 * @param  int            $ownerid        The rowid of the owner of the property
	 * @param  string         $capital        The capital of the loan
	 * @param  string         $annualrate     The annual rate of the loan, in percent
	 * @param  string         $insurancerate  The yearly insurance rate, in percent
	 * @param  int            $durationmonths The duration of the loan, in months
	 * @param  array<int, int> $date          The start date (year, month, day)
	 * @return int                             The rowid of the loan, strictly negative on error
	 */
	private function createDemoLoan(User $user, string $label, int $propertyid, int $ownerid, string $capital, string $annualrate, string $insurancerate, int $durationmonths, array $date): int
	{
		$loan = new ImmoLoan($this->db);
		$loan->label = 'ULTIMATEIMMO-DEMO ' . $label;
		$loan->fk_property = $propertyid;
		$loan->fk_owner = $ownerid;
		$loan->capital = $capital;
		$loan->annual_rate = $annualrate;
		$loan->insurance_rate = $insurancerate;
		$loan->duration_months = $durationmonths;
		$loan->date_start = dol_mktime(12, 0, 0, $date[1], $date[2], $date[0]);
		$loan->status = 1;
		$loanid = $loan->create($user);
		if (!$loanid || $loanid < 0) {
			$this->error = $loan->error . ($loanid < 0 ? ' (' . $loanid . ')' : '');
			return -1;
		}
		return (int) $loanid;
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
		$sql .= " WHERE e.fk_object = " . ((int) $objectId);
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
			$sqlu = "UPDATE " . MAIN_DB_PREFIX . $table . "_extrafields SET demo = 1 WHERE rowid = " . ((int) $rowid);
			if (!$this->db->query($sqlu)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
		} else {
			$sqli = "INSERT INTO " . MAIN_DB_PREFIX . $table . "_extrafields (fk_object, demo)";
			$sqli .= " VALUES (" . ((int) $objectId) . ", 1)";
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
		$sqld = "DELETE FROM " . MAIN_DB_PREFIX . $table . " WHERE rowid IN (" . $this->db->sanitize($idlist) . ")";
		if (!$this->db->query($sqld)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$sqle = "DELETE FROM " . MAIN_DB_PREFIX . $table . "_extrafields WHERE fk_object IN (" . $this->db->sanitize($idlist) . ")";
		if (!$this->db->query($sqle)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 * Create one renter of the case, a fictional natural person
	 * (the gerant of a fictional company when the societe is
	 * given), and set its demo flag.
	 *
	 * @param  User   $user The user asking for the case
	 * @param  array{ref: string, firstname: string, lastname: string,
	 *            email: string, birth: array<int, int>, societe?: string} $spec
	 *          The renter fields: ref, firstname, lastname, email,
	 *                 birth (year, month, day) and the optional societe
	 * @return int         The rowid of the renter, strictly negative on error
	 */
	private function createDemoRenter(User $user, array $spec): int
	{
		$renter = new ImmoRenter($this->db);
		$renter->ref = $spec['ref'];
		$renter->civility_id = '3';
		$renter->firstname = $spec['firstname'];
		$renter->lastname = $spec['lastname'];
		$renter->email = $spec['email'];
		$renter->birth = dol_mktime(12, 0, 0, (int) $spec['birth'][1], (int) $spec['birth'][2], (int) $spec['birth'][0]);
		if (!empty($spec['societe'])) {
			$renter->societe = $spec['societe'];
		}
		$renter->status = 1;
		$renterid = $renter->create($user);
		if (!$renterid || $renterid < 0) {
			$this->error = $renter->error . ($renterid < 0 ? ' (' . $renterid . ')' : '');
			return -1;
		}
		$renterid = (int) $renterid;
		if ($this->markDemo('ultimateimmo_immorenter', $renterid) < 0) {
			return -1;
		}
		return $renterid;
	}

	/**
	 * Create one lease of the case and set its demo flag: the
	 * create of the module rewrites the ref to the rowid, the
	 * amounts the receipts of the chain read.
	 *
	 * @param  User   $user The user asking for the case
	 * @param  array{fk_property: int, fk_owner: int, fk_renter: int,
	 *            location_type_id: int, rentamount: string,
	 *            chargesamount: string, deposit: string,
	 *            date_start: array<int, int>, date_end: array<int, int>} $spec
	 *          The lease fields: fk_property, fk_owner, fk_renter,
	 *                 location_type_id, rentamount, chargesamount,
	 *                 deposit and date_start, date_end (year, month, day)
	 * @return int         The rowid of the lease, strictly negative on error
	 */
	private function createDemoRent(User $user, array $spec): int
	{
		$rent = new ImmoRent($this->db);
		$rent->fk_property = (int) $spec['fk_property'];
		$rent->fk_owner = (int) $spec['fk_owner'];
		$rent->fk_renter = (int) $spec['fk_renter'];
		$rent->location_type_id = (int) $spec['location_type_id'];
		$rent->rentamount = $spec['rentamount'];
		$rent->chargesamount = $spec['chargesamount'];
		$rent->totalamount = (string) ((float) $spec['rentamount'] + (float) $spec['chargesamount']);
		$rent->deposit = $spec['deposit'];
		$rent->date_start = dol_mktime(12, 0, 0, (int) $spec['date_start'][1], (int) $spec['date_start'][2], (int) $spec['date_start'][0]);
		$rent->date_end = dol_mktime(12, 0, 0, (int) $spec['date_end'][1], (int) $spec['date_end'][2], (int) $spec['date_end'][0]);
		$rent->status = 1;
		$rentid = $rent->create($user);
		if (!$rentid || $rentid < 0) {
			$this->error = $rent->error . ($rentid < 0 ? ' (' . $rentid . ')' : '');
			return -1;
		}
		$rentid = (int) $rentid;
		if ($this->markDemo('ultimateimmo_immorent', $rentid) < 0) {
			return -1;
		}
		return $rentid;
	}

	/**
	 * Create the payment of one paid receipt of the case and set
	 * its demo flag: by transfer, the month after the echeance,
	 * the whole receipt (the rent and the charges). The create of
	 * the payment opens its own transaction, the case never runs
	 * inside a wrapping one.
	 *
	 * @param  User    $user       The user asking for the case
	 * @param  int     $receiptid  The rowid of the paid receipt
	 * @param  int     $rentid     The rowid of the lease of the receipt
	 * @param  int     $renterid   The rowid of the renter of the receipt
	 * @param  int     $propertyid The rowid of the property the receipt rents
	 * @param  int     $ownerid    The rowid of the owner the receipt pays
	 * @param  string  $rent       The rent amount of the receipt
	 * @param  string  $charges    The charges amount of the receipt
	 * @param  int     $month      The month of the echeance date
	 * @param  int     $year       The civil year of the case
	 * @param  int     $modeid     The rowid of the payment mode (0 when unknown)
	 * @param  string  $number     The reference of the transfer
	 * @return int                 The rowid of the payment, strictly negative on error
	 */
	private function createDemoPayment(User $user, int $receiptid, int $rentid, int $renterid, int $propertyid, int $ownerid, string $rent, string $charges, int $month, int $year, int $modeid, string $number): int
	{
		$total = (string) ((float) $rent + (float) $charges);
		$payment = new ImmoPayment($this->db);
		$payment->fk_receipt = $receiptid;
		$payment->fk_rent = $rentid;
		$payment->fk_renter = $renterid;
		$payment->fk_property = $propertyid;
		$payment->fk_owner = $ownerid;
		$payment->date_payment = dol_mktime(12, 0, 0, $month + 1, 5, $year);
		$payment->amount = $total;
		$payment->amounts = array($receiptid => (float) $total);
		$payment->fk_mode_reglement = $modeid;
		$payment->num_payment = $number;
		$paymentid = $payment->create($user);
		if (!$paymentid || $paymentid < 0) {
			$this->error = $payment->error . ($paymentid < 0 ? ' (' . $paymentid . ')' : '');
			return -1;
		}
		$paymentid = (int) $paymentid;
		if ($this->markDemo('ultimateimmo_immopayment', $paymentid) < 0) {
			return -1;
		}
		return $paymentid;
	}

	/**
	 * Read the id of one payment mode of the core dictionary,
	 * 0 when the mode stays unknown.
	 *
	 * @param  string $code The code of the payment mode (VIR, ...)
	 * @return int          The id of the payment mode, 0 when missing
	 */
	private function fetchPaymentModeId(string $code): int
	{
		$sql = "SELECT p.id AS rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . "c_paiement AS p";
		$sql .= " WHERE p.code = '" . $this->db->escape($code) . "' AND p.active = 1";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		$modeid = 0;
		if ($obj) {
			$modeid = (int) $obj->rowid;
		}
		$this->db->free($resql);
		return $modeid;
	}

	/**
	 * Read or create one meter type of the compteur dictionary
	 * for the case, the way the fiscal classes are recorded: the
	 * dictionary row stays when the case goes.
	 *
	 * @param  string $ref   The ref of the meter type
	 * @param  string $label The label of the meter type
	 * @return int           The rowid of the meter type, strictly negative on error
	 */
	private function ensureCompteurType(string $ref, string $label): int
	{
		global $conf;
		$typeid = $this->fetchCompteurTypeId($ref);
		if ($typeid > 0) {
			return $typeid;
		}
		$sqlt = "INSERT INTO " . MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type (ref, entity, label, active)"
			. " VALUES ('" . $this->db->escape($ref) . "', " . (int) $conf->entity . ", '" . $this->db->escape($label) . "', 1)";
		if (!$this->db->query($sqlt)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$typeid = (int) $this->db->last_insert_id(MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type");
		if ($typeid <= 0) {
			$this->error = 'ImmoFiscalDemoNoCompteurType';
			return -1;
		}
		return $typeid;
	}

	/**
	 * Read the rowid of one meter type of the compteur
	 * dictionary, 0 when the ref stays unknown.
	 *
	 * @param  string $ref The ref of the meter type
	 * @return int         The rowid of the meter type, 0 when missing
	 */
	private function fetchCompteurTypeId(string $ref): int
	{
		global $conf;
		$sql = "SELECT t.rowid AS rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type AS t";
		$sql .= " WHERE t.ref = '" . $this->db->escape($ref) . "' AND t.entity = " . (int) $conf->entity;
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		$typeid = 0;
		if ($obj) {
			$typeid = (int) $obj->rowid;
		}
		$this->db->free($resql);
		return $typeid;
	}

	/**
	 * Create one meter reading of the case and set its demo
	 * flag: the create of the module rewrites the ref to the
	 * rowid, the readings of one counter spread over the year
	 * build its history.
	 *
	 * @param  User   $user       The user asking for the case
	 * @param  int    $typeid     The rowid of the meter type
	 * @param  int    $propertyid The rowid of the property the meter reads
	 * @param  string $label      The label of the meter
	 * @param  array<int, int> $date The reading date (year, month, day)
	 * @param  string $qty        The index of the reading
	 * @return int                The rowid of the reading, strictly negative on error
	 */
	private function createDemoCompteur(User $user, int $typeid, int $propertyid, string $label, array $date, string $qty): int
	{
		$compteur = new ImmoCompteur($this->db);
		$compteur->ref = 'ULTIMATEIMMO-DEMO-CPT';
		$compteur->compteur_type_id = $typeid;
		$compteur->label = $label;
		$compteur->fk_immoproperty = $propertyid;
		$compteur->date_relever = dol_mktime(12, 0, 0, (int) $date[1], (int) $date[2], (int) $date[0]);
		$compteur->qty = (float) $qty;
		$compteurid = $compteur->create($user);
		if (!$compteurid || $compteurid < 0) {
			$this->error = $compteur->error . ($compteurid < 0 ? ' (' . $compteurid . ')' : '');
			return -1;
		}
		$compteurid = (int) $compteurid;
		if ($this->markDemo('ultimateimmo_immocompteur', $compteurid) < 0) {
			return -1;
		}
		return $compteurid;
	}

	/**
	 * Create one annual meter cost of the case: the costs hang on
	 * the demo meter types of the dictionary, they carry no
	 * extrafields table and the removals scope them by their type.
	 *
	 * @param  User   $user   The user asking for the case
	 * @param  int    $typeid The rowid of the meter type
	 * @param  int    $year   The civil year of the case
	 * @param  string $amount The annual amount of the meter
	 * @return int            The rowid of the cost, strictly negative on error
	 */
	private function createDemoCompteurCost(User $user, int $typeid, int $year, string $amount): int
	{
		$compteurcost = new ImmoCompteur_Cost($this->db);
		$compteurcost->fk_immocompteur_type = $typeid;
		$compteurcost->cost_year = $year;
		$compteurcost->amount = $amount;
		$compteurcost->status = 1;
		$compteurcostid = $compteurcost->create($user);
		if (!$compteurcostid || $compteurcostid < 0) {
			$this->error = $compteurcost->error . ($compteurcostid < 0 ? ' (' . $compteurcostid . ')' : '');
			return -1;
		}
		return (int) $compteurcostid;
	}

	/**
	 * Read or create one cost type of the dictionary for the
	 * case, the way the fiscal classes are recorded: a fresh
	 * installation carries the seeded type, an installation
	 * activated with an older version records it here.
	 *
	 * @param  string $ref   The ref of the cost type (COSTTYPE004, ...)
	 * @param  string $label The label of the cost type
	 * @return int           The rowid of the cost type, strictly negative on error
	 */
	private function ensureCostType(string $ref, string $label): int
	{
		global $conf;
		$costtypeid = $this->fetchCostTypeId($ref);
		if ($costtypeid > 0) {
			return $costtypeid;
		}
		$sqlt = "INSERT INTO " . MAIN_DB_PREFIX . "ultimateimmo_immocost_type"
			. " (entity, ref, label, famille, fk_user_create, status, date_creation, tms)"
			. " VALUES (" . (int) $conf->entity . ", '" . $this->db->escape($ref) . "', '" . $this->db->escape($label) . "', 'Charge recuperable/locative', 1, 1, NOW(), NOW())";
		if (!$this->db->query($sqlt)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$costtypeid = (int) $this->db->last_insert_id(MAIN_DB_PREFIX . "ultimateimmo_immocost_type");
		if ($costtypeid <= 0) {
			$this->error = 'ImmoFiscalDemoNoCostType';
			return -1;
		}
		return $costtypeid;
	}

	/**
	 * Create one call of funds of the case with its lines: no
	 * extrafields table, the ref prefix of the case carries the
	 * scope of the removals. The lines read their syndic
	 * classification, the definitive classification of the
	 * module and the proposal of the engine, so the error report
	 * of the copropriete reads a clean call and a call carrying
	 * its classification conflict and its reconciliation gap.
	 *
	 * @param  User   $user            The user asking for the case
	 * @param  string $ref             The ref of the call of funds
	 * @param  string $label           The label of the call of funds
	 * @param  int    $propertyid      The rowid of the copropriete property
	 * @param  array<int, int> $date   The date of the call (year, month, day)
	 * @param  string $amountinvoiced  The total invoiced by the syndic
	 * @param  array<int, array{string, string, string, string,
	 *            string, int}> $lines The lines of the call: label,
	 *            amount, syndic class, module class, ai proposal,
	 *            validated
	 * @return int                     The rowid of the call, strictly negative on error
	 */
	private function createDemoSyndicCall(User $user, string $ref, string $label, int $propertyid, array $date, string $amountinvoiced, array $lines): int
	{
		$call = new ImmoSyndicCall($this->db);
		$call->ref = $ref;
		$call->label = $label;
		$call->fk_property = $propertyid;
		$call->date_call = dol_mktime(12, 0, 0, (int) $date[1], (int) $date[2], (int) $date[0]);
		$call->amount_invoiced = (float) $amountinvoiced;
		$call->status = 1;
		$callid = $call->create($user);
		if (!$callid || $callid < 0) {
			$this->error = $call->error . ($callid < 0 ? ' (' . $callid . ')' : '');
			return -1;
		}
		$callid = (int) $callid;
		$linenumber = 0;
		foreach ($lines as $linespec) {
			$linenumber++;
			$callline = new ImmoSyndicCall_Line($this->db);
			$callline->ref = $ref . '-L' . $linenumber;
			$callline->label = $linespec[0];
			$callline->fk_syndiccall = $callid;
			$callline->amount = (float) $linespec[1];
			$callline->syndic_class = $linespec[2];
			$callline->module_class = $linespec[3];
			$callline->ai_proposal = $linespec[4];
			$callline->validated = $linespec[5];
			$callline->status = 1;
			$calllineid = $callline->create($user);
			if (!$calllineid || $calllineid < 0) {
				$this->error = $callline->error . ($calllineid < 0 ? ' (' . $calllineid . ')' : '');
				return -1;
			}
		}
		return $callid;
	}

	/**
	 * Remove the demo rows of a table under one column against a
	 * list of values, with their extrafields rows: only the rows
	 * the demo flag mark.
	 *
	 * @param  string $table  The table element (ultimateimmo_immocompteur, ...)
	 * @param  string $column The column the list reads (fk_immoproperty)
	 * @param  array<int, int> $values The rowids of the scope
	 * @return int            1 on success, strictly negative on error
	 */
	private function deleteDemoRowsIn(string $table, string $column, array $values): int
	{
		if (count($values) == 0) {
			return 1;
		}
		$rowids = array();
		$sql = "SELECT t.rowid AS rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . $table . " AS t";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . $table . "_extrafields AS e ON e.fk_object = t.rowid";
		$sql .= " WHERE t." . $column . " IN (" . $this->db->sanitize(join(',', $values)) . ") AND e.demo = 1";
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
		$sqld = "DELETE FROM " . MAIN_DB_PREFIX . $table . " WHERE rowid IN (" . $this->db->sanitize($idlist) . ")";
		if (!$this->db->query($sqld)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$sqle = "DELETE FROM " . MAIN_DB_PREFIX . $table . "_extrafields WHERE fk_object IN (" . $this->db->sanitize($idlist) . ")";
		if (!$this->db->query($sqle)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 * Remove the demo renters no lease reads anymore, with their
	 * extrafields rows: the rental chain went, the renters of
	 * the case follow.
	 *
	 * @return int 1 on success, strictly negative on error
	 */
	private function deleteOrphanDemoRenters(): int
	{
		$renterids = array();
		$sql = "SELECT r.rowid AS rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immorenter AS r";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immorenter_extrafields AS e ON e.fk_object = r.rowid";
		$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immorent AS t ON t.fk_renter = r.rowid";
		$sql .= " WHERE e.demo = 1 AND t.rowid IS NULL";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$renterids[] = (int) $obj->rowid;
		}
		$this->db->free($resql);
		if (count($renterids) == 0) {
			return 1;
		}

		$idlist = join(',', $renterids);
		$sqld = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immorenter WHERE rowid IN (" . $this->db->sanitize($idlist) . ")";
		if (!$this->db->query($sqld)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$sqle = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immorenter_extrafields WHERE fk_object IN (" . $this->db->sanitize($idlist) . ")";
		if (!$this->db->query($sqle)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 * Remove the demo calls of funds on a list of properties
	 * with their lines: no extrafields table, the ref prefix of
	 * the case carries the scope.
	 *
	 * @param  array<int, int> $propertyids The rowids of the demo properties
	 * @return int                1 on success, strictly negative on error
	 */
	private function deleteDemoSyndicCalls(array $propertyids): int
	{
		if (count($propertyids) == 0) {
			return 1;
		}
		$callids = array();
		$sql = "SELECT c.rowid AS rowid";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall AS c";
		$sql .= " WHERE c.ref LIKE 'ULTIMATEIMMO-DEMO-APPEL-%' AND c.fk_property IN (" . $this->db->sanitize(join(',', $propertyids)) . ")";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$callids[] = (int) $obj->rowid;
		}
		$this->db->free($resql);
		if (count($callids) == 0) {
			return 1;
		}

		$idlist = join(',', $callids);
		$sqll = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall_line WHERE fk_syndiccall IN (" . $this->db->sanitize($idlist) . ")";
		if (!$this->db->query($sqll)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$sqlc = "DELETE FROM " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall WHERE rowid IN (" . $this->db->sanitize($idlist) . ")";
		if (!$this->db->query($sqlc)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}
}
