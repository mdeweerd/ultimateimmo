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
 * \file        class/immoassociate.class.php
 * \ingroup     ultimateimmo
 * \brief       CRUD class of a co-owner share of an owner record of
 *              several holders (llx_ultimateimmo_immoassociate,
 *              SPECIFICATION.md, The co-owners of the owner section):
 *              one row per holder, its bare ownership and usufruct
 *              tantiemes, the shares the denominator check of the
 *              Other info tab sums.
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

/**
 * Class for ImmoAssociate
 */
class ImmoAssociate extends CommonObject
{
	/**
	 * @var string ID to identify managed object
	 */
	public $element = 'immoassociate';

	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = 'ultimateimmo_immoassociate';

	/**
	 * @var int<0,1>  Does this object support extrafields ? 0=No, 1=Yes
	 */
	public $isextrafieldmanaged = 0;

	/**
	 * @var string String with name of icon. Must be the part after the 'object_' into object_immoassociate.png
	 */
	public $picto = 'user@ultimateimmo';

	// BEGIN MODULEBUILDER PROPERTIES
	/**
	 * @var array<string,array{type:string,label:string,enabled:int<0,2>|string,position:int,visible:int<-6,6>|string,langfile?:string,notnull?:int<-1,1>,noteditable?:int<0,1>,alwayseditable?:int<0,1>|string,default?:string|int,index?:int<0,1>,foreignkey?:string,searchall?:int<0,1>,isameasure?:int<0,1>,css?:string,cssview?:string,csslist?:string,help?:string,helplist?:string,showoncombobox?:int<0,4>|string,disabled?:int<0,1>|string,arrayofkeyval?:array<int|string,string>,autofocusoncreate?:int<0,1>,comment?:string,copytoclipboard?:int<1,2>,validate?:int<0,1>|string,showonheader?:int<0,1>,searchmulti?:int<0,1>,picto?:string,required?:int<0,1>,placeholder?:string}>  Array with all fields and their property. Do not use it as a static var. It may be modified by constructor.
	 */
	public $fields = array(
		'rowid' => array('type' => 'integer', 'label' => 'TechnicalID', 'enabled' => 1, 'visible' => -1, 'notnull' => 1, 'position' => 10),
		'ref' => array('type' => 'varchar(128)', 'label' => 'Ref', 'enabled' => 1, 'visible' => -1, 'notnull' => 1, 'position' => 15),
		'entity' => array('type' => 'integer', 'label' => 'Entity', 'default' => 1, 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'position' => 20, 'index' => 1),
		'fk_owner' => array('type' => 'integer:ImmoOwner:ultimateimmo/class/immoowner.class.php', 'label' => 'ImmoOwner', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'position' => 30),
		'fk_associate' => array('type' => 'integer:ImmoOwner:ultimateimmo/class/immoowner.class.php', 'label' => 'ImmoOwnerCoOwner', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'position' => 35),
		'tantiemes_np' => array('type' => 'integer', 'label' => 'ImmoOwnerCoOwnersNp', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'position' => 40),
		'tantiemes_usu' => array('type' => 'integer', 'label' => 'ImmoOwnerCoOwnersUsu', 'enabled' => 1, 'visible' => 1, 'notnull' => 1, 'position' => 45),
		'date_creation' => array('type' => 'datetime', 'label' => 'DateCreation', 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'position' => 500),
		'tms' => array('type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1, 'visible' => -2, 'notnull' => 0, 'position' => 501),
		'fk_user_creat' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'position' => 510, 'foreignkey' => 'user.rowid'),
		'fk_user_modif' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserModif', 'enabled' => 1, 'visible' => -2, 'notnull' => -1, 'position' => 511),
		'import_key' => array('type' => 'varchar(14)', 'label' => 'ImportId', 'enabled' => 1, 'visible' => -2, 'notnull' => -1, 'position' => 1000),
		'status' => array('type' => 'integer', 'label' => 'Status', 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'default' => 1, 'index' => 1, 'position' => 1000, 'arrayofkeyval' => array('1' => 'Enabled', '0' => 'Disabled')),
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
	 * @var int Owner ID, the record several holders share
	 */
	public $fk_owner;
	/**
	 * @var int Co-owner ID, the owner record of the holder
	 */
	public $fk_associate;
	/**
	 * @var int Tantiemes of the bare ownership of the holder
	 */
	public $tantiemes_np;
	/**
	 * @var int Tantiemes of the usufruct of the holder
	 */
	public $tantiemes_usu;
	/**
	 * @var ''|int|null Creation date
	 */
	public $date_creation;

	/**
	 * @var int Modification timestamp
	 */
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
	 * Create object in the database: the usufruct of the share
	 * defaults to its bare ownership, the ref defaults to the
	 * rowid the way ImmoCoproLot does, the objects of the fiscal
	 * lot carrying no user facing numbering plan.
	 *
	 * @param  User $user      User that creates
	 * @param  int  $notrigger 0=launch triggers after, 1=disable triggers
	 * @return int             Return integer <0 if KO, >0 if OK
	 */
	public function create(User $user, $notrigger = 0)
	{
		if (!isset($this->tantiemes_usu) || (int) $this->tantiemes_usu < 0) {
			$this->tantiemes_usu = (int) $this->tantiemes_np;
		}
		$this->date_creation = dol_now();
		$result = $this->createCommon($user, $notrigger);
		if ($result > 0) {
			$this->fetch($this->id);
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
}
