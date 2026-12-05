<?php
/* Copyright (C) 2004-2018 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2013-2016 Olivier Geffroy      <jeff@jeffinfo.com>
 * Copyright (C) 2015-2018 Alexandre Spangaro   <aspangaro@zendsi.com>
 * Copyright (C) 2018-2021 Philippe GRAND       <philippe.grand@atoo-net.com>
 * Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

/**
 *    \defgroup   ultimateimmo     Module Ultimateimmo
 *  \brief      ultimateimmo     module descriptor.
 *
 *  \file       htdocs/ultimateimmo/core/modules/modUltimateimmo.class.php
 *  \ingroup    ultimateimmo
 *  \brief      Description and activation file for module Ultimateimmo
 */
include_once DOL_DOCUMENT_ROOT . '/core/modules/DolibarrModules.class.php';

/**
 *  Description and activation class for module Ultimateimmo
 */
class modUltimateimmo extends DolibarrModules
{
	/**
	 * Constructor. Define names, constants, directories, boxes, permissions
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $langs, $conf;

		$this->db = $db;

		// Id for module (must be unique).
		// Use here a free id (See in Home -> System information -> Dolibarr for list of used modules id).
		$this->numero = 113050;
		// Key text used to identify module (for permissions, menus, etc...)
		$this->rights_class = 'ultimateimmo';
		// Gives the possibility to the module, to provide his own family info and position of this family.
		$this->familyinfo = array(
			'atoonet' => array(
				'position' => '001',
				'label' => $langs->trans("AtooNet")
			)
		);

		// Family can be 'crm','financial','hr','projects','products','ecm','technic','interface','other'
		// It is used to group modules by family in module setup page
		$this->family = "Atoo.Net";
		// Module position in the family on 2 digits ('01', '10', '20', ...)
		$this->module_position = '01';
		// Gives the possibility to the module, to provide his own family info and position of this family (Overwrite $this->family and $this->module_position. Avoid this)
		//$this->familyinfo = array('myownfamily' => array('position' => '01', 'label' => $langs->trans("MyOwnFamily")));

		// Module label (no space allowed), used if translation string 'ModuleUltimateimmoName' not found (MyModue is name of module).
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		// Module description, used if translation string 'ModuleUltimateimmoDesc' not found (MyModue is name of module).
		$this->description = "ModuleUltimateimmoDesc";
		// Used only if file README.md and README-LL.md not found.
		$this->descriptionlong = "Solution logicielle très puissante pour toutes les agences immobilières et autres professionnels de l'immobilier";
		$editors = array('ATOO.NET', 'Jeffinfo SARL');
		$this->editor_name = implode(',', $editors);
		$editor_url = array('https://www.atoo-net.com', 'https://www.jeffinfo.com/');
		$this->editor_url = implode(', &nbsp;', $editor_url);

		// Possible values for version are: 'development', 'experimental', 'dolibarr', 'dolibarr_deprecated' or a version string like 'x.y.z'
		$this->version = '15.0.0';
		// Key used in llx_const table to save module status enabled/disabled (where ULTIMATEIMMO is value of property name of module in uppercase)
		$this->const_name = 'MAIN_MODULE_' . strtoupper($this->name);
		// Name of image file used for this module.
		// If file is in theme/yourtheme/img directory under name object_pictovalue.png, use this->picto='pictovalue'
		// If file is in module/img directory under name object_pictovalue.png, use this->picto='pictovalue@module'
		$this->picto = 'company';

		// Defined all module parts (triggers, login, substitutions, menus, css, etc...)
		// for default path (eg: /ultimateimmo/core/xxxxx) (0=disable, 1=enable)
		// for specific path of parts (eg: /ultimateimmo/core/modules/barcode)
		// for specific css file (eg: /ultimateimmo/css/ultimateimmo.css.php)
		$this->module_parts = array(
			'triggers' => 1,// Set this to 1 if module has its own trigger directory (core/triggers)
			'login' => 0,// Set this to 1 if module has its own login method file (core/login)
			'substitutions' => 1,
			// Set this to 1 if module has its own substitution function file (core/substitutions)
			'menus' => 0,
			// Set this to 1 if module has its own menus handler directory (core/menus)
			'theme' => 0,
			// Set this to 1 if module has its own theme directory (theme)
			'tpl' => 0,
			// Set this to 1 if module overwrite template dir (core/tpl)
			'barcode' => 0,
			// Set this to 1 if module has its own barcode directory (core/modules/barcode)
			'models' => 1,
			// Set this to 1 if module has its own models directory (core/modules/xxx)
			'css' => array('/ultimateimmo/css/ultimateimmo.css.php'),
			// Set this to relative path of css file if module has its own css file
			'js' => array('/ultimateimmo/js/ultimateimmo.js.php'),
			// Set this to relative path of js file if module must load a js on all pages
			'hooks' => array('data' => array('leftblock','index', 'searchform', 'thirdpartycard', 'commcard',
				'categorycard', 'contactcard', 'actioncard', 'agendathirdparty',
				'projectthirdparty',
				'infothirdparty', 'thirdpartybancard', 'consumptionthirdparty',
				'thirdpartynotification', 'thirdpartymargins',
				'thirdpartycustomerprice', 'searchform', 'globalcard','elementproperties',
				'aimcp'),
				'entity' => '0')
			// Set here all hooks context managed by module. To find available hook context, make a "grep -r '>initHooks(' *" on source code. You can also set hook context 'all'
			// The 'aimcp' context is the addMcpTools hook of the integrated
			// MCP server of the core ai module (Dolibarr 24 and newer),
			// which registers class/ultimateimmomcptools.class.php on it.
		);

		// Data directories to create when module is enabled.
		// Example: this->dirs = array("/ultimateimmo/temp","/ultimateimmo/subdir");
		$this->dirs = array(
			'/ultimateimmo',
			'/ultimateimmo/cost',
			'/ultimateimmo/rent',
			'/ultimateimmo/local',
			'/ultimateimmo/photo',
			'/ultimateimmo/property',
			'/ultimateimmo/owner',
			'/ultimateimmo/receipt',
			'/ultimateimmo/renter',
			'/ultimateimmo/rentmassgen'
		);

		// Config pages. Put here list of php page, stored into ultimateimmo/admin directory, to use to setup module.
		$this->config_page_url = array("immoreceipt.php@ultimateimmo");

		// Dependencies
		$this->hidden = false;            // A condition to hide module
		$this->depends = array("modSociete",
			"modBanque");        // List of module class names as string that must be enabled if this module is enabled
		$this->requiredby = array();    // List of module ids to disable if this one is disabled
		$this->conflictwith = array();    // List of module class names as string this module is in conflict with
		$this->langfiles = array("ultimateimmo@ultimateimmo");
		$this->phpmin = array(7, 4);                    // Minimum version of PHP required by module
		$this->need_dolibarr_version = array(20, 0);    // Minimum version of Dolibarr required by module
		$this->warnings_activation = array();                     // Warning to show when we activate module. array('always'='text') or array('FR'='textfr','ES'='textes'...)
		$this->warnings_activation_ext = array();                 // Warning to show when we activate an external module. array('always'='text') or array('FR'='textfr','ES'='textes'...)
		//$this->automatic_activation = array('FR'=>'UltimateimmoWasAutomaticallyActivatedBecauseOfYourCountryChoice');
		//$this->always_enabled = true;								// If true, can't be disabled

		// Constants
		// List of particular constants to add when module is enabled (key, 'chaine', value, desc, visible, 'current' or 'allentities', deleteonunactive)
		// Example: $this->const=array(0=>array('ULTIMATEIMMO_MYNEWCONST1','chaine','myvalue','This is a constant to add',1),
		//							   1=>array('ULTIMATEIMMO_MYNEWCONST2','chaine','myvalue','This is another constant to add',0, 'current', 1)
		// );
		$this->const = array(
			0 => array("ULTIMATEIMMO_ADDON_PDF", "chaine", "quittance", "Name of the ultimateimmo generation manager in PDF format", 0),
			1 => array("ULTIMATEIMMO_ADDON_NUMBER", "chaine", "mod_ultimateimmo_standard", "Name for numbering manager for ultimateimmo", 0),
			2 => array("ULTIMATEIMMO_ADDON_PDF_ODT_PATH", "chaine", "DOL_DATA_ROOT/doctemplates/ultimateimmo", "", 0),
		);

		if (!isset($conf->ultimateimmo) || !isset($conf->ultimateimmo->enabled)) {
			$conf->ultimateimmo = new stdClass();
			$conf->ultimateimmo->enabled = 0;
		}


		// Array to add new pages in new tabs
		$this->tabs = array();
		// Example:
		//$this->tabs[] = array('data'=>'thirdparty:+tabimmoowner_card:ImmoOwner:ultimateimmo@ultimateimmo:/ultimateimmo/owner/immoowner_card.php?id=__ID__');  					// To add a new tab identified by code tabname1
		// $this->tabs[] = array('data'=>'objecttype:+tabname2:SUBSTITUTION_Title2:mylangfile@ultimateimmo:$user->rights->othermodule->read:/ultimateimmo/mynewtab2.php?id=__ID__',  	// To add another new tab identified by code tabname2. Label will be result of calling all substitution functions on 'Title2' key.
		// $this->tabs[] = array('data'=>'objecttype:-tabname:NU:conditiontoremove');												     										// To remove an existing tab identified by code tabname
		//
		// Where objecttype can be
		// 'categories_x'	  to add a tab in category view (replace 'x' by type of category (0=product, 1=supplier, 2=customer, 3=member)
		// 'contact'          to add a tab in contact view
		// 'contract'         to add a tab in contract view
		// 'group'            to add a tab in group view
		// 'intervention'     to add a tab in intervention view
		// 'invoice'          to add a tab in customer invoice view
		// 'invoice_supplier' to add a tab in supplier invoice view
		// 'member'           to add a tab in fundation member view
		// 'opensurveypoll'	  to add a tab in opensurvey poll view
		// 'order'            to add a tab in customer order view
		// 'order_supplier'   to add a tab in supplier order view
		// 'payment'		  to add a tab in payment view
		// 'payment_supplier' to add a tab in supplier payment view
		// 'product'          to add a tab in product view
		// 'propal'           to add a tab in propal view
		// 'project'          to add a tab in project view
		// 'stock'            to add a tab in stock view
		// 'thirdparty'       to add a tab in third party view
		// 'user'             to add a tab in user view


		// Dictionaries
		$this->dictionaries = array(
			'langs' => 'ultimateimmo@ultimateimmo',
			'tabname' => array(
				MAIN_DB_PREFIX . "c_ultimateimmo_diagnostic",
				MAIN_DB_PREFIX . "c_ultimateimmo_immorent_type",
				MAIN_DB_PREFIX . "c_ultimateimmo_immoproperty_type",
				MAIN_DB_PREFIX . "c_ultimateimmo_juridique",
				MAIN_DB_PREFIX . "c_ultimateimmo_builtdate",
				MAIN_DB_PREFIX . "c_ultimateimmo_immocost_type",
				MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type",
				MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class",
				MAIN_DB_PREFIX . "ultimateimmo_immoindice",
				MAIN_DB_PREFIX . "c_ultimateimmo_immoval_source",
			),
			'tablib' => array(
				"DiagnosticImmo",
				"ImmorentType",
				"ImmoProperty_Type",
				"Juridique",
				"BuiltDate",
				"ImmoCost_Type",
				"ImmoCompteurType",
				"ImmoOwnerFiscalClass",
				"ImmoIndice",
				"ImmoValSource",
			),
			'tabsql' => array(
				'SELECT d.rowid as rowid, d.code, d.label, d.active FROM ' . MAIN_DB_PREFIX . 'c_ultimateimmo_diagnostic as d',
				'SELECT t.rowid as rowid, t.code, t.label, t.active FROM ' . MAIN_DB_PREFIX . 'c_ultimateimmo_immorent_type as t',
				'SELECT tp.rowid as rowid, tp.code, tp.label, tp.active FROM ' . MAIN_DB_PREFIX . 'c_ultimateimmo_immoproperty_type as tp',
				'SELECT t.rowid as rowid, t.code, t.label, t.active FROM ' . MAIN_DB_PREFIX . 'c_ultimateimmo_juridique as t',
				'SELECT t.rowid as rowid, t.code, t.label, t.active FROM ' . MAIN_DB_PREFIX . 'c_ultimateimmo_builtdate as t',
				'SELECT t.rowid as rowid, t.ref, t.label, t.famille, t.status FROM ' . MAIN_DB_PREFIX . 'ultimateimmo_immocost_type as t',
				'SELECT t.rowid as rowid, t.ref, t.label, t.active FROM ' . MAIN_DB_PREFIX . 'c_ultimateimmo_immocompteur_type as t',
				'SELECT t.rowid as rowid, t.ref, t.label, t.active FROM ' . MAIN_DB_PREFIX . 'c_ultimateimmo_owner_fiscal_class as t',
					'SELECT t.rowid as rowid, t.date_start, t.date_end, t.type_indice,t.amount, t.active FROM ' . MAIN_DB_PREFIX . 'ultimateimmo_immoindice as t',
				'SELECT t.rowid as rowid, t.code, t.label, t.family, t.countries, t.url_builder, t.active FROM ' . MAIN_DB_PREFIX . 'c_ultimateimmo_immoval_source as t'
			),
			'tabsqlsort' => array(
				"label ASC", "label ASC", "label ASC", "label ASC", "label ASC", "label ASC", "label ASC", "label ASC", "rowid ASC", "label ASC"
			),
			'tabfield' => array(
				"code,label", "code,label", "code,label", "code,label", "code,label", "ref,label,famille,status", "ref,label", "ref,label", "date_start,date_end,type_indice,amount", "code,label,family,countries,url_builder",
			),
			'tabfieldvalue' => array(
				"code,label", "code,label", "code,label", "code,label", "code,label", "ref,label,famille,status", "ref,label", "ref,label", "date_start,date_end,type_indice,amount", "code,label,family,countries,url_builder"
			),
			'tabfieldinsert' => array(
				"code,label", "code,label", "code,label", "code,label", "code,label", "ref,label,famille,status", "ref,label", "ref,label", "date_start,date_end,type_indice,amount", "code,label,family,countries,url_builder"
			),
			'tabrowid' => array(
				"rowid", "rowid", "rowid", "rowid", "rowid", "rowid", "rowid", "rowid", "rowid", "rowid"
			),
			'tabcond' => array(
				(bool) $conf->ultimateimmo->enabled,
				(bool) $conf->ultimateimmo->enabled,
				(bool) $conf->ultimateimmo->enabled,
				(bool) $conf->ultimateimmo->enabled,
				(bool) $conf->ultimateimmo->enabled,
				(bool) $conf->ultimateimmo->enabled,
				(bool) $conf->ultimateimmo->enabled,
				(bool) $conf->ultimateimmo->enabled,
				(bool) $conf->ultimateimmo->enabled,
				(bool) $conf->ultimateimmo->enabled,
		),
		'tabhelp' => array(
				array(),
				array(),
				array(),
				array(),
				array(),
				array(),
				array(),
				array(),
				array(),
				array(),
			)
		);

		// Boxes/Widgets
		// Add here list of php file(s) stored in ultimateimmo/core/boxes that contains class to show a widget.
		$this->boxes = array(
			//0 => array('file'               => 'box_immorenter.php', 'note' => 'Widget provided by Ultimateimmo',
			//		   'enabledbydefaulton' => 'Home')
			//1=>array('file'=>'immobilierwidget2.php@ultimateimmo','note'=>'Widget provided by ultimateimmo'),
			//2=>array('file'=>'immobilierwidget3.php@ultimateimmo','note'=>'Widget provided by ultimateimmo')
		);


		// Cronjobs (List of cron jobs entries to add when module is enabled)
		// unit_frequency must be 60 for minute, 3600 for hour, 86400 for day, 604800 for week
		$this->cronjobs = array(
			0 => array('label' => 'MyJob label', 'jobtype' => 'method',
				'class' => '/ultimateimmo/class/immorenter.class.php', 'objectname' => 'ImmoRenter',
				'method' => 'doScheduledJob', 'parameters' => '', 'comment' => 'Comment',
				'frequency' => 2, 'unitfrequency' => 3600, 'status' => 0, 'test' => true)
		);
		// Example: $this->cronjobs=array(0=>array('label'=>'My label', 'jobtype'=>'method', 'class'=>'/dir/class/file.class.php', 'objectname'=>'MyClass', 'method'=>'myMethod', 'parameters'=>'param1, param2', 'comment'=>'Comment', 'frequency'=>2, 'unitfrequency'=>3600, 'status'=>0, 'test'=>true),
		//								1=>array('label'=>'My label', 'jobtype'=>'command', 'command'=>'', 'parameters'=>'param1, param2', 'comment'=>'Comment', 'frequency'=>1, 'unitfrequency'=>3600*24, 'status'=>0, 'test'=>true)
		// );


		// Permissions
		$this->rights = array();        // Permission array used by this module

		$r = 0;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read ultimateimmo';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'read';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = '';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update ultimateimmo';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'write';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = '';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete ultimateimmo';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'delete';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = '';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read renter';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'renter';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'read';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update renter';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'renter';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'write';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete renter';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'renter';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'delete';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read rent';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'rent';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'read';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update rent';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'rent';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'write';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete rent';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'rent';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'delete';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read owner';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'owner';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'read';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update owner';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'owner';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'write';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete owner';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'owner';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'delete';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read property';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'property';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'read';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update property';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'property';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'write';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete property';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'property';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'delete';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read receipt';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'receipt';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'read';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update receipt';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'receipt';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'write';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete receipt';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'receipt';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'delete';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read payment';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'payment';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'read';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update payment';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'payment';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'write';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete payment';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'payment';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'delete';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read cost';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'cost';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'read';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update cost';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'cost';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'write';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete cost';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'cost';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'delete';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read cost_type';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'cost_type';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'read';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update cost_type';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'cost_type';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'write';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete cost_type';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'cost_type';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'delete';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read compteur';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'immocompteur';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'read';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update compteur';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'immocompteur';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'write';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete compteur';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'immocompteur';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'delete';

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read dict';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'dict';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'read';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update dict';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'dict';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'write';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete dict';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'dict';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'delete';

		// Permissions used by the building, indice and cost pages but
		// never declared: reading them raised a PHP 8 warning and the
		// checks were always false
		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read building';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'immobuilding';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'read';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update building';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'immobuilding';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'write';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete building';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'immobuilding';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'delete';

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read indice';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'immoindice';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'read';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update indice';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'immoindice';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'write';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete indice';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'immoindice';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'delete';

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read immocost';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'immocost';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'read';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update immocost';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'immocost';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'write';                    // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero + $r;    // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete immocost';    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'immocost';                // In php code, permission will be checked by test if ($user->rights->ultimateimmo->level1->level2)
		$this->rights[$r][5] = 'delete';

		// The loan of the fiscal lot (SPECIFICATION.md, Fiscalite
		// section): read, write and delete on the borrowing objects
		// and their stored schedule.
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Read immoloan';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'loan';
		$this->rights[$r][5] = 'read';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Create/Update immoloan';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'loan';
		$this->rights[$r][5] = 'write';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Delete immoloan';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'loan';
		$this->rights[$r][5] = 'delete';

		// The amortissement register of the fiscal lot (SPECIFICATION.md,
		// Fiscalite section): read, write and delete on the registers
		// and their stored table.
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Read immopropertyamort';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'amort';
		$this->rights[$r][5] = 'read';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Create/Update immopropertyamort';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'amort';
		$this->rights[$r][5] = 'write';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Delete immopropertyamort';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'amort';
		$this->rights[$r][5] = 'delete';

		// The copropriete objects of the fiscal lot (SPECIFICATION.md,
		// Fiscalite section): the syndic call of funds and the lots.
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Read immosyndiccall and immocoprolot';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'copro';
		$this->rights[$r][5] = 'read';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Create/Update immosyndiccall and immocoprolot';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'copro';
		$this->rights[$r][5] = 'write';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Delete immosyndiccall and immocoprolot';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'copro';
		$this->rights[$r][5] = 'delete';

		// The property transfer events of the fiscal lot
		// (SPECIFICATION.md, Fiscalite section): the sale and
		// purchase prorata between the seller and the buyer.
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Read immopropertytransfer';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'transfer';
		$this->rights[$r][5] = 'read';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Create/Update immopropertytransfer';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'transfer';
		$this->rights[$r][5] = 'write';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Delete immopropertytransfer';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'transfer';
		$this->rights[$r][5] = 'delete';

		// The platform statements of the short-term furnished
		// rentals of the fiscal lot (SPECIFICATION.md, Fiscalite
		// section): the amounts collected, the platform commissions
		// and the taxe de sejour, with their reconciliation.
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Read immomeublestatement';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'meuble';
		$this->rights[$r][5] = 'read';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Create/Update immomeublestatement';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'meuble';
		$this->rights[$r][5] = 'write';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Delete immomeublestatement';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'meuble';
		$this->rights[$r][5] = 'delete';

		// The SCPI parts register of the fiscal lot
		// (SPECIFICATION.md, Fiscalite section): the holdings of
		// parts, their yearly IFU imports and their cessions.
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Read immoscpi';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'scpi';
		$this->rights[$r][5] = 'read';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Create/Update immoscpi';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'scpi';
		$this->rights[$r][5] = 'write';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Delete immoscpi';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'scpi';
		$this->rights[$r][5] = 'delete';

		// The valuation records and the IFI snapshots of the fiscal
		// lot (SPECIFICATION.md, IFI and valuation section): the
		// dated valuations of the properties, the indicators they
		// feed and the IFI snapshot per owner and year.
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Read immovaluation';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'valuation';
		$this->rights[$r][5] = 'read';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Create/Update immovaluation';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'valuation';
		$this->rights[$r][5] = 'write';
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Delete immovaluation';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'valuation';
		$this->rights[$r][5] = 'delete';

		// The fiscalite reports of the part 2 (SPECIFICATION.md, the
		// fiscalite menu and the year-profile reports): read-only
		// derived data through the year profile, the sources stay
		// the cards and the lists of the part 1.
		$r++;
		$this->rights[$r][0] = $this->numero + $r;
		$this->rights[$r][1] = 'Read the fiscalite reports';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'fiscal';
		$this->rights[$r][5] = 'read';

		// Main menu entries
		$this->menu = array();            // List of menus to add
		$r = 0;

		// Add here entries to declare new menus

		$this->menu[$r++] = array(
			'fk_menu' => '',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'top',                            // This is a Top menu entry
			'titre' => 'UltimateImmo',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/dashboard.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		// The left menu carries one family per working domain of
		// the module, in the hierarchical order of the rental
		// work: the owners, the properties, the copropriete of
		// the fiscal lot, the rentals, the tenants, the receipts,
		// the payments, the rental charges, the meters of the
		// properties, then the fiscalite family (the declarations
		// and the fiscal data records the same way: the fiscal
		// lots, the results, the loans, the amortissements, the
		// transfers, the furnished rental statements, the SCPI
		// and the valuations), the setup family last: its
		// dictionaries page carries the admin tabs of the module.
		// Every page of the old flat menu stays reachable under
		// its family, and the family positions below are explicit
		// so the display order reads in the descriptor itself.

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuImmoOwner',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immoowner',
			'url' => '/ultimateimmo/owner/immoowner_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1200,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoowner',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuNewImmoOwner',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/owner/immoowner_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuImmoProperty',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immoproperty',
			'url' => '/ultimateimmo/property/immoproperty_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1210,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoproperty',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuNewImmoProperty',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immoproperty_new',
			'url' => '/ultimateimmo/property/immoproperty_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuImmoCompteur',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immocompteur',
			'url' => '/ultimateimmo/compteur/immocompteur_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1280,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '$user->rights->ultimateimmo->immocompteur->read',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocompteur',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuNewImmoCompteur',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immocompteur_new',
			'url' => '/ultimateimmo/compteur/immocompteur_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '$user->rights->ultimateimmo->immocompteur->write',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocompteur',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuImmoCompteurStats',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immocompteur_stats',
			'url' => '/ultimateimmo/compteur/stats.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '$user->rights->ultimateimmo->immocompteur->read',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);        // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocompteur',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuImmoCompteurStatsYear',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immocompteur_stats_year',
			'url' => '/ultimateimmo/compteur/stats_by_year.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '$user->rights->ultimateimmo->immocompteur->read',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocompteur',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuImmoCompteurCost',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immocompteur_cost',
			'url' => '/ultimateimmo/compteurcost/immocompteur_cost_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '$user->rights->ultimateimmo->immocompteur->read',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuImmoRenter',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immorenter',
			'url' => '/ultimateimmo/renter/immorenter_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1240,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immorenter',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuNewImmoRenter',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immorenter_new',
			'url' => '/ultimateimmo/renter/immorenter_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuImmoRent',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immorent',
			'url' => '/ultimateimmo/rent/immorent_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1230,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immorent',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuNewImmoRent',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immorent_new',
			'url' => '/ultimateimmo/rent/immorent_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuListImmoReceipt',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immoreceipt',
			'url' => '/ultimateimmo/receipt/immoreceipt_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1250,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoreceipt',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuAllReceiptperContract',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immoreceipt_createall',
			'url' => '/ultimateimmo/receipt/immoreceipt_card.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoreceipt',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuValidateReceipt',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immoreceipt_validaterent',
			'url' => '/ultimateimmo/receipt/immoreceipt_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoreceipt',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuListImmoReceiptStats',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immoreceipt',
			'url' => '/ultimateimmo/receipt/stats.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuImmoPayment',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immopayment',
			'url' => '/ultimateimmo/payment/immopayment_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1260,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immopayment',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuNewImmoPayment',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immopayment_new',
			'url' => '/ultimateimmo/payment/immopayment_card.php?actionlist=createall',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immopayment',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuListImmoPayment',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immopayment_list',
			'url' => '/ultimateimmo/payment/immopayment_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immopayment',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuListImmoPaymentStats',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immopayment_list',
			'url' => '/ultimateimmo/payment/stats.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuListImmoCost',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immocost',
			'url' => '/ultimateimmo/cost/immocost_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1270,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocost',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuNewImmoCost',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immocost_new_cost',
			'url' => '/ultimateimmo/cost/immocost_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocost',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuRenterCost',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immocost_renter_cost',
			'url' => '/ultimateimmo/cost/cost_renter.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocost',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuStatisticsCost',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immocost_stats_cost',
			'url' => '/ultimateimmo/cost/stats.php?type_stats=cost_type',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocost',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuStatisticsCostFourn',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immocost_stats_cost',
			'url' => '/ultimateimmo/cost/stats.php?type_stats=fourn_type',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocost',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuSpreadCharges',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immospreadcharge',
			'url' => '/ultimateimmo/cost/immopreadcharges_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);

		// The copropriete family: the lots and the syndic calls
		// of funds read under one family, the calls with their
		// error report; the property record carries the calls of
		// its own property under its card (property/
		// syndiccall.php, the tab of immopropertyPrepareHead).
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties',
			'type' => 'left',
			'titre' => 'MenuImmoCopro',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immocopro',
			'url' => '/ultimateimmo/copro/immocoprolot_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1220,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocopro',
			'type' => 'left',
			'titre' => 'MenuNewImmoCoproLot',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/copro/immocoprolot_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocopro',
			'type' => 'left',
			'titre' => 'MenuImmoSyndicCall',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/copro/immosyndiccall_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocopro',
			'type' => 'left',
			'titre' => 'MenuNewImmoSyndicCall',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/copro/immosyndiccall_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocopro',
			'type' => 'left',
			'titre' => 'MenuImmoSyndicCallReport',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immosyndiccall_report',
			'url' => '/ultimateimmo/copro/immosyndiccall_report.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		// The history of the copropriete charges joins the copro
		// family: the bailleur and tenant shares of every year.
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immocopro',
			'type' => 'left',
			'titre' => 'ImmoSyndicCallStats',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immosyndiccall_stats',
			'url' => '/ultimateimmo/copro/immosyndiccall_stats.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties',
			'type' => 'left',
			'titre' => 'MenuImmoFiscal',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immoindex',
			'url' => '/ultimateimmo/fiscal/immoindex.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1290,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '$user->rights->ultimateimmo->fiscal->read',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex',
			'type' => 'left',
			'titre' => 'MenuImmoFiscalDeclarations',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/fiscal/immodeclarations.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '$user->rights->ultimateimmo->fiscal->read',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex',
			'type' => 'left',
			'titre' => 'MenuImmoIfiSnapshot',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/ifi/immoifi_snapshot.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		// The demo test case of the bo reads under the fiscalite
		// family the way the fiscalite index links it.
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex',
			'type' => 'left',
			'titre' => 'ImmoFiscalDemoTitle',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/fiscal/immodemo.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		// The data export and import page joins the fiscal family:
		// the whole module data travels between environments,
		// anonymised or not.
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex',
			'type' => 'left',
			'titre' => 'ImmoDataTitle',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immodata',
			'url' => '/ultimateimmo/admin/immodata.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '$user->rights->ultimateimmo->fiscal->read',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuStatisticsResult',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immocost_stats_result',
			'url' => '/ultimateimmo/result/result.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuImmoLotFiscal',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immobuilding',
			'url' => '/ultimateimmo/building/immobuilding_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both 		// 0=Menu for internal users, 1=external users, 2=both

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex',
			'type' => 'left',
			'titre' => 'MenuImmoLoan',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immoloan',
			'url' => '/ultimateimmo/loan/immoloan_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoloan',
			'type' => 'left',
			'titre' => 'MenuNewImmoLoan',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/loan/immoloan_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex',
			'type' => 'left',
			'titre' => 'MenuImmoPropertyAmort',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immopropertyamort',
			'url' => '/ultimateimmo/amort/immoproperty_amort_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immopropertyamort',
			'type' => 'left',
			'titre' => 'MenuNewImmoPropertyAmort',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/amort/immoproperty_amort_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex',
			'type' => 'left',
			'titre' => 'MenuImmoPropertyTransfer',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immopropertytransfer',
			'url' => '/ultimateimmo/transfer/immoproperty_transfer_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immopropertytransfer',
			'type' => 'left',
			'titre' => 'MenuNewImmoPropertyTransfer',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/transfer/immoproperty_transfer_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex',
			'type' => 'left',
			'titre' => 'MenuImmoMeubleStatement',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immomeublestatement',
			'url' => '/ultimateimmo/meuble/immo_meuble_statement_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immomeublestatement',
			'type' => 'left',
			'titre' => 'MenuNewImmoMeubleStatement',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/meuble/immo_meuble_statement_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex',
			'type' => 'left',
			'titre' => 'MenuImmoScpi',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immoscpi',
			'url' => '/ultimateimmo/scpi/immoscpi_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoscpi',
			'type' => 'left',
			'titre' => 'MenuNewImmoScpi',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/scpi/immoscpi_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex',
			'type' => 'left',
			'titre' => 'MenuImmoValuation',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_immovaluation',
			'url' => '/ultimateimmo/valuation/immovaluation_list.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immoindex',
			'type' => 'left',
			'titre' => 'MenuImmoValuationCharts',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/valuation/immovaluation_charts.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties,fk_leftmenu=ultimateimmo_immovaluation',
			'type' => 'left',
			'titre' => 'MenuNewImmoValuation',
			'mainmenu' => 'properties',
			'leftmenu' => '',
			'url' => '/ultimateimmo/valuation/immovaluation_card.php?action=create',
			'langs' => 'ultimateimmo@ultimateimmo',
			'position' => 1100 + $r,
			'enabled' => '$conf->ultimateimmo->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);

		// The setup family reads last: its dictionaries page
		// carries the admin tabs of the module, the dictionaries
		// tab one of them.
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=properties',
			// '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type' => 'left',                            // This is a Left menu entry
			'titre' => 'MenuImmoSetup',
			'mainmenu' => 'properties',
			'leftmenu' => 'ultimateimmo_setup',
			'url' => '/ultimateimmo/dict.php',
			'langs' => 'ultimateimmo@ultimateimmo',
			// Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position' => 1300,
			'enabled' => '$conf->ultimateimmo->enabled',
			// Define condition to show or hide menu entry. Use '$conf->ultimateimmo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms' => '1',
			// Use 'perms'=>'$user->rights->ultimateimmo->level1->level2' if you want your menu with a permission rules
			'target' => '',
			'user' => 2
		);                                // 0=Menu for internal users, 1=external users, 2=both
	}

	/**
	 *    Function called when module is enabled.
	 *    The init function add constants, boxes, permissions and menus (defined in constructor) into Dolibarr database.
	 *    It also creates data directories
	 *
	 * @param string $options Options when enabling module ('', 'noboxes')
	 * @return     int                1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		global $conf, $langs, $mysoc;
		$this->_load_tables('/ultimateimmo/sql/');

		// Create extrafields
		include_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';
		$extrafields = new ExtraFields($this->db);

		//$result1=$extrafields->addExtraField('myattr1', "New Attr 1 label", 'boolean', 1,  3, 'thirdparty',   0, 0, '', '', 1, '', 0, 0, '', '', 'ultimateimmo@ultimateimmo', '$conf->ultimateimmo->enabled');
		//$result2=$extrafields->addExtraField('myattr2', "New Attr 2 label", 'varchar', 1, 10, 'project',      0, 0, '', '', 1, '', 0, 0, '', '', 'ultimateimmo@ultimateimmo', '$conf->ultimateimmo->enabled');
		//$result3=$extrafields->addExtraField('myattr3', "New Attr 3 label", 'varchar', 1, 10, 'bank_account', 0, 0, '', '', 1, '', 0, 0, '', '', 'ultimateimmo@ultimateimmo', '$conf->ultimateimmo->enabled');
		//$result4=$extrafields->addExtraField('myattr4', "New Attr 4 label", 'select',  1,  3, 'thirdparty',   0, 1, '', array('options'=>array('code1'=>'Val1','code2'=>'Val2','code3'=>'Val3')), 1 '', 0, 0, '', '', 'ultimateimmo@ultimateimmo', '$conf->ultimateimmo->enabled');
		//$result5=$extrafields->addExtraField('myattr5', "New Attr 5 label", 'text',    1, 10, 'user',         0, 0, '', '', 1, '', 0, 0, '', '', 'ultimateimmo@ultimateimmo', '$conf->ultimateimmo->enabled');

		// The demo test case of the fiscalite part 2 (SPECIFICATION.md,
		// Fiscalite section): a boolean extrafield marks the records the
		// demo page creates on the owners, the properties, the receipts
		// and the costs, and the owner card reads it to show the removal
		// button of the record and its dependencies. addExtraField is
		// idempotent, so a reactivation never duplicates the registry
		// row, and the guard keeps the block readable as one unit.
		if (empty($conf->global->ULTIMATEIMMO_DEMO_EXTRAFIELDS)) {
			$extrafields->addExtraField('demo', "Demo", 'boolean', 100, '', 'ultimateimmo_immoowner', 0, 0, '', '', 1, '', 0, 0, '', '', 'ultimateimmo@ultimateimmo');
			$extrafields->addExtraField('demo', "Demo", 'boolean', 100, '', 'ultimateimmo_immoproperty', 0, 0, '', '', 1, '', 0, 0, '', '', 'ultimateimmo@ultimateimmo');
			$extrafields->addExtraField('demo', "Demo", 'boolean', 100, '', 'ultimateimmo_immoreceipt', 0, 0, '', '', 1, '', 0, 0, '', '', 'ultimateimmo@ultimateimmo');
			$extrafields->addExtraField('demo', "Demo", 'boolean', 100, '', 'ultimateimmo_immocost', 0, 0, '', '', 1, '', 0, 0, '', '', 'ultimateimmo@ultimateimmo');
			dolibarr_set_const($this->db, 'ULTIMATEIMMO_DEMO_EXTRAFIELDS', 1, 'chaine', 0, '', $conf->entity);
			$conf->global->ULTIMATEIMMO_DEMO_EXTRAFIELDS = 1;
		}

		// The rental families of the demo case carry the same demo
		// flag: the renters, the leases, the payments and the meters.
		// Same rule as the block above: the guard keeps the creation
		// once per entity.
		if (empty($conf->global->ULTIMATEIMMO_DEMO_RENTAL_EXTRAFIELDS)) {
			$extrafields->addExtraField('demo', "Demo", 'boolean', 100, '', 'ultimateimmo_immorenter', 0, 0, '', '', 1, '', 0, 0, '', '', 'ultimateimmo@ultimateimmo');
			$extrafields->addExtraField('demo', "Demo", 'boolean', 100, '', 'ultimateimmo_immorent', 0, 0, '', '', 1, '', 0, 0, '', '', 'ultimateimmo@ultimateimmo');
			$extrafields->addExtraField('demo', "Demo", 'boolean', 100, '', 'ultimateimmo_immopayment', 0, 0, '', '', 1, '', 0, 0, '', '', 'ultimateimmo@ultimateimmo');
			$extrafields->addExtraField('demo', "Demo", 'boolean', 100, '', 'ultimateimmo_immocompteur', 0, 0, '', '', 1, '', 0, 0, '', '', 'ultimateimmo@ultimateimmo');
			dolibarr_set_const($this->db, 'ULTIMATEIMMO_DEMO_RENTAL_EXTRAFIELDS', 1, 'chaine', 0, '', $conf->entity);
			$conf->global->ULTIMATEIMMO_DEMO_RENTAL_EXTRAFIELDS = 1;
		}

		// The fiscal lot reads the tax regime of a lessor from a
		// fk_fiscal_class column of the owner table. The sql file
		// of a fresh installation already carries the column, but
		// _load_tables() only runs the CREATE TABLE of a new file
		// and never alters an existing table, so an installation
		// activated with an older version never receives it. Run
		// the migration once, guarded by a const so an activation
		// failure never repeats it, and ignore the duplicate
		// column error of a fresh installation.
		if (empty($conf->global->ULTIMATEIMMO_FISCAL_SCHEMA)) {
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immoowner ADD COLUMN fk_fiscal_class integer NULL");
			dolibarr_set_const($this->db, 'ULTIMATEIMMO_FISCAL_SCHEMA', 1, 'chaine', 0, '', $conf->entity);
			$conf->global->ULTIMATEIMMO_FISCAL_SCHEMA = 1;
		}

		// The fiscal lot extends the cost lines with the support of
		// the charge (direct invoice, copro call of funds, provision
		// regularisation), its recovery (bailleur, locataire, shared)
		// with the bail clause reference of the contractual recovery,
		// and the recoverable VAT flag. Same rule as the owner column
		// above: the sql file carries the columns on a fresh
		// installation, the migration adds them to an installation
		// activated with an older version, guarded by its own const,
		// and the duplicate column errors of a fresh installation are
		// ignored.
		if (empty($conf->global->ULTIMATEIMMO_FISCAL_SCHEMA_IMMOCOST)) {
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immocost ADD COLUMN support smallint NULL");
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immocost ADD COLUMN recovery smallint NULL");
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immocost ADD COLUMN recovery_clause varchar(64) NULL");
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immocost ADD COLUMN vat_recoverable smallint NULL");
			dolibarr_set_const($this->db, 'ULTIMATEIMMO_FISCAL_SCHEMA_IMMOCOST', 1, 'chaine', 0, '', $conf->entity);
			$conf->global->ULTIMATEIMMO_FISCAL_SCHEMA_IMMOCOST = 1;
		}

		// The works classification of the fiscal lot (SPECIFICATION.md,
		// Fiscalite section): a works_class enum on the cost lines
		// (repair deductible, improvement, energy renovation), the
		// field the detailed works table of the declarations reads.
		// Same rule as above: the sql file carries the column on a
		// fresh installation, the migration adds it to an older one,
		// guarded by its own const, and the duplicate column error of
		// a fresh installation is ignored.
		if (empty($conf->global->ULTIMATEIMMO_FISCAL_SCHEMA_IMMOCOST_WORKS)) {
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immocost ADD COLUMN works_class smallint NULL");
			dolibarr_set_const($this->db, 'ULTIMATEIMMO_FISCAL_SCHEMA_IMMOCOST_WORKS', 1, 'chaine', 0, '', $conf->entity);
			$conf->global->ULTIMATEIMMO_FISCAL_SCHEMA_IMMOCOST_WORKS = 1;
		}

		// The dependency numbers of the property (SPECIFICATION.md,
		// Bail premises section): the garage, the parking spot and
		// the cellar numbers the bail contract enumerates in its
		// Dependances block. Same rule as above: the sql file
		// carries the columns on a fresh installation, the
		// migration adds them to an installation activated with an
		// older version, guarded by its own const, and the
		// duplicate column errors of a fresh installation are
		// ignored.
		if (empty($conf->global->ULTIMATEIMMO_PROPERTY_DEPENDENCIES)) {
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty ADD COLUMN garage_num varchar(32) NULL");
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty ADD COLUMN parkingspot_num varchar(32) NULL");
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty ADD COLUMN cellar_num varchar(32) NULL");
			dolibarr_set_const($this->db, 'ULTIMATEIMMO_PROPERTY_DEPENDENCIES', 1, 'chaine', 0, '', $conf->entity);
			$conf->global->ULTIMATEIMMO_PROPERTY_DEPENDENCIES = 1;
		}

		// The diagnostics read their documents apart
		// (SPECIFICATION.md, diagnostics section): the uploaded
		// files move to their own table, one row per file, because
		// a single file often carries several diagnostics and one
		// file can serve several types. The sql files carry the
		// table and the fk_doc and fk_replaces columns on a fresh
		// installation, the migration adds them to an installation
		// activated with an older version, guarded by its own
		// const, and the duplicate column and table errors of a
		// fresh installation are ignored. The migration then
		// backfills the doc rows from the legacy occurrences that
		// carry their file inline: one doc row per legacy
		// occurrence, the occurrence keeps its inline filename so
		// the rows written before the split stay readable either
		// way.
		if (empty($conf->global->ULTIMATEIMMO_DIAG_SCHEMA)) {
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_diagnostic ADD COLUMN fk_doc integer NULL");
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_diagnostic ADD COLUMN fk_replaces integer NULL");

			$resql = $this->db->query("SELECT rowid, entity, fk_property, filename, fk_user_creat FROM " . MAIN_DB_PREFIX . "ultimateimmo_diagnostic"
				. " WHERE fk_doc IS NULL AND filename IS NOT NULL AND filename <> ''");
			if ($resql) {
				while ($obj = $this->db->fetch_object($resql)) {
					$entity = (isset($obj->entity) && (int) $obj->entity > 0) ? (int) $obj->entity : 1;
					$this->db->query("INSERT INTO " . MAIN_DB_PREFIX . "ultimateimmo_diagnostic_doc"
						. " (ref, entity, fk_property, label, filename, date_creation, fk_user_creat, status)"
						. " VALUES ('', " . $entity . ", " . ((int) $obj->fk_property) . ", '"
						. $this->db->escape($obj->filename) . "', '" . $this->db->escape($obj->filename) . "', '"
						. $this->db->idate(dol_now()) . "', " . ((int) $obj->fk_user_creat) . ", 1)");
					$docid = (int) $this->db->last_insert_id(MAIN_DB_PREFIX . "ultimateimmo_diagnostic_doc");
					if ($docid > 0) {
						$this->db->query("UPDATE " . MAIN_DB_PREFIX . "ultimateimmo_diagnostic_doc SET ref = " . $docid . " WHERE rowid = " . $docid);
						$this->db->query("UPDATE " . MAIN_DB_PREFIX . "ultimateimmo_diagnostic SET fk_doc = " . $docid . " WHERE rowid = " . ((int) $obj->rowid));
					}
				}
				$this->db->free($resql);
			}

			dolibarr_set_const($this->db, 'ULTIMATEIMMO_DIAG_SCHEMA', 1, 'chaine', 0, '', $conf->entity);
			$conf->global->ULTIMATEIMMO_DIAG_SCHEMA = 1;
		}

		// The syndic classification of the fiscal lot (SPECIFICATION.md,
		// Fiscalite section): the invoiced total read on the syndic
		// invoice on the call of funds, and on each line the
		// classification carried by the syndic, the definitive
		// classification of the module and its human validation. The
		// sql files carry the columns on a fresh installation, the
		// migration adds them to an older one, guarded by its own
		// const, and the duplicate column error of a fresh
		// installation is ignored.
		if (empty($conf->global->ULTIMATEIMMO_SYNDIC_CLASS)) {
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall ADD COLUMN amount_invoiced double(24,8) NULL");
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall_line ADD COLUMN syndic_class varchar(80) NULL");
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall_line ADD COLUMN module_class varchar(20) NULL");
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall_line ADD COLUMN ai_proposal varchar(80) NULL");
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immosyndiccall_line ADD COLUMN validated tinyint DEFAULT 0 NOT NULL");
			dolibarr_set_const($this->db, 'ULTIMATEIMMO_SYNDIC_CLASS', 1, 'chaine', 0, '', $conf->entity);
			$conf->global->ULTIMATEIMMO_SYNDIC_CLASS = 1;
		}

		// The short-term furnished rental of the fiscal lot
		// (SPECIFICATION.md, Fiscalite section): the meuble de
		// tourisme lease carries the platform (Airbnb and similar)
		// and its classement, 0 to 5 stars. Same rule as the columns
		// above: the sql file carries them on a fresh installation,
		// the migration adds them to an installation activated with
		// an older version, guarded by its own const, and the
		// duplicate column errors of a fresh installation are
		// ignored.
		if (empty($conf->global->ULTIMATEIMMO_MEUBLE_RENT)) {
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immorent ADD COLUMN platform varchar(64) NULL");
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immorent ADD COLUMN classement integer NULL");
			dolibarr_set_const($this->db, 'ULTIMATEIMMO_MEUBLE_RENT', 1, 'chaine', 0, '', $conf->entity);
			$conf->global->ULTIMATEIMMO_MEUBLE_RENT = 1;
		}

		// The display order of the biens: a position column on the
		// property, the interface lists, the declarations and the
		// pieces reading the biens in the order the lessor defined.
		// Same rule as the columns above: the sql file carries the
		// column on a fresh installation, the migration adds it to
		// an installation activated with an older version, guarded
		// by its own const, and the duplicate column error of a
		// fresh installation is ignored.
		if (empty($conf->global->ULTIMATEIMMO_PROPERTY_POSITION)) {
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty ADD COLUMN position integer NULL");
			dolibarr_set_const($this->db, 'ULTIMATEIMMO_PROPERTY_POSITION', 1, 'chaine', 0, '', $conf->entity);
			$conf->global->ULTIMATEIMMO_PROPERTY_POSITION = 1;
		}

		// The co-owners of an owner record of several holders
		// (SPECIFICATION.md, The co-owners of the owner section): the
		// share rows live in their own table
		// (llx_ultimateimmo_immoassociate, one row per holder with its
		// bare ownership and usufruct tantiemes, created by the sql file
		// of a fresh installation and by _load_tables on a reactivation
		// that never saw it), and the denominator of the shares reads a
		// tantiemes_total column of the owner table. Same rule as the
		// columns above: the sql file carries the column on a fresh
		// installation, the migration adds it to an installation
		// activated with an older version, guarded by its own const,
		// and the duplicate column error of a fresh installation is
		// ignored.
		if (empty($conf->global->ULTIMATEIMMO_COOWNER_SCHEMA)) {
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immoowner ADD COLUMN tantiemes_total integer NULL");
			dolibarr_set_const($this->db, 'ULTIMATEIMMO_COOWNER_SCHEMA', 1, 'chaine', 0, '', $conf->entity);
			$conf->global->ULTIMATEIMMO_COOWNER_SCHEMA = 1;
		}

		// The meters of the rental lot (SPECIFICATION.md, the
		// meters and their readings): a counter row carries its
		// own serial number (num_compteur, the number printed on
		// the meter itself), its localisation inside the bien,
		// and the source of its reading value (the syndic charge
		// regularisation, the tenant reading, the owner reading,
		// the inventory reading). Same rule as the columns above:
		// the sql file carries the columns on a fresh
		// installation, the migration adds them to an
		// installation activated with an older version, guarded
		// by its own const, and the duplicate column errors of a
		// fresh installation are ignored.
		if (empty($conf->global->ULTIMATEIMMO_COMPTEUR_SOURCE)) {
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immocompteur ADD COLUMN num_compteur varchar(128) NULL");
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immocompteur ADD COLUMN localisation varchar(255) NULL");
			$this->db->query("ALTER TABLE " . MAIN_DB_PREFIX . "ultimateimmo_immocompteur ADD COLUMN source smallint NULL");
			dolibarr_set_const($this->db, 'ULTIMATEIMMO_COMPTEUR_SOURCE', 1, 'chaine', 0, '', $conf->entity);
			$conf->global->ULTIMATEIMMO_COMPTEUR_SOURCE = 1;
		}

		// The meuble de tourisme joins the dictionary of the lease
		// types (llx_c_ultimateimmo_immorent_type, the location_type
		// column of the rent table): the type exists in every
		// country, its label travels through the module lang files
		// the way the core dictionaries do. The row is inserted only
		// when the code is still missing, so a reactivation never
		// duplicates nor overwrites what the users recorded
		// themselves, and the data.sql rows of a fresh installation
		// stay untouched.
		$langs->load("ultimateimmo@ultimateimmo");
		$resql = $this->db->query("SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_immorent_type WHERE code = 'TOURISM_FURNISHED'");
		$nbtourism = ($resql ? (int) $this->db->fetch_object($resql)->nb : 0);
		if ($resql) {
			$this->db->free($resql);
		}
		if ($nbtourism == 0) {
			$sqlt = "INSERT INTO " . MAIN_DB_PREFIX . "c_ultimateimmo_immorent_type (code, entity, label, active) VALUES"
				. " ('TOURISM_FURNISHED', " . (int) $conf->entity . ", '" . $this->db->escape($langs->transnoentitiesnoconv("ImmorentTypeTourismFurnished")) . "', 1)";
			$this->db->query($sqlt);
		}

		$sql = array(
			"INSERT IGNORE INTO " . MAIN_DB_PREFIX . "c_ultimateimmo_immoreceipt_status (rowid, code, label, active) VALUES
					(0, 'STATUS_DRAFT', '" . $langs->trans("Draft") . "', 1),
					(1, 'STATUS_VALIDATED', '" . $langs->trans("Validate") . "', 1);"
		);

		// The diagnostics and rent-index dictionaries ship empty
		// upstream. A company that declares France receives, on
		// activation, the mandatory French real estate diagnostics
		// and the quarterly IRL reference values (INSEE, base 100
		// fourth quarter 1998) the annual rent revision divides;
		// the rows come from the INSEE Informations rapides of
		// 2026-01-15. Each table is filled only when it is still
		// empty, so a reactivation never duplicates nor overwrites
		// what the users recorded themselves, and nothing is
		// inserted for another country (the dictionaries of the
		// dict.php tabs stay the source of truth for every other
		// case).
		if (is_object($mysoc) && $mysoc->country_code == 'FR') {
			$resql = $this->db->query("SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_diagnostic");
			$nbdict = ($resql ? (int) $this->db->fetch_object($resql)->nb : 0);
			if ($resql) {
				$this->db->free($resql);
			}
			if ($nbdict == 0) {
				$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "c_ultimateimmo_diagnostic (code, entity, label, active) VALUES
					('DPE', " . (int) $conf->entity . ", 'Diagnostic de performance énergétique', 1),
					('DAPP', " . (int) $conf->entity . ", 'Amiante : dossier amiante des parties privatives (DAPP)', 1),
					('CREP', " . (int) $conf->entity . ", 'Plomb : constat de risque d''exposition au plomb (CREP)', 1),
					('TER', " . (int) $conf->entity . ", 'Termites : état parasitaire', 1),
					('ELE', " . (int) $conf->entity . ", 'État de l''installation intérieure d''électricité', 1),
					('GAZ', " . (int) $conf->entity . ", 'État de l''installation intérieure de gaz', 1),
					('ERP', " . (int) $conf->entity . ", 'État des risques naturels, miniers et technologiques', 1),
					('CARREZ', " . (int) $conf->entity . ", 'Mesurage de superficie (loi Carrez)', 1),
					('SPANC', " . (int) $conf->entity . ", 'Assainissement non collectif (SPANC)', 1),
					('BRUIT', " . (int) $conf->entity . ", 'Nuisances sonores (aérodrome)', 1),
					('PISCINE', " . (int) $conf->entity . ", 'Sécurité des piscines', 1);";
			}

			$resql = $this->db->query("SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoindice");
			$nbindice = ($resql ? (int) $this->db->fetch_object($resql)->nb : 0);
			if ($resql) {
				$this->db->free($resql);
			}
			if ($nbindice == 0) {
				$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "ultimateimmo_immoindice (date_start, date_end, type_indice, amount, active) VALUES
					('2022-01-01', '2022-03-31', 'IRL INSEE', 133.93, 1),
					('2022-04-01', '2022-06-30', 'IRL INSEE', 135.84, 1),
					('2022-07-01', '2022-09-30', 'IRL INSEE', 136.27, 1),
					('2022-10-01', '2022-12-31', 'IRL INSEE', 137.26, 1),
					('2023-01-01', '2023-03-31', 'IRL INSEE', 138.61, 1),
					('2023-04-01', '2023-06-30', 'IRL INSEE', 140.59, 1),
					('2023-07-01', '2023-09-30', 'IRL INSEE', 141.03, 1),
					('2023-10-01', '2023-12-31', 'IRL INSEE', 142.06, 1),
					('2024-01-01', '2024-03-31', 'IRL INSEE', 143.46, 1),
					('2024-04-01', '2024-06-30', 'IRL INSEE', 145.17, 1),
					('2024-07-01', '2024-09-30', 'IRL INSEE', 144.51, 1),
					('2024-10-01', '2024-12-31', 'IRL INSEE', 144.64, 1),
					('2025-01-01', '2025-03-31', 'IRL INSEE', 145.47, 1),
					('2025-04-01', '2025-06-30', 'IRL INSEE', 146.68, 1),
					('2025-07-01', '2025-09-30', 'IRL INSEE', 145.77, 1),
					('2025-10-01', '2025-12-31', 'IRL INSEE', 145.78, 1);";
			}

			// The owner fiscal classes of the fiscal lot are French
			// tax regimes (dict.php tab ImmoOwnerFiscalClass, the
			// fk_fiscal_class column of the owner table): like the
			// diagnostics above, they are recorded only for a
			// company that declares France, with their French
			// labels, and only when the dictionary table is still
			// empty, so a reactivation never duplicates nor
			// overwrites what the users recorded themselves.
			$resql = $this->db->query("SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class");
			$nbfiscalclass = ($resql ? (int) $this->db->fetch_object($resql)->nb : 0);
			if ($resql) {
				$this->db->free($resql);
			}
			if ($nbfiscalclass == 0) {
				$sql[] = "INSERT INTO " . MAIN_DB_PREFIX . "c_ultimateimmo_owner_fiscal_class (ref, entity, label, active) VALUES
					('MICRO_FONCIER', " . (int) $conf->entity . ", 'Location nue : micro-foncier', 1),
					('REEL', " . (int) $conf->entity . ", 'Location nue : régime réel', 1),
					('LMNP', " . (int) $conf->entity . ", 'Location meublée : LMNP', 1),
					('SCI_IR', " . (int) $conf->entity . ", 'SCI à l''impôt sur le revenu', 1),
					('SCI_IS', " . (int) $conf->entity . ", 'SCI à l''impôt sur les sociétés', 1),
					('SOCIETE', " . (int) $conf->entity . ", 'Société à l''impôt sur les sociétés', 1),
					('INDIVISION', " . (int) $conf->entity . ", 'Indivision', 1);";
			}
		}

		// The cost types the cost cards, the ventilation and the
		// adjustment selectors read (fk_cost_type, the dict.php
		// "ImmoCost_Type" tab) ship the same way: sql/data.sql lists
		// eighteen of them, but _load_tables() only executes the
		// llx_*.sql files, so the table stays empty on activation.
		// The types that exist in every country are recorded for
		// every country through the module lang files, the way the
		// core dictionaries do (a language without a module file
		// falls back to the English label); a French company also
		// receives the types tied to the French rules, with their
		// French labels like the diagnostics above. The table is
		// filled only when it is still empty, so a reactivation
		// never duplicates nor overwrites what the users recorded
		// themselves.
		$langs->load("ultimateimmo@ultimateimmo");
		$resql = $this->db->query("SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocost_type");
		$nbcosttype = ($resql ? (int) $this->db->fetch_object($resql)->nb : 0);
		if ($resql) {
			$this->db->free($resql);
		}
		if ($nbcosttype == 0) {
			$famrecoverable = $this->transOrEnglish($langs, 'ImmoCostTypeFamilyRecoverable', 'Recoverable (tenant) charge');
			$famdeductible = $this->transOrEnglish($langs, 'ImmoCostTypeFamilyDeductible', 'Deductible expense');
			$famnondeductible = $this->transOrEnglish($langs, 'ImmoCostTypeFamilyNonDeductible', 'Non-deductible expense');
			$famcoownership = $this->transOrEnglish($langs, 'ImmoCostTypeFamilyCoownership', 'Co-ownership management');

			$costtypes = array(
				// Universal types, refs kept from sql/data.sql
				array('COSTTYPE001', 'ImmoCostTypeMaintenance', 'Building and equipment maintenance', $famrecoverable),
				array('COSTTYPE002', 'ImmoCostTypeCommonConsumption', 'Common-area utilities', $famrecoverable),
				array('COSTTYPE003', 'ImmoCostTypeIndividualConsumption', 'Individual utilities', $famrecoverable),
				array('COSTTYPE005', 'ImmoCostTypeOther', 'Other', $famrecoverable),
				array('COSTTYPE006', 'ImmoCostTypeAdminFees', 'Administration and management fees', $famdeductible),
				array('COSTTYPE007', 'ImmoCostTypeInsurance', 'Insurance premiums', $famdeductible),
				array('COSTTYPE008', 'ImmoCostTypeRepairs', 'Repair, upkeep and improvement works', $famdeductible),
				array('COSTTYPE014', 'ImmoCostTypeLoanInterest', 'Loan interest', $famdeductible),
				// Lessor categories of the fiscal lot (SPECIFICATION,
				// Fiscalite): they feed the declaration lines of the
				// year profiles.
				array('COSTTYPE019', 'ImmoCostTypeFiscalStamps', 'Fiscal stamps and taxes', $famdeductible),
				array('COSTTYPE020', 'ImmoCostTypeLegalFees', 'Legal fees (lease, litigation)', $famdeductible),
				array('COSTTYPE021', 'ImmoCostTypeDiagnostics', 'Diagnostics and leak search', $famdeductible),
				array('COSTTYPE022', 'ImmoCostTypePNOInsurance', 'Owner non-occupant insurance (PNO)', $famdeductible),
			);

			if (is_object($mysoc) && $mysoc->country_code == 'FR') {
				// Types tied to the French rules (labels of sql/data.sql)
				$costtypes[] = array('COSTTYPE004', null, "Taxe d'enlèvement des ordures ménagères", $famrecoverable);
				$costtypes[] = array('COSTTYPE009', null, "Charges récupérables non récupérées au départ du locataire", $famdeductible);
				$costtypes[] = array('COSTTYPE010', null, "Indemnités d'éviction, frais de relogement", $famdeductible);
				$costtypes[] = array('COSTTYPE011', null, "Taxes foncières, taxes annexes", $famdeductible);
				$costtypes[] = array('COSTTYPE012', null, "Autres", $famdeductible);
				$costtypes[] = array('COSTTYPE013', null, "Charge non déductible", $famnondeductible);
				$costtypes[] = array('COSTTYPE015', null, "Provision pour charge", $famcoownership);
				$costtypes[] = array('COSTTYPE016', null, "Arrêté des comptes : Charges récupérables/locatives", $famcoownership);
				$costtypes[] = array('COSTTYPE017', null, "Arrêté des comptes : Charges déductibles", $famcoownership);
				$costtypes[] = array('COSTTYPE018', null, "Arrêté des comptes : Charges non déductibles", $famcoownership);
			}

			$sqlcosttype = "INSERT INTO " . MAIN_DB_PREFIX . "ultimateimmo_immocost_type (entity, ref, label, famille, fk_user_create, status, date_creation, tms) VALUES";
			$i = 0;
			foreach ($costtypes as $costtype) {
				$label = (is_null($costtype[1]) ? $costtype[2] : $this->transOrEnglish($langs, $costtype[1], $costtype[2]));
				$sqlcosttype .= ($i++ ? "," : "") . "\n(" . (int) $conf->entity . ", '" . $this->db->escape($costtype[0]) . "', '" . $this->db->escape($label) . "', '" . $this->db->escape($costtype[3]) . "', 1, 1, NOW(), NOW())";
			}
			$sql[] = $sqlcosttype . ";";
		}

		// The meter types answer the same question: the dictionary
		// table stays empty on activation although every reading
		// of the compteur card carries a compteur_type_id that is
		// notnull, and the stats pages default their filter to the
		// first active type, so an installation without types can
		// neither record a meter reading nor read its own stats.
		// The types exist in every country, so they are recorded
		// through the module lang files like the universal cost
		// types (English fallback for a language the module does
		// not ship), and the table is filled only when still
		// empty, so a reactivation never duplicates nor overwrites
		// what the users recorded themselves.
		$resql = $this->db->query("SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type");
		$nbcompteurtype = ($resql ? (int) $this->db->fetch_object($resql)->nb : 0);
		if ($resql) {
			$this->db->free($resql);
		}
		if ($nbcompteurtype == 0) {
			$compteurtypes = array(
				array('COLD_WATER', 'ImmoCompteurTypeColdWater', 'Cold water'),
				array('HOT_WATER', 'ImmoCompteurTypeHotWater', 'Hot water'),
				array('ELECTRICITY', 'ImmoCompteurTypeElectricity', 'Electricity'),
				array('GAS', 'ImmoCompteurTypeGas', 'Gas'),
				array('HEATING', 'ImmoCompteurTypeHeating', 'Heating'),
				array('OTHER', 'ImmoCompteurTypeOther', 'Other'),
			);

			$sqlcompteurtype = "INSERT INTO " . MAIN_DB_PREFIX . "c_ultimateimmo_immocompteur_type (ref, entity, label, active) VALUES";
			$i = 0;
			foreach ($compteurtypes as $compteurtype) {
				$label = $this->transOrEnglish($langs, $compteurtype[1], $compteurtype[2]);
				$sqlcompteurtype .= ($i++ ? "," : "") . "\n('" . $this->db->escape($compteurtype[0]) . "', " . (int) $conf->entity . ", '" . $this->db->escape($label) . "', 1)";
			}
			$sql[] = $sqlcompteurtype . ";";
		}

		// The owner types answer the same question for the owner
		// card and the owner list (fk_owner_type): the table is a
		// full object table, not a dictionary row of the admin
		// tabs, so it stays empty on activation although the owner
		// card reads it and its own admin list exists. The type
		// that exists in every country is recorded through the
		// module lang files (English fallback for a language the
		// module does not ship), the French forms tied to the
		// French rules read their French labels the way the cost
		// types do, and the table is filled only when still
		// empty, so a reactivation never duplicates nor overwrites
		// what the users recorded themselves.
		$resql = $this->db->query("SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner_type");
		$nbownertype = ($resql ? (int) $this->db->fetch_object($resql)->nb : 0);
		if ($resql) {
			$this->db->free($resql);
		}
		if ($nbownertype == 0) {
			$ownertypes = array(
				array('NATURAL_PERSON', 'ImmoOwnerTypeNaturalPerson', 'Natural person (private landlord)'),
			);

			if (is_object($mysoc) && $mysoc->country_code == 'FR') {
				$ownertypes[] = array('SCI', null, 'Société civile immobilière (SCI)');
				$ownertypes[] = array('INDIVISION', null, 'Indivision');
				$ownertypes[] = array('SOCIETE', null, 'Société (personne morale)');
			}

			$sqlownertype = "INSERT INTO " . MAIN_DB_PREFIX . "ultimateimmo_immoowner_type (entity, ref, label, fk_user_creat, status, date_creation, tms) VALUES";
			$i = 0;
			foreach ($ownertypes as $ownertype) {
				$label = (is_null($ownertype[1]) ? $ownertype[2] : $this->transOrEnglish($langs, $ownertype[1], $ownertype[2]));
				$sqlownertype .= ($i++ ? "," : "") . "\n(" . (int) $conf->entity . ", '" . $this->db->escape($ownertype[0]) . "', '" . $this->db->escape($label) . "', 1, 1, NOW(), NOW())";
			}
			$sql[] = $sqlownertype . ";";
		}

		// The external valuation source registry of the fiscal lot
		// (SPECIFICATION.md, IFI and valuation section): the
		// dictionary table the property card reads to show the
		// sources usable for the country of the property. The
		// table stays empty on activation although the module setup
		// and the property card read it, so the initial registry of
		// the SPEC (open transactions data, estimate services,
		// listings) is recorded here, only when the table is still
		// empty, so a reactivation never duplicates nor overwrites
		// what the users recorded themselves. The labels are brand
		// names, they stay untranslated.
		$resql = $this->db->query("SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "c_ultimateimmo_immoval_source");
		$nbvalsource = ($resql ? (int) $this->db->fetch_object($resql)->nb : 0);
		if ($resql) {
			$this->db->free($resql);
		}
		if ($nbvalsource == 0) {
			$valsources = array(
			// Open transactions data
			array('DVF_FRANCE', 'open_data', 'FR', 'https://app.dvf.etalab.gouv.fr/', 10),
			array('STATBEL_PRICES', 'open_data', 'BE', 'https://statbel.fgov.be/fr/themes/prix-vente-batiments-residentiels', 20),
			array('HM_LAND_REGISTRY', 'open_data', 'GB', 'https://landregistry.data.gov.uk/app/ppd/', 30),
			array('EUROSTAT_HPI', 'open_data', 'EU', 'https://ec.europa.eu/eurostat/databrowser/view/tpi190/default/table?lang=en', 40),
			// Estimate services
			array('MEILLEURSAGENTS', 'estimate', 'FR', 'https://www.meilleursagents.com/prix-immobilier/{city}/', 50),
			array('NOTAIRES_FR', 'estimate', 'FR', 'https://www.immobilier.notaires.fr/fr/prix-de-l-immobilier', 60),
			array('IMMOWEB_ESTIMATE', 'estimate', 'BE', 'https://www.immoweb.be/fr/estimation-gratuite?searchText={address}+{postcode}+{city}', 70),
			// Listings and market prices
			array('SELOGER', 'listings', 'FR', 'https://www.seloger.com/recherche.html?where={address}+{postcode}+{city}', 80),
			array('LEBONCOIN', 'listings', 'FR', 'https://www.leboncoin.fr/recherche?category=10&text={address}+{postcode}+{city}', 90),
			array('IMMOWEB_LISTINGS', 'listings', 'BE', 'https://www.immoweb.be/fr/recherche?searchText={address}+{postcode}+{city}', 100),
			array('ATHOME', 'listings', 'LU', 'https://www.athome.lu/fr/acheter/?q={address}+{city}', 110),
			array('IMMOBILIENSCOUT24', 'listings', 'DE', 'https://www.immobilienscout24.de/immobilien.html?searchstring={address}+{postcode}+{city}', 120),
			array('IMMOBILIARE_IT', 'listings', 'IT', 'https://www.immobiliare.it/ricerca.html?qs={address}+{city}', 130),
			array('IDEALISTA', 'listings', 'ES', 'https://www.idealista.com/en/venta-viviendas/{city}/', 140),
			array('FUNDA', 'listings', 'NL', 'https://www.funda.nl/koop/{city}/', 150),
			array('RIGHTMOVE', 'listings', 'GB', 'https://www.rightmove.co.uk/property-for-sale/{city}.html', 160),
			array('ZOOPLA', 'listings', 'GB', 'https://www.zoopla.co.uk/for-sale/{city}/', 170),
			array('ZILLOW', 'listings', 'US', 'https://www.zillow.com/homes/{address},-{city}_rb/', 180),
			);

			$sqlvalsource = "INSERT INTO " . MAIN_DB_PREFIX . "c_ultimateimmo_immoval_source (code, entity, label, family, countries, url_builder, active, position) VALUES";
			$i = 0;
			foreach ($valsources as $valsource) {
				$sqlvalsource .= ($i++ ? "," : "") . "
('" . $this->db->escape($valsource[0]) . "', " . (int) $conf->entity . ", '" . $this->db->escape($valsource[0]) . "', '" . $this->db->escape($valsource[1]) . "', '" . $this->db->escape($valsource[2]) . "', '" . $this->db->escape($valsource[3]) . "', 1, " . (int) $valsource[4] . ")";
			}
			$sql[] = $sqlvalsource . ";";
		}
		// Document templates: the receipt family (quittance,
		// etatpaiement) and the lease family (bail_vide) own their
		// document_model types, and the activation registers the
		// three templates so the model selectors of the cards carry
		// their entries without a visit to the setup page. The
		// statement pair per template keeps the registration
		// idempotent over the reactivations.
		$sql = array_merge($sql, array(
			"DELETE FROM " . MAIN_DB_PREFIX . "document_model WHERE nom = 'quittance' AND type = 'quittance' AND entity = " . ((int) $conf->entity),
			"INSERT INTO " . MAIN_DB_PREFIX . "document_model (nom, type, entity) VALUES('quittance', 'quittance', " . ((int) $conf->entity) . ")",
			"DELETE FROM " . MAIN_DB_PREFIX . "document_model WHERE nom = 'etatpaiement' AND type = 'quittance' AND entity = " . ((int) $conf->entity),
			"INSERT INTO " . MAIN_DB_PREFIX . "document_model (nom, type, entity) VALUES('etatpaiement', 'quittance', " . ((int) $conf->entity) . ")",
			"DELETE FROM " . MAIN_DB_PREFIX . "document_model WHERE nom = 'bail_vide' AND type = 'bail' AND entity = " . ((int) $conf->entity),
			"INSERT INTO " . MAIN_DB_PREFIX . "document_model (nom, type, entity) VALUES('bail_vide', 'bail', " . ((int) $conf->entity) . ")",
			"DELETE FROM " . MAIN_DB_PREFIX . "document_model WHERE nom = 'chargeloc' AND entity = " . ((int) $conf->entity)
		));

		// The document templates of the module lived under one shared
		// document_model type, so the receipt card and the lease card
		// offered the templates of each other. The migration moves
		// the rows and the stored model_pdf values of an older
		// installation to their family once, guarded by a const so
		// an activation failure never repeats it.
		if (empty($conf->global->ULTIMATEIMMO_DOC_FAMILIES)) {
			$this->db->query("UPDATE " . MAIN_DB_PREFIX . "document_model SET type = 'quittance' WHERE type = 'ultimateimmo' AND nom IN ('quittance', 'etatpaiement')");
			$this->db->query("UPDATE " . MAIN_DB_PREFIX . "document_model SET type = 'bail' WHERE type = 'ultimateimmo' AND nom = 'bail_vide'");
			$this->db->query("DELETE FROM " . MAIN_DB_PREFIX . "document_model WHERE type = 'ultimateimmo'");
			$this->db->query("UPDATE " . MAIN_DB_PREFIX . "ultimateimmo_immoreceipt SET model_pdf = 'quittance' WHERE model_pdf IN ('bail_vide', 'chargeloc')");
			$this->db->query("UPDATE " . MAIN_DB_PREFIX . "ultimateimmo_immorent SET model_pdf = 'bail_vide' WHERE model_pdf IN ('quittance', 'etatpaiement', 'chargeloc')");
			dolibarr_set_const($this->db, 'ULTIMATEIMMO_DOC_FAMILIES', 1, 'chaine', 0, '', $conf->entity);
			$conf->global->ULTIMATEIMMO_DOC_FAMILIES = 1;
		}

		// The menu rows of an installation were inserted by the
		// descriptor of the version it first activated, and Dolibarr
		// never refreshes them: insert_menus() only creates, and an
		// upgrade keeps the entries of the old descriptor, whose GET
		// actions (createall on the receipt card, validaterent on the
		// receipt list) the CSRF protection of a hardened user
		// (MAIN_SECURITY_CSRF_WITH_TOKEN 3) refuses with 403. Deleting
		// the module menu rows before _init() re-creates them rebuilds
		// the menu from the descriptor of the running version at every
		// activation and upgrade.
		$this->delete_menus();

		$result = $this->_init($sql, $options);

		if ($result) {
			// Permissions added by a version newer than the one an
			// installation first activated are unknown to that
			// installation: Dolibarr registers them in llx_rights_def
			// on reactivation but grants them to nobody, so the checks
			// of the building, indice and cost pages stay false for
			// every existing user. Grant each of them to every user
			// that already holds an older permission of the module.
			// INSERT IGNORE keeps the migration idempotent
			// (uk_user_rights on entity, fk_user, fk_id).
			$newfamilies = array('immobuilding', 'immoindice', 'immocost');
			foreach ($this->rights as $right) {
				if (empty($right[4]) || !in_array($right[4], $newfamilies)) {
					continue;
				}
				$sqlmig = "INSERT IGNORE INTO " . MAIN_DB_PREFIX . "user_rights (entity, fk_user, fk_id)";
				$sqlmig .= " SELECT DISTINCT ur.entity, ur.fk_user, " . ((int) $right[0]);
				$sqlmig .= " FROM " . MAIN_DB_PREFIX . "user_rights ur";
				$sqlmig .= " JOIN " . MAIN_DB_PREFIX . "rights_def rd ON rd.id = ur.fk_id AND rd.entity = ur.entity";
				$sqlmig .= " WHERE rd.module = '" . $this->db->escape($this->rights_class) . "'";
				$this->db->query($sqlmig);
			}
		}

		return $result;
	}

	/**
	 * Return the translation of a module key, or the English
	 * fallback when the module ships no file for the loaded
	 * language. The cost-type seed of init() stores the result
	 * once at activation, so a language without a module lang
	 * file must not record the raw key.
	 *
	 * @param  Translate	$langs		Translation object
	 * @param  string		$key		Translation key of ultimateimmo@ultimateimmo
	 * @param  string		$fallback	English label for the languages without a module file
	 * @return string					Translated label, or the fallback
	 */
	private function transOrEnglish($langs, $key, $fallback)
	{
		$tmp = $langs->trans($key);
		return ($tmp != $key && $tmp != '') ? $tmp : $fallback;
	}

	/**
	 *    Function called when module is disabled.
	 *    Remove from database constants, boxes and permissions from Dolibarr database.
	 *    Data directories are not deleted
	 *
	 * @param string $options Options when enabling module ('', 'noboxes')
	 * @return     int                1 if OK, 0 if KO
	 */
	public function remove($options = '')
	{
		$sql = array();
		return $this->_remove($sql, $options);
	}
}
