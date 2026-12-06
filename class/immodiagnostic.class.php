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
 * \file        class/immodiagnostic.class.php
 * \ingroup     ultimateimmo
 * \brief       CRUD class of the diagnostic documents of a property
 *              (llx_ultimateimmo_diagnostic, SPECIFICATION.md,
 *              diagnostics section): one record per uploaded document
 *              of one diagnostic type, with the official reference, the
 *              establishment date, the validity end computed from the
 *              legal duration of the type (then editable) and the file.
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

/**
 * Class for ImmoDiagnostic
 */
class ImmoDiagnostic extends CommonObject
{
	/**
	 * @var string ID to identify managed object
	 */
	public $element = 'immodiagnostic';

	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = 'ultimateimmo_diagnostic';

	/**
	 * @var int<0,1>  Does this object support extrafields ? 0=No, 1=Yes
	 */
	public $isextrafieldmanaged = 0;

	/**
	 * @var string String with name of icon. Must be the part after the 'object_' into object_immoproperty.png
	 */
	public $picto = 'immoproperty@ultimateimmo';

	/**
	 * The diagnostic types every obligation section lists, the lessor
	 * (bailleur) section reading first on the page. A type may appear
	 * in both sections: the DPE of a sale serves the lessor dossier
	 * as-is, the sections are views over the same documents.
	 */
	public const SECTIONS = array(
		'lessor' => array('DPE', 'CREP', 'ELE', 'GAZ', 'ERP', 'BRUIT', 'DAPP', 'CARREZ'),
		'seller' => array('DPE', 'CREP', 'DAPP', 'ELE', 'GAZ', 'TER', 'ERP', 'SPANC', 'CARREZ', 'BRUIT', 'PISCINE'),
	);

	/**
	 * The legal validity durations in months, per section and type
	 * code, null when the law sets no duration (the validity stays
	 * empty and editable on the documents). Verified against the
	 * service-public pages of 2026-12-04, annual review minimum
	 * (SPECIFICATION.md, diagnostics section):
	 * - DPE: 10 years, sale and rental alike,
	 * - CREP: unlimited without lead, 1 year (sale) or 6 years
	 *   (lease) when the lead exceeds 1 mg/cm2: the default stays
	 *   null so the user sets the validity on the documents that
	 *   carry lead,
	 * - electricity and gas installations: 3 years for a sale,
	 *   6 years for a lease,
	 * - ERP state of risks and termites: 6 months,
	 * - non-collective sanitation (SPANC): 3 years for a sale,
	 * - asbestos (DAPP) and the Carrez superficies: unlimited,
	 * - no legal duration for the airport noise and the pool
	 *   security statements.
	 */
	public const VALIDITY_MONTHS = array(
		'lessor' => array('DPE' => 120, 'CREP' => null, 'ELE' => 72, 'GAZ' => 72, 'ERP' => 6, 'BRUIT' => null, 'DAPP' => null, 'CARREZ' => null),
		'seller' => array('DPE' => 120, 'CREP' => null, 'DAPP' => null, 'ELE' => 36, 'GAZ' => 36, 'TER' => 6, 'ERP' => 6, 'SPANC' => 36, 'CARREZ' => null, 'BRUIT' => null, 'PISCINE' => null),
	);

	/**
	 * The lang key of every type code the sections list, the label
	 * of the dictionary row winning over it.
	 */
	public const TYPE_LABELS = array(
		'DPE' => 'UltimateImmoDiagnosticEnergyPerformanceDiagnosis',
		'DAPP' => 'UltimateImmoDiagnosticContainingAsbestos',
		'CREP' => 'UltimateImmoDiagnosticLeadExposure',
		'TER' => 'UltimateImmoDiagnosticContainingTermites',
		'ELE' => 'UltimateImmoDiagnosticElectricityInstallation',
		'GAZ' => 'UltimateImmoDiagnosticGasInstallation',
		'ERP' => 'UltimateImmoDiagnosticNaturalTechnologicalRisks',
		'CARREZ' => 'UltimateImmoDiagnosticCarrez',
		'SPANC' => 'UltimateImmoDiagnosticNonCollectiveSanitationFacilities',
		'BRUIT' => 'UltimateImmoDiagnosticAirportNoise',
		'PISCINE' => 'UltimateImmoDiagnosticPoolSecurity',
	);

	/**
	/**
	 * The suffix of the setup constant of every diagnostic type, the
	 * same names the historical diagnostic page of Darkjeff wrote,
	 * so the setups made before the rewrite survive it. A constant
	 * set means the type is required for the property: the seller
	 * section writes ULTIMATE_IMMO_DIAGNOSTIC_<NAME>_<propertyid>,
	 * the lessor section writes
	 * ULTIMATE_IMMO_DIAGNOSTIC_LESSOR_<NAME>_<propertyid>.
	 */
	public const TYPE_CONSTS = array(
		'DPE' => 'ENERGY_PERFORMANCE_DIAGNOSIS',
		'DAPP' => 'CONTAINING_ASBESTOS',
		'CREP' => 'LEAD_EXPOSURE',
		'TER' => 'CONTAINING_TERMITES',
		'ELE' => 'ELECTRICITY_INSTALLATION',
		'GAZ' => 'GAS_INSTALLATION',
		'ERP' => 'NATURAL_TECHNOLOGICAL_RISKS',
		'CARREZ' => 'CARREZ',
		'SPANC' => 'NON_COLLECTIVE_SANITATION_FACILITIES',
		'BRUIT' => 'AIRPORT_NOISE',
		'PISCINE' => 'POOL_SECURITY',
	);

	/**
	 * The official reference of every type, opened from the label of
	 * the page: the ADEME DPE directory for the DPE, the
	 * service-public fiche of the diagnostic otherwise.
	 */
	public const TYPE_URLS = array(
		'DPE' => 'https://dpe.territoire-ademe.fr/',
		'DAPP' => 'https://www.service-public.gouv.fr/particuliers/vosdroits/F742',
		'CREP' => 'https://www.service-public.gouv.fr/particuliers/vosdroits/F1142',
		'TER' => 'https://www.service-public.gouv.fr/particuliers/vosdroits/F3150',
		'ELE' => 'https://www.service-public.gouv.fr/particuliers/vosdroits/F18692',
		'GAZ' => 'https://www.service-public.gouv.fr/particuliers/vosdroits/F17337',
		'ERP' => 'https://www.service-public.gouv.fr/particuliers/vosdroits/F12239',
		'SPANC' => 'https://www.service-public.gouv.fr/particuliers/vosdroits/F31685',
	);

	// BEGIN MODULEBUILDER PROPERTIES
	/**
	 * @var array<string,array{type:string,label:string,enabled:int<0,2>|string,position:int,visible:int<-6,6>|string,langfile?:string,notnull?:int<-1,1>,noteditable?:int<0,1>,alwayseditable?:int<0,1>|string,default?:string|int,index?:int<0,1>,foreignkey?:string,searchall?:int<0,1>,isameasure?:int<0,1>,css?:string,cssview?:string,csslist?:string,help?:string,helplist?:string,showoncombobox?:int<0,4>|string,disabled?:int<0,1>|string,arrayofkeyval?:array<int|string,string>,autofocusoncreate?:int<0,1>,comment?:string,copytoclipboard?:int<1,2>,validate?:int<0,1>|string,showonheader?:int<0,1>,searchmulti?:int<0,1>,picto?:string,required?:int<0,1>,placeholder?:string}>  Array with all fields and their property. Do not use it as a static var. It may be modified by constructor.
	 */
	public $fields = array(
		'rowid' => array('type' => 'integer', 'label' => 'TechnicalID', 'enabled' => 1, 'visible' => -1, 'notnull' => 1, 'position' => 10),
		'ref' => array('type' => 'varchar(128)', 'label' => 'Ref', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'showoncombobox' => 1, 'position' => 15),
		'entity' => array('type' => 'integer', 'label' => 'Entity', 'default' => 1, 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'position' => 20, 'index' => 1),
		'fk_property' => array('type' => 'integer:ImmoProperty:ultimateimmo/class/immoproperty.class.php', 'label' => 'ImmoProperty', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'position' => 30),
		'type_code' => array('type' => 'varchar(16)', 'label' => 'UltimateImmoDiagnosticType', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'position' => 35),
		'doc_ref' => array('type' => 'varchar(80)', 'label' => 'ImmoDiagnosticDocRef', 'enabled' => 1, 'visible' => 1, 'notnull' => 0, 'position' => 40),
		'date_establishment' => array('type' => 'date', 'label' => 'ImmoDiagnosticDateEstablishment', 'enabled' => 1, 'visible' => 1, 'notnull' => 0, 'position' => 45),
		'validity_end' => array('type' => 'date', 'label' => 'ImmoDiagnosticValidityEnd', 'enabled' => 1, 'visible' => 1, 'notnull' => 0, 'position' => 50),
		'filename' => array('type' => 'varchar(255)', 'label' => 'ImmoDiagnosticFile', 'enabled' => 1, 'visible' => 1, 'notnull' => 0, 'position' => 55),
		'fk_doc' => array('type' => 'integer:ImmoDiagnosticDoc:ultimateimmo/class/immodiagnosticdoc.class.php', 'label' => 'ImmoDiagnosticDoc', 'enabled' => 1, 'visible' => -2, 'notnull' => 0, 'position' => 56),
		'fk_replaces' => array('type' => 'integer:ImmoDiagnostic:ultimateimmo/class/immodiagnostic.class.php', 'label' => 'ImmoDiagnosticReplaces', 'enabled' => 1, 'visible' => -2, 'notnull' => 0, 'position' => 57),
		'date_creation' => array('type' => 'datetime', 'label' => 'DateCreation', 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'position' => 500),
		'tms' => array('type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1, 'visible' => -2, 'notnull' => 0, 'position' => 501),
		'fk_user_creat' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'position' => 510, 'foreignkey' => 'user.rowid'),
		'fk_user_modif' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserModif', 'enabled' => 1, 'visible' => -2, 'notnull' => -1, 'position' => 511),
		'import_key' => array('type' => 'varchar(14)', 'label' => 'ImportId', 'enabled' => 1, 'visible' => -2, 'notnull' => -1, 'position' => 1000),
		'status' => array('type' => 'integer', 'label' => 'Status', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'default' => 1, 'index' => 1, 'position' => 1000, 'arrayofkeyval' => array('1' => 'Enabled', '0' => 'Disabled', '2' => 'ImmoDiagnosticReplaced')),
	);
	// END MODULEBUILDER PROPERTIES


	/**
	 * @var int ID
	 */
	public $rowid;
	/**
	 * @var string Ref
	 */
	public $ref;

	public $entity;
	/**
	 * @var int Property ID
	 */
	public $fk_property;
	/**
	 * @var string Diagnostic type code ('DPE', 'CREP', 'DAPP', 'ELE', 'GAZ', 'ERP', 'TER', 'SPANC', 'CARREZ', 'BRUIT', 'PISCINE')
	 */
	public $type_code;
	/**
	 * @var string|null Official reference of the document
	 */
	public $doc_ref;
	/**
	 * @var string|null Establishment date
	 */
	public $date_establishment;
	/**
	 * @var string|null Validity end date
	 */
	public $validity_end;
	/**
	 * @var string|null Uploaded file name
	 */
	public $filename;
	/**
	 * @var int|null Document file ID (llx_ultimateimmo_diagnostic_doc), null for the rows created before the split
	 */
	public $fk_doc;
	/**
	 * @var int|null ID of the occurrence this one replaces, null when it replaces nothing
	 */
	public $fk_replaces;

	public $date_creation;

	public $tms;
	/**
	 * @var int User author ID
	 */
	public $fk_user_creat;
	/**
	 * @var int|null User modification ID
	 */
	public $fk_user_modif;
	/**
	 * @var string|null Import key
	 */
	public $import_key;
	/**
	 * @var int Status
	 */
	public $status;

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		global $conf;

		$this->db = $db;

		if (empty($conf->global->MAIN_SHOW_TECHNICAL_ID) && isset($this->fields['rowid'])) {
			$this->fields['rowid']['visible'] = 0;
		}
		if (empty($conf->multicompany->enabled) && isset($this->fields['entity'])) {
			$this->fields['entity']['enabled'] = 0;
		}
	}

	/**
	 * Create object in the database
	 *
	 * @param  User $user      User that creates
	 * @param  int  $notrigger 0=launch triggers after, 1=disable triggers
	 * @return int             Return integer <0 if KO, >0 if OK
	 */
	public function create(User $user, $notrigger = 0)
	{
		$this->date_creation = dol_now();
		$result = $this->createCommon($user, $notrigger);
		if ($result > 0) {
			$this->fetch($this->id);
			// The ref defaults to the rowid when the caller gave none,
			// the way ImmoCompteur does: the objects of the fiscal lot
			// carry no user facing numbering plan.
			if (empty($this->ref)) {
				$this->ref = (string) $this->id;
				$result = $this->update($user);
				if ($result > 0) {
					return $this->id;
				}
				return $result;
			}
			return $this->id;
		}
		return $result;
	}

	/**
	 * Load object in memory from the database
	 *
	 * @param  int    $id  Id object
	 * @param  string $ref Ref
	 * @return int          Return integer <0 if KO, 0 if not found, >0 if OK
	 */
	public function fetch($id, $ref = null)
	{
		$result = $this->fetchCommon($id, $ref);
		return $result;
	}

	/**
	 * Load the documents of a property, ordered by establishment
	 * date then rowid, the order the diagnostic page reads.
	 *
	 * @param  int $propertyid Property ID
	 * @return array<int, ImmoDiagnostic> The diagnostic documents of the property, empty if none or on error
	 */
	public function fetchAllFromProperty($propertyid)
	{
		dol_syslog(__METHOD__, LOG_DEBUG);

		$records = array();

		$sql = "SELECT ";
		$sql .= $this->getFieldList('t');
		$sql .= " FROM " . $this->db->prefix() . $this->table_element . " as t";
		$sql .= " WHERE t.entity IN (" . getEntity($this->element) . ")";
		$sql .= " AND t.fk_property = " . ((int) $propertyid);
		$sql .= " ORDER BY t.date_establishment ASC, t.rowid ASC";

		$resql = $this->db->query($sql);
		if ($resql) {
			$num = $this->db->num_rows($resql);
			$i = 0;
			while ($i < $num) {
				$obj = $this->db->fetch_object($resql);

				$record = new self($this->db);
				$record->setVarsFromFetchObj($obj);

				$records[$record->id] = $record;

				$i++;
			}
			$this->db->free($resql);
		} else {
			$this->errors[] = 'Error ' . $this->db->lasterror();
			dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
		}

		return $records;
	}

	/**
	 * Update object into database
	 *
	 * @param  User $user      User that modifies
	 * @param  int  $notrigger 0=launch triggers after, 1=disable triggers
	 * @return int             Return integer <0 if KO, >0 if OK
	 */
	public function update(User $user, $notrigger = 0)
	{
		return $this->updateCommon($user, $notrigger);
	}

	/**
	 * Delete object in database
	 *
	 * @param  User $user      User that deletes
	 * @param  int  $notrigger 0=launch triggers after, 1=disable triggers
	 * @return int             Return integer <0 if KO, >0 if OK
	 */
	public function delete(User $user, $notrigger = 0)
	{
		return $this->deleteCommon($user, $notrigger);
	}

	/**
	 * The legal validity duration of a diagnostic type in one section.
	 *
	 * @param  string      $section  The obligation section ('lessor' or 'seller')
	 * @param  string      $typecode The diagnostic type code
	 * @return int|null              The duration in months, null when the law sets none or the section is unknown
	 */
	public static function validityMonths(string $section, string $typecode)
	{
		return self::VALIDITY_MONTHS[$section][$typecode] ?? null;
	}

	/**
	 * The validity end computed from the establishment date and the
	 * legal duration of the type in the section, null when the law
	 * sets no duration, the section is unknown or the date is empty.
	 *
	 * @param  string      $section           The obligation section ('lessor' or 'seller')
	 * @param  string      $typecode          The diagnostic type code
	 * @param  string|null $dateestablishment The establishment date ('Y-m-d') or null
	 * @return string|null                    The validity end ('Y-m-d') or null
	 */
	public static function computeValidityEnd(string $section, string $typecode, ?string $dateestablishment)
	{
		if (empty($dateestablishment)) {
			return null;
		}
		$months = self::validityMonths($section, $typecode);
		if ($months === null) {
			return null;
		}
		$date = date_create($dateestablishment);
		if ($date === false) {
			return null;
		}
		$date->modify('+' . $months . ' months');
		return $date->format('Y-m-d');
	}

	/**
	 * The labels of the active diagnostic types of the dictionary
	 * (c_ultimateimmo_diagnostic), the rows the module seeds.
	 *
	 * @param  DoliDB $db Database handler
	 * @return array<string, string> The labels indexed by type code, empty on error
	 */
	public static function fetchTypeLabels(DoliDB $db)
	{
		$labels = array();

		$sql = "SELECT code, label FROM " . $db->prefix() . "c_ultimateimmo_diagnostic";
		$sql .= " WHERE active = 1";
		$sql .= " ORDER BY code ASC";

		$resql = $db->query($sql);
		if ($resql) {
			$num = $db->num_rows($resql);
			$i = 0;
			while ($i < $num) {
				$obj = $db->fetch_object($resql);
				if ($obj) {
					$labels[$obj->code] = $obj->label;
				}
				$i++;
			}
			$db->free($resql);
		} else {
			dol_syslog(__METHOD__ . ' Error ' . $db->lasterror(), LOG_ERR);
		}

		return $labels;
	}

	/**
	 * The setup constant that holds the required flag of a
	 * diagnostic type for one property, null when the section or
	 * the type carries no constant (the flag never exists then).
	 *
	 * @param  string $section    The obligation section ('lessor' or 'seller')
	 * @param  string $typecode   The diagnostic type code
	 * @param  int    $propertyid The property ID the constant names
	 * @return string|null        The constant name, null when the section or the type is unknown
	 */
	public static function requiredConstName(string $section, string $typecode, int $propertyid)
	{
		$name = self::TYPE_CONSTS[$typecode] ?? null;
		if ($name === null) {
			return null;
		}
		if ($section === 'lessor') {
			return 'ULTIMATE_IMMO_DIAGNOSTIC_LESSOR_' . $name . '_' . $propertyid;
		}
		if ($section === 'seller') {
			return 'ULTIMATE_IMMO_DIAGNOSTIC_' . $name . '_' . $propertyid;
		}
		return null;
	}

	/**
	 * Split a duration in months the way the deposit dialog edits
	 * it with the core duration picker: whole years when the months
	 * divide by twelve, months otherwise.
	 *
	 * @param  int|null $months The duration in months, null for no duration
	 * @return array{value:int,unit:string}|null The value with its core unit ('y' or 'm'), null when the duration is null
	 */
	public static function monthsDuration($months)
	{
		if ($months === null || (int) $months < 0) {
			return null;
		}
		$months = (int) $months;
		if ($months > 0 && $months % 12 === 0) {
			return array('value' => (int) ($months / 12), 'unit' => 'y');
		}
		return array('value' => $months, 'unit' => 'm');
	}

	/**
	 * Initialise object with example values
	 * Id must be 0 if object instance is a specimen
	 *
	 * @return void
	 */
	public function initAsSpecimen()
	{
		$this->initAsSpecimenCommon();
	}
}
