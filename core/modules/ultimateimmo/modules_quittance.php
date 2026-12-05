<?php
/* Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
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
 * \file        ultimateimmo/core/modules/ultimateimmo/modules_quittance.php
 * \ingroup     ultimateimmo
 * \brief       File that carries the model listing of the receipt family
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commondocgenerator.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';

/**
 * Class that lists the templates of the receipt family (quittance,
 * etatpaiement), the document_model type the receipt card reads.
 */
abstract class ModelePDFQuittance extends CommonDocGenerator
{
	/**
	 * Return the list of the active receipt family templates
	 *
	 * @param DoliDB   $db                  Database handler
	 * @param int      $maxfilenamelength    Length of value to show
	 * @return array<int|string, mixed>     List of templates
	 */
	public static function liste_modeles($db, $maxfilenamelength = 0)
	{
		return getListOfModels($db, 'quittance', $maxfilenamelength);
	}
}
