<?php
 /* Copyright (C) 2018-2019 Philippe GRAND 	<philippe.grand@atoo-net.com>
 * Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
 *
 * This program is free software: you can redistribute it and/or modify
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
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

/**
 * \file    lib/immoowner.lib.php
 * \ingroup ultimateimmo
 * \brief   Library files with common functions for ImmoOwner
 */

/**
 * Prepare array of tabs for ImmoOwner
 *
 * @param	ImmoOwner	$object		ImmoOwner
 * @return 	array<int|string, mixed>					Array of tabs
 */
function immoownerPrepareHead($object)
{
	global $db, $langs, $conf, $user;

	$langs->load("ultimateimmo@ultimateimmo");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/ultimateimmo/owner/immoowner_card.php", 1).'?id='.$object->id;
	$head[$h][1] = $langs->trans("Card");
	$head[$h][2] = 'card';
	$h++;

	if (isset($object->fields['note_public']) || isset($object->fields['note_private']))
	{
		$nbNote = 0;
		if (!empty($object->note_private)) $nbNote++;
		if (!empty($object->note_public)) $nbNote++;
		$head[$h][0] = dol_buildpath('/ultimateimmo/owner/immoowner_note.php', 1).'?id='.$object->id;
		$head[$h][1] = $langs->trans('Notes');
		if ($nbNote > 0) $head[$h][1].= ' <span class="badge">'.$nbNote.'</span>';
		$head[$h][2] = 'note';
		$h++;
	}

	require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
	require_once DOL_DOCUMENT_ROOT.'/core/class/link.class.php';
	$upload_dir = $conf->ultimateimmo->dir_output . "/owner/" . dol_sanitizeFileName($object->ref);
	$nbFiles = count(dol_dir_list($upload_dir,'files',0,'','(\.meta|_preview.*\.png)$'));
	$nbLinks=Link::count($db, $object->element, $object->id);
	$head[$h][0] = dol_buildpath("/ultimateimmo/owner/immoowner_document.php", 1).'?id='.$object->id;
	$head[$h][1] = $langs->trans('Documents');
	if (($nbFiles+$nbLinks) > 0) $head[$h][1].= ' <span class="badge">'.($nbFiles+$nbLinks).'</span>';
	$head[$h][2] = 'document';
	$h++;

	$head[$h][0] = dol_buildpath("/ultimateimmo/owner/immoowner_agenda.php", 1).'?id='.$object->id;
	$head[$h][1] = $langs->trans("Events");
	$head[$h][2] = 'agenda';
	$h++;

	// The fiscal declarations of this owner: the tab opens the
	// declarations page of the fiscalite family on the record.
	$head[$h][0] = dol_buildpath("/ultimateimmo/fiscal/immodeclarations.php", 1).'?fk_owner='.$object->id;
	$head[$h][1] = $langs->trans("ImmoFiscalTitleDeclarations");
	$head[$h][2] = 'declarations';
	$h++;

	// The co-owners of the owner under their own tab: the holders
	// of the record (the SCI or the indivision it stands for), with
	// their shares, their add, their edit and their removal.
	$head[$h][0] = dol_buildpath("/ultimateimmo/owner/immoowner_otherinfo.php", 1).'?id='.$object->id;
	$head[$h][1] = $langs->trans("ImmoOwnerOtherInfo");
	$head[$h][2] = 'otherinfo';
	$h++;

	// The valuation charts of the owner: the tab opens the charts
	// page on the properties of the record, the scope of the
	// record carried along so the reload keeps it.
	if (isset($user->rights->ultimateimmo->valuation) && !empty($user->rights->ultimateimmo->valuation->read)) {
		$head[$h][0] = dol_buildpath("/ultimateimmo/valuation/immovaluation_charts.php", 1).'?fk_owner='.$object->id.'&scope=owner';
		$head[$h][1] = $langs->trans("ImmoValuationCharts");
		$head[$h][2] = 'valuation';
		$h++;
	}

	// Show more tabs from modules
	// Entries must be declared in modules descriptor with line
	//$this->tabs = array(
	//	'entity:+tabname:Title:@ultimateimmo:/ultimateimmo/mypage.php?id=__ID__'
	//); // to add new tab
	//$this->tabs = array(
	//	'entity:-tabname:Title:@ultimateimmo:/ultimateimmo/mypage.php?id=__ID__'
	//); // to remove a tab
	complete_head_from_modules($conf, $langs, $object, $head, $h, 'ultimateimmo@ultimateimmo');

	return $head;
}
