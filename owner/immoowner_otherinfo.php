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
 *              co-owners of the record (the SCI or the indivision
 *              the owner stands for), their bare ownership and
 *              usufruct tantiemes, their add (an existing owner or
 *              a holder that exists nowhere yet, under the + of
 *              the form), their edit, their removal and the
 *              denominator check of their shares (SPECIFICATION.md,
 *              The co-owners of the owner section).
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immoassociate.class.php');
dol_include_once('/ultimateimmo/class/immocoprolot.class.php');
dol_include_once('/ultimateimmo/lib/immoowner.lib.php');

// Load traductions files requiredby by page
$langs->loadLangs(array("ultimateimmo@ultimateimmo", "companies", "other"));

// Get parameters
$id = GETPOSTINT('id');
$action = GETPOST('action', 'alpha');
$confirm = GETPOST('confirm', 'alpha');
$coownerid = GETPOSTINT('coownerid');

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
	// The fiscal class of the record opens the section: the co-owner
	// detail answers a record whose nature reads (SCI, indivision,
	// ...), the guards below read it once for every action.
	$classref = $object->fetchFiscalClassRef();
	if ($classref === -1) {
		setEventMessages($object->error, $object->errors, 'errors');
		$classref = '';
	}

	// The add of a co-owner: an existing owner becomes a holder of
	// the record, the usufruct of its share defaulting to its bare
	// ownership.
	if ($action == 'addcoowner' && $permissiontoadd && GETPOST('token', 'alpha') == newToken()) {
		$newownerid = GETPOSTINT('ownerid');
		$tantiemesnp = GETPOSTINT('tantiemes_np');
		$tantiemesusuraw = GETPOST('tantiemes_usu', 'alphanohtml');

		$error = 0;

		if ($classref === '') {
			setEventMessages($langs->trans("ImmoOwnerCoOwnersNeedType"), null, 'errors');
			$error++;
		}
		$newowner = new ImmoOwner($db);
		if ($newownerid <= 0 || $newownerid == (int) $object->id || $newowner->fetch($newownerid) <= 0) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("ImmoOwnerCoOwner")), null, 'errors');
			$error++;
		}
		if ($tantiemesnp <= 0) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("ImmoOwnerCoOwnersNp")), null, 'errors');
			$error++;
		}
		// A holder reads one share only.
		$sqlcount = "SELECT COUNT(*) AS nb FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoassociate";
		$sqlcount .= " WHERE fk_owner = " . (int) $object->id . " AND fk_associate = " . (int) $newownerid;
		$alreadycoowner = 0;
		$resqlcount = $db->query($sqlcount);
		if ($resqlcount) {
			$objcount = $db->fetch_object($resqlcount);
			if ($objcount) {
				$alreadycoowner = (int) $objcount->nb;
			}
			$db->free($resqlcount);
		}
		if ($alreadycoowner > 0) {
			setEventMessages($langs->trans("ImmoOwnerCoOwnerExists"), null, 'errors');
			$error++;
		}

		if (!$error) {
			$associate = new ImmoAssociate($db);
			$associate->fk_owner = (int) $object->id;
			$associate->fk_associate = (int) $newownerid;
			$associate->tantiemes_np = $tantiemesnp;
			$associate->tantiemes_usu = $tantiemesusuraw !== '' ? (int) $tantiemesusuraw : $tantiemesnp;
			$associate->status = 1;
			$associateid = $associate->create($user);
			if (!$associateid || $associateid < 0) {
				setEventMessages($associate->error, $associate->errors, 'errors');
			} else {
				setEventMessages($langs->trans("ImmoOwnerCoOwnerAdded"), null);
			}
		}
		header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id);
		exit;
	}

	// The creation of a holder that exists nowhere yet: the + of the
	// add form opens a short record of a natural person, its owner
	// row and its share written in one go.
	if ($action == 'createcoowner' && $permissiontoadd && GETPOST('token', 'alpha') == newToken()) {
		$firstname = trim(GETPOST('firstname', 'alphanohtml'));
		$lastname = trim(GETPOST('lastname', 'alphanohtml'));
		$tantiemesnp = GETPOSTINT('tantiemes_np');
		$tantiemesusuraw = GETPOST('tantiemes_usu', 'alphanohtml');

		$error = 0;

		if ($classref === '') {
			setEventMessages($langs->trans("ImmoOwnerCoOwnersNeedType"), null, 'errors');
			$error++;
		}
		if ($lastname === '') {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("Lastname")), null, 'errors');
			$error++;
		}
		if ($tantiemesnp <= 0) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("ImmoOwnerCoOwnersNp")), null, 'errors');
			$error++;
		}

		if (!$error) {
			// The owner row of the holder: the ref defaults to the
			// rowid the way the objects of the fiscal lot do.
			$newowner = new ImmoOwner($db);
			$newowner->ref = '(PROV)';
			$newowner->civility_id = 0;
			$newowner->firstname = $firstname;
			$newowner->lastname = $lastname;
			$newowner->email = '';
			$newowner->status = 1;
			$newownerid = $newowner->create($user);
			if (!$newownerid || $newownerid < 0) {
				setEventMessages($newowner->error, $newowner->errors, 'errors');
				$error++;
			} else {
				$newowner->ref = (string) $newownerid;
				if ($newowner->update($user) <= 0) {
					setEventMessages($newowner->error, $newowner->errors, 'errors');
					$error++;
				}
			}

			if (!$error) {
				$associate = new ImmoAssociate($db);
				$associate->fk_owner = (int) $object->id;
				$associate->fk_associate = (int) $newownerid;
				$associate->tantiemes_np = $tantiemesnp;
				$associate->tantiemes_usu = $tantiemesusuraw !== '' ? (int) $tantiemesusuraw : $tantiemesnp;
				$associate->status = 1;
				$associateid = $associate->create($user);
				if (!$associateid || $associateid < 0) {
					setEventMessages($associate->error, $associate->errors, 'errors');
				} else {
					setEventMessages($langs->trans("ImmoOwnerCoOwnerAdded"), null);
				}
			}
		}
		header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id);
		exit;
	}

	// The edit of the shares of a holder: the two tantiemes inputs of
	// its row, the usufruct empty reading the bare ownership back.
	if ($action == 'updatecoowner' && $permissiontoadd && GETPOST('token', 'alpha') == newToken()) {
		$tantiemesnp = GETPOSTINT('tantiemes_np');
		$tantiemesusuraw = GETPOST('tantiemes_usu', 'alphanohtml');

		$associate = new ImmoAssociate($db);
		if ($coownerid <= 0 || $associate->fetch($coownerid) <= 0) {
			setEventMessages($langs->trans("RecordNotFound"), null, 'errors');
		} elseif ((int) $associate->fk_owner !== (int) $object->id) {
			accessforbidden();
		} else {
			if ($tantiemesnp <= 0) {
				setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("ImmoOwnerCoOwnersNp")), null, 'errors');
			} else {
				$associate->tantiemes_np = $tantiemesnp;
				$associate->tantiemes_usu = $tantiemesusuraw !== '' ? (int) $tantiemesusuraw : $tantiemesnp;
				if ($associate->update($user) <= 0) {
					setEventMessages($associate->error, $associate->errors, 'errors');
				} else {
					setEventMessages($langs->trans("ImmoOwnerCoOwnerUpdated"), null);
				}
			}
		}
		header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id);
		exit;
	}

	// The removal of a co-owner, confirmed by its dialog: the share
	// must sit on the record, never the owner row of the holder.
	if ($action == 'confirm_deletecoowner' && $permissiontodelete && $confirm == 'yes' && $coownerid > 0) {
		$associate = new ImmoAssociate($db);
		if ($associate->fetch($coownerid) <= 0) {
			setEventMessages($langs->trans("RecordNotFound"), null, 'errors');
		} elseif ((int) $associate->fk_owner !== (int) $object->id) {
			accessforbidden();
		} else {
			$result = $associate->delete($user);
			if ($result <= 0) {
				setEventMessages($associate->error, $associate->errors, 'errors');
			} else {
				setEventMessages($langs->trans("ImmoOwnerCoOwnerDeleted"), null);
			}
		}
		header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id);
		exit;
	}

	// The denominator of the shares: a value of the record, the
	// indivision reading percentages (100) and no edit.
	if ($action == 'updatetotal' && $permissiontoadd && GETPOST('token', 'alpha') == newToken() && $classref !== 'INDIVISION') {
		$total = GETPOSTINT('tantiemes_total');
		if ($total <= 0) {
			setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("ImmoOwnerCoOwnersDenominator")), null, 'errors');
		} else {
			$object->tantiemes_total = $total;
			if ($object->update($user) <= 0) {
				setEventMessages($object->error, $object->errors, 'errors');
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

// The nature of the record: the co-owner section answers a fiscal
// class (SCI, indivision, ...), never an unknown type.
$classref = $object->fetchFiscalClassRef();
if ($classref === -1) {
	setEventMessages($object->error, $object->errors, 'errors');
	$classref = '';
}

print '<div class="underbanner clearboth"></div>';

// The confirmation dialog of the removal of a co-owner.
$formconfirm = '';
if ($action == 'deletecoowner' && $coownerid > 0) {
	$formconfirm = $form->formconfirm($_SERVER['PHP_SELF'] . '?id=' . $object->id . '&coownerid=' . $coownerid, $langs->trans("ImmoOwnerCoOwnerDelete"), $langs->trans("ImmoOwnerCoOwnerDeleteConfirm"), 'confirm_deletecoowner', '', 0, 1);
}
print $formconfirm;

if ($classref === '') {
	// The nature of the record never reads: the detail of the
	// co-owners or of the indivision stays closed until the fiscal
	// class of the record reads.
	print load_fiche_titre($langs->trans("ImmoOwnerCoOwners"), '', '');
	print '<div class="warning">' . img_picto('', 'warning') . ' ' . dol_escape_htmltag($langs->trans("ImmoOwnerCoOwnersNeedType")) . '</div>';
} else {
	// The denominator of the shares: a value of the record, fixed to
	// 100 for an indivision (the split reads in percentages), the
	// millieme convention (1000) answering an SCI without its own
	// denominator yet.
	$isindivision = ($classref === 'INDIVISION');
	if ($isindivision) {
		$denominator = 100;
	} elseif ((int) $object->tantiemes_total > 0) {
		$denominator = (int) $object->tantiemes_total;
	} else {
		$denominator = (int) ImmoCoproLot::TANTIEMES_TOTAL;
	}

	// The co-owners of the record and the sums of their shares, one
	// query.
	$coowners = $object->fetchCoOwners();
	if ($coowners === -1) {
		setEventMessages($object->error, $object->errors, 'errors');
		$coowners = array();
	}
	$sumnp = 0;
	$sumusu = 0;
	foreach ($coowners as $coowner) {
		$sumnp += (int) $coowner['tantiemes_np'];
		$sumusu += (int) $coowner['tantiemes_usu'];
	}

	// The shares edit inline: one form per row, the inputs of the
	// cells bound by their form attribute.
	print '<div>';
	foreach ($coowners as $coowner) {
		print '<form id="coownerform' . (int) $coowner['associateid'] . '" method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="updatecoowner">';
		print '<input type="hidden" name="coownerid" value="' . (int) $coowner['associateid'] . '">';
		print '</form>';
	}
	print '</div>';

	// The co-owners table, the record standing for its whole set of
	// holders, the help text under the title recalling it.
	print load_fiche_titre($langs->trans("ImmoOwnerCoOwners"), '', '');
	print '<div class="opacitymedium">' . dol_escape_htmltag($langs->trans("ImmoOwnerCoOwnersHelp")) . '</div>';

	// The denominator check: the shares of a column must sum to the
	// denominator, the warning reading beside the title for every
	// column out of it, red when the sum exceeds it.
	foreach (array('np' => 'ImmoOwnerCoOwnersNp', 'usu' => 'ImmoOwnerCoOwnersUsu') as $sharecolumn => $sharelabelkey) {
		$sharesum = $sharecolumn === 'np' ? $sumnp : $sumusu;
		if ($sharesum !== $denominator) {
			$shareclass = $sharesum > $denominator ? 'error' : 'warning';
			print '<div class="' . $shareclass . '">' . img_picto('', $shareclass) . ' ' . dol_escape_htmltag($langs->trans("ImmoOwnerCoOwnersSumWarning", $langs->transnoentitiesnoconv($sharelabelkey), $sharesum, $denominator)) . '</div>';
		}
	}

	// The denominator of the record: the indivision reads
	// percentages, the other classes edit their own denominator.
	print '<div>';
	print '<span>' . $langs->trans("ImmoOwnerCoOwnersDenominator") . ' :</span> ';
	if ($isindivision) {
		print '100 <span class="opacitymedium">(' . dol_escape_htmltag($langs->trans("ImmoOwnerCoOwnersPercentInfo")) . ')</span>';
	} elseif ($permissiontoadd) {
		print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '" style="display: inline;">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="updatetotal">';
		print '<input type="number" name="tantiemes_total" class="flat maxwidth100" min="1" value="' . $denominator . '"> ';
		print '<input type="submit" class="button small" value="' . dol_escape_htmltag($langs->trans("Save")) . '">';
		print '</form>';
	} else {
		print (int) $denominator;
	}
	print '</div>';

	if (count($coowners) == 0) {
		print '<div class="opacitymedium">' . $langs->trans("ImmoOwnerNoCoOwner") . '</div>';
	} else {
		print '<div class="div-table-responsive">';
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<td>' . $langs->trans("ImmoOwnerCoOwner") . '</td>';
		print '<td class="right">' . $langs->trans("ImmoOwnerCoOwnersNp") . '</td>';
		print '<td class="right">' . $langs->trans("ImmoOwnerCoOwnersUsu") . '</td>';
		print '<td class="right">&nbsp;</td>';
		print '</tr>';
		foreach ($coowners as $coowner) {
			$ownerlabel = $coowner['ownername'] !== '' ? $coowner['ownername'] : $coowner['ownerref'];
			print '<tr>';
			print '<td><a href="' . dol_buildpath('/ultimateimmo/owner/immoowner_card.php', 1) . '?id=' . (int) $coowner['ownerid'] . '">' . dol_escape_htmltag($ownerlabel) . '</a></td>';
			print '<td class="right"><input form="coownerform' . (int) $coowner['associateid'] . '" type="number" name="tantiemes_np" class="flat maxwidth100" min="0" value="' . (int) $coowner['tantiemes_np'] . '"></td>';
			print '<td class="right"><input form="coownerform' . (int) $coowner['associateid'] . '" type="number" name="tantiemes_usu" class="flat maxwidth100" min="0" value="' . (int) $coowner['tantiemes_usu'] . '"></td>';
			print '<td class="right">';
			if ($permissiontoadd) {
				print '<input form="coownerform' . (int) $coowner['associateid'] . '" type="submit" class="button small" value="' . dol_escape_htmltag($langs->trans("Save")) . '"> ';
			}
			print dolGetButtonAction($langs->trans("ImmoOwnerCoOwnerDelete"), '', 'delete', $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&coownerid=' . (int) $coowner['associateid'] . '&action=deletecoowner&token=' . newToken(), '', $permissiontodelete);
			print '</td>';
			print '</tr>';
		}
		print '</table>';
		print '</div>';
	}

	// The add of a co-owner: an existing owner, the shares of its
	// row; the + opens the short record of a holder that exists
	// nowhere yet.
	if ($permissiontoadd) {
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

		print '<br>';
		print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '" style="display: inline;">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="addcoowner">';
		print '<span>' . $langs->trans("ImmoOwnerCoOwnerAdd") . ':</span> ';
		print '<select name="ownerid" class="flat">';
		print '<option value="0">&nbsp;</option>';
		foreach ($ownerarray as $owneridopt => $ownerlabel) {
			print '<option value="' . $owneridopt . '">' . dol_escape_htmltag($ownerlabel) . '</option>';
		}
		print '</select> ';
		print '<input type="number" name="tantiemes_np" class="flat maxwidth100" min="1" value="' . (int) $denominator . '"> ';
		print '<input type="number" name="tantiemes_usu" class="flat maxwidth100" min="0" placeholder="' . dol_escape_htmltag($langs->trans("ImmoOwnerCoOwnersUsu")) . '"> ';
		print '<input type="submit" class="button" value="' . dol_escape_htmltag($langs->trans("Add")) . '">';
		print '</form>';
		print ' <a class="button" href="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=newcoowner">' . img_picto('', 'add') . ' ' . dol_escape_htmltag($langs->trans("ImmoOwnerCoOwnerNew")) . '</a>';

		// The short record of a new holder: a natural person with
		// its shares, its owner row written in one go.
		if ($action == 'newcoowner') {
			print '<br><br>';
			print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '">';
			print '<input type="hidden" name="token" value="' . newToken() . '">';
			print '<input type="hidden" name="action" value="createcoowner">';
			print '<span>' . $langs->trans("ImmoOwnerCoOwnerNew") . ':</span> ';
			print $langs->trans("Firstname") . ' <input type="text" name="firstname" class="flat maxwidth100" value=""> ';
			print $langs->trans("Lastname") . ' <input type="text" name="lastname" class="flat maxwidth100" value=""> ';
			print '<input type="number" name="tantiemes_np" class="flat maxwidth100" min="1" value="' . (int) $denominator . '"> ';
			print '<input type="number" name="tantiemes_usu" class="flat maxwidth100" min="0" placeholder="' . dol_escape_htmltag($langs->trans("ImmoOwnerCoOwnersUsu")) . '"> ';
			print '<input type="submit" class="button" value="' . dol_escape_htmltag($langs->trans("Add")) . '">';
			print '</form>';
		}
	}
}

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
