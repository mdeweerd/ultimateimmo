<?php
/* Copyright (C) 2013-2016	Olivier Geffroy    <jeff@jeffinfo.com>
 * Copyright (C) 2015-2016  Alexandre Spangaro <aspangaro@zendsi.com>
 * Copyright (C) 2018-2019  Philippe GRAND 	   <philippe.grand@atoo-net.com>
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
 * \file		ultimateimmo/core/modules/modules_ultimateimmo.php
 * \ingroup		ultimateimmo
 * \brief		File that contain parent class for projects models
 * 				and parent class for projects numbering models
 */
require_once (DOL_DOCUMENT_ROOT . "/core/class/commondocgenerator.class.php");

/**
 *	Parent class for ultimateimmo models
 */
abstract class ModelePDFUltimateimmo extends CommonDocGenerator
{
	public $error = '';

	/**
	 * Return list of active generation modules
	 *
	 * @param DoliDB $db handler
	 * @param int $maxfilenamelength length of value to show
	 * @return array<int|string, mixed> of templates
	 */
	// The model listings of the receipt and lease families live in
	// their own listing classes (modules_quittance.php,
	// modules_bail.php); this class stays the parent of the
	// templates themselves.
}

/**
 *  Classe mere des modeles de numerotation des references de ultimateimmo
 */
abstract class ModeleNumRefUltimateimmo
{
	/**
	 * @var string Error code (or message)
	 */
	public $error='';

	/**
	 * Dolibarr version of the numbering model ('development', 'experimental', 'dolibarr')
	 * @var string
	 */
	public $version = 'dolibarr';

	/**
	 *  Return if a model can be used or not
	 *
	 *  @return		boolean     true if model can be used
	 */
	function isEnabled()
	{
		return true;
	}

	/**
	 *  Renvoi la description par defaut du modele de numerotation
	 *
	 *  @return     string      Texte descripif
	 */
	function info()
	{
		global $langs;
		$langs->load("ultimateimmo@ultimateimmo");
		return $langs->trans("NoDescription");
	}

	/**
	 *  Renvoi un exemple de numerotation
	 *
	 *  @return     string      Example
	 */
	function getExample()
	{
		global $langs;
		$langs->load("ultimateimmo@ultimateimmo");
		return $langs->trans("NoExample");
	}

	/**
	 *  Test si les numeros deja en vigueur dans la base ne provoquent pas de
	 *  de conflits qui empecheraient cette numerotation de fonctionner.
	 *
	 *  @return     boolean     false si conflit, true si ok
	 */
	function canBeActivated()
	{
		return true;
	}

	/**
	 *  Renvoi prochaine valeur attribuee
	 *
	 *	@param	CommonObject		$object		Object receipt
	 *	@return	string					Valeur
	 */
	function getNextValue($object)
	{
		global $langs;
		return $langs->trans("NotAvailable");
	}

	/**
	 *  Renvoi version du module numerotation
	 *
	 *  @return     string      Valeur
	 */
	function getVersion()
	{
		global $langs;
		$langs->load("admin");

		if ($this->version == 'development') return $langs->trans("VersionDevelopment");
		if ($this->version == 'experimental') return $langs->trans("VersionExperimental");
		if ($this->version == 'dolibarr') return DOL_VERSION;
		if ($this->version) return $this->version;
		return $langs->trans("NotAvailable");
	}
}

