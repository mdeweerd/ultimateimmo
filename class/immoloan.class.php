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
 * \file        class/immoloan.class.php
 * \ingroup     ultimateimmo
 * \brief       CRUD class of the loan of the fiscal lot
 *              (llx_ultimateimmo_immoloan, SPECIFICATION.md, Fiscalite
 *              section): one borrowing per property, holding the
 *              parameters of the loan, and the amortization schedule
 *              stored as line objects the reports read as data. The
 *              schedule is generated once from the parameters, then
 *              stored, editable and importable, and never recomputed:
 *              the reports sum the stored lines (getYearlyInterest
 *              helper of the 2044), they never run the annuity formula
 *              again.
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';
require_once __DIR__ . '/immoloan_schedule.class.php';

/**
 * Class for ImmoLoan
 */
class ImmoLoan extends CommonObject
{
	/**
	 * @var string ID to identify managed object
	 */
	public $element = 'immoloan';

	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = 'ultimateimmo_immoloan';

	/**
	 * @var int<0,1>  Does this object support extrafields ? 0=No, 1=Yes
	 */
	public $isextrafieldmanaged = 0;

	/**
	 * @var string String with name of icon. Must be the part after the 'object_' into object_immoloan.png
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
		'capital' => array('type' => 'real', 'label' => 'ImmoLoanCapital', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'isameasure' => 1, 'position' => 40, 'help' => 'ImmoLoanCapitalInfo'),
		'annual_rate' => array('type' => 'real', 'label' => 'ImmoLoanAnnualRate', 'enabled' => 1, 'visible' => 1, 'notnull' => -1, 'position' => 45, 'help' => 'ImmoLoanAnnualRateInfo'),
		'insurance_rate' => array('type' => 'real', 'label' => 'ImmoLoanInsuranceRate', 'enabled' => 1, 'visible' => 1, 'notnull' => -1, 'position' => 50, 'help' => 'ImmoLoanInsuranceRateInfo'),
		'duration_months' => array('type' => 'integer', 'label' => 'ImmoLoanDurationMonths', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'position' => 55, 'help' => 'ImmoLoanDurationMonthsInfo'),
		'date_start' => array('type' => 'date', 'label' => 'ImmoLoanDateStart', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'position' => 60),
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
	 * @var float Capital borrowed
	 */
	public $capital;

	/**
	 * @var float|null Annual rate, percent
	 */
	public $annual_rate;

	/**
	 * @var float|null Annual insurance rate, percent of the capital
	 */
	public $insurance_rate;

	/**
	 * @var int Duration of the loan, months
	 */
	public $duration_months;

	/**
	 * @var int|string Start date of the loan
	 */
	public $date_start;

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
			// the loan has no user facing numbering plan.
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
	 * @return array<int|string, ImmoLoan>|int int <0 if KO, array of pages if OK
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
		// The schedule lines and the payments belong to the loan:
		// they go with it, the way the core deletes the lines of
		// the objects it owns.
		$this->deleteSchedule($user);
		$this->deletePayments($user);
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
		$url = dol_buildpath('/ultimateimmo/loan/immoloan_card.php', 1) . '?id=' . $this->id;

		$label = $langs->trans("ImmoLoan") . ': ' . $this->ref;
		$linkstart = '<a href="' . $url . '"';
		$linkstart .= ($option == 'nolink' ? '' : ' title="' . dol_escape_htmltag($label, 1) . '"');
		$linkclose = '"';
		//$linkstart .= '<-- test tooltip -->';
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
	 * Count the stored schedule lines of the loan
	 *
	 * @return int Number of lines, <0 if KO
	 */
	public function countScheduleLines()
	{
		$sql = "SELECT COUNT(*) as nb FROM " . $this->db->prefix() . "ultimateimmo_immoloan_schedule"
			. " WHERE fk_loan = " . ((int) $this->id);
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
	 * The remaining balance of the loan: the remaining balance of
	 * its last stored schedule line, read by period, the capital
	 * when the loan carries no schedule line yet.
	 *
	 * @return float    The remaining balance, the capital when no line is stored
	 */
	public function getRemainingBalance()
	{
		$sql = "SELECT remaining_balance FROM " . $this->db->prefix() . "ultimateimmo_immoloan_schedule"
			. " WHERE fk_loan = " . ((int) $this->id)
			. " ORDER BY period DESC LIMIT 1";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = 'Error ' . $this->db->lasterror();
			dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
			return (float) $this->capital;
		}
		$obj = $this->db->fetch_object($resql);
		$balance = ($obj && $obj->remaining_balance !== null ? (float) $obj->remaining_balance : (float) $this->capital);
		$this->db->free($resql);
		return $balance;
	}

	/**
	 * Delete every stored schedule line of the loan, the edit of the
	 * parameters of a loan and its regeneration both pass here.
	 *
	 * @param  User $user User that deletes
	 * @return int         Number of deleted lines, <0 if KO
	 */
	public function deleteSchedule(User $user)
	{
		$sql = "DELETE FROM " . $this->db->prefix() . "ultimateimmo_immoloan_schedule"
			. " WHERE fk_loan = " . ((int) $this->id);
		if (!$this->db->query($sql)) {
			$this->errors[] = 'Error ' . $this->db->lasterror();
			dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
			return -1;
		}
		return 1;
	}

	/**
	 * Delete every stored payment of the loan, the delete of the
	 * loan passes here.
	 *
	 * @param  User $user User that deletes
	 * @return int         Number of deleted payments, <0 if KO
	 */
	public function deletePayments(User $user)
	{
		$sql = "DELETE FROM " . $this->db->prefix() . "ultimateimmo_immoloan_payment"
			. " WHERE fk_loan = " . ((int) $this->id);
		if (!$this->db->query($sql)) {
			$this->errors[] = 'Error ' . $this->db->lasterror();
			dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
			return -1;
		}
		return 1;
	}

	/**
	 * Generate and store the amortization schedule of the loan: one
	 * line per month, annuity at the annual rate of the loan, monthly
	 * insurance at the insurance rate of the capital, balance carried
	 * line to line, the last line closing the balance at zero. The
	 * lines are written once and stored: the reports read them and
	 * never run this computation again.
	 *
	 * @param  User $user User that creates the lines
	 * @return int         Number of stored lines, <0 if KO
	 */
	public function generateSchedule(User $user)
	{
		global $conf;

		$capital = (float) $this->capital;
		$n = (int) $this->duration_months;
		$rate = (isset($this->annual_rate) ? (float) $this->annual_rate : 0.0);
		$insurancerate = (isset($this->insurance_rate) ? (float) $this->insurance_rate : 0.0);

		if ($this->id <= 0) {
			$this->error = 'The loan must be saved before generating its schedule';
			return -1;
		}
		if ($capital <= 0 || $n <= 0) {
			$this->error = 'The capital and the duration of the loan must be positive';
			return -1;
		}

		// Annuity of an amortizable loan: capital * i / (1 - (1+i)^-n),
		// the straight division of the capital when the rate is zero.
		$i = $rate / 100.0 / 12.0;
		if ($i > 0) {
			$payment = $capital * $i / (1.0 - pow(1.0 + $i, -$n));
		} else {
			$payment = $capital / $n;
		}
		$insurance = $capital * $insurancerate / 100.0 / 12.0;

		$this->deleteSchedule($user);

		$balance = $capital;
		$nb = 0;
		for ($period = 1; $period <= $n; $period++) {
			$interest = $balance * $i;
			$principal = ($period == $n ? $balance : $payment - $interest);
			$balance = $balance - $principal;

			$line = new ImmoLoan_Schedule($this->db);
			$line->fk_loan = (int) $this->id;
			$line->ref = $this->ref . '-' . $period;
			$line->label = $this->label;
			$line->entity = (isset($this->entity) ? (int) $this->entity : (int) $conf->entity);
			$line->period = $period;
			$line->date_payment = $this->loanDatePlusMonths((int) $period);
			$line->principal = round($principal, 2);
			$line->interest = round($interest, 2);
			$line->insurance = round($insurance, 2);
			$line->remaining_balance = round(max($balance, 0.0), 2);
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
					$lineerrors = array('A schedule line failed to save');
				}
				$this->errors = array_merge($this->errors, $lineerrors);
				$this->error = join(', ', $lineerrors);
				return -1;
			}
			$nb++;
		}
		return $nb;
	}

	/**
	 * Payment date of a period: the start date of the loan moved to
	 * the month of the period (the first period pays in the month of
	 * the start date), the day clamped to the last day of the target
	 * month when the start day does not exist there.
	 *
	 * @param  int $periods Period of the payment, 1 is the first month
	 * @return int           Timestamp of the payment date
	 */
	protected function loanDatePlusMonths($periods)
	{
		$startts = (is_numeric($this->date_start) ? (int) $this->date_start : dol_now());
		$datearray = dol_getdate($startts);
		$year = (int) $datearray['year'];
		$month = (int) $datearray['mon'] + $periods - 1;
		$day = (int) $datearray['mday'];
		$year += intdiv($month - 1, 12);
		$month = ($month - 1) % 12 + 1;
		// The length of the target month: dol_mktime() refuses an
		// empty day and answers the empty string (the empty date
		// Dolibarr means by an unset date), and an empty payment
		// date would then die on the mandatory check of the insert,
		// so the day count of the month comes from PHP itself, not
		// from a day zero call.
		$maxday = (int) date('t', (int) dol_mktime(0, 0, 0, $month, 1, $year));
		if ($day > $maxday) {
			$day = $maxday;
		}
		return dol_mktime(0, 0, 0, $month, $day, $year);
	}

	/**
	 * Total of the interest of the stored schedule lines whose
	 * payment date falls in the given year: the figure the 2044
	 * deducts. The helper reads the stored lines only, the schedule
	 * is never recomputed here.
	 *
	 * @param  int $year Calendar year of the total
	 * @return float     Sum of the stored interest of the year
	 */
	public function getYearlyInterestTotal($year)
	{
		$sql = "SELECT SUM(t.interest) as total FROM " . $this->db->prefix() . "ultimateimmo_immoloan_schedule as t"
			. " WHERE t.fk_loan = " . ((int) $this->id)
			. " AND YEAR(t.date_payment) = " . ((int) $year);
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
	 * Total of the insurance of the stored schedule lines whose
	 * payment date falls in the given year.
	 *
	 * @param  int $year Calendar year of the total
	 * @return float     Sum of the stored insurance of the year
	 */
	public function getYearlyInsuranceTotal($year)
	{
		$sql = "SELECT SUM(t.insurance) as total FROM " . $this->db->prefix() . "ultimateimmo_immoloan_schedule as t"
			. " WHERE t.fk_loan = " . ((int) $this->id)
			. " AND YEAR(t.date_payment) = " . ((int) $year);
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
