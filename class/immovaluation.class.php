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
 * \file        class/immovaluation.class.php
 * \ingroup     ultimateimmo
 * \brief       CRUD class of the dated valuation records of the fiscal
 *              lot (llx_ultimateimmo_immovaluation, SPECIFICATION.md,
 *              IFI and valuation section): one line per valuation of a
 *              property, the date, the value, the method and the proof.
 *              The purchase price of a property is the first record of
 *              its series, the series every report, the IFI snapshot and
 *              the value graph read.
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

/**
 * Class for ImmoValuation
 */
class ImmoValuation extends CommonObject
{
	/**
	 * @var string ID to identify managed object
	 */
	public $element = 'immovaluation';

	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = 'ultimateimmo_immovaluation';

	/**
	 * @var int<0,1>  Does this object support extrafields ? 0=No, 1=Yes
	 */
	public $isextrafieldmanaged = 0;

	/**
	 * @var string String with name of icon. Must be the part after the 'object_' into object_immovaluation.png
	 */
	public $picto = 'immoproperty@ultimateimmo';

	// BEGIN MODULEBUILDER PROPERTIES
	/**
	 * @var array<string,array{type:string,label:string,enabled:int<0,2>|string,position:int,visible:int<-6,6>|string,langfile?:string,notnull?:int<-1,1>,noteditable?:int<0,1>,alwayseditable?:int<0,1>|string,default?:string|int,index?:int<0,1>,foreignkey?:string,searchall?:int<0,1>,isameasure?:int<0,1>,css?:string,cssview?:string,csslist?:string,help?:string,helplist?:string,showoncombobox?:int<0,4>|string,disabled?:int<0,1>|string,arrayofkeyval?:array<int|string,string>,autofocusoncreate?:int<0,1>,comment?:string,copytoclipboard?:int<1,2>,validate?:int<0,1>|string,showonheader?:int<0,1>,searchmulti?:int<0,1>,picto?:string,required?:int<0,1>,placeholder?:string}>  Array with all fields and their property. Do not use it as a static var. It may be modified by constructor.
	 */

	public $fields = array(
		'rowid' => array('type' => 'integer', 'label' => 'TechnicalID', 'enabled' => 1, 'visible' => -1, 'notnull' => 1, 'position' => 10),
		'ref' => array('type' => 'varchar(128)', 'label' => 'Ref', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'showoncombobox' => 1, 'position' => 15),
		'entity' => array('type' => 'integer', 'label' => 'Entity', 'default' => 1, 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'position' => 20, 'index' => 1),
		'label' => array('type' => 'varchar(255)', 'label' => 'Label', 'enabled' => 1, 'visible' => 1, 'searchall' => 1, 'position' => 25),
		'fk_property' => array('type' => 'integer:ImmoProperty:ultimateimmo/class/immoproperty.class.php', 'label' => 'ImmoProperty', 'enabled' => 1, 'visible' => 1, 'notnull' => -1, 'position' => 30),
		'valuation_date' => array('type' => 'date', 'label' => 'ImmoValuationDate', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'position' => 35, 'help' => 'ImmoValuationDateInfo'),
		'value' => array('type' => 'real', 'label' => 'ImmoValuationValue', 'enabled' => 1, 'visible' => 1, 'notnull' => 0, 'position' => 40, 'isameasure' => 1, 'help' => 'ImmoValuationValueInfo'),
		'method' => array('type' => 'varchar(30)', 'label' => 'ImmoValuationMethod', 'enabled' => 1, 'visible' => 1, 'notnull' => 0, 'position' => 45, 'help' => 'ImmoValuationMethodInfo', 'arrayofkeyval' => array('purchase_price' => 'ImmoValuationMethodPurchasePrice', 'appraisal_report' => 'ImmoValuationMethodAppraisal', 'notary_deed' => 'ImmoValuationMethodNotary', 'agency_estimate' => 'ImmoValuationMethodAgency', 'open_data_benchmark' => 'ImmoValuationMethodOpenData')),
		'proof' => array('type' => 'varchar(255)', 'label' => 'ImmoValuationProof', 'enabled' => 1, 'visible' => 1, 'notnull' => 0, 'position' => 50, 'help' => 'ImmoValuationProofInfo'),
		'note_public' => array('type' => 'html', 'label' => 'NotePublic', 'enabled' => 1, 'visible' => -1, 'position' => 61, 'notnull' => -1),
		'note_private' => array('type' => 'html', 'label' => 'NotePrivate', 'enabled' => 1, 'visible' => -1, 'position' => 62, 'notnull' => -1),
		'date_creation' => array('type' => 'datetime', 'label' => 'DateCreation', 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'position' => 500),
		'tms' => array('type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1, 'visible' => -2, 'notnull' => 0, 'position' => 501),
		'fk_user_creat' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'position' => 510, 'foreignkey' => 'user.rowid'),
		'fk_user_modif' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserModif', 'enabled' => 1, 'visible' => -2, 'notnull' => -1, 'position' => 511),
		'import_key' => array('type' => 'varchar(14)', 'label' => 'ImportId', 'enabled' => 1, 'visible' => -2, 'notnull' => -1, 'position' => 1000),
		'status' => array('type' => 'integer', 'label' => 'Status', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'default' => 1, 'index' => 1, 'position' => 1000, 'arrayofkeyval' => array('1' => 'Enabled', '0' => 'Disabled')),
	);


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
	 * @var string|null Label
	 */
	public $label;
	/**
	 * @var int|null Property ID
	 */
	public $fk_property;
	/**
	 * @var int|string Valuation date
	 */
	public $valuation_date;
	/**
	 * @var float|null Value of the property at the valuation date
	 */
	public $value;
	/**
	 * @var string|null Method of the valuation ('purchase_price', 'appraisal_report', 'notary_deed', 'agency_estimate', 'open_data_benchmark')
	 */
	public $method;
	/**
	 * @var string|null Proof attachment of the valuation
	 */
	public $proof;
	/**
	 * @var string|null Public note
	 */
	public $note_public;
	/**
	 * @var string|null Private note
	 */
	public $note_private;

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
	// END MODULEBUILDER PROPERTIES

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
	 * Load list of objects in memory from the database.
	 *
	 * @param  string                $sortorder  Sort Order
	 * @param  string                $sortfield  Sort field
	 * @param  int                   $limit      limit
	 * @param  int                   $offset     Offset
	 * @param  array<string, mixed>  $filter     Filter array. Example array('field'=>'valueforlike', 'customurl'=>...)
	 * @param  string                $filtermode Filter mode (AND or OR)
	 * @return array<int|string, ImmoValuation>|int int <0 if KO, array of pages if OK
	 */
	public function fetchAll($sortorder = '', $sortfield = '', $limit = 0, $offset = 0, array $filter = array(), $filtermode = 'AND')
	{
		dol_syslog(__METHOD__, LOG_DEBUG);

		$records = array();

		$sql = "SELECT ";
		$sql .= $this->getFieldList('t');
		$sql .= " FROM " . $this->db->prefix() . $this->table_element . " as t";
		$sql .= " WHERE t.entity IN (" . getEntity($this->element) . ")";
		$sqlwhere = array();
		if (count($filter) > 0) {
			foreach ($filter as $key => $value) {
				$sqlkey = $this->db->sanitize($key);
				if ($sqlkey == 't.rowid') {
					$sqlwhere[] = $sqlkey . " = " . ((int) $value);
				} elseif ($sqlkey == 'customsql') {
					$sqlwhere[] = $value;
				} elseif (strpos((string) $value, '%') === false) {
					$sqlwhere[] = $sqlkey . " IN (" . $this->db->sanitize($this->db->escape($value)) . ")";
				} else {
					$sqlwhere[] = $sqlkey . " LIKE '%" . $this->db->escape($value) . "%'";
				}
			}
		}
		if (count($sqlwhere) > 0) {
			$sql .= " AND (" . implode(" " . $this->db->sanitize($filtermode) . " ", $sqlwhere) . ")";
		}
		if (!empty($sortfield)) {
			$sql .= $this->db->order($sortfield, $sortorder);
		}
		if (!empty($limit)) {
			$sql .= $this->db->plimit($limit, $offset);
		}

		$resql = $this->db->query($sql);
		if ($resql) {
			$num = $this->db->num_rows($resql);
			$i = 0;
			while ($i < ($limit ? min($limit, $num) : $num)) {
				$obj = $this->db->fetch_object($resql);

				$record = new self($this->db);
				$record->setVarsFromFetchObj($obj);

				$records[$record->id] = $record;

				$i++;
			}
			$this->db->free($resql);

			return $records;
		} else {
			$this->errors[] = 'Error ' . $this->db->lasterror();
			dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);

			return -1;
		}
	}

	/**
	 * Load the valuation series of a property, ordered by valuation
	 * date then rowid, the order the value history and the graph read.
	 *
	 * @param  int $propertyid Property ID
	 * @return array<int, ImmoValuation> The valuation records of the property, empty if none or on error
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
		$sql .= " ORDER BY t.valuation_date ASC, t.rowid ASC";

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
	 * Return a link to the object card (with optionally the picto)
	 *
	 * @param  int    $withpicto             Include picto in link (0=No picto, 1=Include picto into link, 2=Only picto)
	 * @param  string $option                On what the link point to ('nolink', ...)
	 * @param  int    $notooltip             1=Disable tooltip
	 * @param  string $morecss               Add more css on link
	 * @param  int    $save_lastsearch_value -1=Auto, 0=No save of lastsearch_values when clicking, 1=Save lastsearch_values whenclicking
	 * @return string                        String with URL
	 */
	public function getNomUrl($withpicto = 0, $option = '', $notooltip = 0, $morecss = '', $save_lastsearch_value = -1)
	{
		global $langs;

		$result = '';
		$url = dol_buildpath('/ultimateimmo/valuation/immovaluation_card.php', 1) . '?id=' . $this->id;

		$label = $langs->trans("ImmoValuation") . ': ' . $this->ref;
		$linkstart = '<a href="' . $url . '"';
		$linkstart .= ($option == 'nolink' ? '' : ' title="' . dol_escape_htmltag($label, 1) . '"');
		$linkclose = '"';
		if ($option != 'nolink') {
			$linkstart .= ' class="classfortooltip' . ($morecss ? ' ' . $morecss : '') . '"';
		} else {
			$linkstart .= ($morecss ? ' class="' . $morecss . '"' : '');
		}
		$linkstart .= '>';
		$linkend = '</a>';

		$result .= $linkstart;
		if ($withpicto) {
			$result .= img_object(($notooltip ? '' : $label), $this->picto, ($notooltip ? '' : 'class="classfortooltip"'), 0, 0, $option == 'nolink' ? 0 : 1);
		}
		if ($withpicto != 2) {
			$result .= '<span class="valoadminweb-' . $this->table_element . '">' . dol_escape_htmltag($this->ref) . '</span>';
		}
		$result .= $linkend;

		return $result;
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
