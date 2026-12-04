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
 * \file        class/immoifi.class.php
 * \ingroup     ultimateimmo
 * \brief       CRUD class of the IFI snapshots of the fiscal lot
 *              (llx_ultimateimmo_immoifi, SPECIFICATION.md, IFI and
 *              valuation section): one line per owner and year, the
 *              parts of the taxable base frozen at the 1st of January
 *              by the pure ImmoIfiEngine. The module stores the frozen
 *              figures, it never recomputes them after the fact.
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

/**
 * Class for ImmoIfi
 */
class ImmoIfi extends CommonObject
{
	/**
	 * @var string ID to identify managed object
	 */
	public $element = 'immoifi';

	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = 'ultimateimmo_immoifi';

	/**
	 * @var int<0,1>  Does this object support extrafields ? 0=No, 1=Yes
	 */
	public $isextrafieldmanaged = 0;

	/**
	 * @var string String with name of icon. Must be the part after the 'object_' into object_immoifi.png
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
		'fk_owner' => array('type' => 'integer:ImmoOwner:ultimateimmo/class/immoowner.class.php', 'label' => 'ImmoOwner', 'enabled' => 1, 'visible' => 1, 'notnull' => -1, 'position' => 30),
		'ifi_year' => array('type' => 'integer', 'label' => 'ImmoIfiYear', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'position' => 35, 'help' => 'ImmoIfiYearInfo'),
		'property_part' => array('type' => 'real', 'label' => 'ImmoIfiPropertyPart', 'enabled' => 1, 'visible' => 1, 'notnull' => 0, 'position' => 40, 'isameasure' => 1, 'help' => 'ImmoIfiPropertyPartInfo'),
		'scpi_part' => array('type' => 'real', 'label' => 'ImmoIfiScpiPart', 'enabled' => 1, 'visible' => 1, 'notnull' => 0, 'position' => 45, 'isameasure' => 1, 'help' => 'ImmoIfiScpiPartInfo'),
		'debt_part' => array('type' => 'real', 'label' => 'ImmoIfiDebtPart', 'enabled' => 1, 'visible' => 1, 'notnull' => 0, 'position' => 50, 'isameasure' => 1, 'help' => 'ImmoIfiDebtPartInfo'),
		'taxable_base' => array('type' => 'real', 'label' => 'ImmoIfiTaxableBase', 'enabled' => 1, 'visible' => 1, 'notnull' => 0, 'position' => 55, 'isameasure' => 1, 'help' => 'ImmoIfiTaxableBaseInfo'),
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
	 * @var int|null Owner ID
	 */
	public $fk_owner;
	/**
	 * @var int IFI year
	 */
	public $ifi_year;
	/**
	 * @var float|null Property part of the taxable base
	 */
	public $property_part;
	/**
	 * @var float|null SCPI part of the taxable base
	 */
	public $scpi_part;
	/**
	 * @var float|null Debt part deducted from the taxable base
	 */
	public $debt_part;
	/**
	 * @var float|null Taxable base frozen at the 1st of January
	 */
	public $taxable_base;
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
	 * Load the snapshot of an owner for an IFI year.
	 *
	 * @param  int $ownerid Owner ID
	 * @param  int $year    IFI year
	 * @return ImmoIfi|null The stored snapshot of the owner and year, null if none or on error
	 */
	public function fetchByOwnerYear($ownerid, $year)
	{
		dol_syslog(__METHOD__, LOG_DEBUG);

		$sql = "SELECT ";
		$sql .= $this->getFieldList('t');
		$sql .= " FROM " . $this->db->prefix() . $this->table_element . " as t";
		$sql .= " WHERE t.entity IN (" . getEntity($this->element) . ")";
		$sql .= " AND t.fk_owner = " . ((int) $ownerid);
		$sql .= " AND t.ifi_year = " . ((int) $year);
		$sql .= " ORDER BY t.rowid ASC";

		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			$this->db->free($resql);
			if ($obj) {
				$this->setVarsFromFetchObj($obj);
				return $this;
			}
			return null;
		}
		$this->errors[] = 'Error ' . $this->db->lasterror();
		dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
		return null;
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
		$url = dol_buildpath('/ultimateimmo/ifi/immoifi_snapshot.php', 1) . '?ownerid=' . $this->fk_owner . '&ifiyear=' . $this->ifi_year;

		$label = $langs->trans("ImmoIfi") . ': ' . $this->ref;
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
