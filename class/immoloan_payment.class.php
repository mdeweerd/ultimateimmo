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
 * \file        class/immoloan_payment.class.php
 * \ingroup     ultimateimmo
 * \brief       CRUD class of an effective payment of a loan of the fiscal
 *              lot (llx_ultimateimmo_immoloan_payment, SPECIFICATION.md,
 *              Fiscalite section): a payment records what the lessor
 *              really paid, against a stored schedule line or standing
 *              alone (a late penalty, an early repayment fee, mortgage
 *              fees). The split amounts are the suggestion of the
 *              schedule line the user corrects, never a recomputation.
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

/**
 * Class for ImmoLoan_Payment
 */
class ImmoLoan_Payment extends CommonObject
{
	/**
	 * @var string ID to identify managed object
	 */
	public $element = 'immoloan_payment';

	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = 'ultimateimmo_immoloan_payment';

	/**
	 * @var int<0,1>  Does this object support extrafields ? 0=No, 1=Yes
	 */
	public $isextrafieldmanaged = 0;

	/**
	 * @var string String with name of icon. Must be the part after the 'object_' into object_immoloan_payment.png
	 */
	public $picto = 'immoproperty@ultimateimmo';

	// BEGIN MODULEBUILDER PROPERTIES
	/**
	 * @var array<string,array{type:string,label:string,enabled:int<0,2>|string,position:int,visible:int<-6,6>|string,langfile?:string,notnull?:int<-1,1>,noteditable?:int<0,1>,alwayseditable?:int<0,1>|string,default?:string|int,index?:int<0,1>,foreignkey?:string,searchall?:int<0,1>,isameasure?:int<0,1>,css?:string,cssview?:string,csslist?:string,help?:string,helplist?:string,showoncombobox?:int<0,4>|string,disabled?:int<0,1>|string,arrayofkeyval?:array<int|string,string>,autofocusoncreate?:int<0,1>,comment?:string,copytoclipboard?:int<1,2>,validate?:int<0,1>|string,showonheader?:int<0,1>,searchmulti?:int<0,1>,picto?:string,required?:int<0,1>,placeholder?:string}>  Array with all fields and their property. Do not use it as a static var. It may be modified by constructor.
	 */
	public $fields = array(
		'rowid' => array('type' => 'integer', 'label' => 'TechnicalID', 'enabled' => 1, 'visible' => -1, 'notnull' => 1, 'position' => 10),
		'ref' => array('type' => 'varchar(128)', 'label' => 'Ref', 'enabled' => 1, 'visible' => -1, 'notnull' => 1, 'position' => 15),
		'entity' => array('type' => 'integer', 'label' => 'Entity', 'default' => 1, 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'position' => 20, 'index' => 1),
		'label' => array('type' => 'varchar(255)', 'label' => 'Label', 'enabled' => 1, 'visible' => -1, 'position' => 25),
		'fk_loan' => array('type' => 'integer:ImmoLoan:ultimateimmo/class/immoloan.class.php', 'label' => 'ImmoLoan', 'enabled' => 1, 'visible' => -1, 'notnull' => 1, 'position' => 30),
		'fk_schedule' => array('type' => 'integer:ImmoLoan_Schedule:ultimateimmo/class/immoloan_schedule.class.php', 'label' => 'ImmoLoanPeriod', 'enabled' => 1, 'visible' => -1, 'notnull' => -1, 'position' => 35),
		'date_payment' => array('type' => 'date', 'label' => 'ImmoLoanDatePayment', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'position' => 40),
		'amount' => array('type' => 'real', 'label' => 'ImmoLoanPaymentAmount', 'enabled' => 1, 'visible' => 1, 'notnull' => -1, 'isameasure' => 1, 'position' => 45),
		'principal' => array('type' => 'real', 'label' => 'ImmoLoanPrincipal', 'enabled' => 1, 'visible' => 1, 'notnull' => -1, 'isameasure' => 1, 'position' => 50),
		'interest' => array('type' => 'real', 'label' => 'ImmoLoanInterest', 'enabled' => 1, 'visible' => 1, 'notnull' => -1, 'isameasure' => 1, 'position' => 55),
		'insurance' => array('type' => 'real', 'label' => 'ImmoLoanInsurance', 'enabled' => 1, 'visible' => 1, 'notnull' => -1, 'isameasure' => 1, 'position' => 60),
		'payment_type' => array('type' => 'integer', 'label' => 'ImmoLoanPaymentType', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'default' => 1, 'position' => 65, 'arrayofkeyval' => array('1' => 'ImmoLoanPaymentType1', '2' => 'ImmoLoanPaymentType2', '3' => 'ImmoLoanPaymentType3', '4' => 'ImmoLoanPaymentType4', '5' => 'ImmoLoanPaymentType5', '6' => 'ImmoLoanPaymentType6')),
		'note_public' => array('type' => 'html', 'label' => 'NotePublic', 'enabled' => 1, 'visible' => -1, 'position' => 66, 'notnull' => -1),
		'note_private' => array('type' => 'html', 'label' => 'NotePrivate', 'enabled' => 1, 'visible' => -1, 'position' => 67, 'notnull' => -1),
		'date_creation' => array('type' => 'datetime', 'label' => 'DateCreation', 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'position' => 500),
		'tms' => array('type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1, 'visible' => -2, 'notnull' => 0, 'position' => 501),
		'fk_user_creat' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'position' => 510, 'foreignkey' => 'user.rowid'),
		'fk_user_modif' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserModif', 'enabled' => 1, 'visible' => -2, 'notnull' => -1, 'position' => 511),
		'import_key' => array('type' => 'varchar(14)', 'label' => 'ImportId', 'enabled' => 1, 'visible' => -2, 'notnull' => -1, 'position' => 1000),
		'status' => array('type' => 'integer', 'label' => 'Status', 'enabled' => 1, 'visible' => -1, 'notnull' => 1, 'default' => 1, 'index' => 1, 'position' => 1000, 'arrayofkeyval' => array('1' => 'Enabled', '0' => 'Disabled')),
	);

	/**
	 * @var int ID
	 */
	public $rowid;

	/**
	 * @var string Ref
	 */
	public $ref;

	/**
	 * @var int Entity
	 */
	public $entity;

	/**
	 * @var string|null Label
	 */
	public $label;

	/**
	 * @var int Loan ID
	 */
	public $fk_loan;

	/**
	 * @var int|null Schedule line ID the payment records against
	 */
	public $fk_schedule;

	/**
	 * @var int|string Payment date
	 */
	public $date_payment;

	/**
	 * @var float|null Total amount really paid
	 */
	public $amount;

	/**
	 * @var float|null Principal share of the payment
	 */
	public $principal;

	/**
	 * @var float|null Interest share of the payment
	 */
	public $interest;

	/**
	 * @var float|null Insurance share of the payment
	 */
	public $insurance;

	/**
	 * @var int Payment type, 1 installment, 2 late penalty,
	 *      3 early repayment fee, 4 mortgage fees, 5 housing loan,
	 *      6 other
	 */
	public $payment_type;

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
	 * Load the stored payments of a loan, ordered by payment date.
	 *
	 * @param  int    $loanid Loan ID
	 * @return array<int, ImmoLoan_Payment>    Payments of the loan, ordered by payment date, empty array if the query fails
	 */
	public function fetchAllFromLoan($loanid)
	{
		$records = array();

		$sql = "SELECT ";
		$sql .= $this->getFieldList('t');
		$sql .= " FROM " . $this->db->prefix() . $this->table_element . " as t";
		$sql .= " WHERE t.fk_loan = " . ((int) $loanid);
		$sql .= " ORDER BY t.date_payment ASC, t.rowid ASC";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->errors[] = 'Error ' . $this->db->lasterror();
			dol_syslog(__METHOD__ . ' ' . join(',', $this->errors), LOG_ERR);
			return array();
		}
		$num = $this->db->num_rows($resql);
		$i = 0;
		while ($i < $num) {
			$obj = $this->db->fetch_object($resql);

			$record = new self($this->db);
			$record->setVarsFromFetchObj($obj);

			$records[] = $record;

			$i++;
		}
		$this->db->free($resql);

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
		return dol_escape_htmltag($this->ref);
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
