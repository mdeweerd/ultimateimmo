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
 *  \file       immoowner_otherinfo.php
 *  \ingroup    ultimateimmo
 *  \brief      Page of the Other info tab of the owner: the
 *              associates of its properties (the copropriete lots
 *              the other owners carry on them), their add, their
 *              removal and the check of their tantiemes sum
 *              (SPECIFICATION.md, The associates of the owner
 *              section).
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immocoprolot.class.php');
dol_include_once('/ultimateimmo/lib/immoowner.lib.php');

// Load traductions files requiredby by page
$langs->loadLangs(array("ultimateimmo@ultimateimmo", "companies", "other"));

// Get parameters
$id = GETPOSTINT('id');
$action = GETPOST('action', 'alpha');
$confirm = GETPOST('confirm', 'alpha');
$lotid = GETPOSTINT('lotid');

// Initialize technical objects
$object = new ImmoOwner($db);
$hookmanager->initHooks(array('immoownerotherinfo'));

// Load object
include DOL_DOCUMENT_ROOT . '/core/actions_fetchobject.inc.php';  // Must be include, not include_once  // Include fetch and fetch_thirdparty but not fetch_optionals

$permissiontoread = $user->rights->ultimateimmo->read;
$permissiontoadd = $user->rights->ultimateimmo->write;
$permissiontodelete = $user->rights->ultimateimmo->delete;

if (empty($permissiontoread)) {
	accessforbidden();
}

/*
 * Actions
 */

$parameters = array();
$reshook = $hookmanager->executeHooks('doActions', $parameters, $object, $action);    // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($reshook) && $object->id > 0) {
	// The add of an associate: one copropriete lot of another
	// owner on one property of the record, asked by the form
	// under the associates table.
	if ($action == 'addassocie' && $permissiontoadd && GETPOST('token', 'alpha') == newToken()) {
		$propertyid = GETPOSTINT('propertyid');
		$associeid = GETPOSTINT('associeid');
		$tantiemes = GETPOSTINT('tantiemes');

		$error = 0;

		// The property must belong to the record and the
		// associate must be another owner.
		$propertyids = array();
		$properties = $object->fetchProperties();
		if ($properties === -1) {
			setEventMessages($object->error, $object->errors, 'errors');
			$error++;
		} else {
			foreach ($properties as $property) {
				$propertyids[] = (int) $property['propertyid'];
			}
		}
		if (!in_array($propertyid, $propertyids, true)) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("ImmoProperty")), null, 'errors');
			$error++;
		}
		if ($associeid <= 0 || $associeid == (int) $object->id) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("ImmoOwner")), null, 'errors');
			$error++;
		}
		if ($tantiemes <= 0) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("ImmoCoproLotTantiemes")), null, 'errors');
			$error++;
		}

		if (!$error) {
			// The label of the lot reads the name of the associate,
			// the ref defaults to the rowid the way the class does.
			$associe = new ImmoOwner($db);
			$associe->fetch($associeid);
			$lot = new ImmoCoproLot($db);
			$lot->label = trim(((string) $associe->firstname) . ' ' . ((string) $associe->lastname));
			$lot->fk_property = $propertyid;
			$lot->fk_owner = $associeid;
			$lot->tantiemes = $tantiemes;
			$lot->status = 1;
			$lotid = $lot->create($user);
			if (!$lotid || $lotid < 0) {
				setEventMessages($lot->error, $lot->errors, 'errors');
			} else {
				setEventMessages($langs->trans("ImmoOwnerAssocieAdded"), null);
			}
		}
		header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id);
		exit;
	}

	// The removal of an associate, confirmed by its dialog: the
	// lot must sit on one property of the record.
	if ($action == 'confirm_deleteassocie' && $permissiontodelete && $confirm == 'yes' && $lotid > 0) {
		$lot = new ImmoCoproLot($db);
		if ($lot->fetch($lotid) <= 0) {
			setEventMessages($langs->trans("RecordNotFound"), null, 'errors');
		} else {
			$propertyids = array();
			$properties = $object->fetchProperties();
			if ($properties === -1) {
				$properties = array();
			}
			foreach ($properties as $property) {
				$propertyids[] = (int) $property['propertyid'];
			}
			if (!in_array((int) $lot->fk_property, $propertyids, true)) {
				accessforbidden();
			}
			$result = $lot->delete($user);
			if ($result <= 0) {
				setEventMessages($lot->error, $lot->errors, 'errors');
			} else {
				setEventMessages($langs->trans("ImmoOwnerAssocieDeleted"), null);
			}
		}
		header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id);
		exit;
	}
}

/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImmoOwnerOtherInfo");
llxHeader('', $title);

if ($object->id <= 0) {
	// The record the tab belongs to never loaded: the branch the
	// smoke walk reads.
	print '<div class="opacitymedium">' . $langs->trans("NoRecordFound") . '</div>';
	llxFooter();
	$db->close();
	exit;
}

$head = immoownerPrepareHead($object);
print dol_get_fiche_head($head, 'otherinfo', $langs->trans("ImmoOwner"), -1, 'user');

$linkback = '<a href="' . dol_buildpath('/ultimateimmo/owner/immoowner_list.php', 1) . '?restore_lastsearch_values=1">' . $langs->trans("BackToList") . '</a>';
dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', '');

// The associates of the owner and the tantiemes sums of its
// properties, one query each.
$associes = $object->fetchAssociates();
if ($associes === -1) {
	setEventMessages($object->error, $object->errors, 'errors');
	$associes = array();
}
$tantiemessums = $object->fetchTantiemesSums();
if ($tantiemessums === -1) {
	setEventMessages($object->error, $object->errors, 'errors');
	$tantiemessums = array();
}

// The tantiemes check: the lots of a property must sum to the
// millieme total, the properties in error read beside the title.
$tantiemeswarnings = array();
foreach ($tantiemessums as $sum) {
	if ((int) $sum['tantiemes'] !== (int) ImmoCoproLot::TANTIEMES_TOTAL) {
		$tantiemeswarnings[] = $langs->trans("ImmoOwnerTantiemesWarning", $sum['propertyref'], (int) $sum['tantiemes'], (int) ImmoCoproLot::TANTIEMES_TOTAL);
	}
}

print '<div class="underbanner clearboth"></div>';

// The confirmation dialog of the removal of an associate.
$formconfirm = '';
if ($action == 'deleteassocie' && $lotid > 0) {
	$formconfirm = $form->formconfirm($_SERVER['PHP_SELF'] . '?id=' . $object->id . '&lotid=' . $lotid, $langs->trans("ImmoOwnerAssocieDelete"), $langs->trans("ImmoOwnerAssocieDeleteConfirm"), 'confirm_deleteassocie', '', 0, 1);
}
print $formconfirm;

// The associates table, the warning of the tantiemes check beside
// its title.
print load_fiche_titre($langs->trans("ImmoOwnerAssocies"), '', '');
if (count($tantiemeswarnings) > 0) {
	print '<div class="warning">' . img_picto('', 'warning') . ' ' . implode(' ', array_map('dol_escape_htmltag', $tantiemeswarnings)) . '</div>';
}

if (count($associes) == 0) {
	print '<div class="opacitymedium">' . $langs->trans("ImmoOwnerNoAssocie") . '</div>';
} else {
	print '<div class="div-table-responsive">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>' . $langs->trans("ImmoOwnerAssocies") . '</td>';
	print '<td>' . $langs->trans("ImmoProperty") . '</td>';
	print '<td>' . $langs->trans("ImmoCoproLot") . '</td>';
	print '<td class="right">' . $langs->trans("ImmoCoproLotTantiemes") . '</td>';
	print '<td class="right">&nbsp;</td>';
	print '</tr>';
	foreach ($associes as $associe) {
		$associeabel = $associe['associename'] !== '' ? $associe['associename'] : $associe['associeref'];
		print '<tr>';
		print '<td><a href="' . dol_buildpath('/ultimateimmo/owner/immoowner_card.php', 1) . '?id=' . $associe['associeid'] . '">' . dol_escape_htmltag($associeabel) . '</a></td>';
		print '<td><a href="' . dol_buildpath('/ultimateimmo/property/immoproperty_card.php', 1) . '?id=' . $associe['propertyid'] . '">' . dol_escape_htmltag($associe['propertyref']) . '</a></td>';
		print '<td><a href="' . dol_buildpath('/ultimateimmo/copro/immocoprolot_card.php', 1) . '?id=' . $associe['lotid'] . '">' . dol_escape_htmltag($associe['lotref']) . '</a></td>';
		print '<td class="right">' . (int) $associe['tantiemes'] . ' / ' . (int) $associe['totaltantiemes'] . '</td>';
		print '<td class="right">';
		print dolGetButtonAction($langs->trans("ImmoOwnerAssocieDelete"), '', 'delete', $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&lotid=' . $associe['lotid'] . '&action=deleteassocie&token=' . newToken(), '', $permissiontodelete);
		print '</td>';
		print '</tr>';
	}
	print '</table>';
	print '</div>';
}

// The add form of an associate: one property of the record, one
// other owner, the tantiemes of its lot.
if ($permissiontoadd) {
	$properties = $object->fetchProperties();
	if ($properties === -1) {
		$properties = array();
	}

	$ownerarray = array();
	$sql = "SELECT o.rowid AS rowid, TRIM(CONCAT_WS(' ', o.firstname, o.lastname)) AS name";
	$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoowner as o";
	$sql .= " WHERE o.entity = " . (int) $conf->entity . " AND o.rowid <> " . (int) $object->id;
	$sql .= " ORDER BY o.lastname, o.firstname";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$ownerarray[(int) $obj->rowid] = trim((string) $obj->name);
		}
		$db->free($resql);
	}

	if (count($properties) > 0 && count($ownerarray) > 0) {
		print '<br>';
		print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="addassocie">';
		print '<span>' . $langs->trans("ImmoOwnerAssocieAdd") . ':</span> ';
		print '<select name="associeid" class="flat">';
		print '<option value="0">&nbsp;</option>';
		foreach ($ownerarray as $owneridopt => $ownerlabel) {
			print '<option value="' . $owneridopt . '">' . dol_escape_htmltag($ownerlabel) . '</option>';
		}
		print '</select> ';
		print '<select name="propertyid" class="flat">';
		print '<option value="0">&nbsp;</option>';
		foreach ($properties as $property) {
			$propertylabel = $property['propertylabel'] !== '' ? $property['propertylabel'] : $property['propertyref'];
			print '<option value="' . (int) $property['propertyid'] . '">' . dol_escape_htmltag($propertylabel) . '</option>';
		}
		print '</select> ';
		print '<input type="number" name="tantiemes" class="flat maxwidth50" min="1" value="1000"> ' . $langs->trans("ImmoCoproLotTantiemes") . ' ';
		print '<input type="submit" class="button" value="' . $langs->trans("Add") . '">';
		print '</form>';
	}
}

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
