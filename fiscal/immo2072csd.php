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
 * \file        fiscal/immo2072csd.php
 * \ingroup     ultimateimmo
 * \brief       Redirect to the declarations page: the 2072-C-SD of the SCI a l impot sur les societes
 *              now opens as a tab of fiscal/immodeclarations.php,
 *              the fiscal year and the selected owner carried over.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

// Keep the fiscal year and the selected owner of the old URL.
$year = GETPOSTINT('year');
$fk_owner = GETPOSTINT('fk_owner');
$url = dol_buildpath('/ultimateimmo/fiscal/immodeclarations.php', 1) . '?form=2072CSD';
if ($year > 0) {
	$url .= '&year=' . $year;
}
if ($fk_owner > 0) {
	$url .= '&fk_owner=' . $fk_owner;
}
header('Location: ' . $url);
exit;
