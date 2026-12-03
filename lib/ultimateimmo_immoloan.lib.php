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
 * \file    lib/ultimateimmo_immoloan.lib.php
 * \ingroup ultimateimmo
 * \brief   Library files with common functions for ImmoLoan
 */

/**
 * Prepare array of tabs for ImmoLoan
 *
 * @param   ImmoLoan $object ImmoLoan
 * @return  array<int, array{0:string,1:string,2:string}> Array of tabs
 */
function immoloanPrepareHead($object)
{
	global $langs;

	$langs->load("ultimateimmo@ultimateimmo");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/ultimateimmo/loan/immoloan_card.php", 1) . '?id=' . $object->id;
	$head[$h][1] = $langs->trans("Card");
	$head[$h][2] = 'card';
	$h++;

	$head[$h][0] = dol_buildpath("/ultimateimmo/loan/immoloan_schedule.php", 1) . '?id=' . $object->id;
	$head[$h][1] = $langs->trans("ImmoLoanSchedule");
	$head[$h][2] = 'schedule';
	$h++;

	return $head;
}
