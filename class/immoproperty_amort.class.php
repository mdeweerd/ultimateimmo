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
 * \file        class/immoproperty_amort.class.php
 * \ingroup     ultimateimmo
 * \brief       CRUD class of the amortissement register of the
 *              fiscal lot (llx_ultimateimmo_immoproperty_amort,
 *              SPECIFICATION.md, Fiscalite section): one register
 *              per property, holding the acquisition price net of
 *              fees, the land share, the duration of the engagement,
 *              the start date, the works integrated in the base with
 *              the double-count guard flag that excludes them from
 *              the charge deduction, and the option record. The
 *              amortisation table is stored as line objects the
 *              reports read as data: generated once from the
 *              parameters, then stored, editable and importable,
 *              and never recomputed.
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';
require_once __DIR__ . '/immoproperty_amort_line.class.php';

/**
 * Class for ImmoPropertyAmort
 */
class ImmoPropertyAmort extends CommonObject
{
	/**
	 * @var string ID to identify managed object
	 */
	public $element = 'immoproperty_amort';

	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = 'ultimateimmo_immoproperty_amort';

	/**
	 * @var int<0,1>  Does this object support extrafields ? 0=No, 1=Yes
	 */
	public $isextrafieldmanaged = 0;

	/**
	 * @var string String with name of icon. Must be the part after the 'object_' into object_immoproperty_amort.png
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
		'fk_owner' => array('type' => 'integer:ImmoOwner:ultimateimmo/class/immoowner.class.php', 'label' => 'ImmoOwner', 'enabled' => 1, 'visible' => 1, 'notnull' => -1, 'position' => 35),
		'price_acquisition' => array('type' => 'real', 'label' => 'ImmoPropertyAmortPrice', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'isameasure' => 1, 'position' => 40, 'help' => 'ImmoPropertyAmortPriceInfo'),
		'land_share' => array('type' => 'real', 'label' => 'ImmoPropertyAmortLandShare', 'enabled' => 1, 'visible' => 1, 'notnull' => -1, 'isameasure' => 1, 'position' => 45, 'help' => 'ImmoPropertyAmortLandShareInfo'),
		'duration_years' => array('type' => 'integer', 'label' => 'ImmoPropertyAmortDurationYears', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'position' => 50, 'help' => 'ImmoPropertyAmortDurationYearsInfo'),
		'date_start' => array('type' => 'date', 'label' => 'ImmoPropertyAmortDateStart', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'position' => 55),
		'integrated_amount' => array('type' => 'real', 'label' => 'ImmoPropertyAmortIntegratedAmount', 'enabled' => 1, 'visible' => 1, 'notnull' => -1, 'isameasure' => 1, 'position' => 60, 'help' => 'ImmoPropertyAmortIntegratedAmountInfo'),
		'double_count_guard' => array('type' => 'boolean', 'label' => 'ImmoPropertyAmortDoubleCountGuard', 'enabled' => 1, 'visible' => 1, 'notnull' => -1, 'position' => 65, 'help' => 'ImmoPropertyAmortDoubleCountGuardInfo'),
		'option_date' => array('type' => 'date', 'label' => 'ImmoPropertyAmortOptionDate', 'enabled' => 1, 'visible' => 1, 'notnull' => -1, 'position' => 70, 'help' => 'ImmoPropertyAmortOptionDateInfo'),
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
	 * @var string Label
	 */
	public $label;

	/**
	 * @var int|null Property ID
	 */
	public $fk_property;

	/**
	 * @var int|null Owner ID
	 */
	public $fk_owner;

	/**
	 * @var float Acquisition price net of fees
	 */
	public $price_acquisition;

	/**
	 * @var float|null Land share of the price, not amortisable
	 */
	public $land_share;

	/**
	 * @var int Duration of the engagement, years
	 */
	public $duration_years;

	/**
	 * @var int|string Start date of the amortisation
	 */
	public $date_start;

	/**
	 * @var float|null Works integrated in the amortisation base
	 */
	public $integrated_amount;

	/**
	 * @var int|bool|null Double-count guard flag: the works integrated in the base are excluded from the charge deduction
	 */
	public $double_count_guard;

	/**
	 * @var int|string|null Date of the option record, irrevocable
	 */
	public $option_date;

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
			// The ref defaults to the rowid the way ImmoCompteur does:
			// the register has no user facing numbering plan.
			$this->ref = (string) $this->id;
			$result = $this->update($user);
			if ($result > 0) {
				return $this->id;
			}
			return $result;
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
	 * @return array<int|string, ImmoPropertyAmort>|int int <0 if KO, array of pages if OK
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
		// The table lines belong to the register: they go with it, the
		// way the core deletes the lines of the objects it owns.
		$this->deleteTable($user);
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
		$url = dol_buildpath('/ultimateimmo/amort/immoproperty_amort_card.php', 1) . '?id=' . $this->id;

		$label = $langs->trans("ImmoPropertyAmort") . ': ' . $this->ref;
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
	 * Amortisable base of the register: the acquisition price net of
	 * fees, minus the land share (the land never amortises), plus
	 * the works integrated in the base.
	 *
	 * @return float Amortisable base
	 */
	public function getAmortisableBase()
	{
		$price = (float) $this->price_acquisition;
		$land = (isset($this->land_share) ? (float) $this->land_share : 0.0);
		$works = (isset($this->integrated_amount) ? (float) $this->integrated_amount : 0.0);
		return $price - $land + $works;
	}

	/**
	 * Count the stored table lines of the register
	 *
	 * @return int Number of lines, <0 if KO
	 */
	public function countTableLines()
	{
		$sql = "SELECT COUNT(*) as nb FROM " . $this->db->prefix() . "ultimateimmo_immoproperty_amort_line"
			. " WHERE fk_property_amort = " . ((int) $this->id);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = 'Error ' . $this->db->lasterror();
			dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		$nb = ($obj ? (int) $obj->nb : 0);
		$this->db->free($resql);
		return $nb;
	}

	/**
	 * Delete every stored table line of the register, the edit of
	 * the parameters of a register and its regeneration both pass
	 * here.
	 *
	 * @param  User $user User that deletes
	 * @return int         Number of deleted lines, <0 if KO
	 */
	public function deleteTable(User $user)
	{
		$sql = "DELETE FROM " . $this->db->prefix() . "ultimateimmo_immoproperty_amort_line"
			. " WHERE fk_property_amort = " . ((int) $this->id);
		if (!$this->db->query($sql)) {
			$this->errors[] = 'Error ' . $this->db->lasterror();
			dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
			return -1;
		}
		return 1;
	}

	/**
	 * Generate and store the amortisation table of the register: one
	 * line per year of the engagement, linear share of the
	 * amortisable base, the last line closing the base at zero. The
	 * lines are written once and stored: the reports read them and
	 * never run this computation again.
	 *
	 * @param  User $user User that creates the lines
	 * @return int         Number of stored lines, <0 if KO
	 */
	public function generateTable(User $user)
	{
		global $conf;

		$base = $this->getAmortisableBase();
		$n = (int) $this->duration_years;

		if ($this->id <= 0) {
			$this->error = 'The register must be saved before generating its table';
			return -1;
		}
		if ($base <= 0 || $n <= 0) {
			$this->error = 'The amortisable base and the duration of the register must be positive';
			return -1;
		}

		$this->deleteTable($user);

		$startyear = (int) dol_print_date($this->date_start, '%Y');
		$nb = 0;
		$opening = $base;
		for ($period = 1; $period <= $n; $period++) {
			$deduction = ($period == $n ? $opening : round($base / $n, 2));
			$closing = $opening - $deduction;

			$line = new ImmoPropertyAmortLine($this->db);
			$line->fk_property_amort = (int) $this->id;
			$line->ref = $this->ref . '-' . $period;
			$line->label = $this->label;
			$line->entity = (isset($this->entity) ? (int) $this->entity : (int) $conf->entity);
			$line->period_year = $startyear + $period - 1;
			$line->opening_base = round($opening, 2);
			$line->deduction = round($deduction, 2);
			$line->closing_base = round(max($closing, 0.0), 2);
			$line->status = 1;

			$lineresult = $line->create($user);
			if ($lineresult <= 0) {
				// createCommon() and updateCommon() report the database
				// side of a failure into ->errors and leave ->error
				// empty, so both are merged here: the caller of the
				// generation reads the database error of the failing
				// line instead of a generic sentence.
				$lineerrors = array_merge((empty($line->error) ? array() : array($line->error)), (is_array($line->errors) ? $line->errors : array()));
				if (empty($lineerrors)) {
					$lineerrors = array('A table line failed to save');
				}
				$this->errors = array_merge($this->errors, $lineerrors);
				$this->error = join(', ', $lineerrors);
				return -1;
			}
			$nb++;
			$opening = $closing;
		}
		return $nb;
	}

	/**
	 * Total of the yearly deduction of the stored table lines of the
	 * given calendar year: the figure the fiscal declarations
	 * deduct. The helper reads the stored lines only, the table is
	 * never recomputed here.
	 *
	 * @param  int $year Calendar year of the total
	 * @return float     Sum of the stored deductions of the year
	 */
	public function getYearlyDeductionTotal($year)
	{
		$sql = "SELECT SUM(t.deduction) as total FROM " . $this->db->prefix() . "ultimateimmo_immoproperty_amort_line as t"
			. " WHERE t.fk_property_amort = " . ((int) $this->id)
			. " AND t.period_year = " . ((int) $year);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = 'Error ' . $this->db->lasterror();
			dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
			return 0.0;
		}
		$obj = $this->db->fetch_object($resql);
		$total = ($obj && $obj->total !== null ? (float) $obj->total : 0.0);
		$this->db->free($resql);
		return $total;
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
